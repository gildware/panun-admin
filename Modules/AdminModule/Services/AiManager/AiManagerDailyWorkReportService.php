<?php

namespace Modules\AdminModule\Services\AiManager;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerDigest;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\EmployeeShiftService;
use Modules\AdminModule\Services\LeadDataQualityScoreService;
use Modules\AdminModule\Services\Report\DailyEmployeeReportService;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\BookingModule\Entities\BookingChangeLog;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadChangeLog;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;

class AiManagerDailyWorkReportService
{
    public const KIND_TEAM = 'daily_work';

    public const KIND_EMPLOYEE = 'eod_self';

    public function __construct(
        private readonly DailyEmployeeReportService $dailyReport,
        private readonly StaffPresenceService $presence,
        private readonly LeadDataQualityScoreService $leadQuality,
        private readonly AiManagerDailyWorkWriter $writer,
        private readonly AiManagerNotifier $notifier,
        private readonly AiManagerStaff $staff,
    ) {}

    /**
     * @return array{sent: int, skipped: int, dry_run: bool, previews: list<array<string, mixed>>}
     */
    public function run(bool $dryRun = false, bool $force = false, ?string $onlyUserId = null, ?Carbon $day = null): array
    {
        AiManagerSettings::apply();

        if (! config('ai_manager.enabled') || ! config('ai_manager.digest.daily_work_enabled', true)) {
            return ['sent' => 0, 'skipped' => 0, 'dry_run' => $dryRun, 'previews' => []];
        }
        if (! Schema::hasTable('ai_manager_digests')) {
            return ['sent' => 0, 'skipped' => 0, 'dry_run' => $dryRun, 'previews' => []];
        }

        $day = ($day ?? AiManagerClock::now())->copy()->timezone(AiManagerClock::timezone())->startOfDay();
        $payload = $this->build($day);
        $writtenTeam = $this->writer->writeTeam($payload);
        $payload['summary'] = $writtenTeam['summary'];

        $sent = 0;
        $skipped = 0;
        $previews = [];

        foreach ($this->staff->leaderDigestRecipients() as $leader) {
            if ($onlyUserId !== null && $onlyUserId !== '' && (string) $leader->id !== $onlyUserId) {
                continue;
            }
            if ($leader->user_type === 'super-admin' && ! config('ai_manager.digest.super_admin_enabled', true)) {
                $skipped++;
                continue;
            }
            if ($leader->user_type !== 'super-admin' && ! config('ai_manager.digest.leaders_enabled', true)) {
                $skipped++;
                continue;
            }

            $title = 'End of day work report · '.$day->format('d M Y');
            $previews[] = [
                'user_id' => (string) $leader->id,
                'name' => $this->staff->displayName($leader),
                'title' => $title,
                'summary' => $writtenTeam['summary'],
                'used_ai' => $writtenTeam['used_ai'],
                'employees' => count($payload['employees'] ?? []),
            ];

            if ($dryRun) {
                $sent++;
                continue;
            }

            $digest = $this->store($leader, self::KIND_TEAM, $title, $writtenTeam, $payload, $force, $day->toDateString());
            if (! $digest) {
                $skipped++;
                continue;
            }

            $this->notifier->notifyDigest($leader, $digest, $force);
            $digest->notified_at = now();
            $digest->save();
            $sent++;
        }

        foreach ($payload['employees'] as $employeeRow) {
            $employee = $this->staff->find((string) ($employeeRow['id'] ?? ''));
            if (! $employee) {
                continue;
            }
            if ($onlyUserId !== null && $onlyUserId !== '' && (string) $employee->id !== $onlyUserId) {
                continue;
            }

            $writtenSelf = $this->writer->writeEmployee($employeeRow);
            $selfPayload = [
                'date' => $payload['date'],
                'date_label' => $payload['date_label'],
                'employee' => $employeeRow + ['summary' => $writtenSelf['summary']],
                'open' => (int) ($employeeRow['quality']['open_findings'] ?? 0),
            ];
            $title = 'Your day · '.$day->format('d M Y');

            if ($dryRun) {
                continue;
            }

            $this->store($employee, self::KIND_EMPLOYEE, $title, $writtenSelf, $selfPayload, $force, $day->toDateString());
        }

        return ['sent' => $sent, 'skipped' => $skipped, 'dry_run' => $dryRun, 'previews' => $previews];
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Carbon $day): array
    {
        $day = $day->copy()->timezone(AiManagerClock::timezone())->startOfDay();
        $dayEnd = $day->copy()->endOfDay();
        $dbStart = EmployeeShiftService::toDbTime($day);
        $dbEnd = EmployeeShiftService::toDbTime($dayEnd);
        $employees = $this->employees();
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (string) $id)->all();

        $report = $employees->isEmpty()
            ? ['employee_totals' => []]
            : $this->dailyReport->buildReport($employees, $day, $day);
        $totalsById = [];
        foreach ($report['employee_totals'] ?? [] as $row) {
            $totalsById[(string) ($row['employee_id'] ?? '')] = $row;
        }
        $totalsById = $this->overlayDayCounts($totalsById, $employeeIds, $dbStart, $dbEnd);

        $presence = $this->presenceForDay($employees, $day, $dayEnd);
        $calls = $this->callsForDay($employeeIds, $dbStart, $dbEnd);
        $handledLeads = $this->handledIds('lead', $employeeIds, $dbStart, $dbEnd);
        $handledBookings = $this->handledIds('booking', $employeeIds, $dbStart, $dbEnd);
        $leadScores = $this->scoreHandledLeads($handledLeads);
        $openFindings = $this->openFindingsByOwner($employeeIds);
        $incorrectLeads = $this->recordsWithOpenFindings('lead', $handledLeads);
        $incorrectBookings = $this->recordsWithOpenFindings('booking', $handledBookings);

        $rows = [];
        foreach ($employees as $employee) {
            $id = (string) $employee->id;
            $qty = DailyEmployeeReportService::withDerivedActivityMetrics($totalsById[$id] ?? []);
            $time = $presence[$id] ?? $this->emptyTime();
            $call = $calls[$id] ?? ['calls' => 0, 'answered' => 0, 'missed' => 0];
            $leadIds = $handledLeads[$id] ?? [];
            $bookingIds = $handledBookings[$id] ?? [];
            $leadScore = $leadScores[$id] ?? $this->leadQuality->emptySummary();
            $findings = $openFindings[$id] ?? ['open' => 0, 'critical' => 0, 'high' => 0, 'items' => []];

            $leadsHandled = count($leadIds) ?: (int) ($qty['leads_handled'] ?? 0);
            $bookingsHandled = count($bookingIds) ?: (int) ($qty['bookings_handled'] ?? 0);
            $incorrectLeadCount = count($incorrectLeads[$id] ?? []);
            $incorrectBookingCount = count($incorrectBookings[$id] ?? []);
            $lowQualityLeads = (int) ($leadScore['low_count'] ?? 0);
            $correctLeads = max(0, $leadsHandled - $incorrectLeadCount);
            $correctBookings = max(0, $bookingsHandled - $incorrectBookingCount);

            $row = [
                'id' => $id,
                'name' => $this->staff->displayName($employee),
                'quantity' => [
                    'leads_handled' => $leadsHandled,
                    'leads_added' => (int) ($qty['leads_added'] ?? 0),
                    'lead_followups_taken' => (int) ($qty['lead_followups_taken'] ?? 0),
                    'bookings_handled' => $bookingsHandled,
                    'bookings_created' => (int) ($qty['bookings_created'] ?? 0),
                    'booking_followups_taken' => (int) ($qty['booking_followups_taken'] ?? 0),
                    'whatsapp_replies' => (int) ($qty['whatsapp_replies'] ?? 0),
                    'whatsapp_chats_replied' => (int) ($qty['whatsapp_chats_replied'] ?? 0),
                    'whatsapp_assigned' => (int) ($qty['whatsapp_assigned'] ?? 0),
                    'call_logs' => (int) ($qty['call_logs'] ?? 0),
                    'calls' => (int) $call['calls'],
                    'calls_answered' => (int) $call['answered'],
                    'calls_missed' => (int) $call['missed'],
                ],
                'time' => $time,
                'quality' => [
                    'correct_leads' => $correctLeads,
                    'incorrect_leads' => $incorrectLeadCount,
                    'correct_bookings' => $correctBookings,
                    'incorrect_bookings' => $incorrectBookingCount,
                    'lead_quality_avg' => (float) ($leadScore['avg_score'] ?? 0),
                    'lead_quality_high' => (int) ($leadScore['high_count'] ?? 0),
                    'lead_quality_mid' => (int) ($leadScore['mid_count'] ?? 0),
                    'lead_quality_low' => $lowQualityLeads,
                    'lead_quality_scored' => (int) ($leadScore['closed_count'] ?? 0),
                    'open_findings' => (int) $findings['open'],
                    'critical_findings' => (int) $findings['critical'],
                    'high_findings' => (int) $findings['high'],
                    'finding_titles' => $findings['items'],
                ],
            ];
            $row['worked'] = $this->didWork($row);
            $row['plain'] = $this->writer->plainEmployee($row);
            $rows[] = $row;
        }

        usort($rows, function (array $a, array $b) {
            $work = ((int) $b['worked']) <=> ((int) $a['worked']);
            if ($work !== 0) {
                return $work;
            }

            return strcmp((string) $a['name'], (string) $b['name']);
        });

        return [
            'date' => $day->toDateString(),
            'date_label' => $day->format('d M Y'),
            'employees' => $rows,
            'team' => $this->teamTotals($rows),
            'open' => array_sum(array_map(fn (array $row) => (int) ($row['quality']['open_findings'] ?? 0), $rows)),
        ];
    }

    /**
     * @return Collection<int, User>
     */
    public function employees(): Collection
    {
        return User::query()
            ->whereIn('user_type', ['super-admin', 'admin-employee'])
            ->where('is_active', 1)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * @param  Collection<int, User>  $employees
     * @return array<string, array<string, mixed>>
     */
    private function presenceForDay(Collection $employees, Carbon $day, Carbon $dayEnd): array
    {
        if ($employees->isEmpty()) {
            return [];
        }

        $summaries = [];
        try {
            $summaries = $this->presence->dailyTrackingSummaries(
                $employees->pluck('id')->map(fn ($id) => (string) $id)->all(),
                $day,
                $day,
            );
        } catch (\Throwable) {
            $summaries = [];
        }

        $fallback = [];
        try {
            $fallback = $this->presence->computePresenceStatsForUsers($employees, $day, $dayEnd, ! $day->isToday());
        } catch (\Throwable) {
            $fallback = [];
        }

        $out = [];
        foreach ($employees as $employee) {
            $id = (string) $employee->id;
            $daySummary = $summaries[$id][$day->toDateString()] ?? [];
            $stats = $fallback[$id] ?? $fallback[$employee->id] ?? [];
            $workedSeconds = (int) ($daySummary['active_seconds'] ?? $stats['total_online_today_seconds'] ?? 0);
            $breakSeconds = (int) ($daySummary['break_seconds'] ?? $stats['total_break_today_seconds'] ?? 0);
            $awaySeconds = (int) ($daySummary['away_seconds'] ?? $stats['total_away_today_seconds'] ?? 0);

            $out[$id] = [
                'worked_seconds' => $workedSeconds,
                'worked_label' => $this->durationLabel($workedSeconds),
                'break_seconds' => $breakSeconds,
                'break_label' => $this->durationLabel($breakSeconds),
                'away_seconds' => $awaySeconds,
                'away_label' => $this->durationLabel($awaySeconds),
                'on_shift_worked_seconds' => (int) ($daySummary['on_shift_active_seconds'] ?? 0),
                'on_shift_worked_label' => $this->durationLabel((int) ($daySummary['on_shift_active_seconds'] ?? 0)),
                'first_login' => $daySummary['first_login'] ?? null,
                'shift_label' => $daySummary['shift_label'] ?? null,
                'compliance_pct' => $daySummary['compliance_pct'] ?? null,
                'ghost_minutes' => (int) ($daySummary['ghost_minutes'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Recount the day's work with India-day bounds converted into DB time.
     *
     * @param  array<string, array<string, mixed>>  $totalsById
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, mixed>>
     */
    private function overlayDayCounts(array $totalsById, array $employeeIds, Carbon $dbStart, Carbon $dbEnd): array
    {
        foreach ($employeeIds as $id) {
            $totalsById[$id] = ($totalsById[$id] ?? []) + [
                'employee_id' => $id,
                'whatsapp_replies' => 0,
                'whatsapp_chats_replied' => 0,
                'lead_followups_taken' => 0,
                'booking_followups_taken' => 0,
                'call_logs' => 0,
                'leads_added' => 0,
                'bookings_created' => 0,
            ];
        }
        if ($employeeIds === []) {
            return $totalsById;
        }

        $messageTable = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        if (Schema::hasTable($messageTable) && Schema::hasColumn($messageTable, 'sent_by_id')) {
            $chatColumn = Schema::hasColumn($messageTable, 'phone') ? 'phone' : 'sent_by_id';
            $replies = DB::table($messageTable)
                ->selectRaw('sent_by_id as user_id, COUNT(*) as total, COUNT(DISTINCT '.$chatColumn.') as chats')
                ->where('direction', 'OUT')
                ->whereIn('sent_by_id', $employeeIds)
                ->whereBetween('created_at', [$dbStart, $dbEnd])
                ->whereNotNull('sent_by_id')
                ->groupBy('sent_by_id')
                ->get();
            foreach ($replies as $row) {
                $id = (string) $row->user_id;
                if (! isset($totalsById[$id])) {
                    continue;
                }
                $totalsById[$id]['whatsapp_replies'] = (int) $row->total;
                $totalsById[$id]['whatsapp_chats_replied'] = (int) $row->chats;
            }
        }

        $leadFollowupTable = (new LeadFollowup)->getTable();
        if (Schema::hasTable($leadFollowupTable)) {
            $taken = DB::table($leadFollowupTable)
                ->selectRaw('created_by as user_id, COUNT(*) as total')
                ->whereIn('created_by', $employeeIds)
                ->whereBetween('created_at', [$dbStart, $dbEnd])
                ->whereNotNull('created_by')
                ->where(function ($query) {
                    $query->whereNull('followup_status')
                        ->orWhere('followup_status', '!=', LeadFollowup::STATUS_RESCHEDULE);
                })
                ->groupBy('created_by')
                ->get();
            foreach ($taken as $row) {
                $id = (string) $row->user_id;
                if (isset($totalsById[$id])) {
                    $totalsById[$id]['lead_followups_taken'] = (int) $row->total;
                }
            }

            $callLogs = DB::table($leadFollowupTable)
                ->selectRaw('created_by as user_id, COUNT(*) as total')
                ->whereIn('created_by', $employeeIds)
                ->whereBetween('created_at', [$dbStart, $dbEnd])
                ->whereNotNull('created_by')
                ->where('contact_channel', LeadFollowup::CHANNEL_CALL)
                ->groupBy('created_by')
                ->get();
            foreach ($callLogs as $row) {
                $id = (string) $row->user_id;
                if (isset($totalsById[$id])) {
                    $totalsById[$id]['call_logs'] = (int) $row->total;
                }
            }
        }

        $bookingFollowupTable = (new BookingFollowup)->getTable();
        if (Schema::hasTable($bookingFollowupTable)) {
            $taken = DB::table($bookingFollowupTable)
                ->selectRaw('created_by as user_id, COUNT(*) as total')
                ->whereIn('created_by', $employeeIds)
                ->whereBetween('created_at', [$dbStart, $dbEnd])
                ->whereNotNull('created_by')
                ->where('status', 'completed')
                ->groupBy('created_by')
                ->get();
            foreach ($taken as $row) {
                $id = (string) $row->user_id;
                if (isset($totalsById[$id])) {
                    $totalsById[$id]['booking_followups_taken'] = (int) $row->total;
                }
            }

            $callLogs = DB::table($bookingFollowupTable)
                ->selectRaw('created_by as user_id, COUNT(*) as total')
                ->whereIn('created_by', $employeeIds)
                ->whereBetween('created_at', [$dbStart, $dbEnd])
                ->whereNotNull('created_by')
                ->where('contact_channel', BookingFollowup::CHANNEL_CALL)
                ->groupBy('created_by')
                ->get();
            foreach ($callLogs as $row) {
                $id = (string) $row->user_id;
                if (isset($totalsById[$id])) {
                    $totalsById[$id]['call_logs'] = (int) ($totalsById[$id]['call_logs'] ?? 0) + (int) $row->total;
                }
            }
        }

        return $totalsById;
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, array{calls: int, answered: int, missed: int}>
     */
    private function callsForDay(array $employeeIds, Carbon $day, Carbon $dayEnd): array
    {
        $out = [];
        foreach ($employeeIds as $id) {
            $out[$id] = ['calls' => 0, 'answered' => 0, 'missed' => 0];
        }
        if ($employeeIds === [] || ! Schema::hasTable('superfone_calls')) {
            return $out;
        }

        try {
            $rows = SuperfoneCall::query()
                ->whereIn('employee_user_id', $employeeIds)
                ->where(function ($query) use ($day, $dayEnd) {
                    $query->whereBetween('started_at', [$day, $dayEnd])
                        ->orWhere(function ($fallback) use ($day, $dayEnd) {
                            $fallback->whereNull('started_at')->whereBetween('created_at', [$day, $dayEnd]);
                        });
                })
                ->get(['employee_user_id', 'outcome']);
        } catch (\Throwable) {
            return $out;
        }

        foreach ($rows as $row) {
            $id = (string) $row->employee_user_id;
            if (! isset($out[$id])) {
                continue;
            }
            $out[$id]['calls']++;
            $outcome = strtolower((string) $row->outcome);
            if ($outcome === 'answered') {
                $out[$id]['answered']++;
            } elseif (in_array($outcome, ['missed', 'no_answer', 'no-answer', 'busy'], true)) {
                $out[$id]['missed']++;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, list<string>>
     */
    private function handledIds(string $type, array $employeeIds, Carbon $day, Carbon $dayEnd): array
    {
        $out = [];
        foreach ($employeeIds as $id) {
            $out[$id] = [];
        }
        if ($employeeIds === []) {
            return $out;
        }

        if ($type === 'lead') {
            $table = (new LeadChangeLog)->getTable();
            $idColumn = 'lead_id';
        } else {
            $table = (new BookingChangeLog)->getTable();
            $idColumn = 'booking_id';
        }
        if (! Schema::hasTable($table)) {
            return $out;
        }

        $query = DB::table($table)
            ->select(['changed_by', $idColumn])
            ->whereIn('changed_by', $employeeIds)
            ->whereBetween('created_at', [$day, $dayEnd])
            ->whereNotNull('changed_by')
            ->whereNotNull($idColumn);
        if ($type === 'booking' && Schema::hasColumn($table, 'property_key')) {
            $query->where(function ($inner) {
                $inner->whereNull('property_key')->orWhere('property_key', '!=', 'booking.created');
            });
        }

        foreach ($query->distinct()->get() as $row) {
            $employeeId = (string) $row->changed_by;
            $recordId = (string) $row->{$idColumn};
            if ($employeeId === '' || $recordId === '' || ! isset($out[$employeeId])) {
                continue;
            }
            $out[$employeeId][] = $recordId;
        }

        foreach ($out as $employeeId => $ids) {
            $out[$employeeId] = array_values(array_unique($ids));
        }

        return $out;
    }

    /**
     * @param  array<string, list<string>>  $handledLeads
     * @return array<string, array<string, mixed>>
     */
    private function scoreHandledLeads(array $handledLeads): array
    {
        $summaries = [];
        foreach ($handledLeads as $employeeId => $leadIds) {
            $summaries[$employeeId] = $this->leadQuality->emptySummary();
        }
        if (! Schema::hasTable('leads')) {
            return $summaries;
        }

        $allIds = array_values(array_unique(array_merge(...array_values($handledLeads ?: [[]]))));
        if ($allIds === []) {
            return $summaries;
        }

        try {
            $leads = Lead::query()->whereIn('id', $allIds)->get();
            $context = $this->leadQuality->scoringContextForLeadIds($allIds);
        } catch (\Throwable) {
            return $summaries;
        }

        $leadMap = $leads->keyBy(fn (Lead $lead) => (string) $lead->id);
        foreach ($handledLeads as $employeeId => $leadIds) {
            $scoreSum = 0;
            $closed = 0;
            $pass = 0;
            $high = 0;
            $mid = 0;
            $low = 0;
            foreach ($leadIds as $leadId) {
                $lead = $leadMap->get((string) $leadId);
                if (! $lead) {
                    continue;
                }
                $leadHistories = $context['histories']->get((string) $lead->id) ?? collect();
                $typedHistories = $leadHistories
                    ->filter(fn (LeadTypeHistory $history) => (string) $history->type === (string) $lead->lead_type)
                    ->values();
                try {
                    $result = $this->leadQuality->scoreLead(
                        $lead,
                        $typedHistories->isNotEmpty() ? $typedHistories : $leadHistories,
                        $context['call_logs']->get((string) $lead->id) ?? collect(),
                        $context['comments']->get((string) $lead->id) ?? collect(),
                        $context['customer_statuses'],
                        $context['provider_statuses'],
                    );
                } catch (\Throwable) {
                    continue;
                }
                $score = (int) $result['score'];
                $closed++;
                $scoreSum += $score;
                if (! empty($result['passes_hard_checks'])) {
                    $pass++;
                }
                if ($score >= LeadDataQualityScoreService::THRESHOLD_HIGH) {
                    $high++;
                } elseif ($score >= LeadDataQualityScoreService::THRESHOLD_MID) {
                    $mid++;
                } else {
                    $low++;
                }
            }
            $summaries[$employeeId] = [
                'closed_count' => $closed,
                'avg_score' => $closed > 0 ? round($scoreSum / $closed, 1) : 0.0,
                'quality_pct' => $closed > 0 ? round(($pass / $closed) * 100, 1) : 0.0,
                'pass_count' => $pass,
                'high_count' => $high,
                'mid_count' => $mid,
                'low_count' => $low,
                'mark_points' => ($high * LeadDataQualityScoreService::MARKS_HIGH) + ($mid * LeadDataQualityScoreService::MARKS_MID),
            ];
        }

        return $summaries;
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, array{open: int, critical: int, high: int, items: list<string>}>
     */
    private function openFindingsByOwner(array $employeeIds): array
    {
        $out = [];
        foreach ($employeeIds as $id) {
            $out[$id] = ['open' => 0, 'critical' => 0, 'high' => 0, 'items' => []];
        }
        if ($employeeIds === [] || ! Schema::hasTable('ai_manager_findings')) {
            return $out;
        }

        $rows = AiManagerFinding::query()
            ->currentlyOpen()
            ->whereIn('owner_user_id', $employeeIds)
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->get(['owner_user_id', 'severity', 'title']);

        foreach ($rows as $finding) {
            $id = (string) $finding->owner_user_id;
            if (! isset($out[$id])) {
                continue;
            }
            $out[$id]['open']++;
            if ($finding->severity === 'critical') {
                $out[$id]['critical']++;
            } elseif ($finding->severity === 'high') {
                $out[$id]['high']++;
            }
            if (count($out[$id]['items']) < 5) {
                $out[$id]['items'][] = (string) $finding->title;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, list<string>>  $handled
     * @return array<string, list<string>>
     */
    private function recordsWithOpenFindings(string $entityType, array $handled): array
    {
        $out = [];
        foreach ($handled as $employeeId => $ids) {
            $out[$employeeId] = [];
        }
        if (! Schema::hasTable('ai_manager_findings')) {
            return $out;
        }

        $allIds = array_values(array_unique(array_merge(...array_values($handled ?: [[]]))));
        if ($allIds === []) {
            return $out;
        }

        $flagged = AiManagerFinding::query()
            ->currentlyOpen()
            ->where('entity_type', $entityType)
            ->whereIn('entity_id', $allIds)
            ->pluck('entity_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->all();
        $flaggedMap = array_fill_keys($flagged, true);

        foreach ($handled as $employeeId => $ids) {
            foreach ($ids as $id) {
                if (isset($flaggedMap[$id])) {
                    $out[$employeeId][] = $id;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int|float>
     */
    private function teamTotals(array $rows): array
    {
        $worked = array_values(array_filter($rows, fn (array $row) => ! empty($row['worked'])));

        return [
            'employees' => count($rows),
            'worked' => count($worked),
            'leads_handled' => array_sum(array_map(fn (array $row) => (int) $row['quantity']['leads_handled'], $rows)),
            'bookings_handled' => array_sum(array_map(fn (array $row) => (int) $row['quantity']['bookings_handled'], $rows)),
            'calls' => array_sum(array_map(fn (array $row) => (int) $row['quantity']['calls'], $rows)),
            'whatsapp_replies' => array_sum(array_map(fn (array $row) => (int) $row['quantity']['whatsapp_replies'], $rows)),
            'worked_seconds' => array_sum(array_map(fn (array $row) => (int) $row['time']['worked_seconds'], $rows)),
            'break_seconds' => array_sum(array_map(fn (array $row) => (int) $row['time']['break_seconds'], $rows)),
            'incorrect_leads' => array_sum(array_map(fn (array $row) => (int) $row['quality']['incorrect_leads'], $rows)),
            'incorrect_bookings' => array_sum(array_map(fn (array $row) => (int) $row['quality']['incorrect_bookings'], $rows)),
            'open_findings' => array_sum(array_map(fn (array $row) => (int) $row['quality']['open_findings'], $rows)),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function didWork(array $row): bool
    {
        $qty = $row['quantity'] ?? [];
        foreach (['leads_handled', 'bookings_handled', 'whatsapp_replies', 'calls', 'call_logs', 'lead_followups_taken', 'booking_followups_taken'] as $key) {
            if ((int) ($qty[$key] ?? 0) > 0) {
                return true;
            }
        }

        return (int) ($row['time']['worked_seconds'] ?? 0) > 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyTime(): array
    {
        return [
            'worked_seconds' => 0,
            'worked_label' => '0m',
            'break_seconds' => 0,
            'break_label' => '0m',
            'away_seconds' => 0,
            'away_label' => '0m',
            'on_shift_worked_seconds' => 0,
            'on_shift_worked_label' => '0m',
            'first_login' => null,
            'shift_label' => null,
            'compliance_pct' => null,
            'ghost_minutes' => 0,
        ];
    }

    private function durationLabel(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0m';
        }

        $label = $this->presence->formatDuration($seconds);

        return $label === '—' ? '0m' : $label;
    }

    /**
     * @param  array{summary: string, used_ai: bool}  $written
     * @param  array<string, mixed>  $payload
     */
    private function store(User $user, string $kind, string $title, array $written, array $payload, bool $force, string $date): ?AiManagerDigest
    {
        $existing = AiManagerDigest::query()
            ->where('user_id', $user->id)
            ->where('kind', $kind)
            ->whereDate('digest_date', $date)
            ->first();

        if ($existing && ! $force) {
            return null;
        }

        $values = [
            'title' => $title,
            'summary' => $written['summary'],
            'payload' => $payload,
            'used_ai' => $written['used_ai'],
            'notified_at' => null,
        ];

        if ($existing) {
            $existing->fill($values);
            $existing->save();

            return $existing;
        }

        return AiManagerDigest::query()->create($values + [
            'user_id' => $user->id,
            'kind' => $kind,
            'digest_date' => $date,
        ]);
    }
}
