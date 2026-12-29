<?php

namespace Modules\AdminModule\Services\AiManager;

use App\Support\ProviderPhone;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\LeadHuntingBoardService;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\ProviderManagement\Entities\Provider;

class AiManagerAuditService
{
    private ?string $onlyEntityType = null;

    private ?string $onlyEntityId = null;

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

        if (! $dryRun && ($onlyRule === null || $onlyRule === '')) {
            $this->purgeRetired();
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
     * Recheck one finding against its own record only.
     *
     * @return array{still_open: bool, resolved: bool, message: string}
     */
    public function recheckFinding(AiManagerFinding $finding): array
    {
        AiManagerSettings::apply();

        if (! config('ai_manager.enabled') || ! Schema::hasTable('ai_manager_findings')) {
            return [
                'still_open' => $finding->isCurrentlyOpen(),
                'resolved' => false,
                'message' => 'Issue checks are turned off.',
            ];
        }

        $rule = config('ai_manager.rules')[$finding->rule_key] ?? null;
        if (! is_array($rule)) {
            return [
                'still_open' => $finding->isCurrentlyOpen(),
                'resolved' => false,
                'message' => 'This issue type is no longer checked.',
            ];
        }

        $drafts = $this->detect(
            (string) $finding->rule_key,
            $rule,
            (string) $finding->entity_type,
            (string) $finding->entity_id,
        );

        $match = null;
        foreach ($drafts as $draft) {
            if ($draft->fingerprint() === $finding->fingerprint) {
                $match = $draft;
                break;
            }
        }

        if ($match) {
            $this->upsert($match);
            $finding->refresh();

            return [
                'still_open' => true,
                'resolved' => false,
                'message' => 'Refreshed this issue. It is still open.',
            ];
        }

        $closed = false;
        if (in_array($finding->status, ['open', 'snoozed', 'dismissed'], true)) {
            $finding->status = 'auto_resolved';
            $finding->resolved_at = now();
            $finding->snoozed_until = null;
            $finding->save();
            $closed = true;
        }

        return [
            'still_open' => false,
            'resolved' => $closed,
            'message' => $closed
                ? 'Refreshed this issue. It is fixed and closed.'
                : 'Refreshed this issue. It is already closed.',
        ];
    }

    /**
     * Recheck every still-actionable finding on one record so the lead/booking
     * banner matches the current record instead of the last scheduled audit.
     */
    public function recheckRecord(string $entityType, string $entityId): void
    {
        AiManagerSettings::apply();

        if (! config('ai_manager.enabled') || ! Schema::hasTable('ai_manager_findings')) {
            return;
        }
        if ($entityType === '' || $entityId === '') {
            return;
        }

        $query = AiManagerFinding::query()->whereIn('status', ['open', 'snoozed', 'dismissed']);
        if ($entityType === 'booking') {
            $followupIds = [];
            if (Schema::hasTable('booking_followups')) {
                $followupIds = DB::table('booking_followups')
                    ->where('booking_id', $entityId)
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->all();
            }
            $query->where(function ($inner) use ($entityId, $followupIds) {
                $inner->where(function ($booking) use ($entityId) {
                    $booking->where('entity_type', 'booking')->where('entity_id', $entityId);
                });
                if ($followupIds !== []) {
                    $inner->orWhere(function ($followup) use ($followupIds) {
                        $followup->where('entity_type', 'booking_followup')->whereIn('entity_id', $followupIds);
                    });
                }
            });
        } else {
            $query->where('entity_type', $entityType)->where('entity_id', $entityId);
        }

        foreach ($query->get() as $finding) {
            $this->recheckFinding($finding);
        }
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function detect(string $ruleKey, array $rule, ?string $onlyEntityType = null, ?string $onlyEntityId = null): array
    {
        $this->onlyEntityType = $onlyEntityType;
        $this->onlyEntityId = $onlyEntityId;

        try {
            return $this->detectRule($ruleKey, $rule);
        } finally {
            $this->onlyEntityType = null;
            $this->onlyEntityId = null;
        }
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function detectRule(string $ruleKey, array $rule): array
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
            default => $this->catalog->detect($ruleKey, $rule, $this->onlyEntityType, $this->onlyEntityId),
        };
    }

    private function openLeadQuery()
    {
        $query = Lead::query();
        $this->openLeads->restrictQueryToOpenLeads($query);
        $this->constrainEntity($query, 'lead');

        return $query;
    }

    private function constrainEntity($query, string $entityType, string $column = 'id')
    {
        if ($this->onlyEntityType === $entityType && $this->onlyEntityId !== null && $this->onlyEntityId !== '') {
            $query->where($column, $this->onlyEntityId);
        }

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
        $hunting = app(LeadHuntingBoardService::class);
        $labels = [
            'subcategory' => 'sub-category',
            'zone' => 'zone',
            'area' => 'area',
            'datetime' => 'expected service date',
            'job_text' => 'job details',
        ];
        $focusKeys = [
            'subcategory' => 'service_subcategory',
            'zone' => 'zone_id',
            'area' => 'area_id',
            'datetime' => 'estimated_service_at',
            'job_text' => 'service_description',
        ];
        $checkRemarks = in_array('remarks', (array) ($rule['fields'] ?? []), true);
        $leads = $this->openLeadQuery()->where('lead_type', 'customer')->limit(300)->get();
        foreach ($leads as $lead) {
            $missing = [];
            $focus = null;
            foreach ($hunting->huntReadyFlags($hunting->latestCustomerData($lead)) as $flag => $ok) {
                if ($ok) {
                    continue;
                }
                $missing[] = $labels[$flag] ?? $flag;
                $focus ??= $focusKeys[$flag] ?? null;
            }
            if ($checkRemarks && trim((string) ($lead->remarks ?? '')) === '') {
                $missing[] = 'remarks';
                $focus ??= 'remarks';
            }
            if ($missing === []) {
                continue;
            }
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
        $leadQuery = Lead::query()->whereNull('deleted_at')->where('lead_type', 'customer');
        $this->constrainEntity($leadQuery, 'lead');
        $leads = $leadQuery->limit(500)->get();
        $customerIdsByPhone = $this->customerIdsByPhone();
        $bookingsByCustomer = $this->bookingsByCustomerId();
        foreach ($leads as $lead) {
            $data = DB::table('lead_type_histories')->where('lead_id', $lead->id)->where('type', 'customer')->orderByDesc('id')->value('data');
            $fields = is_string($data) ? (json_decode($data, true) ?: []) : (is_array($data) ? $data : []);
            if (! in_array((int) ($fields['customer_lead_status_id'] ?? 0), $statusIds, true)) {
                continue;
            }
            if (! empty($fields['booking_id']) && Booking::query()->whereKey($fields['booking_id'])->exists()) {
                continue;
            }
            $linkedBooking = Booking::query()->where('lead_id', $lead->id)->orderByDesc('created_at')->first(['id', 'readable_id']);
            if ($linkedBooking) {
                continue;
            }

            $unlinked = $this->unlinkedCustomerBooking($lead, $customerIdsByPhone, $bookingsByCustomer);
            if ($unlinked !== null) {
                $bookingLabel = trim((string) ($unlinked->readable_id ?? '')) ?: (string) $unlinked->id;
                $drafts[] = $this->leadDraft($key, $rule, $lead, 'Booking '.$bookingLabel.' exists, but it is not linked with this lead.');
                continue;
            }

            $drafts[] = $this->leadDraft($key, $rule, $lead, 'The lead is marked booked, but no booking is linked with this lead.');
        }

        return $drafts;
    }

    /**
     * @return array<string, list<string>>
     */
    private function customerIdsByPhone(): array
    {
        $map = [];
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'phone')) {
            $users = DB::table('users')->where('user_type', 'customer');
            if (Schema::hasColumn('users', 'deleted_at')) {
                $users->whereNull('deleted_at');
            }
            foreach ($users->get(['id', 'phone']) as $user) {
                $digits = ProviderPhone::last10((string) ($user->phone ?? ''));
                if ($digits === null) {
                    continue;
                }
                $map[$digits][] = (string) $user->id;
            }
        }
        if (Schema::hasTable('party_alternate_phones')) {
            foreach (DB::table('party_alternate_phones')->where('owner_type', PartyAlternatePhone::OWNER_CUSTOMER)->get(['owner_id', 'phone_digits']) as $row) {
                $digits = ProviderPhone::last10((string) ($row->phone_digits ?? ''));
                if ($digits === null) {
                    continue;
                }
                $map[$digits][] = (string) $row->owner_id;
            }
        }

        return $map;
    }

    /**
     * @return array<string, list<object>>
     */
    private function bookingsByCustomerId(): array
    {
        if (! Schema::hasTable('bookings') || ! Schema::hasColumn('bookings', 'customer_id')) {
            return [];
        }
        $query = DB::table('bookings')->whereNotNull('customer_id');
        if (Schema::hasColumn('bookings', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        $columns = ['id', 'customer_id', 'lead_id', 'created_at'];
        if (Schema::hasColumn('bookings', 'readable_id')) {
            $columns[] = 'readable_id';
        }
        $map = [];
        foreach ($query->orderByDesc('created_at')->get($columns) as $booking) {
            $map[(string) $booking->customer_id][] = $booking;
        }

        return $map;
    }

    /**
     * @param  array<string, list<string>>  $customerIdsByPhone
     * @param  array<string, list<object>>  $bookingsByCustomer
     */
    private function unlinkedCustomerBooking(Lead $lead, array $customerIdsByPhone, array $bookingsByCustomer): ?object
    {
        $phones = [];
        $leadDigits = ProviderPhone::last10((string) $lead->phone_number);
        if ($leadDigits !== null) {
            $phones[] = $leadDigits;
        }
        if (Schema::hasTable('party_alternate_phones')) {
            foreach (DB::table('party_alternate_phones')
                ->where('owner_type', PartyAlternatePhone::OWNER_CUSTOMER_LEAD)
                ->where('owner_id', (string) $lead->id)
                ->pluck('phone_digits') as $otherPhone) {
                $digits = ProviderPhone::last10((string) $otherPhone);
                if ($digits !== null) {
                    $phones[] = $digits;
                }
            }
        }

        $customerIds = [];
        foreach (array_unique($phones) as $digits) {
            foreach ($customerIdsByPhone[$digits] ?? [] as $customerId) {
                $customerIds[$customerId] = true;
            }
        }

        foreach (array_keys($customerIds) as $customerId) {
            foreach ($bookingsByCustomer[$customerId] ?? [] as $booking) {
                $bookingLeadId = $booking->lead_id ?? null;
                if ($bookingLeadId === null || $bookingLeadId === '' || (int) $bookingLeadId === (int) $lead->id) {
                    return $booking;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function leadDraft(string $key, array $rule, Lead $lead, string $problem, ?string $focusKey = null, ?string $severity = null): FindingDraft
    {
        $name = trim((string) $lead->name) ?: 'Lead #'.$lead->id;
        $phone = trim((string) ($lead->phone_number ?? ''));
        $label = $name.' (#'.$lead->id.($phone !== '' ? ', '.$phone : '').')';

        return new FindingDraft(
            $key,
            $severity ?: (string) $rule['severity'],
            'lead',
            (string) $lead->id,
            $this->humanOwner($lead->handled_by),
            (string) $rule['title'],
            $label.': '.$problem,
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
        $providerQuery = Provider::query()->where('is_approved', 2)->where('created_at', '<', now()->subHours($hours));
        $this->constrainEntity($providerQuery, 'provider');
        $rows = $providerQuery->limit(200)->get();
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
        $callQuery = SuperfoneCall::query()->awaitingCallback()->where('started_at', '<', now()->subMinutes($minutes));
        $this->constrainEntity($callQuery, 'call');
        $calls = $callQuery->limit(200)->get();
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

        $this->constrainEntity($query, 'call');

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
        $bookingQuery = Booking::query()->where('booking_status', 'accepted')->where('service_schedule', '<', now()->subHours($hours));
        $this->constrainEntity($bookingQuery, 'booking');
        $bookings = $bookingQuery->limit(200)->get();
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
        $followupQuery = DB::table('booking_followups')
            ->join('bookings', 'bookings.id', '=', 'booking_followups.booking_id')
            ->whereNull('bookings.deleted_at')
            ->whereIn('bookings.booking_status', ['pending', 'accepted', 'ongoing', 'on_hold'])
            ->where('booking_followups.status', 'scheduled')
            ->where('booking_followups.date', '<', now()->subHours($hours));
        $this->constrainEntity($followupQuery, 'booking_followup', 'booking_followups.id');
        $rows = $followupQuery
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

    private function purgeRetired(): void
    {
        AiManagerFinding::query()
            ->where(function ($query) {
                $query->whereIn('rule_key', AiManagerFinding::RETIRED_RULE_KEYS)
                    ->orWhereIn('entity_type', AiManagerFinding::RETIRED_ENTITY_TYPES);
            })
            ->delete();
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
