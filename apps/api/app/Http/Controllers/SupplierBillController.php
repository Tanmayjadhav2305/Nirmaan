<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Role;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use App\Services\BillMatchingService;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierBillController extends Controller
{
    public function __construct(private readonly BillMatchingService $matcher) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $query = SupplierBill::query()
            ->with(['supplier:id,name'])
            ->withCount('deliveries')
            ->where('project_id', $project->id)
            ->orderByDesc('bill_date');

        $status = $request->string('status');
        if ($status === 'to_check') {
            $query->where('status', SupplierBill::STATUS_TO_CHECK);
        } elseif ($status === 'cleared') {
            $query->whereIn('status', [
                SupplierBill::STATUS_READY_FOR_TALLY,
                SupplierBill::STATUS_POSTED_IN_TALLY,
            ]);
        } elseif ($status === 'sent_back') {
            $query->where('status', SupplierBill::STATUS_SENT_BACK);
        }

        $bills = $query->get()->map(fn (SupplierBill $bill) => $this->serializeBill($bill));

        $counts = [
            'all' => SupplierBill::query()->where('project_id', $project->id)->count(),
            'to_check' => SupplierBill::query()->where('project_id', $project->id)->where('status', SupplierBill::STATUS_TO_CHECK)->count(),
            'cleared' => SupplierBill::query()->where('project_id', $project->id)->whereIn('status', [SupplierBill::STATUS_READY_FOR_TALLY, SupplierBill::STATUS_POSTED_IN_TALLY])->count(),
            'sent_back' => SupplierBill::query()->where('project_id', $project->id)->where('status', SupplierBill::STATUS_SENT_BACK)->count(),
        ];

        return response()->json(['data' => $bills, 'counts' => $counts]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'bill_no' => ['required', 'string', 'max:64'],
            'bill_date' => ['required', 'date'],
            'period_from' => ['required', 'date'],
            'period_to' => ['required', 'date', 'after_or_equal:period_from'],
            'gst_pct' => ['required', 'numeric', 'min:0'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.material_id' => ['required', 'exists:materials,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit' => ['required', 'string', 'max:32'],
            'lines.*.rate_on_bill' => ['required', 'numeric', 'gt:0'],
            'bill_photo' => ['nullable', 'image', 'max:10240'],
        ]);

        $bill = DB::transaction(function () use ($data, $project, $user, $request) {
            $subtotal = 0.0;
            foreach ($data['lines'] as $line) {
                $subtotal += ((float) $line['qty']) * ((float) $line['rate_on_bill']);
            }
            $billed = round($subtotal * (1 + ((float) $data['gst_pct'] / 100)), 2);

            $bill = SupplierBill::query()->create([
                'project_id' => $project->id,
                'supplier_id' => $data['supplier_id'],
                'bill_no' => $data['bill_no'],
                'bill_date' => $data['bill_date'],
                'period_from' => $data['period_from'],
                'period_to' => $data['period_to'],
                'gst_pct' => $data['gst_pct'],
                'billed_amount' => $billed,
                'status' => SupplierBill::STATUS_TO_CHECK,
                'entered_by' => $user->id,
            ]);

            foreach ($data['lines'] as $line) {
                $amount = round(((float) $line['qty']) * ((float) $line['rate_on_bill']), 2);
                SupplierBillLine::query()->create([
                    'supplier_bill_id' => $bill->id,
                    'material_id' => $line['material_id'],
                    'qty' => $line['qty'],
                    'unit' => $line['unit'],
                    'rate_on_bill' => $line['rate_on_bill'],
                    'amount' => $amount,
                ]);
            }

            if ($request->hasFile('bill_photo')) {
                $path = $request->file('bill_photo')->store("bills/{$bill->id}", 'public');
                $bill->update(['bill_photo_path' => $path]);
            }

            return $bill;
        });

        $analysis = $this->matcher->analyze($bill->fresh(['lines', 'supplier']));

        return response()->json([
            'data' => $this->serializeBill($bill->fresh(['supplier', 'lines.material'])->loadCount('deliveries')),
            'match' => $this->serializeMatch($analysis),
        ], 201);
    }

    public function show(Request $request, SupplierBill $bill): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($bill->project_id !== $project->id || ! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $bill->load(['supplier', 'lines.material', 'deliveries.attachments'])->loadCount('deliveries');
        $analysis = $this->matcher->analyze($bill);

        return response()->json([
            'data' => $this->serializeBill($bill),
            'match' => $this->serializeMatch($analysis),
        ]);
    }

    public function approveAtAgreed(Request $request, SupplierBill $bill): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($bill->project_id !== $project->id || ! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        if ($bill->status !== SupplierBill::STATUS_TO_CHECK) {
            return response()->json(['message' => 'Bill is not awaiting check.'], 422);
        }

        $analysis = $this->matcher->analyze($bill);

        if (! $analysis['qty_ok']) {
            return response()->json(['message' => 'Quantity does not match deliveries. Send back or fix the bill.'], 422);
        }

        DB::transaction(function () use ($bill, $analysis, $user) {
            $ids = $analysis['deliveries']->pluck('id')->all();
            $bill->deliveries()->sync($ids);
            Delivery::query()->whereIn('id', $ids)->update(['status' => Delivery::STATUS_BILLED]);

            $bill->update([
                'status' => SupplierBill::STATUS_READY_FOR_TALLY,
                'approved_amount' => $analysis['payable_at_agreed'],
                'saved_amount' => max(0, $analysis['saved_if_agreed']),
                'checked_by' => $user->id,
                'checked_at' => now(),
            ]);
        });

        $bill->refresh()->load(['supplier', 'lines.material'])->loadCount('deliveries');

        return response()->json(['data' => $this->serializeBill($bill)]);
    }

    public function sendBack(Request $request, SupplierBill $bill): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($bill->project_id !== $project->id || ! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $bill->update([
            'status' => SupplierBill::STATUS_SENT_BACK,
            'send_back_reason' => $data['reason'],
            'checked_by' => $user->id,
            'checked_at' => now(),
        ]);

        return response()->json(['data' => $this->serializeBill($bill->fresh(['supplier'])->loadCount('deliveries'))]);
    }

    private function serializeBill(SupplierBill $bill): array
    {
        return [
            'id' => $bill->id,
            'bill_no' => $bill->bill_no,
            'bill_date' => $bill->bill_date?->toDateString(),
            'period_from' => $bill->period_from?->toDateString(),
            'period_to' => $bill->period_to?->toDateString(),
            'gst_pct' => (float) $bill->gst_pct,
            'billed_amount' => (float) $bill->billed_amount,
            'approved_amount' => $bill->approved_amount !== null ? (float) $bill->approved_amount : null,
            'saved_amount' => $bill->saved_amount !== null ? (float) $bill->saved_amount : null,
            'status' => $bill->status,
            'send_back_reason' => $bill->send_back_reason,
            'bill_photo_url' => $bill->bill_photo_url,
            'deliveries_count' => $bill->deliveries_count ?? $bill->deliveries()->count(),
            'supplier' => $bill->relationLoaded('supplier') ? [
                'id' => $bill->supplier->id,
                'name' => $bill->supplier->name,
            ] : null,
            'lines' => $bill->relationLoaded('lines') ? $bill->lines->map(fn (SupplierBillLine $line) => [
                'material_id' => $line->material_id,
                'material' => $line->material?->name,
                'qty' => (float) $line->qty,
                'unit' => $line->unit,
                'rate_on_bill' => (float) $line->rate_on_bill,
                'amount' => (float) $line->amount,
            ])->values() : [],
        ];
    }

    private function serializeMatch(array $analysis): array
    {
        return [
            'qty_on_bill' => $analysis['qty_on_bill'],
            'qty_matched' => $analysis['qty_matched'],
            'qty_ok' => $analysis['qty_ok'],
            'agreed_rate' => $analysis['agreed_rate'],
            'bill_rate' => $analysis['bill_rate'],
            'rate_ok' => $analysis['rate_ok'],
            'payable_at_agreed' => $analysis['payable_at_agreed'],
            'billed_total' => $analysis['billed_total'],
            'saved_if_agreed' => $analysis['saved_if_agreed'],
            'deliveries' => $analysis['deliveries']->map(fn (Delivery $d) => [
                'id' => $d->id,
                'number' => $d->number,
                'quantity' => (float) $d->quantity,
                'unit' => $d->unit,
                'received_at' => $d->received_at?->toIso8601String(),
                'vehicle_no' => $d->vehicle_no,
                'challan_no' => $d->challan_no,
            ])->values(),
        ];
    }
}
