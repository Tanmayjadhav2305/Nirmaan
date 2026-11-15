<?php

namespace App\Http\Controllers;

use App\Models\ComplaintType;
use App\Models\Flat;
use App\Models\LabourContractor;
use App\Models\Material;
use App\Models\PaymentMode;
use App\Models\Project;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\UnloadLocation;
use App\Models\User;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class SettingsController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwnerOrAccounts($user);

        return response()->json([
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'code' => $project->code,
                'geofence' => $project->geofence,
                'is_active' => $project->is_active,
            ],
            'counts' => [
                'users' => User::query()->count(),
                'suppliers' => Supplier::query()->count(),
                'materials' => Material::query()->count(),
                'material_plans' => ProjectMaterialPlan::query()->where('project_id', $project->id)->count(),
                'unload_locations' => UnloadLocation::query()->where('project_id', $project->id)->count(),
                'flats' => Flat::query()->where('project_id', $project->id)->count(),
                'labour' => LabourContractor::query()->where('project_id', $project->id)->count(),
                'complaint_types' => ComplaintType::query()
                    ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $project->id))
                    ->count(),
                'payment_modes' => PaymentMode::query()->where('project_id', $project->id)->count(),
            ],
            'roles' => Role::query()->orderBy('id')->get(['id', 'code', 'name']),
        ]);
    }

    public function projects(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->assertOwner($user);

        $rows = $user->projects()
            ->orderBy('name')
            ->get(['projects.id', 'projects.name', 'projects.code', 'projects.is_active', 'projects.geofence']);

        return response()->json(['data' => $rows]);
    }

    public function updateProject(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasRole(Role::MC) || ! $user->projects()->where('projects.id', $project->id)->exists()) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'geofence' => ['nullable', 'array'],
            'geofence.center_lat' => ['nullable', 'numeric'],
            'geofence.center_lng' => ['nullable', 'numeric'],
            'geofence.radius_m' => ['nullable', 'numeric', 'min:10'],
        ]);

        $project->update($data);

        return response()->json(['data' => $project->fresh()]);
    }

    public function storeProject(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasRole(Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:64', 'unique:projects,code', 'regex:/^[a-z0-9-]+$/'],
            'geofence' => ['nullable', 'array'],
        ]);

        $project = Project::query()->create([
            ...$data,
            'is_active' => true,
        ]);
        $user->projects()->attach($project->id);

        return response()->json(['data' => $project], 201);
    }

    // —— Users ——
    public function users(Request $request): JsonResponse
    {
        $this->assertOwner($request->user());

        $users = User::query()
            ->with(['role:id,code,name', 'projects:id,name,code'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => $this->serializeUser($u));

        return response()->json(['data' => $users]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $actor = $request->user();
        $this->assertOwner($actor);
        $project = ProjectAccess::requireProject($request, $actor);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', 'min:6'],
            'role_code' => ['required', Rule::in([Role::GJ, Role::KS, Role::PS, Role::RM, Role::MC])],
            'project_ids' => ['nullable', 'array'],
            'project_ids.*' => ['integer', 'exists:projects,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $role = Role::query()->where('code', $data['role_code'])->firstOrFail();
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'role_id' => $role->id,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $projectIds = $data['project_ids'] ?? [$project->id];
        $user->projects()->sync($projectIds);

        return response()->json(['data' => $this->serializeUser($user->load(['role', 'projects']))], 201);
    }

    public function updateUser(Request $request, User $target): JsonResponse
    {
        $this->assertOwner($request->user());

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'email', 'max:190', Rule::unique('users', 'email')->ignore($target->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', 'string', 'min:6'],
            'role_code' => ['sometimes', Rule::in([Role::GJ, Role::KS, Role::PS, Role::RM, Role::MC])],
            'project_ids' => ['nullable', 'array'],
            'project_ids.*' => ['integer', 'exists:projects,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['role_code'])) {
            $data['role_id'] = Role::query()->where('code', $data['role_code'])->value('id');
            unset($data['role_code']);
        }
        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $projectIds = $data['project_ids'] ?? null;
        unset($data['project_ids']);

        $target->update($data);
        if (is_array($projectIds)) {
            $target->projects()->sync($projectIds);
        }

        return response()->json(['data' => $this->serializeUser($target->fresh()->load(['role', 'projects']))]);
    }

    // —— Suppliers ——
    public function suppliers(Request $request): JsonResponse
    {
        $this->assertOwnerOrAccounts($request->user());

        return response()->json([
            'data' => Supplier::query()->orderBy('name')->get(),
        ]);
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        $this->assertOwnerOrAccounts($request->user());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'gstin' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $row = Supplier::query()->create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function updateSupplier(Request $request, Supplier $supplier): JsonResponse
    {
        $this->assertOwnerOrAccounts($request->user());
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'gstin' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $supplier->update($data);

        return response()->json(['data' => $supplier->fresh()]);
    }

    // —— Materials ——
    public function materials(Request $request): JsonResponse
    {
        $this->assertOwnerOrAccounts($request->user());

        return response()->json([
            'data' => Material::query()->orderBy('name')->get(),
        ]);
    }

    public function storeMaterial(Request $request): JsonResponse
    {
        $this->assertOwner($request->user());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'default_unit' => ['required', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $row = Material::query()->create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function updateMaterial(Request $request, Material $material): JsonResponse
    {
        $this->assertOwner($request->user());
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'default_unit' => ['sometimes', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $material->update($data);

        return response()->json(['data' => $material->fresh()]);
    }

    // —— Material plans ——
    public function materialPlans(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwnerOrAccounts($user);

        $rows = ProjectMaterialPlan::query()
            ->with('material:id,name,default_unit')
            ->where('project_id', $project->id)
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeMaterialPlan(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwnerOrAccounts($user);

        $data = $request->validate([
            'material_id' => ['required', 'exists:materials,id'],
            'planned_qty' => ['required', 'numeric', 'gt:0'],
            'unit' => ['required', 'string', 'max:32'],
        ]);

        $row = ProjectMaterialPlan::query()->updateOrCreate(
            [
                'project_id' => $project->id,
                'material_id' => $data['material_id'],
            ],
            [
                'planned_qty' => $data['planned_qty'],
                'unit' => $data['unit'],
            ],
        );

        return response()->json(['data' => $row->load('material:id,name,default_unit')], 201);
    }

    public function deleteMaterialPlan(Request $request, ProjectMaterialPlan $plan): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwnerOrAccounts($user);
        if ($plan->project_id !== $project->id) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }
        $plan->delete();

        return response()->json(['ok' => true]);
    }

    // —— Unload locations ——
    public function unloadLocations(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);

        return response()->json([
            'data' => UnloadLocation::query()->where('project_id', $project->id)->orderBy('name')->get(),
        ]);
    }

    public function storeUnloadLocation(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $row = UnloadLocation::query()->create([
            'project_id' => $project->id,
            'name' => $data['name'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function updateUnloadLocation(Request $request, UnloadLocation $location): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);
        if ($location->project_id !== $project->id) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $location->update($data);

        return response()->json(['data' => $location->fresh()]);
    }

    // —— Flats ——
    public function flats(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::MC, Role::PS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        return response()->json([
            'data' => Flat::query()
                ->where('project_id', $project->id)
                ->orderBy('wing')
                ->orderBy('number')
                ->get(),
        ]);
    }

    public function storeFlat(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::MC, Role::PS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'wing' => ['required', 'string', 'max:16'],
            'number' => ['required', 'string', 'max:32'],
            'floor' => ['nullable', 'integer', 'min:0'],
            'configuration' => ['nullable', 'string', 'max:32'],
            'carpet_area' => ['nullable', 'numeric', 'gt:0'],
            'status' => ['sometimes', Rule::in([Flat::STATUS_AVAILABLE, Flat::STATUS_RESERVED, Flat::STATUS_BOOKED])],
        ]);

        $row = Flat::query()->create([
            'project_id' => $project->id,
            ...$data,
            'status' => $data['status'] ?? Flat::STATUS_AVAILABLE,
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function bulkStoreFlats(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::MC, Role::PS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'wing' => ['required', 'string', 'max:16'],
            'floor_from' => ['required', 'integer', 'min:0'],
            'floor_to' => ['required', 'integer', 'gte:floor_from'],
            'units_per_floor' => ['required', 'integer', 'min:1', 'max:12'],
            'configuration' => ['nullable', 'string', 'max:32'],
            'carpet_area' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $created = 0;
        for ($floor = $data['floor_from']; $floor <= $data['floor_to']; $floor++) {
            for ($unit = 1; $unit <= $data['units_per_floor']; $unit++) {
                $number = (string) ($floor * 100 + $unit);
                $flat = Flat::query()->firstOrCreate(
                    [
                        'project_id' => $project->id,
                        'wing' => $data['wing'],
                        'number' => $number,
                    ],
                    [
                        'floor' => $floor,
                        'configuration' => $data['configuration'] ?? null,
                        'carpet_area' => $data['carpet_area'] ?? null,
                        'status' => Flat::STATUS_AVAILABLE,
                    ],
                );
                if ($flat->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return response()->json([
            'created' => $created,
            'data' => Flat::query()
                ->where('project_id', $project->id)
                ->where('wing', $data['wing'])
                ->orderBy('number')
                ->get(),
        ], 201);
    }

    public function updateFlat(Request $request, Flat $flat): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::MC, Role::PS) || $flat->project_id !== $project->id) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'configuration' => ['nullable', 'string', 'max:32'],
            'carpet_area' => ['nullable', 'numeric', 'gt:0'],
            'status' => ['sometimes', Rule::in([Flat::STATUS_AVAILABLE, Flat::STATUS_RESERVED, Flat::STATUS_BOOKED])],
            'floor' => ['nullable', 'integer', 'min:0'],
        ]);
        $flat->update($data);

        return response()->json(['data' => $flat->fresh()]);
    }

    // —— Labour ——
    public function labour(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::MC, Role::RM)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        return response()->json([
            'data' => LabourContractor::query()
                ->where('project_id', $project->id)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeLabour(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::MC, Role::RM)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trade' => ['nullable', 'string', 'max:64'],
            'mobile' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $row = LabourContractor::query()->create([
            'project_id' => $project->id,
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function updateLabour(Request $request, LabourContractor $labour): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        if (! $user->hasRole(Role::MC, Role::RM) || $labour->project_id !== $project->id) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'trade' => ['nullable', 'string', 'max:64'],
            'mobile' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $labour->update($data);

        return response()->json(['data' => $labour->fresh()]);
    }

    // —— Complaint types ——
    public function complaintTypes(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);

        $rows = ComplaintType::query()
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $project->id))
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeComplaintType(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'default_sla_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'default_priority' => ['sometimes', Rule::in(['high', 'medium', 'low'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $row = ComplaintType::query()->create([
            'project_id' => $project->id,
            'name' => $data['name'],
            'default_sla_days' => $data['default_sla_days'] ?? 3,
            'default_priority' => $data['default_priority'] ?? 'medium',
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function updateComplaintType(Request $request, ComplaintType $type): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);
        if ($type->project_id && $type->project_id !== $project->id) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:64'],
            'default_sla_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'default_priority' => ['sometimes', Rule::in(['high', 'medium', 'low'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $type->update($data);

        return response()->json(['data' => $type->fresh()]);
    }

    // —— Payment modes (Owner) ——
    public function paymentModes(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);

        return response()->json([
            'data' => PaymentMode::query()
                ->where('project_id', $project->id)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storePaymentMode(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $row = PaymentMode::query()->create([
            'project_id' => $project->id,
            'name' => $data['name'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function updatePaymentMode(Request $request, PaymentMode $paymentMode): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);
        $this->assertOwner($user);

        if ($paymentMode->project_id !== $project->id) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $paymentMode->update($data);

        return response()->json(['data' => $paymentMode->fresh()]);
    }

    private function assertOwner(User $user): void
    {
        if (! $user->hasRole(Role::MC)) {
            throw new AccessDeniedHttpException('Only the owner can manage this.');
        }
    }

    private function assertOwnerOrAccounts(User $user): void
    {
        if (! $user->hasRole(Role::MC, Role::KS)) {
            throw new AccessDeniedHttpException('You do not have permission for this action.');
        }
    }

    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_active' => $user->is_active,
            'role' => $user->role ? [
                'id' => $user->role->id,
                'code' => $user->role->code,
                'name' => $user->role->name,
            ] : null,
            'projects' => $user->projects->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
            ])->values(),
        ];
    }
}
