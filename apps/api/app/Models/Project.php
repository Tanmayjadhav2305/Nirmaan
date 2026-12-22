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
        'building_number',
        'address',
        'geofence',
        'is_active',
    ];

    /** Site identity used by login, dashboard, and settings. */
    public function toSiteArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'building_number' => $this->building_number,
            'address' => $this->address,
        ];
    }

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
