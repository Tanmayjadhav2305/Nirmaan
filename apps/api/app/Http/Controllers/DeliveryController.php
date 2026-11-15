<?php

namespace App\Http\Controllers;

use App\Http\Resources\DeliveryResource;
use App\Models\Delivery;
use App\Models\DeliveryAttachment;
use App\Models\Material;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC, Role::GJ, Role::RM)) {
            return response()->json(['message' => 'Your role cannot view deliveries.'], 403);
        }

        $query = Delivery::query()
            ->with(['supplier', 'material', 'unloadLocation', 'logger'])
            ->withCount('attachments')
            ->where('project_id', $project->id)
            ->orderByDesc('received_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('q')) {
            $q = '%'.$request->string('q').'%';
            $query->where(function ($builder) use ($q) {
                $builder->where('number', 'ilike', $q)
                    ->orWhere('vehicle_no', 'ilike', $q)
                    ->orWhere('challan_no', 'ilike', $q)
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'ilike', $q))
                    ->orWhereHas('material', fn ($m) => $m->where('name', 'ilike', $q));
            });
        }

        if ($request->string('filter') === 'this_week') {
            $query->where('received_at', '>=', now()->startOfWeek());
        }

        $deliveries = $query->paginate(min((int) $request->integer('per_page', 20), 100));

        // One grouped query instead of N per-material sums
        $receivedByMaterial = Delivery::query()
            ->where('project_id', $project->id)
            ->selectRaw('material_id, COALESCE(SUM(quantity), 0) as received')
            ->groupBy('material_id')
            ->pluck('received', 'material_id');

        $summaries = ProjectMaterialPlan::query()
            ->with('material:id,name')
            ->where('project_id', $project->id)
            ->get()
            ->map(fn (ProjectMaterialPlan $plan) => [
                'material_id' => $plan->material_id,
                'material' => $plan->material->name,
                'unit' => $plan->unit,
                'planned' => (float) $plan->planned_qty,
                'received' => (float) ($receivedByMaterial[$plan->material_id] ?? 0),
            ]);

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

        $delivery->load(['supplier', 'material', 'unloadLocation', 'logger', 'attachments']);

        return response()->json([
            'data' => new DeliveryResource($delivery),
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
            'material_id' => ['required', 'exists:materials,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit' => ['required', 'string', 'max:32'],
            'vehicle_no' => ['nullable', 'string', 'max:64'],
            'challan_no' => ['nullable', 'string', 'max:64'],
            'unload_location_id' => [
                'nullable',
                Rule::exists('unload_locations', 'id')->where('project_id', $project->id),
            ],
            'received_at' => ['nullable', 'date'],
            'gps_inside_boundary' => ['nullable', 'boolean'],
            'gps_meta' => ['nullable', 'array'],
            'material_photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'challan_photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
        ]);

        $delivery = DB::transaction(function () use ($data, $project, $user, $request) {
            $number = $this->nextDeliveryNumber();

            $delivery = Delivery::query()->create([
                'project_id' => $project->id,
                'number' => $number,
                'supplier_id' => $data['supplier_id'],
                'material_id' => $data['material_id'],
                'quantity' => $data['quantity'],
                'unit' => $data['unit'],
                'vehicle_no' => $data['vehicle_no'] ?? null,
                'challan_no' => $data['challan_no'] ?? null,
                'unload_location_id' => $data['unload_location_id'] ?? null,
                'logged_by' => $user->id,
                'received_at' => $data['received_at'] ?? now(),
                'status' => Delivery::STATUS_UNBILLED,
                'gps_inside_boundary' => $data['gps_inside_boundary'] ?? null,
                'gps_meta' => $data['gps_meta'] ?? null,
            ]);

            if ($request->hasFile('material_photo')) {
                $path = $request->file('material_photo')->store(
                    "deliveries/{$delivery->id}",
                    'public',
                );
                DeliveryAttachment::query()->create([
                    'delivery_id' => $delivery->id,
                    'type' => DeliveryAttachment::TYPE_MATERIAL_PHOTO,
                    'path' => $path,
                    'disk' => 'public',
                    'meta' => $data['gps_meta'] ?? null,
                ]);
            }

            if ($request->hasFile('challan_photo')) {
                $path = $request->file('challan_photo')->store(
                    "deliveries/{$delivery->id}",
                    'public',
                );
                DeliveryAttachment::query()->create([
                    'delivery_id' => $delivery->id,
                    'type' => DeliveryAttachment::TYPE_CHALLAN,
                    'path' => $path,
                    'disk' => 'public',
                ]);
            }

            return $delivery;
        });

        $delivery->load(['supplier', 'material', 'unloadLocation', 'logger', 'attachments']);

        $plan = ProjectMaterialPlan::query()
            ->where('project_id', $project->id)
            ->where('material_id', $delivery->material_id)
            ->first();

        $received = (float) Delivery::query()
            ->where('project_id', $project->id)
            ->where('material_id', $delivery->material_id)
            ->sum('quantity');

        return response()->json([
            'data' => new DeliveryResource($delivery),
            'progress' => [
                'material' => $delivery->material->name,
                'unit' => $delivery->unit,
                'received' => $received,
                'planned' => $plan ? (float) $plan->planned_qty : null,
            ],
        ], 201);
    }

    public function masters(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        $receivedByMaterial = Delivery::query()
            ->where('project_id', $project->id)
            ->selectRaw('material_id, COALESCE(SUM(quantity), 0) as received')
            ->groupBy('material_id')
            ->pluck('received', 'material_id');

        return response()->json([
            'suppliers' => \App\Models\Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'materials' => Material::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'default_unit']),
            'unload_locations' => \App\Models\UnloadLocation::query()
                ->where('project_id', $project->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'plans' => ProjectMaterialPlan::query()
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

    private function nextDeliveryNumber(): string
    {
        // Max id is O(1) indexed; avoids sorting full number strings
        $next = ((int) Delivery::query()->max('id')) + 1;

        return 'DL-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
