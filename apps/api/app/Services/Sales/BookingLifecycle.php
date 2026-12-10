<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\BookingStageChange;
use App\Models\Enquiry;
use App\Models\EnquiryActivity;
use App\Models\Flat;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Booking state changes that touch more than one row (booking, flat, enquiry).
 * Rows are always locked in the order booking → flat → enquiry.
 */
class BookingLifecycle
{
    public function __construct(private readonly FollowUps $followUps) {}

    /** @param  array<string, mixed>  $data  validated booking fields */
    public function create(array $data, Project $project, User $user): Booking
    {
        return DB::transaction(function () use ($data, $project, $user) {
            $flat = Flat::query()->whereKey($data['flat_id'])->lockForUpdate()->firstOrFail();
            $held = Booking::query()->where('flat_id', $flat->id)->where('stage', '!=', Booking::STAGE_CANCELLED)->exists();
            if ($flat->status !== Flat::STATUS_AVAILABLE || $held) {
                throw new BusinessRuleException('Flat is no longer available.');
            }

            $enquiry = null;
            if (! empty($data['enquiry_id'])) {
                $enquiry = Enquiry::query()->whereKey($data['enquiry_id'])->lockForUpdate()->firstOrFail();
            }

            $followUpAt = $data['next_follow_up_at'] ?? null;
            $followUpTask = $data['next_follow_up_task'] ?? null;
            unset($data['next_follow_up_at'], $data['next_follow_up_task']);

            $booking = Booking::query()->create([
                ...$data,
                'booking_amount' => $data['booking_amount'] ?? 0,
                'project_id' => $project->id,
                'stage' => Booking::STAGE_BOOKED,
                'approval_status' => Booking::APPROVAL_PENDING,
                'created_by' => $user->id,
            ]);

            // Soft-hold until MC/KS approves
            $flat->update(['status' => Flat::STATUS_RESERVED]);

            $this->note($booking, $user, 'Booking created — awaiting approval.');
            if ($followUpAt) {
                $this->followUps->applySchedule($booking, $user, $this->followUps->parse($followUpAt), $followUpTask);
            } elseif ($followUpTask) {
                $this->note($booking, $user, $followUpTask);
            }

            if ($enquiry) {
                $from = $enquiry->status;
                if ($from !== Enquiry::STATUS_BOOKED) {
                    $enquiry->update(['status' => Enquiry::STATUS_BOOKED]);
                }
                $this->enquiryLog($enquiry, $user, 'status_change', $from === Enquiry::STATUS_BOOKED
                    ? "Another booking created: {$flat->label()} (#{$booking->id})."
                    : "Moved from {$this->enquiryStatusLabel($from)} to Booked. Booking {$flat->label()} (#{$booking->id}).");
            }

            return $booking;
        });
    }

    public function approve(Booking $booking, User $user): Booking
    {
        DB::transaction(function () use ($booking, $user) {
            $row = $this->lock($booking);
            if ($row->approval_status !== Booking::APPROVAL_PENDING) {
                throw new BusinessRuleException('Booking is not pending approval.');
            }

            $row->update([
                'approval_status' => Booking::APPROVAL_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);
            Flat::query()->whereKey($row->flat_id)->lockForUpdate()->first()?->update(['status' => Flat::STATUS_BOOKED]);
            $this->note($row, $user, 'Booking approved.');
        });

        return $booking->refresh();
    }

    /** @return array{booking: Booking, enquiry_reopened: bool} */
    public function reject(Booking $booking, User $user, string $reason): array
    {
        return $this->release($booking, $user, $reason, rejected: true);
    }

    /** @return array{booking: Booking, enquiry_reopened: bool} */
    public function cancel(Booking $booking, User $user, string $reason, ?string $enquiryFollowUpAt = null, ?string $enquiryFollowUpTask = null): array
    {
        return $this->release($booking, $user, $reason, rejected: false, followUpAt: $enquiryFollowUpAt, followUpTask: $enquiryFollowUpTask);
    }

    /**
     * @param  array{agreement_registration_no?: ?string, agreement_registered_on?: ?string, possession_on?: ?string}  $details
     */
    public function changeStage(Booking $booking, User $user, string $to, array $details = [], bool $override = false, ?string $reason = null, bool $confirmed = false): Booking
    {
        DB::transaction(function () use ($booking, $user, $to, $details, $override, $reason, $confirmed) {
            $row = $this->lock($booking);
            $from = $row->stage;

            if (! $row->isActive()) {
                throw new BusinessRuleException('Cancelled bookings cannot change stage.');
            }
            if ($row->approval_status !== Booking::APPROVAL_APPROVED) {
                throw new BusinessRuleException('Approve the booking before moving its stage.');
            }
            if ($to === $from) {
                throw new BusinessRuleException('Booking is already at this stage.');
            }

            $isOverride = $to !== $row->nextStage();
            if ($isOverride) {
                if (! $override) {
                    $next = $row->nextStage();
                    throw new BusinessRuleException(
                        $next
                            ? 'Bookings move one stage at a time; the next stage is '.self::label($next).'. Owner or accounts can override with a reason.'
                            : 'This booking is at the final stage. Owner or accounts can override with a reason.',
                        ['next_stage' => $next],
                    );
                }
                if (! $user->hasRole(Role::MC, Role::KS)) {
                    throw BusinessRuleException::forbidden('Only owner or accounts can override the stage order.');
                }
                if (trim((string) $reason) === '') {
                    throw ValidationException::withMessages(['reason' => 'An override reason is required.']);
                }
                if (! $confirmed) {
                    throw ValidationException::withMessages(['confirm' => 'Confirm the stage override.']);
                }
            }

            $details = array_filter($details, fn ($v) => $v !== null && $v !== '');
            $this->requireStageDetails($row, $from, $to, $details);

            $row->update(['stage' => $to, ...$details]);

            BookingStageChange::query()->create([
                'booking_id' => $row->id,
                'from_stage' => $from,
                'to_stage' => $to,
                'is_override' => $isOverride,
                'reason' => $isOverride ? $reason : null,
                'user_id' => $user->id,
            ]);

            $this->note($row, $user, $isOverride
                ? 'Stage override: '.self::label($from).' → '.self::label($to).". Reason: {$reason}"
                : 'Stage '.self::label($from).' → '.self::label($to).'.');
        });

        return $booking->refresh();
    }

    public static function label(string $stage): string
    {
        return ucfirst(str_replace('_', ' ', $stage));
    }

    /** @return array{booking: Booking, enquiry_reopened: bool} */
    private function release(Booking $booking, User $user, string $reason, bool $rejected, ?string $followUpAt = null, ?string $followUpTask = null): array
    {
        $reopened = DB::transaction(function () use ($booking, $user, $reason, $rejected, $followUpAt, $followUpTask) {
            $row = $this->lock($booking);

            if ($rejected && $row->approval_status !== Booking::APPROVAL_PENDING) {
                throw new BusinessRuleException('Booking is not pending approval.');
            }
            if (! $row->isActive()) {
                throw new BusinessRuleException('Booking is already cancelled.');
            }

            $from = $row->stage;
            $verb = $rejected ? 'rejected' : 'cancelled';

            if ($row->next_follow_up_at) {
                $this->followUps->log($row, $user, 'Follow-up cleared because the booking was '.$verb.'.', 'follow_up');
            }

            $row->update([
                ...($rejected ? ['approval_status' => Booking::APPROVAL_REJECTED] : []),
                'stage' => Booking::STAGE_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'cancelled_by' => $user->id,
                'next_follow_up_at' => null,
                'next_follow_up_task' => null,
            ]);

            BookingStageChange::query()->create([
                'booking_id' => $row->id,
                'from_stage' => $from,
                'to_stage' => Booking::STAGE_CANCELLED,
                'reason' => $reason,
                'user_id' => $user->id,
            ]);
            $this->note($row, $user, 'Booking '.$verb.': '.$reason);

            $flat = Flat::query()->whereKey($row->flat_id)->lockForUpdate()->first();
            $flatHeldElsewhere = Booking::query()
                ->where('flat_id', $row->flat_id)
                ->whereKeyNot($row->id)
                ->where('stage', '!=', Booking::STAGE_CANCELLED)
                ->exists();
            if ($flat && ! $flatHeldElsewhere) {
                $flat->update(['status' => Flat::STATUS_AVAILABLE]);
            }

            if (! $row->enquiry_id) {
                return false;
            }

            $enquiry = Enquiry::query()->whereKey($row->enquiry_id)->lockForUpdate()->first();
            if (! $enquiry) {
                return false;
            }

            $otherActive = Booking::query()
                ->where('enquiry_id', $enquiry->id)
                ->whereKeyNot($row->id)
                ->where('stage', '!=', Booking::STAGE_CANCELLED)
                ->orderBy('id')
                ->value('id');

            if ($otherActive) {
                $this->enquiryLog($enquiry, $user, 'status_change',
                    "Booking #{$row->id} {$verb}: {$reason}. Enquiry stays booked; booking #{$otherActive} is still active.");

                return false;
            }

            if ($enquiry->status !== Enquiry::STATUS_BOOKED) {
                $this->enquiryLog($enquiry, $user, 'status_change', "Booking #{$row->id} {$verb}: {$reason}.");

                return false;
            }

            $enquiry->update(['status' => Enquiry::STATUS_IN_TALKS]);
            $this->enquiryLog($enquiry, $user, 'status_change',
                "Moved from Booked to In talks. Booking #{$row->id} {$verb}: {$reason}");

            if ($followUpAt) {
                $this->followUps->applySchedule($enquiry, $user, $this->followUps->parse($followUpAt), $followUpTask);
            }

            return true;
        });

        return ['booking' => $booking->refresh(), 'enquiry_reopened' => $reopened];
    }

    /** @param  array<string, string>  $details */
    private function requireStageDetails(Booking $row, string $from, string $to, array $details): void
    {
        $forward = array_search($to, Booking::FLOW, true) > array_search($from, Booking::FLOW, true);
        if (! $forward) {
            return;
        }

        $missing = [];
        $needs = match ($to) {
            Booking::STAGE_AGREEMENT_REGISTERED => [
                'agreement_registration_no' => 'Enter the agreement registration number.',
                'agreement_registered_on' => 'Enter the registration date.',
            ],
            Booking::STAGE_POSSESSION => ['possession_on' => 'Enter the possession date.'],
            default => [],
        };
        foreach ($needs as $field => $message) {
            if (empty($details[$field]) && empty($row->{$field})) {
                $missing[$field] = $message;
            }
        }
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }
    }

    private function lock(Booking $booking): Booking
    {
        return Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
    }

    private function note(Booking $booking, User $user, string $body): void
    {
        BookingNote::query()->create([
            'booking_id' => $booking->id,
            'user_id' => $user->id,
            'body' => $body,
        ]);
    }

    private function enquiryLog(Enquiry $enquiry, User $user, string $type, string $body): void
    {
        EnquiryActivity::query()->create([
            'enquiry_id' => $enquiry->id,
            'user_id' => $user->id,
            'type' => $type,
            'body' => $body,
        ]);
    }

    private function enquiryStatusLabel(string $status): string
    {
        return match ($status) {
            Enquiry::STATUS_NEW => 'New',
            Enquiry::STATUS_IN_TALKS => 'In talks',
            Enquiry::STATUS_VISIT_SCHEDULED => 'Visit scheduled',
            Enquiry::STATUS_VISITED => 'Visited',
            Enquiry::STATUS_ON_HOLD => 'On hold',
            Enquiry::STATUS_LOST => 'Lost',
            Enquiry::STATUS_BOOKED => 'Booked',
            default => str_replace('_', ' ', $status),
        };
    }
}
