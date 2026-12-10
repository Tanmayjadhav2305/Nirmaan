<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    use Auditable;

    public const STATUS_NOT_BILLED = 'not_billed';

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
        'remarks',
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

    /**
     * Not billed and not held by any other open bill. Pass the bill being edited
     * so its own deliveries stay selectable.
     */
    public function scopeBillable(Builder $query, ?int $exceptBillId = null): Builder
    {
        return $query
            ->where('status', self::STATUS_NOT_BILLED)
            ->whereDoesntHave('bills', fn (Builder $b) => $exceptBillId
                ? $b->where('supplier_bills.id', '!=', $exceptBillId)
                : $b);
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

    public function bills(): BelongsToMany
    {
        return $this->belongsToMany(SupplierBill::class, 'bill_delivery')->withTimestamps();
    }
}
