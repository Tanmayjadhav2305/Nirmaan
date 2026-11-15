<?php

namespace Database\Seeders;

use App\Models\AgreedRate;
use App\Models\Material;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;

class AgreedRateSeeder extends Seeder
{
    public function run(): void
    {
        $project = Project::query()->where('code', 'demo')->first();
        $owner = User::query()->where('email', 'owner@nirmaan.local')->first();
        if (! $project || ! $owner) {
            return;
        }

        $pairs = [
            ['Shree Ganesh Stone Crushers', 'Aggregate 20 mm', 4050, 'brass'],
            ['Patil Sand Suppliers', 'Crushed sand', 3600, 'brass'],
            ['Mahalaxmi Traders', 'Cement OPC 53', 365, 'bags'],
        ];

        foreach ($pairs as [$supplierName, $materialName, $rate, $unit]) {
            $supplier = Supplier::query()->where('name', $supplierName)->first();
            $material = Material::query()->where('name', $materialName)->first();
            if (! $supplier || ! $material) {
                continue;
            }

            AgreedRate::query()->updateOrCreate(
                [
                    'project_id' => $project->id,
                    'supplier_id' => $supplier->id,
                    'material_id' => $material->id,
                    'applies_from' => '2026-04-01',
                ],
                [
                    'rate' => $rate,
                    'unit' => $unit,
                    'allowed_variance_pct' => 0,
                    'set_by' => $owner->id,
                ],
            );
        }
    }
}
