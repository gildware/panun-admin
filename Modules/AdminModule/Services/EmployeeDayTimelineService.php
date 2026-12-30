<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\StaffActivityLog;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Entities\SuperfoneCallPanelAudit;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\LeadChangeLog;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;

class EmployeeDayTimelineService
{
    public function __construct(
        private readonly EmployeeShiftService $shiftService,
        private readonly StaffPresenceService $presenceService,
        private readonly CallPanelAuditService $callAuditService,
        private readonly ?StaffCallCoverageService $callCoverageService = null,
        private readonly ?StaffEngagementService $engagementService = null,
    ) {}

    private function callCoverage(): StaffCallCoverageService
    {
        return $this->callCoverageService ?? app(StaffCallCoverageService::class);
    }

    private function engagement(): StaffEngagementService
    {
        return $this->engagementService ?? app(StaffEngagementService::class);
    }

    /**
     * Build the exact Gantt timeline, KPIs, call pins, and filterable activity stream for one employee on one day.
     *
     * @return array<string, mixed>
     */
    public function build(User $user, Carbon $date, bool $includeManagerDiagnostics = true): array
    {
        $tz = EmployeeShiftService::TIMEZONE;
        $now = now($tz);
        $day = $date->copy()->timezone($tz);
        $isToday = $day->isToday();
        $dayStart = $day->copy()->startOfDay();
        $dayEnd = $isToday ? $now->copy() : $day->copy()->endOfDay();

        $shift = $this->shiftService->resolveShiftForUser($user, $day);
        $uid = (string) $user->id;

        $dayStartDb = EmployeeShiftService::toDbTime($dayStart);
        $dayEndDb = EmployeeShiftService::toDbTime($dayEnd);

        // 1. Load presence periods overlapping this day
        $periods = StaffPresencePeriod::query()
            ->where('user_id', $uid)
            ->where('started_at', '<=', $dayEndDb)
            ->where(function ($q) use ($dayStartDb) {
                $q->where('ended_at', '>=', $dayStartDb)->orWhereNull('ended_at');
            })
            ->orderBy('started_at')
            ->get();

        // 2. Load answered Superfone calls for this employee on this day (+ audit any missing)
        $calls = collect();
        if (Schema::hasTable('superfone_calls')) {
            $calls = SuperfoneCall::query()
                ->where('employee_user_id', $uid)
                ->where('outcome', 'answered')
                ->whereBetween('started_at', [$dayStartDb, $dayEndDb])
                ->with(['panelAudit', 'lead:id,name,phone_number'])
                ->orderBy('started_at')
                ->get();

            foreach ($calls as $call) {
                if (! $call->panelAudit) {
                    $audit = $this->callAuditService->auditCall($call);
                    if ($audit) {
                        $call->setRelation('panelAudit', $audit);
                    }
                }
            }
        }

        // 3. Load view/lookup/auth logs for this day
        $activityLogs = Schema::hasTable('staff_activity_logs')
            ? StaffActivityLog::query()
                ->where('user_id', $uid)
                ->whereBetween('occurred_at', [$dayStartDb, $dayEndDb])
                ->orderBy('occurred_at')
                ->limit(400)
                ->get()
            : collect();

        // 4. Determine Gantt visual axis range (default 08:00–22:00, auto-expanding if shift or activity falls outside)
        [$axisStart, $axisEnd, $totalAxisSeconds] = $this->resolveDayAxis($day, $dayStart, $dayEnd, $isToday, $now, $shift, $periods);

        // Shift bracket(s) position on the Gantt axis (supports split shifts cleanly)
        $shiftWindows = EmployeeShiftService::shiftWindows($shift);
        [$shiftBracket, $shiftBrackets] = $this->buildShiftBrackets($shift, $axisStart, $axisEnd, $totalAxisSeconds);

        // 5. Build exact Gantt segments (partitioned cleanly with no gaps & exact 100% width)
        $verifiedCalls = $this->callCoverage()->verifiedCallIntervalsForUser($user, $dayStart, $dayEnd);
        $segments = $this->buildGanttSegments($user, $periods, $shift, $axisStart, $axisEnd, $dayEnd, $isToday, $verifiedCalls, $includeManagerDiagnostics);

        // 6. Build Call Pins positioned along the Gantt axis
        $callPins = [];
        $checkedLiveCount = 0;
        $offlineCallsCount = 0;

        foreach ($calls as $call) {
            $cStart = ($call->answered_at ?? $call->started_at ?? $call->created_at)->copy()->timezone($tz);
            $audit = $call->panelAudit;
            $status = $audit?->audit_status ?? SuperfoneCallPanelAudit::STATUS_PANEL_OPEN_NOT_VIEWED;
            $meta = SuperfoneCallPanelAudit::statusMeta($status);

            if ($audit?->isCheckedLive()) {
                $checkedLiveCount++;
            }
            if ($status === SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL) {
                $offlineCallsCount++;
            }

            $pinTone = match ($meta['tone']) {
                'ok' => 'ok',
                'bad' => 'bad',
                default => 'warn',
            };
            $pinChar = match ($pinTone) {
                'ok' => 'C',
                'bad' => '!',
                default => '?',
            };

            $clampedTime = $cStart->copy()->max($axisStart)->min($axisEnd);
            $leftPct = round(($axisStart->diffInSeconds($clampedTime) / $totalAxisSeconds) * 100, 4);

            $subjectLabel = $call->lead_id
                ? 'Lead #'.$call->lead_id
                : ($call->booking_id ? 'Booking #'.$call->booking_id : ($call->customer_phone ?: 'Unknown'));

            $dwellText = ($audit && $audit->dwell_seconds > 0)
                ? ' (dwell '.$this->presenceService->formatDuration((int) $audit->dwell_seconds).')'
                : '';

            $surfaceLabel = match ($audit?->matched_surface) {
                'lead_page' => 'Opened Lead page',
                'phone_lookup' => 'Used Quick Phone Lookup',
                'booking_page' => 'Opened Booking page',
                'call_wrapup' => 'Opened Call wrap-up',
                'whatsapp_inbox' => 'Opened WhatsApp thread',
                default => null,
            };

            $statusColor = match ($pinTone) {
                'ok' => '#059669',
                'bad' => '#dc2626',
                default => '#d97706',
            };

            $detailSentence = match ($status) {
                SuperfoneCallPanelAudit::STATUS_CHECKED_LIVE,
                SuperfoneCallPanelAudit::STATUS_NEW_CALLER_CHECKED => ($surfaceLabel ?: 'Checked in panel').$dwellText.($call->isWrappedUp() ? ' + saved wrap-up.' : '.'),
                SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL => 'Panel was Offline during call. '.$subjectLabel.' was not opened.',
                SuperfoneCallPanelAudit::STATUS_CHECKED_AFTER => ($surfaceLabel ?: 'Opened record').' only after hanging up.',
                default => 'Panel was open ('.($audit?->presence_during_call ?: 'active').'), but '.$subjectLabel.' was not viewed during the call.',
            };

            $infoHtml = sprintf(
                '<b>%s · %s Call (%s) — %s</b> · <span style="color:%s;font-weight:700">%s</span>: %s',
                e($cStart->format('h:i A')),
                e(ucfirst($call->directionLabel())),
                e($call->durationLabel()),
                e($subjectLabel),
                $statusColor,
                e($meta['label']),
                e($detailSentence)
            );

            $callPins[] = [
                'id' => $call->id,
                'ts' => $cStart->timestamp,
                'time_label' => $cStart->format('g:i A'),
                'left_pct' => $leftPct,
                'tone' => $pinTone,
                'char' => $pinChar,
                'title' => 'Call '.$cStart->format('h:i A').' · '.$meta['label'],
                'info_html' => $infoHtml,
                'call_url' => route('admin.calls.show', $call->id),
                'lead_url' => $call->lead_id ? route('admin.lead.show', $call->lead_id) : null,
            ];
        }

        // 7. Compute Top 6 KPIs (verified Superfone + Direct/WhatsApp call time counts as Active, not Away/Offline)
        $intervals = $this->presenceService->collectDayPresenceIntervals($user, $periods, $dayStart, $dayEnd, ! $isToday);
        $intervals = $this->presenceService->overlayVerifiedCallsOnIntervals($intervals, $verifiedCalls, $dayStart, $dayEnd);
        $onShiftActiveSec = 0;
        $onShiftAwaySec = 0;
        $onShiftBreakSec = 0;
        $offShiftWorkSec = 0;
        $scheduledElapsedSec = 0;

        $flaggedBreakSec = 0;
        if ($shift['is_scheduled'] && $shiftWindows !== []) {
            foreach ($shiftWindows as $win) {
                $clipEnd = $win['end']->copy()->min($dayEnd);
                if ($clipEnd->gt($win['start'])) {
                    $scheduledElapsedSec += (int) $win['start']->diffInSeconds($clipEnd);
                    $onTotals = $this->presenceService->partitionDayByPresenceStatus($intervals, $win['start'], $clipEnd);
                    $onShiftActiveSec += (int) ($onTotals[StaffPresenceService::STATUS_ONLINE] ?? 0);
                    $onShiftBreakSec += (int) ($onTotals[StaffPresenceService::STATUS_ON_BREAK] ?? 0)
                        + (int) ($onTotals[StaffPresenceService::STATUS_AWAY] ?? 0);
                    $onShiftAwaySec += (int) ($onTotals[StaffPresenceService::STATUS_OFFLINE] ?? 0)
                        + (int) ($onTotals[StaffPresenceService::STATUS_IDLE] ?? 0);

                    // Exclude manager-flagged break/busy periods from break deduction so fake breaks penalize compliance
                    foreach ($periods as $bp) {
                        if (! in_array($bp->status, [StaffPresenceService::STATUS_ON_BREAK, StaffPresenceService::STATUS_AWAY], true)) {
                            continue;
                        }
                        if ($bp->review_status !== StaffPresencePeriod::REVIEW_FLAGGED) {
                            continue;
                        }
                        $bStart = $bp->started_at->copy()->timezone($tz)->max($win['start']);
                        $bEnd = ($bp->ended_at ? $bp->ended_at->copy()->timezone($tz) : $dayEnd->copy())->min($clipEnd);
                        if ($bEnd->gt($bStart)) {
                            $flaggedBreakSec += (int) $bStart->diffInSeconds($bEnd);
                        }
                    }
                }
            }
            foreach (EmployeeShiftService::offShiftIntervalsForDay($shift, $dayStart, $dayEnd) as $offRange) {
                $offTotals = $this->presenceService->partitionDayByPresenceStatus($intervals, $offRange['start'], $offRange['end']);
                $offShiftWorkSec += (int) ($offTotals[StaffPresenceService::STATUS_ONLINE] ?? 0);
            }
        } else {
            $all = $this->presenceService->partitionDayByPresenceStatus($intervals, $dayStart, $dayEnd);
            $offShiftWorkSec = (int) ($all[StaffPresenceService::STATUS_ONLINE] ?? 0);
        }

        // Cap break/busy deduction at shift's max_break_minutes (default 45m) so unlimited Busy/Break cannot inflate compliance to 100%
        $maxBreakMinutes = $shift['is_scheduled'] ? max(0, (int) ($shift['max_break_minutes'] ?? 45)) : 0;
        $allowedBreakSec = $maxBreakMinutes * 60;
        $eligibleBreakSec = max(0, $onShiftBreakSec - $flaggedBreakSec);
        $deductibleBreakSec = min($eligibleBreakSec, $allowedBreakSec);
        $breakOverSec = ($shift['is_scheduled'] && $allowedBreakSec > 0) ? max(0, $onShiftBreakSec - $allowedBreakSec) : 0;

        $complianceDenominator = max(0, $scheduledElapsedSec - $deductibleBreakSec);
        $compliancePct = $complianceDenominator > 0
            ? min(100, (int) round(($onShiftActiveSec / $complianceDenominator) * 100))
            : null;

        $firstLoginAt = $periods
            ->filter(fn (StaffPresencePeriod $p) => $p->status !== StaffPresenceService::STATUS_OFFLINE && $p->started_at->gte($dayStart))
            ->sortBy('started_at')
            ->first()
            ?->started_at?->copy()->timezone($tz);

        $firstLoginText = '—';
        $firstLoginTone = 'slate';
        if ($firstLoginAt) {
            $firstLoginText = $firstLoginAt->format('g:i A');
            if ($shift['is_scheduled'] && $shift['shift_start']) {
                $diff = (int) $shift['shift_start']->diffInMinutes($firstLoginAt, false);
                if ($diff > $shift['grace_minutes']) {
                    $firstLoginText .= ' (+'.$diff.'m)';
                    $firstLoginTone = 'warn';
                } else {
                    $firstLoginTone = 'ok';
                }
            }
        } elseif ($shift['is_scheduled'] && $shift['shift_start'] && $dayEnd->gt($shift['shift_start'])) {
            $firstLoginText = 'Missing';
            $firstLoginTone = 'bad';
        }

        $totalCalls = $calls->count();
        $callsPct = $totalCalls > 0 ? (int) round(($checkedLiveCount / $totalCalls) * 100) : null;

        // 7b. Work Engagement & Anti-Fake-Presence Pattern Analysis (manager/admin only)
        $engagement = $includeManagerDiagnostics
            ? $this->engagement()->analyzeDayForUser($user, $dayStart, $dayEnd, $shift, $verifiedCalls)
            : [
                'engagement_score' => null,
                'engagement_tone' => 'slate',
                'work_actions' => 0,
                'actions_per_hour' => null,
                'ghost_online_seconds' => 0,
                'ghost_online_label' => '0m',
                'desktop_seconds' => 0,
                'mobile_seconds' => 0,
                'patterns' => [],
                'ghost_windows' => [],
                'buckets' => [],
            ];
        $engagementSlots = $includeManagerDiagnostics
            ? $this->engagement()->buildTimelineSlots($engagement, $axisStart, $axisEnd, $dayEnd, $isToday)
            : [];
        $activeDevices = ($includeManagerDiagnostics && $isToday)
            ? app(StaffDeviceService::class)->activeDevicesSummaryForUser($user, $now)
            : [
                'active_count' => 0,
                'desktop_count' => 0,
                'mobile_count' => 0,
                'has_desktop' => false,
                'has_mobile' => false,
                'is_mobile_only' => false,
                'has_spoof' => false,
                'primary_type' => null,
                'summary_label' => $isToday ? 'Offline' : 'Historical',
                'tooltip' => '',
                'devices' => [],
            ];

        $desktopSec = $includeManagerDiagnostics ? (int) ($engagement['desktop_seconds'] ?? 0) : 0;
        $mobileSec = $includeManagerDiagnostics ? (int) ($engagement['mobile_seconds'] ?? 0) : 0;
        if ($includeManagerDiagnostics && $desktopSec === 0 && $mobileSec === 0) {
            $fallbackSplit = $this->presenceService->computeDeviceSplitFromPeriods($user, $periods, $dayStart, $dayEnd, ! $isToday);
            $desktopSec = $fallbackSplit['desktop'];
            $mobileSec = $fallbackSplit['mobile'];
        }
        $desktopLabel = $desktopSec > 0 ? $this->presenceService->formatDuration($desktopSec) : '0m';
        $mobileLabel = $mobileSec > 0 ? $this->presenceService->formatDuration($mobileSec) : '0m';
        $deviceTone = match (true) {
            $mobileSec > 0 && $desktopSec === 0 => 'bad',
            $mobileSec > $desktopSec && $mobileSec >= 900 => 'warn',
            $desktopSec > 0 => 'ok',
            default => 'slate',
        };

        $engScore = $engagement['engagement_score'];
        $ghostSec = (int) ($engagement['ghost_online_seconds'] ?? 0);

        $kpis = [
            'compliance_pct' => $compliancePct !== null ? $compliancePct.'%' : '—',
            'compliance_tone' => $compliancePct === null ? 'slate' : ($compliancePct >= 80 ? 'ok' : ($compliancePct >= 60 ? 'warn' : 'bad')),
            'first_login' => $firstLoginText,
            'first_login_tone' => $firstLoginTone,
            'on_shift_active' => $onShiftActiveSec > 0 ? $this->presenceService->formatDuration($onShiftActiveSec) : '0m',
            'away_offline' => $onShiftAwaySec > 0 ? $this->presenceService->formatDuration($onShiftAwaySec) : '0m',
            'away_tone' => $onShiftAwaySec >= 1800 ? 'bad' : ($onShiftAwaySec >= 600 ? 'warn' : 'ok'),
            'on_shift_break' => $onShiftBreakSec > 0 ? $this->presenceService->formatDuration($onShiftBreakSec) : '0m',
            'on_shift_break_seconds' => $onShiftBreakSec,
            'max_break_minutes' => $maxBreakMinutes,
            'break_over_seconds' => $breakOverSec,
            'break_over_label' => $breakOverSec > 0 ? $this->presenceService->formatDuration($breakOverSec) : null,
            'is_break_over_budget' => $breakOverSec > 0,
            'off_shift_work' => $offShiftWorkSec > 0 ? $this->presenceService->formatDuration($offShiftWorkSec) : '0m',
            'calls_checked_live' => $totalCalls > 0 ? $checkedLiveCount.' / '.$totalCalls.' ('.$callsPct.'%)' : '0 calls',
            'calls_tone' => $totalCalls === 0 ? 'slate' : ($callsPct >= 75 ? 'ok' : ($callsPct >= 50 ? 'warn' : 'bad')),
            'engagement_pct' => $engScore !== null ? $engScore.'%' : '—',
            'engagement_tone' => $engagement['engagement_tone'] ?? 'slate',
            'work_actions' => (int) ($engagement['work_actions'] ?? 0),
            'actions_per_hour' => $engagement['actions_per_hour'] ?? null,
            'ghost_online' => $engagement['ghost_online_label'] ?? '0m',
            'ghost_tone' => $ghostSec >= 1800 ? 'bad' : ($ghostSec >= 900 ? 'warn' : 'ok'),
            'desktop_seconds' => $desktopSec,
            'mobile_seconds' => $mobileSec,
            'desktop_time' => $desktopLabel,
            'mobile_time' => $mobileLabel,
            'device_tone' => $deviceTone,
            'active_devices_count' => (int) ($activeDevices['active_count'] ?? 0),
            'active_devices_label' => (string) ($activeDevices['summary_label'] ?? 'Offline'),
        ];

        // 8. Axis tick labels (every 2 hours)
        $axisTicks = $this->axisTickLabels($axisStart, $axisEnd);

        $extraWorkSessions = $this->buildExtraWorkSessions($intervals, $shift, $dayStart, $dayEnd, $isToday);

        // 9. Build unified chronological Activity Feed (device & anomaly tags included for managers/admins only)
        $feed = $this->buildActivityFeed(
            $uid,
            $dayStart,
            $dayEnd,
            $shift,
            $periods,
            $calls,
            $activityLogs,
            $includeManagerDiagnostics ? ($engagement['ghost_windows'] ?? []) : [],
            $includeManagerDiagnostics ? ($engagement['buckets'] ?? []) : [],
            $includeManagerDiagnostics,
            $extraWorkSessions
        );

        $feedDeviceCounts = $includeManagerDiagnostics
            ? [
                'mobile' => collect($feed)->where('device', 'mobile')->count(),
                'desktop' => collect($feed)->where('device', 'desktop')->count(),
            ]
            : ['mobile' => 0, 'desktop' => 0];

        // Pick default selected inspector segment (prefer first pending away gap, else first ghost slot, else first call, else first active)
        $defaultSegment = collect($segments)->firstWhere('needs_review', true)
            ?? collect($segments)->firstWhere('is_away_gap', true)
            ?? collect($engagementSlots)->firstWhere('is_ghost', true)
            ?? ($callPins[0] ?? null)
            ?? ($segments[0] ?? null);

        return [
            'user' => $user,
            'date' => $day->toDateString(),
            'date_label' => $day->format('d M Y'),
            'is_today' => $isToday,
            'shift' => $shift,
            'kpis' => $kpis,
            'shift_bracket' => $shiftBracket,
            'shift_brackets' => $shiftBrackets,
            'segments' => $segments,
            'extra_work_sessions' => $extraWorkSessions,
            'engagement' => $engagement,
            'engagement_slots' => $engagementSlots,
            'active_devices' => $activeDevices,
            'call_pins' => $callPins,
            'axis' => [
                'start_ts' => $axisStart->timestamp,
                'end_ts' => $axisEnd->timestamp,
                'start_sec' => (int) $dayStart->diffInSeconds($axisStart),
                'end_sec' => (int) $dayStart->diffInSeconds($axisEnd),
                'total_seconds' => $totalAxisSeconds,
                'start_label' => $axisStart->format('g:i A'),
                'end_label' => $axisEnd->format('g:i A'),
                'now_ts' => $isToday ? $now->timestamp : null,
                'now_pct' => $isToday ? round(min(100, max(0, ($axisStart->diffInSeconds($now) / $totalAxisSeconds) * 100)), 4) : null,
                'now_label' => $isToday ? $now->format('g:i A') : null,
            ],
            'axis_ticks' => $axisTicks,
            'default_detail' => $defaultSegment,
            'feed' => $feed,
            'feed_device_counts' => $feedDeviceCounts,
        ];
    }

    /**
     * Shared-axis Presence + Work Engagement tracks for every active staff member.
     *
     * @param  list<array<string, mixed>>  $boardRows
     * @return array<string, mixed>
     */
    public function buildBoardTracks(Carbon $date, array $boardRows = []): array
    {
        $tz = EmployeeShiftService::TIMEZONE;
        $now = now($tz);
        $day = $date->copy()->timezone($tz);
        $isToday = $day->isToday();
        $dayStart = $day->copy()->startOfDay();
        $dayEnd = $isToday ? $now->copy() : $day->copy()->endOfDay();
        $dayStartDb = EmployeeShiftService::toDbTime($dayStart);
        $dayEndDb = EmployeeShiftService::toDbTime($dayEnd);

        $users = User::query()
            ->ofType(ADMIN_USER_TYPES)
            ->where('is_active', 1)
            ->select(['id', 'first_name', 'last_name', 'email', 'user_type', 'profile_image'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $boardById = [];
        foreach ($boardRows as $row) {
            if (! empty($row['id'])) {
                $boardById[(string) $row['id']] = $row;
            }
        }
        if ($boardById !== []) {
            $users = $users->sortBy(function (User $user) use ($boardById) {
                $row = $boardById[(string) $user->id] ?? null;

                return [
                    $row['sort_priority'] ?? 99,
                    $row['name'] ?? trim($user->first_name.' '.$user->last_name),
                ];
            })->values();
        }

        $userIds = $users->pluck('id')->map(fn ($id) => (string) $id)->all();
        $profiles = $this->shiftService->profilesForUsers($users);

        $periodsByUser = collect();
        if (Schema::hasTable('staff_presence_periods') && $userIds !== []) {
            $periodsByUser = StaffPresencePeriod::query()
                ->whereIn('user_id', $userIds)
                ->where('started_at', '<=', $dayEndDb)
                ->where(function ($q) use ($dayStartDb) {
                    $q->where('ended_at', '>=', $dayStartDb)->orWhereNull('ended_at');
                })
                ->orderBy('started_at')
                ->get()
                ->groupBy(fn (StaffPresencePeriod $p) => (string) $p->user_id);
        }

        $shiftsByUser = [];
        $axisStart = $day->copy()->setTime(8, 0, 0);
        $axisEnd = $day->copy()->setTime(22, 0, 0);
        foreach ($users as $user) {
            $uid = (string) $user->id;
            $shift = $this->shiftService->resolveShiftForUser($user, $day, $profiles->get($uid));
            $shiftsByUser[$uid] = $shift;
            $periods = $periodsByUser->get($uid, collect());
            [$userStart, $userEnd] = $this->resolveDayAxis($day, $dayStart, $dayEnd, $isToday, $now, $shift, $periods);
            if ($userStart->lt($axisStart)) {
                $axisStart = $userStart->copy();
            }
            if ($userEnd->gt($axisEnd)) {
                $axisEnd = $userEnd->copy();
            }
        }
        $totalAxisSeconds = max(3600, (int) $axisStart->diffInSeconds($axisEnd));

        $verifiedCallsByUser = $this->callCoverage()->verifiedCallIntervalsForUsers($users, $dayStart, $dayEnd);
        $engagementByUser = $this->engagement()->analyzeDayForUsers(
            $users,
            $dayStart,
            $dayEnd,
            $shiftsByUser,
            $verifiedCallsByUser
        );

        $avatarColors = ['#43466e', '#059669', '#d97706', '#6d5dfc', '#0284c7', '#be123c', '#0f766e'];
        $rows = [];
        $fitLeft = null;
        $fitRight = null;
        foreach ($users as $idx => $user) {
            $uid = (string) $user->id;
            $boardRow = $boardById[$uid] ?? [];
            $shift = $shiftsByUser[$uid];
            $periods = $periodsByUser->get($uid, collect());
            $verifiedCalls = $verifiedCallsByUser[$uid] ?? [];
            $engagement = $engagementByUser[$uid] ?? [];
            [, $shiftBrackets] = $this->buildShiftBrackets($shift, $axisStart, $axisEnd, $totalAxisSeconds);
            foreach ($shiftBrackets as $brk) {
                $left = (float) ($brk['left_pct'] ?? 0);
                $right = $left + (float) ($brk['width_pct'] ?? 0);
                $fitLeft = $fitLeft === null ? $left : min($fitLeft, $left);
                $fitRight = $fitRight === null ? $right : max($fitRight, $right);
            }
            $name = trim($user->first_name.' '.$user->last_name) ?: (string) $user->email;
            $initials = collect(explode(' ', $name))->filter()->take(2)->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))->implode('') ?: 'ST';

            $rows[] = [
                'id' => $uid,
                'name' => $boardRow['name'] ?? $name,
                'initials' => $boardRow['initials'] ?? $initials,
                'avatar_color' => $boardRow['avatar_color'] ?? $avatarColors[$idx % count($avatarColors)],
                'subtitle' => $boardRow['subtitle'] ?? ($user->user_type === 'super-admin' ? 'Admin' : 'Staff'),
                'shift_label' => $boardRow['shift_label'] ?? (! empty($shift['is_split_shift']) ? ($shift['human_window_label'] ?? $shift['window_label']) : ($shift['window_label'] ?? '—')),
                'timeline_url' => $boardRow['timeline_url'] ?? route('admin.staff-activity.timeline', ['user' => $uid, 'date' => $day->toDateString()]),
                'shift_brackets' => $shiftBrackets,
                'segments' => $this->slimTrackSegments(
                    $this->buildGanttSegments($user, $periods, $shift, $axisStart, $axisEnd, $dayEnd, $isToday, $verifiedCalls, true)
                ),
                'engagement_slots' => $this->slimTrackSlots(
                    $this->engagement()->buildTimelineSlots($engagement, $axisStart, $axisEnd, $dayEnd, $isToday)
                ),
            ];
        }

        return [
            'date' => $day->toDateString(),
            'is_today' => $isToday,
            'axis' => [
                'start_ts' => $axisStart->timestamp,
                'end_ts' => $axisEnd->timestamp,
                'start_sec' => (int) $dayStart->diffInSeconds($axisStart),
                'end_sec' => (int) $dayStart->diffInSeconds($axisEnd),
                'total_seconds' => $totalAxisSeconds,
                'start_label' => $axisStart->format('g:i A'),
                'end_label' => $axisEnd->format('g:i A'),
                'now_ts' => $isToday ? $now->timestamp : null,
                'now_pct' => $isToday ? round(min(100, max(0, ($axisStart->diffInSeconds($now) / $totalAxisSeconds) * 100)), 4) : null,
                'now_label' => $isToday ? $now->format('g:i A') : null,
            ],
            'axis_ticks' => $this->axisTickLabels($axisStart, $axisEnd),
            'fit_shift' => ($fitLeft !== null && $fitRight !== null && $fitRight > $fitLeft)
                ? [
                    'left_pct' => round($fitLeft, 3),
                    'width_pct' => round($fitRight - $fitLeft, 3),
                ]
                : null,
            'rows' => $rows,
        ];
    }

    /**
     * @param  Collection<int, StaffPresencePeriod>  $periods
     * @param  array<string, mixed>  $shift
     * @return array{0: Carbon, 1: Carbon, 2: int}
     */
    private function resolveDayAxis(
        Carbon $day,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $isToday,
        Carbon $now,
        array $shift,
        Collection $periods
    ): array {
        $tz = EmployeeShiftService::TIMEZONE;
        $axisStart = $day->copy()->setTime(8, 0, 0);
        $axisEnd = $day->copy()->setTime(22, 0, 0);

        if (! empty($shift['is_scheduled']) && ! empty($shift['shift_start']) && $shift['shift_start']->lt($axisStart)) {
            $axisStart = $shift['shift_start']->copy()->subHour()->startOfHour()->max($dayStart);
        }
        if (! empty($shift['is_scheduled']) && ! empty($shift['shift_end']) && $shift['shift_end']->gt($axisEnd)) {
            $axisEnd = $shift['shift_end']->copy()->addHour()->startOfHour()->min($day->copy()->endOfDay());
        }
        $firstActivePeriod = $periods->first(fn (StaffPresencePeriod $p) => $p->status !== StaffPresenceService::STATUS_OFFLINE);
        if ($firstActivePeriod) {
            $pStart = $firstActivePeriod->started_at->copy()->timezone($tz)->max($dayStart);
            if ($pStart->lt($axisStart)) {
                $axisStart = $pStart->copy()->startOfHour();
            }
        }
        $lastActivePeriod = $periods->last(fn (StaffPresencePeriod $p) => $p->status !== StaffPresenceService::STATUS_OFFLINE);
        if ($lastActivePeriod) {
            $pEnd = ($lastActivePeriod->ended_at ?? $dayEnd)->copy()->timezone($tz)->min($dayEnd);
            if ($pEnd->gt($axisEnd)) {
                $axisEnd = $pEnd->copy()->addHour()->startOfHour()->min($day->copy()->endOfDay());
            }
        }

        if ($isToday) {
            if ($now->lt($axisStart)) {
                $axisStart = $now->copy()->startOfHour();
            }
            if ($now->gte($axisEnd)) {
                $axisEnd = $now->copy()->addHour()->startOfHour()->min($day->copy()->endOfDay());
            }
        }

        return [$axisStart, $axisEnd, max(3600, (int) $axisStart->diffInSeconds($axisEnd))];
    }

    /**
     * @param  array<string, mixed>  $shift
     * @return array{0: ?array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function buildShiftBrackets(array $shift, Carbon $axisStart, Carbon $axisEnd, int $totalAxisSeconds): array
    {
        $shiftBracket = null;
        $shiftBrackets = [];
        $shiftWindows = EmployeeShiftService::shiftWindows($shift);
        if (! empty($shift['is_scheduled']) && $shiftWindows !== []) {
            $isSplit = count($shiftWindows) > 1;
            foreach ($shiftWindows as $wIdx => $win) {
                $bStart = $win['start']->copy()->max($axisStart);
                $bEnd = $win['end']->copy()->min($axisEnd);
                if ($bEnd->gt($bStart)) {
                    $shiftBrackets[] = [
                        'left_pct' => round(($axisStart->diffInSeconds($bStart) / $totalAxisSeconds) * 100, 3),
                        'width_pct' => round(($bStart->diffInSeconds($bEnd) / $totalAxisSeconds) * 100, 3),
                        'label' => $isSplit
                            ? 'Shift '.($wIdx + 1).' · '.$win['human_label']
                            : 'Scheduled Shift · '.($shift['human_window_label'] ?? $shift['window_label']),
                    ];
                }
            }

            if (! empty($shift['shift_start']) && ! empty($shift['shift_end'])) {
                $bStartAll = $shift['shift_start']->copy()->max($axisStart);
                $bEndAll = $shift['shift_end']->copy()->min($axisEnd);
                if ($bEndAll->gt($bStartAll)) {
                    $shiftBracket = [
                        'left_pct' => round(($axisStart->diffInSeconds($bStartAll) / $totalAxisSeconds) * 100, 3),
                        'width_pct' => round(($bStartAll->diffInSeconds($bEndAll) / $totalAxisSeconds) * 100, 3),
                        'label' => 'Scheduled Shift · '.($shift['human_window_label'] ?? $shift['window_label']),
                    ];
                }
            }
        }

        return [$shiftBracket, $shiftBrackets];
    }

    /**
     * @return list<string>
     */
    private function axisTickLabels(Carbon $axisStart, Carbon $axisEnd): array
    {
        $axisTicks = [];
        $cursor = $axisStart->copy();
        while ($cursor->lte($axisEnd)) {
            $axisTicks[] = $cursor->format('g:i A');
            $cursor->addHours(2);
        }
        if (end($axisTicks) !== $axisEnd->format('g:i A')) {
            $axisTicks[] = $axisEnd->format('g:i A');
        }

        return $axisTicks;
    }

    /**
     * @param  list<array<string, mixed>>  $segments
     * @return list<array<string, mixed>>
     */
    private function slimTrackSegments(array $segments): array
    {
        return array_map(static fn (array $seg) => [
            'width_pct' => $seg['width_pct'],
            'css' => $seg['css'],
            'short_text' => $seg['short_text'],
            'zoom_label_short' => $seg['zoom_label_short'] ?? $seg['short_text'],
            'zoom_label_full' => $seg['zoom_label_full'] ?? $seg['short_text'],
            'info_html' => $seg['info_html'],
        ], $segments);
    }

    /**
     * @param  list<array<string, mixed>>  $slots
     * @return list<array<string, mixed>>
     */
    private function slimTrackSlots(array $slots): array
    {
        return array_map(static fn (array $slot) => [
            'width_pct' => $slot['width_pct'],
            'css' => $slot['css'],
            'short_text' => $slot['short_text'],
            'zoom_label' => $slot['zoom_label'] ?? $slot['short_text'],
            'info_html' => $slot['info_html'],
        ], $slots);
    }

    /**
     * Partition the Gantt axis [axisStart, axisEnd] into contiguous, non-overlapping visual segments summing to 100%.
     *
     * @param  Collection<int, StaffPresencePeriod>  $periods
     * @param  array<string, mixed>  $shift
     * @return list<array<string, mixed>>
     */
    private function buildGanttSegments(
        User $user,
        Collection $periods,
        array $shift,
        Carbon $axisStart,
        Carbon $axisEnd,
        Carbon $dayEnd,
        bool $isToday,
        array $verifiedCalls = [],
        bool $includeManagerDiagnostics = true
    ): array {
        $tz = EmployeeShiftService::TIMEZONE;
        $totalSec = max(1, (int) $axisStart->diffInSeconds($axisEnd));

        $points = [$axisStart->timestamp, $axisEnd->timestamp];
        if ($dayEnd->gt($axisStart) && $dayEnd->lt($axisEnd)) {
            $points[] = $dayEnd->timestamp;
        }
        foreach (EmployeeShiftService::shiftWindows($shift) as $win) {
            if ($win['start']->gt($axisStart) && $win['start']->lt($axisEnd)) {
                $points[] = $win['start']->timestamp;
            }
            if ($win['end']->gt($axisStart) && $win['end']->lt($axisEnd)) {
                $points[] = $win['end']->timestamp;
            }
        }

        $periodRects = [];
        foreach ($periods as $p) {
            $pStart = $p->started_at->copy()->timezone($tz)->max($axisStart);
            $pEnd = ($p->ended_at ? $p->ended_at->copy()->timezone($tz) : $dayEnd->copy())->min($axisEnd);
            if (! $pStart->lt($pEnd)) {
                continue;
            }
            $points[] = $pStart->timestamp;
            $points[] = $pEnd->timestamp;
            $periodRects[] = [
                'start' => $pStart->timestamp,
                'end' => $pEnd->timestamp,
                'period' => $p,
            ];
        }

        // Split Gantt at verified Superfone / Direct Call Log boundaries so call time shows as On Call instead of Offline
        $callRects = [];
        $buf = StaffCallCoverageService::DEFAULT_CONNECTION_BUFFER_SECONDS;
        foreach ($verifiedCalls as $vc) {
            $cStart = max($axisStart->timestamp, (int) $vc['start'] - $buf);
            $cEnd = min($axisEnd->timestamp, $dayEnd->timestamp, (int) $vc['end'] + $buf);
            if ($cEnd > $cStart) {
                $points[] = $cStart;
                $points[] = $cEnd;
                $callRects[] = [
                    'start' => $cStart,
                    'end' => $cEnd,
                    'call' => $vc,
                ];
            }
        }

        $points = array_values(array_unique($points));
        sort($points);

        $rawSegments = [];
        for ($i = 0; $i < count($points) - 1; $i++) {
            $sTs = $points[$i];
            $eTs = $points[$i + 1];
            if ($eTs <= $sTs) {
                continue;
            }

            $sCarbon = Carbon::createFromTimestamp($sTs, $tz);
            $eCarbon = Carbon::createFromTimestamp($eTs, $tz);
            // Compare whole seconds: $dayEnd keeps microseconds that $sTs has dropped.
            $isFuture = $isToday && $sTs >= $dayEnd->timestamp;

            $inShift = EmployeeShiftService::isIntervalInShift($shift, $sCarbon, $eCarbon);

            /** @var ?StaffPresencePeriod $matchedPeriod */
            $matchedPeriod = null;
            if (! $isFuture) {
                foreach ($periodRects as $rect) {
                    if ($rect['start'] <= $sTs && $rect['end'] >= $eTs) {
                        if ($matchedPeriod === null || $rect['period']->started_at->gte($matchedPeriod->started_at)) {
                            $matchedPeriod = $rect['period'];
                        }
                    }
                }
            }

            $matchedCall = null;
            if (! $isFuture && $callRects !== []) {
                foreach ($callRects as $cRect) {
                    if ($cRect['start'] <= $sTs && $cRect['end'] >= $eTs) {
                        $matchedCall = $cRect['call'];
                        break;
                    }
                }
            }

            $isIgnoredShortOffline = ! $isFuture
                && $matchedPeriod !== null
                && $this->presenceService->isIgnoredShortOfflinePeriod($matchedPeriod);

            $status = $isFuture
                ? 'future'
                : ($isIgnoredShortOffline
                    ? StaffPresenceService::STATUS_ONLINE
                    : ($matchedPeriod?->status ?? StaffPresenceService::STATUS_OFFLINE));
            $trigger = $isIgnoredShortOffline ? null : $matchedPeriod?->trigger_source;

            // Classify visual CSS class matching staff-shift-activity-plan.html
            if ($isFuture) {
                $css = 'seg-off-out';
                $kindLabel = $inShift ? 'Upcoming Shift' : 'Upcoming';
            } elseif ($matchedCall !== null && in_array($status, [StaffPresenceService::STATUS_OFFLINE, StaffPresenceService::STATUS_IDLE], true)) {
                $css = 'seg-call';
                $kindLabel = 'On Call · '.($matchedCall['source_label'] ?? 'Verified Call');
            } elseif ($status === StaffPresenceService::STATUS_ONLINE) {
                $css = $inShift ? 'seg-active' : 'seg-overtime';
                $kindLabel = $inShift ? 'Active On-Shift' : 'Worked Extra';
            } elseif ($status === StaffPresenceService::STATUS_IDLE) {
                $css = 'seg-idle';
                $kindLabel = $inShift ? 'Auto-Idle On-Shift' : 'Idle Off-Shift';
            } elseif ($status === StaffPresenceService::STATUS_BACKGROUND) {
                $css = 'seg-bg';
                $kindLabel = 'Tab Background';
            } elseif (in_array($status, [StaffPresenceService::STATUS_ON_BREAK, StaffPresenceService::STATUS_AWAY], true)) {
                $css = 'seg-break';
                $kindLabel = $status === StaffPresenceService::STATUS_ON_BREAK ? 'On Break' : 'Busy';
            } else {
                if ($inShift) {
                    $css = $trigger === 'late_login' ? 'seg-late' : 'seg-off-in';
                    $kindLabel = $trigger === 'late_login' ? 'Late Login' : 'Offline On-Shift';
                } else {
                    $css = 'seg-off-out';
                    $kindLabel = 'Off-Shift';
                }
            }

            $rawSegments[] = [
                'start' => $sCarbon,
                'end' => $eCarbon,
                'duration' => $eTs - $sTs,
                'css' => $css,
                'status' => $status,
                'in_shift' => $inShift,
                'kind_label' => $kindLabel,
                'period' => ($isIgnoredShortOffline
                    || (! $inShift && $css === 'seg-off-out')
                    || ($css === 'seg-call' && ($matchedCall['source'] ?? null) !== 'approved_phone_call')) ? null : $matchedPeriod,
                'call' => $css === 'seg-call' ? $matchedCall : null,
            ];
        }

        // Bridge short unrecorded offline holes (< offline_timeout_minutes) sitting between two active/working segments
        $minOfflineSec = $this->presenceService->offlineThresholdSeconds();
        $nonOfflineCss = ['seg-active', 'seg-overtime', 'seg-call', 'seg-bg', 'seg-idle', 'seg-break'];
        for ($i = 1; $i < count($rawSegments) - 1; $i++) {
            $seg = $rawSegments[$i];
            if (! in_array($seg['css'], ['seg-off-in', 'seg-off-out'], true)
                || $seg['status'] === 'future'
                || $seg['period'] !== null
                || $seg['duration'] >= $minOfflineSec) {
                continue;
            }
            if (in_array($rawSegments[$i - 1]['css'], $nonOfflineCss, true)
                && in_array($rawSegments[$i + 1]['css'], $nonOfflineCss, true)) {
                $rawSegments[$i]['status'] = StaffPresenceService::STATUS_ONLINE;
                $rawSegments[$i]['css'] = $seg['in_shift'] ? 'seg-active' : 'seg-overtime';
                $rawSegments[$i]['kind_label'] = $seg['in_shift'] ? 'Active On-Shift' : 'Worked Extra';
            }
        }

        // Merge adjacent identical visual segments that belong to the same period (or bridged active / plain off-shift segments)
        $merged = [];
        foreach ($rawSegments as $seg) {
            $lastIdx = count($merged) - 1;
            $sameCss = $lastIdx >= 0 && $merged[$lastIdx]['css'] === $seg['css'];
            $isActiveCss = in_array($seg['css'], ['seg-active', 'seg-overtime'], true);
            $isPlainOffOut = $seg['css'] === 'seg-off-out'
                && $lastIdx >= 0
                && ! ($merged[$lastIdx]['period']?->reason_category || $merged[$lastIdx]['period']?->reason_note)
                && ! ($seg['period']?->reason_category || $seg['period']?->reason_note);
            $samePeriodOrBridged = $lastIdx >= 0 && (
                ($merged[$lastIdx]['period']?->id ?? null) === ($seg['period']?->id ?? null)
                || $isPlainOffOut
                || ($isActiveCss && (($merged[$lastIdx]['period']?->device_type ?? null) === ($seg['period']?->device_type ?? null)
                    || $merged[$lastIdx]['period'] === null
                    || $seg['period'] === null))
            );
            $crossesFutureBoundary = $lastIdx >= 0
                && ($seg['status'] === 'future' || $merged[$lastIdx]['status'] === 'future')
                && $merged[$lastIdx]['kind_label'] !== $seg['kind_label'];
            if ($sameCss
                && $samePeriodOrBridged
                && ! $crossesFutureBoundary
                && ($merged[$lastIdx]['call']['target_label'] ?? null) === ($seg['call']['target_label'] ?? null)) {
                $merged[$lastIdx]['end'] = $seg['end'];
                $merged[$lastIdx]['duration'] += $seg['duration'];
                if ($merged[$lastIdx]['period'] === null && $seg['period'] !== null) {
                    $merged[$lastIdx]['period'] = $seg['period'];
                }
            } else {
                $merged[] = $seg;
            }
        }

        $result = [];
        foreach ($merged as $seg) {
            $widthPct = round(($seg['duration'] / $totalSec) * 100, 4);
            $durLabel = $this->presenceService->formatDuration($seg['duration']);
            /** @var ?StaffPresencePeriod $p */
            $p = $seg['period'];

            $isAwayGap = $seg['in_shift'] && in_array($seg['css'], ['seg-late', 'seg-off-in', 'seg-idle'], true);
            $isBreakSegment = $seg['css'] === 'seg-break' && $p !== null;
            $isApprovedCallSegment = $seg['css'] === 'seg-call' && ($seg['call']['source'] ?? null) === 'approved_phone_call' && $p !== null;
            $canReviewSegment = ($isAwayGap || $isBreakSegment || $isApprovedCallSegment) && $p !== null;
            $needsReview = $p !== null && (
                ($isBreakSegment && $p->review_status === StaffPresencePeriod::REVIEW_PENDING)
                || ($isAwayGap && $p->explained_at !== null)
            );

            $expectedPart = ($isBreakSegment && $p->expected_minutes)
                ? ' · Expected: <b>'.(int) $p->expected_minutes.'m</b>'
                : '';

            $proofLinkPart = '';
            if ($p && $p->hasCallProof()) {
                try {
                    $proofUrl = route('admin.staff-activity.away.proof', (string) $p->id);
                    $proofLinkPart = ' · <a href="'.e($proofUrl).'" target="_blank" rel="noopener" style="color:#4338ca;font-weight:700;text-decoration:underline">View Call Proof &#8599;</a>';
                } catch (\Throwable) {
                }
            }

            $reasonPart = '';
            if ($isApprovedCallSegment) {
                $rText = trim(implode(' — ', array_filter([$p->reasonLabel(), $p->reason_note])));
                $reasonPart = ($rText !== '' ? ' — <i>'.e($rText).'</i>' : '').$proofLinkPart.' · Status: <b>Approved</b>';
            } elseif ($seg['css'] === 'seg-call' && ! empty($seg['call'])) {
                $c = $seg['call'];
                $reasonPart = ' — Verified '.e($c['source_label']).' ('.e($c['target_label']).', '.e($c['duration_label']).') · <b>Excluded from Offline Gaps</b>';
            } elseif ($p && ($p->reason_category || $p->reason_note || $isBreakSegment)) {
                $rText = trim(implode(' — ', array_filter([$p->reasonLabel(), $p->reason_note])));
                $reviewBadge = match ($p->review_status) {
                    StaffPresencePeriod::REVIEW_APPROVED => 'Approved',
                    StaffPresencePeriod::REVIEW_FLAGGED => 'Flagged',
                    default => 'Pending Review',
                };
                $reasonPart = ($rText !== '' ? ' — Reason: <i>'.e($rText).'</i>' : '').$expectedPart.$proofLinkPart.' · Status: <b>'.e($reviewBadge).'</b>';
            } elseif ($isAwayGap) {
                $reasonPart = ' — <i>No reason submitted yet</i>';
            } elseif ($seg['css'] === 'seg-overtime') {
                $reasonPart = ' — <i>Worked outside scheduled shift hours</i>';
            }

            $devicePart = '';
            if ($includeManagerDiagnostics && $p && ! empty($p->device_type) && $seg['status'] !== StaffPresenceService::STATUS_OFFLINE) {
                $devicePart = ' · Device: <b>'.($p->device_type === 'mobile' ? 'Phone' : 'Laptop').'</b>';
            }

            $infoHtml = sprintf(
                '<b>%s – %s · %s (%s)</b>%s%s',
                e($seg['start']->format('g:i A')),
                e($seg['end']->format('g:i A')),
                e($seg['kind_label']),
                e($durLabel),
                $devicePart,
                $reasonPart
            );

            // Short label inside segment bar when wide enough
            $shortText = '';
            if ($widthPct >= 6.5) {
                $shortText = match ($seg['css']) {
                    'seg-active' => 'Active',
                    'seg-call' => 'On Call',
                    'seg-overtime' => 'Worked Extra',
                    'seg-break' => 'Break',
                    'seg-idle', 'seg-off-in', 'seg-late' => $durLabel,
                    default => '',
                };
            } elseif ($widthPct >= 2.2 && in_array($seg['css'], ['seg-idle', 'seg-off-in', 'seg-late', 'seg-call'], true)) {
                $shortText = $seg['css'] === 'seg-call' ? 'Call' : $durLabel;
            }

            $zoomKindShort = match ($seg['css']) {
                'seg-active' => 'Active',
                'seg-call' => 'On Call',
                'seg-overtime' => 'Worked Extra',
                'seg-break' => 'Break',
                'seg-idle' => 'Idle',
                'seg-bg' => 'Bg',
                'seg-off-in' => 'Offline',
                'seg-late' => 'Late',
                default => '',
            };
            $zoomLabelFull = $zoomKindShort !== '' ? $zoomKindShort.' · '.$durLabel : '';
            $zoomLabelShort = match ($seg['css']) {
                'seg-active', 'seg-overtime', 'seg-break', 'seg-idle', 'seg-bg', 'seg-off-in', 'seg-late' => $durLabel,
                'seg-call' => 'Call',
                default => '',
            };

            $result[] = [
                'start_ts' => $seg['start']->timestamp,
                'end_ts' => $seg['end']->timestamp,
                'width_pct' => $widthPct,
                'css' => $seg['css'],
                'short_text' => $shortText,
                'zoom_label_short' => $zoomLabelShort,
                'zoom_label_full' => $zoomLabelFull,
                'info_html' => $infoHtml,
                'period_id' => $p ? (string) $p->id : null,
                'review_status' => $p?->review_status,
                'is_away_gap' => $isAwayGap,
                'can_review' => $canReviewSegment,
                'needs_review' => $needsReview,
            ];
        }

        return $result;
    }

    /**
     * Group online work done outside scheduled shift windows into "Worked Extra" sessions.
     *
     * @param  array<int, array{start: int, end: int, status: string, priority: int}>  $intervals
     * @param  array<string, mixed>  $shift
     * @return list<array<string, mixed>>
     */
    private function buildExtraWorkSessions(array $intervals, array $shift, Carbon $dayStart, Carbon $dayEnd, bool $isToday): array
    {
        $tz = EmployeeShiftService::TIMEZONE;
        $shiftWindows = EmployeeShiftService::shiftWindows($shift);
        $mergeGapSec = 15 * 60;
        $sessions = [];

        foreach (EmployeeShiftService::offShiftIntervalsForDay($shift, $dayStart, $dayEnd) as $range) {
            $rStart = $range['start']->timestamp;
            $rEnd = $range['end']->timestamp;

            $overlapping = array_values(array_filter(
                $intervals,
                fn (array $iv) => $iv['end'] > $rStart && $iv['start'] < $rEnd
            ));
            if ($overlapping === []) {
                continue;
            }

            $points = [$rStart, $rEnd];
            foreach ($overlapping as $iv) {
                $points[] = max($rStart, $iv['start']);
                $points[] = min($rEnd, $iv['end']);
            }
            $points = array_values(array_unique($points));
            sort($points);

            $blocks = [];
            for ($i = 0; $i < count($points) - 1; $i++) {
                $s = $points[$i];
                $e = $points[$i + 1];
                $active = null;
                foreach ($overlapping as $iv) {
                    if ($iv['start'] <= $s && $iv['end'] >= $e && ($active === null || $iv['priority'] >= $active['priority'])) {
                        $active = $iv;
                    }
                }
                if (($active['status'] ?? null) !== StaffPresenceService::STATUS_ONLINE) {
                    continue;
                }

                $last = count($blocks) - 1;
                if ($last >= 0 && $s - $blocks[$last]['end'] <= $mergeGapSec) {
                    $blocks[$last]['end'] = $e;
                    $blocks[$last]['seconds'] += $e - $s;
                } else {
                    $blocks[] = ['start' => $s, 'end' => $e, 'seconds' => $e - $s];
                }
            }

            $prevWindow = null;
            $nextWindow = null;
            foreach ($shiftWindows as $win) {
                if ($win['end']->timestamp <= $rStart) {
                    $prevWindow = $win;
                } elseif ($nextWindow === null && $win['start']->timestamp >= $rEnd) {
                    $nextWindow = $win;
                }
            }

            foreach ($blocks as $block) {
                if ($block['seconds'] < 60) {
                    continue;
                }
                $start = Carbon::createFromTimestamp($block['start'], $tz);
                $end = Carbon::createFromTimestamp($block['end'], $tz);
                $isOngoing = $isToday && $block['end'] >= $dayEnd->timestamp && $rEnd >= $dayEnd->timestamp;
                $rangeMeta = $this->formatTimelineRange($start, $end, $isOngoing);

                $sincePrev = $prevWindow !== null ? $block['start'] - $prevWindow['end']->timestamp : PHP_INT_MAX;
                $untilNext = $nextWindow !== null ? $nextWindow['start']->timestamp - $block['end'] : PHP_INT_MAX;
                $context = match (true) {
                    $prevWindow !== null && $nextWindow !== null && min($sincePrev, $untilNext) > $mergeGapSec => 'Between scheduled shifts',
                    $prevWindow !== null && $sincePrev <= $untilNext => 'After the shift ended at '.$prevWindow['end']->format('h:i A'),
                    $nextWindow !== null => 'Before the shift starting at '.$nextWindow['start']->format('h:i A'),
                    default => 'No scheduled shift for this day',
                };

                $sessions[] = [
                    'start_ts' => $block['start'],
                    'end_ts' => $block['end'],
                    'is_ongoing' => $isOngoing,
                    'duration_seconds' => $block['seconds'],
                    'duration_label' => $this->presenceService->formatDuration($block['seconds']),
                    'time_range_label' => $rangeMeta['time_range_label'],
                    'context' => $context,
                ];
            }
        }

        return $sessions;
    }

    /**
     * Build unified chronological feed across presence gaps, calls, view logs, and work mutations.
     *
     * @param  array<string, mixed>  $shift
     * @param  Collection<int, StaffPresencePeriod>  $periods
     * @param  Collection<int, SuperfoneCall>  $calls
     * @param  Collection<int, StaffActivityLog>  $activityLogs
     * @return list<array<string, mixed>>
     */
    private function buildActivityFeed(
        string $uid,
        Carbon $dayStart,
        Carbon $dayEnd,
        array $shift,
        Collection $periods,
        Collection $calls,
        Collection $activityLogs,
        array $ghostWindows = [],
        array $engagementBuckets = [],
        bool $includeManagerDiagnostics = true,
        array $extraWorkSessions = []
    ): array {
        $tz = EmployeeShiftService::TIMEZONE;
        $items = [];

        $contextTag = function (Carbon $moment) use ($shift): string {
            if (EmployeeShiftService::isMomentInShift($shift, $moment)) {
                return 'on_shift';
            }

            return 'off_shift';
        };

        $bucketDeviceAt = [];
        foreach ($engagementBuckets as $eb) {
            $dSec = (int) ($eb['desktop_seconds'] ?? 0);
            $mSec = (int) ($eb['mobile_seconds'] ?? 0);
            if ($mSec > 0 && $dSec === 0) {
                $bucketDeviceAt[(int) $eb['start_ts']] = 'mobile';
            } elseif ($dSec > 0 && $mSec === 0) {
                $bucketDeviceAt[(int) $eb['start_ts']] = 'desktop';
            } elseif ($mSec > 0 || $dSec > 0) {
                $bucketDeviceAt[(int) $eb['start_ts']] = $mSec > $dSec ? 'mobile' : 'desktop';
            }
        }

        $inferDeviceAt = function (Carbon $moment, ?string $explicit = null) use ($periods, $bucketDeviceAt, $tz, $dayEnd): ?string {
            $norm = $explicit ? strtolower(trim($explicit)) : '';
            if (in_array($norm, ['mobile', 'desktop'], true)) {
                return $norm;
            }

            $ts = $moment->timestamp;
            $matched = null;
            foreach ($periods as $p) {
                if (empty($p->device_type)) {
                    continue;
                }
                $pStart = $p->started_at->copy()->timezone($tz)->timestamp;
                $pEnd = ($p->ended_at ? $p->ended_at->copy()->timezone($tz) : $dayEnd)->timestamp;
                if ($ts >= $pStart && $ts <= $pEnd) {
                    $matched = strtolower((string) $p->device_type);
                }
            }
            if (in_array($matched, ['mobile', 'desktop'], true)) {
                return $matched;
            }

            $flooredMin = intdiv((int) $moment->minute, 15) * 15;
            $slotTs = $moment->copy()->setTime((int) $moment->hour, $flooredMin, 0)->timestamp;

            return $bucketDeviceAt[$slotTs] ?? null;
        };

        $attachDevice = function (array $item, ?string $device) use ($includeManagerDiagnostics): array {
            if (! $includeManagerDiagnostics) {
                $item['device'] = null;
                $item['device_label'] = null;

                return $item;
            }
            if ($device === 'mobile') {
                $item['device'] = 'mobile';
                $item['device_label'] = 'Phone';
                $item['tags'][] = 'device_mobile';
            } elseif ($device === 'desktop') {
                $item['device'] = 'desktop';
                $item['device_label'] = 'Laptop';
                $item['tags'][] = 'device_desktop';
            } else {
                $item['device'] = null;
                $item['device_label'] = null;
            }

            return $item;
        };

        // Coalesce fragmented back-to-back Auto-Idle heartbeat slices (<= 15s apart with no real active burst between them)
        $feedPeriods = [];
        $lastIdleIdx = null;
        foreach ($periods as $p) {
            $pStart = $p->started_at->copy()->timezone($tz)->max($dayStart);
            $pEnd = ($p->ended_at ? $p->ended_at->copy()->timezone($tz) : $dayEnd->copy())->min($dayEnd);
            $pDur = $pEnd->gt($pStart) ? (int) $pStart->diffInSeconds($pEnd) : 0;

            if (! in_array($p->status, [
                StaffPresenceService::STATUS_OFFLINE,
                StaffPresenceService::STATUS_IDLE,
                StaffPresenceService::STATUS_ON_BREAK,
                StaffPresenceService::STATUS_AWAY,
            ], true)) {
                if ($pDur > 10) {
                    $lastIdleIdx = null;
                }
                continue;
            }

            $pOngoing = $p->ended_at === null;

            $canMergeIdle = $p->status === StaffPresenceService::STATUS_IDLE
                && $lastIdleIdx !== null
                && isset($feedPeriods[$lastIdleIdx])
                && $feedPeriods[$lastIdleIdx]['period']->status === StaffPresenceService::STATUS_IDLE
                && $feedPeriods[$lastIdleIdx]['period']->explained_at === null
                && $feedPeriods[$lastIdleIdx]['period']->review_status === null
                && $p->explained_at === null
                && $p->review_status === null
                && $contextTag($feedPeriods[$lastIdleIdx]['start']) === $contextTag($pStart)
                && ($pStart->timestamp - $feedPeriods[$lastIdleIdx]['end']->timestamp) <= 15;

            if ($canMergeIdle) {
                if ($pEnd->gt($feedPeriods[$lastIdleIdx]['end'])) {
                    $feedPeriods[$lastIdleIdx]['end'] = $pEnd;
                }
                if ($pOngoing) {
                    $feedPeriods[$lastIdleIdx]['is_ongoing'] = true;
                }
            } else {
                $feedPeriods[] = [
                    'period' => $p,
                    'start' => $pStart,
                    'end' => $pEnd,
                    'is_ongoing' => $pOngoing,
                ];
                $lastIdleIdx = $p->status === StaffPresenceService::STATUS_IDLE ? (count($feedPeriods) - 1) : null;
            }
        }

        // Offline gaps only count inside scheduled shift windows
        $shiftWindows = EmployeeShiftService::shiftWindows($shift);
        $clippedPeriods = [];
        foreach ($feedPeriods as $fp) {
            if ($fp['period']->status !== StaffPresenceService::STATUS_OFFLINE) {
                $clippedPeriods[] = $fp;

                continue;
            }
            foreach ($shiftWindows as $win) {
                $clipStart = $fp['start']->copy()->max($win['start'])->copy();
                $clipEnd = $fp['end']->copy()->min($win['end'])->copy();
                if ($clipEnd->lte($clipStart)) {
                    continue;
                }
                $clippedPeriods[] = [
                    'period' => $fp['period'],
                    'start' => $clipStart,
                    'end' => $clipEnd,
                    'is_ongoing' => $fp['is_ongoing'] && $clipEnd->lt($win['end']),
                ];
            }
        }
        $feedPeriods = $clippedPeriods;

        // A. Away / Break / Idle / Late-login periods
        foreach ($feedPeriods as $fp) {
            /** @var StaffPresencePeriod $p */
            $p = $fp['period'];
            $start = $fp['start'];
            $end = $fp['end'];
            $isOngoing = $fp['is_ongoing'];
            $dur = $end->gt($start) ? (int) $start->diffInSeconds($end) : 0;
            $isBreakOrBusy = in_array($p->status, [StaffPresenceService::STATUS_ON_BREAK, StaffPresenceService::STATUS_AWAY], true);
            if ($p->status === StaffPresenceService::STATUS_OFFLINE && $p->trigger_source !== 'late_login') {
                if ($this->presenceService->isIgnoredShortOfflinePeriod($p) || $dur < $this->presenceService->offlineThresholdSeconds()) {
                    continue;
                }
            } elseif (! $isBreakOrBusy && $dur < 120) {
                continue;
            }

            $ctx = $p->status === StaffPresenceService::STATUS_OFFLINE ? 'on_shift' : $contextTag($start);

            $durLabel = $dur > 0 ? $this->presenceService->formatDuration($dur) : '<1m';
            $reasonText = trim(implode(' — ', array_filter([$p->reasonLabel(), $p->reason_note])));
            $proofHtml = '';
            if ($p->hasCallProof()) {
                try {
                    $proofUrl = route('admin.staff-activity.away.proof', (string) $p->id);
                    $proofHtml = ' · <a href="'.e($proofUrl).'" target="_blank" rel="noopener" style="color:#4338ca;font-weight:700;text-decoration:underline">View Call Proof &#8599;</a>';
                } catch (\Throwable) {
                }
            }

            $timeWindow = $start->format('H:i').' – '.($isOngoing ? 'Now' : $end->format('H:i'));
            $shiftLabel = $ctx === 'on_shift' ? 'On-Shift' : 'Off-Shift';
            $shiftTone = $ctx === 'on_shift' ? 'slate' : 'ai';

            if ($p->trigger_source === 'late_login') {
                $highlightKind = 'offline';
                $badgeText = 'On-Shift · Late';
                $badgeTone = 'bad';
                $typeLabel = 'Late Login';
                $typeTone = 'bad';
                $summary = '<b>Logged in '.$durLabel.' late</b>'.($reasonText ? ' · Reason: <i>"'.e($reasonText).'"</i>' : ' · <i>Unexplained</i>').$proofHtml;
                $detailsHtml = '<b>Logged in late</b>'.($reasonText ? ' · Reason: <i>"'.e($reasonText).'"</i>' : ' · <i>Unexplained</i>').$proofHtml;
                $durationSub = null;
            } elseif ($isBreakOrBusy) {
                $highlightKind = 'break';
                $kindText = $p->status === StaffPresenceService::STATUS_ON_BREAK ? 'Break' : 'Busy';
                $badgeText = $shiftLabel.' · '.$kindText;
                $badgeTone = $p->status === StaffPresenceService::STATUS_ON_BREAK ? 'info' : 'warn';
                $typeLabel = $kindText;
                $typeTone = $badgeTone;
                $expStr = $p->expected_minutes ? ' · expected '.(int) $p->expected_minutes.'m' : '';
                $ongoingStr = $isOngoing ? ' (ongoing)' : '';
                $summary = '<b>'.($p->status === StaffPresenceService::STATUS_ON_BREAK ? 'On Break' : 'Busy').' '.$durLabel.'</b> ('.$start->format('g:i A').' – '.$end->format('g:i A').$ongoingStr.$expStr.')'.($reasonText ? ' · <i>'.e($reasonText).'</i>' : '').$proofHtml;
                $detailsHtml = '<b>'.($p->status === StaffPresenceService::STATUS_ON_BREAK ? 'On Break' : 'Busy').'</b>'.($reasonText ? ' · <i>'.e($reasonText).'</i>' : '').$proofHtml;
                $subParts = array_filter([
                    $isOngoing ? 'ongoing' : null,
                    $p->expected_minutes ? 'exp '.(int) $p->expected_minutes.'m' : null,
                ]);
                $durationSub = $subParts !== [] ? implode(' · ', $subParts) : null;
            } else {
                $isIdle = $p->status === StaffPresenceService::STATUS_IDLE;
                $highlightKind = $isIdle ? 'idle' : 'offline';
                $badgeText = $shiftLabel.' · '.($isIdle ? 'Idle' : 'Offline');
                $badgeTone = $isIdle ? 'warn' : 'bad';
                $typeLabel = $isIdle ? 'Idle' : 'Offline';
                $typeTone = $badgeTone;
                $label = $isIdle ? 'Auto-Idle' : ($ctx === 'on_shift' ? 'Offline Gap' : 'Offline');
                $fallbackNote = $ctx === 'on_shift'
                    ? ' · <i>No reason yet</i>'
                    : ($isIdle ? ' · <span class="sa-tbl-muted">No panel interaction</span>' : ' · <span class="sa-tbl-muted">Mid-session offline gap</span>');
                $summary = '<b>'.$label.' '.$durLabel.'</b> ('.$start->format('g:i A').' – '.$end->format('g:i A').')'.($reasonText ? ' · Reason: <i>"'.e($reasonText).'"</i>' : $fallbackNote).$proofHtml;
                $detailsHtml = '<b>'.$label.'</b>'.($reasonText ? ' · Reason: <i>"'.e($reasonText).'"</i>' : $fallbackNote).$proofHtml;
                $durationSub = $isOngoing ? 'ongoing' : null;
            }

            $rightBadge = match ($p->review_status) {
                StaffPresencePeriod::REVIEW_APPROVED => ['text' => 'Approved', 'tone' => 'ok'],
                StaffPresencePeriod::REVIEW_FLAGGED => ['text' => 'Flagged', 'tone' => 'bad'],
                StaffPresencePeriod::REVIEW_PENDING => ['text' => 'Pending', 'tone' => 'warn'],
                default => $ctx === 'on_shift'
                    ? ['text' => $p->explained_at ? 'Explained' : 'Unexplained', 'tone' => $p->explained_at ? 'slate' : 'bad']
                    : ($p->status === StaffPresenceService::STATUS_IDLE
                        ? ['text' => 'Auto-Idle', 'tone' => 'warn']
                        : ['text' => $p->explained_at ? 'Explained' : 'Offline Gap', 'tone' => $p->explained_at ? 'slate' : 'bad']),
            };

            $awayRange = $this->formatTimelineRange($start, $end, $isOngoing);

            $items[] = $attachDevice([
                'ts' => $start->timestamp,
                'start_ts' => $start->timestamp,
                'end_ts' => $end->timestamp,
                'has_range' => $awayRange['has_range'],
                'is_ongoing' => $isOngoing,
                'time' => $awayRange['start_time'],
                'end_time' => $awayRange['end_time'],
                'time_range_label' => $awayRange['time_range_label'],
                'time_window' => $timeWindow,
                'tags' => [$ctx, 'away', 'hl_'.$highlightKind],
                'highlight_kind' => $highlightKind,
                'shift_label' => $shiftLabel,
                'shift_tone' => $shiftTone,
                'action_type' => 'away_gap',
                'action_type_label' => 'Away Gap',
                'action_type_tone' => $typeTone,
                'type_label' => $typeLabel,
                'type_tone' => $typeTone,
                'badge_text' => $badgeText,
                'badge_tone' => $badgeTone,
                'html' => $summary,
                'details_html' => $detailsHtml,
                'duration_seconds' => $dur,
                'duration_label' => $durLabel,
                'duration_sub' => $durationSub,
                'session_count' => 1,
                'sub_events' => [],
                'right_text' => $rightBadge['text'],
                'right_tone' => $rightBadge['tone'],
                'period_id' => (string) $p->id,
                'can_review' => $isBreakOrBusy
                    || ($ctx === 'on_shift' && in_array($p->status, [StaffPresenceService::STATUS_OFFLINE, StaffPresenceService::STATUS_IDLE], true))
                    || ($p->review_status === StaffPresencePeriod::REVIEW_PENDING && $p->explained_at !== null),
            ], $inferDeviceAt($start, $p->device_type));
        }

        // B. Superfone Calls with Panel Audit
        foreach ($calls as $call) {
            $cStart = ($call->answered_at ?? $call->started_at ?? $call->created_at)->copy()->timezone($tz);
            $cDurSec = max(0, (int) ($call->duration_seconds ?? 0));
            $cEnd = $call->ended_at
                ? $call->ended_at->copy()->timezone($tz)
                : ($cDurSec > 0 ? $cStart->copy()->addSeconds($cDurSec) : $cStart->copy());
            if ($cEnd->lt($cStart)) {
                $cEnd = $cStart->copy()->addSeconds($cDurSec);
            }
            if ($cEnd->gt($dayEnd)) {
                $cEnd = $dayEnd->copy()->max($cStart);
            }
            $callRange = $this->formatTimelineRange($cStart, $cEnd);

            $ctx = $contextTag($cStart);
            $shiftLabel = $ctx === 'on_shift' ? 'On-Shift' : 'Off-Shift';
            $shiftTone = $ctx === 'on_shift' ? 'slate' : 'ai';
            $audit = $call->panelAudit;
            $status = $audit?->audit_status ?? SuperfoneCallPanelAudit::STATUS_PANEL_OPEN_NOT_VIEWED;
            $meta = SuperfoneCallPanelAudit::statusMeta($status);

            $targetLink = $call->lead_id
                ? '<a href="'.e(route('admin.lead.show', $call->lead_id)).'"><b>Lead #'.e((string) $call->lead_id).'</b></a>'
                : ($call->booking_id
                    ? '<a href="'.e(route('admin.booking.details', [$call->booking_id, 'web_page' => 'details'])).'"><b>Booking #'.e($this->formatBookingLabel((string) $call->booking_id)).'</b></a>'
                    : e($call->customer_phone ?: 'Unknown'));

            $callDwellLabel = ($audit && $audit->dwell_seconds > 0)
                ? $this->presenceService->formatDuration((int) $audit->dwell_seconds).' dwell'
                : null;
            $dwellNote = $callDwellLabel !== null ? ' ('.$callDwellLabel.')' : '';

            $extra = match ($status) {
                SuperfoneCallPanelAudit::STATUS_CHECKED_LIVE,
                SuperfoneCallPanelAudit::STATUS_NEW_CALLER_CHECKED => 'Checked '.$targetLink.' live'.$dwellNote.($call->isWrappedUp() ? ' + saved wrap-up' : ''),
                SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL => 'Taken while <b>Offline</b> · '.$targetLink.' not opened in panel',
                SuperfoneCallPanelAudit::STATUS_CHECKED_AFTER => 'Opened '.$targetLink.' after hanging up',
                default => 'Logged in, but '.$targetLink.' was not viewed during call',
            };
            $extraTable = match ($status) {
                SuperfoneCallPanelAudit::STATUS_CHECKED_LIVE,
                SuperfoneCallPanelAudit::STATUS_NEW_CALLER_CHECKED => 'Checked '.$targetLink.' live'.($call->isWrappedUp() ? ' + saved wrap-up' : ''),
                SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL => 'Taken while <b>Offline</b> · '.$targetLink.' not opened in panel',
                SuperfoneCallPanelAudit::STATUS_CHECKED_AFTER => 'Opened '.$targetLink.' after hanging up',
                default => 'Logged in, but '.$targetLink.' was not viewed during call',
            };

            $tags = [$ctx, 'call'];
            if ($status === SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL) {
                $tags[] = 'away';
            }

            $callTitle = ucfirst($call->directionLabel()).' Call';
            $callUrl = route('admin.calls.show', $call->id);

            $items[] = $attachDevice([
                'ts' => $cStart->timestamp,
                'start_ts' => $cStart->timestamp,
                'end_ts' => $cEnd->timestamp,
                'has_range' => $callRange['has_range'],
                'is_ongoing' => false,
                'time' => $callRange['start_time'],
                'end_time' => $callRange['end_time'],
                'time_range_label' => $callRange['time_range_label'],
                'time_window' => $callRange['time_window'],
                'tags' => $tags,
                'highlight_kind' => null,
                'shift_label' => $shiftLabel,
                'shift_tone' => $shiftTone,
                'action_type' => 'call',
                'action_type_label' => 'Call',
                'action_type_tone' => $meta['tone'],
                'type_label' => 'Call',
                'type_tone' => $meta['tone'],
                'badge_text' => $shiftLabel.' · Call',
                'badge_tone' => $meta['tone'],
                'html' => '<a href="'.e($callUrl).'"><b>'.e($callTitle).' ('.e($call->durationLabel()).')</b></a> · '.$extra,
                'details_html' => '<a href="'.e($callUrl).'"><b>'.e($callTitle).'</b></a> · '.$extraTable,
                'duration_seconds' => $cDurSec > 0 ? $cDurSec : max(0, (int) $cStart->diffInSeconds($cEnd)),
                'duration_label' => $call->durationLabel(),
                'duration_sub' => $callDwellLabel,
                'session_count' => 1,
                'sub_events' => [],
                'right_text' => $meta['short'],
                'right_tone' => $meta['tone'],
                'period_id' => null,
                'can_review' => false,
            ], $status === SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL ? null : $inferDeviceAt($cStart));
        }

        // C. Record Views, Phone Lookups, Auth Events
        $coalescableViewTypes = ['lead.viewed', 'booking.viewed', 'call.viewed', 'whatsapp.thread_opened'];
        foreach ($activityLogs as $log) {
            if ($log->event_type === 'presence.away_explained') {
                continue; // already shown on the away period row
            }
            $at = $log->occurred_at->copy()->timezone($tz);
            $ctx = $log->shift_context === StaffPresencePeriod::SHIFT_ON_SHIFT ? 'on_shift' : 'off_shift';
            $shiftLabel = $ctx === 'on_shift' ? 'On-Shift' : 'Off-Shift';
            $shiftTone = $ctx === 'on_shift' ? 'slate' : 'ai';
            $dwellSec = max(0, (int) $log->dwell_seconds);
            $dwellLabel = $dwellSec > 0 ? $this->presenceService->formatDuration($dwellSec) : null;
            $dwellStr = $dwellLabel !== null ? ' ('.$dwellLabel.')' : '';
            $logDevice = $inferDeviceAt($at, isset($log->meta['device']) ? (string) $log->meta['device'] : null);

            $isViewEvent = in_array($log->event_type, $coalescableViewTypes, true);
            $vEnd = ($isViewEvent && $dwellSec > 0)
                ? $at->copy()->addSeconds($dwellSec)->min($dayEnd)->max($at)
                : $at->copy();
            $logRange = $this->formatTimelineRange($at, $vEnd);

            $desc = match ($log->event_type) {
                'auth.login' => '<b>Logged in</b> to admin panel'.($includeManagerDiagnostics
                    ? (! empty($log->meta['device_label']) ? ' ('.e((string) $log->meta['device_label']).')' : ($logDevice ? ' ('.($logDevice === 'mobile' ? 'Phone' : 'Laptop').')' : ''))
                    : ''),
                'auth.logout' => '<b>Logged out</b> of admin panel'.($includeManagerDiagnostics && $logDevice ? ' ('.($logDevice === 'mobile' ? 'Phone' : 'Laptop').')' : ''),
                'lead.viewed' => 'Viewed <a href="'.e(route('admin.lead.show', $log->subject_id)).'"><b>Lead #'.e((string) $log->subject_id).'</b></a>'.$dwellStr,
                'booking.viewed' => 'Viewed <a href="'.e(route('admin.booking.details', [$log->subject_id, 'web_page' => 'details'])).'"><b>Booking #'.e($this->formatBookingLabel((string) $log->subject_id)).'</b></a>'.$dwellStr,
                'phone_lookup.searched' => '<b>Quick Phone Lookup</b> for <code>'.e((string) ($log->phone_digits ?: '')).'</code>'.($log->subject_type === 'lead' && $log->subject_id ? ' → <a href="'.e(route('admin.lead.show', $log->subject_id)).'"><b>Lead #'.e((string) $log->subject_id).'</b></a>' : ''),
                'call.viewed' => 'Viewed <a href="'.e(route('admin.calls.show', $log->subject_id)).'"><b>Call #'.e((string) $log->subject_id).'</b></a>',
                'whatsapp.thread_opened' => 'Opened <b>WhatsApp thread</b> <code>'.e((string) ($log->phone_digits ?: $log->subject_id)).'</code>',
                'presence.status_changed' => 'Changed status to <b>'.e(ucfirst(str_replace('_', ' ', (string) ($log->meta['to'] ?? '')))).'</b>',
                default => e(ucfirst(str_replace(['.', '_'], ' ', $log->event_type))),
            };

            $detailsHtml = match ($log->event_type) {
                'auth.login' => '<b>Logged in</b> to admin panel'.($includeManagerDiagnostics && ! empty($log->meta['device_label']) ? ' <span class="sa-tbl-muted">('.e((string) $log->meta['device_label']).')</span>' : ''),
                'auth.logout' => '<b>Logged out</b> of admin panel',
                'lead.viewed' => 'Viewed <a href="'.e(route('admin.lead.show', $log->subject_id)).'"><b>Lead #'.e((string) $log->subject_id).'</b></a>',
                'booking.viewed' => 'Viewed <a href="'.e(route('admin.booking.details', [$log->subject_id, 'web_page' => 'details'])).'"><b>Booking #'.e($this->formatBookingLabel((string) $log->subject_id)).'</b></a>',
                default => $desc,
            };

            $catLabel = ucfirst($log->category);
            $typeTone = match ($log->category) {
                StaffActivityLog::CATEGORY_AUTH => 'info',
                StaffActivityLog::CATEGORY_PRESENCE => 'warn',
                default => 'slate',
            };

            $isAuthLog = $log->category === StaffActivityLog::CATEGORY_AUTH;
            $isExtraWorkLog = $ctx !== 'on_shift' && ! $isAuthLog && $log->category !== StaffActivityLog::CATEGORY_PRESENCE;
            $tagType = $isAuthLog ? 'auth' : 'view';
            $actionType = $isAuthLog ? 'auth' : 'record_view';
            $actionTypeLabel = $isAuthLog ? 'Auth' : 'Record View';
            $actionTypeTone = $isAuthLog ? 'info' : 'slate';

            $mergeKey = ($isViewEvent && ! empty($log->subject_id))
                ? $log->event_type.'|'.($log->subject_type ?? '').'|'.$log->subject_id.'|'.$ctx
                : null;

            $subEvents = $mergeKey !== null ? [[
                'start_ts' => $at->timestamp,
                'end_ts' => $vEnd->timestamp,
                'time_range_label' => $logRange['time_range_label'],
                'duration_label' => $dwellLabel ?? 'Brief',
            ]] : [];

            $items[] = $attachDevice([
                'ts' => $at->timestamp,
                'start_ts' => $at->timestamp,
                'end_ts' => $vEnd->timestamp,
                'has_range' => $logRange['has_range'],
                'is_ongoing' => false,
                'time' => $logRange['start_time'],
                'end_time' => $logRange['end_time'],
                'time_range_label' => $logRange['time_range_label'],
                'time_window' => $logRange['time_window'],
                'tags' => [$ctx, $tagType],
                'highlight_kind' => null,
                'shift_label' => $shiftLabel,
                'shift_tone' => $shiftTone,
                'action_type' => $actionType,
                'action_type_label' => $actionTypeLabel,
                'action_type_tone' => $actionTypeTone,
                'type_label' => $catLabel,
                'type_tone' => $typeTone,
                'badge_text' => $shiftLabel.' · '.$catLabel,
                'badge_tone' => $ctx === 'on_shift' ? 'slate' : 'ai',
                'html' => $desc,
                'details_html' => $detailsHtml,
                'duration_seconds' => $dwellSec > 0 ? $dwellSec : null,
                'duration_label' => $dwellLabel,
                'duration_sub' => null,
                'session_count' => 1,
                'sub_events' => $subEvents,
                'right_text' => $isExtraWorkLog ? 'Worked Extra' : $catLabel,
                'right_tone' => $isExtraWorkLog ? 'extra' : 'slate',
                'is_extra_work' => $isExtraWorkLog,
                'period_id' => null,
                'can_review' => false,
                '_merge_key' => $mergeKey,
                '_dwell_seconds' => $dwellSec,
            ], $logDevice);
        }

        $dayStartDb = EmployeeShiftService::toDbTime($dayStart);
        $dayEndDb = EmployeeShiftService::toDbTime($dayEnd);

        // D. Key Work Mutations (Lead Followups, Booking Followups, WA Replies)
        if (Schema::hasTable('lead_followups')) {
            $followups = LeadFollowup::query()
                ->where('created_by', $uid)
                ->whereBetween('created_at', [$dayStartDb, $dayEndDb])
                ->orderBy('created_at')
                ->limit(100)
                ->get(['id', 'lead_id', 'remarks', 'created_at']);

            foreach ($followups as $fu) {
                $at = $fu->created_at->copy()->timezone($tz);
                $fuRange = $this->formatTimelineRange($at, null);
                $ctx = $contextTag($at);
                $shiftLabel = $ctx === 'on_shift' ? 'On-Shift' : 'Off-Shift';
                $shiftTone = $ctx === 'on_shift' ? 'slate' : 'ai';
                $baseHtml = '<b>Added Lead Follow-up</b> on <a href="'.e(route('admin.lead.show', $fu->lead_id)).'"><b>Lead #'.e((string) $fu->lead_id).'</b></a>';
                $remarksText = trim((string) preg_replace('/\s+/', ' ', (string) ($fu->remarks ?? '')));
                $detailsHtml = $baseHtml.($remarksText !== '' ? ' <span class="sa-tbl-muted">— '.e(\Illuminate\Support\Str::limit($remarksText, 90)).'</span>' : '');

                $items[] = $attachDevice([
                    'ts' => $at->timestamp,
                    'start_ts' => $at->timestamp,
                    'end_ts' => $at->timestamp,
                    'has_range' => false,
                    'is_ongoing' => false,
                    'time' => $fuRange['start_time'],
                    'end_time' => null,
                    'time_range_label' => $fuRange['time_range_label'],
                    'time_window' => null,
                    'tags' => [$ctx, 'action'],
                    'highlight_kind' => null,
                    'shift_label' => $shiftLabel,
                    'shift_tone' => $shiftTone,
                    'action_type' => 'work_action',
                    'action_type_label' => 'Work Action',
                    'action_type_tone' => 'ok',
                    'type_label' => 'Action',
                    'type_tone' => 'ok',
                    'badge_text' => $shiftLabel.' · Action',
                    'badge_tone' => $ctx === 'on_shift' ? 'ok' : 'ai',
                    'html' => $baseHtml,
                    'details_html' => $detailsHtml,
                    'duration_seconds' => null,
                    'duration_label' => null,
                    'duration_sub' => null,
                    'session_count' => 1,
                    'sub_events' => [],
                    'right_text' => 'Follow-up',
                    'right_tone' => $ctx === 'on_shift' ? 'ok' : 'extra',
                    'period_id' => null,
                    'can_review' => false,
                ], $inferDeviceAt($at));
            }
        }

        if (Schema::hasTable('booking_followups')) {
            $bFollowups = BookingFollowup::query()
                ->where('created_by', $uid)
                ->whereBetween('created_at', [$dayStartDb, $dayEndDb])
                ->orderBy('created_at')
                ->limit(100)
                ->get(['id', 'booking_id', 'created_at']);

            foreach ($bFollowups as $bf) {
                $at = $bf->created_at->copy()->timezone($tz);
                $bfRange = $this->formatTimelineRange($at, null);
                $ctx = $contextTag($at);
                $shiftLabel = $ctx === 'on_shift' ? 'On-Shift' : 'Off-Shift';
                $shiftTone = $ctx === 'on_shift' ? 'slate' : 'ai';
                $baseHtml = '<b>Added Booking Follow-up</b> on <a href="'.e(route('admin.booking.details', [$bf->booking_id, 'web_page' => 'details'])).'"><b>Booking #'.e($this->formatBookingLabel((string) $bf->booking_id)).'</b></a>';

                $items[] = $attachDevice([
                    'ts' => $at->timestamp,
                    'start_ts' => $at->timestamp,
                    'end_ts' => $at->timestamp,
                    'has_range' => false,
                    'is_ongoing' => false,
                    'time' => $bfRange['start_time'],
                    'end_time' => null,
                    'time_range_label' => $bfRange['time_range_label'],
                    'time_window' => null,
                    'tags' => [$ctx, 'action'],
                    'highlight_kind' => null,
                    'shift_label' => $shiftLabel,
                    'shift_tone' => $shiftTone,
                    'action_type' => 'work_action',
                    'action_type_label' => 'Work Action',
                    'action_type_tone' => 'ok',
                    'type_label' => 'Action',
                    'type_tone' => 'ok',
                    'badge_text' => $shiftLabel.' · Action',
                    'badge_tone' => $ctx === 'on_shift' ? 'ok' : 'ai',
                    'html' => $baseHtml,
                    'details_html' => $baseHtml,
                    'duration_seconds' => null,
                    'duration_label' => null,
                    'duration_sub' => null,
                    'session_count' => 1,
                    'sub_events' => [],
                    'right_text' => 'Booking FU',
                    'right_tone' => $ctx === 'on_shift' ? 'ok' : 'extra',
                    'period_id' => null,
                    'can_review' => false,
                ], $inferDeviceAt($at));
            }
        }

        if (Schema::hasTable('whatsapp_messages') && Schema::hasColumn('whatsapp_messages', 'sent_by_id')) {
            $waReplies = WhatsAppMessage::query()
                ->where('sent_by_id', $uid)
                ->where('direction', 'OUT')
                ->whereBetween('created_at', [$dayStartDb, $dayEndDb])
                ->orderBy('created_at')
                ->limit(150)
                ->get(['id', 'phone', 'created_at']);

            // Group WA replies within same 10-minute bucket to keep the feed crisp & scannable
            $waBuckets = $waReplies->groupBy(fn ($m) => $m->created_at->copy()->timezone($tz)->format('Y-m-d H:').intdiv((int) $m->created_at->format('i'), 10));
            foreach ($waBuckets as $bucket) {
                $first = $bucket->first();
                $last = $bucket->last();
                $at = $first->created_at->copy()->timezone($tz);
                $waEnd = $last ? $last->created_at->copy()->timezone($tz) : $at->copy();
                $waDurSec = $waEnd->gt($at) ? (int) $at->diffInSeconds($waEnd) : 0;
                $waRange = $this->formatTimelineRange($at, $waEnd);
                $ctx = $contextTag($at);
                $shiftLabel = $ctx === 'on_shift' ? 'On-Shift' : 'Off-Shift';
                $shiftTone = $ctx === 'on_shift' ? 'slate' : 'ai';
                $phonesCount = $bucket->pluck('phone')->unique()->count();
                $msgCount = $bucket->count();
                $baseHtml = '<b>Sent '.$msgCount.' WhatsApp '.($msgCount === 1 ? 'reply' : 'replies').'</b> across '.$phonesCount.' '.($phonesCount === 1 ? 'thread' : 'threads');

                $items[] = $attachDevice([
                    'ts' => $at->timestamp,
                    'start_ts' => $at->timestamp,
                    'end_ts' => $waEnd->timestamp,
                    'has_range' => $waRange['has_range'],
                    'is_ongoing' => false,
                    'time' => $waRange['start_time'],
                    'end_time' => $waRange['end_time'],
                    'time_range_label' => $waRange['time_range_label'],
                    'time_window' => $waRange['time_window'],
                    'tags' => [$ctx, 'action'],
                    'highlight_kind' => null,
                    'shift_label' => $shiftLabel,
                    'shift_tone' => $shiftTone,
                    'action_type' => 'work_action',
                    'action_type_label' => 'Work Action',
                    'action_type_tone' => 'ok',
                    'type_label' => 'WhatsApp',
                    'type_tone' => 'info',
                    'badge_text' => $shiftLabel.' · WhatsApp',
                    'badge_tone' => $ctx === 'on_shift' ? 'info' : 'ai',
                    'html' => $baseHtml,
                    'details_html' => $baseHtml,
                    'duration_seconds' => $waDurSec > 0 ? $waDurSec : null,
                    'duration_label' => $waDurSec > 0 ? $this->presenceService->formatDuration($waDurSec) : null,
                    'duration_sub' => null,
                    'session_count' => 1,
                    'sub_events' => [],
                    'right_text' => $ctx === 'on_shift' ? 'WhatsApp' : 'Worked Extra',
                    'right_tone' => $ctx === 'on_shift' ? 'info' : 'extra',
                    'period_id' => null,
                    'can_review' => false,
                ], $inferDeviceAt($at));
            }
        }

        // E. Ghost Online / Fake-Active Anomaly Windows
        foreach ($ghostWindows as $gw) {
            $gStart = Carbon::createFromTimestamp((int) $gw['start_ts'], $tz);
            $gEnd = Carbon::createFromTimestamp((int) $gw['end_ts'], $tz);
            $gDur = max(0, (int) $gw['end_ts'] - (int) $gw['start_ts']);
            $gRange = $this->formatTimelineRange($gStart, $gEnd);
            $flagLabels = array_map(fn (string $f) => StaffEngagementService::flagLabel($f), $gw['flags'] ?? []);
            $evidence = [];
            if (! empty($gw['mouse_moves'])) {
                $evidence[] = (int) $gw['mouse_moves'].' mouse moves';
            }
            if (! empty($gw['tab_switches'])) {
                $evidence[] = (int) $gw['tab_switches'].' tab switches';
            }
            if (! empty($gw['near_cutoff_resets'])) {
                $evidence[] = (int) $gw['near_cutoff_resets'].' near-cutoff resets';
            }
            $evidenceStr = $evidence !== [] ? ' ('.implode(', ', $evidence).')' : '';
            $pageLabel = StaffEngagementService::formatPageLabel(isset($gw['last_url_path']) ? (string) $gw['last_url_path'] : null);
            $pageStr = $pageLabel !== null ? ' · <span class="sa-tbl-muted">'.e($pageLabel).'</span>' : '';

            $items[] = $attachDevice([
                'ts' => $gStart->timestamp,
                'start_ts' => $gStart->timestamp,
                'end_ts' => $gEnd->timestamp,
                'has_range' => $gRange['has_range'],
                'is_ongoing' => false,
                'time' => $gRange['start_time'],
                'end_time' => $gRange['end_time'],
                'time_range_label' => $gRange['time_range_label'],
                'time_window' => $gStart->format('H:i').' – '.$gEnd->format('H:i'),
                'tags' => ['on_shift', 'anomaly', 'hl_anomaly'],
                'highlight_kind' => 'anomaly',
                'shift_label' => 'On-Shift',
                'shift_tone' => 'slate',
                'action_type' => 'anomaly',
                'action_type_label' => 'Anomaly',
                'action_type_tone' => 'bad',
                'type_label' => 'Anomaly',
                'type_tone' => 'bad',
                'badge_text' => 'On-Shift · Anomaly',
                'badge_tone' => 'bad',
                'html' => '<b>Ghost Online ('.e($gw['window_label']).')</b> · 0 work actions, 0 record views'.$evidenceStr.$pageStr,
                'details_html' => '<b>Ghost Online</b> · 0 work actions, 0 record views'.$evidenceStr.$pageStr,
                'duration_seconds' => $gDur > 0 ? $gDur : null,
                'duration_label' => $gDur > 0 ? $this->presenceService->formatDuration($gDur) : null,
                'duration_sub' => null,
                'session_count' => 1,
                'sub_events' => [],
                'right_text' => $flagLabels[0] ?? 'Low Signal',
                'right_tone' => 'bad',
                'period_id' => null,
                'can_review' => false,
            ], $inferDeviceAt($gStart));
        }

        $sortFeed = fn (array $a, array $b) => ($a['start_ts'] <=> $b['start_ts']) ?: ($a['end_ts'] <=> $b['end_ts']);
        usort($items, $sortFeed);
        $items = $this->coalesceConsecutiveRecordViews($items, $tz);

        foreach ($items as &$item) {
            $isWorkEvent = $item['is_extra_work'] ?? in_array($item['action_type'] ?? null, ['work_action', 'call'], true);
            if ($isWorkEvent && in_array('off_shift', $item['tags'] ?? [], true)) {
                $item['shift_label'] = 'Worked Extra';
                $item['shift_tone'] = 'extra';
                $item['is_extra_work'] = true;
            }
        }
        unset($item);

        // F. Worked Extra sessions outside scheduled shift hours
        foreach ($extraWorkSessions as $session) {
            $xStart = Carbon::createFromTimestamp($session['start_ts'], $tz);
            $xEnd = Carbon::createFromTimestamp($session['end_ts'], $tz);
            $xRange = $this->formatTimelineRange($xStart, $xEnd, $session['is_ongoing']);
            $spanSec = $session['end_ts'] - $session['start_ts'];
            $xHtml = '<b>Worked extra</b> · '.e($session['context']);

            $items[] = $attachDevice([
                'ts' => $session['start_ts'],
                'start_ts' => $session['start_ts'],
                'end_ts' => $session['end_ts'],
                'has_range' => $xRange['has_range'],
                'is_ongoing' => $session['is_ongoing'],
                'time' => $xRange['start_time'],
                'end_time' => $xRange['end_time'],
                'time_range_label' => $xRange['time_range_label'],
                'time_window' => $xRange['time_window'],
                'tags' => ['off_shift', 'extra_work', 'hl_extra'],
                'highlight_kind' => 'extra',
                'shift_label' => 'Outside Shift',
                'shift_tone' => 'extra',
                'is_extra_work' => true,
                'action_type' => 'extra_work',
                'action_type_label' => 'Worked Extra',
                'action_type_tone' => 'extra',
                'type_label' => 'Worked Extra',
                'type_tone' => 'extra',
                'badge_text' => 'Worked Extra',
                'badge_tone' => 'extra',
                'html' => $xHtml.' ('.$session['duration_label'].')',
                'details_html' => $xHtml,
                'duration_seconds' => $session['duration_seconds'],
                'duration_label' => $session['duration_label'],
                'duration_sub' => $spanSec >= $session['duration_seconds'] + 120 ? 'active in this window' : null,
                'session_count' => 1,
                'sub_events' => [],
                'right_text' => 'Worked Extra',
                'right_tone' => 'extra',
                'period_id' => null,
                'can_review' => false,
            ], $inferDeviceAt($xStart));
        }

        if ($extraWorkSessions !== []) {
            usort($items, $sortFeed);
        }

        return $items;
    }

    /**
     * Format a timeline event's start/end range cleanly, adding seconds only for sub-minute ranges in the same minute.
     *
     * @return array{has_range: bool, start_time: string, end_time: ?string, time_range_label: string, time_window: ?string}
     */
    private function formatTimelineRange(Carbon $start, ?Carbon $end, bool $isOngoing = false): array
    {
        if ($isOngoing) {
            return [
                'has_range' => true,
                'start_time' => $start->format('h:i A'),
                'end_time' => 'Now',
                'time_range_label' => $start->format('h:i A').' – Now',
                'time_window' => $start->format('H:i').' – Now',
            ];
        }

        if ($end !== null && $end->gt($start)) {
            $sameMinute = $start->format('Y-m-d H:i') === $end->format('Y-m-d H:i');
            $fmt12 = $sameMinute ? 'h:i:s A' : 'h:i A';
            $fmt24 = $sameMinute ? 'H:i:s' : 'H:i';

            return [
                'has_range' => true,
                'start_time' => $start->format($fmt12),
                'end_time' => $end->format($fmt12),
                'time_range_label' => $start->format($fmt12).' – '.$end->format($fmt12),
                'time_window' => $start->format($fmt24).' – '.$end->format($fmt24),
            ];
        }

        return [
            'has_range' => false,
            'start_time' => $start->format('h:i A'),
            'end_time' => null,
            'time_range_label' => $start->format('h:i A'),
            'time_window' => null,
        ];
    }

    /**
     * Coalesce consecutive record views of the same subject (within 5m gap and no intervening events)
     * into a single continuous timeline session while preserving individual sub-opens for inspection.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function coalesceConsecutiveRecordViews(array $items, string $tz): array
    {
        $merged = [];

        foreach ($items as $item) {
            $lastIdx = count($merged) - 1;
            $canMerge = $lastIdx >= 0
                && ! empty($item['_merge_key'])
                && ($merged[$lastIdx]['_merge_key'] ?? null) === $item['_merge_key']
                && (($merged[$lastIdx]['device'] ?? null) === ($item['device'] ?? null)
                    || ($merged[$lastIdx]['device'] ?? null) === null
                    || ($item['device'] ?? null) === null)
                && ((int) $item['start_ts'] - (int) $merged[$lastIdx]['end_ts']) <= 300;

            if ($canMerge) {
                $prev = $merged[$lastIdx];
                $newEndTs = max((int) $prev['end_ts'], (int) $item['end_ts']);
                $prev['end_ts'] = $newEndTs;
                $prev['_dwell_seconds'] = (int) ($prev['_dwell_seconds'] ?? 0) + (int) ($item['_dwell_seconds'] ?? 0);
                $prev['session_count'] = (int) ($prev['session_count'] ?? 1) + (int) ($item['session_count'] ?? 1);
                $prev['sub_events'] = array_merge($prev['sub_events'] ?? [], $item['sub_events'] ?? []);

                if (($prev['device'] ?? null) === null && ($item['device'] ?? null) !== null) {
                    $prev['device'] = $item['device'];
                    $prev['device_label'] = $item['device_label'];
                    $devTag = $item['device'] === 'mobile' ? 'device_mobile' : 'device_desktop';
                    if (! in_array($devTag, $prev['tags'], true)) {
                        $prev['tags'][] = $devTag;
                    }
                }

                $startCarbon = Carbon::createFromTimestamp((int) $prev['start_ts'], $tz);
                $endCarbon = Carbon::createFromTimestamp($newEndTs, $tz);
                $range = $this->formatTimelineRange($startCarbon, $endCarbon);
                $prev['has_range'] = $range['has_range'];
                $prev['time'] = $range['start_time'];
                $prev['end_time'] = $range['end_time'];
                $prev['time_range_label'] = $range['time_range_label'];
                $prev['time_window'] = $range['time_window'];

                $spanSec = max(0, $newEndTs - (int) $prev['start_ts']);
                $activeSec = (int) $prev['_dwell_seconds'];
                $opensLabel = $prev['session_count'].' opens';

                if ($activeSec > 0) {
                    $boundedActive = $spanSec > 0 ? min($activeSec, $spanSec) : $activeSec;
                    if ($spanSec >= $boundedActive + 120) {
                        $prev['duration_seconds'] = $spanSec;
                        $prev['duration_label'] = $this->presenceService->formatDuration($spanSec);
                        $prev['duration_sub'] = $this->presenceService->formatDuration($boundedActive).' active · '.$opensLabel;
                    } else {
                        $prev['duration_seconds'] = $boundedActive;
                        $prev['duration_label'] = $this->presenceService->formatDuration($boundedActive);
                        $prev['duration_sub'] = $opensLabel;
                    }
                } elseif ($spanSec > 0) {
                    $prev['duration_seconds'] = $spanSec;
                    $prev['duration_label'] = $this->presenceService->formatDuration($spanSec);
                    $prev['duration_sub'] = $opensLabel;
                } else {
                    $prev['duration_sub'] = $opensLabel;
                }

                $merged[$lastIdx] = $prev;
            } else {
                $merged[] = $item;
            }
        }

        foreach ($merged as &$entry) {
            if (($entry['session_count'] ?? 1) <= 1) {
                $entry['sub_events'] = [];
            }
            unset($entry['_merge_key'], $entry['_dwell_seconds']);
        }
        unset($entry);

        return $merged;
    }

    /** @var array<string, string> */
    private array $bookingLabelCache = [];

    private function formatBookingLabel(string $bookingId): string
    {
        if ($bookingId === '') {
            return '—';
        }
        if (isset($this->bookingLabelCache[$bookingId])) {
            return $this->bookingLabelCache[$bookingId];
        }

        if (Schema::hasTable('bookings')) {
            $readable = \Illuminate\Support\Facades\DB::table('bookings')
                ->where('id', $bookingId)
                ->value('readable_id');
            if ($readable !== null && $readable !== '') {
                return $this->bookingLabelCache[$bookingId] = (string) $readable;
            }
        }

        return $this->bookingLabelCache[$bookingId] = strlen($bookingId) > 12 ? substr($bookingId, 0, 8) : $bookingId;
    }
}
