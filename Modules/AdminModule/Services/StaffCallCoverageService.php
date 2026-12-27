<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\UserManagement\Entities\User;

class StaffCallCoverageService
{
    public const DEFAULT_CONNECTION_BUFFER_SECONDS = 30;
    public const DEFAULT_MATCH_TOLERANCE_SECONDS = 120;
    public const DEFAULT_MANUAL_CALL_MIN_SECONDS = 60;

    /**
     * Collect all verified calls for a user overlapping [$rangeStart, $rangeEnd] (IST Carbon instances):
     *   1. Superfone answered / talked calls (telecom-verified)
     *   2. Connected Lead/Booking manual call logs WITH a call recording attached
     *   3. Manager-approved phone_call away periods (optional, enabled by default for KPI/Gantt/Engagement)
     *
     * Unrecorded manual Direct/WhatsApp call logs are intentionally excluded here so they cannot
     * auto-erase offline gaps or auto-inflate Shift Compliance / Engagement without manager approval.
     *
     * @return list<array{
     *     start: int,
     *     end: int,
     *     source: string,
     *     source_label: string,
     *     direction: string,
     *     duration_seconds: int,
     *     time_label: string,
     *     duration_label: string,
     *     target_label: string,
     *     url: string,
     *     has_recording?: bool,
     *     period_id?: ?string
     * }>
     */
    public function verifiedCallIntervalsForUser(
        User $user,
        Carbon $rangeStart,
        Carbon $rangeEnd,
        bool $includeApprovedManualCalls = true
    ): array {
        $tz = EmployeeShiftService::TIMEZONE;
        $uid = (string) $user->id;
        $intervals = [];

        $queryStart = $rangeStart->copy()->timezone($tz)->subHours(2);
        $queryEnd = $rangeEnd->copy()->timezone($tz)->addMinutes(5);
        $queryStartDb = EmployeeShiftService::toDbTime($queryStart);
        $queryEndDb = EmployeeShiftService::toDbTime($queryEnd);
        $rangeStartTs = $rangeStart->copy()->timezone($tz)->timestamp;
        $rangeEndTs = $rangeEnd->copy()->timezone($tz)->timestamp;

        // 1. Superfone answered / talked calls
        if (Schema::hasTable('superfone_calls') && Schema::hasColumn('superfone_calls', 'employee_user_id')) {
            $calls = SuperfoneCall::query()
                ->where('employee_user_id', $uid)
                ->where(function ($q) {
                    $q->where('outcome', 'answered')
                        ->orWhere('duration_seconds', '>', 0);
                })
                ->where('started_at', '>=', $queryStartDb)
                ->where('started_at', '<=', $queryEndDb)
                ->get([
                    'id', 'direction', 'outcome', 'duration_seconds',
                    'started_at', 'answered_at', 'ended_at', 'created_at',
                    'customer_phone', 'lead_id', 'booking_id',
                ]);

            foreach ($calls as $call) {
                $cStart = ($call->answered_at ?? $call->started_at ?? $call->created_at);
                if (! $cStart) {
                    continue;
                }
                $cStart = $cStart->copy()->timezone($tz);
                $dur = max(0, (int) ($call->duration_seconds ?? 0));
                $cEnd = $call->ended_at
                    ? $call->ended_at->copy()->timezone($tz)
                    : $cStart->copy()->addSeconds(max($dur, 15));

                if ($cEnd->lte($cStart)) {
                    $cEnd = $cStart->copy()->addSeconds(max($dur, 15));
                }

                if ($cEnd->timestamp < $rangeStartTs || $cStart->timestamp > $rangeEndTs) {
                    continue;
                }

                $actualDur = max($dur, (int) $cStart->diffInSeconds($cEnd));
                $targetLabel = $call->lead_id
                    ? 'Lead #'.$call->lead_id
                    : ($call->booking_id
                        ? 'Booking #'.$call->booking_id
                        : ($call->customer_phone ?: 'Superfone Call'));

                $url = '';
                try {
                    $url = route('admin.superfone.calls.show', $call->id);
                } catch (\Throwable) {
                }

                $intervals[] = [
                    'start' => $cStart->timestamp,
                    'end' => $cEnd->timestamp,
                    'source' => 'superfone',
                    'source_label' => 'Superfone Call',
                    'direction' => strtolower((string) ($call->direction ?: 'outbound')),
                    'duration_seconds' => $actualDur,
                    'time_label' => $cStart->format('h:i A'),
                    'duration_label' => $this->formatSeconds($actualDur),
                    'target_label' => $targetLabel,
                    'url' => $url,
                    'has_recording' => true,
                    'period_id' => null,
                ];
            }
        }

        // 2. Manual Direct / WhatsApp Call Logs WITH recording attached (and connected status)
        foreach ($this->manualCallIntervalsForUser($user, $rangeStart, $rangeEnd, requireRecording: true) as $recCall) {
            $intervals[] = $recCall;
        }

        // 3. Manager-approved Customer / Work Call away gaps (credit Active/Productive time only AFTER approval)
        if ($includeApprovedManualCalls
            && Schema::hasTable('staff_presence_periods')
            && Schema::hasColumn('staff_presence_periods', 'reason_category')
            && Schema::hasColumn('staff_presence_periods', 'review_status')
        ) {
            $approvedPeriods = StaffPresencePeriod::query()
                ->where('user_id', $uid)
                ->whereIn('status', [StaffPresenceService::STATUS_OFFLINE, StaffPresenceService::STATUS_IDLE])
                ->where('reason_category', 'phone_call')
                ->where('review_status', StaffPresencePeriod::REVIEW_APPROVED)
                ->whereNotNull('ended_at')
                ->where('started_at', '<=', $queryEndDb)
                ->where('ended_at', '>=', $queryStartDb)
                ->get(['id', 'started_at', 'ended_at', 'reason_note']);

            foreach ($approvedPeriods as $ap) {
                if (! $ap->started_at || ! $ap->ended_at) {
                    continue;
                }
                $cStart = $ap->started_at->copy()->timezone($tz);
                $cEnd = $ap->ended_at->copy()->timezone($tz);
                if (! $cEnd->gt($cStart) || $cEnd->timestamp < $rangeStartTs || $cStart->timestamp > $rangeEndTs) {
                    continue;
                }
                $dur = (int) $cStart->diffInSeconds($cEnd);
                $intervals[] = [
                    'start' => $cStart->timestamp,
                    'end' => $cEnd->timestamp,
                    'source' => 'approved_phone_call',
                    'source_label' => 'Manager-Approved Call',
                    'direction' => 'outbound',
                    'duration_seconds' => $dur,
                    'time_label' => $cStart->format('h:i A'),
                    'duration_label' => $this->formatSeconds($dur),
                    'target_label' => 'Approved Call Gap',
                    'url' => '',
                    'has_recording' => false,
                    'period_id' => (string) $ap->id,
                ];
            }
        }

        usort($intervals, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return $intervals;
    }

    /**
     * Collect connected manual Direct/WhatsApp call logs WITHOUT a recording for a user overlapping [$rangeStart, $rangeEnd].
     * These are surfaced to staff & managers for review, but never auto-erase gaps or auto-credit KPIs.
     *
     * @return list<array<string, mixed>>
     */
    public function unverifiedManualCallIntervalsForUser(
        User $user,
        Carbon $rangeStart,
        Carbon $rangeEnd
    ): array {
        return $this->manualCallIntervalsForUser($user, $rangeStart, $rangeEnd, requireRecording: false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function manualCallIntervalsForUser(
        User $user,
        Carbon $rangeStart,
        Carbon $rangeEnd,
        bool $requireRecording
    ): array {
        $tz = EmployeeShiftService::TIMEZONE;
        $uid = (string) $user->id;
        $intervals = [];

        $queryStart = $rangeStart->copy()->timezone($tz)->subHours(2);
        $queryEnd = $rangeEnd->copy()->timezone($tz)->addMinutes(5);
        $queryStartDb = EmployeeShiftService::toDbTime($queryStart);
        $queryEndDb = EmployeeShiftService::toDbTime($queryEnd);
        $rangeStartTs = $rangeStart->copy()->timezone($tz)->timestamp;
        $rangeEndTs = $rangeEnd->copy()->timezone($tz)->timestamp;

        // 1. Manual Direct / WhatsApp Call Logs on Leads (lead_followups)
        if (Schema::hasTable('lead_followups')
            && Schema::hasColumn('lead_followups', 'created_by')
            && Schema::hasColumn('lead_followups', 'contact_channel')
            && Schema::hasColumn('lead_followups', 'followup_at')) {
            $hasDuration = Schema::hasColumn('lead_followups', 'call_duration_seconds');
            $hasMedium = Schema::hasColumn('lead_followups', 'call_medium');
            $hasDirection = Schema::hasColumn('lead_followups', 'call_direction');
            $hasStatus = Schema::hasColumn('lead_followups', 'call_status');
            $hasRecording = Schema::hasColumn('lead_followups', 'recording_path');

            if (! $requireRecording || $hasRecording) {
                $cols = ['id', 'lead_id', 'followup_at', 'created_at'];
                if ($hasDuration) {
                    $cols[] = 'call_duration_seconds';
                }
                if ($hasMedium) {
                    $cols[] = 'call_medium';
                }
                if ($hasDirection) {
                    $cols[] = 'call_direction';
                }
                if ($hasStatus) {
                    $cols[] = 'call_status';
                }
                if ($hasRecording) {
                    $cols[] = 'recording_path';
                }

                $query = LeadFollowup::query()
                    ->where('created_by', $uid)
                    ->where('contact_channel', LeadFollowup::CHANNEL_CALL)
                    ->whereNotNull('followup_at')
                    ->whereBetween('followup_at', [$queryStartDb, $queryEndDb]);

                if ($hasRecording) {
                    if ($requireRecording) {
                        $query->whereNotNull('recording_path')->where('recording_path', '!=', '');
                    } else {
                        $query->where(function ($q) {
                            $q->whereNull('recording_path')->orWhere('recording_path', '');
                        });
                    }
                }

                foreach ($query->get($cols) as $lf) {
                    if ($hasStatus && ! $this->isConnectedManualCallStatus($lf->call_status)) {
                        continue;
                    }

                    $cStart = $lf->followup_at ? Carbon::parse($lf->followup_at)->timezone($tz) : null;
                    if (! $cStart) {
                        continue;
                    }
                    $dur = $hasDuration ? max(0, (int) ($lf->call_duration_seconds ?? 0)) : 0;
                    $effectiveDur = max($dur, self::DEFAULT_MANUAL_CALL_MIN_SECONDS);
                    $cEnd = $cStart->copy()->addSeconds($effectiveDur);

                    if ($cEnd->timestamp < $rangeStartTs || $cStart->timestamp > $rangeEndTs) {
                        continue;
                    }

                    $medium = $hasMedium ? strtolower((string) ($lf->call_medium ?? 'direct')) : 'direct';
                    $sourceLabel = str_contains($medium, 'whatsapp') ? 'WhatsApp Call Log' : 'Direct Call Log';
                    $url = '';
                    try {
                        $url = route('admin.lead.show', $lf->lead_id);
                    } catch (\Throwable) {
                    }

                    $intervals[] = [
                        'start' => $cStart->timestamp,
                        'end' => $cEnd->timestamp,
                        'source' => 'lead_call_log',
                        'source_label' => $sourceLabel,
                        'direction' => $hasDirection ? strtolower((string) ($lf->call_direction ?: 'outbound')) : 'outbound',
                        'duration_seconds' => $effectiveDur,
                        'time_label' => $cStart->format('h:i A'),
                        'duration_label' => $this->formatSeconds($effectiveDur),
                        'target_label' => 'Lead #'.$lf->lead_id,
                        'url' => $url,
                        'has_recording' => $requireRecording,
                        'period_id' => null,
                    ];
                }
            }
        }

        // 2. Manual Direct / WhatsApp Call Logs on Bookings (booking_followups)
        if (Schema::hasTable('booking_followups')
            && Schema::hasColumn('booking_followups', 'created_by')
            && Schema::hasColumn('booking_followups', 'contact_channel')) {
            $hasFollowupAt = Schema::hasColumn('booking_followups', 'followup_at');
            $hasDate = Schema::hasColumn('booking_followups', 'date');
            $timeCol = $hasFollowupAt ? 'followup_at' : ($hasDate ? 'date' : 'created_at');

            $hasDuration = Schema::hasColumn('booking_followups', 'call_duration_seconds');
            $hasMedium = Schema::hasColumn('booking_followups', 'call_medium');
            $hasDirection = Schema::hasColumn('booking_followups', 'call_direction');
            $hasStatus = Schema::hasColumn('booking_followups', 'call_status');
            $hasRecording = Schema::hasColumn('booking_followups', 'recording_path');

            if (! $requireRecording || $hasRecording) {
                $cols = ['id', 'booking_id', $timeCol, 'created_at'];
                if ($hasDuration) {
                    $cols[] = 'call_duration_seconds';
                }
                if ($hasMedium) {
                    $cols[] = 'call_medium';
                }
                if ($hasDirection) {
                    $cols[] = 'call_direction';
                }
                if ($hasStatus) {
                    $cols[] = 'call_status';
                }
                if ($hasRecording) {
                    $cols[] = 'recording_path';
                }

                $query = BookingFollowup::query()
                    ->where('created_by', $uid)
                    ->where('contact_channel', BookingFollowup::CHANNEL_CALL)
                    ->whereNotNull($timeCol)
                    ->whereBetween($timeCol, [$queryStartDb, $queryEndDb]);

                if ($hasRecording) {
                    if ($requireRecording) {
                        $query->whereNotNull('recording_path')->where('recording_path', '!=', '');
                    } else {
                        $query->where(function ($q) {
                            $q->whereNull('recording_path')->orWhere('recording_path', '');
                        });
                    }
                }

                $bookingCalls = $query->get($cols);

                $readableIds = [];
                if ($bookingCalls->isNotEmpty() && Schema::hasTable('bookings')) {
                    $bIds = $bookingCalls->pluck('booking_id')->filter()->unique()->values()->all();
                    if ($bIds !== []) {
                        $readableIds = DB::table('bookings')
                            ->whereIn('id', $bIds)
                            ->pluck('readable_id', 'id')
                            ->all();
                    }
                }

                foreach ($bookingCalls as $bf) {
                    if ($hasStatus && ! $this->isConnectedManualCallStatus($bf->call_status)) {
                        continue;
                    }

                    $rawTime = $bf->{$timeCol} ?? $bf->created_at;
                    $cStart = $rawTime ? Carbon::parse($rawTime)->timezone($tz) : null;
                    if (! $cStart) {
                        continue;
                    }
                    $dur = $hasDuration ? max(0, (int) ($bf->call_duration_seconds ?? 0)) : 0;
                    $effectiveDur = max($dur, self::DEFAULT_MANUAL_CALL_MIN_SECONDS);
                    $cEnd = $cStart->copy()->addSeconds($effectiveDur);

                    if ($cEnd->timestamp < $rangeStartTs || $cStart->timestamp > $rangeEndTs) {
                        continue;
                    }

                    $medium = $hasMedium ? strtolower((string) ($bf->call_medium ?? 'direct')) : 'direct';
                    $sourceLabel = str_contains($medium, 'whatsapp') ? 'WhatsApp Call Log' : 'Direct Call Log';
                    $bLabel = isset($readableIds[$bf->booking_id]) && $readableIds[$bf->booking_id] !== ''
                        ? 'Booking #'.$readableIds[$bf->booking_id]
                        : 'Booking #'.substr((string) $bf->booking_id, 0, 8);

                    $url = '';
                    try {
                        $url = route('admin.booking.details', [$bf->booking_id, 'web_page' => 'details']);
                    } catch (\Throwable) {
                    }

                    $intervals[] = [
                        'start' => $cStart->timestamp,
                        'end' => $cEnd->timestamp,
                        'source' => 'booking_call_log',
                        'source_label' => $sourceLabel,
                        'direction' => $hasDirection ? strtolower((string) ($bf->call_direction ?: 'outbound')) : 'outbound',
                        'duration_seconds' => $effectiveDur,
                        'time_label' => $cStart->format('h:i A'),
                        'duration_label' => $this->formatSeconds($effectiveDur),
                        'target_label' => $bLabel,
                        'url' => $url,
                        'has_recording' => $requireRecording,
                        'period_id' => null,
                    ];
                }
            }
        }

        usort($intervals, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return $intervals;
    }

    private function isConnectedManualCallStatus(?string $status): bool
    {
        $normalized = strtolower(trim((string) $status));
        if ($normalized === '') {
            return true;
        }

        if (class_exists(CallWrapupService::class) && CallWrapupService::isNonConnectedCallStatus($normalized)) {
            return false;
        }

        return ! in_array($normalized, [
            'no_answer',
            'not_connected',
            'switched_off',
            'busy',
            'disconnected_early',
            'missed',
            'unanswered',
        ], true);
    }

    /**
     * Batch-fetch verified call intervals for multiple users over [$rangeStart, $rangeEnd].
     *
     * @param  iterable<User>  $users
     * @return array<string, list<array<string, mixed>>>
     */
    public function verifiedCallIntervalsForUsers(
        iterable $users,
        Carbon $rangeStart,
        Carbon $rangeEnd
    ): array {
        $map = [];
        foreach ($users as $user) {
            $map[(string) $user->id] = $this->verifiedCallIntervalsForUser($user, $rangeStart, $rangeEnd);
        }

        return $map;
    }

    /**
     * Analyze how much of [$gapStart, $gapEnd] is covered by verified calls.
     *
     * @param  list<array<string, mixed>>  $callIntervals
     * @return array{
     *     gap_seconds: int,
     *     covered_seconds: int,
     *     uncovered_seconds: int,
     *     verified: bool,
     *     matched_calls: list<array<string, mixed>>
     * }
     */
    public function analyzeGapCoverage(
        Carbon $gapStart,
        Carbon $gapEnd,
        array $callIntervals,
        int $connectionBufferSeconds = self::DEFAULT_CONNECTION_BUFFER_SECONDS,
        int $matchToleranceSeconds = self::DEFAULT_MATCH_TOLERANCE_SECONDS
    ): array {
        $gStart = $gapStart->timestamp;
        $gEnd = $gapEnd->timestamp;
        $gapSeconds = max(0, $gEnd - $gStart);

        if ($gapSeconds === 0 || $callIntervals === []) {
            return [
                'gap_seconds' => $gapSeconds,
                'covered_seconds' => 0,
                'uncovered_seconds' => $gapSeconds,
                'verified' => false,
                'matched_calls' => [],
            ];
        }

        $clipped = [];
        $matched = [];

        foreach ($callIntervals as $c) {
            $cStart = (int) $c['start'];
            $cEnd = (int) $c['end'];

            // Match calls within ±tolerance of the gap window
            if ($cEnd >= ($gStart - $matchToleranceSeconds) && $cStart <= ($gEnd + $matchToleranceSeconds)) {
                $matched[] = [
                    'source' => $c['source'],
                    'source_label' => $c['source_label'],
                    'direction' => $c['direction'],
                    'time_label' => $c['time_label'],
                    'duration_label' => $c['duration_label'],
                    'target_label' => $c['target_label'],
                    'url' => $c['url'],
                ];
            }

            // Clip actual coverage with small dial/wrapup buffer
            $ovStart = max($gStart, $cStart - $connectionBufferSeconds);
            $ovEnd = min($gEnd, $cEnd + $connectionBufferSeconds);
            if ($ovEnd > $ovStart) {
                $clipped[] = [$ovStart, $ovEnd];
            }
        }

        $coveredSeconds = 0;
        if ($clipped !== []) {
            usort($clipped, fn (array $a, array $b) => $a[0] <=> $b[0]);
            $merged = [];
            foreach ($clipped as [$s, $e]) {
                $last = count($merged) - 1;
                if ($last >= 0 && $s <= $merged[$last][1]) {
                    $merged[$last][1] = max($merged[$last][1], $e);
                } else {
                    $merged[] = [$s, $e];
                }
            }
            foreach ($merged as [$s, $e]) {
                $coveredSeconds += ($e - $s);
            }
        }

        $coveredSeconds = min($gapSeconds, $coveredSeconds);

        return [
            'gap_seconds' => $gapSeconds,
            'covered_seconds' => $coveredSeconds,
            'uncovered_seconds' => max(0, $gapSeconds - $coveredSeconds),
            'verified' => count($matched) > 0,
            'matched_calls' => $matched,
        ];
    }

    /**
     * Verify a specific away/offline/idle period for a user against:
     *   - Auto-verified calls (Superfone answered calls + recorded connected manual call logs)
     *   - Unrecorded connected manual Direct/WhatsApp call logs (allowed for submission, require Manager approval)
     *
     * @return array<string, mixed>
     */
    public function verifyPeriodForUser(User $user, StaffPresencePeriod $period, int $minGapSeconds = 60): array
    {
        $tz = EmployeeShiftService::TIMEZONE;
        $gStart = $period->started_at->copy()->timezone($tz);
        $gEnd = ($period->ended_at ? $period->ended_at->copy()->timezone($tz) : now($tz));
        $winStart = $gStart->copy()->subSeconds(self::DEFAULT_MATCH_TOLERANCE_SECONDS);
        $winEnd = $gEnd->copy()->addSeconds(self::DEFAULT_MATCH_TOLERANCE_SECONDS);

        $verifiedCalls = $this->verifiedCallIntervalsForUser($user, $winStart, $winEnd, includeApprovedManualCalls: false);
        $unverifiedManualCalls = $this->unverifiedManualCallIntervalsForUser($user, $winStart, $winEnd);

        $analysis = $this->analyzeGapCoverage($gStart, $gEnd, $verifiedCalls);
        $unverifiedAnalysis = $this->analyzeGapCoverage($gStart, $gEnd, $unverifiedManualCalls);
        $totalSec = max(1, $analysis['gap_seconds']);
        $fullyCovered = $analysis['verified'] && $analysis['uncovered_seconds'] < $minGapSeconds;

        return [
            'period_id' => (string) $period->id,
            'verified' => $analysis['verified'],
            'fully_covered' => $fullyCovered,
            'requires_manager_approval' => ! $fullyCovered,
            'gap_seconds' => $analysis['gap_seconds'],
            'covered_seconds' => $analysis['covered_seconds'],
            'uncovered_seconds' => $analysis['uncovered_seconds'],
            'covered_label' => $this->formatSeconds($analysis['covered_seconds']),
            'uncovered_label' => $this->formatSeconds($analysis['uncovered_seconds']),
            'matched_calls' => $analysis['matched_calls'],
            'unverified_calls' => $unverifiedAnalysis['matched_calls'],
            'has_unverified_calls' => count($unverifiedAnalysis['matched_calls']) > 0,
            'gap_start_input' => $gStart->format('Y-m-d\TH:i'),
            'gap_duration_minutes' => (int) floor($totalSec / 60),
            'gap_duration_seconds' => (int) ($totalSec % 60),
        ];
    }

    /**
     * Find any manual Direct/WhatsApp call logs (recorded or unrecorded) matching a presence period,
     * used in the Manager's Pending Break & Away Reviews queue for quick verification.
     *
     * @return list<array<string, mixed>>
     */
    public function matchedManualCallsForPeriod(User $user, StaffPresencePeriod $period): array
    {
        if (! $period->started_at) {
            return [];
        }

        $tz = EmployeeShiftService::TIMEZONE;
        $gStart = $period->started_at->copy()->timezone($tz);
        $gEnd = ($period->ended_at ? $period->ended_at->copy()->timezone($tz) : now($tz));
        $winStart = $gStart->copy()->subSeconds(self::DEFAULT_MATCH_TOLERANCE_SECONDS);
        $winEnd = $gEnd->copy()->addSeconds(self::DEFAULT_MATCH_TOLERANCE_SECONDS);

        $calls = array_merge(
            $this->manualCallIntervalsForUser($user, $winStart, $winEnd, requireRecording: true),
            $this->manualCallIntervalsForUser($user, $winStart, $winEnd, requireRecording: false)
        );

        return $this->analyzeGapCoverage($gStart, $gEnd, $calls)['matched_calls'];
    }

    /**
     * Search recent Leads & Bookings so staff can jump straight into Add Call Log pre-filled with the gap window.
     *
     * @return list<array{type: string, id: string, title: string, subtitle: string, url: string}>
     */
    public function searchCallTargets(string $query, int $limit = 10): array
    {
        $q = trim($query);
        $results = [];
        $half = max(3, (int) ceil($limit / 2));

        // Search Leads
        if (Schema::hasTable('leads')) {
            $hasLeadStatus = Schema::hasColumn('leads', 'lead_status');
            $leadCols = ['id', 'name', 'phone_number', 'created_at'];
            if ($hasLeadStatus) {
                $leadCols[] = 'lead_status';
            }

            $leadQuery = DB::table('leads')
                ->select($leadCols)
                ->orderByDesc('id');

            if ($q !== '') {
                $digits = preg_replace('/\D+/', '', $q) ?? '';
                $leadQuery->where(function ($w) use ($q, $digits) {
                    if ($digits !== '') {
                        $w->orWhere('id', (int) $digits)
                            ->orWhere('phone_number', 'like', '%'.$digits.'%');
                    }
                    $w->orWhere('name', 'like', '%'.$q.'%')
                        ->orWhere('phone_number', 'like', '%'.$q.'%');
                });
            }

            foreach ($leadQuery->limit($half)->get() as $lead) {
                $url = '';
                try {
                    $url = route('admin.lead.show', $lead->id);
                } catch (\Throwable) {
                }
                $statusVal = $hasLeadStatus ? ($lead->lead_status ?? '') : '';
                $results[] = [
                    'type' => 'lead',
                    'id' => (string) $lead->id,
                    'title' => 'Lead #'.$lead->id.($lead->name ? ' · '.$lead->name : ''),
                    'subtitle' => trim(($lead->phone_number ?: 'No phone').($statusVal !== '' ? ' · '.ucfirst(str_replace('_', ' ', (string) $statusVal)) : '')),
                    'url' => $url,
                ];
            }
        }

        // Search Bookings
        if (Schema::hasTable('bookings')) {
            $bookingQuery = DB::table('bookings')
                ->leftJoin('users as cust', 'cust.id', '=', 'bookings.customer_id')
                ->select([
                    'bookings.id',
                    'bookings.readable_id',
                    'bookings.booking_status',
                    'cust.first_name',
                    'cust.last_name',
                    'cust.phone',
                ])
                ->orderByDesc('bookings.created_at');

            if ($q !== '') {
                $digits = preg_replace('/\D+/', '', $q) ?? '';
                $bookingQuery->where(function ($w) use ($q, $digits) {
                    $w->orWhere('bookings.readable_id', 'like', '%'.$q.'%')
                        ->orWhere('cust.first_name', 'like', '%'.$q.'%')
                        ->orWhere('cust.last_name', 'like', '%'.$q.'%');
                    if ($digits !== '') {
                        $w->orWhere('cust.phone', 'like', '%'.$digits.'%');
                    }
                });
            }

            foreach ($bookingQuery->limit($half)->get() as $b) {
                $url = '';
                try {
                    $url = route('admin.booking.details', [$b->id, 'web_page' => 'details']);
                } catch (\Throwable) {
                }
                $custName = trim((string) (($b->first_name ?? '').' '.($b->last_name ?? '')));
                $results[] = [
                    'type' => 'booking',
                    'id' => (string) $b->id,
                    'title' => 'Booking #'.($b->readable_id ?: substr((string) $b->id, 0, 8)).($custName !== '' ? ' · '.$custName : ''),
                    'subtitle' => trim((($b->phone ?? '') ?: 'No phone').($b->booking_status ? ' · '.ucfirst(str_replace('_', ' ', (string) $b->booking_status)) : '')),
                    'url' => $url,
                ];
            }
        }

        return array_slice($results, 0, $limit);
    }

    private function formatSeconds(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }
        $mins = (int) floor($seconds / 60);
        $secs = $seconds % 60;
        if ($mins >= 60) {
            $hrs = (int) floor($mins / 60);
            $remMins = $mins % 60;

            return $remMins > 0 ? "{$hrs}h {$remMins}m" : "{$hrs}h";
        }

        return $secs > 0 ? "{$mins}m {$secs}s" : "{$mins}m";
    }
}
