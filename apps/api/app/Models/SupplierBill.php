<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class SupplierBill extends Model
{
    public const STATUS_TO_CHECK = 'to_check';

    public const STATUS_READY_FOR_TALLY = 'ready_for_tally';

    public const STATUS_POSTED_IN_TALLY = 'posted_in_tally';

    public const STATUS_SENT_BACK = 'sent_back';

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
        'bill_photo_path',
    ];

    protected $appends = ['bill_photo_url'];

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
        ];
    }

    public function getBillPhotoUrlAttribute(): ?string
    {
        return $this->bill_photo_path
            ? Storage::disk('public')->url($this->bill_photo_path)
            : null;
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

    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}
