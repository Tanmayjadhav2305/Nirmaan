<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingRefund extends Model
{
    use Auditable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'booking_id',
        'payment_mode_id',
        'amount',
        'comments',
        'status',
        'created_by',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'paid_on',
        'reference',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'paid_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (BookingRefund $refund) {
            if ($refund->getRawOriginal('status') !== self::STATUS_PENDING) {
                throw new \LogicException('A decided refund cannot be changed; record a new entry instead.');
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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function auditSubject(): ?Model
    {
        return $this->booking;
    }
}
