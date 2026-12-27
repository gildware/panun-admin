<?php

namespace Modules\AdminModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class StaffShiftAlert extends Model
{
    public const TYPE_LATE_NUDGE = 'late_nudge';
    public const TYPE_LATE_ESCALATE = 'late_escalate';
    public const TYPE_MID_SHIFT_DROP = 'mid_shift_drop';
    public const TYPE_MID_SHIFT_ESCALATE = 'mid_shift_escalate';
    public const TYPE_OFFLINE_CALL = 'offline_call';
    public const TYPE_GHOST_ONLINE = 'ghost_online';
    public const TYPE_MOBILE_SHIFT = 'mobile_shift';
    public const TYPE_BREAK_OVERDUE_NUDGE = 'break_overdue_nudge';
    public const TYPE_BREAK_OVERDUE_ESCALATE = 'break_overdue_escalate';
    public const TYPE_BACKGROUND_TAB = 'background_tab';

    protected $table = 'staff_shift_alerts';

    protected $fillable = [
        'user_id',
        'shift_date',
        'alert_type',
        'reference_key',
        'sent_channels',
        'meta',
        'sent_at',
    ];

    protected $casts = [
        'shift_date' => 'date',
        'sent_channels' => 'array',
        'meta' => 'array',
        'sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
