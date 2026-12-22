<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\Complaint;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Enquiry;
use App\Models\ProjectExpense;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Models\SupplierBill;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Project spend: approved supplier bills (all suppliers) plus verified additional
     * site expenses. Waiting and rejected expenses are not part of any total.
     *
     * @return array<string, mixed>
     */
    private function expenseSummary(int $projectId, Carbon $monthStart): array
    {
        $bills = SupplierBill::query()
            ->where('project_id', $projectId)
            ->where('status', SupplierBill::STATUS_APPROVED)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(COALESCE(approved_amount, billed_amount)), 0) as total')
            ->first();

        $approved = ProjectExpense::query()
            ->where('project_id', $projectId)
            ->where('status', ProjectExpense::STATUS_APPROVED)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(COALESCE(approved_amount, amount)), 0) as total')
            ->first();

        $approvedMonth = (float) ProjectExpense::query()
            ->where('project_id', $projectId)
            ->where('status', ProjectExpense::STATUS_APPROVED)
            ->where('reviewed_at', '>=', $monthStart)
            ->sum(DB::raw('COALESCE(approved_amount, amount)'));

        $waiting = ProjectExpense::query()
            ->where('project_id', $projectId)
            ->where('status', ProjectExpense::STATUS_PENDING)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(amount), 0) as total, MIN(submitted_at) as oldest')
            ->first();

        $ticked = DeliveryLine::query()
            ->where('status', DeliveryLine::STATUS_BILLED)
            ->where('billed_via', DeliveryLine::VIA_TICK)
            ->whereHas('delivery', fn ($d) => $d->where('project_id', $projectId))
            ->selectRaw('COUNT(DISTINCT delivery_id) as c, COALESCE(SUM(amount), 0) as total')
            ->first();

        $supplierTotal = round((float) $bills->total + (float) $ticked->total, 2);
        $additionalTotal = round((float) $approved->total, 2);

        return [
            'supplier_bills' => ['count' => (int) $bills->c + (int) $ticked->c, 'amount' => $supplierTotal],
            'additional' => [
                'count' => (int) $approved->c,
                'amount' => $additionalTotal,
                'month_amount' => round($approvedMonth, 2),
            ],
            'waiting' => [
                'count' => (int) $waiting->c,
                'amount' => round((float) $waiting->total, 2),
                'oldest_age_days' => $waiting->oldest ? (int) Carbon::parse($waiting->oldest)->diffInDays(now()) : 0,
            ],
            'total' => round($supplierTotal + $additionalTotal, 2),
        ];
    }

    /**
     * Each role only gets (and only pays for) the figures behind screens it can open:
     * accounts → bills, deliveries, expenses, customer money; sales → follow-ups and
     * complaints; the owner sees everything.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::MC, Role::KS, Role::PS)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $accounts = $user->hasRole(Role::MC, Role::KS);
        $sales = $user->hasRole(Role::MC, Role::PS);

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $monthStart = now()->startOfMonth();

        $kpis = [
            'bills_waiting' => null,
            'approved_mtd' => null,
            'not_billed_deliveries' => null,
            'follow_ups' => null,
            'complaints' => null,
            'customer_money' => null,
            'expenses' => null,
        ];
        $feed = collect();
        $materials = [];

        if ($accounts) {
            $kpis = array_merge($kpis, $this->accountsKpis($project->id, $monthStart));
            $materials = $this->materialProgress($project->id);
            $this->deliveryAndBillFeed($project->id, $todayStart, $feed);
        }

        if ($sales) {
            $kpis['follow_ups'] = $this->followUps($project->id, $todayStart, $todayEnd);
            $kpis['complaints'] = $this->complaintKpi($project->id, $monthStart);
            $this->enquiryAndComplaintFeed($project->id, $todayStart, $feed);
        }

        return response()->json([
            'project' => $project->toSiteArray(),
            'date' => now()->toDateString(),
            'kpis' => $kpis,
            'materials' => $materials,
            'feed' => $feed
                ->filter(fn ($item) => ! empty($item['at']))
                ->sortByDesc('at')
                ->values()
                ->take(12),
        ]);
    }

    /** @return array<string, mixed> */
    private function accountsKpis(int $projectId, Carbon $monthStart): array
    {
        $waitingBills = SupplierBill::query()
            ->where('project_id', $projectId)
            ->where('status', SupplierBill::STATUS_PENDING)
            ->get(['id', 'billed_amount', 'created_at', 'bill_no']);

        $approvedBills = SupplierBill::query()
            ->where('project_id', $projectId)
            ->where('status', SupplierBill::STATUS_APPROVED)
            ->where('approved_at', '>=', $monthStart)
            ->get(['id', 'approved_amount', 'billed_amount']);

        $tickedMonth = DeliveryLine::query()
            ->where('status', DeliveryLine::STATUS_BILLED)
            ->where('billed_via', DeliveryLine::VIA_TICK)
            ->where('billed_at', '>=', $monthStart)
            ->whereHas('delivery', fn ($d) => $d->where('project_id', $projectId))
            ->selectRaw('COUNT(DISTINCT delivery_id) as c, COALESCE(SUM(amount), 0) as total')
            ->first();

        return [
            'bills_waiting' => [
                'count' => $waitingBills->count(),
                'amount' => round((float) $waitingBills->sum('billed_amount'), 2),
                'oldest_age_days' => $waitingBills->isEmpty()
                    ? 0
                    : (int) $waitingBills->min('created_at')->diffInDays(now()),
            ],
            'approved_mtd' => [
                'amount' => round(
                    (float) $approvedBills->sum(fn (SupplierBill $b) => (float) ($b->approved_amount ?? $b->billed_amount))
                    + (float) $tickedMonth->total,
                    2
                ),
                'count' => $approvedBills->count() + (int) $tickedMonth->c,
            ],
            'not_billed_deliveries' => Delivery::query()
                ->where('project_id', $projectId)
                ->where('status', Delivery::STATUS_NOT_BILLED)
                ->count(),
            'expenses' => $this->expenseSummary($projectId, $monthStart),
            'customer_money' => [
                'pending_booking_approvals' => Booking::query()
                    ->where('project_id', $projectId)
                    ->where('approval_status', Booking::APPROVAL_PENDING)
                    ->count(),
                'pending_payment_approvals' => BookingPayment::query()
                    ->whereHas('booking', fn ($q) => $q->where('project_id', $projectId))
                    ->where('approval_status', BookingPayment::STATUS_PENDING)
                    ->count(),
                'pending_refunds' => BookingRefund::query()
                    ->whereHas('booking', fn ($q) => $q->where('project_id', $projectId))
                    ->where('status', BookingRefund::STATUS_PENDING)
                    ->count(),
                'cancelled_mtd' => Booking::query()
                    ->where('project_id', $projectId)
                    ->where('stage', Booking::STAGE_CANCELLED)
                    ->where('cancelled_at', '>=', $monthStart)
                    ->count(),
            ],
        ];
    }

    /** Follow-ups due today / overdue (bookings + open enquiries). */
    private function followUps(int $projectId, Carbon $todayStart, Carbon $todayEnd): array
    {
        $bookings = Booking::query()
            ->where('project_id', $projectId)
            ->where('stage', '!=', Booking::STAGE_CANCELLED)
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $todayEnd)
            ->get(['id', 'next_follow_up_at']);

        $enquiries = Enquiry::query()
            ->where('project_id', $projectId)
            ->whereIn('status', Enquiry::OPEN_STATUSES)
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $todayEnd)
            ->get(['id', 'next_follow_up_at']);

        return [
            'today' => $bookings->filter(fn (Booking $b) => $b->next_follow_up_at->between($todayStart, $todayEnd))->count()
                + $enquiries->filter(fn (Enquiry $e) => $e->next_follow_up_at->between($todayStart, $todayEnd))->count(),
            'overdue' => $bookings->filter(fn (Booking $b) => $b->next_follow_up_at->lt($todayStart))->count()
                + $enquiries->filter(fn (Enquiry $e) => $e->next_follow_up_at->lt($todayStart))->count(),
        ];
    }

    /** Complaints past fix-by + open + average fix time this month. */
    private function complaintKpi(int $projectId, Carbon $monthStart): array
    {
        $open = Complaint::query()
            ->where('project_id', $projectId)
            ->whereIn('status', Complaint::OPEN_STATUSES)
            ->get(['id', 'fix_by', 'status', 'created_at', 'resolved_at']);

        $resolved = Complaint::query()
            ->where('project_id', $projectId)
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '>=', $monthStart)
            ->get(['created_at', 'resolved_at']);

        return [
            'past_fix_by' => $open->filter(fn (Complaint $c) => $c->isOverdue())->count(),
            'open' => $open->count(),
            'avg_fix_hours_mtd' => $resolved->isEmpty()
                ? null
                : round($resolved->avg(fn (Complaint $c) => $c->created_at->diffInMinutes($c->resolved_at) / 60), 1),
        ];
    }

    /** Material received vs planned. */
    private function materialProgress(int $projectId): array
    {
        $received = DeliveryLine::query()
            ->whereHas('delivery', fn ($d) => $d->where('project_id', $projectId))
            ->selectRaw('material_id, COALESCE(SUM(quantity), 0) as received')
            ->groupBy('material_id')
            ->pluck('received', 'material_id');

        return ProjectMaterialPlan::query()
            ->with('material:id,name')
            ->where('project_id', $projectId)
            ->get()
            ->map(fn (ProjectMaterialPlan $plan) => [
                'material' => $plan->material?->name,
                'unit' => $plan->unit,
                'planned' => (float) $plan->planned_qty,
                'received' => (float) ($received[$plan->material_id] ?? 0),
                'pct' => $plan->planned_qty > 0
                    ? round(min(100, ((float) ($received[$plan->material_id] ?? 0) / (float) $plan->planned_qty) * 100), 1)
                    : 0,
            ])
            ->all();
    }

    private function deliveryAndBillFeed(int $projectId, Carbon $todayStart, $feed): void
    {
        Delivery::query()
            ->with(['material:id,name', 'lines.material:id,name', 'logger:id,name'])
            ->where('project_id', $projectId)
            ->where('received_at', '>=', $todayStart)
            ->orderByDesc('received_at')
            ->limit(8)
            ->get()
            ->each(function (Delivery $d) use ($feed) {
                $names = $d->lines->map(fn ($line) => $line->material?->name)->filter()->values();
                $title = $names->isEmpty()
                    ? ($d->material?->name ?? 'Material').' received'
                    : $names->implode(', ').' received';
                $feed->push([
                    'at' => $d->received_at?->toIso8601String(),
                    'tag' => 'delivery',
                    'title' => $title,
                    'detail' => trim(($d->logger?->name ?? '').' · '.$d->number.' · GPS '.($d->gps_inside_boundary === false ? 'outside' : 'ok')),
                ]);
            });

        SupplierBill::query()
            ->with('supplier:id,name')
            ->where('project_id', $projectId)
            ->whereIn('status', [SupplierBill::STATUS_APPROVED, SupplierBill::STATUS_SENT_BACK])
            ->whereNotNull('checked_at')
            ->where('checked_at', '>=', $todayStart)
            ->orderByDesc('checked_at')
            ->limit(8)
            ->get()
            ->each(function (SupplierBill $b) use ($feed) {
                $feed->push([
                    'at' => $b->checked_at?->toIso8601String(),
                    'tag' => 'bill',
                    'title' => 'Bill '.$b->bill_no.($b->status === SupplierBill::STATUS_APPROVED ? ' approved' : ' sent back'),
                    'detail' => ($b->supplier?->name ?? 'Supplier').' · ₹'.number_format((float) $b->billed_amount, 0),
                ]);
            });
    }

    private function enquiryAndComplaintFeed(int $projectId, Carbon $todayStart, $feed): void
    {
        Enquiry::query()
            ->where('project_id', $projectId)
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

        Complaint::query()
            ->where('project_id', $projectId)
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
    }
}
