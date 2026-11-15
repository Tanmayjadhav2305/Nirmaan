<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['code' => Role::GJ, 'name' => 'Site supervisor'],
            ['code' => Role::KS, 'name' => 'Accounts — bill checking'],
            ['code' => Role::PS, 'name' => 'Sales & CRM'],
            ['code' => Role::RM, 'name' => 'Site engineer'],
            ['code' => Role::MC, 'name' => 'Owner'],
        ];

        foreach ($roles as $role) {
            Role::query()->updateOrCreate(
                ['code' => $role['code']],
                ['name' => $role['name']],
            );
        }
    }
}
