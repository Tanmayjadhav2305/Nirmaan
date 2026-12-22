<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryLine extends Model
{
    public const STATUS_NOT_BILLED = 'not_billed';

    public const STATUS_BILLED = 'billed';

    public const VIA_TICK = 'tick';

    public const VIA_BILL = 'bill';

    protected $fillable = [
        'delivery_id',
        'material_id',
        'quantity',
        'unit',
        'status',
        'billed_via',
        'rate',
        'amount',
        'billed_by',
        'billed_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'billed_at' => 'datetime',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function biller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'billed_by');
    }
}
