<?php

namespace Modules\AdminModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class StaffPresencePeriod extends Model
{
    use HasUuid;

    public const SHIFT_ON_SHIFT = 'on_shift';
    public const SHIFT_OFF_SHIFT = 'off_shift';
    public const SHIFT_ON_LEAVE = 'on_leave';
    public const SHIFT_WEEK_OFF = 'week_off';
    public const SHIFT_HOLIDAY = 'holiday';

    public const REVIEW_PENDING = 'pending';
    public const REVIEW_APPROVED = 'approved';
    public const REVIEW_FLAGGED = 'flagged';

    /** @var array<string, string> */
    public const AWAY_REASON_CATEGORIES = [
        'meeting' => 'Team / Client Meeting',
        'phone_call' => 'Customer / Work Call',
        'social_media' => 'Social Media (Instagram / Facebook)',
        'personal' => 'Personal Break',
        'tea_break' => 'Tea / Coffee Break',
        'lunch_break' => 'Lunch Break',
        'approved_permission' => 'Approved Permission',
        'other' => 'Other Reason',
    ];

    /** @var array{working: list<string>, break: list<string>} */
    public const AWAY_REASON_GROUPS = [
        'working' => ['meeting', 'phone_call', 'social_media', 'other'],
        'break' => ['personal', 'tea_break', 'lunch_break', 'approved_permission', 'other'],
    ];

    /** @var array<string, string> */
    public const LEGACY_REASON_LABELS = [
        'tea_lunch_break' => 'Tea / Lunch Break',
        'washroom_personal' => 'Personal',
        'power_internet' => 'Power / Internet Issue',
        'whatsapp_field_coord' => 'WhatsApp / Field Coord',
        'system_issue' => 'System Issue',
        'late_personal' => 'Personal Delay',
    ];

    protected $table = 'staff_presence_periods';

    protected $fillable = [
        'user_id',
        'status',
        'started_at',
        'ended_at',
        'shift_context',
        'trigger_source',
        'ip_address',
        'device_type',
        'expected_minutes',
        'reason_category',
        'reason_note',
        'call_proof_path',
        'call_proof_original_name',
        'explained_at',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'explained_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'expected_minutes' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function reasonLabel(): string
    {
        if (! $this->reason_category) {
            return '';
        }

        return self::AWAY_REASON_CATEGORIES[$this->reason_category]
            ?? self::LEGACY_REASON_LABELS[$this->reason_category]
            ?? ucfirst(str_replace('_', ' ', $this->reason_category));
    }

    public function hasCallProof(): bool
    {
        return ! empty($this->call_proof_path);
    }

    public function durationSeconds(?\Carbon\Carbon $fallbackEnd = null): int
    {
        if (! $this->started_at) {
            return 0;
        }

        $end = $this->ended_at ?? $fallbackEnd ?? now();

        return $end->gt($this->started_at) ? (int) $this->started_at->diffInSeconds($end) : 0;
    }
}
