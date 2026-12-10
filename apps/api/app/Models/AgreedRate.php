<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgreedRate extends Model
{
    use Auditable;

    protected $fillable = [
        'project_id',
        'supplier_id',
        'material_id',
        'rate',
        'unit',
        'allowed_variance_pct',
        'applies_from',
        'set_by',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'allowed_variance_pct' => 'decimal:2',
            'applies_from' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}
