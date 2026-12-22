<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\BookingPayment;
use App\Models\BookingStageChange;
use App\Models\Enquiry;
use App\Models\Flat;
use App\Models\PaymentMode;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\Sales\BookingLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $sales;

    private User $accounts;

    private User $owner;

    private PaymentMode $mode;

    private int $flatNo = 100;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday, so "this week" has room on both sides.
        Carbon::setTestNow(Carbon::parse('2026-12-02 11:00:00', config('app.timezone')));

        foreach (['gj' => 'Site supervisor', 'ks' => 'Accounts', 'ps' => 'Sales', 'rm' => 'Engineer', 'mc' => 'Owner'] as $code => $name) {
            Role::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $this->project = Project::query()->create(['name' => 'Test Project', 'code' => 'TP', 'is_active' => true]);
        $this->sales = $this->makeUser('ps');
        $this->accounts = $this->makeUser('ks');
        $this->owner = $this->makeUser('mc');
        $this->mode = PaymentMode::query()->create(['project_id' => $this->project->id, 'name' => 'UPI', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role): User
    {
        $user = User::query()->create([
            'name' => strtoupper($role),
            'email' => "{$role}@test.local",
            'password' => 'password',
            'role_id' => Role::query()->where('code', $role)->value('id'),
            'is_active' => true,
        ]);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function as(User $user): array
    {
        Sanctum::actingAs($user);

        return ['X-Project-Id' => (string) $this->project->id];
    }

    private function flat(): Flat
    {
        return Flat::query()->create([
            'project_id' => $this->project->id,
            'wing' => 'A',
            'number' => (string) ++$this->flatNo,
            'status' => Flat::STATUS_AVAILABLE,
        ]);
    }

    private function enquiry(string $status = Enquiry::STATUS_IN_TALKS, array $extra = []): Enquiry
    {
        return Enquiry::query()->create([
            'project_id' => $this->project->id,
            'name' => 'Lead '.uniqid(),
            'mobile' => '98'.random_int(10000000, 99999999),
            'status' => $status,
            'logged_by' => $this->sales->id,
            ...$extra,
        ]);
    }

    private function book(?Enquiry $enquiry = null, ?Flat $flat = null, bool $approve = true, array $extra = []): array
    {
        $flat ??= $this->flat();
        $booking = $this->postJson('/api/bookings', [
            'enquiry_id' => $enquiry?->id,
            'flat_id' => $flat->id,
            'customer_name' => $enquiry?->name ?? 'Walk-in',
            'customer_mobile' => $enquiry?->mobile ?? '9000000000',
            'agreement_value' => 1000000,
            'booking_date' => now()->toDateString(),
            ...$extra,
        ], $this->as($this->sales))->assertCreated()->json('data');

        if ($approve) {
            $this->postJson("/api/bookings/{$booking['id']}/approve", [], $this->as($this->accounts))->assertOk();
        }

        return $booking;
    }

    private function cancel(int $bookingId, array $extra = []): TestResponse
    {
        return $this->postJson("/api/bookings/{$bookingId}/cancel", ['reason' => 'Customer withdrew', ...$extra], $this->as($this->accounts));
    }

    // --- Cancellation --------------------------------------------------------

    public function test_cancelling_reopens_enquiry_releases_flat_and_keeps_history(): void
    {
        $enquiry = $this->enquiry(Enquiry::STATUS_VISITED);
        $flat = $this->flat();
        $booking = $this->book($enquiry, $flat, extra: ['next_follow_up_at' => now()->addDay()->toDateString(), 'next_follow_up_task' => 'Share draft']);
        $this->assertSame(Enquiry::STATUS_BOOKED, $enquiry->fresh()->status);

        $res = $this->cancel($booking['id'], ['enquiry_follow_up_at' => now()->addDays(2)->toDateString(), 'enquiry_follow_up_task' => 'Offer another flat'])
            ->assertOk()
            ->assertJsonPath('enquiry_reopened', true)
            ->assertJsonPath('data.stage', Booking::STAGE_CANCELLED)
            ->assertJsonPath('data.next_follow_up_at', null);
        $this->assertNull($res->json('data.next_follow_up_task'));

        $enquiry->refresh();
        $this->assertSame(Enquiry::STATUS_IN_TALKS, $enquiry->status);
        $this->assertSame('Offer another flat', $enquiry->next_follow_up_task);
        $this->assertSame(Flat::STATUS_AVAILABLE, $flat->fresh()->status);

        // Pre-booking status is preserved in both the activity trail and the audit log.
        $bodies = $enquiry->activities()->pluck('body')->all();
        $this->assertTrue(collect($bodies)->contains(fn ($b) => str_contains($b, 'Moved from Visited to Booked')));
        $this->assertTrue(collect($bodies)->contains(fn ($b) => str_contains($b, 'Moved from Booked to In talks')));
        $statusTrail = AuditLog::query()
            ->where('auditable_type', $enquiry->auditAlias())
            ->where('auditable_id', $enquiry->id)
            ->orderBy('id')
            ->get()
            ->map(fn (AuditLog $l) => [$l->old_values['status'] ?? null, $l->new_values['status'] ?? null])
            ->filter(fn ($pair) => $pair[0] || $pair[1])
            ->values()
            ->all();
        $this->assertContains(['visited', 'booked'], $statusTrail);
        $this->assertContains(['booked', 'in_talks'], $statusTrail);

        // Nothing is deleted: the booking, its notes and stage history remain.
        $this->assertDatabaseHas('bookings', ['id' => $booking['id'], 'stage' => 'cancelled', 'cancel_reason' => 'Customer withdrew']);
        $this->assertDatabaseHas('booking_stage_changes', ['booking_id' => $booking['id'], 'from_stage' => 'booked', 'to_stage' => 'cancelled']);
        $this->assertGreaterThanOrEqual(3, BookingNote::query()->where('booking_id', $booking['id'])->count());
    }

    public function test_cancelling_keeps_enquiry_booked_while_another_booking_is_active(): void
    {
        $enquiry = $this->enquiry();
        $first = $this->book($enquiry);
        $second = $this->book($enquiry);

        $this->cancel($first['id'])->assertOk()->assertJsonPath('enquiry_reopened', false);
        $this->assertSame(Enquiry::STATUS_BOOKED, $enquiry->fresh()->status);
        $this->assertTrue($enquiry->activities()->get()->contains(fn ($a) => str_contains($a->body, "booking #{$second['id']} is still active")));

        $this->cancel($second['id'])->assertOk()->assertJsonPath('enquiry_reopened', true);
        $this->assertSame(Enquiry::STATUS_IN_TALKS, $enquiry->fresh()->status);
    }

    public function test_released_flat_can_be_booked_again(): void
    {
        $flat = $this->flat();
        $first = $this->book(flat: $flat);
        $this->cancel($first['id'])->assertOk();
        $this->assertSame(Flat::STATUS_AVAILABLE, $flat->fresh()->status);

        $this->book(flat: $flat, approve: false);
        $this->assertSame(Flat::STATUS_RESERVED, $flat->fresh()->status);
        $this->assertSame(2, Booking::query()->where('flat_id', $flat->id)->count());
    }

    public function test_rejecting_a_pending_booking_reopens_enquiry_and_frees_flat(): void
    {
        $enquiry = $this->enquiry();
        $flat = $this->flat();
        $booking = $this->book($enquiry, $flat, approve: false);

        $this->postJson("/api/bookings/{$booking['id']}/reject", ['reason' => 'Docs missing'], $this->as($this->accounts))
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'rejected')
            ->assertJsonPath('enquiry_reopened', true);

        $this->assertSame(Enquiry::STATUS_IN_TALKS, $enquiry->fresh()->status);
        $this->assertSame(Flat::STATUS_AVAILABLE, $flat->fresh()->status);
    }

    public function test_cancellation_requires_reason_and_authorised_role(): void
    {
        $booking = $this->book();
        $this->postJson("/api/bookings/{$booking['id']}/cancel", [], $this->as($this->accounts))->assertStatus(422);
        $this->postJson("/api/bookings/{$booking['id']}/cancel", ['reason' => 'x'], $this->as($this->sales))->assertForbidden();
    }

    public function test_concurrent_cancellation_applies_once(): void
    {
        $enquiry = $this->enquiry();
        $flat = $this->flat();
        $booking = $this->book($enquiry, $flat);

        // Two requests that loaded the same booking before either committed.
        $staleA = Booking::query()->findOrFail($booking['id']);
        $staleB = Booking::query()->findOrFail($booking['id']);
        $lifecycle = app(BookingLifecycle::class);

        $lifecycle->cancel($staleA, $this->accounts, 'First');

        try {
            $lifecycle->cancel($staleB, $this->owner, 'Second');
            $this->fail('Second cancellation should be refused.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('Booking is already cancelled.', $e->getMessage());
        }

        $this->cancel($booking['id'])->assertStatus(422);

        $this->assertSame('First', Booking::query()->find($booking['id'])->cancel_reason);
        $this->assertSame(1, BookingStageChange::query()->where('booking_id', $booking['id'])->where('to_stage', 'cancelled')->count());
        $this->assertSame(1, $enquiry->activities()->where('body', 'like', '%Moved from Booked to In talks%')->count());
        $this->assertSame(Flat::STATUS_AVAILABLE, $flat->fresh()->status);
    }

    // --- Follow-ups ----------------------------------------------------------

    public function test_booking_note_without_date_preserves_follow_up(): void
    {
        $booking = $this->book(extra: ['next_follow_up_at' => '2026-12-05', 'next_follow_up_task' => 'Call']);

        // The web form sends explicit nulls when the date is empty.
        $this->postJson("/api/bookings/{$booking['id']}/notes", [
            'body' => 'Spoke to customer',
            'next_follow_up_at' => null,
            'task' => null,
        ], $this->as($this->sales))->assertCreated();

        $fresh = Booking::query()->find($booking['id']);
        $this->assertSame('2026-12-05', $fresh->next_follow_up_at->toDateString());
        $this->assertSame('Call', $fresh->next_follow_up_task);
    }

    public function test_enquiry_note_without_date_preserves_follow_up(): void
    {
        $enquiry = $this->enquiry(extra: ['next_follow_up_at' => '2026-12-05 00:00:00', 'next_follow_up_task' => 'Call']);

        $this->postJson("/api/enquiries/{$enquiry->id}/notes", [
            'body' => 'Left voicemail',
            'next_follow_up_at' => null,
            'task' => null,
        ], $this->as($this->sales))->assertOk();

        $this->assertSame('2026-12-05', $enquiry->fresh()->next_follow_up_at->toDateString());
    }

    public function test_reschedule_and_explicit_clear_keep_history(): void
    {
        $booking = $this->book(extra: ['next_follow_up_at' => '2026-12-03', 'next_follow_up_task' => 'Call']);
        $headers = $this->as($this->sales);

        $this->postJson("/api/bookings/{$booking['id']}/notes", [
            'body' => 'Customer travelling',
            'next_follow_up_at' => '2026-12-06',
            'task' => 'Call again',
        ], $headers)->assertCreated();

        $this->postJson("/api/bookings/{$booking['id']}/follow-up", ['next_follow_up_at' => '2026-12-07'], $headers)
            ->assertOk()
            ->assertJsonPath('data.next_follow_up_task', null);

        $this->postJson("/api/bookings/{$booking['id']}/follow-up/clear", ['reason' => 'Customer asked for space'], $headers)
            ->assertOk()
            ->assertJsonPath('data.next_follow_up_at', null);

        $this->postJson("/api/bookings/{$booking['id']}/follow-up/clear", [], $headers)->assertStatus(422);
        $this->postJson("/api/bookings/{$booking['id']}/follow-up-done", [], $headers)->assertStatus(422);

        $bodies = BookingNote::query()->where('booking_id', $booking['id'])->orderBy('id')->pluck('body')->all();
        $this->assertContains('Follow-up scheduled for 03 Dec 2026 — Call.', $bodies);
        $this->assertContains('Customer travelling', $bodies);
        $this->assertContains('Follow-up rescheduled from 03 Dec 2026 to 06 Dec 2026 — Call again.', $bodies);
        $this->assertContains('Follow-up rescheduled from 06 Dec 2026 to 07 Dec 2026.', $bodies);
        $this->assertContains('Follow-up cleared (was 07 Dec 2026). Reason: Customer asked for space', $bodies);
    }

    public function test_completing_a_follow_up_logs_and_clears(): void
    {
        $enquiry = $this->enquiry(extra: ['next_follow_up_at' => '2026-12-02 00:00:00', 'next_follow_up_task' => 'Call']);

        $this->postJson("/api/enquiries/{$enquiry->id}/follow-up-done", [], $this->as($this->sales))
            ->assertOk()
            ->assertJsonPath('data.next_follow_up_at', null);

        $this->assertSame(1, $enquiry->activities()->where('type', 'follow_up')->where('body', 'Follow-up done: 02 Dec 2026 — Call.')->count());
    }

    // --- Follow-up list ------------------------------------------------------

    public function test_follow_up_list_groups_pages_and_filters(): void
    {
        $tz = config('app.timezone');
        // Boundaries: 23:59:59 yesterday is overdue, 00:00 today is today, 23:59:59 today is today.
        $this->enquiry(extra: ['name' => 'Overdue A', 'next_follow_up_at' => Carbon::parse('2026-12-01 23:59:59', $tz)]);
        $this->enquiry(extra: ['name' => 'Overdue B', 'next_follow_up_at' => Carbon::parse('2026-11-28 10:00:00', $tz)]);
        $this->enquiry(extra: ['name' => 'Today A', 'next_follow_up_at' => Carbon::parse('2026-12-02 00:00:00', $tz)]);
        $this->enquiry(extra: ['name' => 'Today B', 'next_follow_up_at' => Carbon::parse('2026-12-02 23:59:59', $tz)]);
        $this->enquiry(extra: ['name' => 'Later', 'next_follow_up_at' => Carbon::parse('2026-12-10 10:00:00', $tz)]);
        $this->enquiry(Enquiry::STATUS_LOST, ['name' => 'Lost lead', 'next_follow_up_at' => Carbon::parse('2026-12-02 10:00:00', $tz)]);
        foreach (range(1, 3) as $i) {
            $this->book(extra: ['customer_name' => "Buyer {$i}", 'next_follow_up_at' => "2026-12-0{$i}"]);
        }
        $cancelled = $this->book(extra: ['customer_name' => 'Gone', 'next_follow_up_at' => '2026-12-04']);
        Booking::query()->whereKey($cancelled['id'])->update(['stage' => Booking::STAGE_CANCELLED]);

        $headers = $this->as($this->sales);
        $all = $this->getJson('/api/bookings/follow-ups?per_page=2', $headers)->assertOk();

        // Overdue: 2 enquiries + Buyer 1 (Dec 1). Today: 2 enquiries + Buyer 2. This week: Buyer 3 only.
        $all->assertJsonPath('counts.overdue', 3)
            ->assertJsonPath('counts.today', 3)
            ->assertJsonPath('counts.this_week', 1)
            ->assertJsonPath('counts.total', 7)
            ->assertJsonPath('meta.today.last_page', 2)
            ->assertJsonCount(2, 'data.today');
        $this->assertSame(['Overdue B', 'Buyer 1'], array_column($all->json('data.overdue'), 'title'));

        $seen = [];
        foreach ([1, 2] as $page) {
            $res = $this->getJson("/api/bookings/follow-ups?bucket=today&per_page=2&page={$page}", $headers)->assertOk();
            $this->assertSame(['today'], array_keys($res->json('data')));
            foreach ($res->json('data.today') as $item) {
                $seen[] = $item['kind'].'-'.$item['id'];
            }
        }
        $this->assertCount(3, $seen);
        $this->assertCount(3, array_unique($seen));

        $this->getJson('/api/bookings/follow-ups?kind=booking', $headers)
            ->assertJsonPath('counts.total', 3)
            ->assertJsonPath('data.today.0.title', 'Buyer 2');
        $this->getJson('/api/bookings/follow-ups?q=Today', $headers)
            ->assertJsonPath('counts.total', 2)
            ->assertJsonPath('counts.today', 2);

        $this->getJson('/api/bookings/follow-ups', $this->as($this->accounts))->assertForbidden();
    }

    // --- Stages --------------------------------------------------------------

    public function test_stage_moves_one_step_at_a_time_with_required_details(): void
    {
        $booking = $this->book();
        $url = "/api/bookings/{$booking['id']}/stage";
        $headers = $this->as($this->sales);

        $this->postJson($url, ['stage' => 'agreement_registered'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('next_stage', 'agreement_pending');
        $this->postJson($url, ['stage' => 'cancelled'], $headers)->assertStatus(422);

        $this->postJson($url, ['stage' => 'agreement_pending'], $headers)->assertOk()->assertJsonPath('data.next_stage', 'agreement_registered');

        $this->postJson($url, ['stage' => 'agreement_registered'], $headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['agreement_registration_no', 'agreement_registered_on']);
        $this->postJson($url, [
            'stage' => 'agreement_registered',
            'agreement_registration_no' => 'REG/2026/77',
            'agreement_registered_on' => '2026-12-01',
        ], $headers)->assertOk()->assertJsonPath('data.agreement_registration_no', 'REG/2026/77');

        $this->postJson($url, ['stage' => 'possession'], $headers)->assertStatus(422)->assertJsonValidationErrors(['possession_on']);
        $this->postJson($url, ['stage' => 'possession', 'possession_on' => '2026-12-02'], $headers)
            ->assertOk()
            ->assertJsonPath('data.next_stage', null);

        $this->postJson($url, ['stage' => 'agreement_pending'], $headers)->assertStatus(422);
        $this->assertSame(3, BookingStageChange::query()->where('booking_id', $booking['id'])->where('is_override', false)->count());
    }

    public function test_pending_or_cancelled_bookings_cannot_change_stage(): void
    {
        $pending = $this->book(approve: false);
        $this->postJson("/api/bookings/{$pending['id']}/stage", ['stage' => 'agreement_pending'], $this->as($this->sales))->assertStatus(422);

        $cancelled = $this->book();
        $this->cancel($cancelled['id'])->assertOk();
        $this->postJson("/api/bookings/{$cancelled['id']}/stage", ['stage' => 'agreement_pending'], $this->as($this->owner))->assertStatus(422);
    }

    public function test_stage_override_needs_owner_or_accounts_reason_and_confirmation(): void
    {
        $booking = $this->book();
        $url = "/api/bookings/{$booking['id']}/stage";
        $jump = ['stage' => 'possession', 'possession_on' => '2026-12-02', 'override' => true];

        $this->postJson($url, [...$jump, 'reason' => 'Legacy', 'confirm' => true], $this->as($this->sales))->assertForbidden();
        $this->postJson($url, [...$jump, 'confirm' => true], $this->as($this->owner))->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->postJson($url, [...$jump, 'reason' => 'Migrated from old register'], $this->as($this->owner))->assertStatus(422)->assertJsonValidationErrors(['confirm']);

        $this->postJson($url, [...$jump, 'reason' => 'Migrated from old register', 'confirm' => true], $this->as($this->owner))
            ->assertOk()
            ->assertJsonPath('data.stage', 'possession');

        $this->postJson($url, ['stage' => 'agreement_pending', 'override' => true, 'reason' => 'Registration rejected', 'confirm' => true], $this->as($this->accounts))
            ->assertOk()
            ->assertJsonPath('data.stage', 'agreement_pending');

        $history = $this->getJson("/api/bookings/{$booking['id']}", $this->as($this->owner))->json('data.stage_history');
        $this->assertCount(2, $history);
        $this->assertSame(['possession', 'agreement_pending', true, 'Registration rejected', $this->accounts->id], [
            $history[0]['from_stage'], $history[0]['to_stage'], $history[0]['is_override'], $history[0]['reason'], $history[0]['user_id'],
        ]);
        $this->assertSame(['booked', 'possession', $this->owner->id], [$history[1]['from_stage'], $history[1]['to_stage'], $history[1]['user_id']]);
        $this->assertNotNull($history[0]['created_at']);
    }

    // --- Enquiry transitions -------------------------------------------------

    public function test_enquiry_status_transitions(): void
    {
        $enquiry = $this->enquiry(Enquiry::STATUS_NEW);
        $url = "/api/enquiries/{$enquiry->id}/status";
        $headers = $this->as($this->sales);

        $this->postJson($url, ['status' => 'visited'], $headers)->assertOk();
        $this->assertNotNull($enquiry->fresh()->site_visit_at);
        $this->postJson($url, ['status' => 'new'], $headers)->assertStatus(422);
        $this->postJson($url, ['status' => 'on_hold'], $headers)->assertOk();
        $this->postJson($url, ['status' => 'in_talks'], $headers)->assertOk();
        $this->postJson($url, ['status' => 'booked'], $headers)->assertStatus(422);
        $this->postJson($url, ['status' => 'lost'], $headers)->assertStatus(422);
        $this->postJson($url, ['status' => 'lost', 'lost_reason' => 'Budget'], $headers)->assertOk();
        $this->postJson($url, ['status' => 'visited'], $headers)->assertStatus(422)->assertJsonPath('allowed_statuses', ['in_talks']);
        $this->postJson($url, ['status' => 'in_talks'], $headers)->assertOk()->assertJsonPath('data.lost_reason', null);

        $types = $enquiry->activities()->where('type', 'status_change')->count();
        $this->assertSame(5, $types);

        $booked = $this->enquiry();
        $this->book($booked);
        $this->postJson("/api/enquiries/{$booked->id}/status", ['status' => 'in_talks'], $this->as($this->sales))->assertStatus(422);
    }

    // --- Money ---------------------------------------------------------------

    private function pay(int $bookingId, float $amount): int
    {
        return $this->postJson("/api/bookings/{$bookingId}/payments", [
            'payment_mode_id' => $this->mode->id,
            'amount' => $amount,
            'paid_on' => now()->toDateString(),
        ], $this->as($this->sales))->assertCreated()->json('data.id');
    }

    public function test_collections_count_only_approved_payments_and_paid_refunds(): void
    {
        $booking = $this->book();
        $id = $booking['id'];

        $approved = $this->pay($id, 300000);
        $this->postJson("/api/bookings/{$id}/payments/{$approved}/approve", [], $this->as($this->accounts))->assertOk();
        $rejected = $this->pay($id, 50000);
        $this->postJson("/api/bookings/{$id}/payments/{$rejected}/reject", ['reason' => 'Bounced'], $this->as($this->accounts))->assertOk();
        $this->pay($id, 70000); // stays pending

        $this->getJson("/api/bookings/{$id}", $this->as($this->accounts))
            ->assertJsonPath('data.received_approved', 300000)
            ->assertJsonPath('data.payment_status', 'partial');

        $this->cancel($id)->assertOk();

        $first = $this->postJson("/api/bookings/{$id}/refunds", ['amount' => 200000], $this->as($this->accounts))->assertCreated()->json('data.id');
        // The pending refund reserves 200k, so only 100k is left to claim.
        $this->postJson("/api/bookings/{$id}/refunds", ['amount' => 150000], $this->as($this->accounts))
            ->assertStatus(422)
            ->assertJsonPath('available_to_refund', 100000);
        $second = $this->postJson("/api/bookings/{$id}/refunds", ['amount' => 100000], $this->as($this->accounts))->assertCreated()->json('data.id');

        $this->postJson("/api/bookings/{$id}/refunds/{$first}/approve", [], $this->as($this->accounts))->assertOk();
        $this->postJson("/api/bookings/{$id}/refunds/{$second}/reject", ['reason' => 'Forfeit'], $this->as($this->accounts))->assertOk();

        $this->getJson("/api/bookings/{$id}", $this->as($this->accounts))
            ->assertJsonPath('data.received_approved', 300000)
            ->assertJsonPath('data.refundable', 100000)
            ->assertJsonPath('data.available_to_refund', 100000);
    }

    public function test_overpayment_needs_explicit_authorization(): void
    {
        $booking = $this->book();
        $id = $booking['id'];
        $first = $this->pay($id, 900000);
        $this->postJson("/api/bookings/{$id}/payments/{$first}/approve", [], $this->as($this->accounts))->assertOk();

        $extra = $this->pay($id, 200000);
        $url = "/api/bookings/{$id}/payments/{$extra}/approve";

        $this->postJson($url, [], $this->as($this->accounts))
            ->assertStatus(422)
            ->assertJsonPath('code', 'overpayment_requires_authorization')
            ->assertJsonPath('after_approval', 1100000);
        $this->postJson($url, ['authorize_overpayment' => true], $this->as($this->accounts))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['overpayment_reason']);
        $this->postJson($url, [], $this->as($this->sales))->assertForbidden();

        $this->postJson($url, ['authorize_overpayment' => true, 'overpayment_reason' => 'Includes parking charges'], $this->as($this->owner))
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved')
            ->assertJsonPath('data.overpayment_reason', 'Includes parking charges')
            ->assertJsonPath('data.overpayment_authorized_by', 'MC');

        $this->postJson($url, [], $this->as($this->accounts))->assertStatus(422)->assertJsonPath('message', 'Payment is not pending.');
    }

    public function test_booking_queues_list_pending_work_for_accounts(): void
    {
        $waiting = $this->book(approve: false, extra: ['customer_name' => 'Waiting Buyer']);
        $open = $this->book(extra: ['customer_name' => 'Open Buyer']);
        $this->pay($open['id'], 50000);

        $this->getJson('/api/bookings?queue=booking', $this->as($this->accounts))
            ->assertOk()
            ->assertJsonPath('summary.pending_bookings', 1)
            ->assertJsonPath('summary.pending_payments', 1)
            ->assertJsonPath('data.0.id', $waiting['id']);

        $this->getJson('/api/bookings?queue=payment', $this->as($this->accounts))
            ->assertOk()
            ->assertJsonPath('data.0.id', $open['id']);

        $this->getJson('/api/bookings?queue=any', $this->as($this->accounts))
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/bookings?queue=unknown', $this->as($this->accounts))
            ->assertStatus(422);
    }

    public function test_decided_payments_cannot_be_silently_modified(): void
    {
        $booking = $this->book();
        $paymentId = $this->pay($booking['id'], 100000);
        $this->postJson("/api/bookings/{$booking['id']}/payments/{$paymentId}/approve", [], $this->as($this->accounts))->assertOk();

        $payment = BookingPayment::query()->findOrFail($paymentId);
        $this->expectException(\LogicException::class);
        $payment->update(['amount' => 1]);
    }
}
