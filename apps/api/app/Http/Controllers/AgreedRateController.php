<?php

namespace App\Http\Controllers;

use App\Models\AgreedRate;
use App\Models\Role;
use App\Support\Listing;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgreedRateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::KS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $query = AgreedRate::query()
            ->with(['supplier:id,name', 'material:id,name', 'setter:id,name'])
            ->where('project_id', $project->id)
            ->orderByDesc('applies_from')
            ->orderByDesc('id');
        Listing::search($query, $request->string('q')->toString(), ['supplier.name', 'material.name']);
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }
        if ($request->filled('material_id')) {
            $query->where('material_id', $request->integer('material_id'));
        }

        $page = $query->paginate(Listing::perPage($request));
        $rates = collect($page->items())
            ->map(fn (AgreedRate $rate) => [
                'id' => $rate->id,
                'supplier' => ['id' => $rate->supplier->id, 'name' => $rate->supplier->name],
                'material' => ['id' => $rate->material->id, 'name' => $rate->material->name],
                'rate' => (float) $rate->rate,
                'unit' => $rate->unit,
                'allowed_variance_pct' => (float) $rate->allowed_variance_pct,
                'applies_from' => $rate->applies_from->toDateString(),
                'set_by' => $rate->setter?->name,
            ]);

        return response()->json(['data' => $rates, 'meta' => Listing::meta($page)]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::MC)) {
            return response()->json(['message' => 'Only the owner can change a rate.'], 403);
        }

        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'material_id' => ['required', 'exists:materials,id'],
            'rate' => ['required', 'numeric', 'gt:0'],
            'unit' => ['required', 'string', 'max:32'],
            'allowed_variance_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'applies_from' => ['required', 'date'],
        ]);

        $rate = AgreedRate::query()->create([
            ...$data,
            'project_id' => $project->id,
            'allowed_variance_pct' => $data['allowed_variance_pct'] ?? 0,
            'set_by' => $user->id,
        ]);

        $rate->load(['supplier:id,name', 'material:id,name', 'setter:id,name']);

        return response()->json([
            'data' => [
                'id' => $rate->id,
                'supplier' => ['id' => $rate->supplier->id, 'name' => $rate->supplier->name],
                'material' => ['id' => $rate->material->id, 'name' => $rate->material->name],
                'rate' => (float) $rate->rate,
                'unit' => $rate->unit,
                'allowed_variance_pct' => (float) $rate->allowed_variance_pct,
                'applies_from' => $rate->applies_from->toDateString(),
                'set_by' => $rate->setter?->name,
            ],
        ], 201);
    }
}
