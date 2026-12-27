<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Entities\StaffActiveDevice;
use Modules\UserManagement\Entities\User;

class StaffDeviceService
{
    /**
     * Minimum device heartbeat window; dynamically expands with the configured offline gap timeout
     * so concurrent devices heartbeating on staggered 45s timers stay counted smoothly.
     */
    public const ACTIVE_DEVICE_WINDOW_SECONDS = 120;

    private function activeDeviceWindowSeconds(): int
    {
        return max(
            self::ACTIVE_DEVICE_WINDOW_SECONDS,
            app(StaffPresenceService::class)->offlineThresholdSeconds() + 30
        );
    }

    /**
     * Resolve authoritative device_type ('desktop' | 'mobile'), spoof flag, platform, browser, and label
     * from HTTP headers + client hardware signals (pointer/hover/touch/physical screen size).
     *
     * @param  array<string, mixed>  $signals
     * @return array{
     *     device_type: string,
     *     is_desktop_mode_spoof: bool,
     *     platform: string,
     *     browser: string,
     *     device_label: string,
     *     user_agent: ?string
     * }
     */
    public function resolveDevice(?Request $request = null, array $signals = []): array
    {
        $uaRaw = (string) ($signals['user_agent'] ?? ($request ? (string) $request->userAgent() : ''));
        $ua = strtolower($uaRaw);
        $secChMobile = $request ? trim((string) $request->header('Sec-CH-UA-Mobile', '')) : '';

        $uaLooksMobile = $this->userAgentLooksMobile($ua) || $secChMobile === '?1';

        $isCoarsePointer = ! empty($signals['is_coarse_pointer']);
        $hasHover = array_key_exists('has_hover', $signals) && $signals['has_hover'] !== null
            ? (bool) $signals['has_hover']
            : null;
        $maxTouchPoints = isset($signals['max_touch_points']) ? max(0, (int) $signals['max_touch_points']) : 0;
        $screenMinPx = isset($signals['screen_min_px']) ? max(0, (int) $signals['screen_min_px']) : 0;
        $viewportWidth = isset($signals['viewport_width']) ? max(0, (int) $signals['viewport_width']) : 0;
        $uaMobileHint = array_key_exists('ua_mobile', $signals) && $signals['ua_mobile'] !== null
            ? (bool) $signals['ua_mobile']
            : null;
        $clientDeviceType = isset($signals['device_type']) ? strtolower(trim((string) $signals['device_type'])) : '';

        // Hardware proof that the device is a touch-first mobile/tablet (cannot be hidden by "Desktop Site" mode)
        $hardwareSmallTouchScreen = $screenMinPx > 0 && $screenMinPx <= 500 && $maxTouchPoints > 0;
        $hardwareCoarseNoHover = $isCoarsePointer && $hasHover === false && $maxTouchPoints > 0;
        $hardwareTouchNarrowViewport = $viewportWidth > 0 && $viewportWidth <= 768 && ($maxTouchPoints > 0 || $isCoarsePointer);

        // Determine if hardware signals were actually provided by the client
        $hasHardwareSignals = array_key_exists('max_touch_points', $signals)
            || array_key_exists('is_coarse_pointer', $signals)
            || array_key_exists('screen_min_px', $signals);

        $isMobile = false;
        if ($uaLooksMobile || $uaMobileHint === true || $hardwareSmallTouchScreen || $hardwareCoarseNoHover || $hardwareTouchNarrowViewport) {
            $isMobile = true;
        } elseif (! $hasHardwareSignals && $clientDeviceType === StaffActiveDevice::DEVICE_MOBILE) {
            // Backwards-compatible fallback when older client/test sends only device_type='mobile'
            $isMobile = true;
        }

        // Detect "Request Desktop Site" spoofing on a phone/tablet
        $isDesktopModeSpoof = false;
        if ($isMobile && ! $uaLooksMobile && ($hardwareSmallTouchScreen || $hardwareCoarseNoHover)) {
            if ($viewportWidth >= 800 || $ua !== '') {
                $isDesktopModeSpoof = true;
            }
        }

        $platform = $this->detectPlatform($ua, $isMobile, $isDesktopModeSpoof);
        $browser = $this->detectBrowser($ua);
        $baseLabel = trim($platform.($browser !== '' ? ' · '.$browser : ''));
        if ($baseLabel === '') {
            $baseLabel = $isMobile ? 'Phone' : 'Laptop';
        }
        if ($isDesktopModeSpoof) {
            $baseLabel .= ' (Desktop Mode)';
        }

        return [
            'device_type' => $isMobile ? StaffActiveDevice::DEVICE_MOBILE : StaffActiveDevice::DEVICE_DESKTOP,
            'is_desktop_mode_spoof' => $isDesktopModeSpoof,
            'platform' => $platform ?: ($isMobile ? 'Mobile' : 'Desktop'),
            'browser' => $browser ?: 'Browser',
            'device_label' => Str::limit($baseLabel, 120, ''),
            'user_agent' => $uaRaw !== '' ? Str::limit($uaRaw, 255, '') : null,
        ];
    }

    /**
     * Upsert a live device record on login or heartbeat and return the elapsed seconds
     * since THIS specific device's last heartbeat (for accurate non-double-counted time tracking).
     *
     * @param  array<string, mixed>  $meta
     * @return array{device: ?StaffActiveDevice, delta_seconds: int}
     */
    public function touchDevice(
        User $user,
        ?string $deviceKey,
        ?string $sessionId,
        array $meta,
        ?Carbon $now = null
    ): array {
        $now = $now ? EmployeeShiftService::toDbTime($now) : now();
        $fallbackInterval = max(0, min(120, (int) ($meta['interval_seconds'] ?? 45)));

        if (! Schema::hasTable('staff_active_devices')) {
            return ['device' => null, 'delta_seconds' => $fallbackInterval];
        }

        $uid = (string) $user->id;
        $cleanKey = $this->normalizeDeviceKey($deviceKey, $sessionId, (string) ($meta['device_type'] ?? 'desktop'));
        $cleanSessionId = $sessionId ? Str::limit(trim($sessionId), 120, '') : null;

        $device = StaffActiveDevice::query()
            ->where('user_id', $uid)
            ->where('device_key', $cleanKey)
            ->first();

        // Seamless upgrade: if login created a temporary 'sess:*' record for this session,
        // promote it to the browser's persistent localStorage device_key so we never show duplicates.
        if (! $device && $cleanSessionId && ! str_starts_with($cleanKey, 'sess:')) {
            $sessionPlaceholder = StaffActiveDevice::query()
                ->where('user_id', $uid)
                ->where('session_id', $cleanSessionId)
                ->where('device_key', 'like', 'sess:%')
                ->first();

            if ($sessionPlaceholder) {
                $sessionPlaceholder->device_key = $cleanKey;
                $device = $sessionPlaceholder;
            }
        } elseif ($device && $cleanSessionId && ! str_starts_with($cleanKey, 'sess:')) {
            // Clean up any leftover login placeholder for this same session
            StaffActiveDevice::query()
                ->where('user_id', $uid)
                ->where('session_id', $cleanSessionId)
                ->where('device_key', 'like', 'sess:%')
                ->where('id', '!=', $device->id)
                ->delete();
        }

        $prevLastSeen = ($device && $device->logged_out_at === null) ? $device->last_seen_at : null;
        // Issue #6: Never blindly trust client-inflated interval_seconds — cap fresh/gapped pings at 60s
        // and strictly measure server elapsed seconds for consecutive heartbeats within 150s.
        $deltaSeconds = min(60, $fallbackInterval);
        if ($prevLastSeen) {
            $diff = (int) $prevLastSeen->diffInSeconds($now, false);
            if ($diff >= 0 && $diff <= 150) {
                $deltaSeconds = min(120, $diff);
            } elseif ($diff < 0) {
                $deltaSeconds = 0;
            }
        }

        $payload = [
            'session_id' => $cleanSessionId ?: ($device?->session_id),
            'device_type' => (string) ($meta['device_type'] ?? StaffActiveDevice::DEVICE_DESKTOP),
            'is_desktop_mode_spoof' => (bool) ($meta['is_desktop_mode_spoof'] ?? false),
            'device_label' => isset($meta['device_label']) ? Str::limit((string) $meta['device_label'], 120, '') : ($device?->device_label),
            'platform' => isset($meta['platform']) ? Str::limit((string) $meta['platform'], 40, '') : ($device?->platform),
            'browser' => isset($meta['browser']) ? Str::limit((string) $meta['browser'], 40, '') : ($device?->browser),
            'ip_address' => isset($meta['ip_address']) ? Str::limit((string) $meta['ip_address'], 45, '') : ($device?->ip_address),
            'user_agent' => isset($meta['user_agent']) ? Str::limit((string) $meta['user_agent'], 255, '') : ($device?->user_agent),
            'presence_status' => (string) ($meta['presence_status'] ?? StaffPresenceService::STATUS_ONLINE),
            'last_url_path' => isset($meta['url_path']) && $meta['url_path'] !== ''
                ? Str::limit((string) $meta['url_path'], 255, '')
                : ($device?->last_url_path),
            'last_seen_at' => $now,
            'logged_out_at' => null,
        ];

        if ($device) {
            if (! $device->first_seen_at) {
                $payload['first_seen_at'] = $now;
            }
            $device->fill($payload);
            $device->save();

            return ['device' => $device, 'delta_seconds' => $deltaSeconds];
        }

        try {
            $created = StaffActiveDevice::query()->create(array_merge([
                'user_id' => $uid,
                'device_key' => $cleanKey,
                'first_seen_at' => $now,
            ], $payload));

            return ['device' => $created, 'delta_seconds' => $deltaSeconds];
        } catch (QueryException) {
            $existing = StaffActiveDevice::query()
                ->where('user_id', $uid)
                ->where('device_key', $cleanKey)
                ->first();
            if ($existing) {
                $existing->update($payload);
            }

            return ['device' => $existing, 'delta_seconds' => $deltaSeconds];
        }
    }

    /**
     * Mark a device logged out on explicit logout and report whether the user still has
     * any OTHER active live device logged in.
     */
    public function markDeviceLoggedOut(User $user, ?string $sessionId, ?string $deviceKey = null, ?Carbon $now = null): bool
    {
        if (! Schema::hasTable('staff_active_devices')) {
            return false;
        }

        $now = $now ? EmployeeShiftService::toDbTime($now) : now();
        $uid = (string) $user->id;

        $query = StaffActiveDevice::query()
            ->where('user_id', $uid)
            ->whereNull('logged_out_at');

        if ($deviceKey && trim($deviceKey) !== '') {
            $query->where(function ($q) use ($deviceKey, $sessionId) {
                $q->where('device_key', Str::limit(trim($deviceKey), 64, ''));
                if ($sessionId) {
                    $q->orWhere('session_id', Str::limit(trim($sessionId), 120, ''));
                }
            });
        } elseif ($sessionId) {
            $query->where('session_id', Str::limit(trim($sessionId), 120, ''));
        } else {
            return false;
        }

        $query->update([
            'presence_status' => StaffPresenceService::STATUS_OFFLINE,
            'logged_out_at' => $now,
        ]);

        return $this->hasAnyOtherActiveDevice($uid, $now);
    }

    /**
     * Mark stale device rows offline (called by the 1-minute presence sweeper).
     */
    public function sweepStaleDevices(?Carbon $now = null): int
    {
        if (! Schema::hasTable('staff_active_devices')) {
            return 0;
        }

        $now = $now ? EmployeeShiftService::toDbTime($now) : now();
        $cutoff = $now->copy()->subSeconds($this->activeDeviceWindowSeconds());

        return StaffActiveDevice::query()
            ->where('presence_status', '!=', StaffPresenceService::STATUS_OFFLINE)
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<=', $cutoff);
            })
            ->update(['presence_status' => StaffPresenceService::STATUS_OFFLINE]);
    }

    /**
     * Batch-load active live devices summary for a list of user IDs (zero N+1 queries).
     *
     * @param  list<string>  $userIds
     * @return array<string, array{
     *     active_count: int,
     *     desktop_count: int,
     *     mobile_count: int,
     *     has_desktop: bool,
     *     has_mobile: bool,
     *     is_mobile_only: bool,
     *     has_spoof: bool,
     *     primary_type: ?string,
     *     summary_label: string,
     *     tooltip: string,
     *     devices: list<array<string, mixed>>
     * }>
     */
    public function activeDevicesSummaryForUsers(array $userIds, ?Carbon $now = null): array
    {
        $result = [];
        foreach ($userIds as $uid) {
            $result[(string) $uid] = $this->emptySummary();
        }

        if ($userIds === [] || ! Schema::hasTable('staff_active_devices')) {
            return $result;
        }

        $now = $now ? EmployeeShiftService::toDbTime($now) : now();
        $cutoff = $now->copy()->subSeconds($this->activeDeviceWindowSeconds());

        $rows = StaffActiveDevice::query()
            ->whereIn('user_id', $userIds)
            ->whereNull('logged_out_at')
            ->where('last_seen_at', '>', $cutoff)
            ->orderByDesc('last_seen_at')
            ->get()
            ->groupBy(fn (StaffActiveDevice $d) => (string) $d->user_id);

        foreach ($rows as $uid => $devices) {
            $result[(string) $uid] = $this->formatSummary($devices);
        }

        return $result;
    }

    /**
     * Single-user live active devices summary.
     *
     * @return array<string, mixed>
     */
    public function activeDevicesSummaryForUser(User|string $user, ?Carbon $now = null): array
    {
        $uid = $user instanceof User ? (string) $user->id : (string) $user;
        $map = $this->activeDevicesSummaryForUsers([$uid], $now);

        return $map[$uid] ?? $this->emptySummary();
    }

    /**
     * Determine effective presence period device_type across all currently live devices for a user:
     * returns 'desktop' only when a laptop is actively online (or when no mobile is actively online and a laptop is connected),
     * preventing an idle/background laptop from masking active phone-only work.
     */
    public function effectiveDeviceTypeForUser(string $userId, string $fallbackDeviceType, ?Carbon $now = null): string
    {
        $summary = $this->activeDevicesSummaryForUser($userId, $now);
        if ($summary['active_count'] === 0) {
            return $fallbackDeviceType;
        }

        if (! empty($summary['has_active_desktop'])) {
            return StaffActiveDevice::DEVICE_DESKTOP;
        }

        if (! empty($summary['is_mobile_only'])) {
            return StaffActiveDevice::DEVICE_MOBILE;
        }

        return $summary['has_desktop']
            ? StaffActiveDevice::DEVICE_DESKTOP
            : StaffActiveDevice::DEVICE_MOBILE;
    }

    /**
     * Issue #9: Compute effective user presence status across all currently live devices
     * (highest-priority live device wins: online > background > idle > offline),
     * preventing an idle/background phone from overwriting an actively used laptop every 45s.
     */
    public function effectivePresenceStatusForUser(string $userId, string $fallbackStatus, ?Carbon $now = null): string
    {
        if (! Schema::hasTable('staff_active_devices')) {
            return $fallbackStatus;
        }

        $now = $now ? EmployeeShiftService::toDbTime($now) : now();
        $cutoff = $now->copy()->subSeconds($this->activeDeviceWindowSeconds());

        $statuses = StaffActiveDevice::query()
            ->where('user_id', $userId)
            ->whereNull('logged_out_at')
            ->where('last_seen_at', '>', $cutoff)
            ->pluck('presence_status')
            ->all();

        if ($statuses === []) {
            return $fallbackStatus;
        }

        $priority = [
            StaffPresenceService::STATUS_ONLINE => 4,
            StaffPresenceService::STATUS_BACKGROUND => 3,
            StaffPresenceService::STATUS_IDLE => 2,
            StaffPresenceService::STATUS_OFFLINE => 1,
        ];

        $best = $fallbackStatus;
        $bestRank = $priority[$fallbackStatus] ?? 0;

        foreach ($statuses as $st) {
            $s = (string) $st;
            $rank = $priority[$s] ?? 0;
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $best = $s;
            }
        }

        return $best;
    }

    private function hasAnyOtherActiveDevice(string $userId, Carbon $now): bool
    {
        $cutoff = $now->copy()->subSeconds($this->activeDeviceWindowSeconds());

        return StaffActiveDevice::query()
            ->where('user_id', $userId)
            ->whereNull('logged_out_at')
            ->where('last_seen_at', '>', $cutoff)
            ->exists();
    }

    /**
     * @param  Collection<int, StaffActiveDevice>  $devices
     * @return array<string, mixed>
     */
    private function formatSummary(Collection $devices): array
    {
        $desktopDevices = $devices->where('device_type', StaffActiveDevice::DEVICE_DESKTOP);
        $mobileDevices = $devices->where('device_type', StaffActiveDevice::DEVICE_MOBILE);
        $desktopCount = $desktopDevices->count();
        $mobileCount = $mobileDevices->count();
        $activeDesktopCount = $desktopDevices->where('presence_status', StaffPresenceService::STATUS_ONLINE)->count();
        $activeMobileCount = $mobileDevices->where('presence_status', StaffPresenceService::STATUS_ONLINE)->count();
        $total = $devices->count();
        $hasDesktop = $desktopCount > 0;
        $hasActiveDesktop = $activeDesktopCount > 0;
        $hasMobile = $mobileCount > 0;
        $hasActiveMobile = $activeMobileCount > 0;
        // Issue #5: An idle/background laptop must NOT mask an employee actively working on Phone
        $isMobileOnly = $total > 0 && $hasMobile && (! $hasDesktop || ($hasActiveMobile && ! $hasActiveDesktop));
        $hasSpoof = $devices->contains(fn (StaffActiveDevice $d) => (bool) $d->is_desktop_mode_spoof);

        $parts = [];
        if ($desktopCount > 0) {
            $parts[] = $desktopCount > 1 ? $desktopCount.' Laptops' : 'Laptop';
        }
        if ($mobileCount > 0) {
            $parts[] = $mobileCount > 1 ? $mobileCount.' Phones' : 'Phone';
        }

        $summaryLabel = $total > 0 ? implode(' + ', $parts) : 'Offline';

        $items = [];
        $tooltipLines = [];
        foreach ($devices as $d) {
            $statusLbl = ucfirst(str_replace('_', ' ', (string) $d->presence_status));
            $label = $d->shortDeviceName();
            $tooltipLines[] = $label.' ('.$statusLbl.')';
            $items[] = [
                'id' => $d->id,
                'device_key' => $d->device_key,
                'device_type' => $d->device_type,
                'is_desktop_mode_spoof' => (bool) $d->is_desktop_mode_spoof,
                'device_label' => $label,
                'platform' => $d->platform,
                'browser' => $d->browser,
                'ip_address' => $d->ip_address,
                'presence_status' => $d->presence_status,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
            ];
        }

        return [
            'active_count' => $total,
            'desktop_count' => $desktopCount,
            'active_desktop_count' => $activeDesktopCount,
            'mobile_count' => $mobileCount,
            'active_mobile_count' => $activeMobileCount,
            'has_desktop' => $hasDesktop,
            'has_active_desktop' => $hasActiveDesktop,
            'has_mobile' => $hasMobile,
            'is_mobile_only' => $isMobileOnly,
            'has_spoof' => $hasSpoof,
            'primary_type' => ($hasActiveDesktop || ($hasDesktop && ! $hasActiveMobile))
                ? StaffActiveDevice::DEVICE_DESKTOP
                : ($hasMobile ? StaffActiveDevice::DEVICE_MOBILE : null),
            'summary_label' => $summaryLabel,
            'tooltip' => implode(' · ', $tooltipLines),
            'devices' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySummary(): array
    {
        return [
            'active_count' => 0,
            'desktop_count' => 0,
            'active_desktop_count' => 0,
            'mobile_count' => 0,
            'active_mobile_count' => 0,
            'has_desktop' => false,
            'has_active_desktop' => false,
            'has_mobile' => false,
            'is_mobile_only' => false,
            'has_spoof' => false,
            'primary_type' => null,
            'summary_label' => 'Offline',
            'tooltip' => '',
            'devices' => [],
        ];
    }

    private function normalizeDeviceKey(?string $deviceKey, ?string $sessionId, string $deviceType): string
    {
        $clean = trim((string) ($deviceKey ?? ''));
        if ($clean !== '') {
            return Str::limit($clean, 64, '');
        }

        $sess = trim((string) ($sessionId ?? ''));
        if ($sess !== '') {
            return Str::limit('sess:'.$sess, 64, '');
        }

        return 'legacy:'.$deviceType;
    }

    private function userAgentLooksMobile(string $ua): bool
    {
        if ($ua === '') {
            return false;
        }

        foreach (['mobile', 'android', 'iphone', 'ipad', 'ipod', 'windows phone', 'opera mini', 'blackberry', 'webos'] as $token) {
            if (str_contains($ua, $token)) {
                return true;
            }
        }

        return false;
    }

    private function detectPlatform(string $ua, bool $isMobile, bool $isSpoof): string
    {
        if ($isSpoof) {
            return 'Phone';
        }
        if (str_contains($ua, 'iphone') || str_contains($ua, 'ipod')) {
            return 'iPhone';
        }
        if (str_contains($ua, 'ipad')) {
            return 'iPad';
        }
        if (str_contains($ua, 'android')) {
            return 'Android';
        }
        if (str_contains($ua, 'mac os') || str_contains($ua, 'macintosh')) {
            return $isMobile ? 'iOS' : 'macOS';
        }
        if (str_contains($ua, 'windows')) {
            return 'Windows';
        }
        if (str_contains($ua, 'cros')) {
            return 'ChromeOS';
        }
        if (str_contains($ua, 'linux')) {
            return $isMobile ? 'Android' : 'Linux';
        }

        return $isMobile ? 'Phone' : 'Laptop';
    }

    private function detectBrowser(string $ua): string
    {
        if ($ua === '') {
            return '';
        }
        if (str_contains($ua, 'edg/') || str_contains($ua, 'edga/') || str_contains($ua, 'edgios/')) {
            return 'Edge';
        }
        if (str_contains($ua, 'opr/') || str_contains($ua, 'opera')) {
            return 'Opera';
        }
        if (str_contains($ua, 'firefox') || str_contains($ua, 'fxios')) {
            return 'Firefox';
        }
        if (str_contains($ua, 'chrome') || str_contains($ua, 'crios')) {
            return 'Chrome';
        }
        if (str_contains($ua, 'safari')) {
            return 'Safari';
        }

        return '';
    }
}
