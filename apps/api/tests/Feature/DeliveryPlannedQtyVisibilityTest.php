<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectMaterialPlan;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeliveryPlannedQtyVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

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

    public function test_supervisor_never_receives_planned_quantity_but_accounts_does(): void
    {
        Storage::fake('public');
        $this->project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
        $supplier = Supplier::query()->create(['name' => 'Alpha Cement', 'is_active' => true]);
        $cement = Material::query()->create(['name' => 'Cement', 'default_unit' => 'bag', 'is_active' => true]);
        ProjectMaterialPlan::query()->create([
            'project_id' => $this->project->id,
            'material_id' => $cement->id,
            'planned_qty' => 500,
            'unit' => 'bag',
        ]);

        $supervisor = $this->makeUser(Role::GJ, 'supervisor@test.local');
        $accounts = $this->makeUser(Role::KS, 'accounts@test.local');

        // Delivery form data: no plans for the supervisor.
        $this->as($supervisor)->getJson('/api/materials/masters')
            ->assertOk()
            ->assertJsonPath('plans', []);
        $this->as($accounts)->getJson('/api/materials/masters')
            ->assertOk()
            ->assertJsonPath('plans.0.planned_qty', 500);

        // Saving a delivery must not echo the planned quantity back.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->as($supervisor)->post('/api/deliveries', [
            'supplier_id' => $supplier->id,
            'material_id' => $cement->id,
            'quantity' => 10,
            'unit' => 'bag',
            'vehicle_no' => 'MH12AB1234',
            'challan_no' => 'CH-100',
            'challan_photo' => UploadedFile::fake()->createWithContent('challan.png', $png),
        ])->assertCreated()
            ->assertJsonPath('progress.planned', null);

        // Delivery list summaries (planned vs received) are hidden from the supervisor too.
        $this->as($supervisor)->getJson('/api/deliveries')
            ->assertOk()
            ->assertJsonPath('summaries', []);
        $this->as($accounts)->getJson('/api/deliveries')
            ->assertOk()
            ->assertJsonPath('summaries.0.planned', 500);
    }
}
