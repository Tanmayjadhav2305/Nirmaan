<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierBillLine extends Model
{
    protected $fillable = [
        'supplier_bill_id',
        'material_id',
        'qty',
        'unit',
        'rate_on_bill',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'rate_on_bill' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
