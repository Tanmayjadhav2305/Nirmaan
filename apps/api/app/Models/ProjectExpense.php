<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An additional site expense. Flow: pending → approved | rejected; a rejected
 * expense can be corrected and resubmitted (back to pending); the submitter can
 * withdraw a pending or rejected one. Approved and withdrawn rows are final.
 */
class ProjectExpense extends Model
{
    use Auditable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_WITHDRAWN,
    ];

    protected $fillable = [
        'project_id',
        'number',
        'expense_category_id',
        'title',
        'description',
        'vendor_name',
        'amount',
        'expense_date',
        'no_receipt',
        'no_receipt_reason',
        'status',
        'submitted_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'approved_amount',
        'adjustment_reason',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'expense_date' => 'date',
            'no_receipt' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (ProjectExpense $expense) {
            if (in_array($expense->getRawOriginal('status'), [self::STATUS_APPROVED, self::STATUS_WITHDRAWN], true)) {
                throw new \LogicException('A decided expense cannot be changed.');
            }
        });
        static::deleting(fn () => false);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectExpenseAttachment::class)->orderBy('id');
    }

    /** What this expense counts for once approved (accounts may approve less than claimed). */
    public function countedAmount(): float
    {
        return (float) ($this->approved_amount ?? $this->amount);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_REJECTED], true);
    }
}
