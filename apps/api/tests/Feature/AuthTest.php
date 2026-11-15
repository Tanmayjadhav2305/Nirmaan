<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function seedMinimal(): User
    {
        $role = Role::query()->create([
            'code' => Role::MC,
            'name' => 'Owner',
        ]);

        $project = Project::query()->create([
            'name' => 'Demo Project',
            'code' => 'demo',
            'is_active' => true,
        ]);

        $user = User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@nirmaan.local',
            'password' => 'password',
            'is_active' => true,
            'role_id' => $role->id,
        ]);

        $user->projects()->attach($project->id);

        return $user;
    }

    public function test_login_returns_token_and_user_payload(): void
    {
        $this->seedMinimal();

        $response = $this->postJson('/api/login', [
            'email' => 'owner@nirmaan.local',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.email', 'owner@nirmaan.local')
            ->assertJsonPath('user.role.code', 'mc')
            ->assertJsonPath('user.projects.0.code', 'demo')
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_login_rejects_bad_password(): void
    {
        $this->seedMinimal();

        $this->postJson('/api/login', [
            'email' => 'owner@nirmaan.local',
            'password' => 'wrong',
        ])->assertStatus(422);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = $this->seedMinimal();
        $user->update(['is_active' => false]);

        $this->postJson('/api/login', [
            'email' => 'owner@nirmaan.local',
            'password' => 'password',
        ])->assertForbidden();
    }

    public function test_role_middleware_forbids_wrong_role(): void
    {
        $this->seedMinimal();

        $ks = Role::query()->create(['code' => Role::KS, 'name' => 'Accounts']);
        $accounts = User::query()->create([
            'name' => 'Accounts',
            'email' => 'accounts@nirmaan.local',
            'password' => 'password',
            'is_active' => true,
            'role_id' => $ks->id,
        ]);

        $token = $accounts->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/ping-owner')
            ->assertForbidden();
    }

    public function test_owner_can_hit_owner_route(): void
    {
        $user = $this->seedMinimal();
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/ping-owner')
            ->assertOk()
            ->assertJson(['ok' => true]);
    }
}
