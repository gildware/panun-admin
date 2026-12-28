<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Entities\StaffActivityLog;
use Modules\AdminModule\Entities\StaffEngagementBucket;
use Modules\UserManagement\Entities\User;

class StaffEngagementService
{
    private const BUCKET_SECONDS = StaffEngagementBucket::BUCKET_MINUTES * 60;

    public function __construct(
        private readonly EmployeeShiftService $shiftService,
        private readonly ImpersonationService $impersonation,
    ) {}

    /**
     * Floor any timestamp to its 15-minute bucket boundary in IST, returned in DB timezone.
     */
    public static function bucketStartFor(Carbon $moment): Carbon
    {
        $ist = $moment->copy()->timezone(EmployeeShiftService::TIMEZONE);
        $flooredMinute = intdiv((int) $ist->minute, StaffEngagementBucket::BUCKET_MINUTES)
            * StaffEngagementBucket::BUCKET_MINUTES;

        return EmployeeShiftService::toDbTime(
            $ist->copy()->setTime((int) $ist->hour, $flooredMinute, 0)
        );
    }

    /**
     * Roll up per-heartbeat engagement telemetry into the user's 15-minute bucket.
     *
     * @param  array<string, mixed>  $telemetry
     */
    public function recordHeartbeatTelemetry(
        User $user,
        string $displayStatus,
        array $telemetry,
        ?Carbon $now = null
    ): void {
        if ($this->impersonation->isActive() || ! Schema::hasTable('staff_engagement_buckets')) {
            return;
        }

        $now ??= now();
        $bucketStart = self::bucketStartFor($now);
        $uid = (string) $user->id;

        $intervalSec = max(0, min(120, (int) ($telemetry['server_delta_seconds'] ?? $telemetry['interval_seconds'] ?? 45)));
        $deviceDeltaSec = max(0, min(120, (int) ($telemetry['device_delta_seconds'] ?? $intervalSec)));
        $deviceType = strtolower((string) ($telemetry['device_type'] ?? 'desktop'));
        $isMobileDevice = $deviceType === 'mobile';
        $isSpoofHit = ! empty($telemetry['is_desktop_mode_spoof']) ? 1 : 0;

        $addOnline = $displayStatus === StaffPresenceService::STATUS_ONLINE ? $intervalSec : 0;
        $addBg = $displayStatus === StaffPresenceService::STATUS_BACKGROUND ? $intervalSec : 0;
        $addIdle = $displayStatus === StaffPresenceService::STATUS_IDLE ? $intervalSec : 0;
        $addDesktop = ($displayStatus !== StaffPresenceService::STATUS_OFFLINE && ! $isMobileDevice) ? $deviceDeltaSec : 0;
        $addMobile = ($displayStatus !== StaffPresenceService::STATUS_OFFLINE && $isMobileDevice) ? $deviceDeltaSec : 0;

        $mouseMoves = max(0, min(5000, (int) ($telemetry['mouse_moves'] ?? 0)));
        $mouseDistancePx = max(0, min(500000, (int) ($telemetry['mouse_distance_px'] ?? 0)));
        $meaningfulClicks = max(0, min(2000, (int) ($telemetry['meaningful_clicks'] ?? 0)));
        $deadClicks = max(0, min(2000, (int) ($telemetry['dead_clicks'] ?? 0)));
        $keystrokes = max(0, min(10000, (int) ($telemetry['keystrokes'] ?? 0)));
        $scrolls = max(0, min(5000, (int) ($telemetry['scrolls'] ?? 0)));
        $touchEvents = max(0, min(5000, (int) ($telemetry['touch_events'] ?? 0)));
        $tabSwitches = max(0, min(500, (int) ($telemetry['tab_switches'] ?? 0)));
        $routeChanges = max(0, min(200, (int) ($telemetry['route_changes'] ?? 0)));
        $sameUrlSeconds = max(0, min(65000, (int) ($telemetry['same_url_seconds'] ?? 0)));
        $nearCutoffResets = max(0, min(50, (int) ($telemetry['near_cutoff_resets'] ?? 0)));
        $hasDeviceCols = Schema::hasColumn('staff_engagement_buckets', 'desktop_seconds');

        $urlPath = isset($telemetry['url_path']) ? trim((string) $telemetry['url_path']) : '';
        $cleanPath = $urlPath !== ''
            ? Str::limit(trim((string) (parse_url($urlPath, PHP_URL_PATH) ?: $urlPath)), 255, '')
            : null;

        $shiftContext = $this->shiftService->shiftContextAt($user, $now);

        $bucket = StaffEngagementBucket::query()
            ->where('user_id', $uid)
            ->where('bucket_start', $bucketStart)
            ->first();

        if (! $bucket) {
            try {
                $createData = [
                    'user_id' => $uid,
                    'bucket_start' => $bucketStart,
                    'shift_context' => $shiftContext,
                    'online_seconds' => min(self::BUCKET_SECONDS, $addOnline),
                    'background_seconds' => min(self::BUCKET_SECONDS, $addBg),
                    'idle_seconds' => min(self::BUCKET_SECONDS, $addIdle),
                    'mouse_moves' => $mouseMoves,
                    'mouse_distance_px' => $mouseDistancePx,
                    'meaningful_clicks' => $meaningfulClicks,
                    'dead_clicks' => $deadClicks,
                    'keystrokes' => $keystrokes,
                    'scrolls' => $scrolls,
                    'tab_switches' => $tabSwitches,
                    'route_changes' => $routeChanges,
                    'max_same_url_seconds' => $sameUrlSeconds,
                    'near_cutoff_resets' => $nearCutoffResets,
                    'urls_seen' => $cleanPath ? [$cleanPath] : [],
                    'last_url_path' => $cleanPath,
                ];
                if ($hasDeviceCols) {
                    $createData['desktop_seconds'] = min(self::BUCKET_SECONDS, $addDesktop);
                    $createData['mobile_seconds'] = min(self::BUCKET_SECONDS, $addMobile);
                    $createData['touch_events'] = $touchEvents;
                    $createData['desktop_mode_spoof_hits'] = $isSpoofHit;
                }
                StaffEngagementBucket::query()->create($createData);

                return;
            } catch (QueryException) {
                $bucket = StaffEngagementBucket::query()
                    ->where('user_id', $uid)
                    ->where('bucket_start', $bucketStart)
                    ->first();
                if (! $bucket) {
                    return;
                }
            }
        }

        $urls = is_array($bucket->urls_seen) ? $bucket->urls_seen : [];
        if ($cleanPath && ! in_array($cleanPath, $urls, true) && count($urls) < 15) {
            $urls[] = $cleanPath;
        }

        $updateData = [
            'shift_context' => $shiftContext,
            'online_seconds' => min(self::BUCKET_SECONDS, (int) $bucket->online_seconds + $addOnline),
            'background_seconds' => min(self::BUCKET_SECONDS, (int) $bucket->background_seconds + $addBg),
            'idle_seconds' => min(self::BUCKET_SECONDS, (int) $bucket->idle_seconds + $addIdle),
            'mouse_moves' => (int) $bucket->mouse_moves + $mouseMoves,
            'mouse_distance_px' => (int) $bucket->mouse_distance_px + $mouseDistancePx,
            'meaningful_clicks' => (int) $bucket->meaningful_clicks + $meaningfulClicks,
            'dead_clicks' => (int) $bucket->dead_clicks + $deadClicks,
            'keystrokes' => (int) $bucket->keystrokes + $keystrokes,
            'scrolls' => (int) $bucket->scrolls + $scrolls,
            'tab_switches' => min(65000, (int) $bucket->tab_switches + $tabSwitches),
            'route_changes' => min(65000, (int) $bucket->route_changes + $routeChanges),
            'max_same_url_seconds' => max((int) $bucket->max_same_url_seconds, $sameUrlSeconds),
            'near_cutoff_resets' => min(65000, (int) $bucket->near_cutoff_resets + $nearCutoffResets),
            'urls_seen' => $urls,
            'last_url_path' => $cleanPath ?: $bucket->last_url_path,
        ];
        if ($hasDeviceCols) {
            $updateData['desktop_seconds'] = min(self::BUCKET_SECONDS, (int) $bucket->desktop_seconds + $addDesktop);
            $updateData['mobile_seconds'] = min(self::BUCKET_SECONDS, (int) $bucket->mobile_seconds + $addMobile);
            $updateData['touch_events'] = (int) $bucket->touch_events + $touchEvents;
            $updateData['desktop_mode_spoof_hits'] = min(65000, (int) $bucket->desktop_mode_spoof_hits + $isSpoofHit);
        }

        $bucket->update($updateData);
    }

    /**
     * Batch-analyze real work engagement & anti-fake-presence patterns for a set of users on one day.
     *
     * @param  Collection<int, User>  $users
     * @param  array<string, array<string, mixed>>  $shiftsByUser
     * @param  array<string, list<array<string, mixed>>>  $verifiedCallsByUser
     * @return array<string, array<string, mixed>>
     */
    public function analyzeDayForUsers(
        Collection $users,
        Carbon $dayStart,
        Carbon $dayEnd,
        array $shiftsByUser = [],
        array $verifiedCallsByUser = []
    ): array {
        $userIds = $users->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
        if ($userIds === []) {
            return [];
        }

        $dayStartDb = EmployeeShiftService::toDbTime($dayStart);
        $dayEndDb = EmployeeShiftService::toDbTime($dayEnd);
        $settings = $this->shiftService->settings();
        $bgFlagSeconds = max(300, ((int) $settings->background_flag_minutes) * 60);
        $mobileAlertSeconds = max(60, ((int) ($settings->mobile_shift_alert_minutes ?? 15)) * 60);

        $bucketsByUser = $this->loadBucketsByUser($userIds, $dayStartDb, $dayEndDb);
        $workByUserBucket = $this->loadWorkActionsByUserBucket($userIds, $dayStartDb, $dayEndDb);
        $viewsByUserBucket = $this->loadViewActionsByUserBucket($userIds, $dayStartDb, $dayEndDb);
        $pendingQueues = $this->loadPendingQueuesByUser($userIds);

        $results = [];
        foreach ($userIds as $uid) {
            $shift = $shiftsByUser[$uid] ?? null;
            $results[$uid] = $this->evaluateUserDay(
                uid: $uid,
                rawBuckets: $bucketsByUser->get($uid, collect()),
                workByBucket: $workByUserBucket[$uid] ?? [],
                viewsByBucket: $viewsByUserBucket[$uid] ?? [],
                callIntervals: $verifiedCallsByUser[$uid] ?? [],
                shift: $shift,
                pendingQueue: $pendingQueues[$uid] ?? ['followups' => 0, 'wrapups' => 0, 'total' => 0],
                bgFlagSeconds: $bgFlagSeconds,
                mobileAlertSeconds: $mobileAlertSeconds,
                dayStart: $dayStart,
                dayEnd: $dayEnd,
            );
        }

        return $results;
    }

    /**
     * Single-user convenience wrapper for EmployeeDayTimelineService.
     *
     * @param  array<string, mixed>|null  $shift
     * @param  list<array<string, mixed>>  $verifiedCalls
     * @return array<string, mixed>
     */
    public function analyzeDayForUser(
        User $user,
        Carbon $dayStart,
        Carbon $dayEnd,
        ?array $shift = null,
        array $verifiedCalls = []
    ): array {
        $uid = (string) $user->id;
        $map = $this->analyzeDayForUsers(
            collect([$user]),
            $dayStart,
            $dayEnd,
            $shift !== null ? [$uid => $shift] : [],
            [$uid => $verifiedCalls]
        );

        return $map[$uid] ?? $this->emptyUserAnalysis();
    }

    /**
     * Build contiguous visual segments for the 2nd "Work Engagement" timeline strip
     * aligned pixel-for-pixel to [axisStart, axisEnd].
     *
     * @param  array<string, mixed>  $analysis
     * @return list<array<string, mixed>>
     */
    public function buildTimelineSlots(
        array $analysis,
        Carbon $axisStart,
        Carbon $axisEnd,
        Carbon $dayEnd,
        bool $isToday
    ): array {
        $tz = EmployeeShiftService::TIMEZONE;
        $totalSec = max(1, (int) $axisStart->diffInSeconds($axisEnd));
        $bucketsByTs = [];
        foreach (($analysis['buckets'] ?? []) as $b) {
            $bucketsByTs[(int) $b['start_ts']] = $b;
        }

        $cursor = $axisStart->copy();
        $slots = [];

        while ($cursor->lt($axisEnd)) {
            $slotStart = $cursor->copy();
            $slotEnd = $cursor->copy()->addMinutes(StaffEngagementBucket::BUCKET_MINUTES)->min($axisEnd);
            $dur = max(1, (int) $slotStart->diffInSeconds($slotEnd));
            $widthPct = round(($dur / $totalSec) * 100, 4);
            $isFuture = $isToday && $slotStart->gte($dayEnd);

            $bucket = $isFuture ? null : ($bucketsByTs[$slotStart->timestamp] ?? null);

            if ($isFuture || ! $bucket) {
                $state = StaffEngagementBucket::STATE_INACTIVE;
                $css = 'eng-inactive';
                $short = '';
                $zoomLabel = '';
                $infoHtml = sprintf(
                    '<b>%s – %s · %s</b> · No panel engagement recorded in this 15-min window.',
                    e($slotStart->format('g:i A')),
                    e($slotEnd->format('g:i A')),
                    $isFuture ? 'Upcoming' : 'Inactive / Off'
                );
            } else {
                $state = (string) $bucket['state'];
                $css = match ($state) {
                    StaffEngagementBucket::STATE_PRODUCTIVE => 'eng-productive',
                    StaffEngagementBucket::STATE_BROWSING => 'eng-browsing',
                    StaffEngagementBucket::STATE_GHOST_ONLINE => 'eng-ghost',
                    StaffEngagementBucket::STATE_BACKGROUND => 'eng-bg',
                    StaffEngagementBucket::STATE_LOW_SIGNAL => 'eng-low',
                    default => 'eng-inactive',
                };
                $stateLabel = match ($state) {
                    StaffEngagementBucket::STATE_PRODUCTIVE => 'Verified Work',
                    StaffEngagementBucket::STATE_BROWSING => 'Active Review / Browsing',
                    StaffEngagementBucket::STATE_GHOST_ONLINE => 'Ghost Online (Fake-Active Risk)',
                    StaffEngagementBucket::STATE_BACKGROUND => 'Tab Background Only',
                    StaffEngagementBucket::STATE_LOW_SIGNAL => 'Light Activity',
                    default => 'Inactive',
                };
                $short = match ($state) {
                    StaffEngagementBucket::STATE_PRODUCTIVE => $bucket['work_actions'] > 0 ? (string) $bucket['work_actions'] : 'C',
                    StaffEngagementBucket::STATE_GHOST_ONLINE => '!',
                    default => '',
                };
                $zoomLabel = match ($state) {
                    StaffEngagementBucket::STATE_PRODUCTIVE => $bucket['work_actions'] > 0 ? $bucket['work_actions'].' act' : 'Call',
                    StaffEngagementBucket::STATE_BROWSING => $bucket['view_actions'] > 0 ? $bucket['view_actions'].' vw' : 'Browse',
                    StaffEngagementBucket::STATE_GHOST_ONLINE => 'Ghost!',
                    StaffEngagementBucket::STATE_BACKGROUND => 'Bg',
                    StaffEngagementBucket::STATE_LOW_SIGNAL => 'Light',
                    default => '',
                };

                $parts = [
                    sprintf('<b>%d</b> work %s', $bucket['work_actions'], $bucket['work_actions'] === 1 ? 'action' : 'actions'),
                    sprintf('<b>%d</b> record %s', $bucket['view_actions'], $bucket['view_actions'] === 1 ? 'view' : 'views'),
                ];
                if ($bucket['on_call']) {
                    $parts[] = '<b>On verified call</b>';
                }
                if ($bucket['keystrokes'] > 0) {
                    $parts[] = $bucket['keystrokes'].' keys';
                }
                if ($bucket['meaningful_clicks'] > 0) {
                    $parts[] = $bucket['meaningful_clicks'].' clicks';
                }
                if ($bucket['mouse_moves'] > 0) {
                    $parts[] = $bucket['mouse_moves'].' mouse moves';
                }
                if ($bucket['tab_switches'] > 0) {
                    $parts[] = $bucket['tab_switches'].' tab flips';
                }
                if ($bucket['near_cutoff_resets'] > 0) {
                    $parts[] = $bucket['near_cutoff_resets'].' near-idle-cutoff resets';
                }
                if (($bucket['desktop_seconds'] ?? 0) > 0 || ($bucket['mobile_seconds'] ?? 0) > 0) {
                    $devBits = [];
                    if (($bucket['desktop_seconds'] ?? 0) > 0) {
                        $devBits[] = 'Laptop '.$this->formatMinutes((int) $bucket['desktop_seconds']);
                    }
                    if (($bucket['mobile_seconds'] ?? 0) > 0) {
                        $devBits[] = 'Phone '.$this->formatMinutes((int) $bucket['mobile_seconds']);
                    }
                    $parts[] = '<b>'.implode(' / ', $devBits).'</b>';
                }
                if (($bucket['desktop_mode_spoof_hits'] ?? 0) > 0) {
                    $parts[] = '<span style="color:#dc2626;font-weight:700">Phone Desktop-Site Mode</span>';
                }

                $flagNote = '';
                if (! empty($bucket['flags'])) {
                    $flagLabels = array_map(fn (string $f) => self::flagLabel($f), $bucket['flags']);
                    $flagNote = ' · <span style="color:#dc2626;font-weight:700">Pattern: '.e(implode(', ', $flagLabels)).'</span>';
                }

                $pageNote = '';
                $pageLabel = self::formatPageLabel($bucket['last_url_path'] ?? null);
                if ($pageLabel !== null) {
                    $pageNote = ' · Page: <b>'.e($pageLabel).'</b>';
                }

                $infoHtml = sprintf(
                    '<b>%s – %s · %s</b> · %s%s%s',
                    e($slotStart->format('g:i A')),
                    e($slotEnd->format('g:i A')),
                    e($stateLabel),
                    implode(', ', $parts),
                    $flagNote,
                    $pageNote
                );
            }

            $slots[] = [
                'start_ts' => $slotStart->timestamp,
                'end_ts' => $slotEnd->timestamp,
                'width_pct' => $widthPct,
                'state' => $state,
                'css' => $css,
                'short_text' => $short,
                'zoom_label' => $zoomLabel,
                'info_html' => $infoHtml,
                'is_ghost' => $state === StaffEngagementBucket::STATE_GHOST_ONLINE,
            ];

            $cursor = $slotEnd;
        }

        return $slots;
    }

    public static function formatPageLabel(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }
        $clean = trim((string) parse_url(trim($path), PHP_URL_PATH));
        if ($clean === '' || $clean === '/') {
            return null;
        }

        $segments = array_values(array_filter(explode('/', trim($clean, '/'))));
        if ($segments === []) {
            return null;
        }
        if (strtolower($segments[0]) === 'admin') {
            array_shift($segments);
        }
        if ($segments === [] || strtolower($segments[0]) === 'dashboard') {
            if (count($segments) <= 1) {
                return 'Dashboard';
            }
            array_shift($segments);
        }

        $first = strtolower($segments[0] ?? '');
        $second = strtolower($segments[1] ?? '');

        if ($first === 'staff-activity') {
            return match ($second) {
                'employee' => 'Staff Timeline',
                'settings' => 'Shift Settings',
                default => 'Shift Board',
            };
        }
        if ($first === 'lead' || $first === 'leads') {
            return (isset($segments[1]) && ctype_digit($segments[1])) ? 'Lead #'.$segments[1] : 'Leads';
        }
        if ($first === 'booking' || $first === 'bookings') {
            return $second === 'details' ? 'Booking Details' : 'Bookings';
        }
        if ($first === 'calls' || $first === 'call') {
            return (isset($segments[1]) && ctype_digit($segments[1])) ? 'Call #'.$segments[1] : 'Calls';
        }
        if ($first === 'social-inbox' || $first === 'whatsapp') {
            return 'WhatsApp Inbox';
        }
        if ($first === 'training') {
            return 'Training';
        }

        // Drop UUIDs, long hex tokens, or pure numeric IDs so raw identifiers never leak into UI
        $readable = array_values(array_filter($segments, function (string $seg): bool {
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f-]{12,}$/i', $seg)) {
                return false;
            }
            if (preg_match('/^[0-9a-f]{16,}$/i', $seg) || ctype_digit($seg)) {
                return false;
            }

            return true;
        }));

        if ($readable === []) {
            return 'Admin Panel';
        }

        $picked = array_slice($readable, 0, 2);
        $words = array_map(
            fn (string $s) => ucwords(str_replace(['-', '_'], ' ', $s)),
            $picked
        );

        return implode(' · ', $words);
    }

    public static function flagLabel(string $flag): string
    {
        return match ($flag) {
            'mouse_jiggle' => 'Mouse-only keep-alive',
            'tab_ping_pong' => 'Tab ping-pong',
            'idle_cutoff_gaming' => 'Idle-timer gaming',
            'parked_page' => 'Parked on one page',
            'zero_output_online' => 'Online with 0 work',
            default => ucfirst(str_replace('_', ' ', $flag)),
        };
    }

    /**
     * @param  Collection<int, StaffEngagementBucket>  $rawBuckets
     * @param  array<int, array{total: int, breakdown: array<string, int>}>  $workByBucket
     * @param  array<int, int>  $viewsByBucket
     * @param  list<array<string, mixed>>  $callIntervals
     * @param  array<string, mixed>|null  $shift
     * @param  array{followups: int, wrapups: int, total: int}  $pendingQueue
     * @return array<string, mixed>
     */
    private function evaluateUserDay(
        string $uid,
        Collection $rawBuckets,
        array $workByBucket,
        array $viewsByBucket,
        array $callIntervals,
        ?array $shift,
        array $pendingQueue,
        int $bgFlagSeconds,
        int $mobileAlertSeconds,
        Carbon $dayStart,
        Carbon $dayEnd
    ): array {
        $tz = EmployeeShiftService::TIMEZONE;

        // Collect all 15-min bucket start timestamps that have either telemetry, work, views, or calls
        $bucketMap = [];
        foreach ($rawBuckets as $b) {
            $bStartIst = $b->bucket_start->copy()->timezone($tz);
            $ts = $bStartIst->timestamp;
            $bucketMap[$ts] = [
                'start' => $bStartIst,
                'online_seconds' => (int) $b->online_seconds,
                'background_seconds' => (int) $b->background_seconds,
                'idle_seconds' => (int) $b->idle_seconds,
                'desktop_seconds' => (int) ($b->desktop_seconds ?? 0),
                'mobile_seconds' => (int) ($b->mobile_seconds ?? 0),
                'mouse_moves' => (int) $b->mouse_moves,
                'mouse_distance_px' => (int) $b->mouse_distance_px,
                'meaningful_clicks' => (int) $b->meaningful_clicks,
                'dead_clicks' => (int) $b->dead_clicks,
                'keystrokes' => (int) $b->keystrokes,
                'scrolls' => (int) $b->scrolls,
                'touch_events' => (int) ($b->touch_events ?? 0),
                'tab_switches' => (int) $b->tab_switches,
                'route_changes' => (int) $b->route_changes,
                'max_same_url_seconds' => (int) $b->max_same_url_seconds,
                'near_cutoff_resets' => (int) $b->near_cutoff_resets,
                'desktop_mode_spoof_hits' => (int) ($b->desktop_mode_spoof_hits ?? 0),
                'urls_seen' => is_array($b->urls_seen) ? $b->urls_seen : [],
                'last_url_path' => $b->last_url_path,
            ];
        }

        foreach (array_keys($workByBucket) as $ts) {
            if (! isset($bucketMap[$ts])) {
                $bucketMap[$ts] = $this->blankBucketMetrics(Carbon::createFromTimestamp($ts, $tz));
            }
        }
        foreach (array_keys($viewsByBucket) as $ts) {
            if (! isset($bucketMap[$ts])) {
                $bucketMap[$ts] = $this->blankBucketMetrics(Carbon::createFromTimestamp($ts, $tz));
            }
        }
        foreach ($callIntervals as $c) {
            $cStartTs = max($dayStart->timestamp, (int) ($c['start'] ?? 0));
            $cEndTs = min($dayEnd->timestamp, (int) ($c['end'] ?? 0));
            if ($cEndTs <= $cStartTs) {
                continue;
            }
            $slotTs = $this->floorTimestampToBucket($cStartTs, $tz);
            while ($slotTs < $cEndTs) {
                if (! isset($bucketMap[$slotTs])) {
                    $bucketMap[$slotTs] = $this->blankBucketMetrics(Carbon::createFromTimestamp($slotTs, $tz));
                }
                $slotTs += self::BUCKET_SECONDS;
            }
        }

        ksort($bucketMap);

        $evaluatedBuckets = [];
        $totals = [
            'work_actions' => 0,
            'view_actions' => 0,
            'online_seconds' => 0,
            'background_seconds' => 0,
            'desktop_seconds' => 0,
            'mobile_seconds' => 0,
            'on_shift_desktop_seconds' => 0,
            'on_shift_mobile_seconds' => 0,
            'productive_seconds' => 0,
            'browsing_seconds' => 0,
            'low_signal_seconds' => 0,
            'ghost_online_seconds' => 0,
            'background_heavy_seconds' => 0,
            'on_shift_measured_seconds' => 0,
            'on_shift_weighted_seconds' => 0.0,
            'tab_switches' => 0,
            'ghost_tab_switches' => 0,
            'keystrokes' => 0,
            'meaningful_clicks' => 0,
            'mouse_moves' => 0,
            'touch_events' => 0,
            'near_cutoff_resets' => 0,
            'desktop_mode_spoof_hits' => 0,
            'mouse_jiggle_buckets' => 0,
            'tab_ping_pong_buckets' => 0,
            'parked_buckets' => 0,
            'cutoff_gaming_buckets' => 0,
            'ghost_buckets' => 0,
        ];

        $ghostWindows = [];
        $consecutiveTrainingBuckets = 0;

        foreach ($bucketMap as $ts => $m) {
            $bStart = $m['start'];
            $bEnd = $bStart->copy()->addMinutes(StaffEngagementBucket::BUCKET_MINUTES);
            $workEntry = $workByBucket[$ts] ?? ['total' => 0, 'breakdown' => []];
            $workActions = (int) $workEntry['total'];
            $viewActions = (int) ($viewsByBucket[$ts] ?? 0);
            $onCall = $this->bucketOverlapsAnyCall($ts, $ts + self::BUCKET_SECONDS, $callIntervals);

            $inShift = $shift && ! empty($shift['is_scheduled'])
                ? EmployeeShiftService::doesIntervalOverlapShift($shift, $bStart, $bEnd)
                : true;

            $isTrainingPage = $this->isTrainingOrReadingPath($m['urls_seen'], $m['last_url_path']);
            $uniqueUrls = count($m['urls_seen']);
            $onlineSec = (int) $m['online_seconds'];
            $bgSec = (int) $m['background_seconds'];

            // Issue #4: Cap passive reading credit on /training, /guide, /knowledge pages
            // Require genuine reading interaction (scrolls/clicks/navigation) AND max 2 consecutive buckets (30m)
            $hasActiveReadingSignal = ($m['scrolls'] >= 3 || $m['meaningful_clicks'] >= 2 || $uniqueUrls >= 2);
            $trainingCreditAllowed = $isTrainingPage && $onlineSec >= 120 && $hasActiveReadingSignal && $consecutiveTrainingBuckets < 2;
            if ($isTrainingPage && $workActions === 0 && ! $onCall) {
                $consecutiveTrainingBuckets++;
            } else {
                $consecutiveTrainingBuckets = 0;
            }

            $flags = [];
            $state = StaffEngagementBucket::STATE_INACTIVE;

            // Evaluate behavioral anomaly flags whenever 5+ min online
            $hasGamingSignals = false;
            if ($onlineSec >= 300) {
                if ($m['mouse_moves'] >= 10 && $m['meaningful_clicks'] <= 1 && $m['keystrokes'] === 0 && $viewActions === 0) {
                    $flags[] = 'mouse_jiggle';
                    $hasGamingSignals = true;
                }
                if ($m['tab_switches'] >= 6 && $viewActions === 0 && $m['keystrokes'] < 5) {
                    $flags[] = 'tab_ping_pong';
                    $hasGamingSignals = true;
                }
                if ($m['near_cutoff_resets'] >= 2 && $m['keystrokes'] < 5 && $viewActions === 0) {
                    $flags[] = 'idle_cutoff_gaming';
                    $hasGamingSignals = true;
                }
                if ($m['max_same_url_seconds'] >= 900 && $m['meaningful_clicks'] <= 1 && $m['keystrokes'] === 0 && $viewActions === 0 && ! $trainingCreditAllowed) {
                    $flags[] = 'parked_page';
                }
                if ($onlineSec >= 600 && $viewActions === 0 && $m['keystrokes'] === 0 && $m['meaningful_clicks'] <= 1 && ! $trainingCreditAllowed) {
                    $flags[] = 'zero_output_online';
                }
            }

            // Issue #7: 1 minor work action across a 10+ min online window cannot hide blatant ghost/gaming signals
            // or automatically earn 100% Productive weight without supporting views/typing
            if ($onCall || $workActions >= 2) {
                $flags = [];
                $state = StaffEngagementBucket::STATE_PRODUCTIVE;
            } elseif ($workActions === 1) {
                if ($onlineSec >= 600 && $hasGamingSignals) {
                    // Preserve gaming flags so patterns still trigger; downgrade from 100% Productive to Low Signal
                    $state = StaffEngagementBucket::STATE_LOW_SIGNAL;
                } elseif ($onlineSec >= 600 && $viewActions === 0 && $m['keystrokes'] < 10) {
                    $flags = [];
                    $state = StaffEngagementBucket::STATE_BROWSING;
                } else {
                    $flags = [];
                    $state = StaffEngagementBucket::STATE_PRODUCTIVE;
                }
            } elseif ($viewActions >= 2
                || $m['keystrokes'] >= 15
                || ($m['meaningful_clicks'] >= 4 && $uniqueUrls >= 2)
                || $trainingCreditAllowed) {
                $flags = [];
                $state = StaffEngagementBucket::STATE_BROWSING;
            } elseif ($onlineSec >= 300) {
                $state = $flags !== []
                    ? StaffEngagementBucket::STATE_GHOST_ONLINE
                    : StaffEngagementBucket::STATE_LOW_SIGNAL;
            } elseif ($bgSec >= 600 && $workActions === 0) {
                $state = StaffEngagementBucket::STATE_BACKGROUND;
            } elseif ($onlineSec >= 60 || $viewActions >= 1 || $bgSec >= 120) {
                $state = StaffEngagementBucket::STATE_LOW_SIGNAL;
            }

            // Effective duration credited to this bucket
            $measuredSec = max($onlineSec + $bgSec, ($workActions > 0 || $onCall) ? 300 : 0);
            $measuredSec = min(self::BUCKET_SECONDS, $measuredSec);

            $totals['work_actions'] += $workActions;
            $totals['view_actions'] += $viewActions;
            $totals['online_seconds'] += $onlineSec;
            $totals['background_seconds'] += $bgSec;
            $totals['desktop_seconds'] += (int) ($m['desktop_seconds'] ?? 0);
            $totals['mobile_seconds'] += (int) ($m['mobile_seconds'] ?? 0);
            $totals['tab_switches'] += (int) $m['tab_switches'];
            $totals['keystrokes'] += (int) $m['keystrokes'];
            $totals['meaningful_clicks'] += (int) $m['meaningful_clicks'];
            $totals['mouse_moves'] += (int) $m['mouse_moves'];
            $totals['touch_events'] += (int) ($m['touch_events'] ?? 0);
            $totals['near_cutoff_resets'] += (int) $m['near_cutoff_resets'];
            $totals['desktop_mode_spoof_hits'] += (int) ($m['desktop_mode_spoof_hits'] ?? 0);

            if ($inShift) {
                $totals['on_shift_desktop_seconds'] += (int) ($m['desktop_seconds'] ?? 0);
                $totals['on_shift_mobile_seconds'] += (int) ($m['mobile_seconds'] ?? 0);
                match ($state) {
                    StaffEngagementBucket::STATE_PRODUCTIVE => $totals['productive_seconds'] += $measuredSec,
                    StaffEngagementBucket::STATE_BROWSING => $totals['browsing_seconds'] += $measuredSec,
                    StaffEngagementBucket::STATE_LOW_SIGNAL => $totals['low_signal_seconds'] += $measuredSec,
                    StaffEngagementBucket::STATE_GHOST_ONLINE => $totals['ghost_online_seconds'] += $onlineSec,
                    StaffEngagementBucket::STATE_BACKGROUND => $totals['background_heavy_seconds'] += $bgSec,
                    default => null,
                };

                if ($measuredSec > 0 && $state !== StaffEngagementBucket::STATE_INACTIVE) {
                    $weight = match ($state) {
                        StaffEngagementBucket::STATE_PRODUCTIVE => 1.0,
                        StaffEngagementBucket::STATE_BROWSING => 0.8,
                        StaffEngagementBucket::STATE_LOW_SIGNAL => 0.4,
                        default => 0.0,
                    };
                    $totals['on_shift_measured_seconds'] += $measuredSec;
                    $totals['on_shift_weighted_seconds'] += ($measuredSec * $weight);
                }

                if ($flags !== [] && in_array($state, [StaffEngagementBucket::STATE_GHOST_ONLINE, StaffEngagementBucket::STATE_LOW_SIGNAL], true)) {
                    if (in_array('mouse_jiggle', $flags, true)) {
                        $totals['mouse_jiggle_buckets']++;
                    }
                    if (in_array('tab_ping_pong', $flags, true)) {
                        $totals['tab_ping_pong_buckets']++;
                        $totals['ghost_tab_switches'] += (int) $m['tab_switches'];
                    }
                    if (in_array('parked_page', $flags, true)) {
                        $totals['parked_buckets']++;
                    }
                    if (in_array('idle_cutoff_gaming', $flags, true)) {
                        $totals['cutoff_gaming_buckets']++;
                    }
                }

                if ($state === StaffEngagementBucket::STATE_GHOST_ONLINE) {
                    $totals['ghost_buckets']++;
                    if (! in_array('tab_ping_pong', $flags, true)) {
                        $totals['ghost_tab_switches'] += (int) $m['tab_switches'];
                    }

                    $ghostWindows[] = [
                        'start_ts' => $ts,
                        'end_ts' => $bEnd->timestamp,
                        'window_label' => $bStart->format('h:i A').' – '.$bEnd->format('h:i A'),
                        'online_seconds' => $onlineSec,
                        'mouse_moves' => (int) $m['mouse_moves'],
                        'tab_switches' => (int) $m['tab_switches'],
                        'near_cutoff_resets' => (int) $m['near_cutoff_resets'],
                        'flags' => $flags,
                        'last_url_path' => $m['last_url_path'],
                    ];
                }
            }

            $evaluatedBuckets[] = [
                'start_ts' => $ts,
                'end_ts' => $bEnd->timestamp,
                'in_shift' => $inShift,
                'state' => $state,
                'flags' => $flags,
                'work_actions' => $workActions,
                'work_breakdown' => $workEntry['breakdown'],
                'view_actions' => $viewActions,
                'on_call' => $onCall,
                'online_seconds' => $onlineSec,
                'background_seconds' => $bgSec,
                'desktop_seconds' => (int) ($m['desktop_seconds'] ?? 0),
                'mobile_seconds' => (int) ($m['mobile_seconds'] ?? 0),
                'mouse_moves' => (int) $m['mouse_moves'],
                'meaningful_clicks' => (int) $m['meaningful_clicks'],
                'dead_clicks' => (int) $m['dead_clicks'],
                'keystrokes' => (int) $m['keystrokes'],
                'scrolls' => (int) $m['scrolls'],
                'touch_events' => (int) ($m['touch_events'] ?? 0),
                'tab_switches' => (int) $m['tab_switches'],
                'near_cutoff_resets' => (int) $m['near_cutoff_resets'],
                'desktop_mode_spoof_hits' => (int) ($m['desktop_mode_spoof_hits'] ?? 0),
                'max_same_url_seconds' => (int) $m['max_same_url_seconds'],
                'unique_urls' => $uniqueUrls,
                'last_url_path' => $m['last_url_path'],
            ];
        }

        // Detect day-level named behavioral patterns
        $patterns = [];

        if ($totals['mouse_jiggle_buckets'] >= 2 || ($totals['mouse_jiggle_buckets'] >= 1 && $totals['ghost_online_seconds'] >= 900)) {
            $patterns[] = [
                'key' => StaffEngagementBucket::PATTERN_MOUSE_JIGGLER,
                'label' => 'Mouse-only keep-alive',
                'tone' => 'bad',
                'detail' => sprintf(
                    '%d window(s) (%s) with mouse movement but 0 keystrokes, 0 record views, and 0 work actions.',
                    $totals['mouse_jiggle_buckets'],
                    $this->formatMinutes($totals['ghost_online_seconds'])
                ),
            ];
        }

        if ($totals['cutoff_gaming_buckets'] >= 1 || $totals['near_cutoff_resets'] >= 3) {
            $patterns[] = [
                'key' => StaffEngagementBucket::PATTERN_IDLE_CUTOFF_GAMING,
                'label' => 'Idle-timer gaming',
                'tone' => 'bad',
                'detail' => sprintf(
                    '%d interaction(s) triggered right before the idle cutoff without keystrokes or work.',
                    $totals['near_cutoff_resets']
                ),
            ];
        }

        if ($totals['tab_ping_pong_buckets'] >= 2 || $totals['ghost_tab_switches'] >= 12) {
            $patterns[] = [
                'key' => StaffEngagementBucket::PATTERN_TAB_PING_PONG,
                'label' => 'Tab switching without work',
                'tone' => 'warn',
                'detail' => sprintf(
                    '%d tab switches across zero-work online windows.',
                    max($totals['ghost_tab_switches'], $totals['tab_switches'])
                ),
            ];
        }

        if ($totals['parked_buckets'] >= 2) {
            $patterns[] = [
                'key' => StaffEngagementBucket::PATTERN_PARKED_SCREEN,
                'label' => 'Parked on one page',
                'tone' => 'warn',
                'detail' => sprintf(
                    '%d window(s) parked on the same screen with no typing or clicks.',
                    $totals['parked_buckets']
                ),
            ];
        }

        if ($totals['ghost_online_seconds'] >= 1800 && $pendingQueue['total'] > 0) {
            $patterns[] = [
                'key' => StaffEngagementBucket::PATTERN_GHOST_WITH_QUEUE,
                'label' => 'Ghost online with queue waiting',
                'tone' => 'bad',
                'detail' => sprintf(
                    '%s online with 0 work while %d follow-up(s) and %d call wrap-up(s) were pending.',
                    $this->formatMinutes($totals['ghost_online_seconds']),
                    $pendingQueue['followups'],
                    $pendingQueue['wrapups']
                ),
            ];
        }

        if ($totals['background_heavy_seconds'] >= $bgFlagSeconds) {
            $patterns[] = [
                'key' => StaffEngagementBucket::PATTERN_HEAVY_BACKGROUND,
                'label' => 'Extended background tab',
                'tone' => 'warn',
                'detail' => sprintf(
                    '%s spent in hidden background tab with 0 work actions.',
                    $this->formatMinutes($totals['background_heavy_seconds'])
                ),
            ];
        }

        if ($totals['desktop_mode_spoof_hits'] >= 2) {
            $patterns[] = [
                'key' => StaffEngagementBucket::PATTERN_MOBILE_DESKTOP_SPOOF,
                'label' => 'Phone using Desktop Site mode',
                'tone' => 'bad',
                'detail' => sprintf(
                    'Detected %d heartbeat(s) from a touch/phone screen requesting Desktop Site mode.',
                    $totals['desktop_mode_spoof_hits']
                ),
            ];
        }

        $isShiftTracked = ! $shift || (! empty($shift['is_scheduled']) && ! empty($shift['require_panel_login']));
        if ($isShiftTracked && $totals['on_shift_mobile_seconds'] >= $mobileAlertSeconds) {
            $noLaptopOnShift = $totals['on_shift_desktop_seconds'] === 0;
            if ($noLaptopOnShift || $totals['on_shift_mobile_seconds'] > $totals['on_shift_desktop_seconds']) {
                $patterns[] = [
                    'key' => StaffEngagementBucket::PATTERN_MOBILE_ONLY_SHIFT,
                    'label' => $noLaptopOnShift ? 'Phone-only on shift' : 'Heavy phone use on shift',
                    'tone' => $noLaptopOnShift ? 'bad' : 'warn',
                    'detail' => sprintf(
                        'Logged %s from Phone and %s from Laptop during scheduled shift.',
                        $this->formatMinutes($totals['on_shift_mobile_seconds']),
                        $totals['on_shift_desktop_seconds'] > 0 ? $this->formatMinutes($totals['on_shift_desktop_seconds']) : '0m'
                    ),
                ];
            }
        }

        // Engagement Score (only computed once at least 10 min of measured on-shift time exists)
        $engagementScore = $totals['on_shift_measured_seconds'] >= 600
            ? (int) round(($totals['on_shift_weighted_seconds'] / $totals['on_shift_measured_seconds']) * 100)
            : null;

        $engagementTone = match (true) {
            $engagementScore === null => 'slate',
            $engagementScore >= 75 => 'ok',
            $engagementScore >= 45 => 'warn',
            default => 'bad',
        };

        $onlineHours = $totals['online_seconds'] > 0 ? ($totals['online_seconds'] / 3600) : 0.0;
        $actionsPerHour = $onlineHours >= 0.25 ? round($totals['work_actions'] / $onlineHours, 1) : null;

        return [
            'user_id' => $uid,
            'engagement_score' => $engagementScore,
            'engagement_tone' => $engagementTone,
            'work_actions' => $totals['work_actions'],
            'view_actions' => $totals['view_actions'],
            'actions_per_hour' => $actionsPerHour,
            'productive_seconds' => $totals['productive_seconds'],
            'browsing_seconds' => $totals['browsing_seconds'],
            'ghost_online_seconds' => $totals['ghost_online_seconds'],
            'ghost_online_label' => $totals['ghost_online_seconds'] > 0 ? $this->formatMinutes($totals['ghost_online_seconds']) : '0m',
            'background_heavy_seconds' => $totals['background_heavy_seconds'],
            'desktop_seconds' => $totals['desktop_seconds'],
            'desktop_label' => $totals['desktop_seconds'] > 0 ? $this->formatMinutes($totals['desktop_seconds']) : '0m',
            'mobile_seconds' => $totals['mobile_seconds'],
            'mobile_label' => $totals['mobile_seconds'] > 0 ? $this->formatMinutes($totals['mobile_seconds']) : '0m',
            'on_shift_desktop_seconds' => $totals['on_shift_desktop_seconds'],
            'on_shift_desktop_label' => $totals['on_shift_desktop_seconds'] > 0 ? $this->formatMinutes($totals['on_shift_desktop_seconds']) : '0m',
            'on_shift_mobile_seconds' => $totals['on_shift_mobile_seconds'],
            'on_shift_mobile_label' => $totals['on_shift_mobile_seconds'] > 0 ? $this->formatMinutes($totals['on_shift_mobile_seconds']) : '0m',
            'touch_events' => $totals['touch_events'],
            'desktop_mode_spoof_hits' => $totals['desktop_mode_spoof_hits'],
            'tab_switches' => $totals['tab_switches'],
            'keystrokes' => $totals['keystrokes'],
            'meaningful_clicks' => $totals['meaningful_clicks'],
            'mouse_moves' => $totals['mouse_moves'],
            'near_cutoff_resets' => $totals['near_cutoff_resets'],
            'pending_queue' => $pendingQueue,
            'patterns' => $patterns,
            'primary_pattern' => $patterns[0] ?? null,
            'has_anomaly' => $patterns !== [] || $totals['ghost_online_seconds'] >= 900,
            'ghost_windows' => $ghostWindows,
            'buckets' => $evaluatedBuckets,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyUserAnalysis(): array
    {
        return [
            'user_id' => '',
            'engagement_score' => null,
            'engagement_tone' => 'slate',
            'work_actions' => 0,
            'view_actions' => 0,
            'actions_per_hour' => null,
            'productive_seconds' => 0,
            'browsing_seconds' => 0,
            'ghost_online_seconds' => 0,
            'ghost_online_label' => '0m',
            'background_heavy_seconds' => 0,
            'desktop_seconds' => 0,
            'desktop_label' => '0m',
            'mobile_seconds' => 0,
            'mobile_label' => '0m',
            'on_shift_desktop_seconds' => 0,
            'on_shift_desktop_label' => '0m',
            'on_shift_mobile_seconds' => 0,
            'on_shift_mobile_label' => '0m',
            'touch_events' => 0,
            'desktop_mode_spoof_hits' => 0,
            'tab_switches' => 0,
            'keystrokes' => 0,
            'meaningful_clicks' => 0,
            'mouse_moves' => 0,
            'near_cutoff_resets' => 0,
            'pending_queue' => ['followups' => 0, 'wrapups' => 0, 'total' => 0],
            'patterns' => [],
            'primary_pattern' => null,
            'has_anomaly' => false,
            'ghost_windows' => [],
            'buckets' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function blankBucketMetrics(Carbon $startIst): array
    {
        return [
            'start' => $startIst,
            'online_seconds' => 0,
            'background_seconds' => 0,
            'idle_seconds' => 0,
            'desktop_seconds' => 0,
            'mobile_seconds' => 0,
            'mouse_moves' => 0,
            'mouse_distance_px' => 0,
            'meaningful_clicks' => 0,
            'dead_clicks' => 0,
            'keystrokes' => 0,
            'scrolls' => 0,
            'touch_events' => 0,
            'tab_switches' => 0,
            'route_changes' => 0,
            'max_same_url_seconds' => 0,
            'near_cutoff_resets' => 0,
            'desktop_mode_spoof_hits' => 0,
            'urls_seen' => [],
            'last_url_path' => null,
        ];
    }

    /**
     * @param  list<string>  $userIds
     * @return Collection<string, Collection<int, StaffEngagementBucket>>
     */
    private function loadBucketsByUser(array $userIds, Carbon $dayStartDb, Carbon $dayEndDb): Collection
    {
        if (! Schema::hasTable('staff_engagement_buckets')) {
            return collect();
        }

        return StaffEngagementBucket::query()
            ->whereIn('user_id', $userIds)
            ->whereBetween('bucket_start', [$dayStartDb, $dayEndDb])
            ->orderBy('bucket_start')
            ->get()
            ->groupBy(fn (StaffEngagementBucket $b) => (string) $b->user_id);
    }

    /**
     * Aggregate Tier-A verified business work actions per user per 15-minute bucket.
     *
     * @param  list<string>  $userIds
     * @return array<string, array<int, array{total: int, breakdown: array<string, int>}>>
     */
    private function loadWorkActionsByUserBucket(array $userIds, Carbon $dayStartDb, Carbon $dayEndDb): array
    {
        $tz = EmployeeShiftService::TIMEZONE;
        $map = [];

        $addRows = function (iterable $rows, string $type) use (&$map, $tz): void {
            foreach ($rows as $row) {
                $uid = (string) ($row->uid ?? '');
                if ($uid === '' || empty($row->at)) {
                    continue;
                }
                $ts = $this->floorTimestampToBucket(Carbon::parse($row->at)->timestamp, $tz);
                if (! isset($map[$uid][$ts])) {
                    $map[$uid][$ts] = ['total' => 0, 'breakdown' => []];
                }
                $map[$uid][$ts]['total']++;
                $map[$uid][$ts]['breakdown'][$type] = ($map[$uid][$ts]['breakdown'][$type] ?? 0) + 1;
            }
        };

        $sources = [
            ['table' => 'lead_followups', 'user_col' => 'created_by', 'time_col' => 'created_at', 'type' => 'lead_followup'],
            ['table' => 'booking_followups', 'user_col' => 'created_by', 'time_col' => 'created_at', 'type' => 'booking_followup'],
            ['table' => 'lead_change_logs', 'user_col' => 'changed_by', 'time_col' => 'created_at', 'type' => 'lead_update'],
            ['table' => 'booking_change_logs', 'user_col' => 'changed_by', 'time_col' => 'created_at', 'type' => 'booking_update'],
            ['table' => 'booking_status_histories', 'user_col' => 'changed_by', 'time_col' => 'created_at', 'type' => 'booking_status'],
            ['table' => 'leads', 'user_col' => 'created_by', 'time_col' => 'created_at', 'type' => 'lead_created'],
        ];

        foreach ($sources as $src) {
            if (! Schema::hasTable($src['table'])
                || ! Schema::hasColumn($src['table'], $src['user_col'])
                || ! Schema::hasColumn($src['table'], $src['time_col'])) {
                continue;
            }
            $rows = DB::table($src['table'])
                ->select([$src['user_col'].' as uid', $src['time_col'].' as at'])
                ->whereIn($src['user_col'], $userIds)
                ->whereBetween($src['time_col'], [$dayStartDb, $dayEndDb])
                ->get();
            $addRows($rows, $src['type']);
        }

        $waTable = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        if (Schema::hasTable($waTable) && Schema::hasColumn($waTable, 'sent_by_id')) {
            $rows = DB::table($waTable)
                ->select(['sent_by_id as uid', 'created_at as at'])
                ->where('direction', 'OUT')
                ->whereIn('sent_by_id', $userIds)
                ->whereBetween('created_at', [$dayStartDb, $dayEndDb])
                ->get();
            $addRows($rows, 'whatsapp_reply');
        }

        if (Schema::hasTable('superfone_calls') && Schema::hasColumn('superfone_calls', 'employee_user_id')) {
            $rows = DB::table('superfone_calls')
                ->select(['employee_user_id as uid', 'started_at as at'])
                ->where('outcome', 'answered')
                ->whereIn('employee_user_id', $userIds)
                ->whereBetween('started_at', [$dayStartDb, $dayEndDb])
                ->get();
            $addRows($rows, 'call_answered');
        }

        return $map;
    }

    /**
     * Aggregate Tier-B record views & phone lookups from staff_activity_logs per user per 15-min bucket.
     *
     * @param  list<string>  $userIds
     * @return array<string, array<int, int>>
     */
    private function loadViewActionsByUserBucket(array $userIds, Carbon $dayStartDb, Carbon $dayEndDb): array
    {
        if (! Schema::hasTable('staff_activity_logs')) {
            return [];
        }

        $tz = EmployeeShiftService::TIMEZONE;
        $rows = DB::table('staff_activity_logs')
            ->select(['user_id', 'occurred_at', 'subject_type', 'subject_id', 'event_type'])
            ->whereIn('user_id', $userIds)
            ->whereIn('category', [StaffActivityLog::CATEGORY_VIEW, StaffActivityLog::CATEGORY_LOOKUP])
            ->whereBetween('occurred_at', [$dayStartDb, $dayEndDb])
            ->get();

        $uniqueByBucket = [];
        foreach ($rows as $row) {
            $uid = (string) $row->user_id;
            $ts = $this->floorTimestampToBucket(Carbon::parse($row->occurred_at)->timestamp, $tz);
            // Count unique subject opens per bucket so F5-refreshing the same lead doesn't inflate views
            $key = ($row->subject_type ?: $row->event_type).':'.($row->subject_id ?: uniqid('', true));
            $uniqueByBucket[$uid][$ts][$key] = true;
        }

        $counts = [];
        foreach ($uniqueByBucket as $uid => $buckets) {
            foreach ($buckets as $ts => $keys) {
                $counts[$uid][$ts] = count($keys);
            }
        }

        return $counts;
    }

    /**
     * Load current pending workload per employee so Ghost Online flags know if work was waiting.
     *
     * @param  list<string>  $userIds
     * @return array<string, array{followups: int, wrapups: int, total: int}>
     */
    private function loadPendingQueuesByUser(array $userIds): array
    {
        $queues = [];
        foreach ($userIds as $uid) {
            $queues[$uid] = ['followups' => 0, 'wrapups' => 0, 'total' => 0];
        }

        if (Schema::hasTable('leads')
            && Schema::hasColumn('leads', 'handled_by')
            && Schema::hasColumn('leads', 'next_followup_at')) {
            $rows = DB::table('leads')
                ->selectRaw('handled_by as uid, COUNT(*) as cnt')
                ->whereIn('handled_by', $userIds)
                ->whereNotNull('next_followup_at')
                ->where('next_followup_at', '<=', now())
                ->groupBy('handled_by')
                ->get();
            foreach ($rows as $row) {
                $uid = (string) $row->uid;
                if (isset($queues[$uid])) {
                    $queues[$uid]['followups'] = (int) $row->cnt;
                }
            }
        }

        if (Schema::hasTable('superfone_calls')
            && Schema::hasColumn('superfone_calls', 'employee_user_id')
            && Schema::hasColumn('superfone_calls', 'wrapup_required_at')) {
            $rows = DB::table('superfone_calls')
                ->selectRaw('employee_user_id as uid, COUNT(*) as cnt')
                ->whereIn('employee_user_id', $userIds)
                ->whereNotNull('wrapup_required_at')
                ->whereNull('wrapup_completed_at')
                ->groupBy('employee_user_id')
                ->get();
            foreach ($rows as $row) {
                $uid = (string) $row->uid;
                if (isset($queues[$uid])) {
                    $queues[$uid]['wrapups'] = (int) $row->cnt;
                }
            }
        }

        foreach ($queues as $uid => $q) {
            $queues[$uid]['total'] = $q['followups'] + $q['wrapups'];
        }

        return $queues;
    }

    /**
     * @param  list<array<string, mixed>>  $callIntervals
     */
    private function bucketOverlapsAnyCall(int $bucketStartTs, int $bucketEndTs, array $callIntervals): bool
    {
        foreach ($callIntervals as $c) {
            $cStart = (int) ($c['start'] ?? 0);
            $cEnd = (int) ($c['end'] ?? 0);
            if ($cEnd > $bucketStartTs && $cStart < $bucketEndTs) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $urlsSeen
     */
    private function isTrainingOrReadingPath(array $urlsSeen, ?string $lastUrlPath): bool
    {
        $paths = $urlsSeen;
        if ($lastUrlPath) {
            $paths[] = $lastUrlPath;
        }
        foreach ($paths as $p) {
            $lower = strtolower((string) $p);
            if (str_contains($lower, '/training') || str_contains($lower, '/knowledge') || str_contains($lower, '/guide')) {
                return true;
            }
        }

        return false;
    }

    private function floorTimestampToBucket(int $ts, string $tz): int
    {
        $c = Carbon::createFromTimestamp($ts, $tz);
        $min = intdiv((int) $c->minute, StaffEngagementBucket::BUCKET_MINUTES) * StaffEngagementBucket::BUCKET_MINUTES;

        return $c->setTime((int) $c->hour, $min, 0)->timestamp;
    }

    private function formatMinutes(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }
        $hours = intdiv($seconds, 3600);
        $mins = intdiv($seconds % 3600, 60);

        return $hours > 0 ? ($hours.'h '.$mins.'m') : ($mins.'m');
    }
}
