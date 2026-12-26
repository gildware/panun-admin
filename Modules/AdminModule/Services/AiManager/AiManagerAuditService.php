<?php

namespace Modules\AdminModule\Services\AiManager;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\ProviderManagement\Entities\Provider;

class AiManagerAuditService
{
    public function __construct(
        private readonly LeadOpenStatusService $openLeads,
        private readonly AiManagerNotifier $notifier,
        private readonly AiManagerCatalogRules $catalog,
    ) {}

    /**
     * @return array{found: int, resolved: int, rules: int, duration_ms?: int, dry_run?: bool, matches?: array<string, int>}
     */
    public function run(?string $tier = null, bool $dryRun = false, ?string $onlyRule = null): array
    {
        AiManagerSettings::apply();

        if (! config('ai_manager.enabled') || ! Schema::hasTable('ai_manager_findings')) {
            return ['found' => 0, 'resolved' => 0, 'rules' => 0];
        }

        $started = microtime(true);
        $found = 0;
        $resolved = 0;
        $rulesRun = 0;
        $matches = [];
        $slowMs = (int) config('ai_manager.audit.slow_ms', 20000);

        foreach (config('ai_manager.rules', []) as $ruleKey => $rule) {
            if ($onlyRule !== null && $onlyRule !== '' && $ruleKey !== $onlyRule) {
                continue;
            }
            if (! ($rule['enabled'] ?? false) && $onlyRule === null) {
                continue;
            }
            $ruleTier = (string) ($rule['tier'] ?? 'standard');
            if ($tier !== null && $tier !== '' && $tier !== 'all' && $ruleTier !== $tier) {
                continue;
            }

            $ruleStarted = microtime(true);
            try {
                $drafts = $this->detect($ruleKey, $rule);
                $matches[$ruleKey] = count($drafts);
                if ($dryRun) {
                    $found += count($drafts);
                    $rulesRun++;
                    continue;
                }
                $seen = [];
                foreach ($drafts as $draft) {
                    $this->upsert($draft);
                    $seen[] = $draft->fingerprint();
                    $found++;
                }
                $closed = $this->resolveMissing($ruleKey, $seen);
                $resolved += $closed;
                $rulesRun++;
                $duration = (int) ((microtime(true) - $ruleStarted) * 1000);
                DB::table('ai_manager_runs')->insert([
                    'rule_key' => $ruleKey,
                    'found' => count($drafts),
                    'resolved' => $closed,
                    'duration_ms' => $duration,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($duration >= $slowMs) {
                    \Illuminate\Support\Facades\Log::channel('ai_manager')->warning('AI Manager rule was slow', [
                        'rule' => $ruleKey,
                        'duration_ms' => $duration,
                    ]);
                    $this->notifier->notifyOps($ruleKey, 'slow', $duration.' ms');
                }
            } catch (\Throwable $e) {
                DB::table('ai_manager_runs')->insert([
                    'rule_key' => $ruleKey,
                    'found' => 0,
                    'resolved' => 0,
                    'duration_ms' => (int) ((microtime(true) - $ruleStarted) * 1000),
                    'error' => substr($e->getMessage(), 0, 500),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                \Illuminate\Support\Facades\Log::channel('ai_manager')->error('AI Manager rule failed', [
                    'rule' => $ruleKey,
                    'error' => $e->getMessage(),
                ]);
                $this->notifier->notifyOps($ruleKey, 'failed', substr($e->getMessage(), 0, 180));
            }
        }

        $duration = (int) ((microtime(true) - $started) * 1000);
        \Illuminate\Support\Facades\Log::channel('ai_manager')->info('AI Manager audit finished', [
            'tier' => $tier ?: 'all',
            'dry_run' => $dryRun,
            'found' => $found,
            'resolved' => $resolved,
            'rules' => $rulesRun,
            'duration_ms' => $duration,
        ]);

        return [
            'found' => $found,
            'resolved' => $resolved,
            'rules' => $rulesRun,
            'duration_ms' => $duration,
            'dry_run' => $dryRun,
            'matches' => $matches,
        ];
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function detect(string $ruleKey, array $rule): array
    {
        return match ($ruleKey) {
            'lead.no_followup' => $this->leadsNoFollowup($ruleKey, $rule),
            'lead.followup_overdue' => $this->leadsFollowupOverdue($ruleKey, $rule),
            'lead.never_contacted' => $this->leadsNeverContacted($ruleKey, $rule),
            'lead.unassigned' => $this->leadsUnassigned($ruleKey, $rule),
            'lead.customer_missing_fields' => $this->customerLeadsMissingFields($ruleKey, $rule),
            'lead.booked_without_booking' => $this->leadsBookedWithoutBooking($ruleKey, $rule),
            'provider.onboarding_pending' => $this->providersPending($ruleKey, $rule),
            'call.awaiting_callback' => $this->callsAwaitingCallback($ruleKey, $rule),
            'call.unlinked' => $this->callsUnlinked($ruleKey, $rule),
            'booking.accepted_past_schedule' => $this->bookingsAcceptedPast($ruleKey, $rule),
            'booking.followup_overdue' => $this->bookingFollowupsOverdue($ruleKey, $rule),
            'whatsapp.draft_stale' => $this->whatsappDrafts($ruleKey, $rule),
            'whatsapp.old_drafts' => $this->whatsappOldDrafts($ruleKey, $rule),
            default => $this->catalog->detect($ruleKey, $rule),
        };
    }

    private function openLeadQuery()
    {
        $query = Lead::query();
        $this->openLeads->restrictQueryToOpenLeads($query);

        return $query;
    }

    private function humanOwner(?string $handledBy): ?string
    {
        return Lead::assigneeIsHuman($handledBy) ? trim((string) $handledBy) : null;
    }

    private function leadUrl(Lead $lead): string
    {
        return route('admin.lead.show', $lead->id);
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsNoFollowup(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->openLeadQuery()->whereNull('next_followup_at')->limit(300)->get() as $lead) {
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'This open lead has no next follow-up date, so nobody is reminded to contact them.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsFollowupOverdue(string $key, array $rule): array
    {
        $hours = (int) ($rule['hours'] ?? 1);
        $drafts = [];
        $criticalHours = (int) ($rule['critical_hours'] ?? 24);
        foreach ($this->openLeadQuery()->whereNotNull('next_followup_at')->where('next_followup_at', '<', now()->subHours($hours))->limit(300)->get() as $lead) {
            $due = Carbon::parse($lead->next_followup_at)->timezone(config('app.timezone'))->format('d M Y, g:i A');
            $severity = Carbon::parse($lead->next_followup_at)->lt(now()->subHours($criticalHours)) ? 'critical' : null;
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'The follow-up was due '.$due.' and has not been done.', null, $severity);
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsNeverContacted(string $key, array $rule): array
    {
        $hours = (int) ($rule['hours'] ?? 24);
        $drafts = [];
        $leads = $this->openLeadQuery()
            ->where('date_time_of_lead_received', '<', now()->subHours($hours))
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('lead_followups')->whereColumn('lead_followups.lead_id', 'leads.id')->where('followup_status', 'taken'))
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('superfone_calls')->whereColumn('superfone_calls.lead_id', 'leads.id')->where('outcome', 'answered'))
            ->limit(300)
            ->get();

        foreach ($leads as $lead) {
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'This lead has been open for more than '.$hours.' hours with no answered call and no logged follow-up.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsUnassigned(string $key, array $rule): array
    {
        $minutes = (int) ($rule['minutes'] ?? 30);
        $drafts = [];
        $leads = $this->openLeadQuery()
            ->where(function ($w) {
                $w->whereNull('handled_by')->orWhereIn('handled_by', ['', '0'])->orWhereRaw('LOWER(handled_by) = ?', ['ai']);
            })
            ->where('date_time_of_lead_received', '<', now()->subMinutes($minutes))
            ->limit(300)
            ->get();

        foreach ($leads as $lead) {
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'This open lead has had no human owner for more than '.$minutes.' minutes.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function customerLeadsMissingFields(string $key, array $rule): array
    {
        $drafts = [];
        $required = $rule['fields'] ?? ['zone_id', 'area_id', 'service_category', 'service_subcategory', 'estimated_service_at', 'service_description', 'remarks'];
        $labels = [
            'zone_id' => 'zone',
            'area_id' => 'area',
            'service_category' => 'service category',
            'service_subcategory' => 'sub-category',
            'estimated_service_at' => 'expected service date',
            'service_description' => 'job details',
            'remarks' => 'remarks',
        ];
        $leads = $this->openLeadQuery()->where('lead_type', 'customer')->limit(300)->get();
        foreach ($leads as $lead) {
            $data = DB::table('lead_type_histories')
                ->where('lead_id', $lead->id)
                ->where('type', 'customer')
                ->orderByDesc('id')
                ->value('data');
            $fields = is_string($data) ? (json_decode($data, true) ?: []) : [];
            $missing = [];
            foreach ((array) $required as $column) {
                $column = (string) $column;
                if ($column === 'remarks') {
                    $isMissing = trim((string) ($lead->remarks ?? '')) === '';
                } elseif ($column === 'service_description') {
                    $isMissing = trim((string) ($fields['service_description'] ?? '')) === ''
                        && trim((string) ($fields['service_name'] ?? '')) === '';
                } else {
                    $value = $fields[$column] ?? null;
                    $isMissing = is_string($value) ? trim($value) === '' : empty($value);
                }
                if ($isMissing) {
                    $missing[] = $labels[$column] ?? $column;
                }
            }
            if ($missing === []) {
                continue;
            }
            $focus = match (true) {
                in_array('zone', $missing, true) => 'zone_id',
                in_array('area', $missing, true) => 'area_id',
                in_array('service category', $missing, true) => 'service_category',
                in_array('sub-category', $missing, true) => 'service_subcategory',
                in_array('expected service date', $missing, true) => 'estimated_service_at',
                in_array('job details', $missing, true) => 'service_description',
                in_array('remarks', $missing, true) => 'remarks',
                default => 'estimated_service_at',
            };
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'Missing: '.implode(', ', $missing).'.', $focus);
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsBookedWithoutBooking(string $key, array $rule): array
    {
        $statusIds = DB::table('customer_lead_statuses')
            ->whereRaw('LOWER(base_type) IN (?, ?)', ['booked', 'completed'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($statusIds === []) {
            return [];
        }

        $drafts = [];
        $leads = Lead::query()->whereNull('deleted_at')->where('lead_type', 'customer')->limit(500)->get();
        foreach ($leads as $lead) {
            $data = DB::table('lead_type_histories')->where('lead_id', $lead->id)->where('type', 'customer')->orderByDesc('id')->value('data');
            $fields = is_string($data) ? (json_decode($data, true) ?: []) : [];
            if (! in_array((int) ($fields['customer_lead_status_id'] ?? 0), $statusIds, true)) {
                continue;
            }
            if (! empty($fields['booking_id'])) {
                continue;
            }
            $hasBooking = Booking::query()->where('lead_id', $lead->id)->exists();
            if ($hasBooking) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'The lead status says booked or completed, but no booking is linked.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function leadDraft(string $key, array $rule, Lead $lead, string $problem, ?string $focusKey = null, ?string $severity = null): FindingDraft
    {
        $name = trim((string) $lead->name) ?: 'Lead #'.$lead->id;

        return new FindingDraft(
            $key,
            $severity ?: (string) $rule['severity'],
            'lead',
            (string) $lead->id,
            $this->humanOwner($lead->handled_by),
            (string) $rule['title'],
            $name.' (#'.$lead->id.'): '.$problem,
            $rule['steps'],
            $this->leadUrl($lead),
            'Visit lead',
            AiManagerFocus::forRule($key, $focusKey),
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function providersPending(string $key, array $rule): array
    {
        $hours = (int) ($rule['hours'] ?? 48);
        $drafts = [];
        $rows = Provider::query()->where('is_approved', 2)->where('created_at', '<', now()->subHours($hours))->limit(200)->get();
        foreach ($rows as $provider) {
            $name = trim((string) $provider->company_name) ?: 'Provider';
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'provider',
                (string) $provider->id,
                null,
                (string) $rule['title'],
                $name.' has been waiting for review since '.Carbon::parse($provider->created_at)->format('d M Y').'.',
                $rule['steps'],
                route('admin.provider.onboarding_details', $provider->id),
                'Visit onboarding',
                AiManagerFocus::forRule($key),
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function callsAwaitingCallback(string $key, array $rule): array
    {
        $minutes = (int) ($rule['minutes'] ?? 30);
        $drafts = [];
        $criticalMinutes = (int) ($rule['critical_minutes'] ?? 120);
        $calls = SuperfoneCall::query()->awaitingCallback()->where('started_at', '<', now()->subMinutes($minutes))->limit(200)->get();
        foreach ($calls as $call) {
            $severity = $call->started_at && Carbon::parse($call->started_at)->lt(now()->subMinutes($criticalMinutes))
                ? 'critical'
                : (string) $rule['severity'];
            $drafts[] = new FindingDraft(
                $key,
                $severity,
                'call',
                (string) $call->id,
                $call->employee_user_id ? (string) $call->employee_user_id : null,
                (string) $rule['title'],
                'A missed call from '.($call->started_at ? Carbon::parse($call->started_at)->format('d M, g:i A') : 'earlier').' has no callback logged.',
                $rule['steps'],
                route('admin.calls.show', $call->id),
                'Visit call',
                AiManagerFocus::forRule($key),
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function callsUnlinked(string $key, array $rule): array
    {
        $highHours = max(1, (int) ($rule['high_hours'] ?? 2));
        $criticalHours = max($highHours, (int) ($rule['critical_hours'] ?? 24));

        $query = SuperfoneCall::query()
            ->whereNull('lead_id')
            ->whereNull('booking_id')
            ->where(fn ($w) => $w->whereNull('manual_unmatched')->orWhere('manual_unmatched', 0));

        if (Schema::hasColumn('superfone_calls', 'wrapup_skip_reason')) {
            $query->where(fn ($w) => $w->whereNull('wrapup_skip_reason')->orWhere('wrapup_skip_reason', ''));
        }

        $drafts = [];
        $calls = $query
            ->orderByDesc('started_at')
            ->limit(200)
            ->get();

        foreach ($calls as $call) {
            $refTime = $call->ended_at ?? $call->started_at ?? $call->created_at;
            $severity = (string) ($rule['severity'] ?? 'medium');
            if ($refTime) {
                $at = Carbon::parse($refTime);
                if ($at->lte(now()->subHours($criticalHours))) {
                    $severity = 'critical';
                } elseif ($at->lte(now()->subHours($highHours))) {
                    $severity = 'high';
                }
            }

            $problem = $call->provider_id
                ? 'This provider call is not linked to a customer lead or booking.'
                : 'This call is not linked to a lead or booking.';

            $drafts[] = new FindingDraft(
                $key,
                $severity,
                'call',
                (string) $call->id,
                $call->employee_user_id ? (string) $call->employee_user_id : null,
                (string) $rule['title'],
                $problem,
                $rule['steps'],
                route('admin.calls.show', $call->id),
                'Visit call',
                AiManagerFocus::forRule($key),
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsAcceptedPast(string $key, array $rule): array
    {
        $hours = (int) ($rule['hours'] ?? 2);
        $drafts = [];
        $bookings = Booking::query()->where('booking_status', 'accepted')->where('service_schedule', '<', now()->subHours($hours))->limit(200)->get();
        foreach ($bookings as $booking) {
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' is accepted but the scheduled time passed more than '.$hours.' hours ago.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingFollowupsOverdue(string $key, array $rule): array
    {
        $hours = (int) ($rule['hours'] ?? 1);
        $rows = DB::table('booking_followups')
            ->join('bookings', 'bookings.id', '=', 'booking_followups.booking_id')
            ->whereNull('bookings.deleted_at')
            ->whereIn('bookings.booking_status', ['pending', 'accepted', 'ongoing', 'on_hold'])
            ->where('booking_followups.status', 'scheduled')
            ->where('booking_followups.date', '<', now()->subHours($hours))
            ->limit(200)
            ->get(['booking_followups.id', 'booking_followups.booking_id', 'booking_followups.for', 'booking_followups.date', 'bookings.assignee_id', 'bookings.readable_id']);

        $drafts = [];
        foreach ($rows as $row) {
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'booking_followup',
                (string) $row->id,
                $row->assignee_id ? (string) $row->assignee_id : null,
                (string) $rule['title'],
                ($row->readable_id ?: 'Booking').': the '.($row->for ?: 'scheduled').' follow-up was due '.Carbon::parse($row->date)->format('d M, g:i A').'.',
                $rule['steps'],
                route('admin.booking.details', [$row->booking_id, 'web_page' => 'followups']),
                'Visit booking',
                AiManagerFocus::forRule($key),
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function bookingDraft(string $key, array $rule, Booking $booking, string $problem): FindingDraft
    {
        return new FindingDraft(
            $key,
            (string) $rule['severity'],
            'booking',
            (string) $booking->id,
            $booking->assignee_id ? (string) $booking->assignee_id : null,
            (string) $rule['title'],
            $problem,
            $rule['steps'],
            route('admin.booking.details', $booking->id),
            'Visit booking',
            AiManagerFocus::forRule($key),
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function whatsappDrafts(string $key, array $rule): array
    {
        if (! Schema::hasTable('whatsapp_bookings')) {
            return [];
        }
        $hours = (int) ($rule['hours'] ?? 2);
        $days = (int) ($rule['recent_days'] ?? 30);
        $rows = DB::table('whatsapp_bookings')
            ->whereIn('status', ['DRAFT', 'TENTATIVE_PENDING_HUMAN'])
            ->whereNull('system_booking_id')
            ->where('created_at', '<', now()->subHours($hours))
            ->where('created_at', '>=', now()->subDays($days))
            ->limit(200)
            ->get();

        $drafts = [];
        foreach ($rows as $row) {
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'whatsapp_booking',
                (string) $row->id,
                null,
                (string) $rule['title'],
                'A WhatsApp booking draft from '.Carbon::parse($row->created_at)->format('d M').' is still not converted.',
                $rule['steps'],
                url('/admin/social-inbox/whatsapp/conversations'),
                'Visit WhatsApp',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function whatsappOldDrafts(string $key, array $rule): array
    {
        if (! Schema::hasTable('whatsapp_bookings')) {
            return [];
        }
        $days = (int) ($rule['days'] ?? 30);
        $count = DB::table('whatsapp_bookings')
            ->whereIn('status', ['DRAFT', 'TENTATIVE_PENDING_HUMAN'])
            ->whereNull('system_booking_id')
            ->where('created_at', '<', now()->subDays($days))
            ->count();
        if ($count === 0) {
            return [];
        }

        return [new FindingDraft(
            $key,
            (string) $rule['severity'],
            'whatsapp_booking',
            'old',
            null,
            (string) $rule['title'],
            $count.' WhatsApp booking drafts are older than '.$days.' days and still not converted.',
            $rule['steps'],
            url('/admin/social-inbox/whatsapp/conversations'),
            'Visit WhatsApp',
        )];
    }

    private function upsert(FindingDraft $draft): void
    {
        $existing = AiManagerFinding::query()->where('fingerprint', $draft->fingerprint())->first();
        $now = now();

        $payload = [
            'severity' => $draft->severity,
            'owner_user_id' => $draft->ownerUserId,
            'title' => $draft->title,
            'problem' => $draft->problem,
            'fix_steps' => $draft->steps,
            'visit_url' => $draft->visitUrl,
            'visit_label' => $draft->visitLabel,
            'focus_key' => $draft->focusKey !== '' ? $draft->focusKey : AiManagerFocus::forRule($draft->ruleKey),
            'last_detected_at' => $now,
        ];

        if (! $existing) {
            $finding = AiManagerFinding::query()->create($payload + [
                'rule_key' => $draft->ruleKey,
                'entity_type' => $draft->entityType,
                'entity_id' => $draft->entityId,
                'fingerprint' => $draft->fingerprint(),
                'status' => 'open',
                'first_detected_at' => $now,
            ]);
            $this->notifier->notifyFinding($finding);

            return;
        }

        $previousSeverity = (string) $existing->severity;
        $keepQuiet = $existing->status === 'dismissed'
            || ($existing->status === 'snoozed' && $existing->snoozed_until && $existing->snoozed_until->isFuture());
        $reopened = in_array($existing->status, ['resolved', 'auto_resolved'], true)
            || ($existing->status === 'snoozed' && ($existing->snoozed_until === null || $existing->snoozed_until->lte($now)));

        $existing->fill($payload);
        if (! $keepQuiet) {
            $existing->status = 'open';
            $existing->resolved_at = null;
            $existing->resolved_by = null;
            $existing->dismiss_reason = null;
            $existing->snoozed_until = null;
        }
        if ($reopened) {
            $existing->notified_at = null;
            $existing->notified_severity = null;
            $existing->notify_deferred_at = null;
            $existing->escalated_at = null;
            $existing->escalation_level = 0;
        }
        $existing->save();

        if ($existing->status === 'open') {
            $this->notifier->notifyFinding($existing, $previousSeverity);
        }
    }

    /**
     * @param  list<string>  $seen
     */
    private function resolveMissing(string $ruleKey, array $seen): int
    {
        $query = AiManagerFinding::query()->where('rule_key', $ruleKey)->whereIn('status', ['open', 'snoozed', 'dismissed']);
        if ($seen !== []) {
            $query->whereNotIn('fingerprint', $seen);
        }

        return $query->update([
            'status' => 'auto_resolved',
            'resolved_at' => now(),
            'snoozed_until' => null,
            'updated_at' => now(),
        ]);
    }

}
