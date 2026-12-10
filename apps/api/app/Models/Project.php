<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Project extends Model
{
    use Auditable;

    protected $fillable = [
        'name',
        'code',
        'geofence',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'geofence' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function auditProjectId(): ?int
    {
        return $this->getKey();
    }
}
