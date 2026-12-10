<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['gj' => 'Site supervisor', 'ks' => 'Accounts', 'ps' => 'Sales', 'rm' => 'Engineer', 'mc' => 'Owner'] as $code => $name) {
            Role::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }
        $this->project = Project::query()->create(['name' => 'Test Project', 'code' => 'TP', 'is_active' => true]);
    }

    private function fetchAs(string $role, string $url): TestResponse
    {
        $user = User::query()->create([
            'name' => strtoupper($role),
            'email' => $role.'@test.local',
            'password' => 'password',
            'role_id' => Role::query()->where('code', $role)->value('id'),
            'is_active' => true,
        ]);
        $user->projects()->attach($this->project->id);
        Sanctum::actingAs($user);

        return $this->getJson($url, ['X-Project-Id' => (string) $this->project->id]);
    }

    public function test_dashboard_only_contains_what_each_role_can_open(): void
    {
        $accounts = $this->fetchAs('ks', '/api/dashboard')->assertOk()->json();
        foreach (['bills_waiting', 'approved_mtd', 'expenses', 'customer_money'] as $key) {
            $this->assertNotNull($accounts['kpis'][$key], "accounts should see {$key}");
        }
        $this->assertNull($accounts['kpis']['follow_ups']);
        $this->assertNull($accounts['kpis']['complaints']);

        $sales = $this->fetchAs('ps', '/api/dashboard')->assertOk()->json();
        foreach (['bills_waiting', 'approved_mtd', 'not_billed_deliveries', 'expenses', 'customer_money'] as $key) {
            $this->assertNull($sales['kpis'][$key], "sales must not get {$key}");
        }
        $this->assertNotNull($sales['kpis']['follow_ups']);
        $this->assertNotNull($sales['kpis']['complaints']);
        $this->assertSame([], $sales['materials']);

        $owner = $this->fetchAs('mc', '/api/dashboard')->assertOk()->json();
        foreach ($owner['kpis'] as $key => $value) {
            $this->assertNotNull($value, "owner should see {$key}");
        }
    }

    public function test_settings_overview_for_accounts_is_limited_to_suppliers_and_plans(): void
    {
        $accounts = $this->fetchAs('ks', '/api/settings/overview')->assertOk()->json();
        $this->assertSame(['material_plans', 'suppliers'], collect(array_keys($accounts['counts']))->sort()->values()->all());
        $this->assertSame([], $accounts['roles']);

        $owner = $this->fetchAs('mc', '/api/settings/overview')->assertOk()->json();
        $this->assertArrayHasKey('users', $owner['counts']);
        $this->assertArrayHasKey('expense_categories', $owner['counts']);
        $this->assertNotEmpty($owner['roles']);
    }

    public function test_sales_has_no_settings(): void
    {
        $this->fetchAs('ps', '/api/settings/overview')->assertForbidden();
    }
}
