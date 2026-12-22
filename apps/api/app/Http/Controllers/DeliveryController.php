<?php

namespace App\Http\Controllers;

use App\Http\Resources\DeliveryResource;
use App\Models\AgreedRate;
use App\Models\Delivery;
use App\Models\DeliveryAttachment;
use App\Models\DeliveryLine;
use App\Models\Material;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\UnloadLocation;
use App\Models\User;
use App\Support\ProjectAccess;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeliveryController extends Controller
{
    /** Most photos of one kind (material or challan) on a single delivery. */
    private const MAX_PHOTOS = 8;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC, Role::GJ, Role::RM)) {
            return response()->json(['message' => 'Your role cannot view deliveries.'], 403);
        }

        $request->validate([
            'billing' => ['nullable', Rule::in([Delivery::STATUS_NOT_BILLED, Delivery::STATUS_BILLED])],
            'supplier_id' => ['nullable', 'integer'],
            'material_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = Delivery::query()
            ->with(['supplier', 'material', 'lines.material', 'unloadLocation', 'logger', 'bills:id,bill_no,status'])
            ->withCount('attachments')
            ->where('project_id', $project->id)
            ->orderByDesc('received_at');

        $billing = $request->string('billing')->toString() ?: $request->string('status')->toString();
        if (in_array($billing, [Delivery::STATUS_NOT_BILLED, Delivery::STATUS_BILLED], true)) {
            $query->where('status', $billing);
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }

        if ($request->filled('material_id')) {
            $materialId = $request->integer('material_id');
            $query->where(function ($builder) use ($materialId) {
                $builder->where('material_id', $materialId)
                    ->orWhereHas('lines', fn ($line) => $line->where('material_id', $materialId));
            });
        }

        $tz = config('app.timezone');
        if ($request->filled('from')) {
            $query->where('received_at', '>=', Carbon::parse($request->string('from')->toString(), $tz)->startOfDay());
        }
        if ($request->filled('to')) {
            $query->where('received_at', '<=', Carbon::parse($request->string('to')->toString(), $tz)->endOfDay());
        }

        if ($request->filled('q')) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $q = '%'.$request->string('q')->trim()->toString().'%';
            $query->where(function ($builder) use ($q, $like) {
                $builder->where('number', $like, $q)
                    ->orWhere('vehicle_no', $like, $q)
                    ->orWhere('challan_no', $like, $q)
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', $like, $q))
                    ->orWhereHas('material', fn ($m) => $m->where('name', $like, $q))
                    ->orWhereHas('lines.material', fn ($m) => $m->where('name', $like, $q));
            });
        }

        if ($request->string('filter')->toString() === 'this_week') {
            $query->where('received_at', '>=', now()->startOfWeek());
        }

        $deliveries = $query->paginate(min(max((int) $request->integer('per_page', 25), 1), 100));

        // One grouped query instead of N per-material sums
        $receivedByMaterial = $this->receivedByMaterial($project->id);

        $summaries = $this->hidesPlannedQty($user)
            ? collect()
            : $this->materialSummaries($project->id, $receivedByMaterial);

        return response()->json([
            'project' => ['id' => $project->id, 'name' => $project->name],
            'summaries' => $summaries,
            'data' => DeliveryResource::collection($deliveries)->resolve(),
            'meta' => [
                'current_page' => $deliveries->currentPage(),
                'last_page' => $deliveries->lastPage(),
                'total' => $deliveries->total(),
            ],
        ]);
    }

    public function show(Request $request, Delivery $delivery): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($delivery->project_id !== $project->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        if (! $user->hasRole(Role::KS, Role::MC, Role::GJ, Role::RM)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $delivery->load(['supplier', 'material', 'lines.material', 'unloadLocation', 'logger', 'attachments', 'bills:id,bill_no,status']);
        $this->attachSuggestedRates($delivery);

        return response()->json([
            'data' => new DeliveryResource($delivery),
        ]);
    }

    /** Owner and accounts tick received materials as billed. Planned qty already dropped when logged. */
    public function tick(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Only accounts and the owner can mark deliveries billed.'], 403);
        }

        $data = $request->validate([
            'line_ids' => ['required', 'array', 'min:1', 'max:50'],
            'line_ids.*' => ['integer', 'distinct'],
        ]);

        $ids = array_map('intval', $data['line_ids']);

        $updated = DB::transaction(function () use ($ids, $project, $user) {
            $lines = DeliveryLine::query()
                ->with(['material', 'delivery'])
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            if ($lines->count() !== count($ids)) {
                throw ValidationException::withMessages(['line_ids' => 'Some selected materials no longer exist.']);
            }

            $missing = [];
            foreach ($lines as $line) {
                $delivery = $line->delivery;
                if (! $delivery || $delivery->project_id !== $project->id) {
                    throw ValidationException::withMessages(['line_ids' => 'A selected material is not on this project.']);
                }
                if ($line->status === DeliveryLine::STATUS_BILLED) {
                    throw ValidationException::withMessages([
                        'line_ids' => ($line->material?->name ?? 'A material').' on '.$delivery->number.' is already billed.',
                    ]);
                }

                $onDate = $delivery->received_at?->toDateString() ?? now()->toDateString();
                $rate = AgreedRate::rateFor(
                    $project->id,
                    (int) $delivery->supplier_id,
                    (int) $line->material_id,
                    (string) $line->unit,
                    $onDate,
                );
                if ($rate === null) {
                    $missing[] = ($line->material?->name ?? 'Material').' ('.$line->unit.')';
                    continue;
                }

                $line->update([
                    'status' => DeliveryLine::STATUS_BILLED,
                    'billed_via' => DeliveryLine::VIA_TICK,
                    'rate' => $rate,
                    'amount' => round((float) $line->quantity * $rate, 2),
                    'billed_by' => $user->id,
                    'billed_at' => now(),
                ]);
            }

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'line_ids' => 'Set an agreed rate before billing: '.implode(', ', $missing).'.',
                ]);
            }

            $deliveryIds = $lines->pluck('delivery_id')->unique()->all();
            Delivery::query()->whereIn('id', $deliveryIds)->get()->each->refreshBillingStatus();

            return Delivery::query()
                ->with(['supplier', 'material', 'lines.material', 'unloadLocation', 'logger', 'attachments', 'bills:id,bill_no,status'])
                ->whereIn('id', $deliveryIds)
                ->get();
        });

        return response()->json([
            'data' => DeliveryResource::collection($updated)->resolve(),
            'message' => 'Marked billed. Amounts are on the expense register.',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::GJ, Role::MC)) {
            return response()->json(['message' => 'Only site supervisors can log deliveries.'], 403);
        }

        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            // Older app builds still send one material on the delivery itself.
            'material_id' => ['required_without:lines', 'nullable', 'exists:materials,id'],
            'quantity' => ['required_without:lines', 'nullable', 'numeric', 'gt:0'],
            'unit' => ['required_without:lines', 'nullable', 'string', 'max:32'],
            'lines' => ['required_without:material_id', 'nullable', 'array', 'min:1', 'max:20'],
            'lines.*.material_id' => ['required', 'exists:materials,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit' => ['required', 'string', 'max:32'],
            'vehicle_no' => ['nullable', 'string', 'max:64'],
            'challan_no' => ['nullable', 'string', 'max:64'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'unload_location_id' => [
                'nullable',
                Rule::exists('unload_locations', 'id')->where('project_id', $project->id),
            ],
            'received_at' => ['nullable', 'date'],
            'gps_inside_boundary' => ['nullable', 'boolean'],
            'gps_meta' => ['nullable', 'array'],
            // Single-file keys are still accepted so older app builds keep working.
            'material_photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'challan_photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'material_photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'material_photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'challan_photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'challan_photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
        ], [
            'material_photos.max' => 'You can attach up to '.self::MAX_PHOTOS.' material photos.',
            'challan_photos.max' => 'You can attach up to '.self::MAX_PHOTOS.' challan photos.',
        ]);

        $lines = $this->normalizedLines($data);

        $materialPhotos = Uploads::many($request, 'material_photo', 'material_photos');
        $challanPhotos = Uploads::many($request, 'challan_photo', 'challan_photos');

        if (count($materialPhotos) > self::MAX_PHOTOS || count($challanPhotos) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages([
                'photos' => 'You can attach up to '.self::MAX_PHOTOS.' photos of each kind.',
            ]);
        }

        $first = $lines[0];

        $delivery = DB::transaction(function () use ($data, $lines, $first, $project, $user, $materialPhotos, $challanPhotos) {
            $delivery = Delivery::query()->create([
                'project_id' => $project->id,
                'number' => 'TMP-'.Str::uuid()->toString(),
                'supplier_id' => $data['supplier_id'],
                'material_id' => $first['material_id'],
                'quantity' => $first['quantity'],
                'unit' => $first['unit'],
                'vehicle_no' => $data['vehicle_no'] ?? null,
                'challan_no' => $data['challan_no'] ?? null,
                'remarks' => isset($data['remarks']) ? (trim($data['remarks']) ?: null) : null,
                'unload_location_id' => $data['unload_location_id'] ?? null,
                'logged_by' => $user->id,
                'received_at' => $data['received_at'] ?? now(),
                'status' => Delivery::STATUS_NOT_BILLED,
                'gps_inside_boundary' => $data['gps_inside_boundary'] ?? null,
                'gps_meta' => $data['gps_meta'] ?? null,
            ]);

            // Derived from the row id so concurrent saves can never collide.
            $delivery->update(['number' => 'DL-'.str_pad((string) $delivery->id, 4, '0', STR_PAD_LEFT)]);

            foreach (array_slice($lines, 1) as $line) {
                $delivery->lines()->create([
                    'material_id' => $line['material_id'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'],
                    'status' => DeliveryLine::STATUS_NOT_BILLED,
                ]);
            }

            foreach ($materialPhotos as $file) {
                DeliveryAttachment::query()->create([
                    'delivery_id' => $delivery->id,
                    'type' => DeliveryAttachment::TYPE_MATERIAL_PHOTO,
                    'path' => $file->store("deliveries/{$delivery->id}", 'public'),
                    'disk' => 'public',
                    'meta' => $data['gps_meta'] ?? null,
                ]);
            }

            foreach ($challanPhotos as $file) {
                DeliveryAttachment::query()->create([
                    'delivery_id' => $delivery->id,
                    'type' => DeliveryAttachment::TYPE_CHALLAN,
                    'path' => $file->store("deliveries/{$delivery->id}", 'public'),
                    'disk' => 'public',
                ]);
            }

            return $delivery;
        });

        $delivery->load(['supplier', 'material', 'lines.material', 'unloadLocation', 'logger', 'attachments']);

        $plan = ProjectMaterialPlan::query()
            ->where('project_id', $project->id)
            ->where('material_id', $delivery->material_id)
            ->first();

        $received = (float) ($this->receivedByMaterial($project->id)[$delivery->material_id] ?? 0);

        return response()->json([
            'data' => new DeliveryResource($delivery),
            'progress' => [
                'material' => $delivery->material->name,
                'unit' => $delivery->unit,
                'received' => $received,
                'planned' => $plan && ! $this->hidesPlannedQty($user) ? (float) $plan->planned_qty : null,
            ],
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{material_id: int, quantity: float, unit: string}>
     */
    private function normalizedLines(array $data): array
    {
        $raw = ! empty($data['lines'])
            ? $data['lines']
            : [[
                'material_id' => $data['material_id'],
                'quantity' => $data['quantity'],
                'unit' => $data['unit'],
            ]];

        $lines = [];
        $seen = [];
        foreach ($raw as $index => $line) {
            $materialId = (int) $line['material_id'];
            if (isset($seen[$materialId])) {
                throw ValidationException::withMessages([
                    'lines' => 'Same material appears twice. Combine the quantities.',
                ]);
            }
            $seen[$materialId] = true;
            $lines[] = [
                'material_id' => $materialId,
                'quantity' => (float) $line['quantity'],
                'unit' => trim((string) $line['unit']),
            ];
            unset($index);
        }

        return $lines;
    }

    /** Site supervisors log what arrived; they must not see the planned order quantity. */
    private function hidesPlannedQty(User $user): bool
    {
        return $user->hasRole(Role::GJ) && ! $user->hasRole(Role::MC, Role::KS);
    }

    /**
     * Planned vs received per material, with ₹ from agreed rates.
     * Received value uses each delivery's supplier rate when set; remaining uses the latest rate for that material+unit.
     *
     * @param  \Illuminate\Support\Collection<int|string, mixed>  $receivedByMaterial
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function materialSummaries(int $projectId, $receivedByMaterial)
    {
        $rates = AgreedRate::query()
            ->where('project_id', $projectId)
            ->orderByDesc('applies_from')
            ->orderByDesc('id')
            ->get(['supplier_id', 'material_id', 'unit', 'rate']);

        $rateBySupplier = [];
        $latestByMaterialUnit = [];
        foreach ($rates as $rate) {
            $unitKey = Str::lower(trim($rate->unit));
            $supplierKey = $rate->supplier_id.'|'.$rate->material_id.'|'.$unitKey;
            if (! isset($rateBySupplier[$supplierKey])) {
                $rateBySupplier[$supplierKey] = (float) $rate->rate;
            }
            $materialKey = $rate->material_id.'|'.$unitKey;
            if (! isset($latestByMaterialUnit[$materialKey])) {
                $latestByMaterialUnit[$materialKey] = (float) $rate->rate;
            }
        }

        $receivedAmountByMaterial = [];
        $deliveryLines = DeliveryLine::query()
            ->with('delivery:id,supplier_id,project_id')
            ->whereHas('delivery', fn ($d) => $d->where('project_id', $projectId))
            ->get(['id', 'delivery_id', 'material_id', 'quantity', 'unit']);

        foreach ($deliveryLines as $line) {
            $unitKey = Str::lower(trim($line->unit));
            $supplierId = $line->delivery?->supplier_id;
            $supplierKey = $supplierId.'|'.$line->material_id.'|'.$unitKey;
            $materialKey = $line->material_id.'|'.$unitKey;
            $rate = $rateBySupplier[$supplierKey] ?? $latestByMaterialUnit[$materialKey] ?? null;
            if ($rate === null) {
                continue;
            }
            $receivedAmountByMaterial[$line->material_id] =
                ($receivedAmountByMaterial[$line->material_id] ?? 0) + ((float) $line->quantity * $rate);
        }

        return ProjectMaterialPlan::query()
            ->with('material:id,name')
            ->where('project_id', $projectId)
            ->get()
            ->map(function (ProjectMaterialPlan $plan) use ($receivedByMaterial, $receivedAmountByMaterial, $latestByMaterialUnit) {
                $unitKey = Str::lower(trim($plan->unit));
                $materialKey = $plan->material_id.'|'.$unitKey;
                $refRate = $latestByMaterialUnit[$materialKey] ?? null;
                $planned = (float) $plan->planned_qty;
                $received = (float) ($receivedByMaterial[$plan->material_id] ?? 0);
                $remainingQty = max(0, $planned - $received);

                $receivedAmount = array_key_exists($plan->material_id, $receivedAmountByMaterial)
                    ? round($receivedAmountByMaterial[$plan->material_id], 2)
                    : ($refRate !== null ? round($received * $refRate, 2) : null);

                return [
                    'material_id' => $plan->material_id,
                    'material' => $plan->material->name,
                    'unit' => $plan->unit,
                    'planned' => $planned,
                    'received' => $received,
                    'rate' => $refRate,
                    'received_amount' => $receivedAmount,
                    'remaining_amount' => $refRate !== null ? round($remainingQty * $refRate, 2) : null,
                    'planned_amount' => $refRate !== null ? round($planned * $refRate, 2) : null,
                ];
            });
    }

    public function masters(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        $receivedByMaterial = $this->receivedByMaterial($project->id);

        return response()->json([
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'materials' => Material::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'default_unit']),
            'unload_locations' => UnloadLocation::query()
                ->where('project_id', $project->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'plans' => $this->hidesPlannedQty($user)
                ? []
                : ProjectMaterialPlan::query()
                    ->with('material:id,name')
                    ->where('project_id', $project->id)
                    ->get()
                    ->map(fn (ProjectMaterialPlan $plan) => [
                        'material_id' => $plan->material_id,
                        'material' => $plan->material->name,
                        'planned_qty' => (float) $plan->planned_qty,
                        'unit' => $plan->unit,
                        'received_qty' => (float) ($receivedByMaterial[$plan->material_id] ?? 0),
                    ]),
        ]);
    }

    /** @return \Illuminate\Support\Collection<int|string, mixed> */
    private function receivedByMaterial(int $projectId)
    {
        return DeliveryLine::query()
            ->whereHas('delivery', fn ($d) => $d->where('project_id', $projectId))
            ->selectRaw('material_id, COALESCE(SUM(quantity), 0) as received')
            ->groupBy('material_id')
            ->pluck('received', 'material_id');
    }

    private function attachSuggestedRates(Delivery $delivery): void
    {
        $onDate = $delivery->received_at?->toDateString() ?? now()->toDateString();
        foreach ($delivery->lines as $line) {
            if ($line->status === DeliveryLine::STATUS_BILLED) {
                $line->suggested_rate = $line->rate !== null ? (float) $line->rate : null;
                continue;
            }
            $line->suggested_rate = AgreedRate::rateFor(
                (int) $delivery->project_id,
                (int) $delivery->supplier_id,
                (int) $line->material_id,
                (string) $line->unit,
                $onDate,
            );
        }
    }
}
