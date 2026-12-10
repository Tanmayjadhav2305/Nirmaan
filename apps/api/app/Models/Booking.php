<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    use Auditable;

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

    /** Normal progression; each stage may only move to the next one. */
    public const FLOW = [
        self::STAGE_BOOKED,
        self::STAGE_AGREEMENT_PENDING,
        self::STAGE_AGREEMENT_REGISTERED,
        self::STAGE_POSSESSION,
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
        'agreement_registration_no',
        'agreement_registered_on',
        'possession_on',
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
            'agreement_registered_on' => 'date',
            'possession_on' => 'date',
        ];
    }

    public function isActive(): bool
    {
        return $this->stage !== self::STAGE_CANCELLED;
    }

    public function nextStage(): ?string
    {
        $i = array_search($this->stage, self::FLOW, true);

        return $i === false ? null : (self::FLOW[$i + 1] ?? null);
    }

    public function stageChanges(): HasMany
    {
        return $this->hasMany(BookingStageChange::class)->latest('id');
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

    /** Loads the three ledger totals in the list query instead of per row. */
    public function scopeWithMoney(Builder $query): Builder
    {
        return $query
            ->withSum(['payments as approved_sum' => fn ($q) => $q->where('approval_status', BookingPayment::STATUS_APPROVED)], 'amount')
            ->withSum(['refunds as paid_refund_sum' => fn ($q) => $q->where('status', BookingRefund::STATUS_PAID)], 'amount')
            ->withSum(['refunds as pending_refund_sum' => fn ($q) => $q->where('status', BookingRefund::STATUS_PENDING)], 'amount');
    }

    public function approvedAmount(): float
    {
        if (array_key_exists('approved_sum', $this->attributes)) {
            return (float) $this->attributes['approved_sum'];
        }

        return (float) $this->payments()
            ->where('approval_status', BookingPayment::STATUS_APPROVED)
            ->sum('amount');
    }

    public function paidRefundAmount(): float
    {
        if (array_key_exists('paid_refund_sum', $this->attributes)) {
            return (float) $this->attributes['paid_refund_sum'];
        }

        return (float) $this->refunds()
            ->where('status', BookingRefund::STATUS_PAID)
            ->sum('amount');
    }

    public function pendingRefundAmount(): float
    {
        if (array_key_exists('pending_refund_sum', $this->attributes)) {
            return (float) $this->attributes['pending_refund_sum'];
        }

        return (float) $this->refunds()
            ->where('status', BookingRefund::STATUS_PENDING)
            ->sum('amount');
    }

    /** Money still held: approved receipts minus refunds already paid out. */
    public function refundableAmount(): float
    {
        return max(0, round($this->approvedAmount() - $this->paidRefundAmount(), 2));
    }

    /** What a new refund may claim: held money not already reserved by pending refunds. */
    public function availableToRefund(): float
    {
        return max(0, round($this->refundableAmount() - $this->pendingRefundAmount(), 2));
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
