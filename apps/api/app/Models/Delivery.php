<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_UNBILLED = 'unbilled';

    public const STATUS_BILLED = 'billed';

    protected $fillable = [
        'project_id',
        'number',
        'supplier_id',
        'material_id',
        'quantity',
        'unit',
        'vehicle_no',
        'challan_no',
        'unload_location_id',
        'logged_by',
        'received_at',
        'status',
        'gps_inside_boundary',
        'gps_meta',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'received_at' => 'datetime',
            'gps_inside_boundary' => 'boolean',
            'gps_meta' => 'array',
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

    public function unloadLocation(): BelongsTo
    {
        return $this->belongsTo(UnloadLocation::class);
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DeliveryAttachment::class);
    }
}
