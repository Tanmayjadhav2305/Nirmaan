<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingPayment extends Model
{
    use Auditable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'booking_id',
        'payment_mode_id',
        'amount',
        'paid_on',
        'reference',
        'notes',
        'approval_status',
        'created_by',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'overpayment_reason',
        'overpayment_authorized_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_on' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (BookingPayment $payment) {
            if ($payment->getRawOriginal('approval_status') !== self::STATUS_PENDING) {
                throw new \LogicException('A decided payment cannot be changed; record a new entry instead.');
            }
        });
        static::deleting(fn () => false);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function mode(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class, 'payment_mode_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function overpaymentAuthorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overpayment_authorized_by');
    }

    public function auditSubject(): ?Model
    {
        return $this->booking;
    }
}
