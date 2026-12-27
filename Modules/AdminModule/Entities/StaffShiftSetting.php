<?php

namespace Modules\AdminModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class StaffShiftSetting extends Model
{
    use HasUuid;

    protected $table = 'staff_shift_settings';

    protected $fillable = [
        'idle_cutoff_minutes',
        'offline_timeout_minutes',
        'background_flag_minutes',
        'away_modal_min_minutes',
        'away_modal_allow_snooze',
        'nudge_after_minutes',
        'escalate_after_minutes',
        'mid_shift_drop_minutes',
        'mobile_shift_alert_minutes',
        'call_check_before_minutes',
        'call_check_after_minutes',
        'call_post_check_minutes',
        'whatsapp_alerts_enabled',
        'whatsapp_template_name',
        'whatsapp_template_language',
        'default_shift_start',
        'default_shift_end',
    ];

    protected $casts = [
        'idle_cutoff_minutes' => 'integer',
        'offline_timeout_minutes' => 'integer',
        'background_flag_minutes' => 'integer',
        'away_modal_min_minutes' => 'integer',
        'away_modal_allow_snooze' => 'boolean',
        'nudge_after_minutes' => 'integer',
        'escalate_after_minutes' => 'integer',
        'mid_shift_drop_minutes' => 'integer',
        'mobile_shift_alert_minutes' => 'integer',
        'call_check_before_minutes' => 'integer',
        'call_check_after_minutes' => 'integer',
        'call_post_check_minutes' => 'integer',
        'whatsapp_alerts_enabled' => 'boolean',
    ];
}
