<?php

namespace App\Http\Controllers;

use App\Models\LabourAttendance;
use App\Models\LabourContractor;
use App\Models\Role;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class LabourAttendanceController extends Controller
{
    /** Sheet for one day: every active contractor + saved headcount if any. */
    public function day(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::GJ, Role::MC, Role::KS, Role::RM)) {
            return response()->json(['message' => 'Your role cannot view labour attendance.'], 403);
        }

        $data = $request->validate([
            'date' => ['nullable', 'date'],
        ]);
        $date = Carbon::parse($data['date'] ?? now()->toDateString(), config('app.timezone'))->toDateString();

        $contractors = LabourContractor::query()
            ->where('project_id', $project->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'trade', 'mobile']);

        $byContractor = LabourAttendance::query()
            ->with('logger:id,name')
            ->where('project_id', $project->id)
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('labour_contractor_id');

        $rows = $contractors->map(function (LabourContractor $c) use ($byContractor) {
            $row = $byContractor->get($c->id);

            return [
                'labour_contractor_id' => $c->id,
                'name' => $c->name,
                'trade' => $c->trade,
                'mobile' => $c->mobile,
                'attendance_id' => $row?->id,
                'headcount' => $row?->headcount,
                'remarks' => $row?->remarks,
                'logged_by' => $row?->logger?->name,
                'updated_at' => $row?->updated_at?->toIso8601String(),
            ];
        });

        $marked = $rows->filter(fn ($r) => $r['headcount'] !== null)->sum('headcount');

        return response()->json([
            'date' => $date,
            'project' => ['id' => $project->id, 'name' => $project->name],
            'total_headcount' => (int) $marked,
            'contractors_marked' => $rows->filter(fn ($r) => $r['headcount'] !== null)->count(),
            'contractors_total' => $rows->count(),
            'data' => $rows->values(),
        ]);
    }

    /** Create or update headcount for one contractor on one date. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::GJ, Role::MC)) {
            return response()->json(['message' => 'Only the site supervisor (or owner) can mark attendance.'], 403);
        }

        $data = $request->validate([
            'labour_contractor_id' => [
                'required',
                'integer',
                Rule::exists('labour_contractors', 'id')->where(fn ($q) => $q->where('project_id', $project->id)->where('is_active', true)),
            ],
            'attendance_date' => ['required', 'date', 'before_or_equal:today'],
            'headcount' => ['required', 'integer', 'min:0', 'max:5000'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $date = Carbon::parse($data['attendance_date'], config('app.timezone'))->toDateString();

        $row = LabourAttendance::query()->updateOrCreate(
            [
                'project_id' => $project->id,
                'labour_contractor_id' => $data['labour_contractor_id'],
                'attendance_date' => $date,
            ],
            [
                'headcount' => $data['headcount'],
                'remarks' => isset($data['remarks']) ? (trim($data['remarks']) ?: null) : null,
                'logged_by' => $user->id,
            ],
        );

        $row->load(['contractor:id,name,trade', 'logger:id,name']);

        return response()->json([
            'data' => $this->serialize($row),
            'message' => 'Attendance saved.',
        ]);
    }

    /** Date-range list for owner / accounts on web. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::MC, Role::KS, Role::GJ, Role::RM)) {
            return response()->json(['message' => 'Your role cannot view labour attendance.'], 403);
        }

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'labour_contractor_id' => ['nullable', 'integer'],
        ]);

        $tz = config('app.timezone');
        $from = Carbon::parse($data['from'] ?? now($tz)->toDateString(), $tz)->toDateString();
        $to = Carbon::parse($data['to'] ?? $from, $tz)->toDateString();

        $query = LabourAttendance::query()
            ->with(['contractor:id,name,trade', 'logger:id,name'])
            ->where('project_id', $project->id)
            ->whereDate('attendance_date', '>=', $from)
            ->whereDate('attendance_date', '<=', $to)
            ->orderByDesc('attendance_date')
            ->orderBy('labour_contractor_id');

        if (! empty($data['labour_contractor_id'])) {
            $query->where('labour_contractor_id', $data['labour_contractor_id']);
        }

        $rows = $query->get()->map(fn (LabourAttendance $row) => $this->serialize($row));

        return response()->json([
            'from' => $from,
            'to' => $to,
            'total_headcount' => (int) $rows->sum('headcount'),
            'data' => $rows,
        ]);
    }

    /** @return array<string, mixed> */
    private function serialize(LabourAttendance $row): array
    {
        return [
            'id' => $row->id,
            'attendance_date' => $row->attendance_date->toDateString(),
            'headcount' => $row->headcount,
            'remarks' => $row->remarks,
            'contractor' => $row->contractor ? [
                'id' => $row->contractor->id,
                'name' => $row->contractor->name,
                'trade' => $row->contractor->trade,
            ] : null,
            'logged_by' => $row->logger?->name,
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
