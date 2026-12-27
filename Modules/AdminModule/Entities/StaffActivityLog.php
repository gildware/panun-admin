<?php

namespace Modules\AdminModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class StaffActivityLog extends Model
{
    public const CATEGORY_AUTH = 'auth';
    public const CATEGORY_VIEW = 'view';
    public const CATEGORY_LOOKUP = 'lookup';
    public const CATEGORY_ACTION = 'action';
    public const CATEGORY_CALL = 'call';
    public const CATEGORY_PRESENCE = 'presence';

    protected $table = 'staff_activity_logs';

    protected $fillable = [
        'user_id',
        'occurred_at',
        'shift_context',
        'category',
        'event_type',
        'subject_type',
        'subject_id',
        'phone_digits',
        'url_path',
        'dwell_seconds',
        'meta',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'dwell_seconds' => 'integer',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
