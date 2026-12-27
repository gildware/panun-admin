<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Entities\StaffShiftAlert;
use Modules\AdminModule\Entities\SuperfoneCallPanelAudit;
use Modules\AdminModule\Entities\UserNotification;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;

class StaffShiftWatchdogService
{
    public function __construct(
        private readonly EmployeeShiftService $shiftService,
        private readonly StaffPresenceService $presenceService,
        private readonly CallPanelAuditService $callAuditService,
        private readonly AdminInboxNotificationService $inbox,
    ) {}

    /**
     * Run one watchdog pass:
     * 1) Sweep stale sessions
     * 2) Nudge / escalate employees missing from panel during shift
     * 3) Alert on mid-shift unexplained offline/idle drops
     * 4) Audit recent calls & alert on calls taken while offline
     *
     * @return array<string, int>
     */
    public function run(): array
    {
        $stats = [
            'swept' => $this->presenceService->sweepStaleSessions(),
            'late_nudges' => 0,
            'late_escalations' => 0,
            'mid_shift_alerts' => 0,
            'break_overdue_alerts' => 0,
            'background_tab_alerts' => 0,
            'calls_audited' => 0,
            'offline_call_alerts' => 0,
            'ghost_online_alerts' => 0,
            'mobile_shift_alerts' => 0,
        ];

        $tz = EmployeeShiftService::TIMEZONE;
        $now = now($tz);
        $today = $now->toDateString();
        $settings = $this->shiftService->settings();

        $employees = User::query()
            ->ofType(['admin-employee'])
            ->where('is_active', 1)
            ->get();

        $profiles = $this->shiftService->profilesForUsers($employees);
        $superAdmins = User::query()
            ->ofType(['super-admin'])
            ->where('is_active', 1)
            ->get();

        foreach ($employees as $employee) {
            $uid = (string) $employee->id;
            $profile = $profiles->get($uid);
            $shift = $this->shiftService->resolveShiftForUser($employee, $now, $profile);

            if (! $shift['is_scheduled'] || ! $shift['require_panel_login']) {
                continue;
            }

            $activeWindow = EmployeeShiftService::activeWindowAt($shift, $now);
            if (! $activeWindow) {
                continue;
            }

            $displayStatus = $this->presenceService->resolveDisplayStatus($employee);
            $minutesIntoShift = (int) $activeWindow['start']->diffInMinutes($now);
            $winIndex = (int) ($activeWindow['index'] ?? 0);
            $activityFloorDb = EmployeeShiftService::toDbTime(
                $winIndex === 0
                    ? $now->copy()->startOfDay()
                    : $activeWindow['start']->copy()->subMinutes(30)
            );
            $lateRefKey = $winIndex === 0 ? $today : $today.':slot'.$winIndex;

            $hasLoggedInForWindow = StaffPresencePeriod::query()
                ->where('user_id', $uid)
                ->where('status', '!=', StaffPresenceService::STATUS_OFFLINE)
                ->where(function ($q) use ($activityFloorDb) {
                    $q->where('started_at', '>=', $activityFloorDb)
                        ->orWhere('ended_at', '>=', $activityFloorDb)
                        ->orWhereNull('ended_at');
                })
                ->exists();

            // 1. Not logged in since current shift window start
            if (! $hasLoggedInForWindow && $displayStatus === StaffPresenceService::STATUS_OFFLINE) {
                if ($minutesIntoShift >= (int) $settings->nudge_after_minutes) {
                    if ($this->sendLateNudge($employee, $shift, $today, $minutesIntoShift, $lateRefKey)) {
                        $stats['late_nudges']++;
                    }
                }
                if ($minutesIntoShift >= (int) $settings->escalate_after_minutes) {
                    if ($this->sendLateEscalation($employee, $shift, $today, $minutesIntoShift, $superAdmins, $lateRefKey)) {
                        $stats['late_escalations']++;
                    }
                }

                continue;
            }

            // 2. Mid-shift offline or idle drop without explicit On Break
            if (in_array($displayStatus, [StaffPresenceService::STATUS_OFFLINE, StaffPresenceService::STATUS_IDLE], true)) {
                $openPeriod = StaffPresencePeriod::query()
                    ->where('user_id', $uid)
                    ->where('status', $displayStatus)
                    ->whereNull('ended_at')
                    ->orderByDesc('started_at')
                    ->first();

                if ($openPeriod) {
                    $dropMinutes = (int) $openPeriod->started_at->diffInMinutes($now);
                    $dropLimit = max(5, (int) $settings->mid_shift_drop_minutes);

                    if ($dropMinutes >= $dropLimit) {
                        $refKey = 'period:'.$openPeriod->id;
                        if ($this->sendMidShiftDropNudge($employee, $displayStatus, $dropMinutes, $today, $refKey)) {
                            $stats['mid_shift_alerts']++;
                        }
                    }

                    if ($dropMinutes >= ($dropLimit * 2)) {
                        $refKey = 'period:'.$openPeriod->id;
                        if ($this->sendMidShiftDropEscalation($employee, $displayStatus, $dropMinutes, $today, $refKey, $shift, $superAdmins)) {
                            $stats['mid_shift_alerts']++;
                        }
                    }
                }
            }

            // 2b. Overdue On Break / Busy or exceeded daily max_break_minutes budget
            if (in_array($displayStatus, [StaffPresenceService::STATUS_ON_BREAK, StaffPresenceService::STATUS_AWAY], true)) {
                $openBreak = StaffPresencePeriod::query()
                    ->where('user_id', $uid)
                    ->where('status', $displayStatus)
                    ->whereNull('ended_at')
                    ->orderByDesc('started_at')
                    ->first();

                if ($openBreak) {
                    $breakMinutes = (int) $openBreak->started_at->diffInMinutes($now);
                    $expectedMinutes = (int) ($openBreak->expected_minutes ?? 0);
                    $maxBreakMinutes = max(5, (int) ($shift['max_break_minutes'] ?? 45));
                    $totalBreakMinutes = $this->totalOnShiftBreakMinutesToday($uid, $shift, $now);

                    $exceededExpectedNudge = $expectedMinutes > 0 && $breakMinutes >= ($expectedMinutes + 5);
                    $exceededBudgetNudge = $totalBreakMinutes > $maxBreakMinutes;
                    $exceededExpectedEscalate = $expectedMinutes > 0 && $breakMinutes >= ($expectedMinutes + 15);
                    $exceededBudgetEscalate = $totalBreakMinutes >= ($maxBreakMinutes + 15);

                    $refKey = 'break:'.$openBreak->id;

                    if ($exceededExpectedNudge || $exceededBudgetNudge) {
                        if ($this->sendBreakOverdueNudge(
                            $employee,
                            $displayStatus,
                            $breakMinutes,
                            $expectedMinutes,
                            $totalBreakMinutes,
                            $maxBreakMinutes,
                            $today,
                            $refKey
                        )) {
                            $stats['break_overdue_alerts']++;
                        }
                    }

                    if ($exceededExpectedEscalate || $exceededBudgetEscalate) {
                        if ($this->sendBreakOverdueEscalation(
                            $employee,
                            $displayStatus,
                            $breakMinutes,
                            $expectedMinutes,
                            $totalBreakMinutes,
                            $maxBreakMinutes,
                            $today,
                            $refKey,
                            $shift,
                            $superAdmins
                        )) {
                            $stats['break_overdue_alerts']++;
                        }
                    }
                }
            }

            // 2c. Sustained hidden background tab during shift with 0 work actions (Issue #8)
            if ($displayStatus === StaffPresenceService::STATUS_BACKGROUND) {
                $openBg = StaffPresencePeriod::query()
                    ->where('user_id', $uid)
                    ->where('status', StaffPresenceService::STATUS_BACKGROUND)
                    ->whereNull('ended_at')
                    ->orderByDesc('started_at')
                    ->first();

                if ($openBg) {
                    $bgMinutes = (int) $openBg->started_at->diffInMinutes($now);
                    $bgFlagLimit = max(5, (int) $settings->background_flag_minutes);

                    if ($bgMinutes >= $bgFlagLimit && ! $this->hasRecentWorkAction($uid, $openBg->started_at, $now)) {
                        $refKey = 'bg:'.$openBg->id;
                        if ($this->sendBackgroundTabAlert($employee, $bgMinutes, $bgFlagLimit, $today, $refKey, $shift, $superAdmins)) {
                            $stats['background_tab_alerts']++;
                        }
                    }
                }
            }
        }

        // 3. Audit recent answered calls & alert on offline calls
        $stats['calls_audited'] = $this->callAuditService->auditRecentCalls(4, 150);
        $stats['offline_call_alerts'] = $this->alertRecentOfflineCalls($today);

        // 4. Flag sustained Ghost Online (active screen with 0 real work + fake-active pattern or pending queue)
        $stats['ghost_online_alerts'] = $this->flagSustainedGhostOnline($employees, $profiles, $now, $today, $superAdmins);

        // 5. Alert managers when an on-shift employee is working from a phone without an active laptop session
        $stats['mobile_shift_alerts'] = $this->flagMobileShiftSessions($employees, $profiles, $now, $today, $superAdmins, $settings);

        return $stats;
    }

    /**
     * Alert managers + nudge employee when an on-shift employee is working from a Phone only
     * (without an active Laptop session) past the configured threshold.
     *
     * @param  \Illuminate\Support\Collection<int, User>  $employees
     * @param  \Illuminate\Support\Collection<string, \Modules\AdminModule\Entities\PeopleProfile>  $profiles
     * @param  \Illuminate\Support\Collection<int, User>  $superAdmins
     */
    private function flagMobileShiftSessions($employees, $profiles, Carbon $now, string $today, $superAdmins, $settings): int
    {
        if ($employees->isEmpty() || ! Schema::hasTable('staff_active_devices')) {
            return 0;
        }

        $mobileAlertMinutes = max(1, (int) ($settings->mobile_shift_alert_minutes ?? 15));
        $mobileAlertSeconds = $mobileAlertMinutes * 60;
        $dayStart = $now->copy()->startOfDay();
        $userIds = $employees->pluck('id')->map(fn ($id) => (string) $id)->all();

        $shiftsByUser = [];
        foreach ($employees as $emp) {
            $uid = (string) $emp->id;
            $shiftsByUser[$uid] = $this->shiftService->resolveShiftForUser($emp, $now, $profiles->get($uid));
        }

        $activeDevices = app(StaffDeviceService::class)->activeDevicesSummaryForUsers($userIds, $now);
        $verifiedCalls = app(StaffCallCoverageService::class)->verifiedCallIntervalsForUsers($employees, $dayStart, $now);
        $analyses = app(StaffEngagementService::class)->analyzeDayForUsers(
            $employees,
            $dayStart,
            $now,
            $shiftsByUser,
            $verifiedCalls
        );

        $alerted = 0;

        foreach ($employees as $emp) {
            $uid = (string) $emp->id;
            $shift = $shiftsByUser[$uid] ?? null;
            if (! $shift || empty($shift['is_scheduled']) || empty($shift['require_panel_login'])) {
                continue;
            }
            if (! EmployeeShiftService::isMomentInShift($shift, $now)) {
                continue;
            }

            $dev = $activeDevices[$uid] ?? null;
            if (! $dev || empty($dev['is_mobile_only'])) {
                continue;
            }

            $eng = $analyses[$uid] ?? [];
            $onShiftMobileSec = (int) ($eng['on_shift_mobile_seconds'] ?? 0);
            $onShiftDesktopSec = (int) ($eng['on_shift_desktop_seconds'] ?? 0);
            $spoofHits = (int) ($eng['desktop_mode_spoof_hits'] ?? 0);
            $isSpoofed = ! empty($dev['has_spoof']) || $spoofHits >= 2;

            if ($onShiftMobileSec < $mobileAlertSeconds && ! ($isSpoofed && $spoofHits >= 3)) {
                continue;
            }

            if ($this->alreadyAlerted($uid, StaffShiftAlert::TYPE_MOBILE_SHIFT, $today)) {
                continue;
            }

            $empName = trim($emp->first_name.' '.$emp->last_name) ?: $emp->email;
            $mobileLabel = $onShiftMobileSec > 0 ? $this->presenceService->formatDuration($onShiftMobileSec) : ($mobileAlertMinutes.'m+');
            $desktopLabel = $onShiftDesktopSec > 0 ? $this->presenceService->formatDuration($onShiftDesktopSec) : '0m';
            $spoofNote = $isSpoofed ? ' (Phone Desktop-Site mode detected!)' : '';
            $deviceInfo = ! empty($dev['tooltip']) ? ' Active device: '.$dev['tooltip'].'.' : '';

            $title = 'Working from Phone during shift: '.$empName;
            $body = sprintf(
                '%s is logged in from Phone only during shift (%s) — %s on Phone, %s on Laptop today.%s%s',
                $empName,
                $shift['window_label'],
                $mobileLabel,
                $desktopLabel,
                $spoofNote,
                $deviceInfo
            );
            $timelineUrl = route('admin.staff-activity.timeline', ['user' => $uid, 'date' => $today]);

            // 1. Polite nudge to the employee (does not block mobile access)
            $empTitle = 'Phone login detected during shift';
            $empBody = sprintf(
                'You have been logged into Panun Kaergar Admin from a Phone (%s) during your shift (%s) with no active Laptop session. Please switch to your laptop when possible.',
                $mobileLabel,
                $shift['window_label']
            );
            $this->inbox->notifyUser(
                $uid,
                UserNotification::TYPE_AI_MANAGER,
                $empTitle,
                $empBody,
                route('admin.dashboard'),
                'staff_mobile_shift_nudge',
                $today.':'.$uid,
            );

            // 2. Alert Manager + Super Admins
            $recipients = $superAdmins->keyBy(fn (User $u) => (string) $u->id);
            if (! empty($shift['manager_id'])) {
                $manager = User::query()->find($shift['manager_id']);
                if ($manager && $manager->is_active) {
                    $recipients->put((string) $manager->id, $manager);
                }
            }

            $channels = ['bell_fcm', 'ai_manager'];
            foreach ($recipients as $recipient) {
                $this->inbox->notifyUser(
                    (string) $recipient->id,
                    UserNotification::TYPE_AI_MANAGER,
                    $title,
                    $body,
                    $timelineUrl,
                    'staff_mobile_shift',
                    $today.':'.$uid,
                );
                if ($this->maybeSendWhatsApp($recipient, $body)) {
                    $channels[] = 'whatsapp';
                }
            }

            $this->upsertAiManagerShiftFinding($emp, $title, $body, $timelineUrl, 'shift_mobile_only', $today);

            $this->recordAlert($uid, $today, StaffShiftAlert::TYPE_MOBILE_SHIFT, $today, array_values(array_unique($channels)), [
                'on_shift_mobile_seconds' => $onShiftMobileSec,
                'on_shift_desktop_seconds' => $onShiftDesktopSec,
                'is_desktop_mode_spoof' => $isSpoofed,
                'active_devices_count' => (int) ($dev['active_count'] ?? 1),
                'active_devices' => $dev['tooltip'] ?? '',
            ]);

            $alerted++;
        }

        return $alerted;
    }

    /**
     * Flag employees showing sustained "Ghost Online" (>= 45m online with 0 real work
     * alongside fake-active telemetry or pending queue items).
     *
     * @param  \Illuminate\Support\Collection<int, User>  $employees
     * @param  \Illuminate\Support\Collection<string, \Modules\AdminModule\Entities\PeopleProfile>  $profiles
     * @param  \Illuminate\Support\Collection<int, User>  $superAdmins
     */
    private function flagSustainedGhostOnline($employees, $profiles, Carbon $now, string $today, $superAdmins): int
    {
        if ($employees->isEmpty() || ! Schema::hasTable('staff_engagement_buckets')) {
            return 0;
        }

        $dayStart = $now->copy()->startOfDay();
        $shiftsByUser = [];
        foreach ($employees as $emp) {
            $uid = (string) $emp->id;
            $shiftsByUser[$uid] = $this->shiftService->resolveShiftForUser($emp, $now, $profiles->get($uid));
        }

        $verifiedCalls = app(StaffCallCoverageService::class)->verifiedCallIntervalsForUsers($employees, $dayStart, $now);
        $analyses = app(StaffEngagementService::class)->analyzeDayForUsers(
            $employees,
            $dayStart,
            $now,
            $shiftsByUser,
            $verifiedCalls
        );

        $flagged = 0;
        foreach ($employees as $emp) {
            $uid = (string) $emp->id;
            $shift = $shiftsByUser[$uid] ?? null;
            if (! $shift || empty($shift['is_scheduled']) || empty($shift['require_panel_login'])) {
                continue;
            }

            $eng = $analyses[$uid] ?? null;
            if (! $eng) {
                continue;
            }

            $ghostSeconds = (int) ($eng['ghost_online_seconds'] ?? 0);
            $patterns = $eng['patterns'] ?? [];
            $queueTotal = (int) ($eng['pending_queue']['total'] ?? 0);

            if ($ghostSeconds < 2700 || ($patterns === [] && $queueTotal === 0)) {
                continue;
            }

            if ($this->alreadyAlerted($uid, StaffShiftAlert::TYPE_GHOST_ONLINE, $today)) {
                continue;
            }

            $empName = trim($emp->first_name.' '.$emp->last_name) ?: $emp->email;
            $patternLabels = array_map(fn (array $p) => $p['label'], array_slice($patterns, 0, 2));
            $title = 'Low work engagement while online: '.$empName;
            $body = sprintf(
                '%s has %s of Ghost Online time today (%d verified work actions%s).%s',
                $empName,
                (string) ($eng['ghost_online_label'] ?? '45m+'),
                (int) ($eng['work_actions'] ?? 0),
                $queueTotal > 0 ? ', '.$queueTotal.' pending queue items' : '',
                $patternLabels !== [] ? ' Detected: '.implode(', ', $patternLabels).'.' : ''
            );
            $timelineUrl = route('admin.staff-activity.timeline', ['user' => $uid, 'date' => $today]);

            $this->upsertAiManagerShiftFinding($emp, $title, $body, $timelineUrl, 'staff_ghost_online', $today);

            foreach ($superAdmins as $admin) {
                $this->inbox->notifyUser(
                    (string) $admin->id,
                    UserNotification::TYPE_AI_MANAGER,
                    $title,
                    $body,
                    $timelineUrl,
                    'staff_ghost_online',
                    $today.':'.$uid,
                );
            }

            $this->recordAlert($uid, $today, StaffShiftAlert::TYPE_GHOST_ONLINE, $today, ['bell_fcm', 'ai_manager'], [
                'ghost_online_seconds' => $ghostSeconds,
                'work_actions' => (int) ($eng['work_actions'] ?? 0),
                'patterns' => $patternLabels,
            ]);

            $flagged++;
        }

        return $flagged;
    }

    /**
     * Immediate hook called from SuperfoneCallService when an answered call arrives for an offline employee.
     */
    public function handleAnsweredCall(SuperfoneCall $call): void
    {
        if (! $call->employee_user_id || $call->outcome !== 'answered') {
            return;
        }

        $audit = $this->callAuditService->auditCall($call);
        if (! $audit || $audit->audit_status !== SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL) {
            return;
        }

        $employee = User::query()->find($call->employee_user_id);
        if (! $employee) {
            return;
        }

        $this->notifyOfflineCall($employee, $call, now(EmployeeShiftService::TIMEZONE)->toDateString());
    }

    /**
     * @param  array<string, mixed>  $shift
     */
    private function sendLateNudge(User $employee, array $shift, string $today, int $minutesLate, ?string $refKey = null): bool
    {
        $refKey ??= $today;
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_LATE_NUDGE, $refKey)) {
            return false;
        }

        $pendingQueue = $this->pendingCountsForEmployee((string) $employee->id);
        $title = 'Shift started — please log into Admin Panel';
        $body = sprintf(
            'Your shift (%s) started %d min ago and you are not logged into Panun Kaergar Admin yet. You have %d due follow-ups and %d pending call wrap-ups waiting.',
            $shift['window_label'],
            $minutesLate,
            $pendingQueue['followups'],
            $pendingQueue['wrapups']
        );

        $channels = [];
        $this->inbox->notifyUser(
            (string) $employee->id,
            UserNotification::TYPE_AI_MANAGER,
            $title,
            $body,
            route('admin.dashboard'),
            'staff_shift_nudge',
            $refKey.':'.$employee->id,
        );
        $channels[] = 'bell_fcm';

        if ($this->maybeSendWhatsApp($employee, $body)) {
            $channels[] = 'whatsapp';
        }

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_LATE_NUDGE, $refKey, $channels, [
            'minutes_late' => $minutesLate,
            'shift_window' => $shift['window_label'],
        ]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $shift
     * @param  \Illuminate\Support\Collection<int, User>  $superAdmins
     */
    private function sendLateEscalation(User $employee, array $shift, string $today, int $minutesLate, $superAdmins, ?string $refKey = null): bool
    {
        $refKey ??= $today;
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_LATE_ESCALATE, $refKey)) {
            return false;
        }

        $empName = trim($employee->first_name.' '.$employee->last_name) ?: $employee->email;
        $title = 'Staff not logged in for shift: '.$empName;
        $body = sprintf(
            '%s has not logged into the admin panel %d min into their scheduled shift (%s).',
            $empName,
            $minutesLate,
            $shift['window_label']
        );
        $timelineUrl = route('admin.staff-activity.timeline', ['user' => (string) $employee->id, 'date' => $today]);

        $recipients = $superAdmins->keyBy(fn (User $u) => (string) $u->id);
        if (! empty($shift['manager_id'])) {
            $manager = User::query()->find($shift['manager_id']);
            if ($manager && $manager->is_active) {
                $recipients->put((string) $manager->id, $manager);
            }
        }

        $channels = ['bell_fcm'];
        foreach ($recipients as $recipient) {
            $this->inbox->notifyUser(
                (string) $recipient->id,
                UserNotification::TYPE_AI_MANAGER,
                $title,
                $body,
                $timelineUrl,
                'staff_shift_escalation',
                $refKey.':'.$employee->id,
            );
            if ($this->maybeSendWhatsApp($recipient, $body)) {
                $channels[] = 'whatsapp';
            }
        }

        // Also open an AI Manager finding if table exists
        $this->upsertAiManagerShiftFinding($employee, $title, $body, $timelineUrl, 'shift_not_logged_in', $today);

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_LATE_ESCALATE, $refKey, array_values(array_unique($channels)), [
            'minutes_late' => $minutesLate,
            'recipients' => $recipients->keys()->all(),
        ]);

        return true;
    }

    private function sendMidShiftDropNudge(User $employee, string $status, int $dropMinutes, string $today, string $refKey): bool
    {
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_MID_SHIFT_DROP, $refKey)) {
            return false;
        }

        $label = $status === StaffPresenceService::STATUS_IDLE ? 'Idle' : 'Offline';
        $title = 'You appear '.$label.' during shift';
        $body = sprintf('You have been %s in the admin panel for %d min during your shift. Please return to the panel or mark On Break with a reason.', $label, $dropMinutes);

        $channels = ['bell_fcm'];
        $this->inbox->notifyUser(
            (string) $employee->id,
            UserNotification::TYPE_AI_MANAGER,
            $title,
            $body,
            route('admin.dashboard'),
            'staff_mid_shift_drop',
            $refKey,
        );

        if ($this->maybeSendWhatsApp($employee, $body)) {
            $channels[] = 'whatsapp';
        }

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_MID_SHIFT_DROP, $refKey, $channels, [
            'status' => $status,
            'minutes' => $dropMinutes,
        ]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $shift
     * @param  \Illuminate\Support\Collection<int, User>  $superAdmins
     */
    private function sendMidShiftDropEscalation(User $employee, string $status, int $dropMinutes, string $today, string $refKey, array $shift, $superAdmins): bool
    {
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_MID_SHIFT_ESCALATE, $refKey)) {
            return false;
        }

        $empName = trim($employee->first_name.' '.$employee->last_name) ?: $employee->email;
        $label = $status === StaffPresenceService::STATUS_IDLE ? 'Idle' : 'Offline';
        $title = $empName.' is '.$label.' mid-shift ('.$dropMinutes.'m)';
        $body = sprintf('%s has been %s for %d min during shift (%s) without marking On Break.', $empName, $label, $dropMinutes, $shift['window_label']);
        $timelineUrl = route('admin.staff-activity.timeline', ['user' => (string) $employee->id, 'date' => $today]);

        foreach ($superAdmins as $admin) {
            $this->inbox->notifyUser(
                (string) $admin->id,
                UserNotification::TYPE_AI_MANAGER,
                $title,
                $body,
                $timelineUrl,
                'staff_mid_shift_escalate',
                $refKey,
            );
        }

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_MID_SHIFT_ESCALATE, $refKey, ['bell_fcm'], [
            'status' => $status,
            'minutes' => $dropMinutes,
        ]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $shift
     */
    private function totalOnShiftBreakMinutesToday(string $userId, array $shift, Carbon $now): int
    {
        if (! Schema::hasTable('staff_presence_periods')) {
            return 0;
        }

        $windows = EmployeeShiftService::shiftWindows($shift);
        if ($windows === []) {
            return 0;
        }

        $shiftStartDb = EmployeeShiftService::toDbTime($windows[0]['start']);
        $nowDb = EmployeeShiftService::toDbTime($now);

        $periods = StaffPresencePeriod::query()
            ->where('user_id', $userId)
            ->whereIn('status', [StaffPresenceService::STATUS_ON_BREAK, StaffPresenceService::STATUS_AWAY])
            ->where('started_at', '<=', $nowDb)
            ->where(function ($q) use ($shiftStartDb) {
                $q->where('ended_at', '>=', $shiftStartDb)->orWhereNull('ended_at');
            })
            ->get();

        $totalSeconds = 0;
        foreach ($periods as $p) {
            $pStart = $p->started_at->copy()->timezone(EmployeeShiftService::TIMEZONE);
            $pEnd = $p->ended_at ? $p->ended_at->copy()->timezone(EmployeeShiftService::TIMEZONE) : $now->copy();
            foreach ($windows as $win) {
                $s = $pStart->copy()->max($win['start']);
                $e = $pEnd->copy()->min($win['end'])->min($now);
                if ($e->gt($s)) {
                    $totalSeconds += (int) $s->diffInSeconds($e);
                }
            }
        }

        return (int) floor($totalSeconds / 60);
    }

    private function sendBreakOverdueNudge(
        User $employee,
        string $status,
        int $breakMinutes,
        int $expectedMinutes,
        int $totalBreakMinutes,
        int $maxBreakMinutes,
        string $today,
        string $refKey
    ): bool {
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_BREAK_OVERDUE_NUDGE, $refKey)) {
            return false;
        }

        $label = $status === StaffPresenceService::STATUS_ON_BREAK ? 'On Break' : 'Busy';
        $title = 'Break time exceeded — please return Online';
        $detail = ($expectedMinutes > 0 && $breakMinutes >= ($expectedMinutes + 5))
            ? sprintf('You have been %s for %dm (expected %dm).', $label, $breakMinutes, $expectedMinutes)
            : sprintf('Your total break/busy time today (%dm) has exceeded your shift allowance (%dm).', $totalBreakMinutes, $maxBreakMinutes);
        $body = $detail.' Please switch back to Online in the Admin Panel.';

        $channels = ['bell_fcm'];
        $this->inbox->notifyUser(
            (string) $employee->id,
            UserNotification::TYPE_AI_MANAGER,
            $title,
            $body,
            route('admin.dashboard'),
            'staff_break_overdue_nudge',
            $refKey,
        );

        if ($this->maybeSendWhatsApp($employee, $body)) {
            $channels[] = 'whatsapp';
        }

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_BREAK_OVERDUE_NUDGE, $refKey, $channels, [
            'status' => $status,
            'break_minutes' => $breakMinutes,
            'expected_minutes' => $expectedMinutes,
            'total_break_minutes' => $totalBreakMinutes,
            'max_break_minutes' => $maxBreakMinutes,
        ]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $shift
     * @param  \Illuminate\Support\Collection<int, User>  $superAdmins
     */
    private function sendBreakOverdueEscalation(
        User $employee,
        string $status,
        int $breakMinutes,
        int $expectedMinutes,
        int $totalBreakMinutes,
        int $maxBreakMinutes,
        string $today,
        string $refKey,
        array $shift,
        $superAdmins
    ): bool {
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_BREAK_OVERDUE_ESCALATE, $refKey)) {
            return false;
        }

        $empName = trim($employee->first_name.' '.$employee->last_name) ?: $employee->email;
        $label = $status === StaffPresenceService::STATUS_ON_BREAK ? 'On Break' : 'Busy';
        $title = 'Extended '.$label.' alert: '.$empName.' ('.$breakMinutes.'m)';
        $body = sprintf(
            '%s has been %s for %dm%s during shift (%s). Total break/busy today: %dm / %dm allowed.',
            $empName,
            $label,
            $breakMinutes,
            $expectedMinutes > 0 ? ' (expected '.$expectedMinutes.'m)' : '',
            $shift['window_label'],
            $totalBreakMinutes,
            $maxBreakMinutes
        );
        $timelineUrl = route('admin.staff-activity.timeline', ['user' => (string) $employee->id, 'date' => $today]);

        $recipients = $superAdmins->keyBy(fn (User $u) => (string) $u->id);
        if (! empty($shift['manager_id'])) {
            $manager = User::query()->find($shift['manager_id']);
            if ($manager && $manager->is_active) {
                $recipients->put((string) $manager->id, $manager);
            }
        }

        $channels = ['bell_fcm', 'ai_manager'];
        foreach ($recipients as $recipient) {
            $this->inbox->notifyUser(
                (string) $recipient->id,
                UserNotification::TYPE_AI_MANAGER,
                $title,
                $body,
                $timelineUrl,
                'staff_break_overdue_escalate',
                $refKey,
            );
            if ($this->maybeSendWhatsApp($recipient, $body)) {
                $channels[] = 'whatsapp';
            }
        }

        $this->upsertAiManagerShiftFinding($employee, $title, $body, $timelineUrl, 'shift_break_overdue', $today);

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_BREAK_OVERDUE_ESCALATE, $refKey, array_values(array_unique($channels)), [
            'status' => $status,
            'break_minutes' => $breakMinutes,
            'expected_minutes' => $expectedMinutes,
            'total_break_minutes' => $totalBreakMinutes,
            'max_break_minutes' => $maxBreakMinutes,
        ]);

        return true;
    }

    private function hasRecentWorkAction(string $userId, Carbon $since, Carbon $now): bool
    {
        $sinceDb = EmployeeShiftService::toDbTime($since);
        $nowDb = EmployeeShiftService::toDbTime($now);

        if (Schema::hasTable('staff_activity_logs')) {
            $hasLog = \Illuminate\Support\Facades\DB::table('staff_activity_logs')
                ->where('user_id', $userId)
                ->where('category', \Modules\AdminModule\Entities\StaffActivityLog::CATEGORY_ACTION)
                ->whereBetween('occurred_at', [$sinceDb, $nowDb])
                ->exists();
            if ($hasLog) {
                return true;
            }
        }

        if (Schema::hasTable('lead_followups') && Schema::hasColumn('lead_followups', 'created_by')) {
            if (LeadFollowup::query()
                ->where('created_by', $userId)
                ->whereBetween('created_at', [$sinceDb, $nowDb])
                ->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $shift
     * @param  \Illuminate\Support\Collection<int, User>  $superAdmins
     */
    private function sendBackgroundTabAlert(
        User $employee,
        int $bgMinutes,
        int $bgFlagLimit,
        string $today,
        string $refKey,
        array $shift,
        $superAdmins
    ): bool {
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_BACKGROUND_TAB, $refKey)) {
            return false;
        }

        $empName = trim($employee->first_name.' '.$employee->last_name) ?: $employee->email;
        $timelineUrl = route('admin.staff-activity.timeline', ['user' => (string) $employee->id, 'date' => $today]);

        // Nudge the employee
        $empTitle = 'Admin panel in background for '.$bgMinutes.'m';
        $empBody = 'Your admin panel tab has been hidden in the background for '.$bgMinutes.'m with 0 work actions during your shift. Please return to the panel or set On Break if you stepped away.';
        $this->inbox->notifyUser(
            (string) $employee->id,
            UserNotification::TYPE_AI_MANAGER,
            $empTitle,
            $empBody,
            $timelineUrl,
            'staff_background_tab',
            $refKey,
        );

        // Alert Manager + Super Admins + AI Manager Finding
        $mgrTitle = 'Background tab alert: '.$empName.' ('.$bgMinutes.'m)';
        $mgrBody = sprintf(
            '%s has kept the admin panel hidden in a background tab for %dm (limit %dm) with 0 work actions during shift (%s).',
            $empName,
            $bgMinutes,
            $bgFlagLimit,
            $shift['window_label']
        );

        $recipients = $superAdmins->keyBy(fn (User $u) => (string) $u->id);
        if (! empty($shift['manager_id'])) {
            $manager = User::query()->find($shift['manager_id']);
            if ($manager && $manager->is_active) {
                $recipients->put((string) $manager->id, $manager);
            }
        }

        $channels = ['bell_fcm', 'ai_manager'];
        foreach ($recipients as $recipient) {
            if ((string) $recipient->id === (string) $employee->id) {
                continue;
            }
            $this->inbox->notifyUser(
                (string) $recipient->id,
                UserNotification::TYPE_AI_MANAGER,
                $mgrTitle,
                $mgrBody,
                $timelineUrl,
                'staff_background_tab',
                $refKey,
            );
            if ($this->maybeSendWhatsApp($recipient, $mgrBody)) {
                $channels[] = 'whatsapp';
            }
        }

        $this->upsertAiManagerShiftFinding($employee, $mgrTitle, $mgrBody, $timelineUrl, 'shift_background_tab', $today);

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_BACKGROUND_TAB, $refKey, array_values(array_unique($channels)), [
            'background_minutes' => $bgMinutes,
            'limit_minutes' => $bgFlagLimit,
        ]);

        return true;
    }

    private function alertRecentOfflineCalls(string $today): int
    {
        if (! Schema::hasTable('superfone_call_panel_audits')) {
            return 0;
        }

        $audits = SuperfoneCallPanelAudit::query()
            ->where('audit_status', SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL)
            ->where('call_started_at', '>=', now()->subHours(2))
            ->with(['call', 'employee'])
            ->get();

        $sent = 0;
        foreach ($audits as $audit) {
            if (! $audit->call || ! $audit->employee) {
                continue;
            }
            if ($this->notifyOfflineCall($audit->employee, $audit->call, $today)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function notifyOfflineCall(User $employee, SuperfoneCall $call, string $today): bool
    {
        $refKey = 'call:'.$call->id;
        if ($this->alreadyAlerted((string) $employee->id, StaffShiftAlert::TYPE_OFFLINE_CALL, $refKey)) {
            return false;
        }

        $target = $call->lead_id ? 'Lead #'.$call->lead_id : ($call->customer_phone ?: 'caller');
        $title = 'Call handled while offline from Admin Panel';
        $body = sprintf(
            'You handled a %s call with %s while not logged into the admin panel. Please log in to check details and complete wrap-up.',
            strtolower($call->directionLabel()),
            $target
        );

        $url = $call->lead_id ? route('admin.lead.show', $call->lead_id) : route('admin.calls.show', $call->id);
        $channels = ['bell_fcm'];
        $this->inbox->notifyUser(
            (string) $employee->id,
            UserNotification::TYPE_AI_MANAGER,
            $title,
            $body,
            $url,
            'staff_offline_call',
            $refKey,
        );

        if ($this->maybeSendWhatsApp($employee, $body)) {
            $channels[] = 'whatsapp';
        }

        $this->recordAlert((string) $employee->id, $today, StaffShiftAlert::TYPE_OFFLINE_CALL, $refKey, $channels, [
            'call_id' => $call->id,
            'lead_id' => $call->lead_id,
        ]);

        return true;
    }

    /**
     * @return array{followups: int, wrapups: int}
     */
    private function pendingCountsForEmployee(string $userId): array
    {
        $followups = 0;
        $wrapups = 0;

        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'next_followup_at')) {
            $followups = \Modules\LeadManagement\Entities\Lead::query()
                ->where('handled_by', $userId)
                ->whereNotNull('next_followup_at')
                ->where('next_followup_at', '<=', now())
                ->count();
        }

        if (Schema::hasTable('superfone_calls') && Schema::hasColumn('superfone_calls', 'wrapup_required_at')) {
            $wrapups = SuperfoneCall::query()
                ->where('employee_user_id', $userId)
                ->whereNotNull('wrapup_required_at')
                ->whereNull('wrapup_completed_at')
                ->count();
        }

        return ['followups' => $followups, 'wrapups' => $wrapups];
    }

    private function maybeSendWhatsApp(User $recipient, string $text): bool
    {
        $settings = $this->shiftService->settings();
        if (! $settings->whatsapp_alerts_enabled) {
            return false;
        }

        $template = trim((string) ($settings->whatsapp_template_name ?? ''));
        $phone = trim((string) ($recipient->phone ?? ''));
        if ($template === '' || $phone === '') {
            return false;
        }

        try {
            $error = null;
            $ok = app(WhatsAppCloudService::class)->sendTemplateMessage(
                $phone,
                $template,
                (string) ($settings->whatsapp_template_language ?: 'en'),
                [mb_substr($text, 0, 900)],
                $error
            );

            return (bool) $ok;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function upsertAiManagerShiftFinding(User $employee, string $title, string $problem, string $url, string $ruleKey, string $today): void
    {
        if (! Schema::hasTable('ai_manager_findings')) {
            return;
        }

        $fingerprint = $ruleKey.':'.$employee->id.':'.$today;
        $now = now();

        AiManagerFinding::query()->updateOrCreate(
            ['fingerprint' => $fingerprint],
            [
                'rule_key' => $ruleKey,
                'severity' => 'high',
                'entity_type' => 'employee',
                'entity_id' => (string) $employee->id,
                'owner_user_id' => (string) $employee->id,
                'title' => $title,
                'problem' => $problem,
                'fix_steps' => [
                    'Contact the employee to verify shift availability.',
                    'Ensure they log into the admin panel and review overdue follow-ups.',
                ],
                'visit_url' => $url,
                'visit_label' => 'Open Timeline',
                'focus_key' => 'staff_shift',
                'status' => 'open',
                'first_detected_at' => $now,
                'last_detected_at' => $now,
            ]
        );
    }

    private function alreadyAlerted(string $userId, string $type, string $refKey): bool
    {
        if (! Schema::hasTable('staff_shift_alerts')) {
            return false;
        }

        return StaffShiftAlert::query()
            ->where('user_id', $userId)
            ->where('alert_type', $type)
            ->where('reference_key', $refKey)
            ->exists();
    }

    /**
     * @param  list<string>  $channels
     * @param  array<string, mixed>  $meta
     */
    private function recordAlert(string $userId, string $today, string $type, string $refKey, array $channels, array $meta = []): void
    {
        if (! Schema::hasTable('staff_shift_alerts')) {
            return;
        }

        StaffShiftAlert::query()->firstOrCreate(
            [
                'user_id' => $userId,
                'alert_type' => $type,
                'reference_key' => $refKey,
            ],
            [
                'shift_date' => $today,
                'sent_channels' => $channels,
                'meta' => $meta,
                'sent_at' => now(),
            ]
        );
    }
}
