<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Entities\SuperfoneCallChangeLog;
use Modules\LeadManagement\Entities\SuperfoneCallContact;
use Modules\UserManagement\Entities\User;

class SuperfoneCallChangeLogService
{
    public function tableReady(): bool
    {
        return Schema::hasTable('superfone_call_change_logs');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function record(
        int $callId,
        string $action,
        string $summary,
        array $details = [],
        ?string $changedBy = null,
    ): ?SuperfoneCallChangeLog {
        if ($callId <= 0 || ! $this->tableReady()) {
            return null;
        }

        $actor = $changedBy ?? (Auth::id() !== null ? (string) Auth::id() : null);
        $cleanDetails = array_filter(
            $details,
            static fn ($value) => $value !== null && $value !== '' && $value !== []
        );

        return SuperfoneCallChangeLog::query()->create([
            'superfone_call_id' => $callId,
            'action' => mb_substr($action, 0, 64),
            'summary' => mb_substr(trim($summary), 0, 500),
            'details' => $cleanDetails !== [] ? $cleanDetails : null,
            'changed_by' => $actor,
        ]);
    }

    public function linkLabel(?Lead $lead, ?Booking $booking): ?string
    {
        $parts = [];
        if ($lead) {
            $name = trim((string) ($lead->name ?: ''));
            $parts[] = 'Lead #'.$lead->id.($name !== '' ? ' ('.$name.')' : '');
        }
        if ($booking) {
            $parts[] = 'Booking '.($booking->readable_id ?: $booking->id);
        }

        return $parts !== [] ? implode(' + ', $parts) : null;
    }

    /**
     * Full chronological activity history (newest first) for a call, including
     * backfilled entries for pre-existing contact marks, wrap-up, revert, and deletion.
     *
     * @return Collection<int, array{
     *     action: string,
     *     action_label: string,
     *     badge_style: string,
     *     summary: string,
     *     actor: string,
     *     when: string,
     *     timestamp: int,
     *     details: array<string, mixed>,
     *     contact: ?SuperfoneCallContact,
     * }>
     */
    public function historyForCall(SuperfoneCall $call): Collection
    {
        $entries = collect();
        $loggedContactIds = [];
        $hasAction = [];

        $directContacts = SuperfoneCallContact::query()
            ->with('employee')
            ->where('superfone_call_id', $call->id)
            ->orderByDesc('contacted_at')
            ->orderByDesc('id')
            ->get()
            ->keyBy('id');

        if ($this->tableReady()) {
            $logs = SuperfoneCallChangeLog::query()
                ->with('changedByUser')
                ->where('superfone_call_id', $call->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            foreach ($logs as $log) {
                $details = is_array($log->details) ? $log->details : [];
                $hasAction[$log->action] = true;
                $contact = null;
                if (! empty($details['contact_id'])) {
                    $cid = (int) $details['contact_id'];
                    $loggedContactIds[$cid] = true;
                    $contact = $directContacts->get($cid);
                }

                $moment = $log->created_at
                    ? $log->created_at->copy()->timezone('Asia/Kolkata')
                    : null;

                $entries->push([
                    'action' => (string) $log->action,
                    'action_label' => $log->actionLabel(),
                    'badge_style' => $log->badgeStyle(),
                    'summary' => (string) $log->summary,
                    'actor' => $log->actorName(),
                    'when' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'timestamp' => $moment ? $moment->getTimestamp() : 0,
                    'details' => $details,
                    'contact' => $contact,
                ]);
            }
        }

        // Backfill pre-existing Mark Contacted records created before call change logs existed.
        foreach ($directContacts as $contact) {
            if (isset($loggedContactIds[(int) $contact->id])) {
                continue;
            }
            $moment = $this->parseIstTimestamp($contact->contacted_at ?: $contact->created_at);
            $logStub = new SuperfoneCallChangeLog(['action' => SuperfoneCallChangeLog::ACTION_CONTACTED]);

            $entries->push([
                'action' => SuperfoneCallChangeLog::ACTION_CONTACTED,
                'action_label' => $logStub->actionLabel(),
                'badge_style' => $logStub->badgeStyle(),
                'summary' => $contact->channelLabel(),
                'actor' => $contact->actorName() ?: translate('System'),
                'when' => $moment ? $moment->format('d M Y, h:i A') : '—',
                'timestamp' => $moment ? $moment->getTimestamp() : 0,
                'details' => array_filter([
                    'contact_id' => $contact->id,
                    'channel' => $contact->channel,
                    'remarks' => $contact->remarks,
                    'attachment' => $contact->attachment_original_name,
                ]),
                'contact' => $contact,
            ]);
        }

        // Backfill pre-existing wrap-up / not-relevant state if no log row exists yet.
        if ($call->wrapup_completed_at) {
            $status = $call->wrapupStatus();
            $action = $status === 'not_relevant'
                ? SuperfoneCallChangeLog::ACTION_MARKED_NOT_RELEVANT
                : SuperfoneCallChangeLog::ACTION_WRAPPED;
            if (empty($hasAction[$action])) {
                $logStub = new SuperfoneCallChangeLog(['action' => $action]);
                $moment = $call->wrapup_completed_at->copy()->timezone('Asia/Kolkata');
                $actor = $this->userDisplayName($call->wrapupCompletedByUser);
                $summary = $status === 'not_relevant'
                    ? translate('Not_relevant')
                    : ($this->linkLabel($call->lead, $call->booking)
                        ? translate('Wrapped').' · '.$this->linkLabel($call->lead, $call->booking)
                        : translate('Wrapped'));
                $details = $status === 'not_relevant'
                    ? array_filter(['reason' => $call->wrapup_skip_reason])
                    : array_filter([
                        'remarks' => $call->wrapup_remarks,
                        'whatsapp_status' => $call->wrapup_whatsapp_status !== 'not_applicable' ? $call->wrapup_whatsapp_status : null,
                    ]);

                $entries->push([
                    'action' => $action,
                    'action_label' => $logStub->actionLabel(),
                    'badge_style' => $logStub->badgeStyle(),
                    'summary' => $summary,
                    'actor' => $actor,
                    'when' => $moment->format('d M Y, h:i A'),
                    'timestamp' => $moment->getTimestamp(),
                    'details' => $details,
                    'contact' => null,
                ]);
            }
        }

        // Backfill pre-existing revert if no log row exists yet.
        if ($call->wrapup_reverted_at && empty($hasAction[SuperfoneCallChangeLog::ACTION_REVERTED_NOT_RELEVANT])) {
            $logStub = new SuperfoneCallChangeLog(['action' => SuperfoneCallChangeLog::ACTION_REVERTED_NOT_RELEVANT]);
            $moment = $call->wrapup_reverted_at->copy()->timezone('Asia/Kolkata');

            $entries->push([
                'action' => SuperfoneCallChangeLog::ACTION_REVERTED_NOT_RELEVANT,
                'action_label' => $logStub->actionLabel(),
                'badge_style' => $logStub->badgeStyle(),
                'summary' => translate('Call_reverted_to_pending'),
                'actor' => $this->userDisplayName($call->wrapupRevertedByUser),
                'when' => $moment->format('d M Y, h:i A'),
                'timestamp' => $moment->getTimestamp(),
                'details' => array_filter([
                    'reason' => $call->wrapup_revert_reason,
                    'previous_reason' => $call->wrapup_reverted_skip_reason,
                ]),
                'contact' => null,
            ]);
        }

        // Backfill deletion if soft-deleted before logs existed.
        if ($call->trashed() && $call->deleted_at && empty($hasAction[SuperfoneCallChangeLog::ACTION_DELETED])) {
            $logStub = new SuperfoneCallChangeLog(['action' => SuperfoneCallChangeLog::ACTION_DELETED]);
            $moment = $call->deleted_at->copy()->timezone('Asia/Kolkata');

            $entries->push([
                'action' => SuperfoneCallChangeLog::ACTION_DELETED,
                'action_label' => $logStub->actionLabel(),
                'badge_style' => $logStub->badgeStyle(),
                'summary' => translate('Call_moved_to_deleted_calls'),
                'actor' => $this->userDisplayName($call->deletedByUser),
                'when' => $moment->format('d M Y, h:i A'),
                'timestamp' => $moment->getTimestamp(),
                'details' => [],
                'contact' => null,
            ]);
        }

        return $entries->sortByDesc('timestamp')->values();
    }

    private function userDisplayName(?User $user): string
    {
        if (! $user) {
            return translate('System');
        }

        $full = trim((string) (($user->first_name ?? '').' '.($user->last_name ?? '')));
        if ($full !== '') {
            return $full;
        }

        return (string) ($user->email ?: ($user->phone ?: translate('System')));
    }

    private function parseIstTimestamp(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if ($value instanceof \Carbon\CarbonInterface) {
                return Carbon::instance($value)->timezone('Asia/Kolkata');
            }

            return Carbon::parse((string) $value, 'Asia/Kolkata');
        } catch (\Throwable) {
            return null;
        }
    }
}
