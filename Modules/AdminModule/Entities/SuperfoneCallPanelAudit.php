<?php

namespace Modules\AdminModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;

class SuperfoneCallPanelAudit extends Model
{
    public const STATUS_CHECKED_LIVE = 'checked_live';
    public const STATUS_PANEL_OPEN_NOT_VIEWED = 'panel_open_not_viewed';
    public const STATUS_CHECKED_AFTER = 'checked_after';
    public const STATUS_OFFLINE_CALL = 'offline_call';
    public const STATUS_NEW_CALLER_CHECKED = 'new_caller_checked';
    public const STATUS_NEW_CALLER_UNCHECKED = 'new_caller_unchecked';

    protected $table = 'superfone_call_panel_audits';

    protected $fillable = [
        'superfone_call_id',
        'employee_user_id',
        'call_started_at',
        'call_ended_at',
        'presence_during_call',
        'audit_status',
        'matched_surface',
        'matched_subject_type',
        'matched_subject_id',
        'first_viewed_at',
        'dwell_seconds',
        'post_call_action_taken',
        'details',
        'audited_at',
    ];

    protected $casts = [
        'call_started_at' => 'datetime',
        'call_ended_at' => 'datetime',
        'first_viewed_at' => 'datetime',
        'audited_at' => 'datetime',
        'dwell_seconds' => 'integer',
        'post_call_action_taken' => 'boolean',
        'details' => 'array',
    ];

    public function call(): BelongsTo
    {
        return $this->belongsTo(SuperfoneCall::class, 'superfone_call_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_user_id');
    }

    /**
     * @return array{label: string, tone: string, short: string}
     */
    public static function statusMeta(string $status): array
    {
        return match ($status) {
            self::STATUS_CHECKED_LIVE => ['label' => 'Checked Live', 'short' => 'Checked Live', 'tone' => 'ok'],
            self::STATUS_NEW_CALLER_CHECKED => ['label' => 'New Caller · Checked', 'short' => 'Checked Live', 'tone' => 'ok'],
            self::STATUS_PANEL_OPEN_NOT_VIEWED => ['label' => 'Not Viewed on Call', 'short' => 'Not Viewed', 'tone' => 'warn'],
            self::STATUS_NEW_CALLER_UNCHECKED => ['label' => 'New Caller · No Panel Check', 'short' => 'Not Checked', 'tone' => 'warn'],
            self::STATUS_CHECKED_AFTER => ['label' => 'Checked After Call', 'short' => 'Checked Late', 'tone' => 'info'],
            self::STATUS_OFFLINE_CALL => ['label' => 'Offline / Blind Call', 'short' => 'Offline Call', 'tone' => 'bad'],
            default => ['label' => 'Pending Audit', 'short' => 'Pending', 'tone' => 'slate'],
        };
    }

    public function isCheckedLive(): bool
    {
        return in_array($this->audit_status, [self::STATUS_CHECKED_LIVE, self::STATUS_NEW_CALLER_CHECKED], true);
    }
}
