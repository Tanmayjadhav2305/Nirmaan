<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierBillLine extends Model
{
    use Auditable;

    protected $fillable = [
        'supplier_bill_id',
        'material_id',
        'qty',
        'delivered_qty',
        'unit',
        'rate_on_bill',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'delivered_qty' => 'decimal:3',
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

    public function auditSubject(): ?Model
    {
        return $this->bill;
    }
}
