<?php

namespace Database\Seeders;

use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectMaterialPlan;
use App\Models\Supplier;
use App\Models\UnloadLocation;
use Illuminate\Database\Seeder;

class SiteMaterialSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            ['name' => 'Shree Ganesh Stone Crushers'],
            ['name' => 'Mahalaxmi Traders'],
            ['name' => 'Patil Sand Suppliers'],
        ];

        foreach ($suppliers as $supplier) {
            Supplier::query()->updateOrCreate(['name' => $supplier['name']], [
                'is_active' => true,
            ]);
        }

        $materials = [
            ['name' => 'Aggregate 20 mm', 'default_unit' => 'brass'],
            ['name' => 'Crushed sand', 'default_unit' => 'brass'],
            ['name' => 'Cement OPC 53', 'default_unit' => 'bags'],
            ['name' => 'Red bricks', 'default_unit' => 'nos'],
            ['name' => 'TMT steel', 'default_unit' => 'MT'],
        ];

        foreach ($materials as $material) {
            Material::query()->updateOrCreate(
                ['name' => $material['name']],
                ['default_unit' => $material['default_unit'], 'is_active' => true],
            );
        }

        $project = Project::query()->where('code', 'demo')->first();
        if (! $project) {
            return;
        }

        UnloadLocation::query()->updateOrCreate(
            ['project_id' => $project->id, 'name' => 'Wing B - stockyard'],
            ['is_active' => true],
        );

        $plans = [
            'Aggregate 20 mm' => [100, 'brass'],
            'Crushed sand' => [70, 'brass'],
            'Cement OPC 53' => [5000, 'bags'],
            'Red bricks' => [240000, 'nos'],
            'TMT steel' => [190, 'MT'],
        ];

        foreach ($plans as $name => [$qty, $unit]) {
            $material = Material::query()->where('name', $name)->first();
            if (! $material) {
                continue;
            }
            ProjectMaterialPlan::query()->updateOrCreate(
                ['project_id' => $project->id, 'material_id' => $material->id],
                ['planned_qty' => $qty, 'unit' => $unit],
            );
        }
    }
}
