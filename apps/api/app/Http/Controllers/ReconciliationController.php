<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Material;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use App\Models\TallySnapshot;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReconciliationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $rows = $this->buildRows($project->id);
        $latestAsOf = TallySnapshot::query()
            ->where('project_id', $project->id)
            ->max('as_of');

        return response()->json([
            'project' => ['id' => $project->id, 'name' => $project->name],
            'tally_as_of' => $latestAsOf,
            'data' => $rows,
        ]);
    }

    public function exportTally(Request $request): StreamedResponse|JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $bills = SupplierBill::query()
            ->with(['supplier:id,name', 'lines.material:id,name'])
            ->where('project_id', $project->id)
            ->where('status', SupplierBill::STATUS_READY_FOR_TALLY)
            ->orderBy('bill_date')
            ->get();

        $filename = 'nirmaan-tally-export-'.$project->code.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($bills) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'bill_no',
                'supplier',
                'bill_date',
                'period_from',
                'period_to',
                'material',
                'qty',
                'unit',
                'approved_amount',
                'gst_pct',
                'status',
            ]);

            foreach ($bills as $bill) {
                foreach ($bill->lines as $line) {
                    fputcsv($out, [
                        $bill->bill_no,
                        $bill->supplier?->name,
                        $bill->bill_date?->toDateString(),
                        $bill->period_from?->toDateString(),
                        $bill->period_to?->toDateString(),
                        $line->material?->name,
                        $line->qty,
                        $line->unit,
                        $bill->approved_amount,
                        $bill->gst_pct,
                        $bill->status,
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function markPosted(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $updated = SupplierBill::query()
            ->where('project_id', $project->id)
            ->where('status', SupplierBill::STATUS_READY_FOR_TALLY)
            ->update(['status' => SupplierBill::STATUS_POSTED_IN_TALLY]);

        return response()->json([
            'message' => 'Marked ready bills as posted in Tally.',
            'updated' => $updated,
        ]);
    }

    public function importTally(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $data = $request->validate([
            'as_of' => ['required', 'date'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.material_id' => ['required', 'exists:materials,id'],
            'rows.*.amount' => ['required', 'numeric', 'min:0'],
            'rows.*.avg_rate' => ['nullable', 'numeric', 'gt:0'],
        ]);

        DB::transaction(function () use ($data, $project, $user) {
            foreach ($data['rows'] as $row) {
                TallySnapshot::query()->updateOrCreate(
                    [
                        'project_id' => $project->id,
                        'material_id' => $row['material_id'],
                        'as_of' => $data['as_of'],
                    ],
                    [
                        'amount' => $row['amount'],
                        'avg_rate' => $row['avg_rate'] ?? null,
                        'imported_by' => $user->id,
                    ],
                );
            }
        });

        return response()->json([
            'message' => 'Tally figures imported.',
            'data' => $this->buildRows($project->id),
            'tally_as_of' => $data['as_of'],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRows(int $projectId): array
    {
        $plans = ProjectMaterialPlan::query()
            ->with('material:id,name')
            ->where('project_id', $projectId)
            ->get()
            ->keyBy('material_id');

        $recorded = Delivery::query()
            ->where('project_id', $projectId)
            ->selectRaw('material_id, COALESCE(SUM(quantity), 0) as qty')
            ->groupBy('material_id')
            ->pluck('qty', 'material_id');

        $billedQty = SupplierBillLine::query()
            ->join('supplier_bills', 'supplier_bills.id', '=', 'supplier_bill_lines.supplier_bill_id')
            ->where('supplier_bills.project_id', $projectId)
            ->whereIn('supplier_bills.status', [
                SupplierBill::STATUS_READY_FOR_TALLY,
                SupplierBill::STATUS_POSTED_IN_TALLY,
            ])
            ->selectRaw('supplier_bill_lines.material_id, COALESCE(SUM(supplier_bill_lines.qty), 0) as qty')
            ->groupBy('supplier_bill_lines.material_id')
            ->pluck('qty', 'material_id');

        // Prefer latest snapshot per material
        $latestAsOf = TallySnapshot::query()->where('project_id', $projectId)->max('as_of');
        $tally = collect();
        if ($latestAsOf) {
            $tally = TallySnapshot::query()
                ->where('project_id', $projectId)
                ->whereDate('as_of', $latestAsOf)
                ->get()
                ->keyBy('material_id');
        }

        $materialIds = $plans->keys()
            ->merge($recorded->keys())
            ->merge($billedQty->keys())
            ->merge($tally->keys())
            ->unique()
            ->values();

        $materials = Material::query()
            ->whereIn('id', $materialIds)
            ->get(['id', 'name', 'default_unit'])
            ->keyBy('id');

        $rows = [];
        foreach ($materialIds as $materialId) {
            $plan = $plans->get($materialId);
            $siteQty = (float) ($recorded[$materialId] ?? 0);
            $billQty = (float) ($billedQty[$materialId] ?? 0);
            /** @var TallySnapshot|null $snap */
            $snap = $tally->get($materialId);
            $tallyAmount = $snap ? (float) $snap->amount : null;
            $avgRate = $snap?->avg_rate !== null ? (float) $snap->avg_rate : null;
            $qtyImplied = ($tallyAmount !== null && $avgRate && $avgRate > 0)
                ? round($tallyAmount / $avgRate, 3)
                : null;

            $check = 'Matches';
            $alert = null;
            if ($siteQty > 0 && $billQty + 0.001 < $siteQty) {
                $check = 'unbilled';
                $alert = round($siteQty - $billQty, 3).' still unbilled on site records';
            }
            if ($qtyImplied !== null && abs($qtyImplied - $billQty) > 0.5) {
                $diff = round($qtyImplied - $billQty, 3);
                $check = $diff > 0
                    ? $diff.' more in Tally'
                    : abs($diff).' less in Tally';
                if ($avgRate) {
                    $money = round(abs($diff) * $avgRate, 2);
                    $alert = $materials[$materialId]->name.': Tally differs by about ?'.$money.' vs cleared bills here.';
                }
            }

            $rows[] = [
                'material_id' => $materialId,
                'material' => $materials[$materialId]->name ?? 'Material #'.$materialId,
                'planned' => $plan ? (float) $plan->planned_qty : null,
                'recorded_on_site' => $siteQty,
                'billed' => $billQty,
                'amount_in_tally' => $tallyAmount,
                'avg_rate' => $avgRate,
                'qty_implied_by_tally' => $qtyImplied,
                'check' => $check,
                'alert' => $alert,
                'unit' => $plan?->unit ?? $materials[$materialId]->default_unit ?? null,
            ];
        }

        return $rows;
    }
}
