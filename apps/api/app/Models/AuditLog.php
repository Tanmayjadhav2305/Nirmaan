<?php

namespace App\Models;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of a change. `auditable` is the row that changed;
 * `subject` is the record whose timeline it belongs to (a bill for its lines,
 * a booking for its payments, or the row itself).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'project_id',
        'event',
        'auditable_type',
        'auditable_id',
        'subject_type',
        'subject_id',
        'label',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return list<array{field: string, from: mixed, to: mixed}>
     */
    public function changes(): array
    {
        $old = $this->old_values ?? [];
        $new = $this->new_values ?? [];
        $fields = array_values(array_unique([...array_keys($old), ...array_keys($new)]));

        return array_map(fn (string $field) => [
            'field' => $field,
            'from' => $old[$field] ?? null,
            'to' => $new[$field] ?? null,
        ], $fields);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
            'event' => $this->event,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'module' => $this->auditable_type,
            'module_label' => Audit::moduleLabel($this->auditable_type),
            'record_id' => $this->auditable_id,
            'subject' => ['type' => $this->subject_type, 'id' => $this->subject_id],
            'label' => $this->label,
            'changes' => $this->changes(),
            'ip_address' => $this->ip_address,
        ];
    }
}
