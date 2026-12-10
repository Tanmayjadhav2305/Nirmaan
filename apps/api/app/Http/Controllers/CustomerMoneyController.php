<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\Role;
use App\Support\Listing;
use App\Support\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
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

        $sections = $this->sections($project->id, $request->string('q')->toString());

        // One section, fully paged ("View all").
        $only = $request->string('section')->toString();
        if (isset($sections[$only])) {
            [$query, $map] = $sections[$only];
            $page = $query->paginate(Listing::perPage($request));

            return response()->json([
                'data' => collect($page->items())->map($map)->values(),
                'meta' => Listing::meta($page),
            ]);
        }

        $limit = min(max($request->integer('limit', 10), 1), 50);
        $payload = [];
        $summary = [];
        foreach ($sections as $key => [$query, $map]) {
            $summary[$key] = (clone $query)->count();
            $payload[$key] = $query->limit($limit)->get()->map($map)->values();
        }

        return response()->json([
            'summary' => [
                'pending_booking_approvals' => $summary['pending_bookings'],
                'pending_payment_approvals' => $summary['pending_payments'],
                'pending_refunds' => $summary['pending_refunds'],
                'cancelled' => $summary['cancelled'],
            ],
            ...$payload,
        ]);
    }

    /** @return array<string, array{0: Builder, 1: \Closure}> */
    private function sections(int $projectId, string $term): array
    {
        $pendingBookings = Booking::query()
            ->with('flat:id,wing,number')
            ->where('project_id', $projectId)
            ->where('approval_status', Booking::APPROVAL_PENDING)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        Listing::search($pendingBookings, $term, ['customer_name', 'customer_mobile', 'flat.number']);

        $pendingPayments = BookingPayment::query()
            ->with(['booking:id,customer_name,customer_mobile,project_id', 'mode:id,name', 'creator:id,name'])
            ->whereHas('booking', fn ($q) => $q->where('project_id', $projectId))
            ->where('approval_status', BookingPayment::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        Listing::search($pendingPayments, $term, ['reference', 'booking.customer_name', 'booking.customer_mobile']);

        $pendingRefunds = BookingRefund::query()
            ->with(['booking:id,customer_name,customer_mobile,project_id', 'mode:id,name', 'creator:id,name'])
            ->whereHas('booking', fn ($q) => $q->where('project_id', $projectId))
            ->where('status', BookingRefund::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        Listing::search($pendingRefunds, $term, ['comments', 'booking.customer_name', 'booking.customer_mobile']);

        $cancelled = Booking::query()
            ->with('flat:id,wing,number')
            ->withMoney()
            ->where('project_id', $projectId)
            ->where('stage', Booking::STAGE_CANCELLED)
            ->orderByDesc('cancelled_at')
            ->orderByDesc('id');
        Listing::search($cancelled, $term, ['customer_name', 'customer_mobile', 'flat.number']);

        return [
            'pending_bookings' => [$pendingBookings, fn (Booking $b) => $this->bookingBrief($b)],
            'pending_payments' => [$pendingPayments, fn (BookingPayment $p) => $this->paymentBrief($p)],
            'pending_refunds' => [$pendingRefunds, fn (BookingRefund $r) => $this->refundBrief($r)],
            'cancelled' => [$cancelled, fn (Booking $b) => array_merge($this->bookingBrief($b), [
                'cancel_reason' => $b->cancel_reason,
                'cancelled_at' => $b->cancelled_at?->toIso8601String(),
                'refundable' => $b->refundableAmount(),
                'available_to_refund' => $b->availableToRefund(),
            ])],
        ];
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
