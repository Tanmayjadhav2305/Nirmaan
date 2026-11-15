<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessage extends Model
{
    protected $fillable = [
        'project_id',
        'whatsapp_contact_id',
        'direction',
        'wa_message_id',
        'type',
        'body',
        'media_id',
        'media_path',
        'template_name',
        'status',
        'complaint_id',
        'booking_id',
        'matched',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'matched' => 'boolean',
            'raw' => 'array',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(WhatsappContact::class, 'whatsapp_contact_id');
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
