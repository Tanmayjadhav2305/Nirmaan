<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AuditLogController extends Controller
{
    /** Owner-only log of every change across the system. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasRole(Role::MC)) {
            return response()->json(['message' => 'Only the owner can view the audit log.'], 403);
        }

        $filters = $request->validate([
            'scope' => ['nullable', Rule::in(['project', 'all'])],
            'user_id' => ['nullable', 'integer'],
            'module' => ['nullable', Rule::in(array_keys(Audit::MODULES))],
            'event' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $query = AuditLog::query()->with('user:id,name')->orderByDesc('id');

        if (($filters['scope'] ?? 'project') === 'project') {
            $project = ProjectAccess::requireProject($request, $user);
            // Company-wide masters (suppliers, materials, users) have no project.
            $query->where(fn ($q) => $q->where('project_id', $project->id)->orWhereNull('project_id'));
        } else {
            $query->where(fn ($q) => $q->whereIn('project_id', $user->projects()->pluck('projects.id'))->orWhereNull('project_id'));
        }

        $query
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['module'] ?? null, fn ($q, $m) => $q->where('auditable_type', $m))
            ->when($filters['event'] ?? null, fn ($q, $e) => $q->where('event', $e));

        $tz = config('app.timezone');
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'], $tz)->startOfDay());
        }
        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'], $tz)->endOfDay());
        }

        Listing::search($query, $filters['q'] ?? null, ['label', 'new_values', 'old_values']);

        $page = $query->paginate(Listing::perPage($request, 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (AuditLog $log) => $log->toApi())->values(),
            'meta' => Listing::meta($page),
            'filters' => [
                'modules' => collect(Audit::MODULES)->map(fn ($m, $key) => ['key' => $key, 'label' => $m['label']])->values(),
                'users' => User::query()->orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    /** Timeline of one record and its child rows (e.g. a bill and its lines). */
    public function history(Request $request, string $module, int $id): JsonResponse
    {
        $user = $request->user();

        if (! array_key_exists($module, Audit::MODULES) || ! Audit::canView($module, $user)) {
            return response()->json(['message' => 'You do not have permission to view this history.'], 403);
        }

        $project = ProjectAccess::requireProject($request, $user);

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->where('subject_type', $module)
            ->where('subject_id', $id)
            ->where(fn ($q) => $q->where('project_id', $project->id)->orWhereNull('project_id'))
            ->orderByDesc('id')
            ->limit(Listing::perPage($request, 100, 200))
            ->get();

        return response()->json([
            'data' => $logs->map(fn (AuditLog $log) => $log->toApi())->values(),
        ]);
    }
}
