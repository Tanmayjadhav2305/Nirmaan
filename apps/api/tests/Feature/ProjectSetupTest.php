<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectSetupTest extends TestCase
{
    use RefreshDatabase;

    private function ownerWithoutProject(): User
    {
        Role::query()->firstOrCreate(['code' => Role::MC], ['name' => 'Owner']);

        return User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@nirmaan.local',
            'password' => 'password',
            'is_active' => true,
            'role_id' => Role::query()->where('code', Role::MC)->value('id'),
        ])->load('role', 'projects');
    }

    public function test_settings_overview_works_before_the_first_project_exists(): void
    {
        Sanctum::actingAs($this->ownerWithoutProject());

        $this->getJson('/api/settings/overview')
            ->assertOk()
            ->assertJsonPath('project', null)
            ->assertJsonPath('counts.flats', 0);
    }

    public function test_owner_creates_a_project_with_building_number_and_address(): void
    {
        Sanctum::actingAs($this->ownerWithoutProject());

        $this->postJson('/api/settings/projects', [
            'name' => 'Site One',
            'code' => 'site-one',
            'building_number' => 'B-12',
            'address' => 'SG Highway, Ahmedabad',
        ])
            ->assertCreated()
            ->assertJsonPath('data.building_number', 'B-12')
            ->assertJsonPath('data.address', 'SG Highway, Ahmedabad');

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.projects.0.building_number', 'B-12')
            ->assertJsonPath('user.projects.0.address', 'SG Highway, Ahmedabad');
    }

    public function test_dashboard_includes_building_number_and_address(): void
    {
        $owner = $this->ownerWithoutProject();
        $project = Project::query()->create([
            'name' => 'Site One',
            'code' => 'site-one',
            'building_number' => 'B-12',
            'address' => 'SG Highway, Ahmedabad',
            'is_active' => true,
        ]);
        $owner->projects()->attach($project->id);
        Sanctum::actingAs($owner);

        $this->getJson('/api/dashboard', ['X-Project-Id' => (string) $project->id])
            ->assertOk()
            ->assertJsonPath('project.building_number', 'B-12')
            ->assertJsonPath('project.address', 'SG Highway, Ahmedabad');
    }
}
