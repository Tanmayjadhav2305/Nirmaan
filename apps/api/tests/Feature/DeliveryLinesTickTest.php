<?php

namespace Tests\Feature;

use App\Models\AgreedRate;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryLinesTickTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Supplier $supplier;

    private Material $cement;

    private Material $sand;

    private User $supervisor;

    private User $accounts;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
        $this->supplier = Supplier::query()->create(['name' => 'Alpha Cement', 'is_active' => true]);
        $this->cement = Material::query()->create(['name' => 'Cement', 'default_unit' => 'bag', 'is_active' => true]);
        $this->sand = Material::query()->create(['name' => 'Sand', 'default_unit' => 'brass', 'is_active' => true]);

        ProjectMaterialPlan::query()->create([
            'project_id' => $this->project->id,
            'material_id' => $this->cement->id,
            'planned_qty' => 500,
            'unit' => 'bag',
        ]);
        ProjectMaterialPlan::query()->create([
            'project_id' => $this->project->id,
            'material_id' => $this->sand->id,
            'planned_qty' => 40,
            'unit' => 'brass',
        ]);

        $this->supervisor = $this->makeUser(Role::GJ, 'supervisor@test.local');
        $this->accounts = $this->makeUser(Role::KS, 'accounts@test.local');
        $this->owner = $this->makeUser(Role::MC, 'owner@test.local');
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

    public function test_one_challan_saves_as_one_delivery_with_material_lines(): void
    {
        $res = $this->as($this->supervisor)->postJson('/api/deliveries', [
            'supplier_id' => $this->supplier->id,
            'vehicle_no' => 'GJ01AB1234',
            'challan_no' => 'CH-9',
            'lines' => [
                ['material_id' => $this->cement->id, 'quantity' => 80, 'unit' => 'bag'],
                ['material_id' => $this->sand->id, 'quantity' => 4, 'unit' => 'brass'],
            ],
        ])->assertCreated();

        $this->assertSame(1, Delivery::query()->count());
        $this->assertSame(2, DeliveryLine::query()->count());
        $res->assertJsonPath('data.number', 'DL-'.str_pad((string) $res->json('data.id'), 4, '0', STR_PAD_LEFT));
        $this->assertCount(2, $res->json('data.lines'));

        $summaries = collect($this->as($this->accounts)->getJson('/api/deliveries')->assertOk()->json('summaries'))
            ->keyBy('material_id');
        $this->assertSame(80.0, (float) $summaries[$this->cement->id]['received']);
        $this->assertSame(4.0, (float) $summaries[$this->sand->id]['received']);
    }

    public function test_tick_requires_agreed_rate_then_posts_register_by_material(): void
    {
        $created = $this->as($this->supervisor)->postJson('/api/deliveries', [
            'supplier_id' => $this->supplier->id,
            'lines' => [
                ['material_id' => $this->cement->id, 'quantity' => 10, 'unit' => 'bag'],
                ['material_id' => $this->sand->id, 'quantity' => 2, 'unit' => 'brass'],
            ],
        ])->assertCreated();

        $lineIds = collect($created->json('data.lines'))->pluck('id')->all();

        $this->as($this->supervisor)->postJson('/api/deliveries/tick', ['line_ids' => $lineIds])
            ->assertForbidden();

        $this->as($this->accounts)->postJson('/api/deliveries/tick', ['line_ids' => $lineIds])
            ->assertStatus(422);

        AgreedRate::query()->create([
            'project_id' => $this->project->id,
            'supplier_id' => $this->supplier->id,
            'material_id' => $this->cement->id,
            'rate' => 350,
            'unit' => 'bag',
            'applies_from' => now()->toDateString(),
            'set_by' => $this->accounts->id,
        ]);
        AgreedRate::query()->create([
            'project_id' => $this->project->id,
            'supplier_id' => $this->supplier->id,
            'material_id' => $this->sand->id,
            'rate' => 1200,
            'unit' => 'brass',
            'applies_from' => now()->toDateString(),
            'set_by' => $this->accounts->id,
        ]);

        $this->as($this->accounts)->postJson('/api/deliveries/tick', ['line_ids' => [$lineIds[0]]])
            ->assertOk();

        $delivery = Delivery::query()->findOrFail($created->json('data.id'));
        $this->assertSame(Delivery::STATUS_NOT_BILLED, $delivery->fresh()->status);

        $this->as($this->owner)->postJson('/api/deliveries/tick', ['line_ids' => [$lineIds[1]]])
            ->assertOk();

        $this->assertSame(Delivery::STATUS_BILLED, $delivery->fresh()->status);

        $register = $this->as($this->accounts)->getJson('/api/expense-register?kind=delivery')->assertOk();
        $this->assertSame(2, $register->json('meta.total'));
        $this->assertEqualsCanonicalizing(['Cement', 'Sand'], collect($register->json('data'))->pluck('category')->all());
        $this->assertEquals(5900, $register->json('totals.bills'));

        $dash = $this->as($this->accounts)->getJson('/api/dashboard')->assertOk()->json('kpis.expenses');
        $this->assertEquals(5900, $dash['supplier_bills']['amount']);
        $this->assertEquals(5900, $dash['total']);
    }
}
