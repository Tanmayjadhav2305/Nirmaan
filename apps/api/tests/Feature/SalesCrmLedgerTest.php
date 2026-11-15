<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Enquiry;
use App\Models\Flat;
use App\Models\PaymentMode;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesCrmLedgerTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $sales;

    private User $accounts;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['gj', 'Site supervisor'],
            ['ks', 'Accounts'],
            ['ps', 'Sales'],
            ['rm', 'Engineer'],
            ['mc', 'Owner'],
        ] as [$code, $name]) {
            Role::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $this->project = Project::query()->create([
            'name' => 'Test Project',
            'code' => 'TP',
            'is_active' => true,
        ]);

        $this->sales = $this->makeUser('ps', 'sales@test.local');
        $this->accounts = $this->makeUser('ks', 'accounts@test.local');
        $this->supervisor = $this->makeUser('gj', 'gj@test.local');
    }

    private function makeUser(string $role, string $email): User
    {
        $user = User::query()->create([
            'name' => $role,
            'email' => $email,
            'password' => 'password',
            'role_id' => Role::query()->where('code', $role)->value('id'),
            'is_active' => true,
        ]);
        $user->projects()->attach($this->project->id);

        return $user;
    }

    private function headers(User $user): array
    {
        Sanctum::actingAs($user);

        return ['X-Project-Id' => (string) $this->project->id];
    }

    public function test_supervisor_cannot_create_enquiry(): void
    {
        $this->postJson('/api/enquiries', [
            'name' => 'Walk-in',
            'mobile' => '9999999999',
        ], $this->headers($this->supervisor))->assertForbidden();
    }

    public function test_sales_creates_enquiry_and_accounts_approves_booking_payment_cancel_refund(): void
    {
        $enquiry = $this->postJson('/api/enquiries', [
            'name' => 'Anita',
            'mobile' => '9876543210',
            'interest' => 'Hot',
            'next_follow_up_at' => now()->toDateString(),
            'next_follow_up_task' => 'Call back',
        ], $this->headers($this->sales))->assertCreated()->json('data');

        $this->assertSame(Enquiry::STATUS_NEW, $enquiry['status']);

        $this->postJson("/api/enquiries/{$enquiry['id']}/status", [
            'status' => Enquiry::STATUS_IN_TALKS,
        ], $this->headers($this->sales))->assertOk();

        $flat = Flat::query()->create([
            'project_id' => $this->project->id,
            'wing' => 'A',
            'number' => '101',
            'configuration' => '2 BHK',
            'status' => Flat::STATUS_AVAILABLE,
        ]);

        $mode = PaymentMode::query()->create([
            'project_id' => $this->project->id,
            'name' => 'UPI',
            'is_active' => true,
        ]);

        $booking = $this->postJson('/api/bookings', [
            'enquiry_id' => $enquiry['id'],
            'flat_id' => $flat->id,
            'customer_name' => 'Anita',
            'customer_mobile' => '9876543210',
            'agreement_value' => 5000000,
            'booking_amount' => 0,
            'booking_date' => now()->toDateString(),
        ], $this->headers($this->sales))->assertCreated()->json('data');

        $this->assertSame(Booking::APPROVAL_PENDING, $booking['approval_status']);
        $this->assertSame(Flat::STATUS_RESERVED, $flat->fresh()->status);

        $this->postJson("/api/bookings/{$booking['id']}/approve", [], $this->headers($this->accounts))
            ->assertOk();
        $this->assertSame(Flat::STATUS_BOOKED, $flat->fresh()->status);

        $payment = $this->postJson("/api/bookings/{$booking['id']}/payments", [
            'payment_mode_id' => $mode->id,
            'amount' => 200000,
            'paid_on' => now()->toDateString(),
            'reference' => 'UTR1',
        ], $this->headers($this->sales))->assertCreated()->json('data');

        $this->assertSame(BookingPayment::STATUS_PENDING, $payment['approval_status']);

        $this->postJson(
            "/api/bookings/{$booking['id']}/payments/{$payment['id']}/approve",
            [],
            $this->headers($this->accounts),
        )->assertOk();

        $this->postJson("/api/bookings/{$booking['id']}/cancel", [
            'reason' => 'Customer withdrew',
        ], $this->headers($this->accounts))->assertOk();

        $this->assertSame(Flat::STATUS_AVAILABLE, $flat->fresh()->status);

        $refund = $this->postJson("/api/bookings/{$booking['id']}/refunds", [
            'amount' => 150000,
            'payment_mode_id' => $mode->id,
            'comments' => 'Forfeit 50k',
        ], $this->headers($this->accounts))->assertCreated()->json('data');

        $this->postJson(
            "/api/bookings/{$booking['id']}/refunds/{$refund['id']}/approve",
            ['paid_on' => now()->toDateString()],
            $this->headers($this->accounts),
        )->assertOk();

        $this->getJson('/api/customer-money', $this->headers($this->accounts))
            ->assertOk()
            ->assertJsonPath('summary.cancelled', 1);
    }

    public function test_refund_cannot_exceed_refundable(): void
    {
        $flat = Flat::query()->create([
            'project_id' => $this->project->id,
            'wing' => 'B',
            'number' => '202',
            'status' => Flat::STATUS_AVAILABLE,
        ]);
        $mode = PaymentMode::query()->create([
            'project_id' => $this->project->id,
            'name' => 'Cheque',
            'is_active' => true,
        ]);

        $booking = Booking::query()->create([
            'project_id' => $this->project->id,
            'flat_id' => $flat->id,
            'customer_name' => 'Ravi',
            'customer_mobile' => '9000000000',
            'agreement_value' => 4000000,
            'booking_amount' => 100000,
            'booking_date' => now()->toDateString(),
            'stage' => Booking::STAGE_CANCELLED,
            'approval_status' => Booking::APPROVAL_APPROVED,
            'cancelled_at' => now(),
            'cancel_reason' => 'Test',
            'cancelled_by' => $this->accounts->id,
            'created_by' => $this->sales->id,
        ]);

        BookingPayment::query()->create([
            'booking_id' => $booking->id,
            'payment_mode_id' => $mode->id,
            'amount' => 100000,
            'paid_on' => now()->toDateString(),
            'approval_status' => BookingPayment::STATUS_APPROVED,
            'created_by' => $this->sales->id,
            'approved_by' => $this->accounts->id,
            'approved_at' => now(),
        ]);

        $this->postJson("/api/bookings/{$booking->id}/refunds", [
            'amount' => 150000,
            'comments' => 'Too much',
        ], $this->headers($this->accounts))->assertStatus(422);
    }
}
