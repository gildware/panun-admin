<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\StaffActivityLog;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Entities\SuperfoneCallPanelAudit;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\LeadChangeLog;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;

class CallPanelAuditService
{
    public function __construct(
        private readonly EmployeeShiftService $shiftService,
    ) {}

    /**
     * Audit all answered Superfone calls with an assigned employee within the lookback window.
     */
    public function auditRecentCalls(int $lookbackHours = 24, int $limit = 300): int
    {
        if (! Schema::hasTable('superfone_calls') || ! Schema::hasTable('superfone_call_panel_audits')) {
            return 0;
        }

        $since = now()->subHours(max(1, $lookbackHours));

        $calls = SuperfoneCall::query()
            ->whereNotNull('employee_user_id')
            ->where('outcome', 'answered')
            ->where('started_at', '>=', $since)
            ->orderByDesc('started_at')
            ->limit($limit)
            ->get();

        $audited = 0;
        foreach ($calls as $call) {
            if ($this->auditCall($call) !== null) {
                $audited++;
            }
        }

        return $audited;
    }

    /**
     * Correlate a single SuperfoneCall against the employee's presence and panel view/lookup logs.
     */
    public function auditCall(SuperfoneCall $call): ?SuperfoneCallPanelAudit
    {
        if (! $call->employee_user_id || ! Schema::hasTable('superfone_call_panel_audits')) {
            return null;
        }

        $tz = EmployeeShiftService::TIMEZONE;
        $callStart = ($call->answered_at ?? $call->started_at ?? $call->created_at)?->copy()->timezone($tz);
        if (! $callStart) {
            return null;
        }

        $durationSec = max(0, (int) ($call->duration_seconds ?? 0));
        $callEnd = $call->ended_at
            ? $call->ended_at->copy()->timezone($tz)
            : $callStart->copy()->addSeconds(max(15, $durationSec));

        if ($callEnd->lt($callStart)) {
            $callEnd = $callStart->copy()->addSeconds(max(15, $durationSec));
        }

        $employeeId = (string) $call->employee_user_id;
        $settings = $this->shiftService->settings();

        $beforeMin = max(1, (int) $settings->call_check_before_minutes);
        $afterMin = max(0, (int) $settings->call_check_after_minutes);
        $postMin = max(5, (int) $settings->call_post_check_minutes);

        $liveWindowStart = $callStart->copy()->subMinutes($beforeMin);
        $liveWindowEnd = $callEnd->copy()->addMinutes($afterMin);
        $postWindowEnd = $callEnd->copy()->addMinutes($postMin);

        // 1. Presence during call
        $presenceDuringCall = $this->resolvePresenceDuringCall($employeeId, $callStart, $callEnd);

        // 2. Matching view / lookup logs in live & post windows
        $phoneDigits = StaffActivityTracker::normalizePhoneDigits($call->customer_phone_digits ?: $call->customer_phone);
        $leadId = $call->lead_id ? (string) $call->lead_id : null;
        $bookingId = $call->booking_id ? (string) $call->booking_id : null;

        $liveMatch = $this->findMatchingView($employeeId, $liveWindowStart, $liveWindowEnd, $leadId, $bookingId, $phoneDigits, (string) $call->id);
        $postMatch = $liveMatch ? null : $this->findMatchingView($employeeId, $liveWindowEnd, $postWindowEnd, $leadId, $bookingId, $phoneDigits, (string) $call->id);

        // 3. Post-call action check (wrap-up, followup, lead change log within post window)
        $postAction = $this->hasPostCallAction($call, $employeeId, $callStart, $postWindowEnd);

        // 4. Determine whether a prior lead/booking existed before the call ended
        $hadExistingRecord = $leadId !== null || $bookingId !== null;
        if ($leadId !== null && $call->lead && $call->lead->created_at && $call->lead->created_at->gt($callEnd)) {
            $hadExistingRecord = false;
        }

        $matched = $liveMatch ?? $postMatch;
        $matchedSurface = $matched ? $this->surfaceFromEvent($matched->event_type) : null;
        $dwellSeconds = $matched ? (int) $matched->dwell_seconds : 0;

        // 5. Compute final audit_status
        if ($liveMatch !== null) {
            $auditStatus = $hadExistingRecord
                ? SuperfoneCallPanelAudit::STATUS_CHECKED_LIVE
                : SuperfoneCallPanelAudit::STATUS_NEW_CALLER_CHECKED;
        } elseif ($presenceDuringCall === StaffPresenceService::STATUS_OFFLINE) {
            $auditStatus = SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL;
        } elseif ($postMatch !== null) {
            $auditStatus = SuperfoneCallPanelAudit::STATUS_CHECKED_AFTER;
        } else {
            $auditStatus = $hadExistingRecord
                ? SuperfoneCallPanelAudit::STATUS_PANEL_OPEN_NOT_VIEWED
                : SuperfoneCallPanelAudit::STATUS_NEW_CALLER_UNCHECKED;
        }

        $details = [
            'phone_digits' => $phoneDigits,
            'lead_id' => $leadId,
            'booking_id' => $bookingId,
            'had_existing_record' => $hadExistingRecord,
            'matched_event' => $matched?->event_type,
            'delay_after_end_seconds' => ($postMatch && $postMatch->occurred_at)
                ? (int) $callEnd->diffInSeconds($postMatch->occurred_at, false)
                : null,
        ];

        return SuperfoneCallPanelAudit::query()->updateOrCreate(
            ['superfone_call_id' => $call->id],
            [
                'employee_user_id' => $employeeId,
                'call_started_at' => $callStart,
                'call_ended_at' => $callEnd,
                'presence_during_call' => $presenceDuringCall,
                'audit_status' => $auditStatus,
                'matched_surface' => $matchedSurface,
                'matched_subject_type' => $matched?->subject_type,
                'matched_subject_id' => $matched?->subject_id,
                'first_viewed_at' => $matched?->occurred_at,
                'dwell_seconds' => $dwellSeconds,
                'post_call_action_taken' => $postAction,
                'details' => $details,
                'audited_at' => now(),
            ]
        );
    }

    private function resolvePresenceDuringCall(string $employeeId, Carbon $callStart, Carbon $callEnd): string
    {
        if (! Schema::hasTable('staff_presence_periods')) {
            return 'unknown';
        }

        $periods = StaffPresencePeriod::query()
            ->where('user_id', $employeeId)
            ->where('started_at', '<=', EmployeeShiftService::toDbTime($callEnd))
            ->where(function ($q) use ($callStart) {
                $q->where('ended_at', '>=', EmployeeShiftService::toDbTime($callStart))->orWhereNull('ended_at');
            })
            ->orderByDesc('started_at')
            ->get();

        if ($periods->isEmpty()) {
            return StaffPresenceService::STATUS_OFFLINE;
        }

        // Priority: if employee was active at any moment during the call, count active; else background/idle/break; else offline
        $statuses = $periods->pluck('status')->all();
        if (in_array(StaffPresenceService::STATUS_ONLINE, $statuses, true)) {
            return StaffPresenceService::STATUS_ONLINE;
        }
        if (in_array(StaffPresenceService::STATUS_BACKGROUND, $statuses, true)) {
            return StaffPresenceService::STATUS_BACKGROUND;
        }
        if (in_array(StaffPresenceService::STATUS_IDLE, $statuses, true)) {
            return StaffPresenceService::STATUS_IDLE;
        }
        if (in_array(StaffPresenceService::STATUS_ON_BREAK, $statuses, true)
            || in_array(StaffPresenceService::STATUS_AWAY, $statuses, true)) {
            return StaffPresenceService::STATUS_ON_BREAK;
        }

        return StaffPresenceService::STATUS_OFFLINE;
    }

    private function findMatchingView(
        string $employeeId,
        Carbon $windowStart,
        Carbon $windowEnd,
        ?string $leadId,
        ?string $bookingId,
        ?string $phoneDigits,
        string $callId
    ): ?StaffActivityLog {
        if (! Schema::hasTable('staff_activity_logs')) {
            return null;
        }

        if ($leadId === null && $bookingId === null && $phoneDigits === null) {
            return null;
        }

        return StaffActivityLog::query()
            ->where('user_id', $employeeId)
            ->whereIn('category', [StaffActivityLog::CATEGORY_VIEW, StaffActivityLog::CATEGORY_LOOKUP])
            ->whereBetween('occurred_at', [EmployeeShiftService::toDbTime($windowStart), EmployeeShiftService::toDbTime($windowEnd)])
            ->where(function ($q) use ($leadId, $bookingId, $phoneDigits, $callId) {
                if ($leadId !== null) {
                    $q->orWhere(function ($s) use ($leadId) {
                        $s->where('subject_type', 'lead')->where('subject_id', $leadId);
                    });
                }
                if ($bookingId !== null) {
                    $q->orWhere(function ($s) use ($bookingId) {
                        $s->where('subject_type', 'booking')->where('subject_id', $bookingId);
                    });
                }
                if ($phoneDigits !== null) {
                    $q->orWhere('phone_digits', $phoneDigits);
                }
                $q->orWhere(function ($s) use ($callId) {
                    $s->where('subject_type', 'call')->where('subject_id', $callId);
                });
            })
            ->orderBy('occurred_at')
            ->first();
    }

    private function hasPostCallAction(SuperfoneCall $call, string $employeeId, Carbon $callStart, Carbon $postWindowEnd): bool
    {
        $startDb = EmployeeShiftService::toDbTime($callStart);
        $endDb = EmployeeShiftService::toDbTime($postWindowEnd);

        if ($call->wrapup_completed_at && $call->wrapup_completed_at->between($startDb, $endDb)) {
            return true;
        }

        if ($call->lead_id && Schema::hasTable('lead_followups')) {
            $hasFu = LeadFollowup::query()
                ->where('lead_id', $call->lead_id)
                ->where('created_by', $employeeId)
                ->whereBetween('created_at', [$startDb, $endDb])
                ->exists();
            if ($hasFu) {
                return true;
            }
        }

        if ($call->lead_id && Schema::hasTable('lead_change_logs')) {
            $hasChange = LeadChangeLog::query()
                ->where('lead_id', $call->lead_id)
                ->where('changed_by', $employeeId)
                ->whereBetween('created_at', [$startDb, $endDb])
                ->exists();
            if ($hasChange) {
                return true;
            }
        }

        if ($call->booking_id && Schema::hasTable('booking_followups')) {
            return BookingFollowup::query()
                ->where('booking_id', $call->booking_id)
                ->where('created_by', $employeeId)
                ->whereBetween('created_at', [$startDb, $endDb])
                ->exists();
        }

        return false;
    }

    private function surfaceFromEvent(string $eventType): string
    {
        return match ($eventType) {
            'lead.viewed' => 'lead_page',
            'phone_lookup.searched' => 'phone_lookup',
            'booking.viewed' => 'booking_page',
            'call.viewed', 'call.wrapup_opened' => 'call_wrapup',
            'whatsapp.thread_opened' => 'whatsapp_inbox',
            default => 'panel',
        };
    }
}
