<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local/UAT accounts only — not prototype celebrity names, not production client data.
 */
class DevUserSeeder extends Seeder
{
    public function run(): void
    {
        $project = Project::query()->updateOrCreate(
            ['code' => 'demo'],
            [
                'name' => 'Demo Project',
                'is_active' => true,
                'geofence' => null,
            ],
        );

        $accounts = [
            ['email' => 'supervisor@nirmaan.local', 'name' => 'Site Supervisor', 'role' => Role::GJ],
            ['email' => 'accounts@nirmaan.local', 'name' => 'Accounts', 'role' => Role::KS],
            ['email' => 'sales@nirmaan.local', 'name' => 'Sales', 'role' => Role::PS],
            ['email' => 'engineer@nirmaan.local', 'name' => 'Site Engineer', 'role' => Role::RM],
            ['email' => 'owner@nirmaan.local', 'name' => 'Owner', 'role' => Role::MC],
        ];

        foreach ($accounts as $account) {
            $role = Role::query()->where('code', $account['role'])->firstOrFail();

            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => 'password',
                    'is_active' => true,
                    'role_id' => $role->id,
                ],
            );

            $user->projects()->syncWithoutDetaching([$project->id]);
        }
    }
}
