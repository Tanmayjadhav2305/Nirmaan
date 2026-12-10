<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Complaint extends Model
{
    use Auditable;

    public const STATUS_NEW = 'new';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_RESOLVED_TO_VERIFY = 'resolved_to_verify';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_REOPENED = 'reopened';

    public const OPEN_STATUSES = [
        self::STATUS_NEW,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_REOPENED,
    ];

    protected $fillable = [
        'project_id',
        'number',
        'booking_id',
        'flat_id',
        'customer_name',
        'customer_mobile',
        'received_by',
        'type',
        'location',
        'priority',
        'description',
        'status',
        'assigned_engineer_id',
        'labour_contractor_id',
        'labour_instruction',
        'work_on_at',
        'fix_by',
        'resolved_at',
        'closed_at',
        'resolution_notes',
        'done_by',
        'ponding_test',
        'reopen_count',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'fix_by' => 'date',
            'work_on_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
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

    public function flat(): BelongsTo
    {
        return $this->belongsTo(Flat::class);
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_engineer_id');
    }

    public function labour(): BelongsTo
    {
        return $this->belongsTo(LabourContractor::class, 'labour_contractor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ComplaintAttachment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ComplaintEvent::class)->latest();
    }

    public function isOverdue(): bool
    {
        if (in_array($this->status, [self::STATUS_CLOSED, self::STATUS_RESOLVED_TO_VERIFY], true)) {
            return false;
        }

        return $this->fix_by && $this->fix_by->lt(now()->startOfDay());
    }
}
