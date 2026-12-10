<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierBillEvent extends Model
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_RESUBMITTED = 'resubmitted';

    public const ACTION_SENT_BACK = 'sent_back';

    public const ACTION_APPROVED = 'approved';

    public const ACTION_CANCELLED = 'cancelled';

    public const UPDATED_AT = null;

    protected $fillable = [
        'supplier_bill_id',
        'user_id',
        'action',
        'note',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
