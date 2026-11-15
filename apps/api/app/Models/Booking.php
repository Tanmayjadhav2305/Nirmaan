<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    public const STAGE_BOOKED = 'booked';

    public const STAGE_AGREEMENT_PENDING = 'agreement_pending';

    public const STAGE_AGREEMENT_REGISTERED = 'agreement_registered';

    public const STAGE_POSSESSION = 'possession';

    public const STAGE_CANCELLED = 'cancelled';

    public const STAGES = [
        self::STAGE_BOOKED,
        self::STAGE_AGREEMENT_PENDING,
        self::STAGE_AGREEMENT_REGISTERED,
        self::STAGE_POSSESSION,
        self::STAGE_CANCELLED,
    ];

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    protected $fillable = [
        'project_id',
        'enquiry_id',
        'flat_id',
        'customer_name',
        'customer_mobile',
        'agreement_value',
        'parking',
        'booking_amount',
        'paid_by',
        'booking_date',
        'stage',
        'approval_status',
        'approved_by',
        'approved_at',
        'cancelled_at',
        'cancel_reason',
        'cancelled_by',
        'next_follow_up_at',
        'next_follow_up_task',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'agreement_value' => 'decimal:2',
            'booking_amount' => 'decimal:2',
            'booking_date' => 'date',
            'next_follow_up_at' => 'datetime',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function flat(): BelongsTo
    {
        return $this->belongsTo(Flat::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(BookingNote::class)->latest();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->latest();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(BookingRefund::class)->latest();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedAmount(): float
    {
        return (float) $this->payments()
            ->where('approval_status', BookingPayment::STATUS_APPROVED)
            ->sum('amount');
    }

    public function paidRefundAmount(): float
    {
        return (float) $this->refunds()
            ->where('status', BookingRefund::STATUS_PAID)
            ->sum('amount');
    }

    public function refundableAmount(): float
    {
        return max(0, round($this->approvedAmount() - $this->paidRefundAmount(), 2));
    }

    public function paymentStatus(): string
    {
        $received = $this->approvedAmount();
        $agreement = (float) $this->agreement_value;
        if ($received <= 0) {
            return 'pending';
        }
        if ($agreement > 0 && $received >= $agreement) {
            return 'paid';
        }

        return 'partial';
    }
}
