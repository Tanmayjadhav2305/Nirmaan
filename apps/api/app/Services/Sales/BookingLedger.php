<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer receipts and refunds. Collections count approved payments only and
 * deduct paid refunds only. Every decision locks the booking row first, so two
 * decisions on the same booking never interleave.
 */
class BookingLedger
{
    private const EPSILON = 0.005;

    /** @param  array<string, mixed>  $data */
    public function recordPayment(Booking $booking, User $user, array $data): BookingPayment
    {
        return DB::transaction(function () use ($booking, $user, $data) {
            $row = $this->lock($booking);
            if (! $row->isActive()) {
                throw new BusinessRuleException('Cannot add payment to a cancelled booking.');
            }
            if ($row->approval_status !== Booking::APPROVAL_APPROVED) {
                throw new BusinessRuleException('Approve the booking before recording payments.');
            }

            return BookingPayment::query()->create([
                ...$data,
                'booking_id' => $row->id,
                'approval_status' => BookingPayment::STATUS_PENDING,
                'created_by' => $user->id,
            ]);
        });
    }

    public function approvePayment(Booking $booking, BookingPayment $payment, User $user, bool $authorizeOverpayment = false, ?string $overpaymentReason = null): BookingPayment
    {
        DB::transaction(function () use ($booking, $payment, $user, $authorizeOverpayment, $overpaymentReason) {
            $row = $this->lock($booking);
            $pay = $this->pendingPayment($payment);

            $agreement = (float) $row->agreement_value;
            $approved = $row->approvedAmount();
            $after = round($approved + (float) $pay->amount, 2);
            $extra = [];

            if ($agreement > 0 && $after > $agreement + self::EPSILON) {
                if (! $authorizeOverpayment) {
                    throw new BusinessRuleException(
                        'Approving this payment takes collections to '.$this->money($after).', above the agreement value of '.$this->money($agreement).'. Authorize the overpayment with a reason to continue.',
                        [
                            'code' => 'overpayment_requires_authorization',
                            'agreement_value' => $agreement,
                            'approved_total' => $approved,
                            'after_approval' => $after,
                        ],
                    );
                }
                if (trim((string) $overpaymentReason) === '') {
                    throw ValidationException::withMessages(['overpayment_reason' => 'Give a reason for accepting more than the agreement value.']);
                }
                $extra = ['overpayment_reason' => $overpaymentReason, 'overpayment_authorized_by' => $user->id];
            }

            $pay->update([
                'approval_status' => BookingPayment::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
                ...$extra,
            ]);

            // Keep legacy scalar in sync for older UI
            $row->update(['booking_amount' => $row->approvedAmount()]);
        });

        return $payment->refresh();
    }

    public function rejectPayment(Booking $booking, BookingPayment $payment, User $user, string $reason): BookingPayment
    {
        DB::transaction(function () use ($booking, $payment, $user, $reason) {
            $this->lock($booking);
            $this->pendingPayment($payment)->update([
                'approval_status' => BookingPayment::STATUS_REJECTED,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'rejection_reason' => $reason,
            ]);
        });

        return $payment->refresh();
    }

    /** @param  array{amount: numeric, payment_mode_id?: ?int, comments?: ?string}  $data */
    public function requestRefund(Booking $booking, User $user, array $data): BookingRefund
    {
        return DB::transaction(function () use ($booking, $user, $data) {
            $row = $this->lock($booking);
            if ($row->isActive()) {
                throw new BusinessRuleException('Cancel the booking before creating a refund.');
            }

            $available = $row->availableToRefund();
            if ((float) $data['amount'] > $available + self::EPSILON) {
                $pending = $row->pendingRefundAmount();
                throw new BusinessRuleException(
                    'Refund exceeds the amount available to refund ('.$this->money($available).')'
                    .($pending > 0 ? '; pending refunds already reserve '.$this->money($pending).'.' : '.'),
                    ['available_to_refund' => $available],
                );
            }

            return BookingRefund::query()->create([
                'booking_id' => $row->id,
                'payment_mode_id' => $data['payment_mode_id'] ?? null,
                'amount' => $data['amount'],
                'comments' => $data['comments'] ?? null,
                'status' => BookingRefund::STATUS_PENDING,
                'created_by' => $user->id,
            ]);
        });
    }

    /** @param  array{paid_on?: ?string, reference?: ?string, payment_mode_id?: ?int}  $data */
    public function payRefund(Booking $booking, BookingRefund $refund, User $user, array $data): BookingRefund
    {
        DB::transaction(function () use ($booking, $refund, $user, $data) {
            $row = $this->lock($booking);
            $pending = $this->pendingRefund($refund);

            $held = $row->refundableAmount();
            if ((float) $pending->amount > $held + self::EPSILON) {
                throw new BusinessRuleException('Refund exceeds the money still held for this booking ('.$this->money($held).').');
            }

            $pending->update([
                'status' => BookingRefund::STATUS_PAID,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'reference' => $data['reference'] ?? $pending->reference,
                'payment_mode_id' => $data['payment_mode_id'] ?? $pending->payment_mode_id,
            ]);
        });

        return $refund->refresh();
    }

    public function rejectRefund(Booking $booking, BookingRefund $refund, User $user, string $reason): BookingRefund
    {
        DB::transaction(function () use ($booking, $refund, $user, $reason) {
            $this->lock($booking);
            $this->pendingRefund($refund)->update([
                'status' => BookingRefund::STATUS_REJECTED,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);
        });

        return $refund->refresh();
    }

    private function lock(Booking $booking): Booking
    {
        return Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
    }

    private function pendingPayment(BookingPayment $payment): BookingPayment
    {
        $row = BookingPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
        if ($row->approval_status !== BookingPayment::STATUS_PENDING) {
            throw new BusinessRuleException('Payment is not pending.');
        }

        return $row;
    }

    private function pendingRefund(BookingRefund $refund): BookingRefund
    {
        $row = BookingRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
        if ($row->status !== BookingRefund::STATUS_PENDING) {
            throw new BusinessRuleException('Refund is not pending.');
        }

        return $row;
    }

    private function money(float $amount): string
    {
        return '₹'.number_format($amount, 2);
    }
}
