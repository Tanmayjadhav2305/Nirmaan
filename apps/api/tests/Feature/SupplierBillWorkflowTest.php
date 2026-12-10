<?php

namespace Tests\Feature;

use App\Models\AgreedRate;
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

class SupplierBillWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Supplier $supplierA;

    private Supplier $supplierB;

    private Material $cement;

    private Material $sand;

    private User $supervisor;

    private User $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
        $this->supplierA = Supplier::query()->create(['name' => 'Alpha Cement', 'is_active' => true]);
        $this->supplierB = Supplier::query()->create(['name' => 'Beta Sand', 'is_active' => true]);
        $this->cement = Material::query()->create(['name' => 'Cement', 'default_unit' => 'bag', 'is_active' => true]);
        $this->sand = Material::query()->create(['name' => 'Sand', 'default_unit' => 'brass', 'is_active' => true]);

        $this->supervisor = $this->makeUser(Role::GJ, 'supervisor@test.local');
        $this->accounts = $this->makeUser(Role::KS, 'accounts@test.local');
    }

    private function makeUser(string $roleCode, string $email): User
    {
        $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => strtoupper($roleCode)]);
        $user = User::query()->create([
            'name' => $email,
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
            'role_id' => $role->id,
        ]);
        $user->projects()->sync([$this->project->id]);

        return $user->load('role', 'projects');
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

    private function logDelivery(Supplier $supplier, Material $material, float $qty, string $unit, bool $challan = true): Delivery
    {
        $payload = [
            'supplier_id' => $supplier->id,
            'material_id' => $material->id,
            'quantity' => $qty,
            'unit' => $unit,
            'vehicle_no' => 'MH12AB1234',
            'challan_no' => 'CH-'.random_int(100, 999),
            'remarks' => 'Unloaded near gate',
        ];
        if ($challan) {
            $payload['challan_photo'] = UploadedFile::fake()->createWithContent('challan.png', base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
            ));
        }

        $res = $this->as($this->supervisor)->post('/api/deliveries', $payload)->assertCreated();

        return Delivery::query()->findOrFail($res->json('data.id'));
    }

    private function billPayload(array $deliveryIds, array $lines, array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplierA->id,
            'bill_no' => 'INV-100',
            'bill_date' => now()->toDateString(),
            'gst_pct' => 18,
            'delivery_ids' => $deliveryIds,
            'lines' => $lines,
            'invoice' => UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf'),
        ], $overrides);
    }

    public function test_full_flow_create_verify_approve_marks_deliveries_billed(): void
    {
        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');
        $d2 = $this->logDelivery($this->supplierA, $this->cement, 5, 'bag');
        $this->logDelivery($this->supplierB, $this->sand, 2, 'brass');

        $this->assertSame('DL-'.str_pad((string) $d1->id, 4, '0', STR_PAD_LEFT), $d1->number);
        $this->assertSame(Delivery::STATUS_NOT_BILLED, $d1->status);
        $this->assertSame('Unloaded near gate', $d1->remarks);

        $suppliers = $this->as($this->accounts)->getJson('/api/supplier-bills/billable-suppliers')->assertOk();
        $this->assertEqualsCanonicalizing(
            [[$this->supplierA->id, 2], [$this->supplierB->id, 1]],
            collect($suppliers->json('data'))->map(fn ($s) => [$s['id'], $s['deliveries_count']])->all(),
        );

        $this->as($this->accounts)
            ->getJson('/api/supplier-bills/billable-deliveries?supplier_id='.$this->supplierA->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $create = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload(
            [$d1->id, $d2->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 15, 'rate_on_bill' => 400]],
        ))->assertCreated();

        $billId = $create->json('data.id');
        $create->assertJsonPath('data.status', SupplierBill::STATUS_PENDING)
            ->assertJsonPath('data.billed_amount', 7080)
            ->assertJsonPath('verification.can_approve', true)
            ->assertJsonPath('verification.lines.0.delivered_qty', 15)
            ->assertJsonCount(2, 'deliveries');

        // Pending bill holds its deliveries without billing them.
        $this->assertSame(Delivery::STATUS_NOT_BILLED, $d1->fresh()->status);
        $remaining = collect($this->as($this->accounts)->getJson('/api/supplier-bills/billable-suppliers')->json('data'))->pluck('id');
        $this->assertNotContains($this->supplierA->id, $remaining);

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', SupplierBill::STATUS_APPROVED)
            ->assertJsonPath('data.approved_by', $this->accounts->name);

        $this->assertSame(Delivery::STATUS_BILLED, $d1->fresh()->status);
        $this->assertSame(Delivery::STATUS_BILLED, $d2->fresh()->status);

        $show = $this->as($this->accounts)->getJson("/api/supplier-bills/{$billId}")->assertOk();
        $this->assertSame(['created', 'approved'], collect($show->json('events'))->pluck('action')->all());

        // Approved bills are read-only and cannot be approved twice.
        $this->as($this->accounts)->patch("/api/supplier-bills/{$billId}", $this->billPayload(
            [$d1->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 10, 'rate_on_bill' => 400]],
        ))->assertStatus(422);
        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertStatus(422);

        $this->as($this->accounts)->getJson('/api/deliveries?billing=billed')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.bill.bill_no', 'INV-100');
    }

    public function test_quantity_mismatch_blocks_approval(): void
    {
        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');

        $billId = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload(
            [$d1->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 12, 'rate_on_bill' => 400]],
        ))->assertCreated()
            ->assertJsonPath('verification.can_approve', false)
            ->assertJsonPath('verification.lines.0.qty_diff', 2)
            ->json('data.id');

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertStatus(422);
        $this->assertSame(Delivery::STATUS_NOT_BILLED, $d1->fresh()->status);
    }

    public function test_missing_invoice_blocks_approval(): void
    {
        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');

        $payload = $this->billPayload(
            [$d1->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 10, 'rate_on_bill' => 400]],
        );
        unset($payload['invoice']);

        $billId = $this->as($this->accounts)->post('/api/supplier-bills', $payload)
            ->assertCreated()
            ->assertJsonPath('verification.documents.invoice_uploaded', false)
            ->assertJsonPath('verification.can_approve', false)
            ->json('data.id');

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertStatus(422);
    }

    public function test_send_back_keeps_deliveries_unbilled_and_resubmit_keeps_bill_number(): void
    {
        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');
        $d2 = $this->logDelivery($this->supplierA, $this->cement, 4, 'bag');

        $billId = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload(
            [$d1->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 14, 'rate_on_bill' => 400]],
        ))->assertCreated()->json('data.id');

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/send-back", ['reason' => ''])
            ->assertStatus(422);

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/send-back", ['reason' => 'Qty 14 but only 10 delivered'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierBill::STATUS_SENT_BACK);

        $this->assertSame(Delivery::STATUS_NOT_BILLED, $d1->fresh()->status);
        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertStatus(422);

        // Resubmit: add the missing delivery; a changed bill number is ignored.
        $this->as($this->accounts)->patch("/api/supplier-bills/{$billId}", $this->billPayload(
            [$d1->id, $d2->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 14, 'rate_on_bill' => 400]],
            ['bill_no' => 'CHANGED-1'],
        ))->assertOk()
            ->assertJsonPath('data.status', SupplierBill::STATUS_PENDING)
            ->assertJsonPath('data.bill_no', 'INV-100')
            ->assertJsonPath('verification.can_approve', true);

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertOk();

        $actions = collect($this->as($this->accounts)->getJson("/api/supplier-bills/{$billId}")->json('events'))->pluck('action')->all();
        $this->assertSame(['created', 'sent_back', 'resubmitted', 'approved'], $actions);
    }

    public function test_rejects_invalid_delivery_selection_and_duplicates(): void
    {
        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');
        $d2 = $this->logDelivery($this->supplierA, $this->sand, 1, 'brass');
        $other = $this->logDelivery($this->supplierB, $this->sand, 2, 'brass');
        $line = [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 10, 'rate_on_bill' => 400]];

        // Delivery from another supplier.
        $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload([$d1->id, $other->id], $line))
            ->assertStatus(422)->assertJsonValidationErrors('delivery_ids');

        // A selected material without an invoice line.
        $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload([$d1->id, $d2->id], $line))
            ->assertStatus(422)->assertJsonValidationErrors('lines');

        $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload([$d1->id], $line))->assertCreated();

        // Same delivery on a second bill.
        $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload([$d1->id], $line, ['bill_no' => 'INV-101']))
            ->assertStatus(422)->assertJsonValidationErrors('delivery_ids');

        // Same bill number for the same supplier.
        $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload(
            [$d2->id],
            [['material_id' => $this->sand->id, 'unit' => 'brass', 'qty' => 1, 'rate_on_bill' => 5000]],
        ))->assertStatus(422)->assertJsonValidationErrors('bill_no');
    }

    public function test_rate_above_agreed_is_a_warning_not_a_block(): void
    {
        AgreedRate::query()->create([
            'project_id' => $this->project->id,
            'supplier_id' => $this->supplierA->id,
            'material_id' => $this->cement->id,
            'rate' => 380,
            'unit' => 'bag',
            'allowed_variance_pct' => 0,
            'applies_from' => now()->subMonth()->toDateString(),
            'set_by' => $this->accounts->id,
        ]);

        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');

        $res = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload(
            [$d1->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 10, 'rate_on_bill' => 400]],
        ))->assertCreated()
            ->assertJsonPath('verification.lines.0.rate_ok', false)
            ->assertJsonPath('verification.lines.0.agreed_rate', 380)
            ->assertJsonPath('verification.can_approve', true);

        $this->assertNotEmpty($res->json('verification.warnings'));
    }

    public function test_cancel_releases_deliveries_and_locks_the_bill(): void
    {
        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');
        $line = [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 10, 'rate_on_bill' => 400]];

        $billId = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload([$d1->id], $line))
            ->assertCreated()->json('data.id');

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/cancel", ['reason' => ''])
            ->assertStatus(422);

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/cancel", ['reason' => 'Entered twice'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierBill::STATUS_CANCELLED);

        $this->assertSame(Delivery::STATUS_NOT_BILLED, $d1->fresh()->status);
        $this->assertSame(0, $d1->fresh()->bills()->count());

        // Cancelled bills are closed for approval, sending back, editing and cancelling again.
        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertStatus(422);
        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/send-back", ['reason' => 'Too late'])->assertStatus(422);
        $this->as($this->accounts)->patch("/api/supplier-bills/{$billId}", $this->billPayload([$d1->id], $line))->assertStatus(422);
        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/cancel", ['reason' => 'Again'])->assertStatus(422);

        // The released delivery can go on a new bill, and the cancelled bill is listed under its own filter.
        $this->as($this->accounts)->getJson('/api/supplier-bills/billable-deliveries?supplier_id='.$this->supplierA->id)
            ->assertOk()->assertJsonCount(1, 'data');
        $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload([$d1->id], $line, ['bill_no' => 'INV-200']))
            ->assertCreated();

        $this->as($this->accounts)->getJson('/api/supplier-bills?status=cancelled')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('counts.cancelled', 1);
    }

    public function test_approved_bill_cannot_be_cancelled(): void
    {
        $d1 = $this->logDelivery($this->supplierA, $this->cement, 10, 'bag');

        $billId = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload(
            [$d1->id],
            [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 10, 'rate_on_bill' => 400]],
        ))->assertCreated()->json('data.id');

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertOk();

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/cancel", ['reason' => 'Changed mind'])
            ->assertStatus(422);
        $this->assertSame(Delivery::STATUS_BILLED, $d1->fresh()->status);
    }

    public function test_supervisor_cannot_create_or_approve_bills(): void
    {
        $this->as($this->supervisor)->getJson('/api/supplier-bills')->assertForbidden();
        $this->as($this->supervisor)->getJson('/api/supplier-bills/billable-suppliers')->assertForbidden();
    }
}
