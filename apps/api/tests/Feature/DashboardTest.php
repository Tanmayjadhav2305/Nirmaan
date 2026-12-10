<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $roleCode, string $roleName, string $email): User
    {
        $role = Role::query()->firstOrCreate(
            ['code' => $roleCode],
            ['name' => $roleName],
        );

        $project = Project::query()->firstOrCreate(
            ['code' => 'demo'],
            ['name' => 'Demo Project', 'is_active' => true],
        );

        $user = User::query()->create([
            'name' => $roleName,
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
            'role_id' => $role->id,
        ]);

        $user->projects()->syncWithoutDetaching([$project->id]);

        return $user->load('role', 'projects');
    }

    public function test_owner_can_load_dashboard(): void
    {
        $owner = $this->makeUser(Role::MC, 'Owner', 'owner@nirmaan.local');
        $token = $owner->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('project.code', 'demo')
            ->assertJsonStructure([
                'kpis' => [
                    'bills_waiting',
                    'approved_mtd',
                    'not_billed_deliveries',
                    'follow_ups',
                    'complaints',
                ],
                'materials',
                'feed',
            ]);
    }

    public function test_supervisor_cannot_load_dashboard(): void
    {
        $gj = $this->makeUser(Role::GJ, 'Supervisor', 'supervisor@nirmaan.local');
        $token = $gj->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/dashboard')
            ->assertForbidden();
    }

    public function test_accounts_cannot_change_agreed_rates(): void
    {
        $ks = $this->makeUser(Role::KS, 'Accounts', 'accounts@nirmaan.local');
        $token = $ks->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/agreed-rates', [
                'supplier_id' => 1,
                'material_id' => 1,
                'rate' => 100,
                'unit' => 'brass',
                'effective_from' => now()->toDateString(),
            ])
            ->assertForbidden();
    }
}
