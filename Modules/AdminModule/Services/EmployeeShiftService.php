<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\PeopleHoliday;
use Modules\AdminModule\Entities\PeopleLeaveRequest;
use Modules\AdminModule\Entities\PeopleProfile;
use Modules\AdminModule\Entities\PeopleShiftOverride;
use Modules\AdminModule\Entities\PeopleShiftTemplate;
use Modules\AdminModule\Entities\PeopleShiftWeeklySchedule;
use Modules\AdminModule\Entities\PeopleTimesheetSetting;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Entities\StaffShiftSetting;
use Modules\UserManagement\Entities\User;

class EmployeeShiftService
{
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * Convert any Carbon instant into the application's DB storage timezone
     * so Eloquent/SQL `Y-m-d H:i:s` bindings always compare accurately.
     */
    public static function toDbTime(CarbonInterface $dt): Carbon
    {
        return Carbon::instance($dt)->copy()->timezone((string) config('app.timezone', 'UTC'));
    }

    /**
     * Normalize any raw shift slot list into sorted, deduplicated HH:MM pairs.
     *
     * @return list<array{start: string, end: string}>
     */
    public static function normalizeSlots(mixed $rawSlots): array
    {
        if (! is_array($rawSlots) || $rawSlots === []) {
            return [];
        }

        $clean = [];
        foreach ($rawSlots as $slot) {
            if (! is_array($slot)) {
                continue;
            }
            $s = self::normalizeTimeStatic(isset($slot['start']) ? (string) $slot['start'] : (isset($slot['start_time']) ? (string) $slot['start_time'] : null));
            $e = self::normalizeTimeStatic(isset($slot['end']) ? (string) $slot['end'] : (isset($slot['end_time']) ? (string) $slot['end_time'] : null));
            if ($s === null || $e === null || $s === $e) {
                continue;
            }
            $clean[$s.'|'.$e] = ['start' => $s, 'end' => $e];
        }

        $list = array_values($clean);
        usort($list, fn (array $a, array $b) => strcmp($a['start'], $b['start']) ?: strcmp($a['end'], $b['end']));

        return $list;
    }

    public static function normalizeTimeStatic(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $trimmed, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return null;
    }

    /**
     * Format HH:MM into compact spreadsheet-style 12-hour string (e.g. "8 AM", "11:30 AM", "6 PM").
     */
    public static function formatHumanTime(string $hhmm): string
    {
        $norm = self::normalizeTimeStatic($hhmm);
        if ($norm === null) {
            return $hhmm;
        }
        [$h, $m] = array_map('intval', explode(':', $norm));
        $ampm = $h >= 12 ? 'PM' : 'AM';
        $h12 = $h % 12;
        if ($h12 === 0) {
            $h12 = 12;
        }

        return $m === 0
            ? sprintf('%d %s', $h12, $ampm)
            : sprintf('%d:%02d %s', $h12, $m, $ampm);
    }

    /**
     * Format normalized slots into spreadsheet-style label (e.g. "8 AM–12 PM, 6 PM–10 PM").
     *
     * @param  list<array{start: string, end: string}>  $slots
     */
    public static function formatHumanSlots(array $slots): string
    {
        $parts = [];
        foreach ($slots as $slot) {
            $parts[] = self::formatHumanTime($slot['start']).'–'.self::formatHumanTime($slot['end']);
        }

        return implode(', ', $parts);
    }

    /**
     * Format normalized slots into 24-hour label (e.g. "09:00 – 18:00" or "08:00 – 12:00, 18:00 – 22:00").
     *
     * @param  list<array{start: string, end: string}>  $slots
     */
    public static function format24hSlots(array $slots): string
    {
        $parts = [];
        foreach ($slots as $slot) {
            $parts[] = $slot['start'].' – '.$slot['end'];
        }

        return implode(', ', $parts);
    }

    /**
     * Total scheduled minutes across a list of normalized slots.
     *
     * @param  list<array{start: string, end: string}>  $slots
     */
    public static function slotsTotalMinutes(array $slots): int
    {
        $total = 0;
        foreach ($slots as $slot) {
            [$sh, $sm] = array_map('intval', explode(':', $slot['start']));
            [$eh, $em] = array_map('intval', explode(':', $slot['end']));
            $sMin = $sh * 60 + $sm;
            $eMin = $eh * 60 + $em;
            if ($eMin <= $sMin) {
                $eMin += 24 * 60;
            }
            $total += max(0, $eMin - $sMin);
        }

        return $total;
    }

    public static function formatHoursMinutes(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        if ($h > 0 && $m > 0) {
            return $h.'h '.$m.'m';
        }
        if ($h > 0) {
            return $h.'h';
        }

        return $m.'m';
    }

    /**
     * Extract resolved shift windows from a resolved shift array (supports single & split shifts).
     *
     * @param  array<string, mixed>  $shift
     * @return list<array{
     *     index: int,
     *     start: Carbon,
     *     end: Carbon,
     *     grace_end: Carbon,
     *     start_time: string,
     *     end_time: string,
     *     label: string,
     *     human_label: string,
     *     duration_minutes: int
     * }>
     */
    public static function shiftWindows(array $shift): array
    {
        if (empty($shift['is_scheduled'])) {
            return [];
        }

        if (! empty($shift['shift_windows']) && is_array($shift['shift_windows'])) {
            return $shift['shift_windows'];
        }

        if (! empty($shift['shift_start']) && ! empty($shift['shift_end'])) {
            /** @var Carbon $s */
            $s = $shift['shift_start'];
            /** @var Carbon $e */
            $e = $shift['shift_end'];
            $graceMin = max(0, (int) ($shift['grace_minutes'] ?? 10));
            $st = (string) ($shift['start_time'] ?? $s->format('H:i'));
            $et = (string) ($shift['end_time'] ?? $e->format('H:i'));

            return [[
                'index' => 0,
                'start' => $s,
                'end' => $e,
                'grace_end' => $shift['grace_end'] ?? $s->copy()->addMinutes($graceMin),
                'start_time' => $st,
                'end_time' => $et,
                'label' => $st.' – '.$et,
                'human_label' => self::formatHumanTime($st).'–'.self::formatHumanTime($et),
                'duration_minutes' => max(0, (int) $s->diffInMinutes($e)),
            ]];
        }

        return [];
    }

    /**
     * Check whether a timestamp falls inside ANY scheduled shift window.
     *
     * @param  array<string, mixed>  $shift
     */
    public static function isMomentInShift(array $shift, CarbonInterface $moment): bool
    {
        return self::activeWindowAt($shift, $moment) !== null;
    }

    /**
     * Return the shift window active at `$moment`, or null if off-shift / between split shifts.
     *
     * @param  array<string, mixed>  $shift
     * @return ?array<string, mixed>
     */
    public static function activeWindowAt(array $shift, CarbonInterface $moment): ?array
    {
        $m = Carbon::instance($moment)->copy()->timezone(self::TIMEZONE);
        foreach (self::shiftWindows($shift) as $win) {
            if ($m->gte($win['start']) && $m->lte($win['end'])) {
                return $win;
            }
        }

        return null;
    }

    /**
     * Return the next upcoming shift window after `$moment` on the same day, if any.
     *
     * @param  array<string, mixed>  $shift
     * @return ?array<string, mixed>
     */
    public static function nextWindowAfter(array $shift, CarbonInterface $moment): ?array
    {
        $m = Carbon::instance($moment)->copy()->timezone(self::TIMEZONE);
        foreach (self::shiftWindows($shift) as $win) {
            if ($win['start']->gt($m)) {
                return $win;
            }
        }

        return null;
    }

    /**
     * Check whether interval [start, end] lies completely inside any single scheduled shift window.
     *
     * @param  array<string, mixed>  $shift
     */
    public static function isIntervalInShift(array $shift, CarbonInterface $start, CarbonInterface $end): bool
    {
        $s = Carbon::instance($start)->copy()->timezone(self::TIMEZONE);
        $e = Carbon::instance($end)->copy()->timezone(self::TIMEZONE);
        foreach (self::shiftWindows($shift) as $win) {
            if ($s->gte($win['start']) && $e->lte($win['end'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether interval [start, end] overlaps ANY scheduled shift window.
     *
     * @param  array<string, mixed>  $shift
     */
    public static function doesIntervalOverlapShift(array $shift, CarbonInterface $start, CarbonInterface $end): bool
    {
        $s = Carbon::instance($start)->copy()->timezone(self::TIMEZONE);
        $e = Carbon::instance($end)->copy()->timezone(self::TIMEZONE);
        foreach (self::shiftWindows($shift) as $win) {
            if ($e->gt($win['start']) && $s->lt($win['end'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return all off-shift complement intervals within [dayStart, dayEnd]
     * (before Shift 1, between Shift 1 & Shift 2, after last Shift).
     *
     * @param  array<string, mixed>  $shift
     * @return list<array{start: Carbon, end: Carbon}>
     */
    public static function offShiftIntervalsForDay(array $shift, Carbon $dayStart, Carbon $dayEnd): array
    {
        if (! $dayEnd->gt($dayStart)) {
            return [];
        }

        $windows = self::shiftWindows($shift);
        if ($windows === []) {
            return [['start' => $dayStart->copy(), 'end' => $dayEnd->copy()]];
        }

        $out = [];
        $cursor = $dayStart->copy();

        foreach ($windows as $win) {
            $wStart = $win['start']->copy()->max($dayStart)->min($dayEnd);
            $wEnd = $win['end']->copy()->max($dayStart)->min($dayEnd);

            if ($wStart->gt($cursor)) {
                $out[] = ['start' => $cursor->copy(), 'end' => $wStart->copy()];
            }
            if ($wEnd->gt($cursor)) {
                $cursor = $wEnd->copy();
            }
        }

        if ($dayEnd->gt($cursor)) {
            $out[] = ['start' => $cursor->copy(), 'end' => $dayEnd->copy()];
        }

        return $out;
    }

    private ?StaffShiftSetting $cachedSettings = null;

    /** @var array<string, array<string, mixed>> */
    private array $shiftCache = [];

    /** @var ?list<string> */
    private ?array $cachedCompanyWeekOff = null;

    public function settings(): StaffShiftSetting
    {
        if ($this->cachedSettings !== null) {
            return $this->cachedSettings;
        }

        if (! Schema::hasTable('staff_shift_settings')) {
            return $this->cachedSettings = new StaffShiftSetting([
                'idle_cutoff_minutes' => 5,
                'offline_timeout_minutes' => 10,
                'background_flag_minutes' => 15,
                'away_modal_min_minutes' => 5,
                'away_modal_allow_snooze' => true,
                'nudge_after_minutes' => 10,
                'escalate_after_minutes' => 20,
                'mid_shift_drop_minutes' => 15,
                'mobile_shift_alert_minutes' => 15,
                'call_check_before_minutes' => 2,
                'call_check_after_minutes' => 1,
                'call_post_check_minutes' => 15,
                'whatsapp_alerts_enabled' => false,
                'whatsapp_template_language' => 'en',
                'default_shift_start' => '09:00',
                'default_shift_end' => '18:00',
            ]);
        }

        $row = StaffShiftSetting::query()->first();
        if (! $row) {
            $defaults = [
                'idle_cutoff_minutes' => 5,
                'background_flag_minutes' => 15,
                'away_modal_min_minutes' => 5,
                'away_modal_allow_snooze' => true,
                'nudge_after_minutes' => 10,
                'escalate_after_minutes' => 20,
                'mid_shift_drop_minutes' => 15,
                'call_check_before_minutes' => 2,
                'call_check_after_minutes' => 1,
                'call_post_check_minutes' => 15,
                'whatsapp_alerts_enabled' => false,
                'whatsapp_template_language' => 'en',
                'default_shift_start' => '09:00',
                'default_shift_end' => '18:00',
            ];
            if (Schema::hasColumn('staff_shift_settings', 'mobile_shift_alert_minutes')) {
                $defaults['mobile_shift_alert_minutes'] = 15;
            }
            if (Schema::hasColumn('staff_shift_settings', 'offline_timeout_minutes')) {
                $defaults['offline_timeout_minutes'] = 10;
            }
            $row = StaffShiftSetting::query()->create($defaults);
        }

        return $this->cachedSettings = $row;
    }

    public function clearCache(): void
    {
        $this->cachedSettings = null;
        $this->shiftCache = [];
        $this->cachedCompanyWeekOff = null;
    }

    /**
     * Resolve shift schedule for one user on a given date (IST).
     *
     * @param  ?array<string, mixed>  $prefetched
     * @return array<string, mixed>
     */
    public function resolveShiftForUser(
        User|string $user,
        ?CarbonInterface $date = null,
        ?PeopleProfile $profile = null,
        ?array $prefetched = null
    ): array {
        $userId = $user instanceof User ? (string) $user->id : (string) $user;
        $day = ($date ? Carbon::instance($date) : now(self::TIMEZONE))->copy()->timezone(self::TIMEZONE);
        $dateKey = $day->toDateString();
        $cacheKey = $userId.'|'.$dateKey;

        if ($prefetched === null && isset($this->shiftCache[$cacheKey])) {
            return $this->shiftCache[$cacheKey];
        }

        $settings = $this->settings();

        if ($profile === null && Schema::hasTable('people_profiles')) {
            $profile = PeopleProfile::query()
                ->with('shiftTemplate')
                ->where('user_id', $userId)
                ->first();
        } elseif ($profile !== null && ! $profile->relationLoaded('shiftTemplate') && Schema::hasTable('people_shift_templates')) {
            $profile->load('shiftTemplate');
        }

        $userType = $user instanceof User ? (string) $user->user_type : (string) User::query()->where('id', $userId)->value('user_type');
        $requireLogin = $userType === 'super-admin'
            ? false
            : ($profile ? $profile->requiresPanelLogin() : true);

        $workLocation = $profile ? PeopleProfile::workLocationLabel($profile->work_location) : '';
        $department = $profile ? (string) ($profile->department ?? '') : '';
        $managerId = $profile && $profile->manager_id ? (string) $profile->manager_id : null;

        // 1. Check date-specific shift override first
        if ($prefetched !== null && array_key_exists('override', $prefetched)) {
            /** @var ?PeopleShiftOverride $override */
            $override = $prefetched['override'];
        } else {
            $override = Schema::hasTable('people_shift_overrides')
                ? PeopleShiftOverride::query()
                    ->where('user_id', $userId)
                    ->whereDate('shift_date', $dateKey)
                    ->first()
                : null;
        }

        if ($override && $override->is_off) {
            return $this->shiftCache[$cacheKey] = $this->offDayResult(
                $dateKey,
                StaffPresencePeriod::SHIFT_WEEK_OFF,
                $override->note ? 'Off ('.$override->note.')' : 'Day Off (Override)',
                $requireLogin,
                $workLocation,
                $department,
                $managerId,
                'override',
                true,
                (string) $override->id,
                $override->note
            );
        }

        // 2. Check Holiday (unless override explicitly gave them a shift)
        if (! $override) {
            if ($prefetched !== null && array_key_exists('holiday', $prefetched)) {
                /** @var ?PeopleHoliday $holiday */
                $holiday = $prefetched['holiday'];
            } else {
                $holiday = Schema::hasTable('people_holidays')
                    ? PeopleHoliday::query()->whereDate('holiday_on', $dateKey)->first()
                    : null;
            }
            if ($holiday) {
                return $this->shiftCache[$cacheKey] = $this->offDayResult(
                    $dateKey,
                    StaffPresencePeriod::SHIFT_HOLIDAY,
                    'Holiday: '.$holiday->name,
                    $requireLogin,
                    $workLocation,
                    $department,
                    $managerId,
                    'holiday'
                );
            }
        }

        // 3. Check Approved Leave (unless override explicitly scheduled them)
        $partialLeave = null;
        if (! $override) {
            if ($prefetched !== null && array_key_exists('leave', $prefetched)) {
                /** @var ?PeopleLeaveRequest $leave */
                $leave = $prefetched['leave'];
            } else {
                $leave = Schema::hasTable('people_leave_requests')
                    ? PeopleLeaveRequest::query()
                        ->where('user_id', $userId)
                        ->where('status', 'approved')
                        ->whereDate('starts_on', '<=', $dateKey)
                        ->whereDate('ends_on', '>=', $dateKey)
                        ->first()
                    : null;
            }

            if ($leave) {
                $isPartial = filled($leave->from_time) && filled($leave->to_time);
                if (! $isPartial) {
                    return $this->shiftCache[$cacheKey] = $this->offDayResult(
                        $dateKey,
                        StaffPresencePeriod::SHIFT_ON_LEAVE,
                        'On Leave',
                        $requireLogin,
                        $workLocation,
                        $department,
                        $managerId,
                        'leave'
                    );
                }
                $partialLeave = $leave;
            }
        }

        // 4. Check per-weekday recurring schedule (people_shift_weekly_schedules)
        $dayKey = strtolower($day->format('D')); // mon..sun
        if ($prefetched !== null && array_key_exists('weekly', $prefetched)) {
            /** @var ?PeopleShiftWeeklySchedule $weeklyRow */
            $weeklyRow = $prefetched['weekly'];
        } else {
            $weeklyRow = Schema::hasTable('people_shift_weekly_schedules')
                ? PeopleShiftWeeklySchedule::query()
                    ->where('user_id', $userId)
                    ->where('day_of_week', $dayKey)
                    ->first()
                : null;
        }

        if (! $override && $weeklyRow && $weeklyRow->is_off) {
            return $this->shiftCache[$cacheKey] = $this->offDayResult(
                $dateKey,
                StaffPresencePeriod::SHIFT_WEEK_OFF,
                'Week Off',
                $requireLogin,
                $workLocation,
                $department,
                $managerId,
                'weekly'
            );
        }

        // 5. Fallback Week-Off check (only if no date override and no weekly schedule row for this weekday)
        if (! $override && ! $weeklyRow && $this->isWeekOffDay($day, $profile)) {
            return $this->shiftCache[$cacheKey] = $this->offDayResult(
                $dateKey,
                StaffPresencePeriod::SHIFT_WEEK_OFF,
                'Week Off',
                $requireLogin,
                $workLocation,
                $department,
                $managerId,
                'week_off'
            );
        }

        // 6. Resolve shift slots (override -> weekly -> profile -> template -> default)
        $template = $profile?->shiftTemplate;
        $slots = [];
        $source = 'default';

        if ($override) {
            $slots = $override->resolvedSlots();
            $source = 'override';
        }

        if ($slots === [] && $weeklyRow && ! $weeklyRow->is_off) {
            $slots = self::normalizeSlots($weeklyRow->shift_slots);
            if ($slots !== []) {
                $source = 'weekly';
            }
        }

        if ($slots === [] && $profile) {
            $profileSlots = self::normalizeSlots($profile->shift_slots ?? null);
            if ($profileSlots !== []) {
                $slots = $profileSlots;
                $source = 'profile';
            } else {
                $ps = $this->normalizeTime($profile->shift_start_time);
                $pe = $this->normalizeTime($profile->shift_end_time);
                if ($ps !== null && $pe !== null) {
                    $slots = [['start' => $ps, 'end' => $pe]];
                    $source = 'profile';
                }
            }
        }

        if ($slots === [] && $template) {
            $tplSlots = $template->resolvedSlots();
            if ($tplSlots !== []) {
                $slots = $tplSlots;
                $source = 'template';
            }
        }

        if ($slots === []) {
            $defStart = $this->normalizeTime($settings->default_shift_start) ?? '09:00';
            $defEnd = $this->normalizeTime($settings->default_shift_end) ?? '18:00';
            $slots = [['start' => $defStart, 'end' => $defEnd]];
            $source = 'default';
        }

        $graceMinutes = (int) ($profile?->shift_grace_minutes
            ?? $template?->grace_minutes
            ?? 10);
        $maxBreakMinutes = (int) ($template?->max_break_minutes ?? 45);

        // Build Carbon shift windows
        $windows = [];
        $rawSlotsFinal = [];
        foreach ($slots as $slot) {
            $wStart = Carbon::parse($dateKey.' '.$slot['start'].':00', self::TIMEZONE);
            $wEnd = Carbon::parse($dateKey.' '.$slot['end'].':00', self::TIMEZONE);
            if ($wEnd->lte($wStart)) {
                $wEnd->addDay();
            }

            // Adjust for partial-day leave if applicable
            if ($partialLeave && filled($partialLeave->from_time) && filled($partialLeave->to_time)) {
                $leaveStart = Carbon::parse($dateKey.' '.substr((string) $partialLeave->from_time, 0, 5).':00', self::TIMEZONE);
                $leaveEnd = Carbon::parse($dateKey.' '.substr((string) $partialLeave->to_time, 0, 5).':00', self::TIMEZONE);

                // Entire slot covered by partial leave
                if ($leaveStart->lte($wStart) && $leaveEnd->gte($wEnd)) {
                    continue;
                }
                if ($leaveStart->lte($wStart) && $leaveEnd->gt($wStart) && $leaveEnd->lt($wEnd)) {
                    $wStart = $leaveEnd->copy();
                } elseif ($leaveEnd->gte($wEnd) && $leaveStart->gt($wStart) && $leaveStart->lt($wEnd)) {
                    $wEnd = $leaveStart->copy();
                }
            }

            if (! $wEnd->gt($wStart)) {
                continue;
            }

            $st = $wStart->format('H:i');
            $et = $wEnd->format('H:i');
            $rawSlotsFinal[] = ['start' => $st, 'end' => $et];
            $windows[] = [
                'index' => count($windows),
                'start' => $wStart,
                'end' => $wEnd,
                'grace_end' => $wStart->copy()->addMinutes(max(0, $graceMinutes)),
                'start_time' => $st,
                'end_time' => $et,
                'label' => $st.' – '.$et,
                'human_label' => self::formatHumanTime($st).'–'.self::formatHumanTime($et),
                'duration_minutes' => max(0, (int) $wStart->diffInMinutes($wEnd)),
            ];
        }

        if ($windows === []) {
            return $this->shiftCache[$cacheKey] = $this->offDayResult(
                $dateKey,
                StaffPresencePeriod::SHIFT_ON_LEAVE,
                'On Leave',
                $requireLogin,
                $workLocation,
                $department,
                $managerId,
                'leave'
            );
        }

        $firstWin = $windows[0];
        $lastWin = $windows[count($windows) - 1];
        $totalMinutes = array_sum(array_column($windows, 'duration_minutes'));

        $templateName = match ($source) {
            'override' => 'Override',
            'weekly' => 'Weekly Roster',
            'profile' => 'Custom Shift',
            'template' => $template?->name ?? 'Template Shift',
            default => 'Default Shift',
        };

        return $this->shiftCache[$cacheKey] = [
            'date' => $dateKey,
            'is_scheduled' => true,
            'require_panel_login' => $requireLogin,
            'day_status' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'day_status_label' => 'Scheduled',
            'shift_start' => $firstWin['start'],
            'shift_end' => $lastWin['end'],
            'grace_end' => $firstWin['grace_end'],
            'start_time' => $firstWin['start_time'],
            'end_time' => $lastWin['end_time'],
            'shift_windows' => $windows,
            'raw_slots' => $rawSlotsFinal,
            'is_split_shift' => count($windows) > 1,
            'total_scheduled_minutes' => $totalMinutes,
            'total_hours_label' => self::formatHoursMinutes($totalMinutes),
            'grace_minutes' => $graceMinutes,
            'max_break_minutes' => $maxBreakMinutes,
            'window_label' => self::format24hSlots($rawSlotsFinal),
            'human_window_label' => self::formatHumanSlots($rawSlotsFinal),
            'template_name' => $templateName,
            'source' => $source,
            'is_override' => $override !== null,
            'override_id' => $override ? (string) $override->id : null,
            'override_note' => $override?->note,
            'work_location' => $workLocation ?: null,
            'department' => $department ?: null,
            'manager_id' => $managerId,
        ];
    }

    /**
     * Resolve shift_context at a specific timestamp for a user.
     */
    public function shiftContextAt(User|string $user, ?CarbonInterface $at = null, ?PeopleProfile $profile = null): string
    {
        $moment = ($at ? Carbon::instance($at) : now(self::TIMEZONE))->copy()->timezone(self::TIMEZONE);
        $shift = $this->resolveShiftForUser($user, $moment, $profile);

        if (! $shift['is_scheduled']) {
            return $shift['day_status'];
        }

        if (self::isMomentInShift($shift, $moment)) {
            return StaffPresencePeriod::SHIFT_ON_SHIFT;
        }

        return StaffPresencePeriod::SHIFT_OFF_SHIFT;
    }

    public function isOnShiftAt(User|string $user, ?CarbonInterface $at = null, ?PeopleProfile $profile = null): bool
    {
        return $this->shiftContextAt($user, $at, $profile) === StaffPresencePeriod::SHIFT_ON_SHIFT;
    }

    /**
     * Batch-load profiles for a collection of users to avoid N+1 queries.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<string, PeopleProfile>
     */
    public function profilesForUsers(Collection $users): Collection
    {
        if ($users->isEmpty() || ! Schema::hasTable('people_profiles')) {
            return collect();
        }

        $query = PeopleProfile::query()->whereIn('user_id', $users->pluck('id')->all());
        if (Schema::hasTable('people_shift_templates')) {
            $query->with('shiftTemplate');
        }

        return $query->get()->keyBy(fn (PeopleProfile $p) => (string) $p->user_id);
    }

    /**
     * Load recurring Mon–Sun weekly schedules for a collection of users, pre-filling
     * sensible fallbacks from their profile/template/week-off when no weekly rows exist yet.
     *
     * @param  Collection<int, User>  $users
     * @param  ?Collection<string, PeopleProfile>  $profiles
     * @return array<string, array{
     *     has_saved_weekly: bool,
     *     days: array<string, array{is_off: bool, slots: list<array{start: string, end: string}>, human_label: string, hours_label: string, is_saved: bool}>
     * }>
     */
    public function weeklyScheduleMatrixForUsers(Collection $users, ?Collection $profiles = null): array
    {
        $profiles ??= $this->profilesForUsers($users);
        $userIds = $users->pluck('id')->map(fn ($id) => (string) $id)->all();
        $settings = $this->settings();

        $savedRows = (Schema::hasTable('people_shift_weekly_schedules') && $userIds !== [])
            ? PeopleShiftWeeklySchedule::query()
                ->whereIn('user_id', $userIds)
                ->get()
                ->groupBy(fn (PeopleShiftWeeklySchedule $r) => (string) $r->user_id)
            : collect();

        $companyWeekOff = $this->companyWeekOffDays();
        $dayKeys = array_keys(PeopleShiftWeeklySchedule::DAYS);
        $matrix = [];

        foreach ($users as $user) {
            $uid = (string) $user->id;
            $profile = $profiles->get($uid);
            $userSaved = $savedRows->get($uid, collect())->keyBy('day_of_week');

            // Compute fallback default slots from profile -> template -> settings
            $fallbackSlots = [];
            if ($profile) {
                $fallbackSlots = self::normalizeSlots($profile->shift_slots ?? null);
                if ($fallbackSlots === []) {
                    $ps = $this->normalizeTime($profile->shift_start_time);
                    $pe = $this->normalizeTime($profile->shift_end_time);
                    if ($ps !== null && $pe !== null) {
                        $fallbackSlots = [['start' => $ps, 'end' => $pe]];
                    }
                }
            }
            if ($fallbackSlots === [] && $profile?->shiftTemplate) {
                $fallbackSlots = $profile->shiftTemplate->resolvedSlots();
            }
            if ($fallbackSlots === []) {
                $fallbackSlots = [[
                    'start' => $this->normalizeTime($settings->default_shift_start) ?? '09:00',
                    'end' => $this->normalizeTime($settings->default_shift_end) ?? '18:00',
                ]];
            }

            $fallbackOffDays = ($profile && is_array($profile->week_off_override) && $profile->week_off_override !== [])
                ? array_map(fn ($d) => strtolower(trim((string) $d)), $profile->week_off_override)
                : $companyWeekOff;

            $daysOut = [];
            foreach ($dayKeys as $dk) {
                /** @var ?PeopleShiftWeeklySchedule $row */
                $row = $userSaved->get($dk);
                if ($row) {
                    $isOff = (bool) $row->is_off;
                    $slots = $isOff ? [] : self::normalizeSlots($row->shift_slots);
                    if (! $isOff && $slots === []) {
                        $slots = $fallbackSlots;
                    }
                    $mins = $isOff ? 0 : self::slotsTotalMinutes($slots);
                    $daysOut[$dk] = [
                        'is_off' => $isOff,
                        'slots' => $slots,
                        'human_label' => $isOff ? 'OFF' : self::formatHumanSlots($slots),
                        'hours_label' => $isOff ? '0h' : self::formatHoursMinutes($mins),
                        'is_saved' => true,
                    ];
                } else {
                    $isOff = in_array($dk, $fallbackOffDays, true);
                    $slots = $isOff ? [] : $fallbackSlots;
                    $mins = $isOff ? 0 : self::slotsTotalMinutes($slots);
                    $daysOut[$dk] = [
                        'is_off' => $isOff,
                        'slots' => $slots,
                        'human_label' => $isOff ? 'OFF' : self::formatHumanSlots($slots),
                        'hours_label' => $isOff ? '0h' : self::formatHoursMinutes($mins),
                        'is_saved' => false,
                    ];
                }
            }

            $matrix[$uid] = [
                'has_saved_weekly' => $userSaved->isNotEmpty(),
                'days' => $daysOut,
            ];
        }

        return $matrix;
    }

    /**
     * Build the full Date × Employee monthly roster matrix in constant queries (no N+1).
     *
     * @param  Collection<int, User>  $users
     * @param  ?Collection<string, PeopleProfile>  $profiles
     * @return array<string, mixed>
     */
    public function buildMonthlyRoster(Collection $users, Carbon $month, ?Collection $profiles = null): array
    {
        $monthStart = $month->copy()->timezone(self::TIMEZONE)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $todayStr = now(self::TIMEZONE)->toDateString();

        $profiles ??= $this->profilesForUsers($users);
        $userIds = $users->pluck('id')->map(fn ($id) => (string) $id)->all();

        // 1. Batch overrides for the month
        $overridesByKey = [];
        if ($userIds !== [] && Schema::hasTable('people_shift_overrides')) {
            $overrides = PeopleShiftOverride::query()
                ->whereIn('user_id', $userIds)
                ->whereDate('shift_date', '>=', $monthStart->toDateString())
                ->whereDate('shift_date', '<=', $monthEnd->toDateString())
                ->get();
            foreach ($overrides as $ov) {
                $overridesByKey[(string) $ov->user_id.'|'.$ov->shift_date->toDateString()] = $ov;
            }
        }

        // 2. Batch weekly schedules
        $weeklyByKey = [];
        if ($userIds !== [] && Schema::hasTable('people_shift_weekly_schedules')) {
            $weekly = PeopleShiftWeeklySchedule::query()
                ->whereIn('user_id', $userIds)
                ->get();
            foreach ($weekly as $wr) {
                $weeklyByKey[(string) $wr->user_id.'|'.strtolower((string) $wr->day_of_week)] = $wr;
            }
        }

        // 3. Batch holidays for the month
        $holidaysByDate = [];
        if (Schema::hasTable('people_holidays')) {
            $holidays = PeopleHoliday::query()
                ->whereDate('holiday_on', '>=', $monthStart->toDateString())
                ->whereDate('holiday_on', '<=', $monthEnd->toDateString())
                ->get();
            foreach ($holidays as $h) {
                $holidaysByDate[$h->holiday_on->toDateString()] = $h;
            }
        }

        // 4. Batch approved leaves overlapping the month
        $leavesByUser = [];
        if ($userIds !== [] && Schema::hasTable('people_leave_requests')) {
            $leaves = PeopleLeaveRequest::query()
                ->whereIn('user_id', $userIds)
                ->where('status', 'approved')
                ->whereDate('starts_on', '<=', $monthEnd->toDateString())
                ->whereDate('ends_on', '>=', $monthStart->toDateString())
                ->get();
            foreach ($leaves as $lv) {
                $leavesByUser[(string) $lv->user_id][] = $lv;
            }
        }

        $employeeStats = [];
        foreach ($users as $u) {
            $employeeStats[(string) $u->id] = [
                'working_days' => 0,
                'off_days' => 0,
                'override_days' => 0,
                'total_minutes' => 0,
                'total_hours_label' => '0h',
            ];
        }

        $days = [];
        $cursor = $monthStart->copy();
        $weekIndex = 0;

        while ($cursor->lte($monthEnd)) {
            $dateStr = $cursor->toDateString();
            $dayKey = strtolower($cursor->format('D'));

            // Start a new visual week band every Monday (except if day 1 is already Monday)
            if ($dayKey === 'mon' && $cursor->day > 1) {
                $weekIndex++;
            }

            $holiday = $holidaysByDate[$dateStr] ?? null;
            $cells = [];

            foreach ($users as $u) {
                $uid = (string) $u->id;
                $matchedLeave = null;
                foreach ($leavesByUser[$uid] ?? [] as $lv) {
                    if ($lv->starts_on->toDateString() <= $dateStr && $lv->ends_on->toDateString() >= $dateStr) {
                        $matchedLeave = $lv;
                        break;
                    }
                }

                $shift = $this->resolveShiftForUser($u, $cursor, $profiles->get($uid), [
                    'override' => $overridesByKey[$uid.'|'.$dateStr] ?? null,
                    'holiday' => $holiday,
                    'leave' => $matchedLeave,
                    'weekly' => $weeklyByKey[$uid.'|'.$dayKey] ?? null,
                ]);

                $cells[$uid] = $shift;

                if ($shift['is_scheduled']) {
                    $employeeStats[$uid]['working_days']++;
                    $employeeStats[$uid]['total_minutes'] += (int) ($shift['total_scheduled_minutes'] ?? 0);
                } else {
                    $employeeStats[$uid]['off_days']++;
                }
                if (! empty($shift['is_override'])) {
                    $employeeStats[$uid]['override_days']++;
                }
            }

            $days[] = [
                'date' => $dateStr,
                'date_label' => $cursor->format('j M'),
                'day_name' => $cursor->format('l'),
                'day_short' => $cursor->format('D'),
                'day_key' => $dayKey,
                'week_parity' => $weekIndex % 2,
                'is_today' => $dateStr === $todayStr,
                'holiday_name' => $holiday?->name,
                'cells' => $cells,
            ];

            $cursor->addDay();
        }

        foreach ($employeeStats as $uid => &$stat) {
            $stat['total_hours_label'] = self::formatHoursMinutes($stat['total_minutes']);
        }
        unset($stat);

        return [
            'month' => $monthStart->format('Y-m'),
            'month_label' => $monthStart->format('F Y'),
            'prev_month' => $monthStart->copy()->subMonth()->format('Y-m'),
            'next_month' => $monthStart->copy()->addMonth()->format('Y-m'),
            'days' => $days,
            'employee_stats' => $employeeStats,
        ];
    }

    /**
     * Build a real-time "Who is supposed to be online right now" coverage snapshot.
     *
     * @param  Collection<int, User>  $users
     * @param  ?Collection<string, PeopleProfile>  $profiles
     * @return array<string, mixed>
     */
    public function liveCoverageSnapshot(
        Collection $users,
        ?CarbonInterface $at = null,
        ?Collection $profiles = null,
        bool $includeLivePresence = false
    ): array {
        $now = ($at ? Carbon::instance($at) : now(self::TIMEZONE))->copy()->timezone(self::TIMEZONE);
        $profiles ??= $this->profilesForUsers($users);
        $presenceService = $includeLivePresence ? app(StaffPresenceService::class) : null;

        $supposedOnline = [];
        $betweenOrUpcoming = [];
        $shiftEnded = [];
        $offToday = [];

        foreach ($users as $user) {
            $uid = (string) $user->id;
            $name = trim($user->first_name.' '.$user->last_name) ?: ($user->email ?? 'Staff');
            $shift = $this->resolveShiftForUser($user, $now, $profiles->get($uid));

            $displayStatus = null;
            $presenceLabel = null;
            if ($presenceService) {
                $displayStatus = $presenceService->resolveDisplayStatus($user);
                $presenceLabel = $presenceService->statusLabel($displayStatus);
            }

            if (! $shift['is_scheduled']) {
                $offToday[] = [
                    'user_id' => $uid,
                    'name' => $name,
                    'day_status' => $shift['day_status'],
                    'label' => $shift['day_status_label'],
                    'display_status' => $displayStatus,
                    'presence_label' => $presenceLabel,
                ];
                continue;
            }

            $activeWin = self::activeWindowAt($shift, $now);
            $nextWin = self::nextWindowAfter($shift, $now);

            if ($activeWin !== null) {
                $supposedOnline[] = [
                    'user_id' => $uid,
                    'name' => $name,
                    'active_window' => $activeWin['human_label'],
                    'full_shift' => $shift['human_window_label'],
                    'is_split_shift' => (bool) $shift['is_split_shift'],
                    'slot_number' => ((int) $activeWin['index']) + 1,
                    'total_slots' => count($shift['shift_windows']),
                    'display_status' => $displayStatus,
                    'presence_label' => $presenceLabel,
                    'is_missing' => $includeLivePresence && $shift['require_panel_login'] && $displayStatus === StaffPresenceService::STATUS_OFFLINE,
                ];
            } elseif ($nextWin !== null) {
                $isBetween = $shift['shift_start'] && $now->gt($shift['shift_start']);
                $betweenOrUpcoming[] = [
                    'user_id' => $uid,
                    'name' => $name,
                    'next_window' => $nextWin['human_label'],
                    'next_start_human' => self::formatHumanTime($nextWin['start_time']),
                    'full_shift' => $shift['human_window_label'],
                    'is_between_split' => $isBetween,
                    'display_status' => $displayStatus,
                    'presence_label' => $presenceLabel,
                ];
            } else {
                $shiftEnded[] = [
                    'user_id' => $uid,
                    'name' => $name,
                    'full_shift' => $shift['human_window_label'],
                    'display_status' => $displayStatus,
                    'presence_label' => $presenceLabel,
                ];
            }
        }

        return [
            'as_of_label' => $now->format('D j M · g:i A').' IST',
            'date' => $now->toDateString(),
            'supposed_online' => $supposedOnline,
            'between_or_upcoming' => $betweenOrUpcoming,
            'shift_ended' => $shiftEnded,
            'off_today' => $offToday,
        ];
    }

    /**
     * @return list<string>
     */
    public function companyWeekOffDays(): array
    {
        if ($this->cachedCompanyWeekOff !== null) {
            return $this->cachedCompanyWeekOff;
        }

        $weekOff = null;
        if (Schema::hasTable('people_timesheet_settings')) {
            $tsSetting = PeopleTimesheetSetting::query()->first();
            if ($tsSetting && is_array($tsSetting->week_off) && $tsSetting->week_off !== []) {
                $weekOff = $tsSetting->week_off;
            }
        }

        $weekOff ??= ['sun'];

        return $this->cachedCompanyWeekOff = array_values(array_map(fn ($d) => strtolower(trim((string) $d)), $weekOff));
    }

    private function isWeekOffDay(Carbon $day, ?PeopleProfile $profile): bool
    {
        $dayKey = strtolower($day->format('D')); // mon, tue, wed, thu, fri, sat, sun

        $weekOff = null;
        if ($profile && is_array($profile->week_off_override) && $profile->week_off_override !== []) {
            $weekOff = $profile->week_off_override;
        } else {
            $weekOff = $this->companyWeekOffDays();
        }

        $normalized = array_map(fn ($d) => strtolower(trim((string) $d)), $weekOff);

        return in_array($dayKey, $normalized, true);
    }

    private function normalizeTime(?string $value): ?string
    {
        return self::normalizeTimeStatic($value);
    }

    /**
     * @return array<string, mixed>
     */
    private function offDayResult(
        string $dateKey,
        string $dayStatus,
        string $label,
        bool $requireLogin,
        string $workLocation,
        string $department,
        ?string $managerId,
        string $source = 'week_off',
        bool $isOverride = false,
        ?string $overrideId = null,
        ?string $overrideNote = null
    ): array {
        return [
            'date' => $dateKey,
            'is_scheduled' => false,
            'require_panel_login' => $requireLogin,
            'day_status' => $dayStatus,
            'day_status_label' => $label,
            'shift_start' => null,
            'shift_end' => null,
            'grace_end' => null,
            'start_time' => null,
            'end_time' => null,
            'shift_windows' => [],
            'raw_slots' => [],
            'is_split_shift' => false,
            'total_scheduled_minutes' => 0,
            'total_hours_label' => '0h',
            'grace_minutes' => 0,
            'max_break_minutes' => 0,
            'window_label' => $label,
            'human_window_label' => $dayStatus === StaffPresencePeriod::SHIFT_WEEK_OFF ? 'OFF' : $label,
            'template_name' => null,
            'source' => $source,
            'is_override' => $isOverride,
            'override_id' => $overrideId,
            'override_note' => $overrideNote,
            'work_location' => $workLocation ?: null,
            'department' => $department ?: null,
            'manager_id' => $managerId,
        ];
    }
}
