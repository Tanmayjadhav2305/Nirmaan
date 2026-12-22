<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\EnquiryActivity;
use App\Models\Role;
use App\Services\Sales\FollowUps;
use App\Support\Listing;
use App\Support\Phone;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EnquiryController extends Controller
{
    public function __construct(private readonly FollowUps $followUps) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $filtered = Enquiry::query()->where('project_id', $project->id);
        Listing::search($filtered, $request->string('q')->toString(), ['name', 'mobile', 'came_through', 'notes']);
        if ($request->filled('interest')) {
            $filtered->where('interest', $request->string('interest')->toString());
        }
        if ($request->filled('came_through')) {
            $filtered->where('came_through', $request->string('came_through')->toString());
        }

        $query = (clone $filtered)->orderByDesc('created_at')->orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $page = $query->paginate(Listing::perPage($request));

        $statusCounts = (clone $filtered)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
        $counts = ['all' => (int) $statusCounts->sum()];
        foreach (Enquiry::STATUSES as $status) {
            $counts[$status] = (int) ($statusCounts[$status] ?? 0);
        }

        $sources = Enquiry::query()
            ->where('project_id', $project->id)
            ->whereNotNull('came_through')
            ->where('came_through', '!=', '')
            ->distinct()
            ->orderBy('came_through')
            ->limit(100)
            ->pluck('came_through');

        return response()->json([
            'counts' => $counts,
            'data' => collect($page->items())->map(fn (Enquiry $e) => $this->serialize($e))->values(),
            'meta' => Listing::meta($page),
            'sources' => $sources,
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
            'mobile' => Phone::required(),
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
            $row = Enquiry::query()->whereKey($enquiry->id)->lockForUpdate()->firstOrFail();
            $from = $row->status;

            if ($from === Enquiry::STATUS_BOOKED) {
                throw new BusinessRuleException('Booked enquiries change only through their booking; cancel the booking to reopen it.');
            }
            if ($from === $data['status']) {
                throw new BusinessRuleException('Enquiry is already '.str_replace('_', ' ', $from).'.');
            }
            if (! in_array($data['status'], $row->allowedStatuses(), true)) {
                throw new BusinessRuleException(
                    'An enquiry cannot move from '.str_replace('_', ' ', $from).' to '.str_replace('_', ' ', $data['status']).'.',
                    ['allowed_statuses' => $row->allowedStatuses()],
                );
            }

            $previousLostReason = $row->lost_reason;
            $updates = ['status' => $data['status']];
            if ($data['status'] === Enquiry::STATUS_LOST) {
                $updates['lost_reason'] = $data['lost_reason'];
            } elseif ($from === Enquiry::STATUS_LOST) {
                $updates['lost_reason'] = null;
            }
            if ($data['status'] === Enquiry::STATUS_VISITED && ! $row->site_visit_at) {
                $updates['site_visit_at'] = now();
            }
            $row->update($updates);

            $body = match (true) {
                $data['status'] === Enquiry::STATUS_LOST => 'Marked as lost. Reason: '.$data['lost_reason'],
                $from === Enquiry::STATUS_LOST => 'Reopened as '.$this->statusLabel($data['status']).'. Previous lost reason: '.$previousLostReason,
                default => 'Moved from '.$this->statusLabel($from).' to '.$this->statusLabel($data['status']).'.',
            };
            EnquiryActivity::query()->create([
                'enquiry_id' => $row->id,
                'user_id' => $user->id,
                'type' => 'status_change',
                'body' => $body,
            ]);
        });

        return $this->detailResponse($enquiry->fresh());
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

        // A note keeps the current follow-up; a date in the same request reschedules it.
        $this->followUps->addNote($enquiry, $user, $data['body'], $data['next_follow_up_at'] ?? null, $data['task'] ?? null);

        return $this->detailResponse($enquiry);
    }

    public function scheduleFollowUp(Request $request, Enquiry $enquiry): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($enquiry->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'next_follow_up_at' => ['required', 'date'],
            'task' => ['nullable', 'string', 'max:255'],
        ]);

        $this->followUps->schedule($enquiry, $user, $data['next_follow_up_at'], $data['task'] ?? null);

        return $this->detailResponse($enquiry);
    }

    public function clearFollowUp(Request $request, Enquiry $enquiry): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($enquiry->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->followUps->clear($enquiry, $user, $data['reason'] ?? null);

        return $this->detailResponse($enquiry);
    }

    private function detailResponse(Enquiry $enquiry): JsonResponse
    {
        $enquiry->load(['activities.user:id,name', 'logger:id,name']);

        return response()->json(['data' => $this->serialize($enquiry, detailed: true)]);
    }

    public function markFollowUpDone(Request $request, Enquiry $enquiry): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($enquiry->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $this->followUps->complete($enquiry, $user);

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
            'allowed_statuses' => $enquiry->allowedStatuses(),
            'lost_reason' => $enquiry->lost_reason,
            'site_visit_at' => $enquiry->site_visit_at?->toIso8601String(),
            'office_visit_at' => $enquiry->office_visit_at?->toIso8601String(),
            'next_follow_up_at' => $enquiry->next_follow_up_at?->toIso8601String(),
            'next_follow_up_task' => $enquiry->next_follow_up_task,
            'follow_up_badge' => $this->followUpBadge($enquiry),
            'type' => 'enquiry',
        ];

        if ($detailed) {
            $activeBooking = $enquiry->bookings()
                ->where('stage', '!=', Booking::STAGE_CANCELLED)
                ->orderByDesc('id')
                ->first();
            $payload['booking_id'] = $activeBooking?->id
                ?? $enquiry->bookings()->orderByDesc('id')->value('id');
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

    private function statusLabel(string $status): string
    {
        return match ($status) {
            Enquiry::STATUS_NEW => 'New',
            Enquiry::STATUS_IN_TALKS => 'In talks',
            Enquiry::STATUS_VISIT_SCHEDULED => 'Visit scheduled',
            Enquiry::STATUS_VISITED => 'Visited',
            Enquiry::STATUS_ON_HOLD => 'On hold',
            Enquiry::STATUS_LOST => 'Lost',
            Enquiry::STATUS_BOOKED => 'Booked',
            default => str_replace('_', ' ', $status),
        };
    }
}
