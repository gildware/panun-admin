<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Entities\StaffActivityLog;
use Modules\AdminModule\Entities\StaffEngagementBucket;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Entities\StaffShiftAlert;
use Modules\AdminModule\Entities\SuperfoneCallPanelAudit;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;

class StaffPresenceService
{
    public const STATUS_ONLINE = 'online';
    public const STATUS_IDLE = 'idle';
    public const STATUS_BACKGROUND = 'background';
    public const STATUS_AWAY = 'away';
    public const STATUS_ON_BREAK = 'on_break';
    public const STATUS_OFFLINE = 'offline';

    public const ONLINE_THRESHOLD_SECONDS = 300;
    public const AWAY_SNOOZE_SECONDS = 120;

    /**
     * Ignore a hidden-tab heartbeat that arrives just after a visible heartbeat
     * from the same browser. Multi-tab work otherwise races into Background.
     */
    public const VISIBLE_TAB_GRACE_SECONDS = 10;

    /**
     * Minimum time without a heartbeat before marking a staff member Offline and starting an offline gap.
     */
    public function offlineThresholdSeconds(): int
    {
        $minutes = (int) ($this->shiftService()->settings()->offline_timeout_minutes ?? 10);

        return max(60, $minutes * 60);
    }

    /**
     * Whether a closed offline period is shorter than the configured minimum offline gap threshold
     * and should be ignored (bridged as active rather than counted/shown as an offline gap).
     */
    public function isIgnoredShortOfflinePeriod(StaffPresencePeriod $period): bool
    {
        if ($period->status !== self::STATUS_OFFLINE || $period->ended_at === null) {
            return false;
        }

        if ($period->trigger_source === 'late_login') {
            return false;
        }

        $duration = max(0, (int) $period->started_at->diffInSeconds($period->ended_at, false));

        return $duration < $this->offlineThresholdSeconds();
    }

    /** @var array<int, string> */
    private const PERIOD_STATUSES = [
        self::STATUS_OFFLINE,
        self::STATUS_IDLE,
        self::STATUS_BACKGROUND,
        self::STATUS_AWAY,
        self::STATUS_ON_BREAK,
        self::STATUS_ONLINE,
    ];

    /** @var array<int, string> */
    private const LAST_PERIOD_STATUSES = [
        self::STATUS_OFFLINE,
        self::STATUS_AWAY,
        self::STATUS_ON_BREAK,
        self::STATUS_IDLE,
    ];

    public static function statuses(): array
    {
        return [
            self::STATUS_ONLINE,
            self::STATUS_IDLE,
            self::STATUS_BACKGROUND,
            self::STATUS_AWAY,
            self::STATUS_ON_BREAK,
            self::STATUS_OFFLINE,
        ];
    }

    public static function manualStatuses(): array
    {
        return [
            self::STATUS_ONLINE,
            self::STATUS_ON_BREAK,
            self::STATUS_OFFLINE,
        ];
    }

    /**
     * Who can view all-staff monitoring (Live Shift Board, Device Tracking, Engagement/Ghost flags,
     * Shift Settings, Away Reviews, and other employees' timelines).
     */
    public function canManageAllStaffActivity(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->user_type === 'super-admin') {
            return true;
        }

        $hasRolesTables = Schema::hasTable('roles') && Schema::hasTable('employee_role_sections');
        if ($hasRolesTables && is_team_lead($user)) {
            return true;
        }

        $workspace = app(PeopleWorkspace::class);
        if (Schema::hasTable('people_profiles') && $workspace->isManager($user)) {
            return true;
        }

        if ($hasRolesTables && $workspace->isHr($user)) {
            return true;
        }

        return false;
    }

    /**
     * Whether $actor is permitted to approve/flag an away gap belonging to $targetUserId.
     * Strictly prevents self-approval and enforces manager/HR/super-admin scope.
     */
    public function canReviewAwayForUser(?User $actor, string $targetUserId): bool
    {
        if (! $actor || $targetUserId === '' || (string) $actor->id === $targetUserId) {
            return false;
        }

        if ($actor->user_type === 'super-admin') {
            return true;
        }

        $workspace = app(PeopleWorkspace::class);
        $hasRolesTables = Schema::hasTable('roles') && Schema::hasTable('employee_role_sections');

        if ($hasRolesTables && $workspace->isHr($actor)) {
            return true;
        }

        $target = User::query()->select(['id', 'user_type'])->find($targetUserId);
        if (! $target || $target->user_type === 'super-admin') {
            return false;
        }

        if (Schema::hasTable('people_profiles')) {
            $isDirectReport = \Modules\AdminModule\Entities\PeopleProfile::query()
                ->where('user_id', $targetUserId)
                ->where('manager_id', (string) $actor->id)
                ->exists();
            if ($isDirectReport) {
                return true;
            }
        }

        if ($hasRolesTables && is_team_lead($actor)) {
            return true;
        }

        return false;
    }

    public function canReviewAwayPeriod(?User $actor, StaffPresencePeriod $period): bool
    {
        return $this->canReviewAwayForUser($actor, (string) $period->user_id);
    }

    private function shiftService(): EmployeeShiftService
    {
        return app(EmployeeShiftService::class);
    }

    private function callCoverageService(): StaffCallCoverageService
    {
        return app(StaffCallCoverageService::class);
    }

    /**
     * Overlay verified Superfone and manual Direct/WhatsApp call intervals as STATUS_ONLINE
     * with highest priority so call time is excluded from Offline/Idle KPIs.
     *
     * @param  list<array{start: int, end: int, status: string, priority: int}>  $intervals
     * @param  list<array<string, mixed>>  $callIntervals
     * @return list<array{start: int, end: int, status: string, priority: int}>
     */
    public function overlayVerifiedCallsOnIntervals(
        array $intervals,
        array $callIntervals,
        Carbon $dayStart,
        Carbon $dayEnd
    ): array {
        if ($callIntervals === []) {
            return $intervals;
        }

        $dayStartTs = $dayStart->timestamp;
        $dayEndTs = $dayEnd->timestamp;
        $buf = StaffCallCoverageService::DEFAULT_CONNECTION_BUFFER_SECONDS;

        foreach ($callIntervals as $c) {
            $cStartTs = max($dayStartTs, (int) $c['start'] - $buf);
            $cEndTs = min($dayEndTs, (int) $c['end'] + $buf);
            if ($cEndTs > $cStartTs) {
                $intervals[] = [
                    'start' => $cStartTs,
                    'end' => $cEndTs,
                    'status' => self::STATUS_ONLINE,
                    'priority' => PHP_INT_MAX,
                ];
            }
        }

        return $intervals;
    }

    private function tracker(): StaffActivityTracker
    {
        return app(StaffActivityTracker::class);
    }

    private function engagementService(): StaffEngagementService
    {
        return app(StaffEngagementService::class);
    }

    private function deviceService(): StaffDeviceService
    {
        return app(StaffDeviceService::class);
    }

    private function isImpersonating(): bool
    {
        return app(ImpersonationService::class)->isActive();
    }

    /**
     * Opt-in local 30-second idle & away-modal test mode (set STAFF_PRESENCE_LOCAL_TEST_MODE=true in local .env).
     * Disabled by default so local development honors the configured Shift Settings thresholds.
     */
    public function isLocalIdleTestMode(): bool
    {
        if (app()->runningUnitTests() || ! app()->environment('local')) {
            return false;
        }

        return filter_var((string) env('STAFF_PRESENCE_LOCAL_TEST_MODE', 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, mixed>  $telemetry
     */
    public function heartbeat(User $user, ?string $page = null, array $telemetry = []): void
    {
        if (! $this->isAdminStaff($user) || $this->isImpersonating()) {
            return;
        }

        $now = now();
        $previousDisplay = $this->resolveDisplayStatus($user);
        $lastSeenBefore = $user->last_seen_at;

        $settings = $this->shiftService()->settings();
        $idleCutoffSeconds = $this->isLocalIdleTestMode()
            ? 30
            : max(60, ((int) $settings->idle_cutoff_minutes) * 60);

        $idleSeconds = isset($telemetry['idle_seconds']) ? max(0, (int) $telemetry['idle_seconds']) : 0;
        $visibility = (string) ($telemetry['visibility'] ?? 'visible');
        $urlPath = isset($telemetry['url_path']) ? trim((string) $telemetry['url_path']) : null;
        $ipAddress = isset($telemetry['ip_address']) ? Str::limit((string) $telemetry['ip_address'], 45, '') : null;
        $intervalSeconds = isset($telemetry['interval_seconds']) ? max(0, min(120, (int) $telemetry['interval_seconds'])) : 45;

        $resolvedDevice = isset($telemetry['device_label']) && isset($telemetry['device_type'])
            ? [
                'device_type' => Str::limit((string) $telemetry['device_type'], 16, ''),
                'is_desktop_mode_spoof' => (bool) ($telemetry['is_desktop_mode_spoof'] ?? false),
                'platform' => (string) ($telemetry['platform'] ?? ''),
                'browser' => (string) ($telemetry['browser'] ?? ''),
                'device_label' => (string) $telemetry['device_label'],
                'user_agent' => isset($telemetry['user_agent']) ? (string) $telemetry['user_agent'] : null,
            ]
            : $this->deviceService()->resolveDevice(null, $telemetry);

        $deviceType = $resolvedDevice['device_type'];
        $deviceKey = isset($telemetry['device_key']) ? (string) $telemetry['device_key'] : null;
        $sessionId = isset($telemetry['session_id']) ? (string) $telemetry['session_id'] : null;
        $visibility = $this->resolveHeartbeatVisibility($user, $deviceKey, $sessionId, $visibility, $now);

        $currentStored = (string) ($user->staff_presence_status ?? self::STATUS_OFFLINE);
        $isManualBreakOrBusy = in_array($currentStored, [self::STATUS_ON_BREAK, self::STATUS_AWAY], true);

        $deviceStatus = $currentStored;
        $triggerSource = 'heartbeat';

        if (! $isManualBreakOrBusy) {
            if ($idleSeconds >= $idleCutoffSeconds) {
                $deviceStatus = self::STATUS_IDLE;
                $triggerSource = 'auto_idle';
            } elseif ($visibility === 'hidden') {
                $deviceStatus = self::STATUS_BACKGROUND;
                $triggerSource = 'tab_hidden';
            } else {
                $deviceStatus = self::STATUS_ONLINE;
                $triggerSource = 'heartbeat';
            }
        }

        // Issue #6 & #9: Touch THIS specific device first with its own status and compute server elapsed delta
        $touchedDevice = $this->deviceService()->touchDevice($user, $deviceKey, $sessionId, [
            'device_type' => $deviceType,
            'is_desktop_mode_spoof' => $resolvedDevice['is_desktop_mode_spoof'],
            'device_label' => $resolvedDevice['device_label'],
            'platform' => $resolvedDevice['platform'],
            'browser' => $resolvedDevice['browser'],
            'ip_address' => $ipAddress,
            'user_agent' => $resolvedDevice['user_agent'],
            'presence_status' => $deviceStatus,
            'url_path' => $urlPath,
            'interval_seconds' => $intervalSeconds,
        ], $now);

        // Issue #9: Compute effective user presence status across ALL live devices (online > background > idle)
        // so an idle/background phone does not overwrite an actively used laptop every 45s.
        $targetStatus = $isManualBreakOrBusy
            ? $currentStored
            : $this->deviceService()->effectivePresenceStatusForUser((string) $user->id, $deviceStatus, $now);

        if ($targetStatus !== $deviceStatus && $targetStatus === self::STATUS_ONLINE) {
            $triggerSource = 'heartbeat';
        }

        $updates = [
            'last_seen_at' => $now,
            'staff_presence_status' => $targetStatus,
        ];

        // Only update last_visited_page when this device is actively online or matches the winning status
        if ($page !== null && $page !== '' && ($deviceStatus === self::STATUS_ONLINE || $deviceStatus === $targetStatus)) {
            $updates['last_visited_page'] = Str::limit(trim($page), 255, '');
        }

        $user->update($updates);

        $fresh = $user->fresh();
        $newDisplay = $this->resolveDisplayStatus($fresh);

        // Effective presence-period device: 'desktop' only when a laptop is actively online (or no phone is actively online)
        $effectiveDeviceType = $this->deviceService()->effectiveDeviceTypeForUser((string) $fresh->id, $deviceType, $now);

        // If the user is returning from an offline gap (> offline_timeout_minutes), backdate gap start to last_seen_at
        $fallbackStart = ($previousDisplay === self::STATUS_OFFLINE && $lastSeenBefore)
            ? $lastSeenBefore->copy()
            : null;
        if ($fallbackStart) {
            $this->closeOpenNonOfflinePeriodsAt((string) $fresh->id, $fallbackStart);
        }

        // If this is their first activity of the day and they arrived after shift grace, record a late_login gap
        $this->ensureLateLoginGapIfNeeded($fresh, $now, $ipAddress, $effectiveDeviceType);

        $meta = [
            'trigger_source' => $triggerSource,
            'ip_address' => $ipAddress,
            'device_type' => $effectiveDeviceType,
        ];

        $this->handleDisplayStatusTransition($fresh, $previousDisplay, $newDisplay, $now, $fallbackStart, $meta);
        $this->syncOpenPeriodForDisplayStatus($fresh, $newDisplay, $now, $lastSeenBefore, $meta);

        // Issue #6: Use server-measured elapsed delta (not client-trusted interval_seconds) for dwell & bucket telemetry
        $serverDeltaSec = (int) $touchedDevice['delta_seconds'];

        // Accumulate active dwell time on the current record view
        if ($deviceStatus === self::STATUS_ONLINE && $urlPath && $serverDeltaSec > 0) {
            $this->tracker()->accumulateDwell($fresh, $urlPath, $serverDeltaSec);
        }

        // Roll up lightweight engagement telemetry (mouse/clicks/keys/tab switches + laptop/phone seconds) into 15-min buckets
        $this->engagementService()->recordHeartbeatTelemetry($fresh, $deviceStatus, array_merge($telemetry, [
            'device_type' => $deviceType,
            'is_desktop_mode_spoof' => $resolvedDevice['is_desktop_mode_spoof'],
            'server_delta_seconds' => $serverDeltaSec,
            'device_delta_seconds' => $serverDeltaSec,
        ]), $now);
    }

    public function setStatus(
        User $user,
        string $status,
        ?string $reasonCategory = null,
        ?string $reasonNote = null,
        ?int $expectedMinutes = null,
        ?string $ipAddress = null,
        ?string $deviceType = null
    ): void {
        if (! $this->isAdminStaff($user) || $this->isImpersonating()) {
            return;
        }

        if (! in_array($status, self::statuses(), true)) {
            return;
        }

        $now = now();
        $previousDisplay = $this->resolveDisplayStatus($user);
        $updates = ['staff_presence_status' => $status];

        if (in_array($status, [self::STATUS_ONLINE, self::STATUS_AWAY, self::STATUS_ON_BREAK], true)) {
            $updates['last_seen_at'] = $now;
        }

        $user->update($updates);

        $fresh = $user->fresh();
        $newDisplay = $this->resolveDisplayStatus($fresh);

        $isManualBreakStatus = in_array($newDisplay, [self::STATUS_ON_BREAK, self::STATUS_AWAY], true);
        $requiresBreakApproval = $isManualBreakStatus && $fresh->user_type !== 'super-admin';

        $meta = [
            'trigger_source' => 'manual_status',
            'ip_address' => $ipAddress,
            'device_type' => $deviceType,
            'expected_minutes' => $expectedMinutes,
            'reason_category' => $reasonCategory,
            'reason_note' => $reasonNote,
            'explained_at' => ($isManualBreakStatus || $reasonCategory || $reasonNote) ? $now : null,
            'review_status' => $requiresBreakApproval
                ? StaffPresencePeriod::REVIEW_PENDING
                : (($reasonCategory || $reasonNote) ? StaffPresencePeriod::REVIEW_APPROVED : null),
        ];

        $this->handleDisplayStatusTransition($fresh, $previousDisplay, $newDisplay, $now, null, $meta);
        $this->syncOpenPeriodForDisplayStatus($fresh, $newDisplay, $now, null, $meta);

        if ($requiresBreakApproval && $previousDisplay !== $newDisplay) {
            $openBreakPeriod = StaffPresencePeriod::query()
                ->where('user_id', (string) $fresh->id)
                ->where('status', $newDisplay)
                ->whereNull('ended_at')
                ->orderByDesc('started_at')
                ->first();

            if ($openBreakPeriod) {
                $this->notifyManagersOfBreakApproval($fresh, $openBreakPeriod);
            }
        }

        $this->tracker()->log(
            user: $fresh,
            category: StaffActivityLog::CATEGORY_PRESENCE,
            eventType: 'presence.status_changed',
            meta: array_filter([
                'from' => $previousDisplay,
                'to' => $newDisplay,
                'reason_category' => $reasonCategory,
                'reason_note' => $reasonNote,
                'expected_minutes' => $expectedMinutes,
            ], fn ($v) => $v !== null && $v !== '')
        );
    }

    public function markOffline(
        User $user,
        string $triggerSource = 'logout',
        ?string $ipAddress = null,
        ?string $deviceType = null,
        ?string $sessionId = null,
        ?string $deviceKey = null
    ): void {
        if (! $this->isAdminStaff($user) || $this->isImpersonating()) {
            return;
        }

        $now = now();
        $previousDisplay = $this->resolveDisplayStatus($user);

        if ($triggerSource === 'logout' && ($sessionId !== null || $deviceKey !== null)) {
            $stillHasOtherDevice = $this->deviceService()->markDeviceLoggedOut($user, $sessionId, $deviceKey, $now);
            if ($stillHasOtherDevice) {
                $effectiveType = $this->deviceService()->effectiveDeviceTypeForUser((string) $user->id, $deviceType ?: 'desktop', $now);
                $this->syncOpenPeriodForDisplayStatus($user, $previousDisplay, $now, null, [
                    'trigger_source' => 'device_switch',
                    'ip_address' => $ipAddress,
                    'device_type' => $effectiveType,
                ]);

                return;
            }
        }

        $user->update([
            'staff_presence_status' => self::STATUS_OFFLINE,
            'last_seen_at' => $now,
        ]);

        $fresh = $user->fresh();
        $newDisplay = self::STATUS_OFFLINE;

        $meta = [
            'trigger_source' => $triggerSource,
            'ip_address' => $ipAddress,
            'device_type' => $deviceType,
        ];

        $this->handleDisplayStatusTransition($fresh, $previousDisplay, $newDisplay, $now, null, $meta);
        $this->syncOpenPeriodForDisplayStatus($fresh, $newDisplay, $now, null, $meta);
    }

    /**
     * @param  array<string, mixed>|null  $deviceMeta
     */
    public function markOnlineOnLogin(
        User $user,
        ?string $ipAddress = null,
        ?string $deviceType = null,
        ?string $sessionId = null,
        ?array $deviceMeta = null
    ): void {
        if (! $this->isAdminStaff($user) || $this->isImpersonating()) {
            return;
        }

        $now = now();
        $previousDisplay = $this->resolveDisplayStatus($user);
        $lastSeenBefore = $user->last_seen_at;

        $resolved = $deviceMeta ?? $this->deviceService()->resolveDevice(null, ['device_type' => $deviceType ?: 'desktop']);
        $resolvedType = (string) ($resolved['device_type'] ?? ($deviceType ?: 'desktop'));

        $user->update([
            'staff_presence_status' => self::STATUS_ONLINE,
            'last_seen_at' => $now,
        ]);

        $fresh = $user->fresh();
        $newDisplay = $this->resolveDisplayStatus($fresh);

        $this->deviceService()->touchDevice($fresh, $deviceMeta['device_key'] ?? null, $sessionId, [
            'device_type' => $resolvedType,
            'is_desktop_mode_spoof' => (bool) ($resolved['is_desktop_mode_spoof'] ?? false),
            'device_label' => $resolved['device_label'] ?? null,
            'platform' => $resolved['platform'] ?? null,
            'browser' => $resolved['browser'] ?? null,
            'ip_address' => $ipAddress,
            'user_agent' => $resolved['user_agent'] ?? null,
            'presence_status' => $newDisplay,
            'interval_seconds' => 0,
        ], $now);

        $effectiveType = $this->deviceService()->effectiveDeviceTypeForUser((string) $fresh->id, $resolvedType, $now);

        $fallbackStart = ($previousDisplay === self::STATUS_OFFLINE && $lastSeenBefore)
            ? $lastSeenBefore->copy()
            : null;
        if ($fallbackStart) {
            $this->closeOpenNonOfflinePeriodsAt((string) $fresh->id, $fallbackStart);
        }

        $this->ensureLateLoginGapIfNeeded($fresh, $now, $ipAddress, $effectiveType);

        $meta = [
            'trigger_source' => 'login',
            'ip_address' => $ipAddress,
            'device_type' => $effectiveType,
        ];

        $this->handleDisplayStatusTransition($fresh, $previousDisplay, $newDisplay, $now, $fallbackStart, $meta);
        $this->syncOpenPeriodForDisplayStatus($fresh, $newDisplay, $now, null, $meta);
    }

    /**
     * Server-side sweeper (run every minute): closes stale open non-offline periods
     * for staff whose heartbeat timed out, and opens an offline period at exact cutoff.
     */
    public function sweepStaleSessions(): int
    {
        if (! Schema::hasTable('staff_presence_periods')) {
            return 0;
        }

        $thresholdSeconds = $this->offlineThresholdSeconds();
        $cutoff = now()->subSeconds($thresholdSeconds);
        $staleUsers = User::query()
            ->ofType(ADMIN_USER_TYPES)
            ->where('is_active', 1)
            ->where('staff_presence_status', '!=', self::STATUS_OFFLINE)
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<=', $cutoff);
            })
            ->get();

        $swept = 0;

        foreach ($staleUsers as $user) {
            $endedAt = $user->last_seen_at
                ? $user->last_seen_at->copy()
                : now();
            if ($endedAt->gt(now())) {
                $endedAt = now();
            }

            $this->closeOpenNonOfflinePeriodsAt((string) $user->id, $endedAt);

            $user->update(['staff_presence_status' => self::STATUS_OFFLINE]);

            if (! $this->hasOpenPeriod((string) $user->id, self::STATUS_OFFLINE)) {
                $this->openPeriod((string) $user->id, self::STATUS_OFFLINE, $endedAt, [
                    'trigger_source' => 'heartbeat_timeout',
                ]);
            }

            $swept++;
        }

        $this->deviceService()->sweepStaleDevices();

        return $swept;
    }

    /**
     * Find unexplained on-shift away/offline/idle/late-login gaps today that require a reason.
     *
     * @return list<array<string, mixed>>
     */
    public function pendingAwayGapsForUser(User $user, ?Carbon $date = null): array
    {
        if (! $this->isAdminStaff($user) || $this->isImpersonating()) {
            return [];
        }
        $localTest = $this->isLocalIdleTestMode();

        if (! $localTest && $user->user_type === 'super-admin') {
            return [];
        }
        if (! Schema::hasTable('staff_presence_periods') || ! Schema::hasColumn('staff_presence_periods', 'explained_at')) {
            return [];
        }

        $day = ($date ? $date->copy() : now(EmployeeShiftService::TIMEZONE))->timezone(EmployeeShiftService::TIMEZONE);
        $shift = $this->shiftService()->resolveShiftForUser($user, $day);
        $shiftWindows = EmployeeShiftService::shiftWindows($shift);

        if ($localTest) {
            if ($shiftWindows === []) {
                $shiftWindows = [[
                    'start' => $day->copy()->startOfDay(),
                    'end' => $day->copy()->endOfDay(),
                ]];
            }
            $minSeconds = 30;
        } else {
            if (! $shift['is_scheduled'] || ! $shift['require_panel_login'] || $shiftWindows === []) {
                return [];
            }
            $settings = $this->shiftService()->settings();
            $minSeconds = max(60, ((int) $settings->away_modal_min_minutes) * 60);
        }

        $windowStart = $shiftWindows[0]['start'];
        $windowEnd = $shiftWindows[count($shiftWindows) - 1]['end'];

        $periods = StaffPresencePeriod::query()
            ->where('user_id', (string) $user->id)
            ->whereIn('status', [self::STATUS_OFFLINE, self::STATUS_IDLE])
            ->whereNotNull('ended_at')
            ->whereNull('explained_at')
            ->where('started_at', '<=', EmployeeShiftService::toDbTime($windowEnd))
            ->where('ended_at', '>=', EmployeeShiftService::toDbTime($windowStart))
            ->orderBy('started_at')
            ->get();

        $callCoverage = $this->callCoverageService();
        $callIntervals = $callCoverage->verifiedCallIntervalsForUser($user, $windowStart, $windowEnd);

        $gaps = [];

        foreach ($periods as $period) {
            if ($this->isIgnoredShortOfflinePeriod($period)) {
                continue;
            }

            $pStart = $period->started_at->copy()->timezone(EmployeeShiftService::TIMEZONE);
            $pEnd = $period->ended_at->copy()->timezone(EmployeeShiftService::TIMEZONE);

            foreach ($shiftWindows as $win) {
                $clampedStart = $pStart->copy()->max($win['start']);
                $clampedEnd = $pEnd->copy()->min($win['end']);
                $seconds = $clampedEnd->gt($clampedStart) ? (int) $clampedStart->diffInSeconds($clampedEnd) : 0;

                if ($seconds < $minSeconds) {
                    continue;
                }

                // Automatically subtract verified Superfone + Direct/WhatsApp call time from offline/idle gaps
                $coverage = $callCoverage->analyzeGapCoverage($clampedStart, $clampedEnd, $callIntervals);
                $uncoveredSeconds = (int) $coverage['uncovered_seconds'];

                if ($uncoveredSeconds < $minSeconds) {
                    continue;
                }

                $gapLabel = match (true) {
                    $period->trigger_source === 'late_login' => 'Late Login Gap',
                    $period->status === self::STATUS_IDLE => 'Idle Gap',
                    default => 'Offline Gap',
                };

                $gaps[] = [
                    'id' => (string) $period->id,
                    'status' => (string) $period->status,
                    'trigger_source' => $period->trigger_source,
                    'label' => $gapLabel,
                    'started_at' => $clampedStart->toIso8601String(),
                    'ended_at' => $clampedEnd->toIso8601String(),
                    'window_label' => $clampedStart->format('h:i A').' – '.$clampedEnd->format('h:i A'),
                    'duration_seconds' => $uncoveredSeconds,
                    'duration_label' => $this->formatDuration($uncoveredSeconds),
                    'raw_duration_seconds' => $seconds,
                    'covered_call_seconds' => (int) $coverage['covered_seconds'],
                    'covered_call_label' => $coverage['covered_seconds'] > 0
                        ? $this->formatDuration((int) $coverage['covered_seconds'])
                        : null,
                    'gap_start_input' => $clampedStart->format('Y-m-d\TH:i'),
                    'gap_duration_minutes' => (int) floor($uncoveredSeconds / 60),
                    'gap_duration_seconds' => (int) ($uncoveredSeconds % 60),
                ];
                break; // One gap entry per underlying presence period
            }
        }

        return $gaps;
    }

    /**
     * Server-authoritative 1x 2-minute snooze state for a user's pending away gaps.
     *
     * @param  list<array<string, mixed>>  $pendingGaps
     * @return array{
     *     allow_snooze: bool,
     *     can_snooze: bool,
     *     snooze_seconds: int,
     *     snooze_remaining_seconds: int,
     *     snoozed_until: ?string,
     *     snooze_used: bool
     * }
     */
    public function awaySnoozeStateForUser(User $user, array $pendingGaps, ?bool $allowSnoozeSetting = null): array
    {
        $allowSetting = $allowSnoozeSetting ?? (bool) $this->shiftService()->settings()->away_modal_allow_snooze;

        if (! $allowSetting || $pendingGaps === []) {
            return [
                'allow_snooze' => $allowSetting,
                'can_snooze' => false,
                'snooze_seconds' => self::AWAY_SNOOZE_SECONDS,
                'snooze_remaining_seconds' => 0,
                'snoozed_until' => null,
                'snooze_used' => false,
            ];
        }

        $state = Cache::get($this->awaySnoozeCacheKey($user));
        $usedGapIds = is_array($state['used_gap_ids'] ?? null)
            ? array_values(array_unique(array_map('strval', $state['used_gap_ids'])))
            : [];
        $snoozedUntilTs = (int) ($state['snoozed_until'] ?? 0);
        $nowTs = now()->timestamp;

        $currentGapIds = array_values(array_unique(array_map(fn (array $g) => (string) ($g['id'] ?? ''), $pendingGaps)));
        $unsnoozedGapIds = array_values(array_diff($currentGapIds, $usedGapIds));

        // Active snooze only suppresses the modal while no brand-new unsnoozed gap has appeared
        $remaining = ($unsnoozedGapIds === [] && $snoozedUntilTs > $nowTs)
            ? ($snoozedUntilTs - $nowTs)
            : 0;

        $canSnooze = $remaining === 0 && $unsnoozedGapIds !== [];
        $snoozeUsed = $remaining === 0 && $unsnoozedGapIds === [];

        return [
            'allow_snooze' => true,
            'can_snooze' => $canSnooze,
            'snooze_seconds' => self::AWAY_SNOOZE_SECONDS,
            'snooze_remaining_seconds' => $remaining,
            'snoozed_until' => $remaining > 0 ? Carbon::createFromTimestamp($snoozedUntilTs)->toIso8601String() : null,
            'snooze_used' => $snoozeUsed,
        ];
    }

    /**
     * Consume the single 2-minute snooze for the user's current pending away gaps.
     *
     * @return array{allowed: bool, reason?: string, message: string, state: array<string, mixed>}
     */
    public function snoozeAwayGapsForUser(User $user): array
    {
        $allowSetting = (bool) $this->shiftService()->settings()->away_modal_allow_snooze;
        $pendingGaps = $this->pendingAwayGapsForUser($user);
        $currentState = $this->awaySnoozeStateForUser($user, $pendingGaps, $allowSetting);

        if (! $allowSetting) {
            return [
                'allowed' => false,
                'reason' => 'disabled',
                'message' => 'Away popup snooze is disabled by admin settings. Please explain your away time to continue.',
                'state' => $currentState,
            ];
        }

        if ($pendingGaps === []) {
            return [
                'allowed' => false,
                'reason' => 'no_gaps',
                'message' => 'No pending away gaps to snooze.',
                'state' => $currentState,
            ];
        }

        if ($currentState['snooze_remaining_seconds'] > 0) {
            return [
                'allowed' => true,
                'message' => 'Away popup is already snoozed.',
                'state' => $currentState,
            ];
        }

        if (! $currentState['can_snooze']) {
            return [
                'allowed' => false,
                'reason' => 'already_used',
                'message' => 'You have already used your 1x 2-minute snooze for these away gaps. Please submit a reason to continue.',
                'state' => $currentState,
            ];
        }

        $cacheKey = $this->awaySnoozeCacheKey($user);
        $existing = Cache::get($cacheKey);
        $usedGapIds = is_array($existing['used_gap_ids'] ?? null)
            ? array_map('strval', $existing['used_gap_ids'])
            : [];
        $currentGapIds = array_map(fn (array $g) => (string) ($g['id'] ?? ''), $pendingGaps);
        $mergedGapIds = array_values(array_unique(array_filter(array_merge($usedGapIds, $currentGapIds))));

        $snoozedUntilTs = now()->timestamp + self::AWAY_SNOOZE_SECONDS;
        $tz = EmployeeShiftService::TIMEZONE;
        $ttlSeconds = max(3600, (int) now($tz)->diffInSeconds(now($tz)->endOfDay()->addHours(2), false));

        Cache::put($cacheKey, [
            'snoozed_until' => $snoozedUntilTs,
            'used_gap_ids' => $mergedGapIds,
        ], $ttlSeconds);

        return [
            'allowed' => true,
            'message' => 'Away time prompt snoozed for 2 minutes (1x limit).',
            'state' => $this->awaySnoozeStateForUser($user, $pendingGaps, true),
        ];
    }

    private function awaySnoozeCacheKey(User $user): string
    {
        $dayKey = now(EmployeeShiftService::TIMEZONE)->toDateString();

        return 'staff_away_snooze:'.(string) $user->id.':'.$dayKey;
    }

    /**
     * Save employee away reason explanations.
     *
     * @param  array<int, array{period_id: string, reason_category: string, reason_note?: ?string, call_proof_path?: ?string, call_proof_original_name?: ?string}>  $items
     */
    public function submitAwayExplanations(User $user, array $items): int
    {
        if (! Schema::hasTable('staff_presence_periods')) {
            return 0;
        }

        $saved = 0;
        $now = now();
        $hasCallProofCol = Schema::hasColumn('staff_presence_periods', 'call_proof_path');

        foreach ($items as $item) {
            $periodId = (string) ($item['period_id'] ?? '');
            $category = trim((string) ($item['reason_category'] ?? ''));
            $note = trim((string) ($item['reason_note'] ?? ''));
            $proofPath = isset($item['call_proof_path']) ? trim((string) $item['call_proof_path']) : '';
            $proofName = isset($item['call_proof_original_name']) ? trim((string) $item['call_proof_original_name']) : '';

            if ($periodId === '' || $category === '') {
                continue;
            }

            $period = StaffPresencePeriod::query()
                ->where('id', $periodId)
                ->where('user_id', (string) $user->id)
                ->first();

            if (! $period) {
                continue;
            }

            $update = [
                'reason_category' => Str::limit($category, 64, ''),
                'reason_note' => $note !== '' ? Str::limit($note, 500, '') : null,
                'explained_at' => $now,
                'review_status' => StaffPresencePeriod::REVIEW_PENDING,
            ];

            if ($hasCallProofCol && $proofPath !== '') {
                $update['call_proof_path'] = Str::limit($proofPath, 255, '');
                $update['call_proof_original_name'] = $proofName !== '' ? Str::limit($proofName, 255, '') : basename($proofPath);
            }

            $period->update($update);

            if ($category === 'phone_call' && $user->user_type !== 'super-admin') {
                $this->notifyManagersOfCallProofApproval($user, $period->fresh());
            }

            $this->tracker()->log(
                user: $user,
                category: StaffActivityLog::CATEGORY_PRESENCE,
                eventType: 'presence.away_explained',
                subjectType: 'presence_period',
                subjectId: (string) $period->id,
                meta: [
                    'status' => $period->status,
                    'trigger_source' => $period->trigger_source,
                    'reason_category' => $category,
                    'reason_note' => $note,
                    'has_call_proof' => $proofPath !== '',
                    'duration_seconds' => $period->durationSeconds(),
                ]
            );

            $saved++;
        }

        return $saved;
    }

    public function reviewAwayPeriod(
        StaffPresencePeriod $period,
        User $reviewer,
        string $decision,
        ?string $note = null
    ): StaffPresencePeriod {
        $status = $decision === StaffPresencePeriod::REVIEW_FLAGGED
            ? StaffPresencePeriod::REVIEW_FLAGGED
            : StaffPresencePeriod::REVIEW_APPROVED;

        $period->update([
            'review_status' => $status,
            'reviewed_by' => (string) $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note ? Str::limit(trim($note), 255, '') : null,
        ]);

        return $period->fresh();
    }

    public function resolveDisplayStatus(User $user): string
    {
        if (! $this->isRecentlyActive($user)) {
            return self::STATUS_OFFLINE;
        }

        $status = (string) ($user->staff_presence_status ?? self::STATUS_OFFLINE);

        if ($status === self::STATUS_OFFLINE) {
            return self::STATUS_ONLINE;
        }

        return in_array($status, [
            self::STATUS_IDLE,
            self::STATUS_BACKGROUND,
            self::STATUS_AWAY,
            self::STATUS_ON_BREAK,
        ], true)
            ? $status
            : self::STATUS_ONLINE;
    }

    /**
     * Live Shift Command Center dataset (powers both dashboard widget and /admin/staff-activity).
     *
     * @return array{
     *     date: string,
     *     as_of_label: string,
     *     summary: array<string, int>,
     *     rows: list<array<string, mixed>>
     * }
     */
    public function listLiveShiftCommandCenter(?Carbon $date = null): array
    {
        $tz = EmployeeShiftService::TIMEZONE;
        $now = now($tz);
        $day = ($date ? $date->copy() : $now->copy())->timezone($tz);
        $isToday = $day->isToday();
        $dayStart = $day->copy()->startOfDay();
        $dayEnd = $isToday ? $now->copy() : $day->copy()->endOfDay();

        $users = User::query()
            ->ofType(ADMIN_USER_TYPES)
            ->where('is_active', 1)
            ->select(['id', 'first_name', 'last_name', 'email', 'phone', 'profile_image', 'user_type', 'staff_presence_status', 'last_seen_at', 'last_visited_page'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $shiftService = $this->shiftService();
        $profiles = $shiftService->profilesForUsers($users);
        $userIds = $users->pluck('id')->map(fn ($id) => (string) $id)->all();

        $dayStartDb = EmployeeShiftService::toDbTime($dayStart);
        $dayEndDb = EmployeeShiftService::toDbTime($dayEnd);

        $periodsByUser = StaffPresencePeriod::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '<=', $dayEndDb)
            ->where(function ($q) use ($dayStartDb) {
                $q->where('ended_at', '>=', $dayStartDb)->orWhereNull('ended_at');
            })
            ->orderBy('started_at')
            ->get()
            ->groupBy(fn (StaffPresencePeriod $p) => (string) $p->user_id);

        // Today's calls + audits per employee
        $callsByUser = collect();
        if (Schema::hasTable('superfone_calls')) {
            $callQuery = SuperfoneCall::query()
                ->whereIn('employee_user_id', $userIds)
                ->where('outcome', 'answered')
                ->whereBetween('started_at', [$dayStartDb, $dayEndDb]);
            if (Schema::hasTable('superfone_call_panel_audits')) {
                $callQuery->with('panelAudit');
            }
            $callsByUser = $callQuery->get()->groupBy(fn (SuperfoneCall $c) => (string) $c->employee_user_id);
        }

        // Latest shift alert sent today per employee
        $alertsByUser = collect();
        if (Schema::hasTable('staff_shift_alerts')) {
            $alertsByUser = StaffShiftAlert::query()
                ->whereIn('user_id', $userIds)
                ->whereDate('shift_date', $day->toDateString())
                ->orderByDesc('sent_at')
                ->get()
                ->groupBy(fn (StaffShiftAlert $a) => (string) $a->user_id);
        }

        $summary = [
            'missing_on_shift' => 0,
            'active_on_shift' => 0,
            'idle_or_bg_on_shift' => 0,
            'on_break' => 0,
            'working_off_shift' => 0,
            'off_or_leave' => 0,
            'pending_away_reviews' => 0,
            'low_engagement' => 0,
            'mobile_on_shift' => 0,
            'total' => $users->count(),
        ];

        $rows = [];
        $avatarColors = ['#43466e', '#059669', '#d97706', '#6d5dfc', '#0284c7', '#be123c', '#0f766e'];
        $verifiedCallsByUser = $this->callCoverageService()->verifiedCallIntervalsForUsers($users, $dayStart, $dayEnd);
        $activeDevicesByUser = $isToday
            ? $this->deviceService()->activeDevicesSummaryForUsers($userIds, $now)
            : [];

        $shiftsByUser = [];
        foreach ($users as $u) {
            $uId = (string) $u->id;
            $shiftsByUser[$uId] = $shiftService->resolveShiftForUser($u, $day, $profiles->get($uId));
        }

        $engagementByUser = $this->engagementService()->analyzeDayForUsers(
            $users,
            $dayStart,
            $dayEnd,
            $shiftsByUser,
            $verifiedCallsByUser
        );

        foreach ($users as $idx => $user) {
            $uid = (string) $user->id;
            $shift = $shiftsByUser[$uid];
            $userPeriods = $periodsByUser->get($uid, collect());

            $displayStatus = $isToday ? $this->resolveDisplayStatus($user) : self::STATUS_OFFLINE;
            $shiftWindows = EmployeeShiftService::shiftWindows($shift);
            $activeWindow = $isToday ? EmployeeShiftService::activeWindowAt($shift, $now) : null;
            $nextWindow = $isToday ? EmployeeShiftService::nextWindowAfter($shift, $now) : null;
            $isOnShiftNow = $activeWindow !== null;
            $isBetweenSplitShifts = $isToday && ! $isOnShiftNow && $nextWindow !== null && $shift['shift_start'] && $now->gt($shift['shift_start']);

            // Compute on-shift and off-shift intervals (verified Superfone + Direct/WhatsApp call time counts as Active)
            $intervals = $this->collectDayPresenceIntervals($user, $userPeriods, $dayStart, $dayEnd, ! $isToday);
            $intervals = $this->overlayVerifiedCallsOnIntervals($intervals, $verifiedCallsByUser[$uid] ?? [], $dayStart, $dayEnd);

            $onShiftActiveSec = 0;
            $onShiftBackgroundSec = 0;
            $onShiftAwaySec = 0;
            $onShiftOfflineSec = 0;
            $onShiftBreakSec = 0;
            $offShiftWorkSec = 0;

            if ($shift['is_scheduled'] && $shiftWindows !== []) {
                foreach ($shiftWindows as $win) {
                    $shiftClipEnd = $win['end']->copy()->min($dayEnd);
                    if ($shiftClipEnd->gt($win['start'])) {
                        $onShiftTotals = $this->partitionDayByPresenceStatus($intervals, $win['start'], $shiftClipEnd);
                        // Background tab time is tracked separately and NOT counted as Active On-Shift
                        $onShiftActiveSec += (int) ($onShiftTotals[self::STATUS_ONLINE] ?? 0);
                        $onShiftBackgroundSec += (int) ($onShiftTotals[self::STATUS_BACKGROUND] ?? 0);
                        $onShiftBreakSec += (int) ($onShiftTotals[self::STATUS_ON_BREAK] ?? 0) + (int) ($onShiftTotals[self::STATUS_AWAY] ?? 0);
                        $onShiftOfflineSec += (int) ($onShiftTotals[self::STATUS_OFFLINE] ?? 0);
                        $onShiftAwaySec += (int) ($onShiftTotals[self::STATUS_IDLE] ?? 0) + (int) ($onShiftTotals[self::STATUS_OFFLINE] ?? 0);
                    }
                }

                // Off-shift active work (before Shift 1, between split shifts, after last Shift)
                foreach (EmployeeShiftService::offShiftIntervalsForDay($shift, $dayStart, $dayEnd) as $offRange) {
                    $offTotals = $this->partitionDayByPresenceStatus($intervals, $offRange['start'], $offRange['end']);
                    $offShiftWorkSec += (int) ($offTotals[self::STATUS_ONLINE] ?? 0);
                }
            } else {
                $fullTotals = $this->partitionDayByPresenceStatus($intervals, $dayStart, $dayEnd);
                $offShiftWorkSec = (int) ($fullTotals[self::STATUS_ONLINE] ?? 0);
            }

            // First login of the day (first non-offline period started today)
            $firstOnlinePeriod = $userPeriods
                ->filter(fn (StaffPresencePeriod $p) => $p->status !== self::STATUS_OFFLINE && $p->started_at->gte($dayStart))
                ->sortBy('started_at')
                ->first();
            $firstLoginAt = $firstOnlinePeriod?->started_at?->copy()->timezone($tz);

            $lateMinutes = null;
            $loginBadge = null;
            $loginTone = 'slate';
            if ($shift['is_scheduled'] && $shift['shift_start']) {
                if ($firstLoginAt) {
                    $diffMin = (int) $shift['shift_start']->diffInMinutes($firstLoginAt, false);
                    if ($diffMin > $shift['grace_minutes']) {
                        $lateMinutes = $diffMin;
                        $loginBadge = '+'.$diffMin.'m late';
                        $loginTone = 'warn';
                    } elseif ($diffMin < -10) {
                        $loginBadge = 'early';
                        $loginTone = 'ai';
                    } else {
                        $loginBadge = 'On time';
                        $loginTone = 'ok';
                    }
                } elseif ($isToday && $now->gt($shift['shift_start'])) {
                    $lateMinutes = (int) $shift['shift_start']->diffInMinutes($now);
                    $loginBadge = 'Not logged in (+'.$lateMinutes.'m)';
                    $loginTone = 'bad';
                }
            }

            // Determine row group & alert state
            $isMissingOnShift = $isOnShiftNow && $shift['require_panel_login'] && $displayStatus === self::STATUS_OFFLINE;
            $isWorkingOffShift = $isToday && ! $isOnShiftNow && in_array($displayStatus, [self::STATUS_ONLINE, self::STATUS_BACKGROUND, self::STATUS_IDLE], true);

            if ($isMissingOnShift) {
                $summary['missing_on_shift']++;
                $sortPriority = 0;
            } elseif ($isOnShiftNow && in_array($displayStatus, [self::STATUS_IDLE, self::STATUS_BACKGROUND], true)) {
                $summary['idle_or_bg_on_shift']++;
                $sortPriority = 1;
            } elseif ($isOnShiftNow && $displayStatus === self::STATUS_ONLINE) {
                $summary['active_on_shift']++;
                $sortPriority = 2;
            } elseif ($isOnShiftNow && in_array($displayStatus, [self::STATUS_ON_BREAK, self::STATUS_AWAY], true)) {
                $summary['on_break']++;
                $sortPriority = 3;
            } elseif ($isWorkingOffShift) {
                $summary['working_off_shift']++;
                $sortPriority = 4;
            } else {
                $summary['off_or_leave']++;
                $sortPriority = 5;
            }

            // Pending away reviews count for this user today
            $pendingReviews = $userPeriods->where('review_status', StaffPresencePeriod::REVIEW_PENDING)->count();
            $summary['pending_away_reviews'] += $pendingReviews;

            // Call audit summary
            $empCalls = $callsByUser->get($uid, collect());
            $totalCalls = $empCalls->count();
            $checkedLiveCalls = $empCalls->filter(fn (SuperfoneCall $c) => $c->panelAudit?->isCheckedLive())->count();
            $offlineCalls = $empCalls->filter(fn (SuperfoneCall $c) => $c->panelAudit?->audit_status === SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL)->count();

            $latestAlert = $alertsByUser->get($uid, collect())->first();
            $alertNote = $latestAlert
                ? match ($latestAlert->alert_type) {
                    StaffShiftAlert::TYPE_LATE_NUDGE => 'Nudge sent '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                    StaffShiftAlert::TYPE_LATE_ESCALATE => 'Escalated '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                    StaffShiftAlert::TYPE_OFFLINE_CALL => 'Offline call flagged '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                    StaffShiftAlert::TYPE_MOBILE_SHIFT => 'Phone-shift alerted '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                    StaffShiftAlert::TYPE_BREAK_OVERDUE_NUDGE => 'Break overdue nudge '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                    StaffShiftAlert::TYPE_BREAK_OVERDUE_ESCALATE => 'Break overdue escalated '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                    StaffShiftAlert::TYPE_BACKGROUND_TAB => 'Background tab flagged '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                    default => 'Alerted '.$latestAlert->sent_at->timezone($tz)->format('h:i A'),
                }
                : null;

            $name = trim($user->first_name.' '.$user->last_name) ?: ($user->email ?? 'Staff');
            $initials = collect(explode(' ', $name))->filter()->take(2)->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))->implode('') ?: 'ST';

            // Current status duration (e.g., Idle 12m)
            $openPeriod = $userPeriods->firstWhere('ended_at', null);
            $currentStateMinutes = ($isToday && $openPeriod && $openPeriod->status === $displayStatus)
                ? (int) $openPeriod->started_at->diffInMinutes($now)
                : 0;

            $eng = $engagementByUser[$uid] ?? [];
            $hasEngagementAnomaly = (bool) ($eng['has_anomaly'] ?? false);
            if ($hasEngagementAnomaly) {
                $summary['low_engagement']++;
            }

            $devSummary = $activeDevicesByUser[$uid] ?? [
                'active_count' => 0,
                'desktop_count' => 0,
                'mobile_count' => 0,
                'has_desktop' => false,
                'has_mobile' => false,
                'is_mobile_only' => false,
                'has_spoof' => false,
                'primary_type' => null,
                'summary_label' => 'Offline',
                'tooltip' => '',
                'devices' => [],
            ];
            $isMobileOnlyNow = $isToday && $displayStatus !== self::STATUS_OFFLINE && (bool) ($devSummary['is_mobile_only'] ?? false);
            if ($isOnShiftNow && $isMobileOnlyNow) {
                $summary['mobile_on_shift']++;
            }

            // Compute Laptop vs. Phone logged-in durations (primary: exact per-device buckets; fallback: presence periods)
            $desktopSeconds = (int) ($eng['desktop_seconds'] ?? 0);
            $mobileSeconds = (int) ($eng['mobile_seconds'] ?? 0);
            $onShiftDesktopSeconds = (int) ($eng['on_shift_desktop_seconds'] ?? 0);
            $onShiftMobileSeconds = (int) ($eng['on_shift_mobile_seconds'] ?? 0);
            if ($desktopSeconds === 0 && $mobileSeconds === 0) {
                $fallbackDev = $this->computeDeviceSplitFromPeriods($user, $userPeriods, $dayStart, $dayEnd, ! $isToday);
                $desktopSeconds = $fallbackDev['desktop'];
                $mobileSeconds = $fallbackDev['mobile'];
            }

            $maxBreakMinutes = $shift['is_scheduled'] ? max(0, (int) ($shift['max_break_minutes'] ?? 45)) : 0;
            $breakOverSec = ($shift['is_scheduled'] && $maxBreakMinutes > 0)
                ? max(0, $onShiftBreakSec - ($maxBreakMinutes * 60))
                : 0;

            $rows[] = [
                'id' => $uid,
                'name' => $name,
                'initials' => $initials,
                'avatar_color' => $isMissingOnShift ? '#dc2626' : $avatarColors[$idx % count($avatarColors)],
                'profile_image' => $user->profile_image_full_path,
                'email' => $user->email,
                'user_type' => $user->user_type,
                'subtitle' => implode(' · ', array_filter([
                    $shift['work_location'] ?: null,
                    $shift['department'] ?: ($user->user_type === 'super-admin' ? 'Admin' : 'Staff'),
                ])),
                'shift_label' => ! empty($shift['is_split_shift']) ? ($shift['human_window_label'] ?? $shift['window_label']) : $shift['window_label'],
                'shift_human_label' => $shift['human_window_label'] ?? $shift['window_label'],
                'is_split_shift' => (bool) ($shift['is_split_shift'] ?? false),
                'active_window_label' => $activeWindow['human_label'] ?? null,
                'next_window_label' => $nextWindow['human_label'] ?? null,
                'is_between_split_shifts' => $isBetweenSplitShifts,
                'is_scheduled' => $shift['is_scheduled'],
                'is_on_shift_now' => $isOnShiftNow,
                'is_off_shift' => ! $isOnShiftNow,
                'is_missing_on_shift' => $isMissingOnShift,
                'is_working_off_shift' => $isWorkingOffShift,
                'require_panel_login' => $shift['require_panel_login'],
                'presence_status' => $displayStatus,
                'presence_label' => $this->contextualStatusLabel($user, $displayStatus),
                'current_state_minutes' => $currentStateMinutes,
                'last_visited_page' => $user->last_visited_page,
                'last_visited_page_label' => $this->formatLastVisitedPage($user->last_visited_page),
                'last_seen_at' => $user->last_seen_at?->toIso8601String(),
                'first_login_label' => $firstLoginAt ? $firstLoginAt->format('h:i A') : null,
                'login_badge' => $loginBadge,
                'login_tone' => $loginTone,
                'late_minutes' => $lateMinutes,
                'alert_note' => $alertNote,
                'on_shift_active_seconds' => $onShiftActiveSec,
                'on_shift_active_label' => $onShiftActiveSec > 0 ? $this->formatDuration($onShiftActiveSec) : '0m',
                'on_shift_background_seconds' => $onShiftBackgroundSec,
                'on_shift_background_label' => $onShiftBackgroundSec > 0 ? $this->formatDuration($onShiftBackgroundSec) : '0m',
                'on_shift_away_seconds' => $onShiftAwaySec,
                'on_shift_away_label' => $onShiftAwaySec > 0 ? $this->formatDuration($onShiftAwaySec) : '0m',
                'on_shift_break_seconds' => $onShiftBreakSec,
                'on_shift_break_label' => $onShiftBreakSec > 0 ? $this->formatDuration($onShiftBreakSec) : '0m',
                'max_break_minutes' => $maxBreakMinutes,
                'break_over_seconds' => $breakOverSec,
                'break_over_label' => $breakOverSec > 0 ? $this->formatDuration($breakOverSec) : null,
                'is_break_over_budget' => $breakOverSec > 0,
                'off_shift_work_seconds' => $offShiftWorkSec,
                'off_shift_work_label' => $offShiftWorkSec > 0 ? $this->formatDuration($offShiftWorkSec) : '0m',
                'active_devices_count' => (int) ($devSummary['active_count'] ?? 0),
                'active_desktop_count' => (int) ($devSummary['desktop_count'] ?? 0),
                'active_mobile_count' => (int) ($devSummary['mobile_count'] ?? 0),
                'active_devices_label' => (string) ($devSummary['summary_label'] ?? 'Offline'),
                'active_devices_tooltip' => (string) ($devSummary['tooltip'] ?? ''),
                'active_devices' => $devSummary['devices'] ?? [],
                'is_mobile_only_now' => $isMobileOnlyNow,
                'has_desktop_mode_spoof' => (bool) ($devSummary['has_spoof'] ?? false) || ((int) ($eng['desktop_mode_spoof_hits'] ?? 0) > 0),
                'desktop_seconds' => $desktopSeconds,
                'desktop_label' => $desktopSeconds > 0 ? $this->formatDuration($desktopSeconds) : '0m',
                'mobile_seconds' => $mobileSeconds,
                'mobile_label' => $mobileSeconds > 0 ? $this->formatDuration($mobileSeconds) : '0m',
                'on_shift_desktop_seconds' => $onShiftDesktopSeconds,
                'on_shift_desktop_label' => $onShiftDesktopSeconds > 0 ? $this->formatDuration($onShiftDesktopSeconds) : '0m',
                'on_shift_mobile_seconds' => $onShiftMobileSeconds,
                'on_shift_mobile_label' => $onShiftMobileSeconds > 0 ? $this->formatDuration($onShiftMobileSeconds) : '0m',
                'engagement_score' => $eng['engagement_score'] ?? null,
                'engagement_tone' => $eng['engagement_tone'] ?? 'slate',
                'work_actions' => (int) ($eng['work_actions'] ?? 0),
                'actions_per_hour' => $eng['actions_per_hour'] ?? null,
                'ghost_online_seconds' => (int) ($eng['ghost_online_seconds'] ?? 0),
                'ghost_online_label' => (string) ($eng['ghost_online_label'] ?? '0m'),
                'has_engagement_anomaly' => $hasEngagementAnomaly,
                'primary_pattern' => $eng['primary_pattern'] ?? null,
                'engagement_patterns' => $eng['patterns'] ?? [],
                'total_calls' => $totalCalls,
                'checked_live_calls' => $checkedLiveCalls,
                'offline_calls' => $offlineCalls,
                'pending_away_reviews' => $pendingReviews,
                'sort_priority' => $sortPriority,
                'timeline_url' => route('admin.staff-activity.timeline', ['user' => $uid, 'date' => $day->toDateString()]),
            ];
        }

        usort($rows, fn (array $a, array $b) => [$a['sort_priority'], $a['name']] <=> [$b['sort_priority'], $b['name']]);

        return [
            'date' => $day->toDateString(),
            'as_of_label' => $isToday ? $now->format('h:i A').' IST' : $day->format('d M Y'),
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    public function listStaffPresence(?string $excludeUserId = null): Collection
    {
        $users = User::query()
            ->ofType(ADMIN_USER_TYPES)
            ->where('is_active', 1)
            ->when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->select(['id', 'first_name', 'last_name', 'email', 'phone', 'profile_image', 'user_type', 'staff_presence_status', 'last_seen_at', 'last_visited_page'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $statsByUser = $this->computeTodayPresenceStatsForUsers($users);

        return $users->map(function (User $user) use ($statsByUser) {
            return $this->formatStaffMember($user, $statsByUser[$user->id] ?? null);
        });
    }

    public function formatStaffMember(User $user, ?array $todayStats = null): array
    {
        $displayStatus = $this->resolveDisplayStatus($user);
        $todayStats ??= $this->computeTodayPresenceStats($user);

        return [
            'id' => $user->id,
            'name' => trim($user->first_name.' '.$user->last_name) ?: ($user->email ?? 'Staff'),
            'email' => $user->email,
            'phone' => $user->phone,
            'user_type' => $user->user_type,
            'profile_image' => $user->profile_image_full_path,
            'presence_status' => $displayStatus,
            'presence_label' => $this->contextualStatusLabel($user, $displayStatus),
            'last_seen_at' => $user->last_seen_at?->toIso8601String(),
            'last_visited_page' => $user->last_visited_page,
            'last_visited_page_label' => $this->formatLastVisitedPage($user->last_visited_page),
            'is_current_user' => auth()->id() === $user->id,
            'last_offline_period_today' => $todayStats['last_offline_period_today'],
            'last_offline_period_today_seconds' => $todayStats['last_offline_period_today_seconds'],
            'total_offline_today' => $todayStats['total_offline_today'],
            'total_offline_today_seconds' => $todayStats['total_offline_today_seconds'],
            'last_away_period_today' => $todayStats['last_away_period_today'],
            'last_away_period_today_seconds' => $todayStats['last_away_period_today_seconds'],
            'total_away_today' => $todayStats['total_away_today'],
            'total_away_today_seconds' => $todayStats['total_away_today_seconds'],
            'last_break_period_today' => $todayStats['last_break_period_today'],
            'last_break_period_today_seconds' => $todayStats['last_break_period_today_seconds'],
            'total_break_today' => $todayStats['total_break_today'],
            'total_break_today_seconds' => $todayStats['total_break_today_seconds'],
            'total_online_today' => $todayStats['total_online_today'],
            'total_online_today_seconds' => $todayStats['total_online_today_seconds'],
        ];
    }

    /**
     * @return array<int, array{value: string, label: string, is_today: bool}>
     */
    public function listAvailableHistoryDates(): array
    {
        $periods = StaffPresencePeriod::query()->get(['started_at', 'ended_at']);

        if ($periods->isEmpty()) {
            return [];
        }

        $dates = collect();

        foreach ($periods as $period) {
            $cursor = $period->started_at->copy()->startOfDay();
            $endDay = ($period->ended_at ?? now())->copy()->startOfDay();

            while ($cursor->lte($endDay)) {
                $dates->push($cursor->toDateString());
                $cursor->addDay();
            }
        }

        return $dates->unique()->sortDesc()->values()->map(function (string $date) {
            $carbon = Carbon::parse($date);

            return [
                'value' => $date,
                'label' => $carbon->format('M j, Y'),
                'is_today' => $carbon->isToday(),
            ];
        })->all();
    }

    public function listStaffPresenceHistory(string $date): Collection
    {
        $dayStart = Carbon::parse($date)->startOfDay();
        $isToday = $dayStart->isToday();
        $dayEnd = $isToday ? now() : $dayStart->copy()->endOfDay();

        $users = User::query()
            ->ofType(ADMIN_USER_TYPES)
            ->where('is_active', 1)
            ->select(['id', 'first_name', 'last_name', 'email', 'profile_image', 'user_type', 'staff_presence_status', 'last_seen_at'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $statsByUser = $this->computePresenceStatsForUsers($users, $dayStart, $dayEnd, ! $isToday);

        return $users->map(function (User $user) use ($statsByUser) {
            $stats = $statsByUser[$user->id] ?? [];

            return [
                'id' => $user->id,
                'name' => trim($user->first_name.' '.$user->last_name) ?: ($user->email ?? 'Staff'),
                'email' => $user->email,
                'user_type' => $user->user_type,
                'profile_image' => $user->profile_image_full_path,
                'last_offline_period' => $stats['last_offline_period_today'] ?? '—',
                'total_offline' => $stats['total_offline_today'] ?? '—',
                'last_away_period' => $stats['last_away_period_today'] ?? '—',
                'total_away' => $stats['total_away_today'] ?? '—',
                'last_break_period' => $stats['last_break_period_today'] ?? '—',
                'total_break' => $stats['total_break_today'] ?? '—',
                'total_online' => $stats['total_online_today'] ?? '—',
            ];
        });
    }

    /**
     * @param  Collection<int, User>  $users
     * @return array<string, array<string, mixed>>
     */
    public function computeTodayPresenceStatsForUsers(Collection $users): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        return $this->computePresenceStatsForUsers($users, Carbon::today(), now(), false);
    }

    /**
     * @param  Collection<int, User>  $users
     * @return array<string, array<string, mixed>>
     */
    public function computePresenceStatsForUsers(
        Collection $users,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $isHistorical
    ): array {
        if ($users->isEmpty()) {
            return [];
        }

        $userIds = $users->pluck('id')->all();

        $periods = StaffPresencePeriod::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('status', self::PERIOD_STATUSES)
            ->where('started_at', '<=', $dayEnd)
            ->where(function ($query) use ($dayStart) {
                $query->where('ended_at', '>=', $dayStart)
                    ->orWhereNull('ended_at');
            })
            ->orderBy('started_at')
            ->get()
            ->groupBy('user_id');

        $stats = [];

        foreach ($users as $user) {
            $stats[$user->id] = $this->buildDayPresenceStats(
                $user,
                $periods->get($user->id, collect()),
                $dayStart,
                $dayEnd,
                $isHistorical
            );
        }

        return $stats;
    }

    /**
     * @return array<string, mixed>
     */
    public function computeTodayPresenceStats(User $user): array
    {
        return $this->buildDayPresenceStats(
            $user,
            StaffPresencePeriod::query()
                ->where('user_id', $user->id)
                ->whereIn('status', self::PERIOD_STATUSES)
                ->where('started_at', '<=', now())
                ->where(function ($query) {
                    $query->where('started_at', '>=', Carbon::today())
                        ->orWhere('ended_at', '>=', Carbon::today())
                        ->orWhereNull('ended_at');
                })
                ->orderBy('started_at')
                ->get(),
            Carbon::today(),
            now(),
            false
        );
    }

    public function formatLastVisitedPage(?string $page): string
    {
        if ($page === null || trim($page) === '') {
            return '—';
        }

        $page = trim($page);

        if (str_starts_with($page, '/')) {
            $segments = array_values(array_filter(explode('/', trim($page, '/'))));

            if ($segments === []) {
                return translate('Dashboard');
            }

            if (($segments[0] ?? '') === 'admin') {
                array_shift($segments);
            }

            if ($segments === []) {
                return translate('Dashboard');
            }

            $label = str_replace(['-', '_'], ' ', (string) end($segments));

            return ucwords($label);
        }

        return Str::limit($page, 60);
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_ONLINE => translate('Online'),
            self::STATUS_IDLE => 'Idle',
            self::STATUS_BACKGROUND => 'Background',
            self::STATUS_AWAY => translate('Busy'),
            self::STATUS_ON_BREAK => translate('On_Break'),
            default => translate('Offline'),
        };
    }

    public function isOffShiftNow(?User $user, ?CarbonInterface $at = null): bool
    {
        if (! $user) {
            return false;
        }

        return ! $this->shiftService()->isOnShiftAt($user, $at);
    }

    /**
     * Live label shown in the header and shift board.
     * Off-shift work is never labeled Offline.
     */
    public function contextualStatusLabel(?User $user, string $status, ?CarbonInterface $at = null): string
    {
        if (! $this->isOffShiftNow($user, $at)) {
            return $this->statusLabel($status);
        }

        return match ($status) {
            self::STATUS_ONLINE => 'Working Off-Shift',
            self::STATUS_IDLE => 'Idle · Off-Shift',
            self::STATUS_BACKGROUND => 'Background · Off-Shift',
            self::STATUS_OFFLINE => 'Off Shift',
            default => $this->statusLabel($status),
        };
    }

    public function contextualPillClass(?User $user, string $status, ?CarbonInterface $at = null): string
    {
        if ($this->isOffShiftNow($user, $at)) {
            if (in_array($status, [self::STATUS_ONLINE, self::STATUS_IDLE, self::STATUS_BACKGROUND], true)) {
                return 'staff-header-status-pill--offshift';
            }
            if ($status === self::STATUS_OFFLINE) {
                return 'staff-header-status-pill--offshift-away';
            }
        }

        return $this->statusPillClass($status);
    }

    public function statusBadgeClass(string $status): string
    {
        return match ($status) {
            self::STATUS_ONLINE => 'staff-presence-badge--online',
            self::STATUS_IDLE => 'staff-presence-badge--busy',
            self::STATUS_BACKGROUND => 'staff-presence-badge--break',
            self::STATUS_AWAY => 'staff-presence-badge--busy',
            self::STATUS_ON_BREAK => 'staff-presence-badge--break',
            default => 'staff-presence-badge--offline',
        };
    }

    public function statusPillClass(string $status): string
    {
        return match ($status) {
            self::STATUS_ONLINE => 'staff-header-status-pill--online',
            self::STATUS_IDLE => 'staff-header-status-pill--idle',
            self::STATUS_BACKGROUND => 'staff-header-status-pill--background',
            self::STATUS_AWAY => 'staff-header-status-pill--busy',
            self::STATUS_ON_BREAK => 'staff-header-status-pill--break',
            default => 'staff-header-status-pill--offline',
        };
    }

    public function statusDotClass(string $status): string
    {
        return match ($status) {
            self::STATUS_ONLINE => 'bg-success',
            self::STATUS_IDLE => 'bg-warning',
            self::STATUS_BACKGROUND => 'bg-info',
            self::STATUS_AWAY => 'bg-warning',
            self::STATUS_ON_BREAK => 'bg-info',
            default => 'bg-secondary',
        };
    }

    public function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;

        if ($hours > 0) {
            return $hours.'h '.$minutes.'m';
        }

        if ($minutes > 0) {
            return $minutes.'m';
        }

        return $remainingSeconds.'s';
    }

    public function formatTimer(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;

        return sprintf('%dh %dm %ds', $hours, $minutes, $remainingSeconds);
    }

    public function formatTimerHtml(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;

        return sprintf(
            '<span class="staff-timer-part staff-timer-part--h">%dh</span> <span class="staff-timer-part staff-timer-part--m">%dm</span> <span class="staff-timer-part staff-timer-part--s">%ds</span>',
            $hours,
            $minutes,
            $remainingSeconds
        );
    }

    /**
     * Live presence timer snapshot for the current logged-in staff user's top bar.
     *
     * @return array{
     *     presence_status: string,
     *     presence_label: string,
     *     period_started_at: string,
     *     period_elapsed_seconds: int,
     *     expected_minutes: ?int,
     *     reason_label: ?string,
     *     idle_cutoff_seconds: int,
     *     today_totals: array{
     *         online: int,
     *         idle: int,
     *         on_break: int,
     *         away: int,
     *         background: int,
     *         offline: int
     *     }
     * }
     */
    public function currentUserPresenceTimerData(?User $user): array
    {
        $tz = EmployeeShiftService::TIMEZONE;
        $now = now($tz);
        $settings = $this->shiftService()->settings();
        $idleCutoffSeconds = $this->isLocalIdleTestMode()
            ? 30
            : max(60, ((int) $settings->idle_cutoff_minutes) * 60);

        $emptyTotals = [
            self::STATUS_ONLINE => 0,
            self::STATUS_IDLE => 0,
            self::STATUS_ON_BREAK => 0,
            self::STATUS_AWAY => 0,
            self::STATUS_BACKGROUND => 0,
            self::STATUS_OFFLINE => 0,
        ];

        if (! $user || ! Schema::hasTable('staff_presence_periods')) {
            return [
                'presence_status' => self::STATUS_OFFLINE,
                'presence_label' => $this->contextualStatusLabel($user, self::STATUS_OFFLINE),
                'is_off_shift' => $this->isOffShiftNow($user),
                'period_started_at' => $now->toIso8601String(),
                'period_elapsed_seconds' => 0,
                'expected_minutes' => null,
                'reason_label' => null,
                'idle_cutoff_seconds' => $idleCutoffSeconds,
                'today_totals' => $emptyTotals,
            ];
        }

        $displayStatus = $this->resolveDisplayStatus($user);
        $dayStart = $now->copy()->startOfDay();
        $dayStartDb = EmployeeShiftService::toDbTime($dayStart);
        $nowDb = EmployeeShiftService::toDbTime($now);

        $periods = StaffPresencePeriod::query()
            ->where('user_id', (string) $user->id)
            ->where('started_at', '<=', $nowDb)
            ->where(function ($q) use ($dayStartDb) {
                $q->where('ended_at', '>=', $dayStartDb)->orWhereNull('ended_at');
            })
            ->orderBy('started_at')
            ->get();

        $shift = $this->shiftService()->resolveShiftForUser($user, $now);

        $openPeriod = $periods
            ->whereNull('ended_at')
            ->where('status', $displayStatus)
            ->sortByDesc('started_at')
            ->first();

        $effectiveStart = null;
        if ($openPeriod && $openPeriod->started_at) {
            $effectiveStart = $openPeriod->started_at->copy()->timezone($tz);

            // Merge contiguous same-status periods (e.g. desktop <-> mobile split on resize/device switch)
            // and skip 0-second race-condition blips so the live timer never falsely restarts at 00:00.
            $priorPeriods = $periods
                ->filter(fn (StaffPresencePeriod $p) => (string) $p->id !== (string) $openPeriod->id && $p->started_at && $p->started_at->lte($openPeriod->started_at))
                ->sortByDesc('started_at')
                ->values();

            foreach ($priorPeriods as $prev) {
                $prevStart = $prev->started_at->copy()->timezone($tz);
                $prevEnd = $prev->ended_at ? $prev->ended_at->copy()->timezone($tz) : $effectiveStart;
                $prevDuration = max(0, (int) $prevStart->diffInSeconds($prevEnd, false));

                if ($prev->status === $displayStatus) {
                    if ($prevEnd->diffInSeconds($effectiveStart, false) <= 2 && $prevStart->lt($effectiveStart)) {
                        $effectiveStart = $prevStart;
                        continue;
                    }
                    break;
                }

                if ($prevDuration === 0 && abs($prevEnd->diffInSeconds($effectiveStart, false)) <= 1) {
                    continue;
                }

                break;
            }

            if ($displayStatus === self::STATUS_OFFLINE && $effectiveStart->lt($dayStart)) {
                $clipFloor = ($shift['is_scheduled'] && $shift['shift_start'] && $now->gte($shift['shift_start']))
                    ? $shift['shift_start']->copy()
                    : $dayStart->copy();
                $effectiveStart = $effectiveStart->max($clipFloor);
            }
        } elseif ($displayStatus === self::STATUS_OFFLINE) {
            $inactiveAt = $this->inactiveSince($user);
            if ($inactiveAt) {
                $effectiveStart = $inactiveAt->copy()->timezone($tz);
                if ($effectiveStart->lt($dayStart)) {
                    $clipFloor = ($shift['is_scheduled'] && $shift['shift_start'] && $now->gte($shift['shift_start']))
                        ? $shift['shift_start']->copy()
                        : $dayStart->copy();
                    $effectiveStart = $effectiveStart->max($clipFloor);
                }
            }
        }

        if (! $effectiveStart || $effectiveStart->gt($now)) {
            $effectiveStart = $now->copy();
        }

        $periodElapsedSeconds = max(0, (int) $effectiveStart->diffInSeconds($now, false));

        $intervals = $this->collectDayPresenceIntervals($user, $periods, $dayStart, $now, false);
        $fullDayTotals = $this->partitionDayByPresenceStatus($intervals, $dayStart, $now);

        $offlineTodaySeconds = 0;
        $shiftWindows = EmployeeShiftService::shiftWindows($shift);
        if ($shift['is_scheduled'] && $shiftWindows !== []) {
            foreach ($shiftWindows as $win) {
                if ($now->gt($win['start'])) {
                    $shiftClipEnd = $win['end']->copy()->min($now);
                    if ($shiftClipEnd->gt($win['start'])) {
                        $onShiftTotals = $this->partitionDayByPresenceStatus($intervals, $win['start'], $shiftClipEnd);
                        $offlineTodaySeconds += (int) ($onShiftTotals[self::STATUS_OFFLINE] ?? 0);
                    }
                }
            }
        } else {
            $firstActivePeriod = $periods
                ->filter(fn (StaffPresencePeriod $p) => $p->status !== self::STATUS_OFFLINE)
                ->sortBy('started_at')
                ->first();
            if ($firstActivePeriod && $firstActivePeriod->started_at) {
                $activeFloor = $firstActivePeriod->started_at->copy()->timezone($tz)->max($dayStart);
                if ($now->gt($activeFloor)) {
                    $sinceFirstLoginTotals = $this->partitionDayByPresenceStatus($intervals, $activeFloor, $now);
                    $offlineTodaySeconds = (int) ($sinceFirstLoginTotals[self::STATUS_OFFLINE] ?? 0);
                }
            }
        }

        $reasonLabel = $openPeriod ? trim($openPeriod->reasonLabel()) : '';

        return [
            'presence_status' => $displayStatus,
            'presence_label' => $this->contextualStatusLabel($user, $displayStatus),
            'is_off_shift' => $this->isOffShiftNow($user),
            'period_started_at' => $effectiveStart->toIso8601String(),
            'period_elapsed_seconds' => $periodElapsedSeconds,
            'expected_minutes' => $openPeriod?->expected_minutes ? (int) $openPeriod->expected_minutes : null,
            'reason_label' => $reasonLabel !== '' ? $reasonLabel : null,
            'idle_cutoff_seconds' => $idleCutoffSeconds,
            'today_totals' => [
                self::STATUS_ONLINE => (int) ($fullDayTotals[self::STATUS_ONLINE] ?? 0),
                self::STATUS_IDLE => (int) ($fullDayTotals[self::STATUS_IDLE] ?? 0),
                self::STATUS_ON_BREAK => (int) ($fullDayTotals[self::STATUS_ON_BREAK] ?? 0),
                self::STATUS_AWAY => (int) ($fullDayTotals[self::STATUS_AWAY] ?? 0),
                self::STATUS_BACKGROUND => (int) ($fullDayTotals[self::STATUS_BACKGROUND] ?? 0),
                self::STATUS_OFFLINE => $offlineTodaySeconds,
            ],
        ];
    }

    /**
     * When an employee logs in for the first time today AFTER shift grace, record a
     * closed `offline` period with `trigger_source = 'late_login'` from shift_start to now
     * so they are prompted for a reason and it appears cleanly on their timeline.
     */
    private function ensureLateLoginGapIfNeeded(User $user, Carbon $now, ?string $ipAddress = null, ?string $deviceType = null): void
    {
        if ($user->user_type === 'super-admin' || ! Schema::hasColumn('staff_presence_periods', 'trigger_source')) {
            return;
        }

        $nowIst = $now->copy()->timezone(EmployeeShiftService::TIMEZONE);
        $shift = $this->shiftService()->resolveShiftForUser($user, $nowIst);
        if (! $shift['is_scheduled'] || ! $shift['require_panel_login']) {
            return;
        }

        $activeWin = EmployeeShiftService::activeWindowAt($shift, $nowIst);
        if (! $activeWin || $nowIst->lte($activeWin['grace_end']) || $nowIst->gt($activeWin['end'])) {
            return;
        }

        $winIndex = (int) ($activeWin['index'] ?? 0);
        $activityFloorDb = EmployeeShiftService::toDbTime(
            $winIndex === 0
                ? $nowIst->copy()->startOfDay()
                : $activeWin['start']->copy()->subMinutes(30)
        );

        $hasAnyActivityInWindow = StaffPresencePeriod::query()
            ->where('user_id', (string) $user->id)
            ->where('status', '!=', self::STATUS_OFFLINE)
            ->where(function ($q) use ($activityFloorDb) {
                $q->where('started_at', '>=', $activityFloorDb)
                    ->orWhere('ended_at', '>=', $activityFloorDb)
                    ->orWhereNull('ended_at');
            })
            ->exists();

        if ($hasAnyActivityInWindow) {
            return;
        }

        $windowFloorDb = EmployeeShiftService::toDbTime($activeWin['start']->copy()->subMinutes(5));
        $alreadyRecorded = StaffPresencePeriod::query()
            ->where('user_id', (string) $user->id)
            ->where('trigger_source', 'late_login')
            ->where('started_at', '>=', $windowFloorDb)
            ->exists();

        if ($alreadyRecorded) {
            return;
        }

        StaffPresencePeriod::query()->create([
            'user_id' => (string) $user->id,
            'status' => self::STATUS_OFFLINE,
            'started_at' => EmployeeShiftService::toDbTime($activeWin['start']),
            'ended_at' => EmployeeShiftService::toDbTime($nowIst),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'trigger_source' => 'late_login',
            'ip_address' => $ipAddress,
            'device_type' => $deviceType,
        ]);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function handleDisplayStatusTransition(
        User $user,
        string $previousDisplay,
        string $newDisplay,
        ?Carbon $at = null,
        ?Carbon $startedAtFallback = null,
        array $meta = []
    ): void {
        $at ??= now();

        if ($previousDisplay === $newDisplay) {
            return;
        }

        foreach (self::PERIOD_STATUSES as $status) {
            if ($previousDisplay === $status && $newDisplay !== $status) {
                $this->closeOpenPeriod((string) $user->id, $status, $at, $startedAtFallback);
            }
        }

        foreach (self::PERIOD_STATUSES as $status) {
            if ($newDisplay === $status && $previousDisplay !== $status) {
                $this->openPeriod((string) $user->id, $status, $at, $meta);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function openPeriod(string $userId, string $status, Carbon $startedAt, array $meta = []): void
    {
        if (! in_array($status, self::PERIOD_STATUSES, true)) {
            return;
        }

        $payload = [
            'user_id' => $userId,
            'status' => $status,
            'started_at' => $startedAt,
            'ended_at' => null,
        ];

        if (Schema::hasColumn('staff_presence_periods', 'shift_context')) {
            $payload['shift_context'] = $this->shiftService()->shiftContextAt($userId, $startedAt);
            $payload['trigger_source'] = $meta['trigger_source'] ?? null;
            $payload['ip_address'] = $meta['ip_address'] ?? null;
            $payload['device_type'] = $meta['device_type'] ?? null;
            $payload['expected_minutes'] = $meta['expected_minutes'] ?? null;
            $payload['reason_category'] = $meta['reason_category'] ?? null;
            $payload['reason_note'] = $meta['reason_note'] ?? null;
            $payload['explained_at'] = $meta['explained_at'] ?? null;
            $payload['review_status'] = $meta['review_status'] ?? null;
        }

        StaffPresencePeriod::query()->create($payload);
    }

    private function closeOpenPeriod(
        string $userId,
        string $status,
        Carbon $endedAt,
        ?Carbon $startedAtFallback = null
    ): void {
        $openPeriods = StaffPresencePeriod::query()
            ->where('user_id', $userId)
            ->where('status', $status)
            ->whereNull('ended_at')
            ->orderBy('started_at')
            ->get();

        if ($openPeriods->isNotEmpty()) {
            $primary = $openPeriods->sortByDesc('started_at')->first();

            foreach ($openPeriods as $period) {
                $period->update([
                    'ended_at' => $period->id === $primary->id
                        ? $endedAt
                        : $period->started_at,
                ]);
            }

            return;
        }

        if ($startedAtFallback && $startedAtFallback->lt($endedAt)) {
            $payload = [
                'user_id' => $userId,
                'status' => $status,
                'started_at' => $startedAtFallback,
                'ended_at' => $endedAt,
            ];
            if (Schema::hasColumn('staff_presence_periods', 'shift_context')) {
                $payload['shift_context'] = $this->shiftService()->shiftContextAt($userId, $startedAtFallback);
                $payload['trigger_source'] = 'heartbeat_timeout';
            }
            StaffPresencePeriod::query()->create($payload);
        }
    }

    /**
     * @param  Collection<int, StaffPresencePeriod>  $periods
     * @return array<string, mixed>
     */
    private function buildDayPresenceStats(
        User $user,
        Collection $periods,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $isHistorical = false
    ): array {
        $result = [
            'last_offline_period_today' => '—',
            'last_offline_period_today_seconds' => null,
            'total_offline_today' => '—',
            'total_offline_today_seconds' => 0,
            'last_away_period_today' => '—',
            'last_away_period_today_seconds' => null,
            'total_away_today' => '—',
            'total_away_today_seconds' => 0,
            'last_break_period_today' => '—',
            'last_break_period_today_seconds' => null,
            'total_break_today' => '—',
            'total_break_today_seconds' => 0,
            'total_online_today' => '—',
            'total_online_today_seconds' => 0,
            'total_idle_today' => '—',
            'total_idle_today_seconds' => 0,
            'total_background_today' => '—',
            'total_background_today_seconds' => 0,
        ];

        $intervals = $this->collectDayPresenceIntervals($user, $periods, $dayStart, $dayEnd, $isHistorical);
        $totals = $this->partitionDayByPresenceStatus($intervals, $dayStart, $dayEnd);

        foreach (self::LAST_PERIOD_STATUSES as $status) {
            $prefix = $this->statsKeyPrefix($status);
            $totalSeconds = (int) ($totals[$status] ?? 0);

            $result['total_'.$prefix.'_today_seconds'] = $totalSeconds;
            $result['total_'.$prefix.'_today'] = $totalSeconds > 0
                ? $this->formatDuration($totalSeconds)
                : '—';

            $lastSeconds = $this->lastPeriodSecondsBeforeMostRecentOnline(
                $user,
                $periods,
                $status,
                $dayStart,
                $dayEnd,
                $isHistorical
            );

            if ($lastSeconds !== null && $lastSeconds > 0) {
                $result['last_'.$prefix.'_period_today_seconds'] = $lastSeconds;
                $result['last_'.$prefix.'_period_today'] = $this->formatDuration($lastSeconds);
            }
        }

        $onlineSeconds = (int) ($totals[self::STATUS_ONLINE] ?? 0) + (int) ($totals[self::STATUS_BACKGROUND] ?? 0);
        $bgSeconds = (int) ($totals[self::STATUS_BACKGROUND] ?? 0);

        $result['total_online_today_seconds'] = $onlineSeconds;
        $result['total_online_today'] = $onlineSeconds > 0
            ? $this->formatDuration($onlineSeconds)
            : '—';
        $result['total_background_today_seconds'] = $bgSeconds;
        $result['total_background_today'] = $bgSeconds > 0 ? $this->formatDuration($bgSeconds) : '—';

        return $result;
    }

    /**
     * @param  Collection<int, StaffPresencePeriod>  $periods
     * @return array<int, array{start: int, end: int, status: string, priority: int}>
     */
    public function collectDayPresenceIntervals(
        User $user,
        Collection $periods,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $isHistorical
    ): array {
        $intervals = [];

        foreach ($periods as $period) {
            $start = $period->started_at->copy()->max($dayStart);
            $end = $this->effectivePeriodEnd($user, $period, $dayEnd, $isHistorical)->copy()->min($dayEnd);

            if (! $start->lt($end)) {
                continue;
            }

            $intervals[] = [
                'start' => $start->timestamp,
                'end' => $end->timestamp,
                'status' => $this->isIgnoredShortOfflinePeriod($period) ? self::STATUS_ONLINE : (string) $period->status,
                'priority' => $period->started_at->timestamp,
            ];
        }

        if ($isHistorical) {
            return $intervals;
        }

        $displayStatus = $this->resolveDisplayStatus($user);

        if ($displayStatus === self::STATUS_ONLINE
            && ! $periods->where('status', self::STATUS_ONLINE)->contains(fn (StaffPresencePeriod $period) => $period->ended_at === null)) {
            $start = $this->inferPeriodStart($user, $dayStart)->copy()->max($dayStart);

            if ($start->lt($dayEnd)) {
                $intervals[] = [
                    'start' => $start->timestamp,
                    'end' => $dayEnd->timestamp,
                    'status' => self::STATUS_ONLINE,
                    'priority' => $start->timestamp,
                ];
            }
        }

        if ($displayStatus === self::STATUS_OFFLINE
            && ! $periods->where('status', self::STATUS_OFFLINE)->contains(fn (StaffPresencePeriod $period) => $period->ended_at === null)) {
            $inactiveAt = $this->inactiveSince($user);

            if ($inactiveAt) {
                $start = $inactiveAt->copy()->max($dayStart);

                if ($start->lt($dayEnd)) {
                    $intervals[] = [
                        'start' => $start->timestamp,
                        'end' => $dayEnd->timestamp,
                        'status' => self::STATUS_OFFLINE,
                        'priority' => $start->timestamp,
                    ];
                }
            }
        }

        if (in_array($displayStatus, [self::STATUS_AWAY, self::STATUS_ON_BREAK, self::STATUS_IDLE, self::STATUS_BACKGROUND], true)
            && ! $periods->where('status', $displayStatus)->contains(fn (StaffPresencePeriod $period) => $period->ended_at === null)) {
            $start = $this->inferPeriodStart($user, $dayStart)->copy()->max($dayStart);

            if ($start->lt($dayEnd)) {
                $intervals[] = [
                    'start' => $start->timestamp,
                    'end' => $dayEnd->timestamp,
                    'status' => $displayStatus,
                    'priority' => $start->timestamp,
                ];
            }
        }

        return $intervals;
    }

    /**
     * @param  array<int, array{start: int, end: int, status: string, priority: int}>  $intervals
     * @return array<string, int>
     */
    public function partitionDayByPresenceStatus(array $intervals, Carbon $dayStart, Carbon $dayEnd): array
    {
        $totals = [
            self::STATUS_OFFLINE => 0,
            self::STATUS_IDLE => 0,
            self::STATUS_BACKGROUND => 0,
            self::STATUS_AWAY => 0,
            self::STATUS_ON_BREAK => 0,
            self::STATUS_ONLINE => 0,
        ];

        $dayStartTs = $dayStart->timestamp;
        $dayEndTs = $dayEnd->timestamp;
        $daySeconds = max(0, $dayEndTs - $dayStartTs);

        if ($daySeconds === 0) {
            return $totals;
        }

        $points = [$dayStartTs, $dayEndTs];

        foreach ($intervals as $interval) {
            $start = max($dayStartTs, $interval['start']);
            $end = min($dayEndTs, $interval['end']);

            if ($start < $end) {
                $points[] = $start;
                $points[] = $end;
            }
        }

        $points = array_values(array_unique($points));
        sort($points);

        for ($index = 0; $index < count($points) - 1; $index++) {
            $segmentStart = $points[$index];
            $segmentEnd = $points[$index + 1];

            if ($segmentStart >= $segmentEnd) {
                continue;
            }

            $active = null;

            foreach ($intervals as $interval) {
                if ($interval['start'] > $segmentStart || $interval['end'] < $segmentEnd) {
                    continue;
                }

                if ($active === null || $interval['priority'] >= $active['priority']) {
                    $active = $interval;
                }
            }

            $status = $active['status'] ?? self::STATUS_OFFLINE;

            if (! array_key_exists($status, $totals)) {
                $status = self::STATUS_OFFLINE;
            }

            $totals[$status] += $segmentEnd - $segmentStart;
        }

        return $totals;
    }

    /**
     * @param  Collection<int, StaffPresencePeriod>  $periods
     */
    private function lastPeriodSecondsBeforeMostRecentOnline(
        User $user,
        Collection $periods,
        string $status,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $isHistorical
    ): ?int {
        $lastOnlineStart = $this->mostRecentOnlineStart($user, $periods, $dayStart, $dayEnd, $isHistorical);

        if (! $lastOnlineStart) {
            return null;
        }

        $matchingPeriod = $periods
            ->where('status', $status)
            ->filter(function (StaffPresencePeriod $period) use ($lastOnlineStart) {
                return $period->ended_at !== null
                    && $period->ended_at->timestamp === $lastOnlineStart->timestamp;
            })
            ->sortByDesc('started_at')
            ->first();

        if (! $matchingPeriod || $this->isIgnoredShortOfflinePeriod($matchingPeriod)) {
            return null;
        }

        $start = $matchingPeriod->started_at->copy()->max($dayStart);
        $end = $lastOnlineStart->copy()->min($dayEnd);

        if (! $start->lt($end)) {
            return null;
        }

        return (int) $start->diffInSeconds($end);
    }

    /**
     * @param  Collection<int, StaffPresencePeriod>  $periods
     */
    private function mostRecentOnlineStart(
        User $user,
        Collection $periods,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $isHistorical
    ): ?Carbon {
        $latest = $periods
            ->where('status', self::STATUS_ONLINE)
            ->sortByDesc('started_at')
            ->first();

        if ($latest) {
            $start = $latest->started_at->copy()->max($dayStart);

            if ($start->lte($dayEnd)) {
                return $latest->started_at;
            }
        }

        if ($isHistorical || $this->resolveDisplayStatus($user) !== self::STATUS_ONLINE) {
            return null;
        }

        $inferredStart = $this->inferPeriodStart($user, $dayStart)->copy()->max($dayStart);

        return $inferredStart->lte($dayEnd) ? $inferredStart : null;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function syncOpenPeriodForDisplayStatus(
        User $user,
        string $displayStatus,
        ?Carbon $at = null,
        ?Carbon $continuityStart = null,
        array $meta = []
    ): void {
        $at ??= now();

        if (! in_array($displayStatus, self::PERIOD_STATUSES, true)) {
            return;
        }

        if ($this->hasOpenPeriod((string) $user->id, $displayStatus)) {
            $incomingDevice = $meta['device_type'] ?? null;
            if ($displayStatus === self::STATUS_ONLINE
                && $incomingDevice
                && Schema::hasColumn('staff_presence_periods', 'device_type')) {
                $openOnline = StaffPresencePeriod::query()
                    ->where('user_id', (string) $user->id)
                    ->where('status', self::STATUS_ONLINE)
                    ->whereNull('ended_at')
                    ->orderByDesc('started_at')
                    ->first();

                if ($openOnline) {
                    if ($openOnline->device_type === null || $openOnline->device_type === '') {
                        $openOnline->update(['device_type' => $incomingDevice]);
                    } elseif ($openOnline->device_type !== $incomingDevice) {
                        $openOnline->update(['ended_at' => $at]);
                        $this->openPeriod((string) $user->id, self::STATUS_ONLINE, $at, $meta);
                    }
                }
            }

            return;
        }

        if ($displayStatus === self::STATUS_ONLINE && $continuityStart && $continuityStart->isSameDay($at)) {
            $startedAt = $continuityStart->copy()->max(Carbon::today());
        } else {
            $startedAt = $this->inferPeriodStart($user, Carbon::today());
        }

        if ($displayStatus === self::STATUS_OFFLINE && ! $this->isRecentlyActive($user)) {
            $inactiveAt = $this->inactiveSince($user);
            $startedAt = $inactiveAt ? $inactiveAt->copy()->max(Carbon::today()) : $at;
        }

        if ($startedAt->gt($at)) {
            $startedAt = $at->copy();
        }

        $this->openPeriod((string) $user->id, $displayStatus, $startedAt, $meta);
    }

    private function inferPeriodStart(User $user, Carbon $dayStart): Carbon
    {
        $lastEnded = StaffPresencePeriod::query()
            ->where('user_id', $user->id)
            ->whereNotNull('ended_at')
            ->where('ended_at', '>=', $dayStart)
            ->max('ended_at');

        if ($lastEnded) {
            return Carbon::parse($lastEnded)->copy()->max($dayStart);
        }

        $firstStartToday = StaffPresencePeriod::query()
            ->where('user_id', $user->id)
            ->where('started_at', '>=', $dayStart)
            ->min('started_at');

        if ($firstStartToday) {
            return Carbon::parse($firstStartToday)->copy()->max($dayStart);
        }

        return now();
    }

    private function hasOpenPeriod(string $userId, string $status): bool
    {
        return StaffPresencePeriod::query()
            ->where('user_id', $userId)
            ->where('status', $status)
            ->whereNull('ended_at')
            ->exists();
    }

    private function effectivePeriodEnd(
        User $user,
        StaffPresencePeriod $period,
        Carbon $referenceEnd,
        bool $isHistorical = false
    ): Carbon {
        if ($period->ended_at) {
            return $period->ended_at;
        }

        if ($isHistorical) {
            return $referenceEnd;
        }

        $displayStatus = $this->resolveDisplayStatus($user);
        $inactiveAt = $this->inactiveSince($user);

        if (in_array($period->status, [self::STATUS_AWAY, self::STATUS_ON_BREAK, self::STATUS_IDLE, self::STATUS_BACKGROUND], true)
            && $displayStatus === self::STATUS_OFFLINE
            && $inactiveAt
            && $inactiveAt->gt($period->started_at)) {
            return $inactiveAt;
        }

        if ($period->status === self::STATUS_ONLINE && $displayStatus !== self::STATUS_ONLINE) {
            return $user->last_seen_at ?? $referenceEnd;
        }

        return $referenceEnd;
    }

    private function closeOpenNonOfflinePeriodsAt(string $userId, Carbon $endedAt): void
    {
        $openNonOffline = StaffPresencePeriod::query()
            ->where('user_id', $userId)
            ->where('status', '!=', self::STATUS_OFFLINE)
            ->whereNull('ended_at')
            ->get();

        foreach ($openNonOffline as $period) {
            $period->update([
                'ended_at' => $endedAt->gt($period->started_at) ? $endedAt : $period->started_at,
            ]);
        }
    }

    private function inactiveSince(User $user): ?Carbon
    {
        if ($this->isRecentlyActive($user) || ! $user->last_seen_at) {
            return null;
        }

        return $user->last_seen_at->copy();
    }

    private function statsKeyPrefix(string $status): string
    {
        return match ($status) {
            self::STATUS_ON_BREAK => 'break',
            default => $status,
        };
    }

    /**
     * Fallback device-time split computed from presence periods when engagement bucket
     * device seconds are unavailable (e.g., historical days before device columns existed).
     *
     * @param  Collection<int, StaffPresencePeriod>  $periods
     * @return array{desktop: int, mobile: int}
     */
    public function computeDeviceSplitFromPeriods(
        User $user,
        Collection $periods,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $isHistorical
    ): array {
        $desktop = 0;
        $mobile = 0;

        foreach ($periods as $period) {
            if ($period->status === self::STATUS_OFFLINE) {
                continue;
            }
            $start = $period->started_at->copy()->max($dayStart);
            $end = $this->effectivePeriodEnd($user, $period, $dayEnd, $isHistorical)->copy()->min($dayEnd);
            if (! $start->lt($end)) {
                continue;
            }
            $secs = (int) $start->diffInSeconds($end);
            if ($period->device_type === 'mobile') {
                $mobile += $secs;
            } else {
                $desktop += $secs;
            }
        }

        return ['desktop' => $desktop, 'mobile' => $mobile];
    }

    private function notifyManagersOfBreakApproval(User $employee, StaffPresencePeriod $period): void
    {
        if (! Schema::hasTable('user_notifications')) {
            return;
        }

        try {
            $tz = EmployeeShiftService::TIMEZONE;
            $nowIst = now($tz);
            $shift = $this->shiftService()->resolveShiftForUser($employee, $nowIst);

            $recipients = User::query()
                ->ofType(['super-admin'])
                ->where('is_active', 1)
                ->where('id', '!=', (string) $employee->id)
                ->get()
                ->keyBy(fn (User $u) => (string) $u->id);

            if (! empty($shift['manager_id']) && (string) $shift['manager_id'] !== (string) $employee->id) {
                $manager = User::query()->find($shift['manager_id']);
                if ($manager && $manager->is_active) {
                    $recipients->put((string) $manager->id, $manager);
                }
            }

            if ($recipients->isEmpty()) {
                return;
            }

            $empName = trim($employee->first_name.' '.$employee->last_name) ?: ($employee->email ?? 'Staff');
            $statusLbl = $period->status === self::STATUS_ON_BREAK ? 'On Break' : 'Busy';
            $reasonText = trim(implode(' — ', array_filter([$period->reasonLabel(), $period->reason_note])));
            $expectedPart = $period->expected_minutes ? ' (expected '.$period->expected_minutes.'m)' : '';

            $title = 'Break approval needed: '.$empName.' ('.$statusLbl.')';
            $body = $empName.' switched to '.$statusLbl.$expectedPart.' at '.$nowIst->format('h:i A')
                .($reasonText !== '' ? ' · Reason: '.$reasonText : '')
                .'. Please approve or flag in Pending Break & Away Reviews.';

            $actionUrl = route('admin.staff-activity.index').'#pending-away-reviews';
            $inbox = app(AdminInboxNotificationService::class);

            foreach ($recipients as $recipient) {
                $inbox->notifyUser(
                    (string) $recipient->id,
                    \Modules\AdminModule\Entities\UserNotification::TYPE_AI_MANAGER,
                    $title,
                    $body,
                    $actionUrl,
                    'staff_break_approval',
                    (string) $period->id,
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function notifyManagersOfCallProofApproval(User $employee, StaffPresencePeriod $period): void
    {
        if (! Schema::hasTable('user_notifications')) {
            return;
        }

        try {
            $tz = EmployeeShiftService::TIMEZONE;
            $nowIst = now($tz);
            $shift = $this->shiftService()->resolveShiftForUser($employee, $nowIst);

            $recipients = User::query()
                ->ofType(['super-admin'])
                ->where('is_active', 1)
                ->where('id', '!=', (string) $employee->id)
                ->get()
                ->keyBy(fn (User $u) => (string) $u->id);

            if (! empty($shift['manager_id']) && (string) $shift['manager_id'] !== (string) $employee->id) {
                $manager = User::query()->find($shift['manager_id']);
                if ($manager && $manager->is_active) {
                    $recipients->put((string) $manager->id, $manager);
                }
            }

            if ($recipients->isEmpty()) {
                return;
            }

            $empName = trim($employee->first_name.' '.$employee->last_name) ?: ($employee->email ?? 'Staff');
            $durLabel = $this->formatDuration($period->durationSeconds());
            $proofPart = $period->hasCallProof() ? ' (Call proof screenshot attached)' : ' (No proof screenshot attached)';
            $notePart = $period->reason_note ? ' · Note: '.$period->reason_note : '';

            $title = 'Call approval needed: '.$empName.' ('.$durLabel.')';
            $body = $empName.' submitted an unrecorded Customer / Work Call gap ('.$durLabel.')'.$proofPart.$notePart
                .'. Please approve or flag in Pending Break & Away Reviews.';

            $actionUrl = route('admin.staff-activity.index').'#pending-away-reviews';
            $inbox = app(AdminInboxNotificationService::class);

            foreach ($recipients as $recipient) {
                $inbox->notifyUser(
                    (string) $recipient->id,
                    \Modules\AdminModule\Entities\UserNotification::TYPE_AI_MANAGER,
                    $title,
                    $body,
                    $actionUrl,
                    'staff_call_proof_approval',
                    (string) $period->id,
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Lightweight batch summary of Daily Tracking (presence, shift compliance,
     * ghost-online minutes, and away reviews) keyed by `[user_id][Y-m-d]`.
     *
     * Designed for Timesheet cards, Manager Approvals, and HR Attendance with zero N+1 queries.
     *
     * @param  list<string>  $userIds
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function dailyTrackingSummaries(
        array $userIds,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
        ?EmployeeShiftService $shiftService = null
    ): array {
        $userIds = array_values(array_unique(array_filter(array_map('strval', $userIds))));
        if ($userIds === []) {
            return [];
        }

        $tz = EmployeeShiftService::TIMEZONE;
        $start = Carbon::parse($startDate->toDateString(), $tz)->startOfDay();
        $end = Carbon::parse($endDate->toDateString(), $tz)->startOfDay();
        if ($end->lt($start)) {
            return [];
        }

        $nowIst = now($tz);
        $rangeStartDb = EmployeeShiftService::toDbTime($start->copy()->startOfDay());
        $rangeEndDb = EmployeeShiftService::toDbTime($end->copy()->endOfDay());

        $shiftSvc = $shiftService ?? $this->shiftService();

        // Batch fetch presence periods overlapping [start, end]
        $periodsByUser = [];
        if (Schema::hasTable('staff_presence_periods')) {
            $periods = StaffPresencePeriod::query()
                ->whereIn('user_id', $userIds)
                ->where('started_at', '<=', $rangeEndDb)
                ->where(function ($q) use ($rangeStartDb) {
                    $q->whereNull('ended_at')->orWhere('ended_at', '>=', $rangeStartDb);
                })
                ->orderBy('started_at')
                ->get(['user_id', 'status', 'started_at', 'ended_at', 'shift_context', 'review_status']);

            foreach ($periods as $period) {
                $periodsByUser[(string) $period->user_id][] = $period;
            }
        }

        // Batch fetch ghost-online minutes from 15-min engagement buckets
        $ghostMinutesByUserDate = [];
        if (Schema::hasTable('staff_engagement_buckets')) {
            $buckets = StaffEngagementBucket::query()
                ->whereIn('user_id', $userIds)
                ->where('bucket_start', '>=', $rangeStartDb)
                ->where('bucket_start', '<=', $rangeEndDb)
                ->where('online_seconds', '>=', 300)
                ->get([
                    'user_id',
                    'bucket_start',
                    'online_seconds',
                    'meaningful_clicks',
                    'keystrokes',
                    'scrolls',
                    'route_changes',
                    'touch_events',
                ]);

            foreach ($buckets as $bucket) {
                $interactions = (int) $bucket->meaningful_clicks
                    + (int) $bucket->keystrokes
                    + (int) $bucket->scrolls
                    + (int) $bucket->route_changes
                    + (int) $bucket->touch_events;
                if ($interactions > 0 || ! $bucket->bucket_start) {
                    continue;
                }
                $dateKey = $bucket->bucket_start->copy()->timezone($tz)->toDateString();
                $uid = (string) $bucket->user_id;
                $ghostMinutesByUserDate[$uid][$dateKey] = ($ghostMinutesByUserDate[$uid][$dateKey] ?? 0)
                    + (int) round(((int) $bucket->online_seconds) / 60);
            }
        }

        // Prefetch users & shift data in batch
        $users = User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'user_type', 'first_name', 'last_name'])
            ->keyBy(fn (User $u) => (string) $u->id);

        $profiles = $shiftSvc->profilesForUsers($users->values());

        $overridesByUserDate = [];
        if (Schema::hasTable('people_shift_overrides')) {
            $overrideRows = \Modules\AdminModule\Entities\PeopleShiftOverride::query()
                ->whereIn('user_id', $userIds)
                ->whereDate('shift_date', '>=', $start->toDateString())
                ->whereDate('shift_date', '<=', $end->toDateString())
                ->get();
            foreach ($overrideRows as $ov) {
                if ($ov->shift_date) {
                    $overridesByUserDate[(string) $ov->user_id][$ov->shift_date->toDateString()] = $ov;
                }
            }
        }

        $weeklyByUserDay = [];
        if (Schema::hasTable('people_shift_weekly_schedules')) {
            $weeklyRows = \Modules\AdminModule\Entities\PeopleShiftWeeklySchedule::query()
                ->whereIn('user_id', $userIds)
                ->get();
            foreach ($weeklyRows as $wr) {
                $weeklyByUserDay[(string) $wr->user_id][(string) $wr->day_of_week] = $wr;
            }
        }

        $holidaysByDate = [];
        if (Schema::hasTable('people_holidays')) {
            $holidayRows = \Modules\AdminModule\Entities\PeopleHoliday::query()
                ->whereDate('holiday_on', '>=', $start->toDateString())
                ->whereDate('holiday_on', '<=', $end->toDateString())
                ->get();
            foreach ($holidayRows as $h) {
                if ($h->holiday_on) {
                    $holidaysByDate[$h->holiday_on->toDateString()] = $h;
                }
            }
        }

        $leavesByUser = [];
        if (Schema::hasTable('people_leave_requests')) {
            $leaveRows = \Modules\AdminModule\Entities\PeopleLeaveRequest::query()
                ->whereIn('user_id', $userIds)
                ->where('status', 'approved')
                ->whereDate('starts_on', '<=', $end->toDateString())
                ->whereDate('ends_on', '>=', $start->toDateString())
                ->get();
            foreach ($leaveRows as $lv) {
                $leavesByUser[(string) $lv->user_id][] = $lv;
            }
        }

        $out = [];
        foreach ($userIds as $uid) {
            $user = $users->get($uid);
            if (! $user) {
                continue;
            }
            $profile = $profiles->get($uid);
            $userPeriods = $periodsByUser[$uid] ?? [];
            $userLeaves = $leavesByUser[$uid] ?? [];

            for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
                $dateKey = $cursor->toDateString();
                $dayStart = $cursor->copy()->startOfDay();
                $dayEnd = $cursor->isSameDay($nowIst)
                    ? $nowIst->copy()
                    : ($cursor->gt($nowIst) ? $dayStart->copy() : $cursor->copy()->endOfDay());

                $dayKey = strtolower($cursor->format('D'));
                $matchingLeave = null;
                foreach ($userLeaves as $lv) {
                    if ($lv->starts_on && $lv->ends_on && $dateKey >= $lv->starts_on->toDateString() && $dateKey <= $lv->ends_on->toDateString()) {
                        $matchingLeave = $lv;
                        break;
                    }
                }

                $shift = $shiftSvc->resolveShiftForUser($user, $cursor, $profile, [
                    'override' => $overridesByUserDate[$uid][$dateKey] ?? null,
                    'holiday' => $holidaysByDate[$dateKey] ?? null,
                    'leave' => $matchingLeave,
                    'weekly' => $weeklyByUserDay[$uid][$dayKey] ?? null,
                ]);

                $windows = EmployeeShiftService::shiftWindows($shift);
                $isScheduled = (bool) ($shift['is_scheduled'] ?? false);
                $scheduledMinutes = (int) ($shift['total_scheduled_minutes'] ?? 0);
                $maxBreakSec = $isScheduled ? max(0, (int) ($shift['max_break_minutes'] ?? 45)) * 60 : 0;

                $activeSec = 0;
                $onShiftActiveSec = 0;
                $offShiftWorkSec = 0;
                $breakSec = 0;
                $awaySec = 0;
                $pendingReviews = 0;
                $flaggedReviews = 0;
                $firstLogin = null;
                $hasPresence = false;

                if ($dayEnd->gt($dayStart)) {
                    $statusPriority = [
                        'on_call' => 6,
                        self::STATUS_ONLINE => 5,
                        self::STATUS_ON_BREAK => 4,
                        self::STATUS_BACKGROUND => 3,
                        self::STATUS_IDLE => 2,
                        self::STATUS_AWAY => 1,
                        self::STATUS_OFFLINE => 0,
                    ];
                    $clipped = [];
                    $boundaries = [];

                    foreach ($userPeriods as $period) {
                        if (! $period->started_at) {
                            continue;
                        }
                        $pStart = $period->started_at->copy()->timezone($tz);
                        $pEnd = $period->ended_at ? $period->ended_at->copy()->timezone($tz) : $nowIst->copy();
                        if ($pEnd->lte($dayStart) || $pStart->gte($dayEnd)) {
                            continue;
                        }

                        $cStart = $pStart->gt($dayStart) ? $pStart : $dayStart;
                        $cEnd = $pEnd->lt($dayEnd) ? $pEnd : $dayEnd;
                        $sTs = $cStart->getTimestamp();
                        $eTs = $cEnd->getTimestamp();
                        if ($eTs <= $sTs) {
                            continue;
                        }

                        $hasPresence = true;
                        $status = (string) $period->status;

                        if ($period->review_status === StaffPresencePeriod::REVIEW_PENDING) {
                            $pendingReviews++;
                        } elseif ($period->review_status === StaffPresencePeriod::REVIEW_FLAGGED) {
                            $flaggedReviews++;
                        }

                        if (in_array($status, [self::STATUS_ONLINE, 'on_call'], true)) {
                            if ($firstLogin === null || $cStart->lt($firstLogin)) {
                                $firstLogin = $cStart->copy();
                            }
                        }

                        $clipped[] = [
                            'start' => $sTs,
                            'end' => $eTs,
                            'status' => $status,
                            'priority' => $statusPriority[$status] ?? 0,
                        ];
                        $boundaries[$sTs] = $sTs;
                        $boundaries[$eTs] = $eTs;
                    }

                    // Merge overlapping multi-device intervals by highest status priority
                    // so concurrent Laptop + Phone sessions never double-count active time.
                    if ($clipped !== []) {
                        $pts = array_values($boundaries);
                        sort($pts);
                        $winBounds = array_map(
                            fn (array $w) => ['start' => $w['start']->getTimestamp(), 'end' => $w['end']->getTimestamp()],
                            $windows
                        );

                        $ptCount = count($pts);
                        for ($i = 0; $i < $ptCount - 1; $i++) {
                            $segStart = $pts[$i];
                            $segEnd = $pts[$i + 1];
                            $dur = $segEnd - $segStart;
                            if ($dur <= 0) {
                                continue;
                            }

                            $bestStatus = null;
                            $bestPrio = -1;
                            foreach ($clipped as $iv) {
                                if ($iv['start'] <= $segStart && $iv['end'] >= $segEnd && $iv['priority'] > $bestPrio) {
                                    $bestPrio = $iv['priority'];
                                    $bestStatus = $iv['status'];
                                }
                            }
                            if ($bestStatus === null) {
                                continue;
                            }

                            $isActiveStatus = in_array($bestStatus, [self::STATUS_ONLINE, 'on_call'], true);
                            if ($isActiveStatus) {
                                $activeSec += $dur;
                            }

                            if ($winBounds !== []) {
                                $inShiftDur = 0;
                                foreach ($winBounds as $wb) {
                                    $oStart = max($segStart, $wb['start']);
                                    $oEnd = min($segEnd, $wb['end']);
                                    if ($oEnd > $oStart) {
                                        $inShiftDur += ($oEnd - $oStart);
                                    }
                                }
                                $outShiftDur = max(0, $dur - $inShiftDur);

                                if ($isActiveStatus) {
                                    $onShiftActiveSec += $inShiftDur;
                                    $offShiftWorkSec += $outShiftDur;
                                } elseif ($bestStatus === self::STATUS_ON_BREAK) {
                                    $breakSec += $inShiftDur;
                                } elseif (in_array($bestStatus, [self::STATUS_IDLE, self::STATUS_AWAY, self::STATUS_OFFLINE], true)) {
                                    $awaySec += $inShiftDur;
                                }
                            } else {
                                if ($isActiveStatus) {
                                    $offShiftWorkSec += $dur;
                                } elseif ($bestStatus === self::STATUS_ON_BREAK) {
                                    $breakSec += $dur;
                                }
                            }
                        }
                    }
                }

                // Compute elapsed scheduled seconds up to dayEnd for compliance %
                $compliancePct = null;
                if ($isScheduled && $windows !== [] && $dayEnd->gt($dayStart)) {
                    $elapsedShiftSec = 0;
                    foreach ($windows as $win) {
                        $wEnd = $win['end']->lt($dayEnd) ? $win['end'] : $dayEnd;
                        if ($wEnd->gt($win['start'])) {
                            $elapsedShiftSec += (int) $win['start']->diffInSeconds($wEnd);
                        }
                    }
                    if ($elapsedShiftSec > 0) {
                        $allowedBreak = min($breakSec, $maxBreakSec);
                        $effective = min($elapsedShiftSec, $onShiftActiveSec + $allowedBreak);
                        $compliancePct = (int) min(100, round(($effective / $elapsedShiftSec) * 100));
                    }
                }

                $ghostMin = (int) ($ghostMinutesByUserDate[$uid][$dateKey] ?? 0);
                $shiftLabel = $isScheduled
                    ? (! empty($shift['is_split_shift'])
                        ? (string) ($shift['human_window_label'] ?? $shift['window_label'] ?? '')
                        : (string) ($shift['human_window_label'] ?? $shift['window_label'] ?? ''))
                    : (string) ($shift['window_label'] ?? 'OFF');

                $out[$uid][$dateKey] = [
                    'date' => $dateKey,
                    'is_scheduled' => $isScheduled,
                    'shift_label' => $shiftLabel,
                    'shift_source' => (string) ($shift['source'] ?? 'default'),
                    'scheduled_minutes' => $scheduledMinutes,
                    'require_panel_login' => (bool) ($shift['require_panel_login'] ?? true),
                    'has_presence' => $hasPresence,
                    'first_login' => $firstLogin ? $firstLogin->format('g:i A') : null,
                    'active_seconds' => $activeSec,
                    'active_label' => $activeSec > 0 ? $this->formatDuration($activeSec) : '0m',
                    'on_shift_active_seconds' => $onShiftActiveSec,
                    'on_shift_active_label' => $onShiftActiveSec > 0 ? $this->formatDuration($onShiftActiveSec) : '0m',
                    'off_shift_work_seconds' => $offShiftWorkSec,
                    'off_shift_work_label' => $offShiftWorkSec > 0 ? $this->formatDuration($offShiftWorkSec) : '0m',
                    'break_seconds' => $breakSec,
                    'break_label' => $breakSec > 0 ? $this->formatDuration($breakSec) : '0m',
                    'away_seconds' => $awaySec,
                    'away_label' => $awaySec > 0 ? $this->formatDuration($awaySec) : '0m',
                    'compliance_pct' => $compliancePct,
                    'ghost_minutes' => $ghostMin,
                    'pending_away_reviews' => $pendingReviews,
                    'flagged_away_reviews' => $flaggedReviews,
                    'timeline_url' => route('admin.staff-activity.timeline', ['user' => $uid, 'date' => $dateKey]),
                ];
            }
        }

        return $out;
    }

    /**
     * Pending Away & Break review count visible to a manager/HR/admin.
     */
    public function pendingReviewCountForActor(?User $actor): int
    {
        if (! $actor || ! $this->canManageAllStaffActivity($actor) || ! Schema::hasTable('staff_presence_periods')) {
            return 0;
        }

        $query = StaffPresencePeriod::query()
            ->where('review_status', StaffPresencePeriod::REVIEW_PENDING)
            ->whereNotNull('explained_at')
            ->where('user_id', '!=', (string) $actor->id);

        $workspace = app(PeopleWorkspace::class);
        $hasRolesTables = Schema::hasTable('roles') && Schema::hasTable('employee_role_sections');
        $isFullScope = $actor->user_type === 'super-admin' || ($hasRolesTables && $workspace->isHr($actor));

        if (! $isFullScope) {
            $nonAdminIds = User::query()->where('user_type', 'admin-employee')->pluck('id')->map(fn ($id) => (string) $id)->all();
            if ($hasRolesTables && is_team_lead($actor)) {
                $query->whereIn('user_id', $nonAdminIds ?: ['__none__']);
            } elseif (Schema::hasTable('people_profiles')) {
                $reportIds = \Modules\AdminModule\Entities\PeopleProfile::query()
                    ->where('manager_id', (string) $actor->id)
                    ->whereIn('user_id', $nonAdminIds ?: ['__none__'])
                    ->pluck('user_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();
                $query->whereIn('user_id', $reportIds ?: ['__none__']);
            } else {
                return 0;
            }
        }

        return (int) $query->count();
    }

    private function isAdminStaff(User $user): bool
    {
        return in_array($user->user_type, ADMIN_USER_TYPES, true);
    }

    private function isRecentlyActive(User $user): bool
    {
        if (! $user->last_seen_at) {
            return false;
        }

        return $user->last_seen_at->greaterThan(Carbon::now()->subSeconds($this->offlineThresholdSeconds()));
    }

    private function resolveHeartbeatVisibility(
        User $user,
        ?string $deviceKey,
        ?string $sessionId,
        string $visibility,
        CarbonInterface $now
    ): string {
        $cacheKey = $this->visibleHeartbeatCacheKey($user, $deviceKey, $sessionId);

        if ($visibility === 'visible') {
            Cache::put($cacheKey, $now->getTimestamp(), 120);

            return 'visible';
        }

        $lastVisibleAt = Cache::get($cacheKey);
        if (is_numeric($lastVisibleAt) && ($now->getTimestamp() - (int) $lastVisibleAt) <= self::VISIBLE_TAB_GRACE_SECONDS) {
            return 'visible';
        }

        return $visibility === 'hidden' ? 'hidden' : 'visible';
    }

    private function visibleHeartbeatCacheKey(User $user, ?string $deviceKey, ?string $sessionId): string
    {
        $device = trim((string) ($deviceKey ?: $sessionId ?: 'unknown'));

        return 'staff_presence_visible:'.$user->id.':'.sha1($device);
    }
}
