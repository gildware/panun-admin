<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;

class WrapupFollowupCloseService
{
    public function snapshotColumnReady(): bool
    {
        return Schema::hasTable('superfone_calls')
            && Schema::hasColumn('superfone_calls', 'wrapup_followup_snapshot');
    }

    public function wrapupMarksFollowupTaken(SuperfoneCall $call, ?string $callStatus = null): bool
    {
        $status = $callStatus ?: (string) ($call->wrapup_call_status ?? '');
        if ($status !== '' && CallWrapupService::isNonConnectedCallStatus($status)) {
            return false;
        }
        if ($status === CallWrapupService::CALL_STATUS_CONNECTED) {
            return true;
        }

        return strtolower(trim((string) $call->outcome)) === 'answered';
    }

    public function leadFollowupParty(Lead $lead): string
    {
        return in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true)
            ? LeadFollowup::CALLED_PARTY_PROVIDER
            : LeadFollowup::CALLED_PARTY_CUSTOMER;
    }

    public function callParty(SuperfoneCall $call): string
    {
        if ($call->provider_id || $call->called_party_type === LeadFollowup::CALLED_PARTY_PROVIDER) {
            return LeadFollowup::CALLED_PARTY_PROVIDER;
        }

        return LeadFollowup::CALLED_PARTY_CUSTOMER;
    }

    public function callMatchesLeadParty(SuperfoneCall $call, Lead $lead): bool
    {
        return $this->callParty($call) === $this->leadFollowupParty($lead);
    }

    public function callCanCloseLeadFollowup(SuperfoneCall $call, ?string $callStatus = null): bool
    {
        $call->loadMissing('lead');

        return $call->lead
            && $this->wrapupMarksFollowupTaken($call, $callStatus)
            && $this->callMatchesLeadParty($call, $call->lead);
    }

    public function callCanCloseBookingFollowup(SuperfoneCall $call, ?string $callStatus = null): bool
    {
        $call->loadMissing('booking');
        if (! $call->booking || ! $this->wrapupMarksFollowupTaken($call, $callStatus)) {
            return false;
        }

        $party = app(CallWrapupService::class)->bookingFollowupParty($call);

        return $this->callParty($call) === $party;
    }

    public function leadHasDueFollowup(Lead $lead): bool
    {
        if ($lead->next_followup_at === null) {
            return false;
        }

        $due = $lead->next_followup_at instanceof Carbon
            ? $lead->next_followup_at
            : Carbon::parse($lead->next_followup_at);

        return $due->lte(now());
    }

    public function bookingHasDueFollowup(Booking $booking, string $party): bool
    {
        $pending = $this->scheduledBookingFollowup($booking, $party);
        if (! $pending || ! $pending->date) {
            return false;
        }

        $due = $pending->date instanceof Carbon ? $pending->date : Carbon::parse($pending->date);

        return $due->lte(now());
    }

    public function leadWrapupNeedsNextFollowup(SuperfoneCall $call, ?string $callStatus = null): bool
    {
        $call->loadMissing('lead');
        $lead = $call->lead;
        if (! $lead || ! app(LeadOpenStatusService::class)->isLeadOpen($lead)) {
            return false;
        }
        if (app(CallWrapupService::class)->leadHasValidFutureFollowup($lead)) {
            return false;
        }
        if ($this->leadHasDueFollowup($lead) && ! $this->callCanCloseLeadFollowup($call, $callStatus)) {
            return false;
        }

        return true;
    }

    public function bookingWrapupNeedsNextFollowup(SuperfoneCall $call, ?string $callStatus = null): bool
    {
        $call->loadMissing('booking');
        $booking = $call->booking;
        if (! $booking || ! $booking->requiresMandatoryNextFollowup()) {
            return false;
        }

        $party = app(CallWrapupService::class)->bookingFollowupParty($call);
        if (app(CallWrapupService::class)->bookingHasValidFutureFollowup($booking, $party)) {
            return false;
        }
        if ($this->bookingHasDueFollowup($booking, $party) && ! $this->callCanCloseBookingFollowup($call, $callStatus)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function applyOnWrapup(SuperfoneCall $call, array $input, bool $noNewLeadFollowup, bool $noNewBookingFollowup, ?string $callStatus = null): void
    {
        $snapshot = $this->captureSnapshot($call);
        $this->markLeadFollowupTaken($call, $callStatus);
        $this->applyLeadNextFollowup($call, $input, $noNewLeadFollowup, $callStatus);
        $closedBookingId = $this->markBookingFollowupTaken($call, $callStatus);
        $createdBookingId = $this->applyBookingNextFollowup($call, $input, $noNewBookingFollowup, $callStatus);

        $snapshot['lead_closed'] = $this->callCanCloseLeadFollowup($call, $callStatus)
            && ! empty($snapshot['lead_previous_next_followup_at']);
        $snapshot['booking_closed_followup_id'] = $closedBookingId;
        $snapshot['booking_created_followup_id'] = $createdBookingId;
        $call->refresh()->loadMissing('lead');
        if ($call->lead) {
            $snapshot['lead_saved_next_followup_at'] = $this->stamp($call->lead->next_followup_at);
            $snapshot['lead_saved_next_followup_reason'] = $call->lead->next_followup_reason;
        }
        $this->storeSnapshot($call, $snapshot);
    }

    public function releaseFromCurrentLink(SuperfoneCall $call, bool $reopenWrapup = true): void
    {
        $this->restoreSnapshot($call);
        $this->deleteCallFollowupLogs($call);

        $call->lead_followup_id = null;
        $call->booking_followup_id = null;
        if ($this->snapshotColumnReady()) {
            $call->wrapup_followup_snapshot = null;
        }

        if ($reopenWrapup && $call->wrapup_required_at && $call->wrapup_completed_at && blank($call->wrapup_skip_reason)) {
            $call->wrapup_completed_at = null;
            $call->wrapup_completed_by = null;
        }

        $call->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function captureSnapshot(SuperfoneCall $call): array
    {
        $call->loadMissing(['lead', 'booking']);
        $snapshot = [
            'lead_id' => $call->lead_id ? (int) $call->lead_id : null,
            'lead_previous_next_followup_at' => $call->lead ? $this->stamp($call->lead->next_followup_at) : null,
            'lead_previous_next_followup_reason' => $call->lead?->next_followup_reason,
            'booking_id' => $call->booking_id ? (string) $call->booking_id : null,
            'booking_party' => $call->booking ? app(CallWrapupService::class)->bookingFollowupParty($call) : null,
        ];

        if ($call->booking && $snapshot['booking_party']) {
            $pending = $this->scheduledBookingFollowup($call->booking, (string) $snapshot['booking_party']);
            $snapshot['booking_pending_followup_id'] = $pending?->id;
            $snapshot['booking_pending_date'] = $pending ? $this->stamp($pending->date) : null;
            $snapshot['booking_pending_reason'] = $pending?->reason;
        }

        return $snapshot;
    }

    private function markLeadFollowupTaken(SuperfoneCall $call, ?string $callStatus): void
    {
        $call->loadMissing('lead');
        $lead = $call->lead;
        if (! $lead || ! $this->callCanCloseLeadFollowup($call, $callStatus) || ! $this->leadHasDueFollowup($lead)) {
            return;
        }

        $dueAt = $lead->next_followup_at;
        $takenAt = $call->ended_at ?? $call->started_at ?? now();
        if ($call->lead_followup_id) {
            $followup = LeadFollowup::query()->find($call->lead_followup_id);
            if ($followup) {
                if (Schema::hasColumn('lead_followups', 'due_followup_at')) {
                    $followup->due_followup_at = $dueAt;
                }
                if (Schema::hasColumn('lead_followups', 'followup_status')) {
                    $followup->followup_status = LeadFollowup::STATUS_TAKEN;
                }
                if (Schema::hasColumn('lead_followups', 'contact_channel')) {
                    $followup->contact_channel = LeadFollowup::CHANNEL_CALL;
                }
                $followup->save();
            }
        }

        if (Schema::hasTable('lead_change_logs')) {
            app(LeadChangeLogService::class)->recordFollowupMissedIfPast((int) $lead->id, $dueAt, $takenAt, $call->employee_user_id);
            app(LeadChangeLogService::class)->recordFollowupTaken(
                (int) $lead->id,
                $dueAt,
                $takenAt,
                $call->wrapup_remarks,
                $call->employee_user_id
            );
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function applyLeadNextFollowup(SuperfoneCall $call, array $input, bool $noNewFollowup, ?string $callStatus): void
    {
        $call->loadMissing('lead');
        $lead = $call->lead;
        if (! $lead || ! app(LeadOpenStatusService::class)->isLeadOpen($lead)) {
            return;
        }

        $needsNext = $this->leadWrapupNeedsNextFollowup($call, $callStatus);
        if ($noNewFollowup) {
            if ($needsNext) {
                throw new \InvalidArgumentException(translate('Open_lead_close_before_skipping_followup'));
            }

            return;
        }

        if (! $needsNext) {
            return;
        }

        $submittedFollowupAt = trim((string) ($input['next_followup_at'] ?? ''));
        $followupReason = trim((string) ($input['next_followup_reason'] ?? ''));
        if ($submittedFollowupAt === '') {
            throw new \InvalidArgumentException(translate('Set_the_next_follow_up'));
        }

        app(CallWrapupService::class)->saveNextFollowupFromWrapup($lead, $submittedFollowupAt, $followupReason);
    }

    private function markBookingFollowupTaken(SuperfoneCall $call, ?string $callStatus): ?int
    {
        $call->loadMissing('booking');
        $booking = $call->booking;
        if (! $booking || ! $this->callCanCloseBookingFollowup($call, $callStatus)) {
            return null;
        }

        $party = app(CallWrapupService::class)->bookingFollowupParty($call);
        $pending = $this->scheduledBookingFollowup($booking, $party);
        if (! $pending || ! $pending->date) {
            return null;
        }

        $due = $pending->date instanceof Carbon ? $pending->date : Carbon::parse($pending->date);
        if ($due->gt(now())) {
            return null;
        }

        $pending->status = 'completed';
        $pending->followup_at = now();
        $pending->due_followup_at = $pending->date;
        $pending->contact_channel = BookingFollowup::CHANNEL_CALL;
        $pending->called_party_type = $party === 'provider'
            ? BookingFollowup::CALLED_PARTY_PROVIDER
            : BookingFollowup::CALLED_PARTY_CUSTOMER;
        $pending->called_number = $call->customer_phone;
        $pending->called_provider_id = $call->provider_id;
        if (Schema::hasColumn('booking_followups', 'call_status')) {
            $pending->call_status = $callStatus ?: CallWrapupService::CALL_STATUS_CONNECTED;
        }
        if (Schema::hasColumn('booking_followups', 'call_duration_seconds') && $call->duration_seconds !== null) {
            $pending->call_duration_seconds = $call->duration_seconds;
        }
        if (trim((string) $pending->remarks) === '' && filled($call->wrapup_remarks)) {
            $pending->remarks = $call->wrapup_remarks;
        }
        $pending->save();

        return (int) $pending->id;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function applyBookingNextFollowup(SuperfoneCall $call, array $input, bool $noNewFollowup, ?string $callStatus): ?int
    {
        $call->loadMissing(['lead', 'booking']);
        $booking = $call->booking;
        if (! $booking) {
            return null;
        }

        $booking->refresh();
        if (! $booking->requiresMandatoryNextFollowup()) {
            return null;
        }

        $party = app(CallWrapupService::class)->bookingFollowupParty($call);
        $needsNext = $this->bookingWrapupNeedsNextFollowup($call, $callStatus);
        $hasFuture = app(CallWrapupService::class)->bookingHasValidFutureFollowup($booking, $party);
        if ($noNewFollowup) {
            if ($needsNext) {
                throw new \InvalidArgumentException(translate('Open_booking_close_before_skipping_followup'));
            }

            return null;
        }

        if (! $needsNext) {
            return null;
        }

        $submittedFollowupAt = trim((string) ($input['booking_next_followup_at'] ?? $input['next_followup_at'] ?? ''));
        $followupReason = trim((string) ($input['booking_next_followup_reason'] ?? $input['next_followup_reason'] ?? ''));
        if ($call->lead && app(LeadOpenStatusService::class)->isLeadOpen($call->lead)) {
            $submittedFollowupAt = trim((string) ($input['booking_next_followup_at'] ?? ''));
            $followupReason = trim((string) ($input['booking_next_followup_reason'] ?? ''));
        }

        if ($submittedFollowupAt === '' && $hasFuture) {
            return null;
        }
        if ($submittedFollowupAt === '') {
            throw new \InvalidArgumentException(translate('Set_the_next_follow_up'));
        }
        if ($followupReason === '') {
            throw new \InvalidArgumentException(translate('Next_follow_up_reason_is_required'));
        }

        $at = Carbon::parse($submittedFollowupAt, 'Asia/Kolkata');
        if ($at->lte(now('Asia/Kolkata'))) {
            throw new \InvalidArgumentException(translate('Reschedule_date_must_be_in_the_future'));
        }

        $created = app(\Modules\BookingModule\Services\BookingFollowupService::class)->schedule(
            $booking,
            $at,
            $party,
            $followupReason,
            auth()->id() ? (string) auth()->id() : null,
            BookingFollowup::URGENCY_MEDIUM
        );

        return (int) $created->id;
    }

    private function restoreSnapshot(SuperfoneCall $call): void
    {
        if (! $this->snapshotColumnReady()) {
            return;
        }

        $snapshot = $call->wrapup_followup_snapshot;
        if (! is_array($snapshot) || $snapshot === []) {
            return;
        }

        $leadId = (int) ($snapshot['lead_id'] ?? 0);
        if ($leadId > 0) {
            $lead = Lead::query()->find($leadId);
            $savedAt = $snapshot['lead_saved_next_followup_at'] ?? null;
            $currentAt = $lead ? $this->stamp($lead->next_followup_at) : null;
            if ($lead && ($savedAt === null || $currentAt === $savedAt)) {
                $lead->next_followup_at = $snapshot['lead_previous_next_followup_at'] ?? null;
                $lead->next_followup_reason = $snapshot['lead_previous_next_followup_reason'] ?? null;
                $lead->save();
            }
        }

        $closedId = (int) ($snapshot['booking_closed_followup_id'] ?? 0);
        if ($closedId > 0) {
            $closed = BookingFollowup::query()->find($closedId);
            if ($closed && $closed->status === 'completed') {
                $closed->status = 'scheduled';
                $closed->followup_at = null;
                $closed->due_followup_at = null;
                if (! empty($snapshot['booking_pending_date'])) {
                    $closed->date = $snapshot['booking_pending_date'];
                }
                if (array_key_exists('booking_pending_reason', $snapshot)) {
                    $closed->reason = $snapshot['booking_pending_reason'];
                }
                $closed->save();
            }
        }

        $createdId = (int) ($snapshot['booking_created_followup_id'] ?? 0);
        if ($createdId > 0) {
            $created = BookingFollowup::query()->find($createdId);
            if ($created && $created->status === 'scheduled') {
                $created->status = 'cancelled';
                $created->save();
            }
        }
    }

    private function deleteCallFollowupLogs(SuperfoneCall $call): void
    {
        if ($call->lead_followup_id) {
            $followup = LeadFollowup::query()->find($call->lead_followup_id);
            if ($followup) {
                $leadId = (int) $followup->lead_id;
                $dueAt = $followup->due_followup_at;
                $takenAt = $followup->followup_at;
                $followup->delete();
                if (Schema::hasTable('lead_change_logs')) {
                    app(LeadChangeLogService::class)->removeFollowupTakenEvents($leadId, $dueAt, $takenAt);
                }
            }
        }

        if ($call->booking_followup_id) {
            $followup = BookingFollowup::query()->find($call->booking_followup_id);
            if ($followup && ($followup->reason === 'Superfone call' || $this->remarksAreManaged($followup->remarks) || filled($call->wrapup_remarks))) {
                $followup->delete();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function storeSnapshot(SuperfoneCall $call, array $snapshot): void
    {
        if (! $this->snapshotColumnReady()) {
            return;
        }

        $call->wrapup_followup_snapshot = $snapshot;
        $call->save();
    }

    private function scheduledBookingFollowup(Booking $booking, string $party): ?BookingFollowup
    {
        return BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('for', $party)
            ->where('status', 'scheduled')
            ->orderBy('date')
            ->first();
    }

    private function remarksAreManaged(?string $remarks): bool
    {
        return CallWrapupService::remarksAreAutoOnly($remarks);
    }

    private function stamp(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $at = $value instanceof Carbon ? $value : Carbon::parse($value);

        return $at->format('Y-m-d H:i:s');
    }
}
