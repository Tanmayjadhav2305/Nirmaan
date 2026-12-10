<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only record of every booking stage move, including overrides. */
class BookingStageChange extends Model
{
    protected $fillable = [
        'booking_id',
        'from_stage',
        'to_stage',
        'is_override',
        'reason',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_override' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
