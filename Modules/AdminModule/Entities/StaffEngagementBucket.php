<?php

namespace Modules\AdminModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class StaffEngagementBucket extends Model
{
    public const BUCKET_MINUTES = 15;

    public const STATE_PRODUCTIVE = 'productive';
    public const STATE_BROWSING = 'browsing';
    public const STATE_LOW_SIGNAL = 'low_signal';
    public const STATE_GHOST_ONLINE = 'ghost_online';
    public const STATE_BACKGROUND = 'background_heavy';
    public const STATE_INACTIVE = 'inactive';

    public const PATTERN_MOUSE_JIGGLER = 'mouse_jiggler';
    public const PATTERN_TAB_PING_PONG = 'tab_ping_pong';
    public const PATTERN_IDLE_CUTOFF_GAMING = 'idle_cutoff_gaming';
    public const PATTERN_PARKED_SCREEN = 'parked_screen';
    public const PATTERN_GHOST_WITH_QUEUE = 'ghost_with_queue';
    public const PATTERN_HEAVY_BACKGROUND = 'heavy_background';
    public const PATTERN_MOBILE_ONLY_SHIFT = 'mobile_only_shift';
    public const PATTERN_MOBILE_DESKTOP_SPOOF = 'mobile_desktop_spoof';

    protected $table = 'staff_engagement_buckets';

    protected $fillable = [
        'user_id',
        'bucket_start',
        'shift_context',
        'online_seconds',
        'background_seconds',
        'idle_seconds',
        'desktop_seconds',
        'mobile_seconds',
        'mouse_moves',
        'mouse_distance_px',
        'meaningful_clicks',
        'dead_clicks',
        'keystrokes',
        'scrolls',
        'touch_events',
        'tab_switches',
        'route_changes',
        'max_same_url_seconds',
        'near_cutoff_resets',
        'desktop_mode_spoof_hits',
        'urls_seen',
        'last_url_path',
    ];

    protected $casts = [
        'bucket_start' => 'datetime',
        'online_seconds' => 'integer',
        'background_seconds' => 'integer',
        'idle_seconds' => 'integer',
        'desktop_seconds' => 'integer',
        'mobile_seconds' => 'integer',
        'mouse_moves' => 'integer',
        'mouse_distance_px' => 'integer',
        'meaningful_clicks' => 'integer',
        'dead_clicks' => 'integer',
        'keystrokes' => 'integer',
        'scrolls' => 'integer',
        'touch_events' => 'integer',
        'tab_switches' => 'integer',
        'route_changes' => 'integer',
        'max_same_url_seconds' => 'integer',
        'near_cutoff_resets' => 'integer',
        'desktop_mode_spoof_hits' => 'integer',
        'urls_seen' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
