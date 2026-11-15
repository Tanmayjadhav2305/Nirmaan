<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappContact extends Model
{
    protected $fillable = [
        'project_id',
        'wa_id',
        'display_phone',
        'profile_name',
        'opted_in',
        'opted_in_at',
        'booking_id',
    ];

    protected function casts(): array
    {
        return [
            'opted_in' => 'boolean',
            'opted_in_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }
}
