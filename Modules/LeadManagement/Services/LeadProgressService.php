<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadAiReview;
use Modules\LeadManagement\Entities\LeadCancellationReason;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadInvalidReason;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Entities\LeadProviderAttempt;
use Modules\LeadManagement\Entities\LeadReasonFollowupOption;
use Modules\LeadManagement\Entities\LeadStepEvent;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Support\LeadBookingPhone;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class LeadProgressService
{
    private static ?bool $ready = null;

    public function __construct(private readonly LeadEvidenceService $evidence) {}

    public static function ready(): bool
    {
        if (self::$ready === null || app()->runningUnitTests()) {
            try {
                self::$ready = Schema::hasTable('lead_progress');
            } catch (\Throwable) {
                self::$ready = false;
            }
        }

        return self::$ready;
    }

    public static function isManager(?User $user = null): bool
    {
        $user ??= Auth::user();
        if (! $user) {
            return false;
        }
        if ($user->user_type === 'super-admin') {
            return true;
        }

        return is_team_lead($user);
    }

    public function customerData(Lead $lead): array
    {
        $h = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);

        return is_array($h?->data) ? $h->data : [];
    }

    public function outcome(Lead $lead, ?array $data = null): ?string
    {
        if ($lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return match ($lead->lead_type) {
                Lead::TYPE_FUTURE_CUSTOMER => 'future_customer',
                Lead::TYPE_INVALID => 'invalid',
                Lead::TYPE_UNKNOWN => null,
                default => 'other',
            };
        }
        if ($lead->isNonResponsive()) {
            return 'non_responsive';
        }
        $data ??= $this->customerData($lead);
        $statusId = $data['customer_lead_status_id'] ?? null;
        $base = $statusId ? strtolower(trim((string) CustomerLeadStatus::query()->whereKey($statusId)->value('base_type'))) : 'pending';

        return match ($base) {
            'booked', 'completed' => 'booked',
            'cancel', 'cancelled', 'canceled' => 'cancelled',
            default => null,
        };
    }

    public function ensure(Lead $lead): ?LeadProgress
    {
        if (! self::ready()) {
            return null;
        }
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();
        if ($progress || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return $progress;
        }
        if ($this->outcome($lead) !== null) {
            return $this->ensureClosed($lead);
        }

        $start = $lead->date_time_of_lead_received ?? $lead->created_at ?? now();
        $progress = LeadProgress::query()->firstOrCreate(['lead_id' => $lead->id], [
            'step' => C::NEW,
            'step_started_at' => $start,
            'waiting_on' => 'staff',
            'next_action' => C::DEFAULT_ACTION[C::NEW],
        ]);
        if ($progress->wasRecentlyCreated) {
            $this->openStepEvent($progress, C::NEW, Carbon::parse($start), null);
            $this->autoAdvance($lead, $progress);
            if ($progress->step !== C::NEW) {
                $first = $this->evidence->facts($lead, $progress)['first_contact_at'];
                if ($first && $first->gt($start) && $first->lt(now())) {
                    LeadStepEvent::query()->where('lead_id', $lead->id)->where('kind', 'step')->where('step', C::NEW)->update(['ended_at' => $first]);
                    LeadStepEvent::query()->where('lead_id', $lead->id)->where('kind', 'step')->where('step', $progress->step)->update(['started_at' => $first]);
                    $progress->update(['step_started_at' => $first]);
                }
            }
            $this->syncFollowup($lead);
            $progress->refresh();
        }

        return $progress;
    }

    private function openStepEvent(LeadProgress $p, string $step, Carbon $at, ?string $note): void
    {
        LeadStepEvent::query()->create([
            'lead_id' => $p->lead_id,
            'kind' => 'step',
            'step' => $step,
            'title' => C::stepLabel($step),
            'note' => $note,
            'started_at' => $at,
            'status' => 'open',
            'actor_id' => $this->actor(),
        ]);
    }

    private function actor(): ?string
    {
        $id = Auth::id();

        return $id ? (string) $id : null;
    }

    public function moveTo(LeadProgress $p, string $step, ?string $note = null): void
    {
        if ($p->step === $step) {
            return;
        }
        $now = now();
        LeadStepEvent::query()->where('lead_id', $p->lead_id)->where('kind', 'step')->whereNull('ended_at')
            ->update(['ended_at' => $now, 'status' => 'done']);
        $p->step = $step;
        $p->step_started_at = $now;
        if (isset(C::DEFAULT_ACTION[$step])) {
            $open = LeadStepEvent::query()->where('lead_id', $p->lead_id)->where('kind', 'action')->whereNull('ended_at')->first();
            if (! $open) {
                $p->next_action = C::DEFAULT_ACTION[$step];
            } elseif (trim((string) Lead::query()->whereKey($p->lead_id)->value('next_followup_reason')) === '') {
                $p->next_action = C::DEFAULT_ACTION[$step];
                $open->update(['title' => C::NEXT_ACTIONS[$p->next_action]]);
            }
        }
        $p->save();
        $this->openStepEvent($p, $step, $now, $note);
    }

    /** Highest step justified by recorded facts. */
    public function inferredStep(Lead $lead, LeadProgress $p): string
    {
        $attempts = LeadProviderAttempt::query()->where('lead_id', $lead->id)->get();
        $hasAvailable = $attempts->contains('response', 'available');
        if ($hasAvailable && ($this->progressQuoteNotNeeded($p) || ($p->price_agreed && $p->quoted_price))) {
            return C::CONFIRM;
        }
        if ($hasAvailable && $p->discussion_mode) {
            return C::NEGOTIATION;
        }
        if ($hasAvailable) {
            return C::DISCUSSION;
        }
        if ($attempts->isNotEmpty() || ($p->urgency && $this->qualified($lead)) || $lead->isHuntingPublished()) {
            return C::FIND_PROVIDER;
        }
        $facts = $this->evidence->facts($lead, $p);
        if ($facts['connected_calls'] > 0 || $facts['proof']) {
            return C::QUALIFY;
        }

        return C::NEW;
    }

    private function qualified(Lead $lead): bool
    {
        return $this->missingQualifyFacts($lead) === [];
    }

    /**
     * @return list<string>
     */
    public function missingQualifyFacts(Lead $lead, ?LeadProgress $progress = null): array
    {
        $d = $this->customerData($lead);
        $hunt = app(LeadHuntingBoardService::class)->huntReadyFlags($d);
        $progress ??= LeadProgress::query()->where('lead_id', $lead->id)->first();
        $missing = [];
        if (! $progress?->urgency) {
            $missing[] = 'urgency';
        }
        if (empty($d['zone_id'])) {
            $missing[] = 'zone';
        }
        if (empty($d['area_id']) && empty($hunt['area'])) {
            $missing[] = 'area';
        }
        if (empty($d['service_category'])) {
            $missing[] = 'category';
        }
        if (empty($hunt['subcategory'])) {
            $missing[] = 'subcategory';
        }
        if (empty($hunt['datetime'])) {
            $missing[] = 'when they need the job';
        }
        if (empty($hunt['job_text'])) {
            $missing[] = 'job details';
        }

        return $missing;
    }

    /**
     * @return list<array{key: string, label: string, value: string, ok: bool}>
     */
    public function qualifyFacts(Lead $lead, ?LeadProgress $progress = null): array
    {
        $d = $this->customerData($lead);
        $progress ??= LeadProgress::query()->where('lead_id', $lead->id)->first();
        $missing = $this->missingQualifyFacts($lead, $progress);
        $named = [];
        try {
            $named = app(LeadHuntingBoardService::class)->publicJobFields($d);
        } catch (\Throwable) {
            $named = [];
        }
        $when = '';
        if (! empty($named['estimated_at'])) {
            $when = $named['estimated_at']->format('d M Y, h:i A');
        } elseif (! empty($d['estimated_service_at'])) {
            try {
                $when = Carbon::parse($d['estimated_service_at'])->format('d M Y, h:i A');
            } catch (\Throwable) {
                $when = (string) $d['estimated_service_at'];
            }
        }
        $nameOrSaved = static function (mixed $name, bool $ok): string {
            $text = trim((string) $name);
            if ($text !== '' && $text !== '—') {
                return $text;
            }

            return $ok ? 'Saved' : '';
        };

        return [
            ['key' => 'urgency', 'label' => 'Urgency', 'value' => C::label(C::URGENCY, $progress?->urgency) ?: '', 'ok' => ! in_array('urgency', $missing, true)],
            ['key' => 'zone', 'label' => 'Zone', 'value' => $nameOrSaved($named['zone_name'] ?? '', ! in_array('zone', $missing, true)), 'ok' => ! in_array('zone', $missing, true)],
            ['key' => 'area', 'label' => 'Area', 'value' => $nameOrSaved($named['area_name'] ?? ($d['area_name'] ?? ''), ! in_array('area', $missing, true)), 'ok' => ! in_array('area', $missing, true)],
            ['key' => 'category', 'label' => 'Category', 'value' => $nameOrSaved($named['category_name'] ?? '', ! in_array('category', $missing, true)), 'ok' => ! in_array('category', $missing, true)],
            ['key' => 'subcategory', 'label' => 'Subcategory', 'value' => $nameOrSaved($named['subcategory_name'] ?? '', ! in_array('subcategory', $missing, true)), 'ok' => ! in_array('subcategory', $missing, true)],
            ['key' => 'datetime', 'label' => 'When they need it', 'value' => $when, 'ok' => ! in_array('when they need the job', $missing, true)],
            ['key' => 'job', 'label' => 'Job details', 'value' => $nameOrSaved($named['job_text'] ?? ($d['service_description'] ?? ''), ! in_array('job details', $missing, true)), 'ok' => ! in_array('job details', $missing, true)],
        ];
    }

    public function confirmationSettled(?LeadProgress $progress): bool
    {
        return in_array((string) ($progress?->advance_status ?: 'not_asked'), C::confirmationSettledStatuses(), true);
    }

    public function autoAdvance(Lead $lead, LeadProgress $p): void
    {
        if ($p->step === C::CLOSED) {
            return;
        }
        $target = $this->inferredStep($lead, $p);
        if (C::stepIndex($target) > C::stepIndex($p->step)) {
            $this->moveTo($p, $target, 'Moved automatically from recorded activity');
        } elseif (C::stepIndex($target) < C::stepIndex($p->step)) {
            $this->moveTo($p, $target, 'Moved back because an earlier step needs work again');
        }
    }

    /** Missing details that block moving forward into $target. */
    public function missingFor(LeadProgress $p, string $target): array
    {
        $to = C::stepIndex($target);
        $missing = [];
        if ($to >= C::stepIndex(C::FIND_PROVIDER) && ! $p->urgency) {
            $missing[] = 'urgency';
        }
        $qualifyLead = $p->lead ?? Lead::query()->find($p->lead_id);
        if ($to >= C::stepIndex(C::FIND_PROVIDER) && $qualifyLead) {
            foreach ($this->missingQualifyFacts($qualifyLead, $p) as $fact) {
                if ($fact !== 'urgency') {
                    $missing[] = $fact;
                }
            }
        }
        if ($to >= C::stepIndex(C::DISCUSSION)
            && ! LeadProviderAttempt::query()->where('lead_id', $p->lead_id)->where('response', 'available')->exists()) {
            $missing[] = 'an available provider';
        }
        if ($to >= C::stepIndex(C::NEGOTIATION) && ! $p->discussion_mode) {
            $missing[] = 'how the provider spoke with the customer';
        }
        if ($to >= C::stepIndex(C::CONFIRM) && ! $this->progressQuoteNotNeeded($p)) {
            if ($this->progressQuoteWaiting($p) || ! $p->quoted_price) {
                $missing[] = $this->progressQuotesAfterVisit($p)
                    ? 'quoted price after the site visit'
                    : 'quoted price';
            } elseif (! $p->price_agreed) {
                $missing[] = 'customer agreement on the price';
            }
        }

        return $missing;
    }

    public function setNextStep(Lead $lead, LeadProgress $p, string $action, Carbon $due, ?string $note, string $waitingOn): void
    {
        $now = now();
        foreach (LeadStepEvent::query()->where('lead_id', $lead->id)->where('kind', 'action')->whereNull('ended_at')->get() as $open) {
            $open->update([
                'ended_at' => $now,
                'status' => $open->due_at && $now->gt($open->due_at) ? 'late' : 'done',
            ]);
        }
        $title = C::label(C::NEXT_ACTIONS, $action);
        $note = trim((string) $note);
        LeadStepEvent::query()->create([
            'lead_id' => $lead->id,
            'kind' => 'action',
            'step' => $p->step,
            'title' => $title,
            'note' => $note !== '' ? $note : null,
            'started_at' => $now,
            'due_at' => $due,
            'status' => 'open',
            'actor_id' => $this->actor(),
        ]);
        $p->next_action = $action;
        $p->waiting_on = $waitingOn;
        $p->save();

        app(LeadFollowupService::class)->setPendingFollowup($lead, $due, $note !== '' ? ($action === 'other' ? $note : "$title: $note") : $title);
    }

    /** Keep the action history aligned when the follow-up is changed elsewhere. */
    public function syncFollowup(Lead $lead): void
    {
        $p = LeadProgress::query()->where('lead_id', $lead->id)->first();
        if (! $p || $p->step === C::CLOSED) {
            return;
        }
        $open = LeadStepEvent::query()->where('lead_id', $lead->id)->where('kind', 'action')->whereNull('ended_at')->latest('id')->first();
        if (! $lead->next_followup_at) {
            $open?->update(['ended_at' => now(), 'status' => $open->due_at && now()->gt($open->due_at) ? 'late' : 'done']);

            return;
        }
        if ($open && $open->due_at && $open->due_at->format('Y-m-d H:i:s') === $lead->next_followup_at->format('Y-m-d H:i:s')) {
            return;
        }
        $now = now();
        if ($open) {
            $open->update(['ended_at' => $now, 'status' => $open->due_at && $now->gt($open->due_at) ? 'late' : 'done']);
        }
        $reason = trim((string) $lead->next_followup_reason);
        $action = $reason === '' ? (C::DEFAULT_ACTION[$p->step] ?? 'call_customer') : (array_search($reason, C::NEXT_ACTIONS, true) ?: 'other');
        LeadStepEvent::query()->create([
            'lead_id' => $lead->id,
            'kind' => 'action',
            'step' => $p->step,
            'title' => $action === 'other' ? mb_substr($reason, 0, 250) : C::NEXT_ACTIONS[$action],
            'started_at' => $now,
            'due_at' => $lead->next_followup_at,
            'status' => 'open',
            'actor_id' => $this->actor(),
        ]);
        $p->next_action = $action;
        $p->save();
    }

    public function syncLifecycle(Lead $lead): void
    {
        if (! self::ready()) {
            return;
        }
        $p = LeadProgress::query()->where('lead_id', $lead->id)->first();
        if (! $p) {
            if ($lead->lead_type === Lead::TYPE_CUSTOMER) {
                $this->ensure($lead);
            }

            return;
        }
        $data = $this->customerData($lead);
        $outcome = $this->outcome($lead, $data);

        if ($outcome !== null && $p->step !== C::CLOSED) {
            $from = $p->step;
            $this->moveTo($p, C::CLOSED, C::OUTCOMES[$outcome]);
            LeadStepEvent::query()->where('lead_id', $lead->id)->where('kind', 'action')->whereNull('ended_at')
                ->update(['ended_at' => now(), 'status' => 'closed']);
            $facts = $this->evidence->facts($lead, $p);
            $received = $lead->date_time_of_lead_received ?? $lead->created_at;
            $hours = ($facts['first_contact_at'] && $received)
                ? round(Carbon::parse($received)->diffInMinutes($facts['first_contact_at'], true) / 60, 2)
                : null;
            $p->fill([
                'outcome' => $outcome,
                'closed_from_step' => $from,
                'closed_at' => now(),
                'closed_by' => $this->actor(),
                'cancel_reason_id' => $outcome === 'cancelled' ? ($data['cancellation_reason_id'] ?? null) : null,
                'cancel_option_id' => $outcome === 'cancelled' ? ($data['cancellation_reason_option_id'] ?? null) : null,
                'hours_to_first_contact' => $hours,
                'off_platform_contact' => (bool) ($facts['off_platform'] ?? false),
                'customer_confirm_status' => in_array($outcome, ['cancelled', 'non_responsive'], true) ? 'pending' : null,
                'waiting_on' => null,
                'next_action' => null,
            ])->save();
            LeadAiReview::query()->where('lead_id', $lead->id)->delete();

            return;
        }

        if ($outcome === null && $p->step === C::CLOSED && $lead->lead_type === Lead::TYPE_CUSTOMER) {
            $back = $p->closed_from_step ?: C::QUALIFY;
            $p->fill(['outcome' => null, 'closed_from_step' => null, 'closed_at' => null, 'closed_by' => null, 'cancel_reason_id' => null, 'cancel_option_id' => null, 'waiting_on' => 'staff', 'customer_confirm_status' => null, 'customer_confirm_sent_at' => null, 'customer_confirm_note' => null]);
            $this->moveTo($p, $back, 'Reopened');
            LeadAiReview::query()->where('lead_id', $lead->id)->delete();

            return;
        }

        if ($outcome !== null && $p->step === C::CLOSED && ($p->outcome !== $outcome || ($outcome === 'cancelled' && (int) $p->cancel_reason_id !== (int) ($data['cancellation_reason_id'] ?? 0)))) {
            $p->fill([
                'outcome' => $outcome,
                'cancel_reason_id' => $outcome === 'cancelled' ? ($data['cancellation_reason_id'] ?? null) : null,
                'cancel_option_id' => $outcome === 'cancelled' ? ($data['cancellation_reason_option_id'] ?? null) : null,
            ])->save();
            LeadAiReview::query()->where('lead_id', $lead->id)->delete();
        }
    }

    public function onFollowup(LeadFollowup $f): void
    {
        if (! self::ready() || ! $f->lead_id) {
            return;
        }
        $lead = Lead::query()->find($f->lead_id);
        if (! $lead || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return;
        }
        $p = $this->ensure($lead);
        if (! $p || $p->step === C::CLOSED) {
            return;
        }
        if ($f->isConferenceCall()) {
            foreach ($f->conferenceParticipantList() as $part) {
                if (($part['type'] ?? '') !== 'provider') {
                    continue;
                }
                $pid = ! empty($part['id']) ? (string) $part['id'] : null;
                $name = trim((string) ($part['name'] ?? '')) ?: 'Provider';
                if (! $p->discussion_mode) {
                    $p->fill(['discussion_mode' => 'conference', 'discussion_provider_id' => $pid, 'discussion_provider_name' => $name])->save();
                }
                $exists = LeadProviderAttempt::query()->where('lead_id', $lead->id)
                    ->when($pid, fn ($q) => $q->where('provider_id', $pid), fn ($q) => $q->where('provider_name', $name))->exists();
                if (! $exists) {
                    $row = [
                        'lead_id' => $lead->id, 'provider_id' => $pid, 'provider_name' => $name,
                        'response' => 'available', 'note' => 'Joined conference call', 'created_by' => $f->created_by,
                    ];
                    if (Schema::hasColumn('lead_provider_attempts', 'call_status')) {
                        $row['call_status'] = $this->callStatusFrom($f->call_status, null) ?: CallWrapupService::CALL_STATUS_CONNECTED;
                    }
                    if (Schema::hasColumn('lead_provider_attempts', 'contact_method')) {
                        $row['contact_method'] = 'call';
                    }
                    if (Schema::hasColumn('lead_provider_attempts', 'followup_id')) {
                        $row['followup_id'] = $f->id;
                    }
                    LeadProviderAttempt::query()->create($row);
                }
                break;
            }
        } else {
            $this->recordTriedProviderFromFollowup($lead, $f);
        }
        $this->autoAdvance($lead, $p);
    }

    public function recordTriedProviderFromCall(SuperfoneCall $call): void
    {
        if (! self::ready() || ! $call->lead_id) {
            return;
        }
        $lead = Lead::query()->find($call->lead_id);
        if (! $lead || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return;
        }
        $p = $this->ensure($lead);
        if (! $p || $p->step === C::CLOSED) {
            return;
        }

        $followup = $call->lead_followup_id ? LeadFollowup::query()->find($call->lead_followup_id) : null;
        $isProviderCall = filled($call->provider_id)
            || $call->called_party_type === LeadFollowup::CALLED_PARTY_PROVIDER
            || ($followup && ($followup->called_party_type === LeadFollowup::CALLED_PARTY_PROVIDER || filled($followup->called_provider_id)));
        if (! $isProviderCall) {
            return;
        }

        if ($followup) {
            if ($call->wrapup_call_status && Schema::hasColumn('lead_followups', 'call_status') && $followup->call_status !== $call->wrapup_call_status) {
                $followup->call_status = $call->wrapup_call_status;
                $followup->save();
            }
            $this->recordTriedProviderFromFollowup($lead, $followup, $call);
        } else {
            $this->recordTriedProvider(
                $lead,
                $call->provider_id ? (string) $call->provider_id : null,
                $this->providerDisplayName($call->provider_id ? (string) $call->provider_id : null, null),
                $this->callStatusFrom($call->wrapup_call_status, $call->outcome),
                $call->employee_user_id ? (string) $call->employee_user_id : null,
                '',
                'Logged from provider call',
                null,
                (int) $call->id,
            );
        }

        $this->autoAdvance($lead, $p->fresh() ?? $p);
    }

    public function syncTriedProvidersFromCalls(Lead $lead): void
    {
        if (! self::ready() || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return;
        }
        $p = $this->ensure($lead);
        if (! $p || $p->step === C::CLOSED) {
            return;
        }

        foreach (LeadFollowup::query()->where('lead_id', $lead->id)->orderBy('id')->get() as $followup) {
            if ($followup->isConferenceCall()) {
                $this->onFollowup($followup);
                continue;
            }
            $this->recordTriedProviderFromFollowup($lead, $followup);
        }

        if (Schema::hasTable('superfone_calls')) {
            SuperfoneCall::query()
                ->where('lead_id', $lead->id)
                ->where(function ($query) {
                    $query->whereNotNull('provider_id')->orWhere('called_party_type', LeadFollowup::CALLED_PARTY_PROVIDER);
                })
                ->orderBy('id')
                ->get()
                ->each(fn (SuperfoneCall $call) => $this->recordTriedProviderFromCall($call));
        }
    }

    private function recordTriedProviderFromFollowup(Lead $lead, LeadFollowup $followup, ?SuperfoneCall $call = null): void
    {
        $isProviderCall = $followup->called_party_type === LeadFollowup::CALLED_PARTY_PROVIDER
            || filled($followup->called_provider_id)
            || ($call && (filled($call->provider_id) || $call->called_party_type === LeadFollowup::CALLED_PARTY_PROVIDER));
        if (! $isProviderCall) {
            return;
        }

        $call ??= Schema::hasTable('superfone_calls')
            ? SuperfoneCall::query()->where('lead_followup_id', $followup->id)->first()
            : null;
        $providerId = $followup->called_provider_id ?: ($call?->provider_id ? (string) $call->provider_id : null);
        $status = $followup->call_status ?: $call?->wrapup_call_status;
        $this->recordTriedProvider(
            $lead,
            $providerId,
            $this->providerDisplayName($providerId, $followup->called_name),
            $this->callStatusFrom($status, $call?->outcome),
            $followup->created_by ? (string) $followup->created_by : ($call?->employee_user_id ? (string) $call->employee_user_id : null),
            '',
            'Logged from provider call',
            (int) $followup->id,
            $call?->id ? (int) $call->id : null,
        );
    }

    private function recordTriedProvider(
        Lead $lead,
        ?string $providerId,
        string $name,
        ?string $callStatus,
        ?string $createdBy,
        string $response = '',
        string $note = 'Logged from provider call',
        ?int $followupId = null,
        ?int $superfoneCallId = null,
    ): void {
        $name = trim($name) !== '' ? trim($name) : 'Provider';
        $existing = LeadProviderAttempt::query()->where('lead_id', $lead->id)
            ->when(
                $providerId,
                fn ($q) => $q->where('provider_id', $providerId),
                fn ($q) => $q->where('provider_name', $name)
            )
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            $updates = [];
            if (
                $callStatus
                && Schema::hasColumn('lead_provider_attempts', 'call_status')
                && (string) ($existing->call_status ?? '') !== $callStatus
            ) {
                $updates['call_status'] = $callStatus;
            }
            $staffLocked = Schema::hasColumn('lead_provider_attempts', 'staff_locked') && (bool) $existing->staff_locked;
            if (! $staffLocked && $this->isAutoMappedResponse($existing)) {
                $updates['response'] = '';
            }
            if (Schema::hasColumn('lead_provider_attempts', 'contact_method') && empty($existing->contact_method)) {
                $updates['contact_method'] = 'call';
            }
            if ($followupId && Schema::hasColumn('lead_provider_attempts', 'followup_id') && empty($existing->followup_id)) {
                $updates['followup_id'] = $followupId;
            }
            if ($superfoneCallId && Schema::hasColumn('lead_provider_attempts', 'superfone_call_id') && empty($existing->superfone_call_id)) {
                $updates['superfone_call_id'] = $superfoneCallId;
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return;
        }

        $row = [
            'lead_id' => $lead->id,
            'provider_id' => $providerId,
            'provider_name' => $name,
            'response' => $response,
            'note' => $note,
            'created_by' => $createdBy,
        ];
        if (Schema::hasColumn('lead_provider_attempts', 'call_status')) {
            $row['call_status'] = $callStatus;
        }
        if (Schema::hasColumn('lead_provider_attempts', 'contact_method')) {
            $row['contact_method'] = 'call';
        }
        if ($followupId && Schema::hasColumn('lead_provider_attempts', 'followup_id')) {
            $row['followup_id'] = $followupId;
        }
        if ($superfoneCallId && Schema::hasColumn('lead_provider_attempts', 'superfone_call_id')) {
            $row['superfone_call_id'] = $superfoneCallId;
        }
        LeadProviderAttempt::query()->create($row);
    }

    private function isAutoMappedResponse(LeadProviderAttempt $attempt): bool
    {
        return (string) $attempt->note === 'Logged from provider call'
            && in_array((string) $attempt->response, ['called', 'busy', 'no_answer', ''], true)
            && (string) $attempt->response !== '';
    }

    private function providerDisplayName(?string $providerId, mixed $fallback): string
    {
        if ($providerId && Schema::hasTable('providers')) {
            $provider = Provider::query()->find($providerId);
            $name = trim((string) ($provider?->company_name ?: $provider?->contact_person_name));
            if ($name !== '') {
                return $name;
            }
        }

        return trim((string) $fallback) ?: 'Provider';
    }

    public function callStatusFrom(?string $status, ?string $outcome = null): ?string
    {
        $status = strtolower(trim((string) $status));
        if ($status !== '' && isset(C::CALL_RESPONSES[$status])) {
            return $status;
        }

        $outcome = strtolower(trim((string) $outcome));
        if ($outcome === 'answered') {
            return CallWrapupService::CALL_STATUS_CONNECTED;
        }
        if (in_array($outcome, ['missed', 'unanswered'], true)) {
            return CallWrapupService::CALL_STATUS_NO_ANSWER;
        }
        if ($outcome === 'busy') {
            return CallWrapupService::CALL_STATUS_BUSY;
        }

        return null;
    }

    public function onTemporaryProvider(Lead $lead, ?string $providerId): void
    {
        $p = $providerId ? $this->ensure($lead) : null;
        if (! $p || $p->step === C::CLOSED) {
            return;
        }
        $provider = \Modules\ProviderManagement\Entities\Provider::query()->find($providerId);
        if (! $provider) {
            return;
        }
        $name = trim((string) $provider->company_name) ?: trim((string) $provider->contact_person_name) ?: 'Provider';
        if (! LeadProviderAttempt::query()->where('lead_id', $lead->id)->where('provider_id', $providerId)->where('response', 'available')->exists()) {
            LeadProviderAttempt::query()->create(['lead_id' => $lead->id, 'provider_id' => $providerId, 'provider_name' => $name, 'response' => 'available', 'note' => 'Assigned as temporary provider', 'created_by' => $this->actor()]);
        }
        $p->update(['discussion_provider_id' => $providerId, 'discussion_provider_name' => $name]);
        $this->autoAdvance($lead, $p);
    }

    /** Catch lifecycle or follow-up changes made without model events. */
    public function reconcile(): void
    {
        LeadProgress::query()->where('step', '!=', C::CLOSED)->orderBy('id')->chunkById(100, function ($rows) {
            $leads = Lead::query()->whereIn('id', $rows->pluck('lead_id'))->get()->keyBy('id');
            foreach ($rows as $p) {
                $lead = $leads->get($p->lead_id);
                if (! $lead) {
                    continue;
                }
                if ($this->outcome($lead) !== null) {
                    $this->syncLifecycle($lead);

                    continue;
                }
                $this->syncFollowup($lead);
                if ($p->step === C::NEW) {
                    $this->autoAdvance($lead, $p->fresh());
                }
            }
        });
    }

    public function sendReminders(): int
    {
        $events = LeadStepEvent::query()->where('kind', 'action')->whereNull('ended_at')->whereNull('reminded_at')
            ->where('due_at', '<=', now())->where('due_at', '>=', now()->subHours(12))->limit(100)->get();
        $sent = 0;
        foreach ($events as $e) {
            $e->update(['reminded_at' => now()]);
            $lead = Lead::query()->find($e->lead_id);
            if (! $lead || $lead->lead_type !== Lead::TYPE_CUSTOMER || ! Lead::assigneeIsHuman($lead->handled_by) || $this->outcome($lead) !== null) {
                continue;
            }
            $label = trim((string) $lead->name) ?: 'Lead #'.$lead->id;
            $n = app(\Modules\AdminModule\Services\AdminInboxNotificationService::class)->notifyUser(
                (string) $lead->handled_by,
                \Modules\AdminModule\Entities\UserNotification::TYPE_LEAD_FOLLOWUP_DUE,
                'Next step due — '.$label,
                $e->title.($e->note ? ': '.$e->note : '').' · '.$e->due_at->format('d M, h:i A'),
                route('admin.lead.show', $lead->id),
                'lead_next_step',
                (string) $e->id,
            );
            $sent += $n ? 1 : 0;
        }

        return $sent;
    }

    public function notifyManagers(string $title, string $body, string $url, string $ref): void
    {
        foreach (app(\Modules\AdminModule\Services\AiManager\AiManagerStaff::class)->escalationRecipients() as $user) {
            app(\Modules\AdminModule\Services\AdminInboxNotificationService::class)->notifyUser(
                (string) $user->id, \Modules\AdminModule\Entities\UserNotification::TYPE_LEAD, $title, $body, $url, 'lead_progress', $ref
            );
        }
    }

    public function notifyUser(?string $userId, string $title, string $body, string $url, string $ref): void
    {
        if (Lead::assigneeIsHuman($userId)) {
            app(\Modules\AdminModule\Services\AdminInboxNotificationService::class)->notifyUser(
                (string) $userId, \Modules\AdminModule\Entities\UserNotification::TYPE_LEAD, $title, $body, $url, 'lead_progress', $ref
            );
        }
    }

    public function ensureClosed(Lead $lead): ?LeadProgress
    {
        if (! self::ready() || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return LeadProgress::query()->where('lead_id', $lead->id)->first();
        }
        $existing = LeadProgress::query()->where('lead_id', $lead->id)->first();
        if ($existing) {
            return $existing;
        }
        $outcome = $this->outcome($lead);
        if ($outcome === null) {
            return $this->ensure($lead);
        }
        $data = $this->customerData($lead);
        $closedAt = $lead->updated_at ?? now();
        $progress = LeadProgress::query()->create([
            'lead_id' => $lead->id,
            'step' => C::CLOSED,
            'step_started_at' => $closedAt,
            'outcome' => $outcome,
            'closed_from_step' => C::NEW,
            'closed_at' => $closedAt,
            'cancel_reason_id' => $outcome === 'cancelled' ? ($data['cancellation_reason_id'] ?? null) : null,
            'cancel_option_id' => $outcome === 'cancelled' ? ($data['cancellation_reason_option_id'] ?? null) : null,
        ]);
        $this->openStepEvent($progress, C::CLOSED, Carbon::parse($closedAt), C::OUTCOMES[$outcome] ?? 'Closed');

        return $progress;
    }

    public function phoneCannotBeContacted(?string $phone): bool
    {
        $phone = trim((string) $phone);

        return $phone !== '' && ! \App\Support\ProviderPhone::isAcceptableCustomerPhone($phone);
    }

    public function invalidReasonSkipsContactProof(?int $reasonId): bool
    {
        if (! $reasonId) {
            return false;
        }

        $name = strtolower(trim((string) LeadInvalidReason::query()->whereKey($reasonId)->value('name')));
        if ($name === '') {
            return false;
        }

        return str_contains($name, 'invalid number')
            || str_contains($name, 'invalid phone')
            || str_contains($name, 'wrong number')
            || str_contains($name, 'number invalid');
    }

    public function invalidCloseSkipsContactProof(Lead $lead, ?int $reasonId = null): bool
    {
        return $this->phoneCannotBeContacted($lead->phone_number)
            || $this->invalidReasonSkipsContactProof($reasonId);
    }

    /**
     * Contact proof is collected after the lead exists. Close and hold still require it.
     *
     * @return list<string>
     */
    public function createProofErrors(?string $phone, $sourceId, $receivedAt, bool $hasRecording, bool $hasUpload = false, ?string $leadType = null, ?int $invalidReasonId = null): array
    {
        return [];
    }

    public function applyCancelCapture(Lead $lead, array $input): void
    {
        $p = $this->ensure($lead);
        if (! $p) {
            return;
        }
        $fill = [];
        if (array_key_exists('progress_quoted_price', $input) && $input['progress_quoted_price'] !== null && $input['progress_quoted_price'] !== '') {
            $fill['quoted_price'] = $input['progress_quoted_price'];
        }
        if (! empty($input['progress_budget_unknown'])) {
            $fill['customer_budget'] = null;
            $fill['budget_unknown'] = true;
        } elseif (array_key_exists('progress_customer_budget', $input) && $input['progress_customer_budget'] !== null && $input['progress_customer_budget'] !== '') {
            $fill['customer_budget'] = $input['progress_customer_budget'];
            $fill['budget_unknown'] = false;
        }
        foreach ([
            'progress_discussion_mode' => 'discussion_mode',
            'progress_quoted_by' => 'quoted_by',
            'progress_fee_type' => 'fee_type',
            'progress_competitor_name' => 'competitor_name',
            'progress_cancel_detail' => 'cancel_detail',
        ] as $from => $to) {
            if (array_key_exists($from, $input) && $input[$from] !== null && $input[$from] !== '') {
                $fill[$to] = $input[$from];
            }
        }
        if (array_key_exists('progress_fee_amount', $input) && $input['progress_fee_amount'] !== null && $input['progress_fee_amount'] !== '') {
            $fill['fee_amount'] = $input['progress_fee_amount'];
        }
        if (array_key_exists('progress_second_provider_checked', $input) && $input['progress_second_provider_checked'] !== null && $input['progress_second_provider_checked'] !== '') {
            $fill['second_provider_checked'] = (bool) $input['progress_second_provider_checked'];
        }
        if (empty($fill['quoted_by'] ?? $p->quoted_by) && (! empty($fill['quoted_price'] ?? $p->quoted_price))) {
            $inferred = $this->inferredQuotedBy($fill['discussion_mode'] ?? $p->discussion_mode, (bool) ($p->quote_after_visit ?? false));
            if ($inferred !== '') {
                $fill['quoted_by'] = $inferred;
            }
        }
        foreach (['progress_customer_needed_at' => 'customer_needed_at', 'progress_slot_offered_at' => 'slot_offered_at'] as $from => $to) {
            if (! array_key_exists($from, $input) || $input[$from] === null || $input[$from] === '') {
                continue;
            }
            try {
                $fill[$to] = \Carbon\Carbon::parse($input[$from]);
            } catch (\Throwable) {
            }
        }
        $answers = $this->decodeCancelList($input['progress_cancel_answers'] ?? []);
        if ($answers !== [] && Schema::hasColumn('lead_progress', 'cancel_answers')) {
            $clean = is_array($p->cancel_answers) ? $p->cancel_answers : [];
            foreach ($answers as $key => $value) {
                if (! is_string($key) || ! is_scalar($value)) {
                    continue;
                }
                $text = trim((string) $value);
                if ($text === '') {
                    continue;
                }
                $clean[$key] = mb_substr($text, 0, 255);
            }
            $fill['cancel_answers'] = $clean;
        }
        if ($fill !== []) {
            $p->fill($fill)->save();
        }
        $this->saveCancelProviders($lead, $this->decodeCancelList($input['progress_provider_attempts'] ?? []));
    }

    /**
     * @return array<int|string, mixed>
     */
    private function decodeCancelList(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($value) ? $value : [];
    }

    private function cancelNextAvailable(string $response, mixed $value): ?Carbon
    {
        if (! C::providerAsksNextAvailable($response)) {
            return null;
        }
        $raw = is_scalar($value) ? trim((string) $value) : '';
        if ($raw === '') {
            return null;
        }
        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, mixed>  $rows
     */
    private function saveCancelProviders(Lead $lead, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $existing = LeadProviderAttempt::query()->where('lead_id', $lead->id)->get();
        $byId = $existing->keyBy('id');
        $byName = [];
        foreach ($existing as $attempt) {
            $byName[mb_strtolower(trim((string) $attempt->provider_name))] = $attempt;
        }
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['provider_name'] ?? ''));
            $response = (string) ($row['response'] ?? '');
            $note = trim((string) ($row['note'] ?? ''));
            $nextAvailable = $this->cancelNextAvailable($response, $row['next_available_at'] ?? null);
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0 && $byId->has($id)) {
                $update = [];
                if ($response !== '' && in_array($response, C::providerResponseKeys($byId->get($id)->response), true)) {
                    $update['response'] = $response;
                }
                if ($note !== '') {
                    $update['note'] = mb_substr($note, 0, 500);
                }
                if (Schema::hasColumn('lead_provider_attempts', 'next_available_at') && array_key_exists('next_available_at', $row)) {
                    $update['next_available_at'] = $nextAvailable;
                }
                if ($update !== []) {
                    $byId->get($id)->fill($update)->save();
                }
                continue;
            }
            if ($name === '' || ! in_array($response, C::providerResponseKeys(), true) || $note === '') {
                continue;
            }
            if (C::providerNextAvailableRequired($response) && ! $nextAvailable) {
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($byName[$key])) {
                $fill = [
                    'response' => $response,
                    'note' => mb_substr($note, 0, 500),
                ];
                if (Schema::hasColumn('lead_provider_attempts', 'next_available_at')) {
                    $fill['next_available_at'] = $nextAvailable;
                }
                $byName[$key]->fill($fill)->save();
                continue;
            }
            $providerId = trim((string) ($row['provider_id'] ?? ''));
            $provider = $providerId !== '' && $providerId !== $name ? Provider::query()->find($providerId) : null;
            if ($provider) {
                $name = trim((string) $provider->company_name) ?: (trim((string) $provider->contact_person_name) ?: $name);
            }
            $payload = [
                'lead_id' => $lead->id,
                'provider_id' => $provider?->id,
                'provider_name' => mb_substr($name, 0, 200),
                'response' => $response,
                'note' => mb_substr($note, 0, 500),
                'created_by' => $this->actor(),
            ];
            if (Schema::hasColumn('lead_provider_attempts', 'staff_locked')) {
                $payload['staff_locked'] = true;
            }
            if (Schema::hasColumn('lead_provider_attempts', 'next_available_at')) {
                $payload['next_available_at'] = $nextAvailable;
            }
            $created = LeadProviderAttempt::query()->create($payload);
            $byName[mb_strtolower($name)] = $created;
        }
    }

    public function linkedBookingId(Lead $lead, ?array $data = null): ?string
    {
        $data ??= $this->customerData($lead);
        if (! empty($data['booking_id'])) {
            return (string) $data['booking_id'];
        }
        $resolved = app(\Modules\AdminModule\Services\WorkflowNextStepService::class)->resolveLeadBooking($lead, $data);

        return ! empty($resolved['id']) ? (string) $resolved['id'] : null;
    }

    /**
     * Creating a booking finishes the remaining progress steps so Closed can start from Confirm booking.
     */
    public function prepareCloseAsBooked(Lead $lead): void
    {
        if (! self::ready() || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return;
        }

        $progress = $this->ensure($lead);
        if (! $progress || $progress->step === C::CLOSED) {
            return;
        }

        if (C::stepIndex($progress->step) < C::stepIndex(C::CONFIRM)) {
            $this->moveTo($progress, C::CONFIRM, 'Booking created');
        }
    }

    /** @return list<string> */
    public function closeErrors(Lead $lead, string $kind, ?int $reasonId = null, ?int $optionId = null, ?string $remarks = null): array
    {
        if (! self::ready() || ! config('leadmanagement.progress.strict_close', true)) {
            return [];
        }
        $p = $this->ensure($lead) ?? $this->ensureClosed($lead);
        $facts = $this->evidence->facts($lead, $p);
        $minAttempts = (int) config('leadmanagement.progress.min_customer_attempts', 3);
        $minRemark = (int) config('leadmanagement.progress.min_remark_chars', 20);
        $errors = [];

        if ($remarkError = C::remarkError($remarks, $minRemark)) {
            $errors[] = $remarkError;
        }

        $skipContactProof = $kind === 'invalid' && $this->invalidCloseSkipsContactProof($lead, $reasonId);
        if (! $skipContactProof && ! $facts['proof']) {
            $errors[] = 'No proof of customer contact. Add a recorded call, official inbox chat, AI voice call, or add an other contact.';
        }
        if (! $skipContactProof && $this->evidence->sourceRequiresCall($lead) && ($facts['superfone_calls'] ?? 0) < 1 && ! $lead->hasInitialCallRecording()) {
            $errors[] = 'This lead came in on the official call line. A Superfone call or uploaded recording is required.';
        }

        if (in_array($kind, ['non_responsive', 'invalid', 'future_customer'], true)) {
            if ($kind === 'non_responsive' && $facts['customer_attempts'] < $minAttempts) {
                $errors[] = "At least $minAttempts customer contact attempts are needed. Recorded so far: {$facts['customer_attempts']}.";
            }
            if ($kind === 'future_customer' && empty($lead->next_followup_at)) {
                $errors[] = 'Set a follow-up date before marking this as a future customer.';
            }

            return $errors;
        }

        $reason = $reasonId ? LeadCancellationReason::query()->find($reasonId) : null;
        $code = $reason?->code;
        $option = $optionId ? LeadReasonFollowupOption::query()->whereKey($optionId)->value('name') : null;
        $step = $p?->step === C::CLOSED ? $p->closed_from_step : $p?->step;
        $needs = C::cancelNeeds($code, $option, (int) ($facts['providers_tried'] ?? 0), $step);

        if ($needs['discussion']) {
            if (! $p?->discussion_mode) {
                $errors[] = 'Record how the customer and provider talked about the job.';
            } elseif ($needs['provider'] && $p->discussion_mode !== 'not_needed' && ! $p->discussion_provider_name && ($facts['providers_tried'] ?? 0) < 1) {
                $errors[] = 'Record the provider involved in the discussion.';
            }
        }
        if ($needs['second_provider'] && $p?->second_provider_checked === null) {
            $errors[] = 'Record whether you checked a second provider.';
        }
        if ($this->linkedBookingId($lead)) {
            $errors[] = 'This lead already has a booking. Cancel the booking instead of cancelling the lead.';
        }
        if (empty($facts['connected_customer'])) {
            $errors[] = 'The customer was never connected. Cancelled is only for customers we spoke with. Mark this lead Non-Responsive instead.';
        }
        if (C::optionIs($option, C::OPTION_CALL_BACK)) {
            $errors[] = 'The customer asked to talk later. Mark this lead as Future Customer and set a follow-up date.';
        }
        $reasonName = strtolower((string) ($reason?->name ?? ''));
        if (str_contains($reasonName, 'duplicate') || str_contains($reasonName, 'incorrect') || str_contains(strtolower((string) $remarks), 'duplicate lead')) {
            $errors[] = 'Duplicate or incorrect leads belong in Invalid, or Soft Delete if this is a repeat of an existing lead.';
        }
        if ($needs['attempts'] && $facts['customer_attempts'] < $minAttempts) {
            $errors[] = "At least $minAttempts customer contact attempts are needed. Recorded so far: {$facts['customer_attempts']}.";
        }
        if ($code === 'provider_failed' && $facts['providers_tried'] < 1) {
            $errors[] = 'Record the provider involved before using this reason.';
        }
        if ($needs['price'] && ! $this->progressQuoteNotNeeded($p)) {
            if (! $p?->quoted_price) {
                $errors[] = 'Enter how much we offered.';
            }
            if (! $p?->customer_budget && ! $p?->budget_unknown && $this->progressCustomerPriceNote($p) === '') {
                $errors[] = 'Enter how much the customer said they can pay, or mark that they only said it was out of budget.';
            }
            if (! $p?->quoted_by) {
                $inferred = $this->inferredQuotedBy($p?->discussion_mode, (bool) $p?->quote_after_visit);
                if ($inferred === '') {
                    $errors[] = 'Record who gave this price.';
                }
            }
        }
        if ($needs['fee']) {
            if (! $p?->fee_type) {
                $errors[] = 'Record which payment the customer refused.';
            }
            if (! $p?->fee_amount) {
                $errors[] = 'Enter how much we asked the customer to pay.';
            }
        }
        if (($needs['who'] || $needs['competitor']) && ! trim((string) $p?->competitor_name)) {
            $errors[] = 'Enter who the customer used instead.';
        }
        if ($needs['timing']) {
            if (! $p?->customer_needed_at) {
                $errors[] = 'Enter when the customer needed the job.';
            }
            if (! $p?->slot_offered_at) {
                $errors[] = 'Enter when we could offer a slot.';
            }
        }
        if ($needs['parts'] && ! trim((string) $p?->cancel_detail)) {
            $errors[] = 'Enter which parts were not available.';
        }
        if (! empty($needs['service']) && C::cancelAnswer(is_array($p?->cancel_answers) ? $p->cancel_answers : [], 'requested_service') === '') {
            $errors[] = 'Enter which service the customer asked for.';
        }
        $answers = is_array($p?->cancel_answers) ? $p->cancel_answers : [];
        if ($needs['done_by'] && C::cancelAnswer($answers, 'done_by') === '') {
            $errors[] = 'Record who completed the job.';
        }
        if ($needs['done_by'] && C::cancelAnswer($answers, 'done_by') === 'someone_else' && ! trim((string) $p?->competitor_name)) {
            $errors[] = 'Enter who completed the job.';
        }
        if ($needs['buying'] && C::cancelAnswer($answers, 'buying_what') === '') {
            $errors[] = 'Enter what the customer is buying instead.';
        }
        if ($needs['solved']) {
            if (C::cancelAnswer($answers, 'solved_by') === '') {
                $errors[] = 'Record who solved the problem.';
            }
            if (C::cancelAnswer($answers, 'solved_how') === '') {
                $errors[] = 'Write what was done to solve the problem.';
            }
            if (C::cancelAnswer($answers, 'solved_by') === 'other' && ! trim((string) $p?->competitor_name)) {
                $errors[] = 'Enter who solved the problem.';
            }
        }
        if ($needs['area'] && C::cancelAnswer($answers, 'job_area') === '') {
            $errors[] = 'Enter the area the job is in.';
        }
        if ($needs['correct_fee'] && C::cancelAnswer($answers, 'correct_fee_amount') === '') {
            $errors[] = 'Enter the correct amount that should have been quoted.';
        }
        if ($needs['other_slot'] && C::cancelAnswer($answers, 'other_slot_at') === '') {
            $errors[] = 'Enter when the other person could do the job.';
        }
        if ($needs['provider_due'] && C::cancelAnswer($answers, 'provider_due_at') === '') {
            $errors[] = 'Enter when the provider was due.';
        }
        if ($needs['last_provider'] && C::cancelAnswer($answers, 'last_provider_contact_at') === '') {
            $errors[] = 'Enter when we last reached the provider.';
        }
        if ($needs['correct_quote']) {
            if (! $p?->quoted_price) {
                $errors[] = 'Enter the amount the provider quoted.';
            }
            if (C::cancelAnswer($answers, 'correct_quote') === '') {
                $errors[] = 'Enter the correct amount.';
            }
        }
        if ($needs['last_customer'] && C::cancelAnswer($answers, 'last_customer_reply_at') === '') {
            $errors[] = 'Enter when the customer last answered.';
        }
        if ($needs['direct_detail'] && C::cancelAnswer($answers, 'direct_detail') === '') {
            $errors[] = 'Write what made you think the customer went direct.';
        }
        if (! empty($needs['providers'])) {
            $missingNote = LeadProviderAttempt::query()
                ->where('lead_id', $lead->id)
                ->get()
                ->contains(fn ($attempt) => ! trim((string) $attempt->response) || ! trim((string) $attempt->note));
            if ($missingNote) {
                $errors[] = 'Record what each provider said.';
            }
        }

        return $errors;
    }

    public function nextStepText(Lead $lead, LeadProgress $p): string
    {
        $reason = trim((string) $lead->next_followup_reason);
        if ($reason !== '') {
            return $reason;
        }

        $action = $p->next_action && $p->next_action !== 'other' ? $p->next_action : (C::DEFAULT_ACTION[$p->step] ?? null);
        if ($p->step === C::NEGOTIATION && $this->progressQuotesAfterVisit($p) && ! $p->quoted_price) {
            $action = 'site_visit_quote';
        } elseif ($p->step === C::NEGOTIATION && $p->quoted_price && ! $p->price_agreed) {
            $action = 'follow_up_quote';
        }

        return C::label(C::NEXT_ACTIONS, $action);
    }

    public function risks(Lead $lead, LeadProgress $p, ?array $facts = null): array
    {
        if ($p->step === C::CLOSED) {
            return [];
        }
        $risks = [];
        if ($p->quoted_price && $p->customer_budget && $p->customer_budget > 0 && $p->quoted_price / $p->customer_budget >= 1.3) {
            $risks[] = 'Quote is '.number_format($p->quoted_price / $p->customer_budget, 1).'× budget';
        }
        if ($p->urgency === 'same_day') {
            $risks[] = 'Same-day urgency';
        }
        if ($p->advance_status === 'refused') {
            $risks[] = 'Customer does not want to pay the confirmation amount';
        }
        if ($p->advance_status === 'waiver_requested') {
            $risks[] = 'Waiver awaiting manager';
        }
        if ($lead->next_followup_at && $lead->next_followup_at->isPast()) {
            $risks[] = 'Next step overdue';
        }
        if (! $lead->next_followup_at) {
            $risks[] = 'No next step scheduled';
        }
        if ($facts && ! $facts['proof'] && C::stepIndex($p->step) > 0) {
            $risks[] = 'No other contact';
        }
        $sla = (int) config('leadmanagement.progress.first_contact_sla_minutes', 15);
        $received = $lead->date_time_of_lead_received ?? $lead->created_at;
        if ($p->step === C::NEW && $received && Carbon::parse($received)->lte(now()->subMinutes($sla)) && empty($facts['first_contact_at'])) {
            $risks[] = 'First contact SLA missed';
        }
        foreach ((array) ($p->ai_facts['risks'] ?? []) as $r) {
            if (is_string($r) && $r !== '') {
                $risks[] = $r;
            }
        }

        return array_values(array_unique($risks));
    }

    public function panel(Lead $lead): ?array
    {
        $p = $this->ensure($lead);
        if (! $p || $lead->lead_type === Lead::TYPE_UNKNOWN) {
            return null;
        }
        $this->syncLifecycle($lead);
        $p->refresh();
        $this->syncTriedProvidersFromCalls($lead);
        $this->autoAdvance($lead, $p);
        $facts = $this->evidence->facts($lead, $p);
        $events = LeadStepEvent::query()->where('lead_id', $lead->id)->orderBy('id')->get();
        $steps = $events->where('kind', 'step');
        $spent = [];
        foreach ($steps as $e) {
            if ($e->started_at) {
                $spent[$e->step] = ($spent[$e->step] ?? 0) + max(0, ($e->ended_at ?? now())->getTimestamp() - $e->started_at->getTimestamp());
            }
        }
        $keys = array_keys(C::STEPS);
        $upcoming = $keys[C::stepIndex($p->step) + 1] ?? null;
        $missing = $upcoming && $upcoming !== C::CLOSED ? $this->missingFor($p, $upcoming) : [];
        if ($upcoming === C::FIND_PROVIDER && ! $this->qualified($lead)) {
            $missing[] = 'zone and category';
        }
        if ($upcoming === C::CONFIRM && ! $p->price_agreed) {
            $missing[] = 'price agreed';
        }
        $actorIds = $events->pluck('actor_id')->merge([$p->waiver_requested_by, $p->waiver_decided_by, $p->closed_by, $lead->handled_by])
            ->filter(fn ($id) => Lead::assigneeIsHuman($id))->unique()->values();
        $names = $actorIds->isEmpty() ? [] : User::query()->whereIn('id', $actorIds)->get(['id', 'first_name', 'last_name', 'email'])
            ->mapWithKeys(fn ($u) => [(string) $u->id => trim($u->first_name.' '.$u->last_name) ?: (string) $u->email])->all();

        return [
            'progress' => $p,
            'facts' => $facts,
            'spent' => $spent,
            'actions' => $events->where('kind', 'action')->reverse()->take(10)->values(),
            'attempts' => LeadProviderAttempt::query()->where('lead_id', $lead->id)->orderByDesc('id')->get(),
            'proofs' => \Modules\LeadManagement\Entities\LeadContactProof::query()->where('lead_id', $lead->id)->orderByDesc('id')->get(),
            'review' => LeadAiReview::query()->where('lead_id', $lead->id)->first(),
            'timeline' => array_reverse($this->evidence->timeline($lead, $p)),
            'risks' => $this->risks($lead, $p, $facts),
            'next' => $this->nextStepText($lead, $p),
            'upcoming' => $upcoming !== C::CLOSED ? $upcoming : null,
            'missing' => $missing,
            'names' => $names,
            'manager' => self::isManager(),
            'ai' => app(LeadAiInsightService::class)->enabled(),
        ];
    }

    public function initializeOpenLeads(int $limit = 200): int
    {
        $query = Lead::query()->where('lead_type', Lead::TYPE_CUSTOMER)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('lead_progress')->whereColumn('lead_progress.lead_id', 'leads.id'));
        app(LeadOpenStatusService::class)->restrictQueryToOpenLeads($query);
        $n = 0;
        foreach ($query->orderByDesc('id')->limit($limit)->get() as $lead) {
            if ($this->ensure($lead)) {
                $n++;
            }
        }

        return $n;
    }

    public function initializeClosedLeads(int $limit = 200): int
    {
        $query = Lead::query()->where('lead_type', Lead::TYPE_CUSTOMER)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('lead_progress')->whereColumn('lead_progress.lead_id', 'leads.id'));
        app(LeadOpenStatusService::class)->applyOpenClosedFilter($query, 'closed');
        $n = 0;
        foreach ($query->orderByDesc('id')->limit($limit)->get() as $lead) {
            if ($this->ensureClosed($lead)) {
                $n++;
            }
        }

        return $n;
    }

    public function sendFirstContactSlaAlerts(): int
    {
        $sla = (int) config('leadmanagement.progress.first_contact_sla_minutes', 15);
        $rows = LeadProgress::query()->where('step', C::NEW)->whereHas('lead')->with('lead')->limit(100)->get();
        $sent = 0;
        foreach ($rows as $p) {
            $lead = $p->lead;
            if (! $lead || $this->outcome($lead) !== null) {
                continue;
            }
            $received = $lead->date_time_of_lead_received ?? $lead->created_at;
            if (! $received || Carbon::parse($received)->gt(now()->subMinutes($sla))) {
                continue;
            }
            if ($this->evidence->facts($lead, $p)['first_contact_at']) {
                continue;
            }
            $already = LeadStepEvent::query()->where('lead_id', $lead->id)->where('kind', 'sla')->exists();
            if ($already) {
                continue;
            }
            LeadStepEvent::query()->create([
                'lead_id' => $lead->id,
                'kind' => 'sla',
                'step' => C::NEW,
                'title' => 'First contact SLA missed',
                'note' => 'No customer contact within '.$sla.' minutes.',
                'started_at' => now(),
                'status' => 'late',
                'actor_id' => $this->actor(),
            ]);
            $this->notifyUser($lead->handled_by, 'First contact SLA missed', 'Lead #'.$lead->id.' has no customer contact after '.$sla.' minutes.', route('admin.lead.show', $lead->id), 'sla-'.$lead->id);
            $sent++;
        }

        return $sent;
    }

    /**
     * Mandatory questions to answer before creating a booking for this lead.
     *
     * @return array{ready: bool, items: list<array<string, mixed>>, missing: list<array<string, mixed>>, fillable_missing: list<array<string, mixed>>, values: array<string, mixed>}
     */
    public function bookingQuestions(Lead $lead): array
    {
        $data = $this->customerData($lead);
        $progress = self::ready() ? $this->ensure($lead) : null;
        $hunt = app(LeadHuntingBoardService::class)->huntReadyFlags($data);
        $items = [];

        if (LeadBookingPhone::isForeignLeadPhone($lead->phone_number)) {
            $items[] = $this->bookedItem(
                'indian_phone',
                'Indian mobile number',
                LeadBookingPhone::indianNumber($lead) !== null,
                true,
                C::QUALIFY
            );
        }

        $items[] = $this->bookedItem('zone', 'Zone', ! empty($data['zone_id']), true, C::QUALIFY);
        $items[] = $this->bookedItem('area', 'Area', ! empty($data['area_id']) || ! empty($hunt['area']), true, C::QUALIFY);
        $items[] = $this->bookedItem('category', 'Category', ! empty($data['service_category']), true, C::QUALIFY);
        $items[] = $this->bookedItem('subcategory', 'Sub Category', ! empty($hunt['subcategory']), true, C::QUALIFY);
        $items[] = $this->bookedItem('datetime', 'Estimated Date Time of Service', ! empty($hunt['datetime']), true, C::QUALIFY);
        $items[] = $this->bookedItem('job_text', 'Job details', ! empty($hunt['job_text']), true, C::QUALIFY);

        if ($progress) {
            $items[] = $this->bookedItem('urgency', 'Urgency', ! empty($progress->urgency), true, C::QUALIFY);
            $hasAvailable = LeadProviderAttempt::query()
                ->where('lead_id', $lead->id)
                ->where('response', 'available')
                ->exists();
            $items[] = $this->bookedItem('available_provider', 'Available provider', $hasAvailable, false, C::FIND_PROVIDER);
            $items[] = $this->bookedItem('discussion_mode', 'Did the customer and provider talk about the job?', ! empty($progress->discussion_mode), true, C::DISCUSSION);
            $quoteNotNeeded = $this->progressQuoteNotNeeded($progress);
            $hasQuote = ! empty($progress->quoted_price) && ! $this->progressQuoteWaiting($progress);
            $priceSettled = $quoteNotNeeded || $hasQuote;
            $items[] = $this->bookedItem('price_quoted', 'Has the price been quoted?', $priceSettled, true, C::NEGOTIATION);
            if (! $quoteNotNeeded) {
                $items[] = $this->bookedItem('quoted_price', 'Quoted price', $hasQuote, true, C::NEGOTIATION);
            }
            if ($hasQuote) {
                $items[] = $this->bookedItem('price_agreed', 'Did the customer agree to this price?', (bool) $progress->price_agreed, true, C::NEGOTIATION);
                if (! $progress->price_agreed) {
                    $items[] = $this->bookedItem(
                        'customer_price_note',
                        'What did the customer say?',
                        $this->progressCustomerPriceNote($progress) !== '',
                        true,
                        C::NEGOTIATION
                    );
                }
            }
            $items[] = $this->bookedItem(
                'confirmation_amount',
                'Booking confirmation amount',
                $this->confirmationSettled($progress),
                false,
                C::CONFIRM
            );
        }

        return $this->bookingQuestionPayload($items, $data, $progress);
    }

    /**
     * Details required before a customer lead can be marked booked.
     *
     * @return array{ready: bool, items: list<array<string, mixed>>, missing: list<array<string, mixed>>, fillable_missing: list<array<string, mixed>>, values: array<string, mixed>}
     */
    public function bookedRequirements(Lead $lead): array
    {
        $questions = $this->bookingQuestions($lead);
        $items = $questions['items'];
        $bookingId = $this->linkedBookingId($lead);
        $items[] = $this->bookedItem('booking', 'Booking created for this lead', ! empty($bookingId), false);

        return $this->bookingQuestionPayload($items, $this->customerData($lead), self::ready() ? $this->ensure($lead) : null);
    }

    public function bookingQuestionsMessage(array $questions): string
    {
        $labels = array_values(array_filter(array_map(
            fn (array $item) => (string) ($item['label'] ?? ''),
            $questions['missing'] ?? []
        )));
        if ($labels === []) {
            return '';
        }

        foreach ($questions['items'] ?? [] as $item) {
            if (($item['key'] ?? '') === 'price_agreed' && empty($item['ok'])) {
                $noteItem = collect($questions['items'] ?? [])->firstWhere('key', 'customer_price_note');
                if ($noteItem && ! empty($noteItem['ok'])) {
                    return 'The customer did not agree to the price. Keep negotiating, or cancel the lead.';
                }
            }
        }

        $missingKeys = array_column($questions['missing'] ?? [], 'key');
        if ($missingKeys === ['indian_phone']) {
            return 'This lead uses a foreign number. Enter an Indian mobile number to create the booking.';
        }
        $priceOnlyMissing = $missingKeys !== [] && array_diff($missingKeys, ['price_quoted', 'quoted_price', 'price_agreed', 'customer_price_note', 'confirmation_amount']) === [];
        if ($priceOnlyMissing && (in_array('price_quoted', $missingKeys, true) || in_array('quoted_price', $missingKeys, true))) {
            return 'The price is not quoted yet. Enter the quote, then ask whether the customer agreed.';
        }
        if ($missingKeys === ['confirmation_amount']) {
            return 'Collect the booking confirmation amount, then create the booking.';
        }

        return 'Finish the current lead step first: '.implode(', ', $labels).'.';
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $data
     * @return array{ready: bool, items: list<array<string, mixed>>, missing: list<array<string, mixed>>, fillable_missing: list<array<string, mixed>>, progress_ready: bool, quote_optional: bool, values: array<string, mixed>}
     */
    private function bookingQuestionPayload(array $items, array $data, mixed $progress): array
    {
        $missing = array_values(array_filter($items, fn (array $item) => empty($item['ok'])));
        $fillableMissing = array_values(array_filter($missing, fn (array $item) => ! empty($item['fillable'])));

        $estLocal = '';
        if (! empty($data['estimated_service_at'])) {
            try {
                $estLocal = Carbon::parse($data['estimated_service_at'])->format('Y-m-d\TH:i');
            } catch (\Throwable) {
                $estLocal = '';
            }
        }

        return [
            'ready' => $missing === [],
            'items' => $items,
            'missing' => $missing,
            'fillable_missing' => $fillableMissing,
            'progress_ready' => (bool) $progress,
            'quote_optional' => false,
            'values' => [
                'zone_id' => (string) ($data['zone_id'] ?? ''),
                'area_id' => (string) ($data['area_id'] ?? ''),
                'service_category' => (string) ($data['service_category'] ?? ''),
                'service_subcategory' => (string) ($data['service_subcategory'] ?? ''),
                'estimated_service_at' => $estLocal,
                'service_description' => (string) ($data['service_description'] ?? ''),
                'urgency' => (string) ($progress?->urgency ?? ''),
                'discussion_mode' => (string) ($progress?->discussion_mode ?? ''),
                'quoted_price' => $progress && $progress->quoted_price && ! $this->progressQuoteWaiting($progress) ? (string) (float) $progress->quoted_price : '',
                'customer_budget' => $progress && $progress->customer_budget ? (string) (float) $progress->customer_budget : '',
                'budget_unknown' => (bool) ($progress?->budget_unknown),
                'price_agreed' => (bool) ($progress?->price_agreed),
                'customer_price_note' => $this->progressCustomerPriceNote($progress),
                'no_quote' => false,
                'price_quoted' => $this->progressQuoteNotNeeded($progress) || ! empty($progress?->quoted_price)
                    ? '1'
                    : (($this->progressQuotesAfterVisit($progress) || $this->progressHasNoQuote($progress)) ? '0' : '1'),
                'indian_booking_phone' => (string) ($data['indian_booking_phone'] ?? ''),
            ],
        ];
    }

    /**
     * Save details submitted while answering the create-booking questions.
     *
     * @param  array<string, mixed>  $input
     */
    public function applyBookedDetails(Lead $lead, array $input): void
    {
        $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
        $data = ($history && is_array($history->data)) ? $history->data : [];
        $changed = false;

        foreach ([
            'zone_id',
            'service_category',
            'service_subcategory',
            'estimated_service_at',
            'service_description',
        ] as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }
            $value = is_string($input[$field]) ? trim($input[$field]) : $input[$field];
            if ($field === 'service_description') {
                $value = app(\Modules\LeadManagement\Services\LeadCreateJobFillService::class)->cleanJobText($value);
            }
            if ($value === null || $value === '') {
                continue;
            }
            if ((string) ($data[$field] ?? '') !== (string) $value) {
                $data[$field] = $value;
                $changed = true;
            }
        }

        if (array_key_exists('area_id', $input) && $input['area_id'] !== null && $input['area_id'] !== '') {
            $areaId = CustomerLeadArea::resolveId($input['area_id'], $data['zone_id'] ?? null);
            if ($areaId !== null && (string) ($data['area_id'] ?? '') !== (string) $areaId) {
                $data['area_id'] = $areaId;
                $changed = true;
            }
        }

        if ($changed) {
            if ($history) {
                $history->update(['data' => $data]);
            } else {
                LeadTypeHistory::create([
                    'lead_id' => $lead->id,
                    'type' => Lead::TYPE_CUSTOMER,
                    'data' => $data,
                    'created_by' => Auth::id(),
                ]);
            }
        }

        if (array_key_exists('indian_booking_phone', $input) && trim((string) $input['indian_booking_phone']) !== '') {
            LeadBookingPhone::saveIndianNumber($lead, (string) $input['indian_booking_phone']);
        }

        $progress = $this->ensure($lead);
        if (! $progress) {
            return;
        }

        $fill = [];
        if (! empty($input['progress_urgency']) && isset(C::URGENCY[$input['progress_urgency']])) {
            $fill['urgency'] = $input['progress_urgency'];
        }
        if (! empty($input['progress_discussion_mode']) && isset(C::DISCUSSION_MODES[$input['progress_discussion_mode']])) {
            $fill['discussion_mode'] = $input['progress_discussion_mode'];
        }
        $priceQuoted = null;
        if (array_key_exists('progress_price_quoted', $input) && $input['progress_price_quoted'] !== null && $input['progress_price_quoted'] !== '') {
            $priceQuoted = filter_var($input['progress_price_quoted'], FILTER_VALIDATE_BOOLEAN);
        } elseif (array_key_exists('progress_no_quote', $input) && $input['progress_no_quote'] !== null && $input['progress_no_quote'] !== '') {
            $priceQuoted = ! filter_var($input['progress_no_quote'], FILTER_VALIDATE_BOOLEAN);
        }
        if ($priceQuoted !== null && Schema::hasColumn('lead_progress', 'no_quote')) {
            $fill['no_quote'] = false;
        }
        if ($priceQuoted === false) {
            $fill['quoted_price'] = null;
            $fill['price_agreed'] = false;
            if (Schema::hasColumn('lead_progress', 'customer_price_note')) {
                $fill['customer_price_note'] = null;
            }
            if (Schema::hasColumn('lead_progress', 'quote_after_visit')) {
                $fill['quote_after_visit'] = true;
            }
        }
        if ($priceQuoted !== false && array_key_exists('progress_quoted_price', $input) && $input['progress_quoted_price'] !== null && $input['progress_quoted_price'] !== '') {
            $fill['quoted_price'] = round((float) $input['progress_quoted_price'], 2);
            if (empty($progress->price_component)) {
                $fill['price_component'] = 'total';
            }
            if (Schema::hasColumn('lead_progress', 'no_quote')) {
                $fill['no_quote'] = false;
            }
            if (Schema::hasColumn('lead_progress', 'quote_after_visit')) {
                $fill['quote_after_visit'] = false;
            }
            if (Schema::hasColumn('lead_progress', 'quote_not_needed')) {
                $fill['quote_not_needed'] = false;
            }
        }
        if (! empty($input['progress_budget_unknown'])) {
            $fill['customer_budget'] = null;
            $fill['budget_unknown'] = true;
        } elseif (array_key_exists('progress_customer_budget', $input) && $input['progress_customer_budget'] !== null && $input['progress_customer_budget'] !== '') {
            $fill['customer_budget'] = round((float) $input['progress_customer_budget'], 2);
            $fill['budget_unknown'] = false;
        }
        if ($priceQuoted !== false && array_key_exists('progress_price_agreed', $input) && $input['progress_price_agreed'] !== null && $input['progress_price_agreed'] !== '') {
            $agreed = filter_var($input['progress_price_agreed'], FILTER_VALIDATE_BOOLEAN);
            $fill['price_agreed'] = $agreed;
            if ($agreed && Schema::hasColumn('lead_progress', 'customer_price_note')) {
                $fill['customer_price_note'] = null;
            }
        }
        if ($priceQuoted !== false && array_key_exists('progress_customer_price_note', $input) && Schema::hasColumn('lead_progress', 'customer_price_note')) {
            $note = trim((string) ($input['progress_customer_price_note'] ?? ''));
            $fill['customer_price_note'] = $note !== '' ? $note : null;
        }
        if (! empty($fill['quoted_price']) && empty($progress->quoted_by)) {
            $fill['quoted_by'] = $this->inferredQuotedBy($fill['discussion_mode'] ?? $progress->discussion_mode, false);
        }
        if ($fill !== []) {
            $progress->fill($fill)->save();
            $this->autoAdvance($lead->fresh() ?? $lead, $progress->fresh() ?? $progress);
        }
    }

    private function progressHasNoQuote(mixed $progress): bool
    {
        if (! $progress || ! Schema::hasColumn('lead_progress', 'no_quote')) {
            return false;
        }

        return (bool) $progress->no_quote;
    }

    public function progressQuotesAfterVisit(mixed $progress): bool
    {
        if (! $progress || ! Schema::hasColumn('lead_progress', 'quote_after_visit')) {
            return false;
        }

        return (bool) $progress->quote_after_visit && empty($progress->quoted_price);
    }

    public function progressQuoteNotNeeded(mixed $progress): bool
    {
        if (! $progress || ! Schema::hasColumn('lead_progress', 'quote_not_needed')) {
            return false;
        }

        return (bool) $progress->quote_not_needed;
    }

    public function progressQuoteWaiting(mixed $progress): bool
    {
        if (! $progress || $this->progressQuoteNotNeeded($progress)) {
            return false;
        }
        if ($this->progressHasNoQuote($progress)) {
            return true;
        }
        if (! empty($progress->quoted_price)) {
            return false;
        }

        return $this->progressQuotesAfterVisit($progress);
    }

    public function progressCustomerPriceNote(mixed $progress): string
    {
        if (! $progress || ! Schema::hasColumn('lead_progress', 'customer_price_note')) {
            return '';
        }

        return trim((string) ($progress->customer_price_note ?? ''));
    }

    public function inferredQuotedBy(?string $discussionMode, bool $afterVisit = false): string
    {
        if ($afterVisit || $discussionMode === 'site_visit') {
            return 'provider_visit';
        }
        if ($discussionMode === 'not_needed') {
            return 'staff';
        }

        return 'provider_call';
    }

    /**
     * @return array{key: string, label: string, ok: bool, fillable: bool, step: string}
     */
    private function bookedItem(string $key, string $label, bool $ok, bool $fillable = true, string $step = ''): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'ok' => $ok,
            'fillable' => $fillable,
            'step' => $step !== '' ? $step : C::QUALIFY,
        ];
    }
}
