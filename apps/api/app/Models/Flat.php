<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Flat extends Model
{
    use Auditable;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_BOOKED = 'booked';

    protected $fillable = [
        'project_id',
        'wing',
        'number',
        'floor',
        'configuration',
        'carpet_area',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'carpet_area' => 'decimal:2',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    public function label(): string
    {
        return $this->wing.'-'.$this->number;
    }

    public function auditLabel(): ?string
    {
        return trim("{$this->wing}-{$this->number}", '-') ?: null;
    }
}
