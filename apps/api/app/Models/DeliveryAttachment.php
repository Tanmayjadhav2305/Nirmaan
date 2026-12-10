<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DeliveryAttachment extends Model
{
    use Auditable;

    public const TYPE_MATERIAL_PHOTO = 'material_photo';

    public const TYPE_CHALLAN = 'challan';

    protected $fillable = [
        'delivery_id',
        'type',
        'path',
        'disk',
        'meta',
    ];

    protected $appends = ['url'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function getUrlAttribute(): ?string
    {
        if (! $this->path) {
            return null;
        }

        return Storage::disk($this->disk)->url($this->path);
    }

    public function auditSubject(): ?Model
    {
        return $this->delivery;
    }
}
