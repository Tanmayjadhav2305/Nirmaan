<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    use Auditable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_SENT_BACK = 'sent_back';

    /** Withdrawn by accounts. Deliveries are released; the bill number stays reserved. */
    public const STATUS_CANCELLED = 'cancelled';

    /** Bills that still hold their deliveries but have not marked them billed. */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_SENT_BACK];

    protected $fillable = [
        'project_id',
        'supplier_id',
        'bill_no',
        'bill_date',
        'period_from',
        'period_to',
        'gst_pct',
        'billed_amount',
        'approved_amount',
        'saved_amount',
        'status',
        'send_back_reason',
        'entered_by',
        'checked_by',
        'checked_at',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'bill_date' => 'date',
            'period_from' => 'date',
            'period_to' => 'date',
            'gst_pct' => 'decimal:2',
            'billed_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'saved_amount' => 'decimal:2',
            'checked_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** Invoice pages and photos, oldest first. */
    public function documents(): HasMany
    {
        return $this->hasMany(SupplierBillDocument::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SupplierBillLine::class);
    }

    public function deliveries(): BelongsToMany
    {
        return $this->belongsToMany(Delivery::class, 'bill_delivery')->withTimestamps();
    }

    public function events(): HasMany
    {
        return $this->hasMany(SupplierBillEvent::class)->orderBy('id');
    }

    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
