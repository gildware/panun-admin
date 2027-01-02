<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadComment;
use Modules\LeadManagement\Entities\LeadContactProof;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Entities\LeadProviderAttempt;
use Modules\LeadManagement\Entities\LeadStepEvent;
use Modules\LeadManagement\Entities\OmniDimensionCallDispatch;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Entities\Source;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;

class LeadEvidenceService
{
    /** @var array<int, Collection> */
    private array $messages = [];

    public function followups(Lead $lead, bool $inWindow = false): Collection
    {
        $query = LeadFollowup::query()->where('lead_id', $lead->id)
            ->where(fn ($q) => $q->whereNull('followup_status')->orWhere('followup_status', '!=', LeadFollowup::STATUS_RESCHEDULE));
        if ($inWindow) {
            $start = $this->windowStart($lead);
            $query->where(fn ($q) => $q->where('followup_at', '>=', $start)->orWhere(fn ($q2) => $q2->whereNull('followup_at')->where('created_at', '>=', $start)));
        }

        return $query->orderBy('followup_at')->orderBy('id')->get();
    }

    public function superfoneByFollowup(Lead $lead): Collection
    {
        return SuperfoneCall::query()->where('lead_id', $lead->id)->whereNotNull('lead_followup_id')->get()->keyBy('lead_followup_id');
    }

    public function windowStart(Lead $lead): Carbon
    {
        $at = $lead->date_time_of_lead_received ?? $lead->created_at ?? now();

        return Carbon::parse($at)->subDay();
    }

    public function messages(Lead $lead, ?Carbon $until = null): Collection
    {
        $key = (int) $lead->id;
        if (isset($this->messages[$key])) {
            return $this->messages[$key];
        }

        $digits = array_filter([PartyPhoneDirectory::normalizeDigits($lead->phone_number)]);
        try {
            $digits = array_merge($digits, PartyAlternatePhone::query()
                ->whereIn('owner_type', PartyAlternatePhone::leadOwnerTypes())
                ->where('owner_id', (string) $lead->id)->pluck('phone_digits')->all());
        } catch (\Throwable) {
        }
        $phones = [];
        foreach (array_unique($digits) as $d) {
            $phones = array_merge($phones, PartyPhoneDirectory::storedPhoneKeys((string) $d));
        }
        if ($phones === []) {
            return $this->messages[$key] = collect();
        }

        try {
            $tz = (string) config('whatsappmodule.message_timezone', config('app.timezone'));
            $query = WhatsAppMessage::query()->withoutGlobalScope('social_inbox_channel')
                ->whereIn('channel', ['whatsapp', 'instagram', 'facebook'])
                ->whereIn('phone', array_values(array_unique($phones)))
                ->where('created_at', '>=', $this->windowStart($lead)->timezone($tz)->format('Y-m-d H:i:s'));
            if ($until) {
                $query->where('created_at', '<=', $until->copy()->addDay()->timezone($tz)->format('Y-m-d H:i:s'));
            }
            $rows = $query->orderByDesc('id')->limit(150)
                ->get(['id', 'channel', 'message_text', 'direction', 'message_type', 'sent_by', 'sent_by_id', 'created_at'])
                ->reverse()->values();
            $appTz = (string) config('app.timezone');
            if ($tz !== $appTz) {
                foreach ($rows as $row) {
                    $raw = (string) $row->getRawOriginal('created_at');
                    if ($raw !== '') {
                        $row->created_at = Carbon::parse($raw, $tz)->timezone($appTz);
                    }
                }
            }
        } catch (\Throwable) {
            $rows = collect();
        }

        return $this->messages[$key] = $rows;
    }

    public function isCustomerFollowup(LeadFollowup $f): bool
    {
        if ($f->isConferenceCall()) {
            $parts = $f->conferenceParticipantList();

            return $parts === [] || in_array('customer', array_column($parts, 'type'), true);
        }

        return in_array($f->called_party_type, [null, '', LeadFollowup::CALLED_PARTY_CUSTOMER], true);
    }

    public function isConnected(LeadFollowup $f, ?SuperfoneCall $call): bool
    {
        if ($call) {
            $status = $call->wrapup_call_status;
            if ($status) {
                return $status === CallWrapupService::CALL_STATUS_CONNECTED;
            }

            return $call->outcome === 'answered';
        }
        if ($f->call_status) {
            return $f->call_status === CallWrapupService::CALL_STATUS_CONNECTED;
        }

        return $f->hasRecording();
    }

    /**
     * @return array{proof: bool, proof_sources: list<string>, customer_attempts: int, connected_calls: int, providers_tried: int, first_contact_at: ?Carbon}
     */
    public function facts(Lead $lead, ?LeadProgress $progress = null): array
    {
        $followups = $this->followups($lead, true);
        $calls = $this->superfoneByFollowup($lead);
        $attempts = 0;
        $connected = 0;
        $recorded = 0;
        $first = null;
        $callHours = [];
        $providers = [];

        foreach ($followups as $f) {
            $call = $calls->get($f->id);
            $isCustomer = $this->isCustomerFollowup($f);
            if ($f->called_party_type === LeadFollowup::CALLED_PARTY_PROVIDER || $f->called_provider_id) {
                $k = $f->called_provider_id ?: mb_strtolower(trim((string) ($f->called_number ?: $f->called_name)));
                if ($k !== '') {
                    $providers[(string) $k] = true;
                }
            }
            foreach ($f->conferenceParticipantList() as $p) {
                if (($p['type'] ?? '') === 'provider') {
                    $k = ($p['id'] ?? null) ?: mb_strtolower(trim((string) (($p['phone'] ?? '') ?: ($p['name'] ?? ''))));
                    if ($k !== '') {
                        $providers[(string) $k] = true;
                    }
                }
            }
            if (! $isCustomer) {
                continue;
            }
            $direction = strtolower((string) ($call?->direction ?? $f->call_direction ?? ''));
            $isConnected = $this->isConnected($f, $call);
            if ($direction !== 'inbound' || $isConnected) {
                $attempts++;
                $tried = $f->followup_at ?? $f->created_at;
                if ($tried && (! $first || $tried->lt($first))) {
                    $first = Carbon::parse($tried);
                }
                $callHours[Carbon::parse($f->followup_at ?? $f->created_at)->format('YmdH')] = true;
            }
            if ($isConnected) {
                $connected++;
                if ($call || $f->hasRecording()) {
                    $recorded++;
                }
                $at = $f->followup_at ?? $f->created_at;
                if ($at && (! $first || $at->lt($first))) {
                    $first = Carbon::parse($at);
                }
            }
        }

        $messages = $this->messages($lead, $progress?->closed_at);
        $inbound = $messages->where('direction', 'IN');
        $staffOut = $messages->filter(fn ($m) => $m->direction === 'OUT' && Lead::assigneeIsHuman($m->sent_by_id ? (string) $m->sent_by_id : null));
        $superfone = $this->superfoneInWindow($lead, $progress?->closed_at);
        foreach ($superfone as $call) {
            if ($call->lead_followup_id && $calls->has($call->lead_followup_id)) {
                continue;
            }
            $attempts++;
            $at = $call->created_at ? Carbon::parse($call->created_at) : null;
            if ($at && (! $first || $at->lt($first))) {
                $first = $at;
            }
            if ($call->wrapup_call_status === CallWrapupService::CALL_STATUS_CONNECTED || $call->outcome === 'answered') {
                $connected++;
                $recorded++;
            }
        }
        $omni = $this->omniInWindow($lead, $progress?->closed_at);
        if ($omni->isNotEmpty()) {
            $attempts += $omni->count();
            $at = Carbon::parse($omni->first()->created_at);
            if (! $first || $at->lt($first)) {
                $first = $at;
            }
        }
        // Each hour of staff messaging without a call in that hour counts as one attempt.
        $attempts += $staffOut->map(fn ($m) => Carbon::parse($m->created_at)->format('YmdH'))->unique()->reject(fn ($h) => isset($callHours[$h]))->count();
        if ($staffOut->isNotEmpty()) {
            $at = Carbon::parse($staffOut->first()->created_at);
            if (! $first || $at->lt($first)) {
                $first = $at;
            }
        }
        if ($inbound->isNotEmpty()) {
            $at = Carbon::parse($inbound->first()->created_at);
            if (! $first || $at->lt($first)) {
                $first = $at;
            }
        }

        $proofs = LeadContactProof::query()->where('lead_id', $lead->id)->count();
        $attempts += $proofs;

        $sources = [];
        if ($recorded > 0) {
            $sources[] = 'Recorded customer call';
        }
        if ($lead->hasInitialCallRecording()) {
            $sources[] = 'Initial call recording';
        }
        if ($inbound->isNotEmpty()) {
            $channels = $inbound->pluck('channel')->filter()->unique()->map(fn ($c) => ucfirst((string) $c))->implode(', ');
            $sources[] = ($channels !== '' ? $channels : 'WhatsApp').' chat';
        }
        if ($superfone->isNotEmpty()) {
            $sources[] = 'Superfone call';
        }
        if ($omni->isNotEmpty()) {
            $sources[] = 'AI voice call';
        }
        if ($proofs > 0) {
            $sources[] = 'Uploaded proof';
        }

        foreach (LeadProviderAttempt::query()->where('lead_id', $lead->id)->get() as $a) {
            $providers[(string) ($a->provider_id ?: mb_strtolower(trim($a->provider_name)))] = true;
        }

        return [
            'proof' => $sources !== [],
            'proof_sources' => $sources,
            'customer_attempts' => $attempts,
            'connected_calls' => $connected,
            'providers_tried' => count($providers),
            'first_contact_at' => $first,
            'connected_customer' => $connected > 0 || $inbound->isNotEmpty() || $proofs > 0,
            'superfone_calls' => $superfone->count(),
            'off_platform' => $proofs > 0,
        ];
    }

    public function phoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        return strlen($digits) >= 10 ? substr($digits, -10) : $digits;
    }

    /** @return Collection<int, SuperfoneCall> */
    public function superfoneInWindow(Lead $lead, $until = null): Collection
    {
        if (! Schema::hasTable('superfone_calls')) {
            return collect();
        }
        $digits = $this->phoneDigits($lead->phone_number);
        $start = $this->windowStart($lead);
        $query = SuperfoneCall::query()->where(function ($q) use ($lead, $digits) {
            if ($lead->id) {
                $q->where('lead_id', $lead->id);
            }
            if ($digits !== '') {
                $method = $lead->id ? 'orWhere' : 'where';
                $q->{$method}('customer_phone_digits', $digits)->orWhere('customer_phone_digits', 'like', '%'.$digits);
            } elseif (! $lead->id) {
                $q->whereRaw('0 = 1');
            }
        })->where('created_at', '>=', $start);
        if ($until) {
            $query->where('created_at', '<=', Carbon::parse($until)->addDay());
        }

        return $query->orderBy('id')->get();
    }

    /** @return Collection<int, OmniDimensionCallDispatch> */
    public function omniInWindow(Lead $lead, $until = null): Collection
    {
        if (! Schema::hasTable('omnidimension_call_dispatches')) {
            return collect();
        }
        $digits = $this->phoneDigits($lead->phone_number);
        if ($digits === '') {
            return collect();
        }
        $query = OmniDimensionCallDispatch::query()
            ->where('to_number_e164', 'like', '%'.$digits)
            ->where('created_at', '>=', $this->windowStart($lead));
        if ($until) {
            $query->where('created_at', '<=', Carbon::parse($until)->addDay());
        }

        return $query->orderBy('id')->get();
    }

    public function sourceRequiresCall(Lead $lead): bool
    {
        $name = strtolower(trim((string) ($lead->source?->name ?? Source::query()->whereKey($lead->source_id)->value('name'))));

        return $name !== '' && (str_contains($name, '8899881555') || str_contains($name, 'call ('));
    }

    /**
     * Proof that already exists for a phone before a lead row is created.
     *
     * @return array{proof: bool, superfone: int, sources: list<string>}
     */
    public function phoneProof(string $phone, $receivedAt = null): array
    {
        $lead = new Lead([
            'phone_number' => $phone,
            'date_time_of_lead_received' => $receivedAt ?: now(),
        ]);
        $lead->created_at = $receivedAt ?: now();
        $sources = [];
        $superfone = $this->superfoneInWindow($lead)->count();
        if ($superfone > 0) {
            $sources[] = 'Superfone call';
        }
        if ($this->messages($lead)->where('direction', 'IN')->isNotEmpty()) {
            $sources[] = 'Inbox chat';
        }
        if ($this->omniInWindow($lead)->isNotEmpty()) {
            $sources[] = 'AI voice call';
        }

        return ['proof' => $sources !== [], 'superfone' => $superfone, 'sources' => $sources];
    }

    /**
     * @return list<array{ref: string, at: Carbon, type: string, title: string, body: string, url: ?string}>
     */
    public function timeline(Lead $lead, ?LeadProgress $progress = null, bool $full = false): array
    {
        $items = [];
        $add = function (string $ref, $at, string $type, string $title, ?string $body, ?string $url = null) use (&$items) {
            $items[] = [
                'ref' => $ref,
                'at' => Carbon::parse($at ?? now()),
                'type' => $type,
                'title' => $title,
                'body' => trim((string) $body),
                'url' => $url,
            ];
        };

        $add('L'.$lead->id, $lead->date_time_of_lead_received ?? $lead->created_at, 'lead', 'Lead received',
            $full && $lead->initial_call_recording_transcript ? $lead->initial_call_recording_transcript : ($lead->initial_call_recording_summary ?: $lead->remarks),
            $lead->hasInitialCallRecording() ? $lead->initial_call_recording_url : null);

        $calls = $this->superfoneByFollowup($lead);
        foreach ($this->followups($lead) as $f) {
            $call = $calls->get($f->id);
            $party = $f->isConferenceCall() ? 'Conference' : ($f->called_party_type === 'provider' ? 'Provider' : 'Customer');
            $who = $f->called_party_type === 'provider' && $f->called_name ? ' ('.$f->called_name.')' : '';
            $channel = $f->contact_channel === 'whatsapp' ? 'WhatsApp follow-up' : 'call';
            $state = $f->contact_channel === 'whatsapp' ? '' : ($this->isConnected($f, $call) ? ' · connected' : ' · not connected');
            $body = $full && $f->recording_transcript
                ? trim($f->recording_transcript."\nStaff note: ".$f->remarks)
                : trim(implode("\n", array_unique(array_filter([$f->recording_summary, $f->remarks]))));
            $phone = $this->phoneDigits($call?->customer_phone_digits ?: ($f->called_number ?: $lead->phone_number));
            if ($phone !== '') {
                $body = trim('Customer phone '.$phone.($body !== '' ? "\n".$body : ''));
            }
            $add('F'.$f->id, $f->followup_at ?? $f->created_at, 'call', trim("$party$who $channel$state"), $body, $f->hasRecording() ? $f->recording_url : null);
        }

        foreach ($this->messages($lead, $progress?->closed_at) as $m) {
            $from = $m->direction === 'IN' ? 'Customer' : ($m->sent_by_id ? 'Staff' : ((string) $m->sent_by ?: 'System'));
            $text = trim((string) $m->message_text) ?: '['.($m->message_type ?: 'media').']';
            $channel = ucfirst((string) ($m->channel ?: 'whatsapp'));
            $add('W'.$m->id, $m->created_at, 'whatsapp', $channel.' · '.$from, $text);
        }

        foreach (LeadComment::query()->where('lead_id', $lead->id)->get() as $c) {
            $add('C'.$c->id, $c->created_at, 'comment', 'Comment', $c->body);
        }
        foreach (LeadProviderAttempt::query()->where('lead_id', $lead->id)->get() as $a) {
            $call = $a->call_status ? 'Call: '.C::callResponseLabel($a->call_status).' · ' : '';
            $add('P'.$a->id, $a->created_at, 'provider', 'Provider tried · '.$a->provider_name,
                $call.C::providerResponseLabel($a->response).($a->next_available_at ? ' · Next available '.$a->next_available_at->format('d M, h:i A') : '').($a->quote ? ' · ₹'.number_format((float) $a->quote) : '').($a->note ? ' · '.$a->note : ''));
        }
        foreach (LeadContactProof::query()->where('lead_id', $lead->id)->get() as $p) {
            $add('X'.$p->id, $p->created_at, 'proof', 'Other contact · '.C::label(C::PROOF_CHANNELS, $p->channel).' · '.$p->whoLabel(),
                $full ? $p->extracted_text : mb_substr((string) $p->extracted_text, 0, 300),
                route('admin.lead.progress.proof.show', $p->id));
        }
        foreach (LeadStepEvent::query()->where('lead_id', $lead->id)->where('kind', 'step')->get() as $e) {
            $add('S'.$e->id, $e->started_at, 'step', 'Step · '.$e->title, $e->note);
        }

        usort($items, fn ($a, $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());

        return $items;
    }
}
