<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ComplaintAttachment extends Model
{
    use Auditable;

    public const KIND_CUSTOMER = 'customer';

    public const KIND_BEFORE = 'before';

    public const KIND_AFTER = 'after';

    protected $fillable = [
        'complaint_id',
        'kind',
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

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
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
        return $this->complaint;
    }
}
