<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\Enquiry;
use App\Models\Flat;
use App\Models\PaymentMode;
use App\Models\Role;
use App\Services\WhatsApp\WhatsAppNotifier;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $bookings = Booking::query()
            ->with([
                'flat:id,wing,number,configuration,carpet_area,status',
                'notes' => fn ($q) => $q->latest()->limit(1),
            ])
            ->where('project_id', $project->id)
            ->orderByDesc('booking_date')
            ->get();

        $totalFlats = Flat::query()->where('project_id', $project->id)->count();
        $bookedFlats = Flat::query()->where('project_id', $project->id)->where('status', Flat::STATUS_BOOKED)->count();

        $serialized = $bookings->map(fn (Booking $b) => $this->serialize($b, withLatestNote: true));

        $kanban = [];
        foreach (Booking::STAGES as $stage) {
            $kanban[$stage] = $serialized->where('stage', $stage)->values();
        }

        return response()->json([
            'summary' => [
                'booked' => $bookedFlats,
                'total' => $totalFlats,
            ],
            'data' => $serialized->values(),
            'kanban' => $kanban,
        ]);
    }

    public function followUps(Request $request): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if (! $user->hasRole(Role::PS, Role::MC)) {
            return response()->json(['message' => 'Your role cannot perform this action.'], 403);
        }

        $today = now()->startOfDay();
        $endOfToday = now()->endOfDay();
        $endOfWeek = now()->endOfWeek();

        $buckets = [
            'overdue' => [],
            'today' => [],
            'this_week' => [],
        ];

        $bookings = Booking::query()
            ->with([
                'flat:id,wing,number,configuration,carpet_area,status',
                'notes' => fn ($q) => $q->latest()->limit(1),
            ])
            ->where('project_id', $project->id)
            ->where('stage', '!=', Booking::STAGE_CANCELLED)
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $endOfWeek)
            ->orderBy('next_follow_up_at')
            ->get();

        foreach ($bookings as $booking) {
            $at = $booking->next_follow_up_at;
            $item = $this->serialize($booking, withLatestNote: true);
            $item['kind'] = 'booking';
            $item['title'] = $booking->customer_name;
            if ($at->lt($today)) {
                $buckets['overdue'][] = $item;
            } elseif ($at->lte($endOfToday)) {
                $buckets['today'][] = $item;
            } else {
                $buckets['this_week'][] = $item;
            }
        }

        $enquiries = Enquiry::query()
            ->where('project_id', $project->id)
            ->whereIn('status', Enquiry::OPEN_STATUSES)
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', $endOfWeek)
            ->orderBy('next_follow_up_at')
            ->get();

        foreach ($enquiries as $enquiry) {
            $at = $enquiry->next_follow_up_at;
            $item = [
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
            if ($at->lt($today)) {
                $buckets['overdue'][] = $item;
            } elseif ($at->lte($endOfToday)) {
                $buckets['today'][] = $item;
            } else {
                $buckets['this_week'][] = $item;
            }
        }

        foreach ($buckets as $key => $items) {
            usort($buckets[$key], fn ($a, $b) => strcmp($a['next_follow_up_at'] ?? '', $b['next_follow_up_at'] ?? ''));
        }

        return response()->json(['data' => $buckets]);
    }

    public function updateStage(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        if ($booking->stage === Booking::STAGE_CANCELLED) {
            return response()->json(['message' => 'Cancelled bookings cannot change stage.'], 422);
        }

        $data = $request->validate([
            'stage' => ['required', Rule::in(array_values(array_filter(Booking::STAGES, fn ($s) => $s !== Booking::STAGE_CANCELLED)))],
        ]);

        $booking->update(['stage' => $data['stage']]);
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

        $note = BookingNote::query()->create([
            'booking_id' => $booking->id,
            'user_id' => $user->id,
            'body' => $data['body'],
            'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
            'task' => $data['task'] ?? null,
        ]);

        // Latest note sets next follow-up on the booking
        $booking->update([
            'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
            'next_follow_up_task' => $data['task'] ?? null,
        ]);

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

        BookingNote::query()->create([
            'booking_id' => $booking->id,
            'user_id' => $user->id,
            'body' => 'Follow-up marked done.',
            'next_follow_up_at' => null,
            'task' => null,
        ]);

        $booking->update([
            'next_follow_up_at' => null,
            'next_follow_up_task' => null,
        ]);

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

        return response()->json([
            'wings' => $wings,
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
            'customer_mobile' => ['required', 'string', 'max:32'],
            'agreement_value' => ['required', 'numeric', 'gt:0'],
            'parking' => ['nullable', 'string', 'max:64'],
            'booking_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_by' => ['nullable', 'string', 'max:120'],
            'booking_date' => ['required', 'date'],
            'next_follow_up_at' => ['nullable', 'date'],
            'next_follow_up_task' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $booking = DB::transaction(function () use ($data, $project, $user) {
                /** @var Flat $flat */
                $flat = Flat::query()->lockForUpdate()->findOrFail($data['flat_id']);
                if ($flat->status !== Flat::STATUS_AVAILABLE) {
                    abort(422, 'Flat is no longer available.');
                }

                $booking = Booking::query()->create([
                    ...$data,
                    'booking_amount' => $data['booking_amount'] ?? 0,
                    'project_id' => $project->id,
                    'stage' => Booking::STAGE_BOOKED,
                    'approval_status' => Booking::APPROVAL_PENDING,
                    'created_by' => $user->id,
                    'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
                ]);

                // Soft-hold until MC/KS approves
                $flat->update(['status' => Flat::STATUS_RESERVED]);

                if (! empty($data['enquiry_id'])) {
                    Enquiry::query()->where('id', $data['enquiry_id'])->update([
                        'status' => Enquiry::STATUS_BOOKED,
                    ]);
                }

                if (! empty($data['next_follow_up_task']) || ! empty($data['next_follow_up_at'])) {
                    BookingNote::query()->create([
                        'booking_id' => $booking->id,
                        'user_id' => $user->id,
                        'body' => $data['next_follow_up_task'] ?? 'Booking created — awaiting approval.',
                        'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
                        'task' => $data['next_follow_up_task'] ?? null,
                    ]);
                }

                return $booking;
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }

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

        if ($booking->approval_status !== Booking::APPROVAL_PENDING) {
            return response()->json(['message' => 'Booking is not pending approval.'], 422);
        }

        DB::transaction(function () use ($booking, $user) {
            $booking->update([
                'approval_status' => Booking::APPROVAL_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);
            $booking->flat?->update(['status' => Flat::STATUS_BOOKED]);
            BookingNote::query()->create([
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'body' => 'Booking approved.',
            ]);
        });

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

        if ($booking->approval_status !== Booking::APPROVAL_PENDING) {
            return response()->json(['message' => 'Booking is not pending approval.'], 422);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($booking, $user, $data) {
            $booking->update([
                'approval_status' => Booking::APPROVAL_REJECTED,
                'stage' => Booking::STAGE_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $data['reason'],
                'cancelled_by' => $user->id,
            ]);
            $booking->flat?->update(['status' => Flat::STATUS_AVAILABLE]);
            if ($booking->enquiry_id) {
                Enquiry::query()->where('id', $booking->enquiry_id)->update([
                    'status' => Enquiry::STATUS_IN_TALKS,
                ]);
            }
            BookingNote::query()->create([
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'body' => 'Booking rejected: '.$data['reason'],
            ]);
        });

        $booking->load('flat');

        return response()->json(['data' => $this->serialize($booking)]);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        if ($booking->stage === Booking::STAGE_CANCELLED) {
            return response()->json(['message' => 'Booking is already cancelled.'], 422);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($booking, $user, $data) {
            $booking->update([
                'stage' => Booking::STAGE_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $data['reason'],
                'cancelled_by' => $user->id,
                'next_follow_up_at' => null,
                'next_follow_up_task' => null,
            ]);
            $booking->flat?->update(['status' => Flat::STATUS_AVAILABLE]);
            BookingNote::query()->create([
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'body' => 'Booking cancelled: '.$data['reason'],
            ]);
        });

        $booking->load('flat');

        return response()->json(['data' => $this->serialize($booking)]);
    }

    public function addPayment(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::PS, Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        if ($booking->stage === Booking::STAGE_CANCELLED) {
            return response()->json(['message' => 'Cannot add payment to a cancelled booking.'], 422);
        }

        if ($booking->approval_status !== Booking::APPROVAL_APPROVED) {
            return response()->json(['message' => 'Approve the booking before recording payments.'], 422);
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

        $payment = BookingPayment::query()->create([
            ...$data,
            'booking_id' => $booking->id,
            'approval_status' => BookingPayment::STATUS_PENDING,
            'created_by' => $user->id,
        ]);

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

        if ($payment->approval_status !== BookingPayment::STATUS_PENDING) {
            return response()->json(['message' => 'Payment is not pending.'], 422);
        }

        $payment->update([
            'approval_status' => BookingPayment::STATUS_APPROVED,
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        // Keep legacy scalar in sync for older UI
        $booking->update(['booking_amount' => $booking->approvedAmount()]);

        return response()->json(['data' => $this->serializePayment($payment->fresh()->load(['mode:id,name', 'creator:id,name', 'approver:id,name']))]);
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

        if ($payment->approval_status !== BookingPayment::STATUS_PENDING) {
            return response()->json(['message' => 'Payment is not pending.'], 422);
        }

        $payment->update([
            'approval_status' => BookingPayment::STATUS_REJECTED,
            'approved_by' => $user->id,
            'approved_at' => now(),
            'rejection_reason' => $data['reason'],
        ]);

        return response()->json(['data' => $this->serializePayment($payment->fresh()->load(['mode:id,name', 'creator:id,name', 'approver:id,name']))]);
    }

    public function addRefund(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $project = ProjectAccess::requireProject($request, $user);

        if ($booking->project_id !== $project->id || ! $user->hasRole(Role::MC, Role::KS)) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        if ($booking->stage !== Booking::STAGE_CANCELLED) {
            return response()->json(['message' => 'Cancel the booking before creating a refund.'], 422);
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_mode_id' => [
                'nullable',
                Rule::exists('payment_modes', 'id')->where(fn ($q) => $q->where('project_id', $project->id)),
            ],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $refundable = $booking->refundableAmount();
        if ((float) $data['amount'] > $refundable + 0.001) {
            return response()->json([
                'message' => "Refund exceeds refundable balance ({$refundable}).",
            ], 422);
        }

        $refund = BookingRefund::query()->create([
            'booking_id' => $booking->id,
            'payment_mode_id' => $data['payment_mode_id'] ?? null,
            'amount' => $data['amount'],
            'comments' => $data['comments'] ?? null,
            'status' => BookingRefund::STATUS_PENDING,
            'created_by' => $user->id,
        ]);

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

        if ($refund->status !== BookingRefund::STATUS_PENDING) {
            return response()->json(['message' => 'Refund is not pending.'], 422);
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

        $refund->update([
            'status' => BookingRefund::STATUS_PAID,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'paid_on' => $data['paid_on'] ?? now()->toDateString(),
            'reference' => $data['reference'] ?? $refund->reference,
            'payment_mode_id' => $data['payment_mode_id'] ?? $refund->payment_mode_id,
        ]);

        return response()->json(['data' => $this->serializeRefund($refund->fresh()->load(['mode:id,name', 'creator:id,name', 'reviewer:id,name']))]);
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

        if ($refund->status !== BookingRefund::STATUS_PENDING) {
            return response()->json(['message' => 'Refund is not pending.'], 422);
        }

        $refund->update([
            'status' => BookingRefund::STATUS_REJECTED,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'rejection_reason' => $data['reason'],
        ]);

        return response()->json(['data' => $this->serializeRefund($refund->fresh()->load(['mode:id,name', 'creator:id,name', 'reviewer:id,name']))]);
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
            'approval_status' => $booking->approval_status,
            'payment_status' => $booking->paymentStatus(),
            'received_approved' => $received,
            'refundable' => $booking->refundableAmount(),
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
