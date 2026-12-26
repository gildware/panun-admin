<?php

namespace Modules\BookingModule\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;

class BookingFollowupService
{
    public const SUPERSEDED_NOTE = 'Superseded by newer follow-up';

    public const BOOKING_CLOSED_NOTE = 'Booking closed — follow-up cancelled';

    public const CUSTOMER_NON_RESPONSIVE_NOTE = 'Booking marked non-responsive';

    /** Show “Follow-up due” when scheduled time is within this many hours (and still in the future). */
    public const FOLLOWUP_DUE_HOURS = 2;

    /** List “Follow-up due soon” badge for scheduled times within this window (beyond due hours). */
    public const FOLLOWUP_DUE_SOON_HOURS = 24;

    /** Service is within this many hours of booking → follow-up on service day morning. */
    public const AUTO_FOLLOWUP_SHORT_NOTICE_HOURS = 48;

    /** Follow-up time on the service day for short-notice bookings (< 48h). */
    public const AUTO_FOLLOWUP_SERVICE_DAY_HOUR = 11;

    /** Follow-up time on the day before service for bookings scheduled 48h+ out. */
    public const AUTO_FOLLOWUP_DAY_BEFORE_HOUR = 10;

    /** Extra time given when a booking first moves from unassigned to a human. */
    public const FIRST_HUMAN_ASSIGN_GRACE_HOURS = 1;

    /** Staff-create suggestion must be at least this far in the future (avoids instant “missed”). */
    public const STAFF_SUGGEST_MIN_FUTURE_MINUTES = 15;

    /** When the default due is already past, prefer this many minutes before service. */
    public const STAFF_SUGGEST_BEFORE_SERVICE_MINUTES = 15;

    /**
     * Default follow-up datetime when a booking is first created.
     *
     * - Same calendar day as service: 1 hour before service
     * - Service within 48 hours: morning of service day (11:00)
     * - Service 48+ hours out: prior day at 10:00
     *
     * Never schedules after service minus one hour, and never before booking time.
     */
    public function defaultFollowupAtForNewBooking(Carbon $scheduledAt, Carbon $bookedAt): Carbon
    {
        if ($scheduledAt->isSameDay($bookedAt)) {
            $followUpAt = $scheduledAt->copy()->subHour();
        } elseif ($bookedAt->diffInHours($scheduledAt) < self::AUTO_FOLLOWUP_SHORT_NOTICE_HOURS) {
            $followUpAt = $scheduledAt->copy()->startOfDay()->setTime(
                self::AUTO_FOLLOWUP_SERVICE_DAY_HOUR,
                0,
                0
            );
        } else {
            $followUpAt = $scheduledAt->copy()->subDay()->startOfDay()->setTime(
                self::AUTO_FOLLOWUP_DAY_BEFORE_HOUR,
                0,
                0
            );
        }

        $latestAllowed = $scheduledAt->copy()->subHour();
        if ($followUpAt->gt($latestAllowed)) {
            $followUpAt = $latestAllowed;
        }

        if ($followUpAt->lt($bookedAt)) {
            $followUpAt = $bookedAt->copy();
        }

        return $followUpAt;
    }

    /**
     * Suggested follow-up for staff booking create. Staff must confirm or change it.
     * Never suggests a time that would already be missed (or due in under 15 minutes).
     */
    public function suggestedFollowupAtForStaffCreate(Carbon $scheduledAt, Carbon $now): Carbon
    {
        $suggested = $this->defaultFollowupAtForNewBooking($scheduledAt, $now);
        $minFuture = $now->copy()->addMinutes(self::STAFF_SUGGEST_MIN_FUTURE_MINUTES);
        if ($suggested->gte($minFuture)) {
            return $suggested;
        }

        $beforeService = $scheduledAt->copy()->subMinutes(self::STAFF_SUGGEST_BEFORE_SERVICE_MINUTES);
        if ($beforeService->gte($minFuture)) {
            return $beforeService;
        }

        return $minFuture;
    }

    public function scheduleStaffChosenFollowups(
        Booking $booking,
        Carbon|string $customerAt,
        Carbon|string $providerAt,
        ?string $createdBy = null
    ): void {
        $reason = translate('Reminder_before_service');
        $this->schedule($booking, $customerAt, 'customer', $reason, $createdBy);
        $this->schedule($booking, $providerAt, 'provider', $reason, $createdBy);
    }

    /**
     * Due time after a booking first moves from unassigned to a human.
     * Returns null when the existing due should be kept.
     */
    public function firstHumanAssignGraceDueAt(
        mixed $previousAssigneeId,
        mixed $newAssigneeId,
        Carbon $currentDue,
        ?Carbon $assignedAt = null
    ): ?Carbon {
        if (! $this->bookingAssigneeIsHuman($newAssigneeId) || $this->bookingAssigneeIsHuman($previousAssigneeId)) {
            return null;
        }

        $now = $assignedAt ?? Carbon::now();
        $graceUntil = $now->copy()->addHours(self::FIRST_HUMAN_ASSIGN_GRACE_HOURS);
        if ($currentDue->gt($graceUntil)) {
            return null;
        }

        return $graceUntil;
    }

    /**
     * Push scheduled booking follow-ups when a human first takes an unassigned booking
     * and the due time is already past or within the grace window.
     */
    public function applyFirstHumanAssignFollowupGrace(
        Booking $booking,
        mixed $previousAssigneeId,
        mixed $newAssigneeId,
        ?Carbon $assignedAt = null
    ): int {
        if (! $booking->id || $booking->isCustomerNonResponsive()) {
            return 0;
        }

        $rows = BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('status', 'scheduled')
            ->get();

        $changed = 0;
        foreach ($rows as $row) {
            $due = $row->date instanceof Carbon ? $row->date : Carbon::parse($row->date);
            $newDue = $this->firstHumanAssignGraceDueAt(
                $previousAssigneeId,
                $newAssigneeId,
                $due,
                $assignedAt
            );
            if (! $newDue) {
                continue;
            }

            $row->date = $newDue;
            $row->save();
            $changed++;
        }

        return $changed;
    }

    private function bookingAssigneeIsHuman(mixed $assigneeId): bool
    {
        $value = $assigneeId !== null ? trim((string) $assigneeId) : '';

        return $value !== '' && strcasecmp($value, 'AI') !== 0;
    }

    /**
     * Cancel open scheduled follow-ups for one party on a booking.
     */
    public function cancelScheduledForParty(
        Booking $booking,
        string $for,
        string $reason = self::SUPERSEDED_NOTE
    ): int {
        $rows = BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('for', $for)
            ->where('status', 'scheduled')
            ->get();

        foreach ($rows as $row) {
            $this->markCancelled($row, $reason);
        }

        return $rows->count();
    }

    /**
     * Cancel all open scheduled follow-ups on a booking (e.g. completed / canceled).
     */
    public function cancelAllScheduled(
        Booking $booking,
        string $reason = self::BOOKING_CLOSED_NOTE
    ): int {
        $rows = BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('status', 'scheduled')
            ->get();

        foreach ($rows as $row) {
            $this->markCancelled($row, $reason);
        }

        return $rows->count();
    }

    /**
     * Close booking follow-ups without changing the booking status.
     */
    public function markCustomerNonResponsive(Booking $booking, ?string $remarks, ?string $by = null): void
    {
        if (! $booking->isOpenBookingStatus() || $booking->isCustomerNonResponsive()) {
            return;
        }

        $remarks = trim((string) $remarks);
        $booking->customer_non_responsive_at = Carbon::now();
        $booking->customer_non_responsive_by = $by;
        $booking->customer_non_responsive_remarks = $remarks !== '' ? $remarks : null;
        $booking->save();

        $this->cancelAllScheduled($booking, self::CUSTOMER_NON_RESPONSIVE_NOTE);
    }

    /**
     * Put follow-ups back on an open booking after a non-responsive close.
     */
    public function reopenCustomerNonResponsive(Booking $booking, ?string $createdBy = null): void
    {
        if (! $booking->isCustomerNonResponsive() || ! $booking->isOpenBookingStatus()) {
            return;
        }

        $booking->customer_non_responsive_at = null;
        $booking->customer_non_responsive_by = null;
        $booking->customer_non_responsive_remarks = null;
        $booking->save();

        $now = Carbon::now();
        $followUpAt = $booking->service_schedule
            ? $this->suggestedFollowupAtForStaffCreate(Carbon::parse($booking->service_schedule), $now)
            : $now->copy()->addDay()->setTime(10, 0, 0);

        $reason = translate('Reopened_after_customer_non_responsive');
        $this->schedule($booking, $followUpAt, 'customer', $reason, $createdBy);
        $this->schedule($booking, $followUpAt, 'provider', $reason, $createdBy);
    }

    public function schedule(
        Booking $booking,
        Carbon|string $date,
        string $for = 'customer',
        ?string $reason = null,
        ?string $createdBy = null,
        ?string $urgency = null
    ): BookingFollowup {
        if ($booking->isCustomerNonResponsive()) {
            throw new \InvalidArgumentException('Non-responsive bookings cannot have follow-ups.');
        }

        $this->cancelScheduledForParty($booking, $for);

        return BookingFollowup::create([
            'booking_id' => $booking->id,
            'date' => Carbon::parse($date)->format('Y-m-d H:i:s'),
            'reason' => $reason,
            'for' => $for,
            'status' => 'scheduled',
            'urgency' => $urgency ?? BookingFollowup::URGENCY_MEDIUM,
            'created_by' => $createdBy ?? auth()->id(),
        ]);
    }

    /**
     * Enforce at most one open scheduled follow-up per party (customer / provider).
     * Keeps the earliest due date and cancels newer duplicates.
     */
    public function dedupeScheduledForParty(Booking $booking, string $for): ?BookingFollowup
    {
        $rows = BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('for', $for)
            ->where('status', 'scheduled')
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $keep = $rows->first();
        foreach ($rows->skip(1) as $row) {
            $this->markCancelled($row, self::SUPERSEDED_NOTE);
        }

        return $keep;
    }

    public function dedupeAllScheduledParties(Booking $booking): void
    {
        foreach (['customer', 'provider'] as $for) {
            $this->dedupeScheduledForParty($booking, $for);
        }

        if ($booking->relationLoaded('followups')) {
            $booking->load('followups');
        }
    }

    private function markCancelled(BookingFollowup $row, string $reason): void
    {
        $remarks = trim((string) ($row->remarks ?? ''));

        $row->update([
            'status' => 'cancelled',
            'remarks' => $remarks === '' ? $reason : $remarks.' | '.$reason,
        ]);
    }

    /**
     * Scheduled follow-up datetime has passed (missed / overdue), including earlier today.
     */
    public function pendingFollowupIsOverdue(Carbon $followupDate): bool
    {
        return $followupDate->isPast();
    }

    /**
     * Follow-up is still in the future but due within the next N hours (default 2).
     */
    public function pendingFollowupIsDue(Carbon $followupDate, ?int $hours = null): bool
    {
        if ($followupDate->isPast()) {
            return false;
        }

        $hours = $hours ?? self::FOLLOWUP_DUE_HOURS;

        return $followupDate->lte(Carbon::now()->addHours(max(1, $hours)));
    }

    /**
     * Missed or due within the action window — used for badges, alerts, and detail chips.
     */
    public function followupNeedsAttention(?BookingFollowup $followup, bool $bookingOpen): bool
    {
        $status = $this->followupDisplayStatus($followup, $bookingOpen);

        return in_array($status, ['missed', 'due'], true);
    }

    /**
     * @return 'missed'|'due'|'due_soon'|null
     */
    public function followupDisplayStatus(?BookingFollowup $followup, bool $bookingOpen): ?string
    {
        if (! $followup || ! $bookingOpen || $followup->status !== 'scheduled' || ! $followup->date) {
            return null;
        }

        $date = $followup->date instanceof Carbon
            ? $followup->date
            : Carbon::parse($followup->date);

        if ($this->pendingFollowupIsOverdue($date)) {
            return 'missed';
        }

        if ($this->pendingFollowupIsDue($date)) {
            return 'due';
        }

        if ($date->lte(Carbon::now()->addHours(self::FOLLOWUP_DUE_SOON_HOURS))) {
            return 'due_soon';
        }

        return null;
    }

    /**
     * @return array{status: string, label: string, badge_class: string, date_class: string, cell_class: string}|null
     */
    private function followupDisplayMetaFromStatus(?string $status): ?array
    {
        return match ($status) {
            'missed' => [
                'status' => 'missed',
                'label' => 'Missed_Follow_up',
                'badge_class' => 'bg-danger',
                'date_class' => 'text-danger fw-semibold',
                'cell_class' => 'booking-followup-cell--missed',
            ],
            'due' => [
                'status' => 'due',
                'label' => 'Follow_up_due',
                'badge_class' => 'bg-warning text-dark',
                'date_class' => 'text-warning fw-semibold',
                'cell_class' => 'booking-followup-cell--upcoming',
            ],
            'due_soon' => [
                'status' => 'due_soon',
                'label' => 'Follow_up_due_soon',
                'badge_class' => 'bg-warning-subtle text-warning-emphasis border border-warning',
                'date_class' => 'text-warning fw-semibold',
                'cell_class' => 'booking-followup-cell--upcoming',
            ],
            default => null,
        };
    }

    /**
     * Whether a scheduled follow-up is due today or earlier on an open booking.
     */
    public function scheduledFollowupIsPending(BookingFollowup $followup, bool $bookingOpen): bool
    {
        if (! $bookingOpen || $followup->status !== 'scheduled' || ! $followup->date) {
            return false;
        }

        $date = $followup->date instanceof Carbon
            ? $followup->date
            : Carbon::parse($followup->date);

        return $date->toDateString() <= Carbon::today()->toDateString();
    }

    /**
     * Next scheduled follow-up per party (earliest by date).
     *
     * @param  bool  $persistDedupe  When true, cancel duplicate scheduled rows in the DB.
     *                               Keep false on list/read paths to avoid write locks and list slowness.
     * @return array{customer: ?BookingFollowup, provider: ?BookingFollowup}
     */
    public function nextScheduledFollowups(Booking $booking, bool $persistDedupe = false): array
    {
        if ($booking->isCustomerNonResponsive()) {
            return [
                'customer' => null,
                'provider' => null,
            ];
        }

        if ($persistDedupe) {
            $this->dedupeAllScheduledParties($booking);
        }

        $scheduled = ($booking->relationLoaded('followups')
            ? $booking->followups
            : BookingFollowup::query()
                ->where('booking_id', $booking->id)
                ->where('status', 'scheduled')
                ->orderBy('date')
                ->orderBy('id')
                ->get())
            ->where('status', 'scheduled')
            ->sortBy([
                ['date', 'asc'],
                ['id', 'asc'],
            ]);

        return [
            'customer' => $scheduled->where('for', 'customer')->first(),
            'provider' => $scheduled->where('for', 'provider')->first(),
        ];
    }

    /**
     * List-cell styling for scheduled follow-ups (missed = danger, upcoming = warning).
     *
     * @return array{status: string, label: string, badge_class: string, date_class: string, cell_class: string}|null
     */
    public function buildFollowupListCellMeta(?BookingFollowup $followup, bool $bookingOpen): ?array
    {
        return $this->followupDisplayMetaFromStatus(
            $this->followupDisplayStatus($followup, $bookingOpen)
        );
    }

    /**
     * Follow-up badges for one scheduled row (missed, due within 2h, due soon within 24h).
     *
     * @return array{status: string, label: string, badge_class: string}|null
     */
    public function buildFollowupBadgeMeta(
        ?BookingFollowup $followup,
        bool $bookingOpen,
        ?int $dueHours = null,
        ?int $dueSoonHours = null
    ): ?array {
        $cellMeta = $this->buildFollowupListCellMeta($followup, $bookingOpen);
        if ($cellMeta === null) {
            return null;
        }

        return [
            'status' => $cellMeta['status'],
            'label' => $cellMeta['label'],
            'badge_class' => $cellMeta['badge_class'],
        ];
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, array{customer?: array{status: string, label: string, badge_class: string}, provider?: array{status: string, label: string, badge_class: string}}>
     */
    public function buildBookingFollowupListMeta(Collection $bookings, int $dueSoonHours = 24): array
    {
        $meta = [];

        foreach ($bookings as $booking) {
            $open = $booking->requiresMandatoryNextFollowup();
            // Read-only: never cancel duplicates while rendering the list.
            $next = $this->nextScheduledFollowups($booking, false);
            $bookingMeta = [];

            foreach (['customer', 'provider'] as $party) {
                if ($booking->isCustomerNonResponsive()) {
                    $bookingMeta[$party] = [
                        'status' => 'non_responsive',
                        'label' => 'Non_Responsive',
                        'badge_class' => 'bg-secondary',
                        'date_class' => 'text-secondary',
                        'cell_class' => '',
                    ];
                    continue;
                }

                $cellMeta = $this->buildFollowupListCellMeta($next[$party], $open);
                if ($cellMeta) {
                    $bookingMeta[$party] = $cellMeta;
                }
            }

            if ($bookingMeta !== []) {
                $meta[(int) $booking->id] = $bookingMeta;
            }
        }

        return $meta;
    }

    /**
     * @return array{
     *     customer: array{followup: ?BookingFollowup, has_pending: bool, is_overdue: bool, badge: ?array},
     *     provider: array{followup: ?BookingFollowup, has_pending: bool, is_overdue: bool, badge: ?array},
     *     has_any_pending: bool,
     *     has_any_overdue: bool
     * }
     */
    public function buildBookingFollowupDetailMeta(
        Booking $booking,
        ?BookingFollowup $nextCustomer = null,
        ?BookingFollowup $nextProvider = null
    ): array {
        $open = $booking->requiresMandatoryNextFollowup();
        $followupsClosed = $booking->isCustomerNonResponsive();

        if ($nextCustomer === null || $nextProvider === null) {
            $next = $this->nextScheduledFollowups($booking);
            $nextCustomer = $nextCustomer ?? $next['customer'];
            $nextProvider = $nextProvider ?? $next['provider'];
        }

        if ($followupsClosed) {
            $nextCustomer = null;
            $nextProvider = null;
        }

        $partyMeta = function (?BookingFollowup $followup) use ($open): array {
            $displayStatus = $this->followupDisplayStatus($followup, $open);

            return [
                'followup' => $followup,
                'has_pending' => in_array($displayStatus, ['missed', 'due'], true),
                'is_overdue' => $displayStatus === 'missed',
                'is_due' => $displayStatus === 'due',
                'badge' => $this->buildFollowupBadgeMeta($followup, $open),
            ];
        };

        $customer = $partyMeta($nextCustomer);
        $provider = $partyMeta($nextProvider);

        return [
            'customer' => $customer,
            'provider' => $provider,
            'has_any_pending' => $customer['has_pending'] || $provider['has_pending'],
            'has_any_overdue' => $customer['is_overdue'] || $provider['is_overdue'],
        ];
    }

    /**
     * @param  Collection<int, BookingFollowup>  $followups
     * @return array<int, array{due_at: ?Carbon, acted_at: ?Carbon, on_time: ?bool, was_missed: bool, delay_minutes: ?int, delay_label: ?string, early_minutes: ?int, early_label: ?string}>
     */
    public function buildFollowupDelayMeta(Collection $followups): array
    {
        if ($followups->isEmpty()) {
            return [];
        }

        $meta = [];

        foreach ($followups
            ->filter(fn (BookingFollowup $followup) => in_array($followup->status, ['completed', 'rescheduled'], true))
            ->sortBy(fn (BookingFollowup $followup) => $followup->followup_at ?? $followup->rescheduled_at ?? $followup->updated_at ?? $followup->created_at) as $followup) {
            $takenAt = $followup->followup_at instanceof Carbon
                ? $followup->followup_at
                : ($followup->followup_at ? Carbon::parse($followup->followup_at) : null);

            // Prefer the dedicated reschedule timestamp; fall back to updated_at for older rows.
            if (! $takenAt && $followup->isRescheduled()) {
                $rescheduledAt = $followup->rescheduled_at ?? $followup->updated_at;
                $takenAt = $rescheduledAt instanceof Carbon
                    ? $rescheduledAt
                    : ($rescheduledAt ? Carbon::parse($rescheduledAt) : null);
            }

            $dueAt = $followup->due_followup_at ?? $followup->date;
            if ($dueAt && ! $dueAt instanceof Carbon) {
                $dueAt = Carbon::parse($dueAt);
            }

            $onTime = null;
            $delayMinutes = null;
            $delayLabel = null;
            $earlyMinutes = null;
            $earlyLabel = null;
            $wasMissed = false;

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
                    $wasMissed = true;
                    $delayMinutes = (int) round(abs($dueAt->diffInMinutes($takenAt)));
                    $delayLabel = $this->formatDelayDuration($delayMinutes);
                }
            }

            $meta[(int) $followup->id] = [
                'due_at' => $dueAt,
                'acted_at' => $takenAt,
                'on_time' => $onTime,
                'was_missed' => $wasMissed,
                'delay_minutes' => $delayMinutes,
                'delay_label' => $delayLabel,
                'early_minutes' => $earlyMinutes,
                'early_label' => $earlyLabel,
            ];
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
