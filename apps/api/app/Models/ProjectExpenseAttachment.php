<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProjectExpenseAttachment extends Model
{
    use Auditable;

    protected $fillable = [
        'project_expense_id',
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

    protected static function booted(): void
    {
        // Receipts are evidence; they are never removed.
        static::deleting(fn () => false);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ProjectExpense::class, 'project_expense_id');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path ? Storage::disk($this->disk)->url($this->path) : null;
    }

    public function auditSubject(): ?Model
    {
        return $this->expense;
    }
}
