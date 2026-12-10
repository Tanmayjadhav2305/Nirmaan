<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** One page or photo of a supplier's invoice. */
class SupplierBillDocument extends Model
{
    use Auditable;

    protected $fillable = ['supplier_bill_id', 'path', 'disk', 'original_name'];

    protected $appends = ['url'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path ? Storage::disk($this->disk)->url($this->path) : null;
    }

    public function isPdf(): bool
    {
        return str_ends_with(strtolower((string) $this->path), '.pdf');
    }

    public function auditSubject(): ?Model
    {
        return $this->bill;
    }

    public function auditLabel(): ?string
    {
        return $this->original_name;
    }
}
