<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use App\Models\EnquiryActivity;
use App\Models\Role;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EnquiryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $query = Enquiry::query()
            ->where('project_id', $project->id)
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('q')) {
            $q = '%'.$request->string('q').'%';
            $query->where(function ($b) use ($q) {
                $b->where('name', 'ilike', $q)->orWhere('mobile', 'ilike', $q);
            });
        }

        $rows = $query->limit(100)->get();

        $counts = ['all' => Enquiry::query()->where('project_id', $project->id)->count()];
        foreach (Enquiry::STATUSES as $status) {
            $counts[$status] = Enquiry::query()
                ->where('project_id', $project->id)
                ->where('status', $status)
                ->count();
        }

        return response()->json([
            'counts' => $counts,
            'data' => $rows->map(fn (Enquiry $e) => $this->serialize($e)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'max:32'],
            'looking_for' => ['nullable', 'array'],
            'looking_for.*' => ['string', 'max:32'],
            'budget' => ['nullable', 'string', 'max:64'],
            'interest' => ['nullable', 'string', 'max:32'],
            'came_through' => ['nullable', 'string', 'max:120'],
            'plans_to_visit_office' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'next_follow_up_at' => ['nullable', 'date'],
            'next_follow_up_task' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(Enquiry::OPEN_STATUSES)],
        ]);

        $status = $data['status'] ?? Enquiry::STATUS_NEW;

        $enquiry = DB::transaction(function () use ($data, $project, $user, $status) {
            $enquiry = Enquiry::query()->create([
                'name' => $data['name'],
                'mobile' => $data['mobile'],
                'looking_for' => $data['looking_for'] ?? null,
                'budget' => $data['budget'] ?? null,
                'interest' => $data['interest'] ?? null,
                'came_through' => $data['came_through'] ?? null,
                'plans_to_visit_office' => $data['plans_to_visit_office'] ?? null,
                'notes' => $data['notes'] ?? null,
                'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
                'next_follow_up_task' => $data['next_follow_up_task'] ?? null,
                'project_id' => $project->id,
                'status' => $status,
                'logged_by' => $user->id,
            ]);

            EnquiryActivity::query()->create([
                'enquiry_id' => $enquiry->id,
                'user_id' => $user->id,
                'type' => 'created',
                'body' => $data['notes'] ?? 'Enquiry created by sales.',
            ]);

            return $enquiry;
        });

        return response()->json(['data' => $this->serialize($enquiry)], 201);
    }

    public function show(Request $request, Enquiry $enquiry): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($enquiry->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $enquiry->load(['activities.user:id,name', 'logger:id,name']);

        return response()->json([
            'data' => $this->serialize($enquiry, detailed: true),
        ]);
    }

    public function updateStatus(Request $request, Enquiry $enquiry): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($enquiry->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        if ($enquiry->status === Enquiry::STATUS_BOOKED) {
            return response()->json(['message' => 'Booked enquiries cannot change status.'], 422);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(Enquiry::STATUSES)],
            'lost_reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['status'] === Enquiry::STATUS_BOOKED) {
            return response()->json(['message' => 'Create a booking to mark as booked.'], 422);
        }

        if ($data['status'] === Enquiry::STATUS_LOST && empty($data['lost_reason'])) {
            return response()->json(['message' => 'Lost reason is required.'], 422);
        }

        DB::transaction(function () use ($enquiry, $user, $data) {
            $from = $enquiry->status;
            $updates = ['status' => $data['status']];
            if ($data['status'] === Enquiry::STATUS_LOST) {
                $updates['lost_reason'] = $data['lost_reason'];
            }
            if ($data['status'] === Enquiry::STATUS_VISITED && ! $enquiry->site_visit_at) {
                $updates['site_visit_at'] = now();
            }
            $enquiry->update($updates);

            EnquiryActivity::query()->create([
                'enquiry_id' => $enquiry->id,
                'user_id' => $user->id,
                'type' => 'status_change',
                'body' => $data['status'] === Enquiry::STATUS_LOST
                    ? "Status {$from} → lost. Reason: {$data['lost_reason']}"
                    : "Status {$from} → {$data['status']}",
            ]);
        });

        return response()->json(['data' => $this->serialize($enquiry->fresh())]);
    }

    public function addNote(Request $request, Enquiry $enquiry): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($enquiry->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'body' => ['required', 'string'],
            'next_follow_up_at' => ['nullable', 'date'],
            'task' => ['nullable', 'string', 'max:255'],
        ]);

        EnquiryActivity::query()->create([
            'enquiry_id' => $enquiry->id,
            'user_id' => $user->id,
            'type' => 'note',
            'body' => $data['body'],
        ]);

        $enquiry->update([
            'next_follow_up_at' => array_key_exists('next_follow_up_at', $data) ? $data['next_follow_up_at'] : $enquiry->next_follow_up_at,
            'next_follow_up_task' => array_key_exists('task', $data) ? ($data['task'] ?? null) : $enquiry->next_follow_up_task,
        ]);

        $enquiry->load(['activities.user:id,name']);

        return response()->json(['data' => $this->serialize($enquiry, detailed: true)]);
    }

    public function markFollowUpDone(Request $request, Enquiry $enquiry): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($enquiry->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        EnquiryActivity::query()->create([
            'enquiry_id' => $enquiry->id,
            'user_id' => $user->id,
            'type' => 'note',
            'body' => 'Follow-up marked done.',
        ]);

        $enquiry->update([
            'next_follow_up_at' => null,
            'next_follow_up_task' => null,
        ]);

        return response()->json(['data' => $this->serialize($enquiry->fresh())]);
    }

    private function serialize(Enquiry $enquiry, bool $detailed = false): array
    {
        $payload = [
            'id' => $enquiry->id,
            'name' => $enquiry->name,
            'mobile' => $enquiry->mobile,
            'looking_for' => $enquiry->looking_for,
            'budget' => $enquiry->budget,
            'interest' => $enquiry->interest,
            'came_through' => $enquiry->came_through,
            'plans_to_visit_office' => $enquiry->plans_to_visit_office?->toDateString(),
            'notes' => $enquiry->notes,
            'status' => $enquiry->status,
            'lost_reason' => $enquiry->lost_reason,
            'site_visit_at' => $enquiry->site_visit_at?->toIso8601String(),
            'office_visit_at' => $enquiry->office_visit_at?->toIso8601String(),
            'next_follow_up_at' => $enquiry->next_follow_up_at?->toIso8601String(),
            'next_follow_up_task' => $enquiry->next_follow_up_task,
            'follow_up_badge' => $this->followUpBadge($enquiry),
            'type' => 'enquiry',
        ];

        if ($detailed) {
            $payload['activities'] = $enquiry->relationLoaded('activities')
                ? $enquiry->activities->map(fn (EnquiryActivity $a) => [
                    'id' => $a->id,
                    'type' => $a->type,
                    'body' => $a->body,
                    'user' => $a->user?->name,
                    'created_at' => $a->created_at?->toIso8601String(),
                ])->values()
                : [];
        }

        return $payload;
    }

    private function followUpBadge(Enquiry $enquiry): string
    {
        if (! $enquiry->next_follow_up_at) {
            return 'done';
        }

        $today = now()->startOfDay();
        $endOfToday = now()->endOfDay();

        if ($enquiry->next_follow_up_at->lt($today)) {
            return 'overdue';
        }
        if ($enquiry->next_follow_up_at->lte($endOfToday)) {
            return 'due';
        }

        return 'upcoming';
    }
}
