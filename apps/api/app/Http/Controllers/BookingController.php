<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\BookingStageChange;
use App\Models\Enquiry;
use App\Models\Flat;
use App\Models\PaymentMode;
use App\Models\Role;
use App\Services\Sales\BookingLedger;
use App\Services\Sales\BookingLifecycle;
use App\Services\Sales\FollowUps;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\Listing;
use App\Support\Phone;
use App\Support\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingLifecycle $lifecycle,
        private readonly BookingLedger $ledger,
        private readonly FollowUps $followUps,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $request->validate([
            'queue' => ['nullable', Rule::in(['booking', 'payment', 'refund', 'any'])],
        ]);

        $filtered = Booking::query()->where('project_id', $project->id);
        Listing::search($filtered, $request->string('q')->toString(), ['customer_name', 'customer_mobile', 'flat.number']);
        if ($request->filled('wing')) {
            $filtered->whereHas('flat', fn ($q) => $q->where('wing', $request->string('wing')->toString()));
        }

        $queue = $request->string('queue')->toString();
        if ($queue === 'booking') {
            $filtered->where('approval_status', Booking::APPROVAL_PENDING)
                ->where('stage', '!=', Booking::STAGE_CANCELLED);
        } elseif ($queue === 'payment') {
            $filtered->whereHas('payments', fn ($q) => $q->where('approval_status', BookingPayment::STATUS_PENDING));
        } elseif ($queue === 'refund') {
            $filtered->whereHas('refunds', fn ($q) => $q->where('status', BookingRefund::STATUS_PENDING));
        } elseif ($queue === 'any') {
            $filtered->where(function ($q) {
                $q->where(function ($pending) {
                    $pending->where('approval_status', Booking::APPROVAL_PENDING)
                        ->where('stage', '!=', Booking::STAGE_CANCELLED);
                })
                    ->orWhereHas('payments', fn ($p) => $p->where('approval_status', BookingPayment::STATUS_PENDING))
                    ->orWhereHas('refunds', fn ($r) => $r->where('status', BookingRefund::STATUS_PENDING));
            });
        }

        $withRelations = [
            'flat:id,wing,number,configuration,carpet_area,status',
            'notes' => fn ($q) => $q->latest()->limit(1),
        ];

        $table = (clone $filtered)->with($withRelations)->withMoney()->orderByDesc('booking_date')->orderByDesc('id');
        if (in_array($request->string('stage')->toString(), Booking::STAGES, true)) {
            $table->where('stage', $request->string('stage')->toString());
        }
        $page = $table->paginate(Listing::perPage($request));

        // The board shows the newest cards per stage; the count says how many exist in total.
        $stageCounts = (clone $filtered)->selectRaw('stage, COUNT(*) as c')->groupBy('stage')->pluck('c', 'stage');
        $perColumn = min(max($request->integer('per_column', 30), 1), 100);
        $kanban = [];
        foreach (Booking::STAGES as $stage) {
            $kanban[$stage] = (clone $filtered)
                ->with($withRelations)
                ->withMoney()
                ->where('stage', $stage)
                ->orderByDesc('booking_date')
                ->orderByDesc('id')
                ->limit($perColumn)
                ->get()
                ->map(fn (Booking $b) => $this->serialize($b, withLatestNote: true))
                ->values();
        }

        $totalFlats = Flat::query()->where('project_id', $project->id)->count();
        $bookedFlats = Flat::query()->where('project_id', $project->id)->where('status', Flat::STATUS_BOOKED)->count();
        $wings = Flat::query()->where('project_id', $project->id)->distinct()->orderBy('wing')->pluck('wing');

        return response()->json([
            'summary' => [
                'booked' => $bookedFlats,
                'total' => $totalFlats,
                'pending_bookings' => Booking::query()
                    ->where('project_id', $project->id)
                    ->where('approval_status', Booking::APPROVAL_PENDING)
                    ->where('stage', '!=', Booking::STAGE_CANCELLED)
                    ->count(),
                'pending_payments' => BookingPayment::query()
                    ->whereHas('booking', fn ($q) => $q->where('project_id', $project->id))
                    ->where('approval_status', BookingPayment::STATUS_PENDING)
                    ->count(),
                'pending_refunds' => BookingRefund::query()
                    ->whereHas('booking', fn ($q) => $q->where('project_id', $project->id))
                    ->where('status', BookingRefund::STATUS_PENDING)
                    ->count(),
            ],
            'data' => collect($page->items())->map(fn (Booking $b) => $this->serialize($b, withLatestNote: true))->values(),
            'meta' => Listing::meta($page),
            'kanban' => $kanban,
            'stage_counts' => collect(Booking::STAGES)->mapWithKeys(fn ($s) => [$s => (int) ($stageCounts[$s] ?? 0)]),
            'wings' => $wings,
        ]);
    }

    public function followUps(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        // Bucket edges are computed in the business timezone (config app.timezone).
        $now = now(config('app.timezone'));
        $startOfToday = $now->copy()->startOfDay()->toDateTimeString();
        $endOfToday = $now->copy()->endOfDay()->toDateTimeString();
        $endOfWeek = $now->copy()->endOfWeek()->toDateTimeString();

        $kind = in_array($request->string('kind')->toString(), ['booking', 'enquiry'], true) ? $request->string('kind')->toString() : '';
        $term = $request->string('q')->toString();

        $sources = [];
        if ($kind !== 'enquiry') {
            $q = Booking::query()
                ->where('project_id', $project->id)
                ->where('stage', '!=', Booking::STAGE_CANCELLED)
                ->whereNotNull('next_follow_up_at')
                ->where('next_follow_up_at', '<=', $endOfWeek);
            $sources['booking'] = Listing::search($q, $term, ['customer_name', 'customer_mobile', 'flat.number']);
        }
        if ($kind !== 'booking') {
            $q = Enquiry::query()
                ->where('project_id', $project->id)
                ->whereIn('status', Enquiry::OPEN_STATUSES)
                ->whereNotNull('next_follow_up_at')
                ->where('next_follow_up_at', '<=', $endOfWeek);
            $sources['enquiry'] = Listing::search($q, $term, ['name', 'mobile']);
        }

        $ranges = [
            'overdue' => fn ($q) => $q->where('next_follow_up_at', '<', $startOfToday),
            'today' => fn ($q) => $q->whereBetween('next_follow_up_at', [$startOfToday, $endOfToday]),
            'this_week' => fn ($q) => $q->where('next_follow_up_at', '>', $endOfToday),
        ];

        $counts = array_fill_keys(array_keys($ranges), 0);
        foreach ($sources as $source) {
            $grouped = (clone $source)->toBase()
                ->selectRaw(
                    "CASE WHEN next_follow_up_at < ? THEN 'overdue' WHEN next_follow_up_at <= ? THEN 'today' ELSE 'this_week' END AS bucket, COUNT(*) AS c",
                    [$startOfToday, $endOfToday],
                )
                ->groupBy('bucket')
                ->pluck('c', 'bucket');
            foreach ($grouped as $bucket => $c) {
                $counts[$bucket] += (int) $c;
            }
        }

        $only = array_key_exists($request->string('bucket')->toString(), $ranges) ? $request->string('bucket')->toString() : null;
        $perPage = Listing::perPage($request, 20);
        $data = [];
        $meta = [];
        foreach ($ranges as $bucket => $range) {
            if ($only && $bucket !== $only) {
                continue;
            }
            $page = $this->followUpPage($sources, $range, $perPage, $only ? max(1, $request->integer('page', 1)) : 1);
            $data[$bucket] = $page['items'];
            $meta[$bucket] = $page['meta'];
        }

        return response()->json([
            'data' => $data,
            'counts' => [...$counts, 'total' => array_sum($counts)],
            'meta' => $meta,
            'timezone' => config('app.timezone'),
        ]);
    }

    /**
     * One page of a bucket across bookings and enquiries, ordered by due time,
     * then kind and id so rows never repeat or shift between pages.
     *
     * @param  array<string, Builder>  $sources
     * @return array{items: list<array<string, mixed>>, meta: array<string, int>}
     */
    private function followUpPage(array $sources, \Closure $range, int $perPage, int $page): array
    {
        $union = null;
        foreach ($sources as $kind => $source) {
            $part = $range(clone $source)->toBase()->selectRaw("'{$kind}' AS kind, id, next_follow_up_at");
            $union = $union ? $union->unionAll($part) : $part;
        }

        $paginator = DB::query()
            ->fromSub($union, 'follow_ups')
            ->orderBy('next_follow_up_at')
            ->orderBy('kind')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $rows = collect($paginator->items());
        $bookings = Booking::query()
            ->with([
                'flat:id,wing,number,configuration,carpet_area,status',
                'notes' => fn ($q) => $q->latest()->limit(1),
            ])
            ->withMoney()
            ->whereIn('id', $rows->where('kind', 'booking')->pluck('id'))
            ->get()
            ->keyBy('id');
        $enquiries = Enquiry::query()
            ->whereIn('id', $rows->where('kind', 'enquiry')->pluck('id'))
            ->get()
            ->keyBy('id');

        $items = $rows->map(function ($row) use ($bookings, $enquiries) {
            if ($row->kind === 'booking') {
                $booking = $bookings[$row->id];

                return [
                    ...$this->serialize($booking, withLatestNote: true),
                    'kind' => 'booking',
                    'title' => $booking->customer_name,
                ];
            }
            $enquiry = $enquiries[$row->id];

            return [
                'kind' => 'enquiry',
                'id' => $enquiry->id,
                'title' => $enquiry->name,
                'customer_name' => $enquiry->name,
                'customer_mobile' => $enquiry->mobile,
                'status' => $enquiry->status,
                'next_follow_up_at' => $enquiry->next_follow_up_at?->toIso8601String(),
                'next_follow_up_task' => $enquiry->next_follow_up_task,
                'href' => '/customers/enquiries',
            ];
        })->values()->all();

        return ['items' => $items, 'meta' => Listing::meta($paginator)];
    }

    public function updateStage(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'stage' => ['required', Rule::in(Booking::FLOW)],
            'override' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'confirm' => ['sometimes', 'boolean'],
            'agreement_registration_no' => ['nullable', 'string', 'max:64'],
            'agreement_registered_on' => ['nullable', 'date'],
            'possession_on' => ['nullable', 'date'],
        ]);

        $this->lifecycle->changeStage(
            $booking,
            $user,
            $data['stage'],
            array_intersect_key($data, array_flip(['agreement_registration_no', 'agreement_registered_on', 'possession_on'])),
            override: (bool) ($data['override'] ?? false),
            reason: $data['reason'] ?? null,
            confirmed: (bool) ($data['confirm'] ?? false),
        );
        $booking->load([
            'flat',
            'notes' => fn ($q) => $q->latest()->limit(1),
        ]);

        return response()->json(['data' => $this->serialize($booking, withLatestNote: true)]);
    }

    public function addNote(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'next_follow_up_at' => ['nullable', 'date'],
            'task' => ['nullable', 'string', 'max:255'],
        ]);

        // A note keeps the current follow-up; a date in the same request reschedules it.
        $this->followUps->addNote($booking, $user, $data['body'], $data['next_follow_up_at'] ?? null, $data['task'] ?? null);
        $note = $booking->notes()->reorder('id', 'desc')->where('user_id', $user->id)->where('body', $data['body'])->firstOrFail();

        $booking->load(['flat', 'notes.user:id,name']);

        return response()->json([
            'data' => $this->serialize($booking, detailed: true),
            'note' => [
                'id' => $note->id,
                'body' => $note->body,
                'task' => $note->task,
                'next_follow_up_at' => $note->next_follow_up_at?->toIso8601String(),
                'user' => $user->name,
                'created_at' => $note->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function markFollowUpDone(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $this->followUps->complete($booking, $user);

        return $this->followUpResponse($booking);
    }

    public function scheduleFollowUp(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }
        if (! $booking->isActive()) {
            return response()->json(['message' => 'Cancelled bookings have no follow-ups.'], 422);
        }

        $data = $request->validate([
            'next_follow_up_at' => ['required', 'date'],
            'task' => ['nullable', 'string', 'max:255'],
        ]);

        $this->followUps->schedule($booking, $user, $data['next_follow_up_at'], $data['task'] ?? null);

        return $this->followUpResponse($booking);
    }

    public function clearFollowUp(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->followUps->clear($booking, $user, $data['reason'] ?? null);

        return $this->followUpResponse($booking);
    }

    private function followUpResponse(Booking $booking): JsonResponse
    {
        $booking->load([
            'flat',
            'notes' => fn ($q) => $q->latest()->limit(1),
        ]);

        return response()->json(['data' => $this->serialize($booking, withLatestNote: true)]);
    }

    public function sendFollowUpReminder(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        app(WhatsAppNotifier::class)->followUpReminder($booking);

        return response()->json(['message' => 'Follow-up reminder queued.']);
    }

    public function flats(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $wing = $request->string('wing')->toString() ?: null;

        $flats = Flat::query()
            ->where('project_id', $project->id)
            ->when($wing, fn ($q) => $q->where('wing', $wing))
            ->orderBy('floor', 'desc')
            ->orderBy('number')
            ->get(['id', 'wing', 'number', 'floor', 'configuration', 'carpet_area', 'status']);

        $wings = Flat::query()
            ->where('project_id', $project->id)
            ->distinct()
            ->orderBy('wing')
            ->pluck('wing');

        // Distinct flat types from Settings inventory (e.g. 1 BHK, 2 BHK) for enquiry forms.
        $configurations = Flat::query()
            ->where('project_id', $project->id)
            ->whereNotNull('configuration')
            ->where('configuration', '!=', '')
            ->distinct()
            ->orderBy('configuration')
            ->pluck('configuration')
            ->values();

        return response()->json([
            'wings' => $wings,
            'configurations' => $configurations,
            'data' => $flats,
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
            'enquiry_id' => [
                'nullable',
                Rule::exists('enquiries', 'id')->where('project_id', $project->id),
            ],
            'flat_id' => [
                'required',
                Rule::exists('flats', 'id')->where(fn ($q) => $q->where('project_id', $project->id)->where('status', Flat::STATUS_AVAILABLE)),
            ],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_mobile' => Phone::required(),
            'agreement_value' => ['required', 'numeric', 'gt:0'],
            'parking' => ['nullable', 'string', 'max:64'],
            'booking_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_by' => ['nullable', 'string', 'max:120'],
            'booking_date' => ['required', 'date'],
            'next_follow_up_at' => ['nullable', 'date'],
            'next_follow_up_task' => ['nullable', 'string', 'max:255'],
        ]);

        $booking = $this->lifecycle->create($data, $project, $user);

        $booking->load('flat');

        return response()->json(['data' => $this->serialize($booking)], 201);
    }

    public function show(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $booking->load([
            'flat',
            'notes.user:id,name',
            'payments.mode:id,name',
            'payments.creator:id,name',
            'payments.approver:id,name',
            'refunds.mode:id,name',
            'refunds.creator:id,name',
            'payments.overpaymentAuthorizer:id,name',
            'stageChanges.user:id,name',
        ]);

        return response()->json(['data' => $this->serialize($booking, detailed: true)]);
    }

    public function approve(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $this->lifecycle->approve($booking, $user);

        $booking->load('flat');

        return response()->json(['data' => $this->serialize($booking)]);
    }

    public function reject(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $result = $this->lifecycle->reject($booking, $user, $data['reason']);
        $booking->load('flat');

        return response()->json(['data' => $this->serialize($booking), 'enquiry_reopened' => $result['enquiry_reopened']]);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'enquiry_follow_up_at' => ['nullable', 'date'],
            'enquiry_follow_up_task' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->lifecycle->cancel(
            $booking,
            $user,
            $data['reason'],
            $data['enquiry_follow_up_at'] ?? null,
            $data['enquiry_follow_up_task'] ?? null,
        );
        $booking->load('flat');

        return response()->json(['data' => $this->serialize($booking), 'enquiry_reopened' => $result['enquiry_reopened']]);
    }

    public function addPayment(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'payment_mode_id' => [
                'required',
                Rule::exists('payment_modes', 'id')->where(fn ($q) => $q->where('project_id', $project->id)->where('is_active', true)),
            ],
            'amount' => ['required', 'numeric', 'gt:0'],
            'paid_on' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $payment = $this->ledger->recordPayment($booking, $user, $data);

        $payment->load(['mode:id,name', 'creator:id,name']);

        return response()->json(['data' => $this->serializePayment($payment)], 201);
    }

    public function approvePayment(Request $request, Booking $booking, BookingPayment $payment): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || $payment->booking_id !== $booking->id
            || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'authorize_overpayment' => ['sometimes', 'boolean'],
            'overpayment_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->ledger->approvePayment(
            $booking,
            $payment,
            $user,
            (bool) ($data['authorize_overpayment'] ?? false),
            $data['overpayment_reason'] ?? null,
        );

        return response()->json(['data' => $this->serializePayment($payment->load(['mode:id,name', 'creator:id,name', 'approver:id,name', 'overpaymentAuthorizer:id,name']))]);
    }

    public function rejectPayment(Request $request, Booking $booking, BookingPayment $payment): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || $payment->booking_id !== $booking->id
            || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->ledger->rejectPayment($booking, $payment, $user, $data['reason']);

        return response()->json(['data' => $this->serializePayment($payment->load(['mode:id,name', 'creator:id,name', 'approver:id,name']))]);
    }

    public function addRefund(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_mode_id' => [
                'nullable',
                Rule::exists('payment_modes', 'id')->where(fn ($q) => $q->where('project_id', $project->id)),
            ],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $refund = $this->ledger->requestRefund($booking, $user, $data);

        return response()->json(['data' => $this->serializeRefund($refund->load(['mode:id,name', 'creator:id,name']))], 201);
    }

    public function approveRefund(Request $request, Booking $booking, BookingRefund $refund): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || $refund->booking_id !== $booking->id
            || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        // Approving a refund means ready to pay — mark paid with optional settlement details
        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'payment_mode_id' => [
                'nullable',
                Rule::exists('payment_modes', 'id')->where(fn ($q) => $q->where('project_id', $project->id)),
            ],
        ]);

        $this->ledger->payRefund($booking, $refund, $user, $data);

        return response()->json(['data' => $this->serializeRefund($refund->load(['mode:id,name', 'creator:id,name', 'reviewer:id,name']))]);
    }

    public function rejectRefund(Request $request, Booking $booking, BookingRefund $refund): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || $refund->booking_id !== $booking->id
            || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->ledger->rejectRefund($booking, $refund, $user, $data['reason']);

        return response()->json(['data' => $this->serializeRefund($refund->load(['mode:id,name', 'creator:id,name', 'reviewer:id,name']))]);
    }

    public function paymentModes(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $modes = PaymentMode::query()
            ->where('project_id', $project->id)
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $modes]);
    }

    private function serialize(Booking $booking, bool $detailed = false, bool $withLatestNote = false): array
    {
        $received = $booking->relationLoaded('payments')
            ? (float) $booking->payments->where('approval_status', BookingPayment::STATUS_APPROVED)->sum('amount')
            : $booking->approvedAmount();

        $payload = [
            'id' => $booking->id,
            'customer_name' => $booking->customer_name,
            'customer_mobile' => $booking->customer_mobile,
            'agreement_value' => (float) $booking->agreement_value,
            'parking' => $booking->parking,
            'booking_amount' => $received > 0 ? $received : (float) $booking->booking_amount,
            'paid_by' => $booking->paid_by,
            'booking_date' => $booking->booking_date?->toDateString(),
            'stage' => $booking->stage,
            'next_stage' => $booking->approval_status === Booking::APPROVAL_APPROVED ? $booking->nextStage() : null,
            'agreement_registration_no' => $booking->agreement_registration_no,
            'agreement_registered_on' => $booking->agreement_registered_on?->toDateString(),
            'possession_on' => $booking->possession_on?->toDateString(),
            'approval_status' => $booking->approval_status,
            'payment_status' => $booking->paymentStatus(),
            'received_approved' => $received,
            'refundable' => $booking->refundableAmount(),
            'available_to_refund' => $booking->availableToRefund(),
            'cancel_reason' => $booking->cancel_reason,
            'cancelled_at' => $booking->cancelled_at?->toIso8601String(),
            'next_follow_up_at' => $booking->next_follow_up_at?->toIso8601String(),
            'next_follow_up_task' => $booking->next_follow_up_task,
            'follow_up_badge' => $this->followUpBadge($booking),
            'enquiry_id' => $booking->enquiry_id,
            'type' => 'booking',
            'received_pct' => $booking->agreement_value > 0
                ? round(($received / (float) $booking->agreement_value) * 100, 1)
                : 0,
            'flat' => $booking->relationLoaded('flat') || $booking->flat ? [
                'id' => $booking->flat->id,
                'label' => $booking->flat->label(),
                'wing' => $booking->flat->wing,
                'number' => $booking->flat->number,
                'configuration' => $booking->flat->configuration,
                'carpet_area' => $booking->flat->carpet_area !== null ? (float) $booking->flat->carpet_area : null,
            ] : null,
        ];

        if (($withLatestNote || $detailed) && $booking->relationLoaded('notes')) {
            $latest = $booking->notes->first();
            $payload['latest_note'] = $latest ? [
                'body' => $latest->body,
                'task' => $latest->task,
                'created_at' => $latest->created_at?->toIso8601String(),
            ] : null;
        }

        if ($detailed && $booking->relationLoaded('notes')) {
            $payload['notes'] = $booking->notes->map(fn (BookingNote $n) => [
                'id' => $n->id,
                'body' => $n->body,
                'task' => $n->task,
                'next_follow_up_at' => $n->next_follow_up_at?->toIso8601String(),
                'user' => $n->user?->name,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->values();
        }

        if ($detailed && $booking->relationLoaded('payments')) {
            $payload['payments'] = $booking->payments->map(fn (BookingPayment $p) => $this->serializePayment($p))->values();
        }

        if ($detailed && $booking->relationLoaded('refunds')) {
            $payload['refunds'] = $booking->refunds->map(fn (BookingRefund $r) => $this->serializeRefund($r))->values();
        }

        if ($detailed && $booking->relationLoaded('stageChanges')) {
            $payload['stage_history'] = $booking->stageChanges->map(fn (BookingStageChange $c) => [
                'id' => $c->id,
                'from_stage' => $c->from_stage,
                'to_stage' => $c->to_stage,
                'is_override' => $c->is_override,
                'reason' => $c->reason,
                'user' => $c->user?->name,
                'user_id' => $c->user_id,
                'created_at' => $c->created_at?->toIso8601String(),
            ])->values();
        }

        return $payload;
    }

    private function serializePayment(BookingPayment $p): array
    {
        return [
            'id' => $p->id,
            'booking_id' => $p->booking_id,
            'amount' => (float) $p->amount,
            'paid_on' => $p->paid_on?->toDateString(),
            'reference' => $p->reference,
            'notes' => $p->notes,
            'approval_status' => $p->approval_status,
            'rejection_reason' => $p->rejection_reason,
            'mode' => $p->mode?->name,
            'payment_mode_id' => $p->payment_mode_id,
            'created_by' => $p->creator?->name,
            'approved_by' => $p->approver?->name,
            'approved_at' => $p->approved_at?->toIso8601String(),
            'overpayment_reason' => $p->overpayment_reason,
            'overpayment_authorized_by' => $p->overpayment_authorized_by ? $p->overpaymentAuthorizer?->name : null,
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    private function serializeRefund(BookingRefund $r): array
    {
        return [
            'id' => $r->id,
            'booking_id' => $r->booking_id,
            'amount' => (float) $r->amount,
            'comments' => $r->comments,
            'status' => $r->status,
            'rejection_reason' => $r->rejection_reason,
            'mode' => $r->mode?->name,
            'payment_mode_id' => $r->payment_mode_id,
            'paid_on' => $r->paid_on?->toDateString(),
            'reference' => $r->reference,
            'created_by' => $r->creator?->name,
            'reviewed_by' => $r->reviewer?->name,
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    private function followUpBadge(Booking $booking): string
    {
        if (! $booking->next_follow_up_at) {
            return 'done';
        }

        $today = now()->startOfDay();
        $endOfToday = now()->endOfDay();

        if ($booking->next_follow_up_at->lt($today)) {
            return 'overdue';
        }
        if ($booking->next_follow_up_at->lte($endOfToday)) {
            return 'due';
        }

        return 'upcoming';
    }
}
