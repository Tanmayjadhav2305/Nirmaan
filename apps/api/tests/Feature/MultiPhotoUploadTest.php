<?php

namespace Tests\Feature;

use App\Models\Complaint;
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

class MultiPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Supplier $supplier;

    private Material $cement;

    private User $supervisor;

    private User $accounts;

    private User $engineer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
        $this->supplier = Supplier::query()->create(['name' => 'Alpha Cement', 'is_active' => true]);
        $this->cement = Material::query()->create(['name' => 'Cement', 'default_unit' => 'bag', 'is_active' => true]);

        $this->supervisor = $this->makeUser(Role::GJ, 'supervisor@test.local');
        $this->accounts = $this->makeUser(Role::KS, 'accounts@test.local');
        $this->engineer = $this->makeUser(Role::RM, 'engineer@test.local');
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

    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));
    }

    private function deliveryPayload(array $extra = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id,
            'material_id' => $this->cement->id,
            'quantity' => 10,
            'unit' => 'bag',
        ], $extra);
    }

    public function test_delivery_keeps_every_challan_and_material_photo(): void
    {
        $res = $this->as($this->supervisor)->post('/api/deliveries', $this->deliveryPayload([
            'challan_photos' => [$this->png('c1.png'), $this->png('c2.png'), $this->png('c3.png')],
            'material_photos' => [$this->png('m1.png'), $this->png('m2.png')],
        ]))->assertCreated();

        $delivery = Delivery::query()->findOrFail($res->json('data.id'));
        $this->assertSame(3, $delivery->attachments()->where('type', 'challan')->count());
        $this->assertSame(2, $delivery->attachments()->where('type', 'material_photo')->count());

        foreach ($delivery->attachments as $attachment) {
            Storage::disk('public')->assertExists($attachment->path);
        }
    }

    public function test_delivery_still_accepts_the_single_photo_keys(): void
    {
        $res = $this->as($this->supervisor)->post('/api/deliveries', $this->deliveryPayload([
            'challan_photo' => $this->png('c.png'),
            'material_photo' => $this->png('m.png'),
        ]))->assertCreated();

        $this->assertSame(2, Delivery::query()->findOrFail($res->json('data.id'))->attachments()->count());
    }

    public function test_delivery_photo_limit_and_file_type_are_enforced(): void
    {
        $tooMany = array_map(fn ($i) => $this->png("c{$i}.png"), range(1, 9));
        $this->as($this->supervisor)->post('/api/deliveries', $this->deliveryPayload(['challan_photos' => $tooMany]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('challan_photos');

        $this->as($this->supervisor)->post('/api/deliveries', $this->deliveryPayload([
            'challan_photos' => [UploadedFile::fake()->create('slip.pdf', 10, 'application/pdf')],
        ]))->assertStatus(422);

        $this->assertSame(0, Delivery::query()->count());
    }

    private function logDelivery(): Delivery
    {
        $res = $this->as($this->supervisor)->post('/api/deliveries', $this->deliveryPayload([
            'challan_photos' => [$this->png('c.png')],
        ]))->assertCreated();

        return Delivery::query()->findOrFail($res->json('data.id'));
    }

    private function billPayload(Delivery $delivery, array $extra = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id,
            'bill_no' => 'INV-1',
            'bill_date' => now()->toDateString(),
            'gst_pct' => 18,
            'delivery_ids' => [$delivery->id],
            'lines' => [['material_id' => $this->cement->id, 'unit' => 'bag', 'qty' => 10, 'rate_on_bill' => 400]],
        ], $extra);
    }

    public function test_bill_can_carry_several_invoice_files_and_edits_add_or_remove_pages(): void
    {
        $delivery = $this->logDelivery();

        $created = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload($delivery, [
            'invoices' => [
                $this->png('page1.png'),
                $this->png('page2.png'),
                UploadedFile::fake()->create('page3.pdf', 80, 'application/pdf'),
            ],
        ]))->assertCreated()
            ->assertJsonCount(3, 'data.documents')
            ->assertJsonPath('data.documents.2.is_pdf', true)
            ->assertJsonPath('verification.documents.invoice_uploaded', true);

        $billId = $created->json('data.id');
        $firstId = $created->json('data.documents.0.id');
        $this->assertSame(3, SupplierBill::query()->findOrFail($billId)->documents()->count());

        // Remove one page and add another in the same save.
        $this->as($this->accounts)->post("/api/supplier-bills/{$billId}", $this->billPayload($delivery, [
            '_method' => 'PATCH',
            'remove_document_ids' => [$firstId],
            'invoices' => [$this->png('page4.png')],
        ]))->assertOk()->assertJsonCount(3, 'data.documents');

        $names = collect($this->as($this->accounts)->getJson("/api/supplier-bills/{$billId}")->json('data.documents'))
            ->pluck('name')->all();
        $this->assertSame(['page2.png', 'page3.pdf', 'page4.png'], $names);

        // Saving without touching the files keeps them.
        $this->as($this->accounts)->post("/api/supplier-bills/{$billId}", $this->billPayload($delivery, ['_method' => 'PATCH']))
            ->assertOk()->assertJsonCount(3, 'data.documents');
    }

    public function test_removing_every_invoice_file_blocks_approval(): void
    {
        $delivery = $this->logDelivery();

        $created = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload($delivery, [
            'invoice' => $this->png('page1.png'),
        ]))->assertCreated()->assertJsonCount(1, 'data.documents');

        $billId = $created->json('data.id');
        $this->as($this->accounts)->post("/api/supplier-bills/{$billId}", $this->billPayload($delivery, [
            '_method' => 'PATCH',
            'remove_document_ids' => [$created->json('data.documents.0.id')],
        ]))->assertOk()
            ->assertJsonPath('verification.documents.invoice_uploaded', false)
            ->assertJsonPath('verification.can_approve', false);

        $this->as($this->accounts)->postJson("/api/supplier-bills/{$billId}/approve")->assertStatus(422);
    }

    public function test_bill_cannot_remove_another_bills_file(): void
    {
        $delivery = $this->logDelivery();
        $other = $this->logDelivery();

        $a = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload($delivery, [
            'invoice' => $this->png('a.png'),
        ]))->assertCreated();
        $b = $this->as($this->accounts)->post('/api/supplier-bills', $this->billPayload($other, [
            'bill_no' => 'INV-2',
            'invoice' => $this->png('b.png'),
        ]))->assertCreated();

        $this->as($this->accounts)->post('/api/supplier-bills/'.$a->json('data.id'), $this->billPayload($delivery, [
            '_method' => 'PATCH',
            'remove_document_ids' => [$b->json('data.documents.0.id')],
        ]))->assertOk()->assertJsonCount(1, 'data.documents');

        $this->assertSame(1, SupplierBill::query()->findOrFail($b->json('data.id'))->documents()->count());
    }

    private function complaint(): Complaint
    {
        return Complaint::query()->forceCreate([
            'project_id' => $this->project->id,
            'number' => 'CP-0001',
            'customer_name' => 'Customer',
            'type' => 'Leakage',
            'priority' => 'medium',
            'description' => 'Leaking',
            'status' => Complaint::STATUS_ASSIGNED,
            'assigned_engineer_id' => $this->engineer->id,
            'fix_by' => now()->addDays(3)->toDateString(),
            'created_by' => $this->accounts->id,
        ]);
    }

    public function test_complaint_fix_keeps_every_before_and_after_photo(): void
    {
        $complaint = $this->complaint();

        $this->as($this->engineer)->post("/api/complaints/{$complaint->id}/resolve", [
            'resolution_notes' => 'Resealed the joints',
            'before_photos' => [$this->png('b1.png'), $this->png('b2.png')],
            'after_photos' => [$this->png('a1.png'), $this->png('a2.png'), $this->png('a3.png')],
        ])->assertOk();

        $this->assertSame(2, $complaint->attachments()->where('kind', 'before')->count());
        $this->assertSame(3, $complaint->attachments()->where('kind', 'after')->count());
        $this->assertSame(Complaint::STATUS_RESOLVED_TO_VERIFY, $complaint->fresh()->status);
    }

    public function test_complaint_fix_needs_at_least_one_after_photo(): void
    {
        $complaint = $this->complaint();

        $this->as($this->engineer)->post("/api/complaints/{$complaint->id}/resolve", [
            'resolution_notes' => 'Done',
            'before_photos' => [$this->png('b1.png')],
        ])->assertStatus(422)->assertJsonValidationErrors('after_photos');

        $this->assertSame(Complaint::STATUS_ASSIGNED, $complaint->fresh()->status);
        $this->assertSame(0, $complaint->attachments()->count());
    }

    public function test_complaint_fix_still_accepts_the_single_photo_keys(): void
    {
        $complaint = $this->complaint();

        $this->as($this->engineer)->post("/api/complaints/{$complaint->id}/resolve", [
            'resolution_notes' => 'Done',
            'after_photo' => $this->png('a.png'),
        ])->assertOk();

        $this->assertSame(1, $complaint->attachments()->where('kind', 'after')->count());
    }
}
