<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\Material;
use App\Models\Project;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Supplier $supplier;

    private Material $cement;

    private User $supervisor;

    private User $accounts;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
        $this->supplier = Supplier::query()->create(['name' => 'Alpha Cement', 'is_active' => true]);
        $this->cement = Material::query()->create(['name' => 'Cement', 'default_unit' => 'bag', 'is_active' => true]);
        $this->supervisor = $this->makeUser(Role::GJ, 'gj@test.local');
        $this->accounts = $this->makeUser(Role::KS, 'ks@test.local');
        $this->owner = $this->makeUser(Role::MC, 'mc@test.local');
    }

    private function makeUser(string $roleCode, string $email): User
    {
        $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => strtoupper($roleCode)]);
        $user = User::query()->create([
            'name' => $email,
            'email' => $email,
            'password' => 'Secret123',
            'is_active' => true,
            'role_id' => $role->id,
        ]);
        $user->projects()->sync([$this->project->id]);

        return $user;
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken,
            'X-Project-Id' => (string) $this->project->id,
            'Accept' => 'application/json',
        ]);
    }

    private function logDelivery(float $qty): Delivery
    {
        $res = $this->as($this->supervisor)->post('/api/deliveries', [
            'supplier_id' => $this->supplier->id,
            'material_id' => $this->cement->id,
            'quantity' => $qty,
            'unit' => 'bag',
            'challan_photo' => UploadedFile::fake()->createWithContent('challan.png', base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
            )),
        ])->assertCreated();

        return Delivery::query()->findOrFail($res->json('data.id'));
    }

    private function billPayload(array $deliveryIds, float $qty): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'bill_no' => 'INV-1',
            'bill_date' => now()->toDateString(),
            'gst_pct' => 0,
            'delivery_ids' => $deliveryIds,
            'lines' => [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => $qty, 'rate_on_bill' => 400]],
            'invoice' => UploadedFile::fake()->create('invoice.pdf', 50, 'application/pdf'),
        ];
    }

    public function test_every_change_on_a_bill_is_recorded_with_actor_and_before_after_values(): void
    {
        $d1 = $this->logDelivery(10);
        $d2 = $this->logDelivery(4);

        $billId = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload([$d1->id], 10))
            ->assertCreated()->json('data.id');
        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/send-back", ['reason' => 'Missing delivery'])->assertOk();
        $this->as($this->accounts)->patch("/api/supplier-bills/{$billId}", $this->billPayload([$d1->id, $d2->id], 14))->assertOk();
        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertOk();

        $statusChange = AuditLog::query()
            ->where('auditable_type', 'supplier_bill')
            ->where('auditable_id', $billId)
            ->where('event', 'updated')
            ->get()
            ->first(fn (AuditLog $log) => ($log->new_values['status'] ?? null) === SupplierBill::STATUS_APPROVED);
        $this->assertNotNull($statusChange);
        $this->assertSame(SupplierBill::STATUS_PENDING, $statusChange->old_values['status']);
        $this->assertSame($this->accounts->id, $statusChange->user_id);
        $this->assertSame($this->project->id, $statusChange->project_id);
        $this->assertSame('INV-1', $statusChange->label);

        $lineLogs = AuditLog::query()->where('auditable_type', 'supplier_bill_line')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $lineLogs, 'Editing a bill updates its line instead of deleting it.');

        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'supplier_bill', 'event' => 'deliveries_changed']);
        $this->assertTrue(
            AuditLog::query()->where('auditable_type', 'delivery')->where('auditable_id', $d2->id)->where('event', 'updated')
                ->get()->contains(fn (AuditLog $l) => ($l->new_values['status'] ?? null) === Delivery::STATUS_BILLED),
            'Approving marks each delivery billed through the model, so it is audited.',
        );

        $history = $this->as($this->accounts)->getJson("/api/history/supplier_bill/{$billId}")->assertOk()->json('data');
        $this->assertContains('supplier_bill_line', collect($history)->pluck('module')->all());
        $this->assertSame($this->accounts->name, $history[0]['user']['name']);
    }

    public function test_history_respects_roles_and_the_global_log_is_owner_only(): void
    {
        $delivery = $this->logDelivery(5);

        $history = $this->as($this->supervisor)->getJson("/api/history/delivery/{$delivery->id}")->assertOk()->json('data');
        $this->assertSame(
            [['delivery_attachment', 'created'], ['delivery', 'updated'], ['delivery', 'created']],
            collect($history)->map(fn ($h) => [$h['module'], $h['event']])->all(),
        );
        $this->as($this->supervisor)->getJson('/api/history/supplier_bill/1')->assertForbidden();
        $this->as($this->supervisor)->getJson('/api/history/not_a_module/1')->assertForbidden();

        $this->as($this->accounts)->getJson('/api/audit-logs')->assertForbidden();
        $this->as($this->owner)->getJson('/api/audit-logs?module=delivery&user_id='.$this->supervisor->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.module_label', 'Delivery');
        $this->as($this->owner)->getJson('/api/audit-logs?q=Alpha')->assertOk();
    }

    public function test_user_changes_are_audited_without_storing_passwords(): void
    {
        $other = Project::query()->create(['code' => 'p2', 'name' => 'Second Site', 'is_active' => true]);
        $this->owner->projects()->attach($other->id);

        $this->as($this->owner)->patchJson("/api/settings/users/{$this->supervisor->id}", [
            'password' => 'NewTemp2026',
            'project_ids' => [$this->project->id, $other->id],
        ])->assertOk();

        $logs = AuditLog::query()->where('auditable_type', 'user')->where('auditable_id', $this->supervisor->id)->get();
        $this->assertContains('password_reset', $logs->pluck('event')->all());
        $projects = $logs->firstWhere('event', 'projects_changed');
        $this->assertSame(['Second Site'], $projects->new_values['added_projects']);
        $this->assertStringNotContainsString('NewTemp2026', $logs->toJson());
        $this->assertFalse($logs->contains(fn (AuditLog $l) => array_key_exists('password', $l->new_values ?? [])));
    }

    public function test_boolean_changes_are_recorded_as_booleans_on_both_sides(): void
    {
        $this->as($this->owner)->patchJson("/api/settings/suppliers/{$this->supplier->id}", ['is_active' => false])->assertOk();

        $log = AuditLog::query()->where('auditable_type', 'supplier')->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(['is_active' => true], $log->old_values);
        $this->assertSame(['is_active' => false], $log->new_values);
    }

    public function test_audit_rows_cannot_be_edited_or_deleted_through_the_model(): void
    {
        $this->logDelivery(1);
        $log = AuditLog::query()->firstOrFail();

        $log->event = 'tampered';
        $this->assertFalse($log->save());
        $this->assertFalse($log->delete());
        $this->assertNotSame('tampered', $log->fresh()->event);
    }
}
