<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TallySnapshot extends Model
{
    protected $fillable = [
        'project_id',
        'material_id',
        'amount',
        'avg_rate',
        'as_of',
        'imported_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'avg_rate' => 'decimal:2',
            'as_of' => 'date',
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
