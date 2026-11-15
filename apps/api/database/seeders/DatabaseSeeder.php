<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            DevUserSeeder::class,
            SiteMaterialSeeder::class,
            AgreedRateSeeder::class,
            CustomersSeeder::class,
            ComplaintsSeeder::class,
        ]);
    }
}
