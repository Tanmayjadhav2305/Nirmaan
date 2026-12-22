<?php

namespace App\Http\Controllers;

use App\Http\Resources\DeliveryResource;
use App\Models\Delivery;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierBillDocument;
use App\Models\SupplierBillEvent;
use App\Models\SupplierBillLine;
use App\Models\User;
use App\Services\BillVerificationService;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\ProjectAccess;
use App\Support\Uploads;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplierBillController extends Controller
{
    /** Most invoice pages or photos on one bill. */
    private const MAX_DOCUMENTS = 10;

    public function __construct(private readonly BillVerificationService $verifier) {}

    public function index(Request $request): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null) {
            return $this->forbidden();
        }

        // Filters other than status also drive the tab counts, so the badges match the list.
        $filtered = SupplierBill::query()->where('project_id', $project->id);
        Listing::search($filtered, $request->string('q')->toString(), ['bill_no', 'supplier.name']);
        if ($request->filled('supplier_id')) {
            $filtered->where('supplier_id', $request->integer('supplier_id'));
        }
        if ($request->filled('from')) {
            $filtered->whereDate('bill_date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $filtered->whereDate('bill_date', '<=', $request->date('to'));
        }

        $query = (clone $filtered)
            ->with(['supplier:id,name', 'documents'])
            ->withCount('deliveries')
            ->orderByDesc('bill_date')
            ->orderByDesc('id');

        $status = $request->string('status')->toString();
        if (in_array($status, [
            SupplierBill::STATUS_PENDING,
            SupplierBill::STATUS_APPROVED,
            SupplierBill::STATUS_SENT_BACK,
            SupplierBill::STATUS_CANCELLED,
        ], true)) {
            $query->where('status', $status);
        }

        $counts = (clone $filtered)
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $page = $query->paginate(Listing::perPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (SupplierBill $bill) => $this->serializeBill($bill))->values(),
            'meta' => Listing::meta($page),
            'counts' => [
                'all' => (int) $counts->sum(),
                'pending' => (int) ($counts[SupplierBill::STATUS_PENDING] ?? 0),
                'approved' => (int) ($counts[SupplierBill::STATUS_APPROVED] ?? 0),
                'sent_back' => (int) ($counts[SupplierBill::STATUS_SENT_BACK] ?? 0),
                'cancelled' => (int) ($counts[SupplierBill::STATUS_CANCELLED] ?? 0),
            ],
        ]);
    }

    /** Suppliers that have deliveries in this project that can still go on a bill. */
    public function billableSuppliers(Request $request): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null) {
            return $this->forbidden();
        }

        $exceptBillId = $request->integer('bill_id') ?: null;

        $rows = Delivery::query()
            ->where('project_id', $project->id)
            ->billable($exceptBillId)
            ->selectRaw('supplier_id, COUNT(*) as deliveries_count, MIN(received_at) as oldest_at, MAX(received_at) as latest_at')
            ->groupBy('supplier_id')
            ->get();

        $names = Supplier::query()->whereIn('id', $rows->pluck('supplier_id'))->pluck('name', 'id');

        return response()->json([
            'data' => $rows
                ->map(fn ($row) => [
                    'id' => (int) $row->supplier_id,
                    'name' => $names[$row->supplier_id] ?? 'Supplier',
                    'deliveries_count' => (int) $row->deliveries_count,
                    'oldest_at' => $row->oldest_at ? Carbon::parse($row->oldest_at)->toIso8601String() : null,
                    'latest_at' => $row->latest_at ? Carbon::parse($row->latest_at)->toIso8601String() : null,
                ])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
        ]);
    }

    public function billableDeliveries(Request $request): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null) {
            return $this->forbidden();
        }

        $request->validate(['supplier_id' => ['required', 'integer']]);
        $exceptBillId = $request->integer('bill_id') ?: null;

        $deliveries = Delivery::query()
            ->with(['supplier', 'material', 'unloadLocation', 'logger', 'attachments'])
            ->where('project_id', $project->id)
            ->where('supplier_id', $request->integer('supplier_id'))
            ->billable($exceptBillId)
            ->orderBy('received_at')
            ->get();

        return response()->json([
            'data' => DeliveryResource::collection($deliveries)->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null) {
            return $this->forbidden();
        }

        $data = $this->validateBill($request, $project);

        return $this->guardConcurrency(function () use ($data, $project, $user, $request) {
            $bill = DB::transaction(function () use ($data, $project, $user, $request) {
                $bill = new SupplierBill([
                    'project_id' => $project->id,
                    'status' => SupplierBill::STATUS_PENDING,
                    'entered_by' => $user->id,
                ]);

                $this->persist($bill, $data, $project, $request);
                $this->log($bill, $user, SupplierBillEvent::ACTION_CREATED, null, $this->eventMeta($bill));

                return $bill;
            });

            return response()->json($this->detailPayload($bill->fresh()), 201);
        });
    }

    public function show(Request $request, SupplierBill $bill): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null || $bill->project_id !== $project->id) {
            return $this->forbidden();
        }

        return response()->json($this->detailPayload($bill));
    }

    /** Edit a pending or sent-back bill. A sent-back bill is resubmitted with the same bill number. */
    public function update(Request $request, SupplierBill $bill): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null || $bill->project_id !== $project->id) {
            return $this->forbidden();
        }

        if (! $bill->isOpen()) {
            return response()->json([
                'message' => $bill->status === SupplierBill::STATUS_APPROVED
                    ? 'Approved bills are read-only.'
                    : 'Cancelled bills cannot be edited. Create a new bill with a different number instead.',
            ], 422);
        }

        $wasSentBack = $bill->status === SupplierBill::STATUS_SENT_BACK;
        if ($wasSentBack) {
            // Resubmission keeps the same supplier and bill number.
            $request->merge(['supplier_id' => $bill->supplier_id, 'bill_no' => $bill->bill_no]);
        }

        $data = $this->validateBill($request, $project, $bill);

        return $this->guardConcurrency(function () use ($data, $project, $user, $request, $bill, $wasSentBack) {
            DB::transaction(function () use ($data, $project, $user, $request, $bill, $wasSentBack) {
                $locked = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isOpen()) {
                    throw ValidationException::withMessages(['status' => 'This bill was approved or cancelled by someone else and can no longer be edited.']);
                }

                $locked->fill([
                    'status' => SupplierBill::STATUS_PENDING,
                    'send_back_reason' => null,
                ]);
                $this->persist($locked, $data, $project, $request);
                $this->log(
                    $locked,
                    $user,
                    $wasSentBack ? SupplierBillEvent::ACTION_RESUBMITTED : SupplierBillEvent::ACTION_UPDATED,
                    null,
                    $this->eventMeta($locked),
                );
            });

            return response()->json([
                ...$this->detailPayload($bill->fresh()),
                'message' => $wasSentBack ? 'Bill corrected and resubmitted.' : 'Bill updated.',
            ]);
        });
    }

    public function approve(Request $request, SupplierBill $bill): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null || $bill->project_id !== $project->id) {
            return $this->forbidden();
        }

        DB::transaction(function () use ($bill, $user) {
            $locked = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== SupplierBill::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'Only pending bills can be approved.']);
            }

            $deliveryIds = $locked->deliveries()->pluck('deliveries.id')->all();
            $deliveries = Delivery::query()->whereIn('id', $deliveryIds)->lockForUpdate()->get();

            $alreadyBilled = $deliveries->where('status', Delivery::STATUS_BILLED)->pluck('number')->all();
            if ($alreadyBilled) {
                throw ValidationException::withMessages([
                    'deliveries' => 'Already billed: '.implode(', ', $alreadyBilled).'. Edit this bill and remove them.',
                ]);
            }

            $verification = $this->verifier->verify($locked);
            if (! $verification['can_approve']) {
                throw ValidationException::withMessages(['verification' => $verification['blocking']]);
            }

            $deliveries->each(function (Delivery $delivery) use ($user) {
                $delivery->lines()->update([
                    'status' => \App\Models\DeliveryLine::STATUS_BILLED,
                    'billed_via' => \App\Models\DeliveryLine::VIA_BILL,
                    'billed_by' => $user->id,
                    'billed_at' => now(),
                ]);
                $delivery->update(['status' => Delivery::STATUS_BILLED]);
            });

            $locked->update([
                'status' => SupplierBill::STATUS_APPROVED,
                'approved_amount' => $locked->billed_amount,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'checked_by' => $user->id,
                'checked_at' => now(),
            ]);

            $this->log($locked, $user, SupplierBillEvent::ACTION_APPROVED, null, [
                'amount' => (float) $locked->billed_amount,
                'deliveries' => $deliveries->pluck('number')->values()->all(),
                'warnings' => $verification['warnings'],
            ]);
        });

        return response()->json([
            ...$this->detailPayload($bill->fresh()),
            'message' => 'Bill approved. Linked deliveries are now billed.',
        ]);
    }

    public function sendBack(Request $request, SupplierBill $bill): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null || $bill->project_id !== $project->id) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        DB::transaction(function () use ($bill, $user, $data) {
            $locked = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== SupplierBill::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'Only pending bills can be sent back.']);
            }

            $locked->update([
                'status' => SupplierBill::STATUS_SENT_BACK,
                'send_back_reason' => $data['reason'],
                'checked_by' => $user->id,
                'checked_at' => now(),
            ]);

            $this->log($locked, $user, SupplierBillEvent::ACTION_SENT_BACK, $data['reason']);
        });

        return response()->json([
            ...$this->detailPayload($bill->fresh()),
            'message' => 'Bill sent back. Its deliveries stay not billed until it is corrected and approved.',
        ]);
    }

    /**
     * Withdraw an open bill. Its deliveries are released back to Not billed and can be
     * selected on another bill. The bill number stays reserved, and the reason is kept in history.
     */
    public function cancel(Request $request, SupplierBill $bill): JsonResponse
    {
        [$user, $project] = $this->authorizeAccounts($request);
        if ($user === null || $bill->project_id !== $project->id) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        DB::transaction(function () use ($bill, $user, $data) {
            $locked = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending or sent back bills can be cancelled. Approved bills stay on record.',
                ]);
            }

            $released = $locked->deliveries()->pluck('deliveries.number')->values()->all();
            $locked->deliveries()->detach();
            $locked->update([
                'status' => SupplierBill::STATUS_CANCELLED,
                'send_back_reason' => null,
            ]);

            $this->log($locked, $user, SupplierBillEvent::ACTION_CANCELLED, $data['reason'], [
                'released_deliveries' => $released,
            ]);
        });

        return response()->json([
            ...$this->detailPayload($bill->fresh()),
            'message' => 'Bill cancelled. Its deliveries are available to bill again.',
        ]);
    }

    /**
     * @return array{0: ?User, 1: ?Project}
     */
    private function authorizeAccounts(Request $request): array
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return [null, $project];
        }

        return [$user, $project];
    }

    private function forbidden(): JsonResponse
    {
        return response()->json(['message' => 'You do not have permission for this action.'], 403);
    }

    private function validateBill(Request $request, Project $project, ?SupplierBill $bill = null): array
    {
        $unique = Rule::unique('supplier_bills', 'bill_no')->where(fn ($q) => $q
            ->where('project_id', $project->id)
            ->where('supplier_id', $request->integer('supplier_id')));

        if ($bill) {
            $unique->ignore($bill->id);
        }

        return $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'bill_no' => ['required', 'string', 'max:64', $unique],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'gst_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'delivery_ids' => ['required', 'array', 'min:1'],
            'delivery_ids.*' => ['required', 'integer', 'distinct'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.material_id' => ['required', 'integer'],
            'lines.*.unit' => ['required', 'string', 'max:32'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.rate_on_bill' => ['required', 'numeric', 'gt:0'],
            // `invoice` (one file) is still accepted for older clients.
            'invoice' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:10240'],
            'invoices' => ['nullable', 'array', 'max:'.self::MAX_DOCUMENTS],
            'invoices.*' => ['file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:10240'],
            'remove_document_ids' => ['nullable', 'array'],
            'remove_document_ids.*' => ['integer'],
        ], [
            'invoices.max' => 'You can attach up to '.self::MAX_DOCUMENTS.' invoice files.',
            'bill_no.unique' => 'This bill number already exists for this supplier in this project.',
            'delivery_ids.required' => 'Select at least one delivery.',
            'bill_date.before_or_equal' => 'Bill date cannot be in the future.',
        ]);
    }

    /**
     * Validates the selected deliveries under row locks, then writes the bill, its
     * delivery links and lines. Must run inside a transaction.
     */
    private function persist(SupplierBill $bill, array $data, Project $project, Request $request): void
    {
        $ids = array_map('intval', $data['delivery_ids']);
        $supplierId = (int) $data['supplier_id'];

        $deliveries = Delivery::query()
            ->with(['material', 'lines'])
            ->whereIn('id', $ids)
            ->lockForUpdate()
            ->get();

        if ($deliveries->count() !== count($ids)) {
            throw ValidationException::withMessages(['delivery_ids' => 'Some selected deliveries no longer exist.']);
        }

        foreach ($deliveries as $delivery) {
            if ($delivery->project_id !== $project->id) {
                throw ValidationException::withMessages(['delivery_ids' => "{$delivery->number} belongs to another project."]);
            }
            if ($delivery->supplier_id !== $supplierId) {
                throw ValidationException::withMessages(['delivery_ids' => "{$delivery->number} is from a different supplier."]);
            }
            if ($delivery->status !== Delivery::STATUS_NOT_BILLED) {
                throw ValidationException::withMessages(['delivery_ids' => "{$delivery->number} is already billed."]);
            }
            if ($delivery->lines->count() > 1) {
                throw ValidationException::withMessages([
                    'delivery_ids' => "{$delivery->number} has several materials. Mark it billed on the Deliveries page.",
                ]);
            }
            if ($delivery->lines->contains(fn ($line) => $line->status === \App\Models\DeliveryLine::STATUS_BILLED)) {
                throw ValidationException::withMessages([
                    'delivery_ids' => "{$delivery->number} already has billed materials. Mark the rest on the Deliveries page.",
                ]);
            }
        }

        $heldElsewhere = DB::table('bill_delivery')
            ->join('supplier_bills', 'supplier_bills.id', '=', 'bill_delivery.supplier_bill_id')
            ->join('deliveries', 'deliveries.id', '=', 'bill_delivery.delivery_id')
            ->whereIn('bill_delivery.delivery_id', $ids)
            ->when($bill->exists, fn ($q) => $q->where('bill_delivery.supplier_bill_id', '!=', $bill->id))
            ->get(['deliveries.number', 'supplier_bills.bill_no']);

        if ($heldElsewhere->isNotEmpty()) {
            $first = $heldElsewhere->first();
            throw ValidationException::withMessages([
                'delivery_ids' => "{$first->number} is already on bill {$first->bill_no}.",
            ]);
        }

        $groups = BillVerificationService::groupDeliveries($deliveries);
        $lines = [];
        foreach ($data['lines'] as $line) {
            $key = BillVerificationService::groupKey((int) $line['material_id'], (string) $line['unit']);
            if (! isset($groups[$key])) {
                throw ValidationException::withMessages([
                    'lines' => 'Each invoice line must match a material and unit from the selected deliveries.',
                ]);
            }
            if (isset($lines[$key])) {
                throw ValidationException::withMessages(['lines' => "{$groups[$key]['material']} ({$groups[$key]['unit']}) is entered twice."]);
            }
            $lines[$key] = $line;
        }
        foreach ($groups as $key => $group) {
            if (! isset($lines[$key])) {
                throw ValidationException::withMessages([
                    'lines' => "Enter invoice quantity and rate for {$group['material']} ({$group['unit']}).",
                ]);
            }
        }

        $subtotal = 0.0;
        foreach ($lines as $line) {
            $subtotal += round((float) $line['qty'] * (float) $line['rate_on_bill'], 2);
        }

        $tz = config('app.timezone');
        $dates = $deliveries->map(fn (Delivery $d) => $d->received_at->copy()->setTimezone($tz)->toDateString());

        $bill->fill([
            'supplier_id' => $supplierId,
            'bill_no' => trim($data['bill_no']),
            'bill_date' => $data['bill_date'],
            'period_from' => $dates->min(),
            'period_to' => $dates->max(),
            'gst_pct' => $data['gst_pct'],
            'billed_amount' => round($subtotal * (1 + ((float) $data['gst_pct'] / 100)), 2),
            'approved_amount' => null,
            'saved_amount' => null,
        ]);
        $bill->save();

        $synced = $bill->deliveries()->sync($ids);
        if ($synced['attached'] !== [] || $synced['detached'] !== []) {
            $numbers = fn (array $deliveryIds) => Delivery::query()->whereKey($deliveryIds)->orderBy('id')->pluck('number')->all();
            Audit::record(
                $bill,
                'deliveries_changed',
                $synced['detached'] !== [] ? ['removed_deliveries' => $numbers($synced['detached'])] : null,
                $synced['attached'] !== [] ? ['added_deliveries' => $numbers($synced['attached'])] : null,
            );
        }

        // Update lines in place so the audit trail shows real changes, not delete + re-create.
        $existing = $bill->lines()->get()->keyBy(
            fn (SupplierBillLine $l) => BillVerificationService::groupKey((int) $l->material_id, (string) $l->unit),
        );
        foreach ($lines as $key => $line) {
            $values = [
                'material_id' => (int) $line['material_id'],
                'qty' => $line['qty'],
                'delivered_qty' => $groups[$key]['delivered_qty'],
                'unit' => $groups[$key]['unit'],
                'rate_on_bill' => $line['rate_on_bill'],
                'amount' => round((float) $line['qty'] * (float) $line['rate_on_bill'], 2),
            ];
            if ($existing->has($key)) {
                $existing->pull($key)->update($values);
            } else {
                SupplierBillLine::query()->create(['supplier_bill_id' => $bill->id, ...$values]);
            }
        }
        $existing->each(fn (SupplierBillLine $stale) => $stale->delete());

        $this->syncDocuments($bill, $request, $data['remove_document_ids'] ?? []);
    }

    /** Drop the pages the user removed, then add the new ones. */
    private function syncDocuments(SupplierBill $bill, Request $request, array $removeIds): void
    {
        $uploads = Uploads::many($request, 'invoice', 'invoices');

        $remove = $bill->documents()->whereIn('id', array_map('intval', $removeIds))->get();
        $kept = $bill->documents()->count() - $remove->count();

        if ($kept + count($uploads) > self::MAX_DOCUMENTS) {
            throw ValidationException::withMessages([
                'invoices' => 'A bill can have up to '.self::MAX_DOCUMENTS.' invoice files.',
            ]);
        }

        foreach ($remove as $document) {
            $document->delete();
            Storage::disk($document->disk)->delete($document->path);
        }

        foreach ($uploads as $file) {
            $bill->documents()->create([
                'path' => $file->store("bills/{$bill->id}", 'public'),
                'disk' => 'public',
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            ]);
        }
    }

    private function guardConcurrency(callable $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'One of these deliveries was just added to another bill, or this bill number was just used. Reload and try again.',
            ], 409);
        }
    }

    private function log(SupplierBill $bill, User $user, string $action, ?string $note = null, ?array $meta = null): void
    {
        SupplierBillEvent::query()->create([
            'supplier_bill_id' => $bill->id,
            'user_id' => $user->id,
            'action' => $action,
            'note' => $note,
            'meta' => $meta,
        ]);
    }

    private function eventMeta(SupplierBill $bill): array
    {
        return [
            'bill_no' => $bill->bill_no,
            'amount' => (float) $bill->billed_amount,
            'deliveries' => $bill->deliveries()->pluck('number')->values()->all(),
        ];
    }

    private function detailPayload(SupplierBill $bill): array
    {
        $bill->load([
            'supplier',
            'lines.material',
            'deliveries' => fn ($q) => $q->orderBy('received_at'),
            'deliveries.material',
            'deliveries.supplier',
            'deliveries.logger',
            'deliveries.attachments',
            'events.user:id,name',
            'documents',
            'enterer:id,name',
            'approver:id,name',
        ])->loadCount('deliveries');

        return [
            'data' => $this->serializeBill($bill),
            'verification' => $this->verifier->verify($bill),
            'deliveries' => DeliveryResource::collection($bill->deliveries)->resolve(),
            'events' => $bill->events->map(fn (SupplierBillEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'note' => $event->note,
                'meta' => $event->meta,
                'user' => $event->user?->name,
                'at' => $event->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function serializeBill(SupplierBill $bill): array
    {
        return [
            'id' => $bill->id,
            'bill_no' => $bill->bill_no,
            'bill_date' => $bill->bill_date?->toDateString(),
            'deliveries_from' => $bill->period_from?->toDateString(),
            'deliveries_to' => $bill->period_to?->toDateString(),
            'gst_pct' => (float) $bill->gst_pct,
            'billed_amount' => (float) $bill->billed_amount,
            'approved_amount' => $bill->approved_amount !== null ? (float) $bill->approved_amount : null,
            'status' => $bill->status,
            'send_back_reason' => $bill->send_back_reason,
            'documents' => $bill->documents->map(fn (SupplierBillDocument $d) => [
                'id' => $d->id,
                'url' => $d->url,
                'name' => $d->original_name,
                'is_pdf' => $d->isPdf(),
            ])->values(),
            'deliveries_count' => $bill->deliveries_count ?? $bill->deliveries()->count(),
            'entered_by' => $bill->relationLoaded('enterer') ? $bill->enterer?->name : null,
            'approved_by' => $bill->relationLoaded('approver') ? $bill->approver?->name : null,
            'approved_at' => $bill->approved_at?->toIso8601String(),
            'created_at' => $bill->created_at?->toIso8601String(),
            'supplier' => $bill->relationLoaded('supplier') && $bill->supplier ? [
                'id' => $bill->supplier->id,
                'name' => $bill->supplier->name,
            ] : null,
            'lines' => $bill->relationLoaded('lines') ? $bill->lines->map(fn (SupplierBillLine $line) => [
                'material_id' => $line->material_id,
                'material' => $line->material?->name,
                'qty' => (float) $line->qty,
                'delivered_qty' => $line->delivered_qty !== null ? (float) $line->delivered_qty : null,
                'unit' => $line->unit,
                'rate_on_bill' => (float) $line->rate_on_bill,
                'amount' => (float) $line->amount,
            ])->values() : [],
        ];
    }
}
