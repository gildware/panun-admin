<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;

class LeadFollowupService
{
    /** Show “Follow-up due” when scheduled time is within this many hours (and still in the future). */
    public const FOLLOWUP_DUE_HOURS = 2;

    public const FOLLOWUP_DUE_SOON_HOURS = 24;

    /** Default next follow-up hour for AI-created leads (app timezone). */
    public const DEFAULT_AI_FOLLOWUP_HOUR = 11;

    /** Extra time given when a lead first moves from AI/unassigned to a human. */
    public const FIRST_HUMAN_ASSIGN_GRACE_HOURS = 1;

    /**
     * Default next follow-up: tomorrow at 10:00 (app timezone).
     */
    public function defaultNextFollowupAt(?Carbon $from = null): Carbon
    {
        $base = $from ?? Carbon::now();

        return $base->copy()->addDay()->setTime(10, 0, 0);
    }

    /**
     * Default next follow-up for AI-created leads: tomorrow at 11:00 (app timezone).
     */
    public function defaultAiNextFollowupAt(?Carbon $from = null): Carbon
    {
        $base = $from ?? Carbon::now();

        return $base->copy()->addDay()->setTime(self::DEFAULT_AI_FOLLOWUP_HOUR, 0, 0);
    }

    /**
     * When a lead first moves from AI/unassigned to a human, push {@see Lead::$next_followup_at}
     * if it is already due or due within the grace window.
     *
     * Does not save the model.
     */
    public function applyFirstHumanAssignFollowupGrace(
        Lead $lead,
        ?string $previousHandledBy,
        ?string $newHandledBy,
        ?Carbon $assignedAt = null
    ): bool {
        if (! Lead::assigneeIsHuman($newHandledBy) || Lead::assigneeIsHuman($previousHandledBy)) {
            return false;
        }

        if (! $lead->next_followup_at) {
            return false;
        }

        $now = $assignedAt ?? Carbon::now();
        $graceUntil = $now->copy()->addHours(self::FIRST_HUMAN_ASSIGN_GRACE_HOURS);
        if ($lead->next_followup_at->gt($graceUntil)) {
            return false;
        }

        $lead->next_followup_at = $graceUntil;

        return true;
    }

    public function leadTypeRequiresMandatoryFollowup(string $leadType): bool
    {
        return ! in_array($leadType, [Lead::TYPE_INVALID, Lead::TYPE_FUTURE_CUSTOMER, Lead::TYPE_FUTURE_PROVIDER], true);
    }

    /**
     * Set {@see Lead::$next_followup_at} for new open-type leads (unknown, customer, provider).
     */
    public function applyInitialNextFollowupOnLeadCreate(Lead $lead, ?string $leadType = null): void
    {
        $type = (string) ($leadType ?? $lead->lead_type);
        if (! $this->leadTypeRequiresMandatoryFollowup($type)) {
            return;
        }

        $lead->next_followup_at = $this->defaultNextFollowupAt();
        $lead->save();
    }

    /**
     * Open leads and future-customer leads may keep a pending follow-up date.
     * Booked, cancelled, invalid, and non-responsive leads may not.
     *
     * @param  bool|null  $isOpen  Pass when already known to avoid a status lookup; null resolves via {@see LeadOpenStatusService}.
     */
    public function leadAllowsPendingFollowup(Lead $lead, ?bool $isOpen = null): bool
    {
        if ($lead->lead_type === Lead::TYPE_FUTURE_CUSTOMER) {
            return true;
        }

        if ($isOpen === null) {
            $isOpen = app(LeadOpenStatusService::class)->isLeadOpen($lead);
        }

        return (bool) $isOpen;
    }

    /**
     * Closed leads (Booked / cancel / non-responsive / invalid) must not keep a pending lead follow-up.
     * Future-customer leads keep their later follow-up date.
     *
     * @param  bool|null  $isOpen  Pass when already known to avoid a status lookup; null resolves via {@see LeadOpenStatusService}.
     */
    public function clearPendingFollowupIfClosed(Lead $lead, ?bool $isOpen = null): bool
    {
        if ($this->leadAllowsPendingFollowup($lead, $isOpen) || $lead->next_followup_at === null) {
            return false;
        }

        $lead->next_followup_at = null;
        $lead->next_followup_reason = null;
        if ($lead->exists) {
            $lead->save();
        }

        return true;
    }

    /**
     * Persist the upcoming follow-up time + what needs to be done on that touch.
     */
    public function setPendingFollowup(Lead $lead, Carbon|string|null $nextAt, ?string $reason = null): void
    {
        if ($nextAt !== null && $lead->exists && ! $this->leadAllowsPendingFollowup($lead)) {
            $nextAt = null;
            $reason = null;
        }

        if ($nextAt === null) {
            $lead->next_followup_at = null;
            $lead->next_followup_reason = null;
        } else {
            $lead->next_followup_at = $nextAt instanceof Carbon ? $nextAt : Carbon::parse($nextAt);
            $trimmed = trim((string) $reason);
            $lead->next_followup_reason = $trimmed !== '' ? $trimmed : null;
        }

        if ($lead->exists) {
            $lead->save();
        }
    }

    /**
     * After a follow-up is taken or logged, keep the next date only when this lead may still have one.
     */
    public function syncPendingFollowupAfterAction(
        Lead $lead,
        Carbon|string|null $nextAt,
        ?string $reason,
        bool $requiresNext
    ): void {
        if (! $this->leadAllowsPendingFollowup($lead)) {
            $this->clearPendingFollowupIfClosed($lead);

            return;
        }

        if ($nextAt !== null) {
            $this->setPendingFollowup($lead, $nextAt, $reason);

            return;
        }

        if ($requiresNext) {
            $this->setPendingFollowup($lead, $this->defaultNextFollowupAt(), $reason);
        }
    }

    /**
     * Due time stamped on a Superfone-synced lead follow-up.
     * Closed leads never inherit a stale {@see Lead::$next_followup_at} (avoids false late penalties).
     */
    public function dueFollowupAtForCallSync(Lead $lead, Carbon $takenAt, ?bool $isOpen = null): ?Carbon
    {
        if ($isOpen === null) {
            $isOpen = app(LeadOpenStatusService::class)->isLeadOpen($lead);
        }

        if (! $isOpen) {
            return $takenAt;
        }

        $next = $lead->next_followup_at;
        if ($next && ! $next instanceof Carbon) {
            $next = Carbon::parse($next);
        }

        return $next;
    }

    /**
     * Whether this open lead has a follow-up due today or earlier (matches pending-till-today lists).
     */
    public function leadHasPendingFollowup(Lead $lead, bool $isOpen): bool
    {
        if (! $isOpen || ! $lead->next_followup_at) {
            return false;
        }

        return $lead->next_followup_at->toDateString() <= Carbon::today()->toDateString();
    }

    /**
     * Open lead with any upcoming follow-up date on the schedule (including future dates).
     */
    public function leadHasScheduledFollowup(Lead $lead, bool $isOpen): bool
    {
        return $isOpen && $lead->next_followup_at !== null;
    }

    /**
     * Scheduled follow-up datetime has passed (missed / overdue), including earlier today.
     */
    public function pendingFollowupIsOverdue(Carbon $nextFollowupAt): bool
    {
        return $nextFollowupAt->isPast();
    }

    /**
     * Follow-up is still in the future but due within the next N hours (default 2).
     */
    public function pendingFollowupIsDue(Carbon $nextFollowupAt, ?int $hours = null): bool
    {
        if ($nextFollowupAt->isPast()) {
            return false;
        }

        $hours = $hours ?? self::FOLLOWUP_DUE_HOURS;

        return $nextFollowupAt->lte(Carbon::now()->addHours(max(1, $hours)));
    }

    /**
     * Show missed / due badges and alerts (not merely scheduled later today).
     */
    public function leadFollowupNeedsAttention(?Carbon $nextFollowupAt, bool $isOpen, ?string $leadType = null): bool
    {
        if (! $isOpen || ! $nextFollowupAt) {
            return false;
        }

        if ($leadType !== null && ! $this->leadTypeRequiresMandatoryFollowup($leadType)) {
            return false;
        }

        $next = $nextFollowupAt instanceof Carbon
            ? $nextFollowupAt
            : Carbon::parse($nextFollowupAt);

        return $this->pendingFollowupIsOverdue($next) || $this->pendingFollowupIsDue($next);
    }

    /**
     * Follow-up badges for admin lead list (missed, due today, due soon).
     *
     * @param  Collection<int, Lead>  $leads
     * @param  array<int, array{is_open: bool, label: string, badge_class: string}>  $leadStatusMeta
     * @return array<int, array{status: string, label: string, badge_class: string}>
     */
    public function buildLeadFollowupListMeta(Collection $leads, array $leadStatusMeta, int $dueSoonHours = 24): array
    {
        $meta = [];
        $now = Carbon::now();
        $dueSoonUntil = $now->copy()->addHours(max(1, $dueSoonHours));

        foreach ($leads as $lead) {
            $leadId = (int) $lead->id;
            $isOpen = (bool) ($leadStatusMeta[$leadId]['is_open'] ?? false);

            if (! $isOpen || ! $lead->next_followup_at || ! $this->leadTypeRequiresMandatoryFollowup((string) $lead->lead_type)) {
                continue;
            }

            $next = $lead->next_followup_at instanceof Carbon
                ? $lead->next_followup_at
                : Carbon::parse($lead->next_followup_at);

            if ($this->pendingFollowupIsOverdue($next)) {
                $meta[$leadId] = [
                    'status' => 'missed',
                    'label' => 'Missed_Follow_up',
                    'badge_class' => 'bg-danger',
                ];

                continue;
            }

            if ($this->pendingFollowupIsDue($next)) {
                $meta[$leadId] = [
                    'status' => 'due',
                    'label' => 'Follow_up_due',
                    'badge_class' => 'bg-warning text-dark',
                ];

                continue;
            }

            if ($next->isFuture() && $next->lte($dueSoonUntil)) {
                $meta[$leadId] = [
                    'status' => 'due_soon',
                    'label' => 'Follow_up_due_soon',
                    'badge_class' => 'bg-warning-subtle text-warning-emphasis border border-warning',
                ];
            }
        }

        return $meta;
    }

    /**
     * @param  Collection<int, LeadFollowup>  $followups
     * @return array<int, array{due_at: ?Carbon, on_time: ?bool, delay_minutes: ?int, delay_label: ?string, early_minutes: ?int, early_label: ?string}>
     */
    public function buildFollowupDelayMeta(Lead $lead, Collection $followups): array
    {
        if ($followups->isEmpty()) {
            return [];
        }

        $receivedAt = $lead->date_time_of_lead_received instanceof Carbon
            ? $lead->date_time_of_lead_received
            : ($lead->date_time_of_lead_received ? Carbon::parse($lead->date_time_of_lead_received) : null);

        $previousDue = $receivedAt ? $this->defaultNextFollowupAt($receivedAt) : null;
        $meta = [];

        foreach ($followups->sortBy(function (LeadFollowup $followup) {
            $at = $followup->followup_at ?? $followup->created_at;

            return $at instanceof Carbon ? $at->getTimestamp() : ($at ? Carbon::parse($at)->getTimestamp() : 0);
        }) as $followup) {
            $takenAt = $followup->followup_at instanceof Carbon
                ? $followup->followup_at
                : ($followup->followup_at ? Carbon::parse($followup->followup_at) : null);

            // A reschedule has no taken time. Compare the moment it was moved
            // with the due time so a missed slot still shows as missed.
            if (! $takenAt && $followup->isRescheduled() && $followup->created_at) {
                $takenAt = $followup->created_at instanceof Carbon
                    ? $followup->created_at
                    : Carbon::parse($followup->created_at);
            }

            $storedDue = $followup->due_followup_at ?? null;
            if ($storedDue && ! $storedDue instanceof Carbon) {
                $storedDue = Carbon::parse($storedDue);
            }
            $dueAt = $storedDue ?? $previousDue;

            $onTime = null;
            $delayMinutes = null;
            $delayLabel = null;
            $earlyMinutes = null;
            $earlyLabel = null;

            if ($dueAt && $takenAt) {
                if ($takenAt->lte($dueAt)) {
                    $onTime = true;
                    $delayMinutes = 0;
                    $earlyMinutes = (int) round(abs($dueAt->diffInMinutes($takenAt)));
                    if ($earlyMinutes >= 1) {
                        $earlyLabel = $this->formatDelayDuration($earlyMinutes);
                    } else {
                        $earlyMinutes = null;
                    }
                } else {
                    $onTime = false;
                    $delayMinutes = (int) round(abs($dueAt->diffInMinutes($takenAt)));
                    $delayLabel = $this->formatDelayDuration($delayMinutes);
                }
            }

            $meta[(int) $followup->id] = [
                'due_at' => $dueAt,
                'on_time' => $onTime,
                'delay_minutes' => $delayMinutes,
                'delay_label' => $delayLabel,
                'early_minutes' => $earlyMinutes,
                'early_label' => $earlyLabel,
            ];

            $previousDue = $followup->next_followup_at instanceof Carbon
                ? $followup->next_followup_at
                : ($followup->next_followup_at ? Carbon::parse($followup->next_followup_at) : null);
        }

        return $meta;
    }

    public function formatDelayDuration(int $totalMinutes): string
    {
        $days = intdiv($totalMinutes, 1440);
        $hours = intdiv($totalMinutes % 1440, 60);

        if ($days > 0 && $hours > 0) {
            return $days.' '.translate('days').' '.$hours.' '.translate('hours');
        }
        if ($days > 0) {
            return $days.' '.translate('days');
        }
        if ($hours > 0) {
            return $hours.' '.translate('hours');
        }

        return translate('less_than_an_hour');
    }
}
