<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\Complaint;
use App\Models\Delivery;
use App\Models\Enquiry;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Models\SupplierBill;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::MC, Role::KS, Role::PS)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $monthStart = now()->startOfMonth();

        // Bills waiting for a check
        $waitingBills = SupplierBill::query()
            ->where('project_id', $project->id)
            ->where('status', SupplierBill::STATUS_TO_CHECK)
            ->get(['id', 'billed_amount', 'created_at', 'bill_no']);

        $billsWaiting = [
            'count' => $waitingBills->count(),
            'amount' => round((float) $waitingBills->sum('billed_amount'), 2),
            'oldest_age_days' => $waitingBills->isEmpty()
                ? 0
                : (int) $waitingBills->min('created_at')->diffInDays(now()),
        ];

        // Saved on rate mismatches this month
        $savedBills = SupplierBill::query()
            ->where('project_id', $project->id)
            ->whereNotNull('saved_amount')
            ->where('saved_amount', '>', 0)
            ->where('checked_at', '>=', $monthStart)
            ->get(['id', 'saved_amount']);

        $savingsMtd = [
            'amount' => round((float) $savedBills->sum('saved_amount'), 2),
            'bills_corrected' => $savedBills->count(),
        ];

        // Follow-ups due today / overdue (bookings + open enquiries)
        $bookingFollowUps = Booking::query()
            ->where('project_id', $project->id)
            ->where('stage', '!=', Booking::STAGE_CANCELLED)
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $todayEnd)
            ->get(['id', 'next_follow_up_at']);

        $enquiryFollowUps = Enquiry::query()
            ->where('project_id', $project->id)
            ->whereIn('status', Enquiry::OPEN_STATUSES)
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $todayEnd)
            ->get(['id', 'next_follow_up_at']);

        $followUpsDue = [
            'today' => $bookingFollowUps->filter(fn (Booking $b) => $b->next_follow_up_at->between($todayStart, $todayEnd))->count()
                + $enquiryFollowUps->filter(fn (Enquiry $e) => $e->next_follow_up_at->between($todayStart, $todayEnd))->count(),
            'overdue' => $bookingFollowUps->filter(fn (Booking $b) => $b->next_follow_up_at->lt($todayStart))->count()
                + $enquiryFollowUps->filter(fn (Enquiry $e) => $e->next_follow_up_at->lt($todayStart))->count(),
        ];

        $customerMoney = [
            'pending_booking_approvals' => Booking::query()
                ->where('project_id', $project->id)
                ->where('approval_status', Booking::APPROVAL_PENDING)
                ->count(),
            'pending_payment_approvals' => BookingPayment::query()
                ->whereHas('booking', fn ($q) => $q->where('project_id', $project->id))
                ->where('approval_status', BookingPayment::STATUS_PENDING)
                ->count(),
            'pending_refunds' => BookingRefund::query()
                ->whereHas('booking', fn ($q) => $q->where('project_id', $project->id))
                ->where('status', BookingRefund::STATUS_PENDING)
                ->count(),
            'cancelled_mtd' => Booking::query()
                ->where('project_id', $project->id)
                ->where('stage', Booking::STAGE_CANCELLED)
                ->where('cancelled_at', '>=', $monthStart)
                ->count(),
        ];

        // Complaints past fix-by + open + avg fix time
        $openComplaints = Complaint::query()
            ->where('project_id', $project->id)
            ->whereIn('status', Complaint::OPEN_STATUSES)
            ->get(['id', 'fix_by', 'status', 'created_at', 'resolved_at']);

        $closedOrResolved = Complaint::query()
            ->where('project_id', $project->id)
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '>=', $monthStart)
            ->get(['created_at', 'resolved_at']);

        $avgFixHours = $closedOrResolved->isEmpty()
            ? null
            : round($closedOrResolved->avg(fn (Complaint $c) => $c->created_at->diffInMinutes($c->resolved_at) / 60), 1);

        $complaintsKpi = [
            'past_fix_by' => $openComplaints->filter(fn (Complaint $c) => $c->isOverdue())->count(),
            'open' => $openComplaints->count(),
            'avg_fix_hours_mtd' => $avgFixHours,
        ];

        // Material received vs planned
        $receivedByMaterial = Delivery::query()
            ->where('project_id', $project->id)
            ->selectRaw('material_id, COALESCE(SUM(quantity), 0) as received')
            ->groupBy('material_id')
            ->pluck('received', 'material_id');

        $materials = ProjectMaterialPlan::query()
            ->with('material:id,name')
            ->where('project_id', $project->id)
            ->get()
            ->map(fn (ProjectMaterialPlan $plan) => [
                'material' => $plan->material?->name,
                'unit' => $plan->unit,
                'planned' => (float) $plan->planned_qty,
                'received' => (float) ($receivedByMaterial[$plan->material_id] ?? 0),
                'pct' => $plan->planned_qty > 0
                    ? round(min(100, ((float) ($receivedByMaterial[$plan->material_id] ?? 0) / (float) $plan->planned_qty) * 100), 1)
                    : 0,
            ]);

        // Today on site feed
        $feed = collect();

        Delivery::query()
            ->with(['material:id,name', 'logger:id,name'])
            ->where('project_id', $project->id)
            ->where('received_at', '>=', $todayStart)
            ->orderByDesc('received_at')
            ->limit(8)
            ->get()
            ->each(function (Delivery $d) use ($feed) {
                $feed->push([
                    'at' => $d->received_at?->toIso8601String(),
                    'tag' => 'delivery',
                    'title' => ($d->material?->name ?? 'Material').' received',
                    'detail' => trim(($d->logger?->name ?? '').' · '.$d->number.' · GPS '.($d->gps_inside_boundary === false ? 'outside' : 'ok')),
                ]);
            });

        Enquiry::query()
            ->where('project_id', $project->id)
            ->where('created_at', '>=', $todayStart)
            ->orderByDesc('created_at')
            ->limit(8)
            ->get()
            ->each(function (Enquiry $e) use ($feed) {
                $feed->push([
                    'at' => $e->created_at?->toIso8601String(),
                    'tag' => 'enquiry',
                    'title' => 'Enquiry · '.$e->name,
                    'detail' => $e->mobile.($e->interest ? ' · '.$e->interest : ''),
                ]);
            });

        SupplierBill::query()
            ->where('project_id', $project->id)
            ->whereNotNull('checked_at')
            ->where('checked_at', '>=', $todayStart)
            ->orderByDesc('checked_at')
            ->limit(8)
            ->get()
            ->each(function (SupplierBill $b) use ($feed) {
                $feed->push([
                    'at' => $b->checked_at?->toIso8601String(),
                    'tag' => 'bill',
                    'title' => 'Bill '.$b->bill_no.' checked',
                    'detail' => 'Saved ₹'.number_format((float) $b->saved_amount, 0),
                ]);
            });

        Complaint::query()
            ->where('project_id', $project->id)
            ->where(function ($q) use ($todayStart) {
                $q->where('created_at', '>=', $todayStart)
                    ->orWhere('resolved_at', '>=', $todayStart)
                    ->orWhere('closed_at', '>=', $todayStart);
            })
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get()
            ->each(function (Complaint $c) use ($feed) {
                $feed->push([
                    'at' => ($c->closed_at ?? $c->resolved_at ?? $c->created_at)?->toIso8601String(),
                    'tag' => 'complaint',
                    'title' => $c->number.' · '.$c->type,
                    'detail' => str_replace('_', ' ', $c->status).' · '.$c->customer_name,
                ]);
            });

        $feedSorted = $feed
            ->filter(fn ($item) => ! empty($item['at']))
            ->sortByDesc('at')
            ->values()
            ->take(12);

        return response()->json([
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'code' => $project->code,
            ],
            'date' => now()->toDateString(),
            'kpis' => [
                'bills_waiting' => $billsWaiting,
                'savings_mtd' => $savingsMtd,
                'follow_ups' => $followUpsDue,
                'complaints' => $complaintsKpi,
                'customer_money' => $customerMoney,
            ],
            'materials' => $materials,
            'feed' => $feedSorted,
        ]);
    }
}
