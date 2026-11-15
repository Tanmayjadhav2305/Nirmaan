<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\Role;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerMoneyController extends Controller
{
    /** Accounts / Owner overview: approvals + refunds queue */
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $pendingBookings = Booking::query()
            ->with('flat:id,wing,number')
            ->where('project_id', $project->id)
            ->where('approval_status', Booking::APPROVAL_PENDING)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (Booking $b) => $this->bookingBrief($b));

        $pendingPayments = BookingPayment::query()
            ->with(['booking:id,customer_name,customer_mobile,project_id', 'mode:id,name', 'creator:id,name'])
            ->whereHas('booking', fn ($q) => $q->where('project_id', $project->id))
            ->where('approval_status', BookingPayment::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (BookingPayment $p) => $this->paymentBrief($p));

        $pendingRefunds = BookingRefund::query()
            ->with(['booking:id,customer_name,customer_mobile,project_id', 'mode:id,name', 'creator:id,name'])
            ->whereHas('booking', fn ($q) => $q->where('project_id', $project->id))
            ->where('status', BookingRefund::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (BookingRefund $r) => $this->refundBrief($r));

        $cancelled = Booking::query()
            ->with('flat:id,wing,number')
            ->where('project_id', $project->id)
            ->where('stage', Booking::STAGE_CANCELLED)
            ->orderByDesc('cancelled_at')
            ->limit(30)
            ->get()
            ->map(fn (Booking $b) => array_merge($this->bookingBrief($b), [
                'cancel_reason' => $b->cancel_reason,
                'cancelled_at' => $b->cancelled_at?->toIso8601String(),
                'refundable' => $b->refundableAmount(),
            ]));

        return response()->json([
            'summary' => [
                'pending_booking_approvals' => $pendingBookings->count(),
                'pending_payment_approvals' => $pendingPayments->count(),
                'pending_refunds' => $pendingRefunds->count(),
                'cancelled' => $cancelled->count(),
            ],
            'pending_bookings' => $pendingBookings,
            'pending_payments' => $pendingPayments,
            'pending_refunds' => $pendingRefunds,
            'cancelled' => $cancelled,
        ]);
    }

    private function bookingBrief(Booking $b): array
    {
        return [
            'id' => $b->id,
            'customer_name' => $b->customer_name,
            'customer_mobile' => $b->customer_mobile,
            'agreement_value' => (float) $b->agreement_value,
            'booking_amount' => (float) $b->booking_amount,
            'approval_status' => $b->approval_status,
            'stage' => $b->stage,
            'booking_date' => $b->booking_date?->toDateString(),
            'flat' => $b->flat ? [
                'id' => $b->flat->id,
                'label' => $b->flat->label(),
            ] : null,
        ];
    }

    private function paymentBrief(BookingPayment $p): array
    {
        return [
            'id' => $p->id,
            'booking_id' => $p->booking_id,
            'customer_name' => $p->booking?->customer_name,
            'amount' => (float) $p->amount,
            'paid_on' => $p->paid_on?->toDateString(),
            'mode' => $p->mode?->name,
            'reference' => $p->reference,
            'created_by' => $p->creator?->name,
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    private function refundBrief(BookingRefund $r): array
    {
        return [
            'id' => $r->id,
            'booking_id' => $r->booking_id,
            'customer_name' => $r->booking?->customer_name,
            'amount' => (float) $r->amount,
            'comments' => $r->comments,
            'status' => $r->status,
            'mode' => $r->mode?->name,
            'created_by' => $r->creator?->name,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}
