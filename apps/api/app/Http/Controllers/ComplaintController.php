<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintEvent;
use App\Models\ComplaintType;
use App\Models\LabourContractor;
use App\Models\Role;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\Listing;
use App\Support\Phone;
use App\Support\ProjectAccess;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ComplaintController extends Controller
{
    public function masters(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::RM, Role::MC, Role::GJ)) {
            return response()->json(['message' => 'Your role cannot open complaint masters. Use sales, engineer, owner, or supervisor.'], 403);
        }

        $engineers = User::query()
            ->whereHas('role', fn ($q) => $q->where('code', Role::RM))
            ->whereHas('projects', fn ($q) => $q->where('projects.id', $project->id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $labour = LabourContractor::query()
            ->where('project_id', $project->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'trade', 'mobile']);

        $bookings = Booking::query()
            ->with('flat:id,wing,number')
            ->where('project_id', $project->id)
            ->orderBy('customer_name')
            ->get()
            ->map(fn (Booking $b) => [
                'id' => $b->id,
                'customer_name' => $b->customer_name,
                'customer_mobile' => $b->customer_mobile,
                'flat_id' => $b->flat_id,
                'flat_label' => $b->flat?->label(),
            ]);

        $types = ComplaintType::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $project->id))
            ->orderBy('name')
            ->get(['id', 'name', 'default_sla_days', 'default_priority']);

        return response()->json([
            'types' => $types,
            'priorities' => ['high', 'medium', 'low'],
            'received_by' => ['WhatsApp', 'Call', 'Walk-in', 'Email'],
            'engineers' => $engineers,
            'labour' => $labour,
            'bookings' => $bookings,
        ]);
    }

    /**
     * Cross-project open-ticket attention for field roles (Home badges / switcher).
     */
    public function attention(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasRole(Role::RM, Role::GJ, Role::MC)) {
            return response()->json(['message' => 'Your role cannot view ticket attention.'], 403);
        }

        $projects = $user->projects()->orderBy('projects.name')->get(['projects.id', 'projects.name']);
        $projectIds = $projects->pluck('id');

        $query = Complaint::query()
            ->whereIn('project_id', $projectIds)
            ->whereIn('status', Complaint::OPEN_STATUSES);

        // Engineers: only tickets assigned to them. Supervisors: all open on their sites.
        if ($user->hasRole(Role::RM) && ! $user->hasRole(Role::PS, Role::MC)) {
            $query->where('assigned_engineer_id', $user->id);
        }

        $open = $query->get(['id', 'project_id', 'fix_by', 'status', 'number', 'type', 'priority']);

        $byProject = $projects->mapWithKeys(fn ($p) => [
            $p->id => [
                'project_id' => $p->id,
                'project_name' => $p->name,
                'open_count' => 0,
                'overdue_count' => 0,
            ],
        ])->all();

        foreach ($open as $complaint) {
            if (! isset($byProject[$complaint->project_id])) {
                continue;
            }
            $byProject[$complaint->project_id]['open_count']++;
            if ($complaint->isOverdue()) {
                $byProject[$complaint->project_id]['overdue_count']++;
            }
        }

        $data = array_values($byProject);
        $totalOpen = collect($data)->sum('open_count');
        $totalOverdue = collect($data)->sum('overdue_count');

        return response()->json([
            'data' => $data,
            'meta' => [
                'total_open' => $totalOpen,
                'total_overdue' => $totalOverdue,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::RM, Role::MC, Role::GJ)) {
            return response()->json(['message' => 'Your role cannot list complaints.'], 403);
        }

        $query = Complaint::query()
            ->with([
                'flat:id,wing,number',
                'engineer:id,name',
                'labour:id,name,trade',
            ])
            ->where('project_id', $project->id);

        // Engineers only see their tickets on mobile "mine" filter
        if ($user->hasRole(Role::RM) && ! $user->hasRole(Role::PS, Role::MC) && $request->boolean('mine', true)) {
            $query->where('assigned_engineer_id', $user->id);
        }

        $countsBase = clone $query;

        Listing::search($query, $request->string('q')->toString(), ['number', 'customer_name', 'customer_mobile', 'type', 'description']);
        if ($request->filled('engineer_id')) {
            $query->where('assigned_engineer_id', $request->integer('engineer_id'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        $tab = $request->string('tab')->toString();
        if ($tab === 'open') {
            $query->whereIn('status', Complaint::OPEN_STATUSES);
        } elseif ($tab === 'resolved') {
            $query->where('status', Complaint::STATUS_RESOLVED_TO_VERIFY);
        } elseif ($tab === 'closed') {
            $query->where('status', Complaint::STATUS_CLOSED);
        } elseif ($tab === 'reopened') {
            $query->where('status', Complaint::STATUS_REOPENED);
        } elseif ($tab === 'overdue') {
            $this->whereOverdue($query);
        }

        $page = $query->orderBy('fix_by')->orderByDesc('id')->paginate(Listing::perPage($request, 25, 200));

        $statusCounts = (clone $countsBase)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
        $counts = [
            'open' => (int) $statusCounts->only(Complaint::OPEN_STATUSES)->sum(),
            'resolved' => (int) ($statusCounts[Complaint::STATUS_RESOLVED_TO_VERIFY] ?? 0),
            'closed' => (int) ($statusCounts[Complaint::STATUS_CLOSED] ?? 0),
            'reopened' => (int) ($statusCounts[Complaint::STATUS_REOPENED] ?? 0),
            'overdue' => $this->whereOverdue(clone $countsBase)->count(),
        ];

        return response()->json([
            'counts' => $counts,
            'data' => collect($page->items())->map(fn (Complaint $c) => $this->serialize($c))->values(),
            'meta' => Listing::meta($page),
        ]);
    }

    /** Same rule as Complaint::isOverdue(), expressed in SQL. */
    private function whereOverdue(Builder $query): Builder
    {
        return $query
            ->whereNotIn('status', [Complaint::STATUS_CLOSED, Complaint::STATUS_RESOLVED_TO_VERIFY])
            ->whereNotNull('fix_by')
            ->whereDate('fix_by', '<', now()->toDateString());
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Only sales can create complaints.'], 403);
        }

        $data = $request->validate([
            'booking_id' => [
                'nullable',
                Rule::exists('bookings', 'id')->where('project_id', $project->id),
            ],
            'flat_id' => [
                'nullable',
                Rule::exists('flats', 'id')->where('project_id', $project->id),
            ],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_mobile' => Phone::optional(),
            'received_by' => ['nullable', 'string', 'max:64'],
            'type' => ['required', 'string', 'max:64'],
            'location' => ['nullable', 'string', 'max:255'],
            'priority' => ['required', Rule::in(['high', 'medium', 'low'])],
            'description' => ['required', 'string', 'max:5000'],
            'assigned_engineer_id' => [
                'nullable',
                Rule::exists('users', 'id'),
            ],
            'fix_by' => ['required', 'date'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['image', 'max:10240'],
        ]);

        $complaint = DB::transaction(function () use ($data, $project, $user, $request) {
            $booking = null;
            if (! empty($data['booking_id'])) {
                $booking = Booking::query()->find($data['booking_id']);
            }

            $status = ! empty($data['assigned_engineer_id'])
                ? Complaint::STATUS_ASSIGNED
                : Complaint::STATUS_NEW;

            $complaint = Complaint::query()->create([
                'project_id' => $project->id,
                'number' => $this->nextNumber($project->id),
                'booking_id' => $data['booking_id'] ?? null,
                'flat_id' => $data['flat_id'] ?? $booking?->flat_id,
                'customer_name' => $data['customer_name'],
                'customer_mobile' => $data['customer_mobile'] ?? $booking?->customer_mobile,
                'received_by' => $data['received_by'] ?? null,
                'type' => $data['type'],
                'location' => $data['location'] ?? null,
                'priority' => $data['priority'],
                'description' => $data['description'],
                'status' => $status,
                'assigned_engineer_id' => $data['assigned_engineer_id'] ?? null,
                'fix_by' => $data['fix_by'],
                'created_by' => $user->id,
            ]);

            $this->recordEvent($complaint, $user->id, 'created', 'Complaint created.', [
                'status' => $status,
            ]);

            if ($status === Complaint::STATUS_ASSIGNED) {
                $this->recordEvent($complaint, $user->id, 'assigned', 'Assigned to engineer.', [
                    'engineer_id' => $complaint->assigned_engineer_id,
                ]);
            }

            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $file) {
                    $path = $file->store("complaints/{$complaint->id}", 'public');
                    ComplaintAttachment::query()->create([
                        'complaint_id' => $complaint->id,
                        'kind' => ComplaintAttachment::KIND_CUSTOMER,
                        'path' => $path,
                        'disk' => 'public',
                    ]);
                }
            }

            return $complaint;
        });

        $complaint->load(['flat', 'engineer', 'labour', 'attachments', 'events.user:id,name']);

        return response()->json(['data' => $this->serialize($complaint, true)], 201);
    }

    public function show(Request $request, Complaint $complaint): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($complaint->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::RM, Role::MC, Role::GJ)) {
            return response()->json(['message' => 'You cannot view this complaint.'], 403);
        }

        if ($user->hasRole(Role::RM) && ! $user->hasRole(Role::PS, Role::MC)
            && $complaint->assigned_engineer_id !== $user->id) {
            return response()->json(['message' => 'This ticket is assigned to another engineer.'], 403);
        }

        $complaint->load(['flat', 'engineer', 'labour', 'attachments', 'events.user:id,name']);

        return response()->json(['data' => $this->serialize($complaint, true)]);
    }

    public function assignLabour(Request $request, Complaint $complaint): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($complaint->project_id !== $project->id || ! $user->hasRole(Role::RM, Role::MC)) {
            return response()->json(['message' => 'Only the site engineer (or owner) can assign labour.'], 403);
        }

        if ($user->hasRole(Role::RM) && $complaint->assigned_engineer_id !== $user->id) {
            return response()->json(['message' => 'Not your ticket.'], 403);
        }

        $data = $request->validate([
            'labour_contractor_id' => [
                'required',
                Rule::exists('labour_contractors', 'id')->where('project_id', $project->id),
            ],
            'labour_instruction' => ['nullable', 'string', 'max:2000'],
            'work_on_at' => ['nullable', 'date'],
        ]);

        $complaint->update([
            ...$data,
            'status' => Complaint::STATUS_IN_PROGRESS,
        ]);

        $this->recordEvent($complaint, $user->id, 'labour_assigned', 'Labour assigned.', $data);

        $complaint->load(['flat', 'engineer', 'labour', 'attachments', 'events.user:id,name']);

        return response()->json(['data' => $this->serialize($complaint, true)]);
    }

    public function markResolved(Request $request, Complaint $complaint): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($complaint->project_id !== $project->id || ! $user->hasRole(Role::RM, Role::MC)) {
            return response()->json(['message' => 'Only the site engineer (or owner) can mark a ticket fixed.'], 403);
        }

        if ($user->hasRole(Role::RM) && $complaint->assigned_engineer_id !== $user->id) {
            return response()->json(['message' => 'Not your ticket.'], 403);
        }

        $data = $request->validate([
            'resolution_notes' => ['required', 'string', 'max:5000'],
            'done_by' => ['nullable', 'string', 'max:120'],
            'ponding_test' => ['nullable', Rule::in(['passed', 'failed', 'n_a'])],
            // Single-file keys are still accepted so older app builds keep working.
            'before_photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'after_photo' => ['required_without:after_photos', 'nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'before_photos' => ['nullable', 'array', 'max:8'],
            'before_photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'after_photos' => ['required_without:after_photo', 'nullable', 'array', 'min:1', 'max:8'],
            'after_photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
        ], [
            'after_photo.required_without' => 'Add at least one proof photo of the finished work.',
            'after_photos.required_without' => 'Add at least one proof photo of the finished work.',
        ]);

        $beforePhotos = Uploads::many($request, 'before_photo', 'before_photos');
        $afterPhotos = Uploads::many($request, 'after_photo', 'after_photos');

        if ($afterPhotos === []) {
            return response()->json([
                'message' => 'Add at least one proof photo of the finished work.',
                'errors' => ['after_photos' => ['Add at least one proof photo of the finished work.']],
            ], 422);
        }

        DB::transaction(function () use ($complaint, $data, $user, $beforePhotos, $afterPhotos) {
            foreach ([ComplaintAttachment::KIND_BEFORE => $beforePhotos, ComplaintAttachment::KIND_AFTER => $afterPhotos] as $kind => $files) {
                foreach ($files as $file) {
                    ComplaintAttachment::query()->create([
                        'complaint_id' => $complaint->id,
                        'kind' => $kind,
                        'path' => $file->store("complaints/{$complaint->id}", 'public'),
                        'disk' => 'public',
                    ]);
                }
            }

            $complaint->update([
                'status' => Complaint::STATUS_RESOLVED_TO_VERIFY,
                'resolved_at' => now(),
                'resolution_notes' => $data['resolution_notes'],
                'done_by' => $data['done_by'] ?? null,
                'ponding_test' => $data['ponding_test'] ?? null,
            ]);

            $this->recordEvent($complaint, $user->id, 'resolved', 'Marked resolved — awaiting customer confirm.', [
                'ponding_test' => $data['ponding_test'] ?? null,
            ]);
        });

        app(WhatsAppNotifier::class)->complaintResolved($complaint->fresh());

        $complaint->load(['flat', 'engineer', 'labour', 'attachments', 'events.user:id,name']);

        return response()->json(['data' => $this->serialize($complaint, true)]);
    }

    public function close(Request $request, Complaint $complaint): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($complaint->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Only sales or owner can close a complaint after customer confirm.'], 403);
        }

        if ($complaint->status !== Complaint::STATUS_RESOLVED_TO_VERIFY) {
            return response()->json(['message' => 'Complaint must be resolved before closing.'], 422);
        }

        $complaint->update([
            'status' => Complaint::STATUS_CLOSED,
            'closed_at' => now(),
        ]);

        $this->recordEvent($complaint, $user->id, 'closed', 'Customer confirmed — closed.');

        $complaint->load(['flat', 'engineer', 'labour', 'attachments', 'events.user:id,name']);

        return response()->json(['data' => $this->serialize($complaint, true)]);
    }

    public function reopen(Request $request, Complaint $complaint): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($complaint->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Only sales or owner can reopen a complaint.'], 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'fix_by' => ['required', 'date'],
            'assigned_engineer_id' => ['nullable', Rule::exists('users', 'id')],
        ]);

        $complaint->update([
            'status' => Complaint::STATUS_REOPENED,
            'reopen_count' => $complaint->reopen_count + 1,
            'fix_by' => $data['fix_by'],
            'assigned_engineer_id' => $data['assigned_engineer_id'] ?? $complaint->assigned_engineer_id,
            'resolved_at' => null,
            'closed_at' => null,
            'resolution_notes' => null,
            'labour_contractor_id' => null,
            'labour_instruction' => null,
            'work_on_at' => null,
        ]);

        $this->recordEvent($complaint, $user->id, 'reopened', $data['reason'], [
            'reopen_count' => $complaint->reopen_count,
            'fix_by' => $data['fix_by'],
        ]);

        $complaint->load(['flat', 'engineer', 'labour', 'attachments', 'events.user:id,name']);

        return response()->json(['data' => $this->serialize($complaint, true)]);
    }

    private function nextNumber(int $projectId): string
    {
        $last = Complaint::query()
            ->where('project_id', $projectId)
            ->orderByDesc('id')
            ->value('number');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return 'C-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private function recordEvent(Complaint $complaint, ?int $userId, string $type, string $body, array $meta = []): void
    {
        ComplaintEvent::query()->create([
            'complaint_id' => $complaint->id,
            'user_id' => $userId,
            'type' => $type,
            'body' => $body,
            'meta' => $meta ?: null,
        ]);
    }

    private function serialize(Complaint $complaint, bool $detailed = false): array
    {
        $payload = [
            'id' => $complaint->id,
            'number' => $complaint->number,
            'customer_name' => $complaint->customer_name,
            'customer_mobile' => $complaint->customer_mobile,
            'received_by' => $complaint->received_by,
            'type' => $complaint->type,
            'location' => $complaint->location,
            'priority' => $complaint->priority,
            'description' => $complaint->description,
            'status' => $complaint->status,
            'fix_by' => $complaint->fix_by?->toDateString(),
            'is_overdue' => $complaint->isOverdue(),
            'reopen_count' => $complaint->reopen_count,
            'resolved_at' => $complaint->resolved_at?->toIso8601String(),
            'closed_at' => $complaint->closed_at?->toIso8601String(),
            'age_days' => $complaint->created_at ? (int) $complaint->created_at->diffInDays(now()) : null,
            'flat' => $complaint->flat ? [
                'id' => $complaint->flat->id,
                'label' => $complaint->flat->label(),
            ] : null,
            'engineer' => $complaint->engineer ? [
                'id' => $complaint->engineer->id,
                'name' => $complaint->engineer->name,
            ] : null,
            'labour' => $complaint->labour ? [
                'id' => $complaint->labour->id,
                'name' => $complaint->labour->name,
                'trade' => $complaint->labour->trade,
            ] : null,
            'work_on_at' => $complaint->work_on_at?->toIso8601String(),
            'labour_instruction' => $complaint->labour_instruction,
            'resolution_notes' => $complaint->resolution_notes,
            'done_by' => $complaint->done_by,
            'ponding_test' => $complaint->ponding_test,
            'created_at' => $complaint->created_at?->toIso8601String(),
        ];

        if ($detailed) {
            if ($complaint->relationLoaded('attachments')) {
                $payload['attachments'] = $complaint->attachments->map(fn (ComplaintAttachment $a) => [
                    'id' => $a->id,
                    'kind' => $a->kind,
                    'url' => $a->url,
                ])->values();
            }
            if ($complaint->relationLoaded('events')) {
                $payload['events'] = $complaint->events->map(fn (ComplaintEvent $e) => [
                    'id' => $e->id,
                    'type' => $e->type,
                    'body' => $e->body,
                    'user' => $e->user?->name,
                    'created_at' => $e->created_at?->toIso8601String(),
                ])->values();
            }
        }

        return $payload;
    }
}
