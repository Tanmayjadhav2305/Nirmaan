<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginEvent extends Model
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const LOCKED_OUT = 'locked_out';

    public const BLOCKED_LOCKED = 'blocked_locked';

    public const BLOCKED_INACTIVE = 'blocked_inactive';

    public const LOGOUT = 'logout';

    public const PASSWORD_CHANGED = 'password_changed';

    public const PASSWORD_RESET = 'password_reset';

    public const SIGNED_OUT_ALL = 'signed_out_all';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'email',
        'event',
        'client',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
