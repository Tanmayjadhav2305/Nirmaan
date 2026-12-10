<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabourAttendance extends Model
{
    use Auditable;

    protected $fillable = [
        'project_id',
        'labour_contractor_id',
        'attendance_date',
        'headcount',
        'remarks',
        'logged_by',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'headcount' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(LabourContractor::class, 'labour_contractor_id');
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
