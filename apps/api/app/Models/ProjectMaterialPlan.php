<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMaterialPlan extends Model
{
    protected $fillable = [
        'project_id',
        'material_id',
        'planned_qty',
        'unit',
    ];

    protected function casts(): array
    {
        return [
            'planned_qty' => 'decimal:3',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
