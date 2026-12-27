<?php

namespace Modules\AdminModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class StaffActiveDevice extends Model
{
    public const DEVICE_DESKTOP = 'desktop';
    public const DEVICE_MOBILE = 'mobile';

    protected $table = 'staff_active_devices';

    protected $fillable = [
        'user_id',
        'device_key',
        'session_id',
        'device_type',
        'is_desktop_mode_spoof',
        'device_label',
        'platform',
        'browser',
        'ip_address',
        'user_agent',
        'presence_status',
        'last_url_path',
        'first_seen_at',
        'last_seen_at',
        'logged_out_at',
    ];

    protected $casts = [
        'is_desktop_mode_spoof' => 'boolean',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'logged_out_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isMobile(): bool
    {
        return $this->device_type === self::DEVICE_MOBILE;
    }

    public function shortDeviceName(): string
    {
        if ($this->device_label) {
            return $this->device_label;
        }

        return $this->isMobile() ? 'Phone' : 'Laptop';
    }
}
