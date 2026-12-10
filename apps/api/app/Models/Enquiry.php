<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Enquiry extends Model
{
    use Auditable;

    public const STATUS_NEW = 'new';

    public const STATUS_IN_TALKS = 'in_talks';

    public const STATUS_VISIT_SCHEDULED = 'visit_scheduled';

    public const STATUS_VISITED = 'visited';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_LOST = 'lost';

    public const STATUS_BOOKED = 'booked';

    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_IN_TALKS,
        self::STATUS_VISIT_SCHEDULED,
        self::STATUS_VISITED,
        self::STATUS_ON_HOLD,
        self::STATUS_LOST,
        self::STATUS_BOOKED,
    ];

    /** Statuses that can move toward booking */
    public const OPEN_STATUSES = [
        self::STATUS_NEW,
        self::STATUS_IN_TALKS,
        self::STATUS_VISIT_SCHEDULED,
        self::STATUS_VISITED,
        self::STATUS_ON_HOLD,
    ];

    /**
     * Manual moves sales may make. Leads can skip ahead (a walk-in can go straight
     * to visited); nothing returns to "new"; "booked" is set only by booking creation
     * and cleared only by cancelling that booking.
     */
    public const TRANSITIONS = [
        self::STATUS_NEW => [self::STATUS_IN_TALKS, self::STATUS_VISIT_SCHEDULED, self::STATUS_VISITED, self::STATUS_ON_HOLD, self::STATUS_LOST],
        self::STATUS_IN_TALKS => [self::STATUS_VISIT_SCHEDULED, self::STATUS_VISITED, self::STATUS_ON_HOLD, self::STATUS_LOST],
        self::STATUS_VISIT_SCHEDULED => [self::STATUS_IN_TALKS, self::STATUS_VISITED, self::STATUS_ON_HOLD, self::STATUS_LOST],
        self::STATUS_VISITED => [self::STATUS_IN_TALKS, self::STATUS_VISIT_SCHEDULED, self::STATUS_ON_HOLD, self::STATUS_LOST],
        self::STATUS_ON_HOLD => [self::STATUS_IN_TALKS, self::STATUS_VISIT_SCHEDULED, self::STATUS_VISITED, self::STATUS_LOST],
        self::STATUS_LOST => [self::STATUS_IN_TALKS],
        self::STATUS_BOOKED => [],
    ];

    /** @return list<string> */
    public function allowedStatuses(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    protected $fillable = [
        'project_id',
        'name',
        'mobile',
        'looking_for',
        'budget',
        'interest',
        'came_through',
        'plans_to_visit_office',
        'notes',
        'status',
        'site_visit_at',
        'office_visit_at',
        'next_follow_up_at',
        'next_follow_up_task',
        'lost_reason',
        'logged_by',
    ];

    protected function casts(): array
    {
        return [
            'looking_for' => 'array',
            'plans_to_visit_office' => 'date',
            'site_visit_at' => 'datetime',
            'office_visit_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(EnquiryActivity::class)->latest();
    }

    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
