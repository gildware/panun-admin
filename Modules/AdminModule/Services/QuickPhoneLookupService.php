<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingComment;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\District;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadComment;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadFutureCustomerReason;
use Modules\LeadManagement\Entities\LeadFutureProviderReason;
use Modules\LeadManagement\Entities\LeadInvalidReason;
use Modules\LeadManagement\Entities\LeadOutboundEnquiry;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\LeadManagement\Services\ManualCallLogWrapupService;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\LeadManagement\Services\SuperfoneCallService;
use Modules\ProviderManagement\Entities\CustomerIncident;
use Modules\ProviderManagement\Entities\Provider;
use Modules\ProviderManagement\Entities\ProviderIncident;
use Modules\ProviderManagement\Entities\WhatsAppProviderGroupContact;
use Modules\ServiceManagement\Entities\Service;
use Modules\UserManagement\Entities\Serviceman;
use Modules\UserManagement\Entities\User;
use Modules\UserManagement\Entities\UserAddress;
use Modules\WhatsAppModule\Entities\WhatsAppChatThreadMeta;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;
use Modules\WhatsAppModule\Entities\WhatsAppUser;
use Modules\WhatsAppModule\Support\WhatsAppThreadPhoneKeys;
use Modules\ZoneManagement\Entities\Zone;

class QuickPhoneLookupService
{
    public const MIN_DIGITS = 7;

    public const MIN_SUGGEST_DIGITS = 3;

    private const DISPLAY_TIMEZONE = 'Asia/Kolkata';

    /** @var array<string, string> */
    private array $userNameCache = [];

    public function __construct(
        private readonly PartyPhoneDirectory $phoneDirectory,
        private readonly LeadOpenStatusService $leadOpenStatus,
    ) {}

    /**
     * Normalize an incoming search phone string to its lookup digits (last 10 when >= 10).
     */
    public static function normalizeInputDigits(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }

        return $digits;
    }

    /**
     * Fast prefix/substring suggestions for quick-pick dropdown while typing a phone number.
     *
     * @return list<array<string, mixed>>
     */
    public function suggest(string $rawQuery, User $actor, int $limit = 8): array
    {
        $rawDigits = preg_replace('/\D+/', '', $rawQuery) ?? '';
        if (strlen($rawDigits) < self::MIN_SUGGEST_DIGITS) {
            return [];
        }

        $needle = $rawDigits;
        if (strlen($needle) > 10) {
            $needle = substr($needle, -10);
        } elseif (strlen($needle) > self::MIN_SUGGEST_DIGITS && str_starts_with($needle, '91') && strlen($needle) >= 5 && str_starts_with(trim($rawQuery), '+')) {
            $needle = substr($needle, 2);
        } elseif (strlen($needle) > self::MIN_SUGGEST_DIGITS && str_starts_with($needle, '0')) {
            $trimmed = ltrim($needle, '0');
            if (strlen($trimmed) >= self::MIN_SUGGEST_DIGITS) {
                $needle = $trimmed;
            }
        }

        if (strlen($needle) < self::MIN_SUGGEST_DIGITS) {
            return [];
        }

        $permissions = $this->resolvePermissions($actor);
        $like = '%'.$needle.'%';
        $perSourceLimit = max(12, $limit * 2);

        /** @var array<string, array{digits:string, name:?string, name_priority:int, roles:array<string,array{label:string,tone:string}>, subtitles:list<string>, score:int, last_ts:int}> $bucket */
        $bucket = [];

        $addEntry = function (
            ?string $phone,
            ?string $name,
            int $namePriority,
            string $roleKey,
            string $roleLabel,
            string $roleTone,
            ?string $subtitle = null,
            int $scoreBoost = 0,
            int $ts = 0
        ) use (&$bucket, $needle): void {
            $digits = self::normalizeInputDigits((string) $phone);
            if (strlen($digits) < self::MIN_DIGITS || ! str_contains($digits, $needle)) {
                return;
            }

            if (! isset($bucket[$digits])) {
                $bucket[$digits] = [
                    'digits' => $digits,
                    'name' => null,
                    'name_priority' => 0,
                    'roles' => [],
                    'subtitles' => [],
                    'score' => 0,
                    'last_ts' => 0,
                ];
            }

            $cleanName = trim((string) $name);
            if ($cleanName !== '' && strtolower($cleanName) !== 'unknown' && $namePriority >= $bucket[$digits]['name_priority']) {
                $bucket[$digits]['name'] = $cleanName;
                $bucket[$digits]['name_priority'] = $namePriority;
            }

            if (! isset($bucket[$digits]['roles'][$roleKey])) {
                $bucket[$digits]['roles'][$roleKey] = ['label' => $roleLabel, 'tone' => $roleTone];
            }

            $cleanSub = trim((string) $subtitle);
            if ($cleanSub !== '' && ! in_array($cleanSub, $bucket[$digits]['subtitles'], true)) {
                $bucket[$digits]['subtitles'][] = $cleanSub;
            }

            $bucket[$digits]['score'] += $scoreBoost;
            if ($ts > $bucket[$digits]['last_ts']) {
                $bucket[$digits]['last_ts'] = $ts;
            }
        };

        // 1. Registered Providers
        if ($permissions['provider_view'] && Schema::hasTable('providers')) {
            $providers = Provider::query()
                ->with(['owner:id,first_name,last_name,phone', 'zone:id,name'])
                ->where(function (Builder $q) use ($like) {
                    $q->where('company_phone', 'like', $like)
                        ->orWhere('contact_person_phone', 'like', $like)
                        ->orWhereHas('owner', fn (Builder $oq) => $oq->where('phone', 'like', $like));
                })
                ->orderByDesc('updated_at')
                ->limit($perSourceLimit)
                ->get(['id', 'user_id', 'zone_id', 'company_name', 'company_phone', 'contact_person_name', 'contact_person_phone', 'is_approved', 'is_active', 'updated_at']);

            foreach ($providers as $provider) {
                $label = ((int) ($provider->is_approved ?? 0) === 1) ? 'Provider' : 'Provider (Pending)';
                $displayName = trim((string) ($provider->company_name ?: $provider->contact_person_name));
                if ($displayName === '' && $provider->owner) {
                    $displayName = trim(($provider->owner->first_name ?? '').' '.($provider->owner->last_name ?? ''));
                }
                $subParts = array_filter([
                    $provider->contact_person_name && $provider->contact_person_name !== $displayName ? $provider->contact_person_name : null,
                    $provider->zone?->name,
                ]);
                $sub = $subParts !== [] ? implode(' · ', $subParts) : null;
                $ts = $provider->updated_at ? (int) $provider->updated_at->timestamp : 0;

                foreach ([$provider->contact_person_phone, $provider->company_phone, $provider->owner?->phone] as $pPhone) {
                    if ($pPhone) {
                        $addEntry($pPhone, $displayName, 90, 'provider', $label, 'cyan', $sub, 40, $ts);
                    }
                }
            }
        }

        // 2. Registered Customers
        if ($permissions['customer_view'] && Schema::hasTable('users')) {
            $customers = User::query()
                ->where('user_type', 'customer')
                ->where('phone', 'like', $like)
                ->orderByDesc('updated_at')
                ->limit($perSourceLimit)
                ->get(['id', 'first_name', 'last_name', 'phone', 'email', 'updated_at']);

            foreach ($customers as $cust) {
                $fullName = trim(($cust->first_name ?? '').' '.($cust->last_name ?? ''));
                $ts = $cust->updated_at ? (int) $cust->updated_at->timestamp : 0;
                $addEntry($cust->phone, $fullName, 80, 'customer', 'Customer', 'blue', $cust->email ?: null, 35, $ts);
            }
        }

        // 3. Leads
        if ($permissions['lead_view'] && Schema::hasTable('leads')) {
            $leads = Lead::query()
                ->where('phone_number', 'like', $like)
                ->orderByDesc('id')
                ->limit($perSourceLimit)
                ->get(['id', 'name', 'phone_number', 'lead_type', 'created_at', 'updated_at']);

            $statusMeta = $leads->isNotEmpty()
                ? $this->leadOpenStatus->buildLeadStatusMeta($leads)
                : [];
            $leadTypes = Lead::leadTypes();
            foreach ($leads as $lead) {
                $meta = $statusMeta[(int) $lead->id] ?? ['is_open' => true, 'label' => 'Open'];
                $isOpen = (bool) ($meta['is_open'] ?? true);
                $typeLabel = $leadTypes[$lead->lead_type] ?? ucfirst((string) $lead->lead_type);
                $roleLabel = $isOpen
                    ? ($lead->lead_type !== Lead::TYPE_UNKNOWN ? $typeLabel.' Lead' : 'Open Lead')
                    : $typeLabel.' Lead';
                $roleTone = $isOpen ? 'amber' : 'slate';
                $sub = 'Lead #'.$lead->id.' · '.($meta['label'] ?? ($isOpen ? 'Open' : 'Closed'));
                $ts = $lead->updated_at ? (int) $lead->updated_at->timestamp : ($lead->created_at ? (int) $lead->created_at->timestamp : 0);

                if ($lead->phone_number) {
                    $addEntry($lead->phone_number, $lead->name, 70, 'lead', $roleLabel, $roleTone, $sub, $isOpen ? 30 : 15, $ts);
                }
            }
        }

        // 4. Recent Superfone Calls
        if ($permissions['lead_view'] && Schema::hasTable('superfone_calls')) {
            $calls = SuperfoneCall::query()
                ->where(function (Builder $q) use ($like) {
                    $q->where('customer_phone_digits', 'like', $like)
                        ->orWhere('customer_phone', 'like', $like);
                })
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->limit($perSourceLimit)
                ->get(['id', 'customer_phone', 'customer_phone_digits', 'direction', 'outcome', 'started_at', 'created_at']);

            foreach ($calls as $call) {
                $phone = $call->customer_phone_digits ?: $call->customer_phone;
                $moment = $this->callMoment($call);
                $dir = strtoupper((string) $call->direction) === 'OUTBOUND' ? 'Outbound' : 'Inbound';
                $outcome = match ($call->outcome) {
                    'answered' => 'Answered',
                    'missed' => 'Missed',
                    default => ucfirst((string) ($call->outcome ?: 'Call')),
                };
                $sub = 'Last call: '.$dir.' '.$outcome.($moment ? ' · '.$moment->diffForHumans() : '');
                $ts = $moment ? (int) $moment->timestamp : 0;
                $addEntry($phone, null, 10, 'call', 'Recent Call', 'slate', $sub, 20, $ts);
            }
        }

        // 4b. Recent Manual Call Logs (Lead & Booking call logs)
        if ($permissions['lead_view']
            && Schema::hasTable('lead_followups')
            && Schema::hasColumn('lead_followups', 'called_number')
            && Schema::hasColumn('lead_followups', 'contact_channel')) {
            $hasMedium = Schema::hasColumn('lead_followups', 'call_medium');
            $hasName = Schema::hasColumn('lead_followups', 'called_name');
            $cols = ['id', 'called_number', 'followup_at', 'created_at'];
            if ($hasMedium) {
                $cols[] = 'call_medium';
            }
            if ($hasName) {
                $cols[] = 'called_name';
            }
            $manualLeadCalls = LeadFollowup::query()
                ->where('contact_channel', LeadFollowup::CHANNEL_CALL)
                ->where('called_number', 'like', $like)
                ->where(function (Builder $q) {
                    $q->whereNull('followup_status')->orWhere('followup_status', '!=', LeadFollowup::STATUS_RESCHEDULE);
                })
                ->orderByRaw('COALESCE(followup_at, created_at) DESC')
                ->orderByDesc('id')
                ->limit($perSourceLimit)
                ->get($cols);

            foreach ($manualLeadCalls as $lf) {
                $moment = $this->toDisplayCarbon($lf->followup_at ?? $lf->created_at);
                $srcMeta = $hasMedium ? ManualCallLogWrapupService::callMediumMeta($lf->call_medium) : null;
                $srcLabel = $srcMeta ? $srcMeta['label'] : 'Manual Call';
                $sub = 'Last call: '.$srcLabel.($moment ? ' · '.$moment->diffForHumans() : '');
                $ts = $moment ? (int) $moment->timestamp : 0;
                $addEntry((string) $lf->called_number, $hasName ? $lf->called_name : null, 15, 'call', 'Recent Call', 'slate', $sub, 18, $ts);
            }
        }

        if ($permissions['booking_view']
            && Schema::hasTable('booking_followups')
            && Schema::hasColumn('booking_followups', 'called_number')
            && Schema::hasColumn('booking_followups', 'contact_channel')) {
            $hasMedium = Schema::hasColumn('booking_followups', 'call_medium');
            $hasName = Schema::hasColumn('booking_followups', 'called_name');
            $hasFollowupAt = Schema::hasColumn('booking_followups', 'followup_at');
            $cols = ['id', 'called_number', 'date', 'created_at'];
            if ($hasFollowupAt) {
                $cols[] = 'followup_at';
            }
            if ($hasMedium) {
                $cols[] = 'call_medium';
            }
            if ($hasName) {
                $cols[] = 'called_name';
            }
            $manualBookingCalls = BookingFollowup::query()
                ->where('contact_channel', BookingFollowup::CHANNEL_CALL)
                ->where('called_number', 'like', $like)
                ->where(function (Builder $q) {
                    $q->whereNull('status')->orWhere('status', 'completed');
                })
                ->orderByRaw($hasFollowupAt ? 'COALESCE(followup_at, date, created_at) DESC' : 'COALESCE(date, created_at) DESC')
                ->orderByDesc('id')
                ->limit($perSourceLimit)
                ->get($cols);

            foreach ($manualBookingCalls as $bf) {
                $moment = $this->toDisplayCarbon(($hasFollowupAt ? $bf->followup_at : null) ?? $bf->date ?? $bf->created_at);
                $srcMeta = $hasMedium ? ManualCallLogWrapupService::callMediumMeta($bf->call_medium) : null;
                $srcLabel = $srcMeta ? $srcMeta['label'] : 'Manual Call';
                $sub = 'Last call: '.$srcLabel.($moment ? ' · '.$moment->diffForHumans() : '');
                $ts = $moment ? (int) $moment->timestamp : 0;
                $addEntry((string) $bf->called_number, $hasName ? $bf->called_name : null, 15, 'call', 'Recent Call', 'slate', $sub, 18, $ts);
            }
        }

        // 5. WhatsApp Contacts
        if ($permissions['whatsapp_chat_view'] && Schema::hasTable('whatsapp_users')) {
            $waUsers = WhatsAppUser::query()
                ->where('phone', 'like', $like)
                ->orderByDesc('updated_at')
                ->limit($perSourceLimit)
                ->get(['id', 'phone', 'name', 'updated_at']);

            foreach ($waUsers as $wa) {
                $ts = $wa->updated_at ? (int) $wa->updated_at->timestamp : 0;
                $addEntry($wa->phone, $wa->name, 60, 'whatsapp', 'WhatsApp', 'whatsapp', null, 15, $ts);
            }
        }

        // 6. Alternate Phones linked in party_alternate_phones
        if (Schema::hasTable('party_alternate_phones')) {
            $alts = DB::table('party_alternate_phones')
                ->where('phone_digits', 'like', $like)
                ->orderByDesc('id')
                ->limit($perSourceLimit)
                ->get(['owner_type', 'owner_id', 'phone_digits']);

            foreach ($alts as $alt) {
                $ownerType = (string) ($alt->owner_type ?? '');
                if ($ownerType === 'provider' && ! $permissions['provider_view']) {
                    continue;
                }
                if ($ownerType === 'customer' && ! $permissions['customer_view']) {
                    continue;
                }
                $roleLabel = $ownerType === 'provider' ? 'Provider (Alt #)' : 'Customer (Alt #)';
                $roleTone = $ownerType === 'provider' ? 'cyan' : 'blue';
                $addEntry($alt->phone_digits, null, 20, 'alt', $roleLabel, $roleTone, 'Alternate number', 25, 0);
            }
        }

        if ($bucket === []) {
            return [];
        }

        $items = array_values($bucket);
        usort($items, function (array $a, array $b) use ($needle): int {
            $aExact = $a['digits'] === $needle ? 1 : 0;
            $bExact = $b['digits'] === $needle ? 1 : 0;
            if ($aExact !== $bExact) {
                return $bExact <=> $aExact;
            }

            $aPrefix = str_starts_with($a['digits'], $needle) ? 1 : 0;
            $bPrefix = str_starts_with($b['digits'], $needle) ? 1 : 0;
            if ($aPrefix !== $bPrefix) {
                return $bPrefix <=> $aPrefix;
            }

            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $b['last_ts'] <=> $a['last_ts'];
        });

        $results = [];
        foreach (array_slice($items, 0, $limit) as $item) {
            $roles = array_values($item['roles']);
            // Drop generic "Recent Call" pill if we already have specific entity role badges
            if (count($roles) > 1) {
                $roles = array_values(array_filter($roles, fn (array $r) => $r['label'] !== 'Recent Call'));
            }
            $results[] = [
                'digits' => $item['digits'],
                'display_phone' => $this->formatDisplayPhone($item['digits']),
                'name' => $item['name'] ?: translate('Unknown_caller'),
                'roles' => array_slice($roles, 0, 3),
                'subtitle' => implode(' · ', array_slice($item['subtitles'], 0, 2)),
            ];
        }

        return $results;
    }

    /**
     * Build a complete caller dossier for a phone number.
     *
     * @return array<string, mixed>
     */
    public function lookup(string $rawPhone, User $actor): array
    {
        $digits = self::normalizeInputDigits($rawPhone);
        if (strlen($digits) < self::MIN_DIGITS) {
            throw new \InvalidArgumentException(translate('Enter_at_least_7_digits_of_the_phone_number'));
        }

        $permissions = $this->resolvePermissions($actor);

        // Resolve alternate-phone ownership so calling from a secondary number still fetches full history.
        $owner = strlen($digits) >= 8 ? $this->phoneDirectory->findOwner($digits) : null;
        $allPhoneDigits = [$digits];
        $matchedViaAlternate = false;
        if ($owner !== null) {
            $matchedViaAlternate = ($owner['via'] ?? '') === 'alternate';
            $ownerPhones = $this->phoneDirectory->phonesForOwner($owner['owner_type'], $owner['owner_id']);
            $allPhoneDigits = array_values(array_unique(array_merge($allPhoneDigits, $ownerPhones)));
        }

        $otherPhones = array_values(array_map(
            fn (string $d) => [
                'digits' => $d,
                'display' => $this->formatDisplayPhone($d),
            ],
            array_values(array_filter($allPhoneDigits, fn (string $d) => $d !== $digits))
        ));

        $storedKeys = $this->expandStoredPhoneKeys($allPhoneDigits);

        // 1. Identify who this phone belongs to
        $provider = $permissions['provider_view'] ? $this->findProvider($allPhoneDigits, $owner) : null;
        $serviceman = $permissions['provider_view'] ? $this->findServiceman($allPhoneDigits, $provider) : null;
        $customer = $permissions['customer_view'] ? $this->findCustomer($allPhoneDigits, $owner) : null;
        $staff = $this->findStaff($allPhoneDigits);

        // Even when actor lacks customer_view, resolve customer user id internally only if booking_view is allowed
        $customerIdForBookings = $customer?->id;
        if ($customerIdForBookings === null && $permissions['booking_view']) {
            $customerIdForBookings = $this->findCustomer($allPhoneDigits, $owner)?->id;
        }
        $providerIdForBookings = $provider?->id;
        if ($providerIdForBookings === null && $permissions['booking_view']) {
            $providerIdForBookings = $this->findProvider($allPhoneDigits, $owner)?->id;
        }

        // 2. Leads
        $leadsResult = $permissions['lead_view']
            ? $this->fetchLeads($allPhoneDigits)
            : ['models' => collect(), 'items' => [], 'open_count' => 0, 'total_count' => 0, 'deleted_count' => 0];
        /** @var Collection<int, Lead> $leadModels */
        $leadModels = $leadsResult['models'];
        $leadIds = $leadModels->pluck('id')->map(fn ($id) => (int) $id)->all();

        // 3. Superfone calls (last call + call stats + recent calls for timeline)
        $superfoneResult = $permissions['lead_view']
            ? $this->fetchCalls($allPhoneDigits, $storedKeys)
            : ['last_call' => null, 'stats' => null, 'recent_models' => collect()];

        // 4. Bookings (as customer, as provider, as serviceman, via linked leads/calls, or via service address phone)
        $callBookingIds = $superfoneResult['recent_models']
            ->pluck('booking_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
        if ($permissions['booking_view']) {
            $manualDirectBookingIds = $this->findBookingIdsFromManualCalls($allPhoneDigits);
            if ($manualDirectBookingIds !== []) {
                $callBookingIds = array_values(array_unique(array_merge($callBookingIds, $manualDirectBookingIds)));
            }
        }
        $bookingsResult = $permissions['booking_view']
            ? $this->fetchBookings(
                $customerIdForBookings,
                $providerIdForBookings,
                $leadIds,
                $allPhoneDigits,
                $serviceman ? (string) $serviceman->id : null,
                $callBookingIds
            )
            : ['models' => collect(), 'items' => [], 'counts' => ['total' => 0, 'open' => 0, 'completed' => 0, 'cancelled' => 0]];
        /** @var Collection<int, Booking> $bookingModels */
        $bookingModels = $bookingsResult['models'];
        $bookingIds = $bookingModels->pluck('id')->map(fn ($id) => (string) $id)->all();

        // 4b. Combine Superfone calls + Manual Call Logs (Lead & Booking call logs) for Last Call, stats & timeline
        $callsResult = $this->mergeManualCalls(
            superfoneResult: $superfoneResult,
            permissions: $permissions,
            allPhoneDigits: $allPhoneDigits,
            leadModels: $leadModels,
            bookingModels: $bookingModels,
            customerId: $customerIdForBookings,
            providerId: $providerIdForBookings,
            servicemanId: $serviceman ? (string) $serviceman->id : null,
        );

        // 5. WhatsApp profile & recent messages
        $whatsappResult = $permissions['whatsapp_chat_view']
            ? $this->fetchWhatsApp($allPhoneDigits, $storedKeys)
            : ['profile' => null, 'recent_messages' => collect()];

        // 6. Provider WhatsApp group membership (helpful when an unregistered provider calls)
        $providerGroups = $permissions['provider_view']
            ? $this->fetchProviderGroupContacts($allPhoneDigits)
            : [];

        // 7. Build unified chronological interactions timeline
        $interactions = $this->buildInteractionsTimeline(
            permissions: $permissions,
            allPhoneDigits: $allPhoneDigits,
            calls: $callsResult['recent_models'],
            leadModels: $leadModels,
            bookingModels: $bookingModels,
            whatsappMessages: $whatsappResult['recent_messages'],
            whatsappProfile: $whatsappResult['profile'],
            provider: $provider,
            customer: $customer,
            manualCallTimelineItems: $callsResult['manual_timeline_items'],
            manualLeadCallTimelineIds: $callsResult['manual_lead_timeline_ids'],
            manualBookingCallTimelineIds: $callsResult['manual_booking_timeline_ids'],
        );

        // 8. Format entity cards
        $providerCard = $provider ? $this->formatProviderCard($provider, $serviceman) : null;
        $customerCard = $customer ? $this->formatCustomerCard($customer, $bookingsResult['counts']) : null;
        $staffCard = $staff ? $this->formatStaffCard($staff) : null;

        // 9. Classifications & best display name
        $classifications = $this->buildClassifications(
            provider: $provider,
            serviceman: $serviceman,
            customer: $customer,
            staff: $staff,
            leadsItems: $leadsResult['items'],
            openLeadsCount: $leadsResult['open_count'],
            whatsappProfile: $whatsappResult['profile'],
            providerGroups: $providerGroups,
            bookingsCounts: $bookingsResult['counts'],
        );

        $displayName = $this->resolveDisplayName(
            provider: $provider,
            serviceman: $serviceman,
            customer: $customer,
            leadModels: $leadModels,
            whatsappProfile: $whatsappResult['profile'],
            providerGroups: $providerGroups,
            staff: $staff,
        );

        $found = $providerCard !== null
            || $customerCard !== null
            || $staffCard !== null
            || $leadsResult['total_count'] > 0
            || $leadsResult['deleted_count'] > 0
            || ($callsResult['stats']['total'] ?? 0) > 0
            || $bookingsResult['counts']['total'] > 0
            || $whatsappResult['profile'] !== null
            || $providerGroups !== []
            || $interactions !== [];

        $displayPhone = $this->formatDisplayPhone($digits);

        $quickActions = $this->buildQuickActions(
            permissions: $permissions,
            digits: $digits,
            displayPhone: $displayPhone,
            providerCard: $providerCard,
            customerCard: $customerCard,
            leadsItems: $leadsResult['items'],
            whatsappProfile: $whatsappResult['profile'],
            callsStats: $callsResult['stats'],
        );

        return [
            'query' => $rawPhone,
            'digits' => $digits,
            'display_phone' => $displayPhone,
            'found' => $found,
            'display_name' => $displayName,
            'avatar_url' => $this->resolveAvatarUrl($provider, $customer, $staff),
            'matched_via_alternate' => $matchedViaAlternate,
            'owner_label' => $matchedViaAlternate ? ($owner['label'] ?? null) : null,
            'other_phones' => $otherPhones,
            'classifications' => $classifications,
            'last_call' => $callsResult['last_call'],
            'call_stats' => $callsResult['stats'],
            'provider' => $providerCard,
            'customer' => $customerCard,
            'staff' => $staffCard,
            'leads' => [
                'total' => $leadsResult['total_count'],
                'open' => $leadsResult['open_count'],
                'deleted' => $leadsResult['deleted_count'],
                'items' => $leadsResult['items'],
            ],
            'bookings' => [
                'counts' => $bookingsResult['counts'],
                'items' => $bookingsResult['items'],
            ],
            'whatsapp' => $whatsappResult['profile'],
            'provider_groups' => $providerGroups,
            'interactions' => $interactions,
            'quick_actions' => $quickActions,
            'permissions' => $permissions,
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function resolvePermissions(User $actor): array
    {
        $gate = Gate::forUser($actor);

        return [
            'lead_view' => $gate->allows('lead_view'),
            'lead_add' => $gate->allows('lead_add'),
            'provider_view' => $gate->allows('provider_view'),
            'customer_view' => $gate->allows('customer_view'),
            'booking_view' => $gate->allows('booking_view'),
            'whatsapp_chat_view' => $gate->allows('whatsapp_chat_view'),
        ];
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @param  array{owner_type: string, owner_id: string, label: string, via: string}|null  $owner
     */
    private function findProvider(array $allPhoneDigits, ?array $owner): ?Provider
    {
        if (! Schema::hasTable('providers')) {
            return null;
        }

        if ($owner && $owner['owner_type'] === PartyAlternatePhone::OWNER_PROVIDER) {
            $provider = Provider::query()->find($owner['owner_id']);
            if ($provider) {
                return $provider;
            }
        }

        $providerUser = $this->findUserByPhones($allPhoneDigits, PROVIDER_USER_TYPES);
        if ($providerUser) {
            $provider = Provider::query()->where('user_id', $providerUser->id)->first();
            if (! $provider && ! empty($providerUser->provider_id)) {
                $provider = Provider::query()->find($providerUser->provider_id);
            }
            if (! $provider && Schema::hasTable('servicemen')) {
                $smProviderId = Serviceman::query()->where('user_id', $providerUser->id)->value('provider_id');
                if ($smProviderId) {
                    $provider = Provider::query()->find($smProviderId);
                }
            }
            if ($provider) {
                return $provider;
            }
        }

        return Provider::query()
            ->where(function (Builder $query) use ($allPhoneDigits) {
                foreach ($allPhoneDigits as $digits) {
                    $query->orWhere(function (Builder $inner) use ($digits) {
                        $this->wherePhoneMatches($inner, 'company_phone', $digits);
                    })->orWhere(function (Builder $inner) use ($digits) {
                        $this->wherePhoneMatches($inner, 'contact_person_phone', $digits);
                    });
                }
            })
            ->first();
    }

    /**
     * @param  list<string>  $allPhoneDigits
     */
    private function findServiceman(array $allPhoneDigits, ?Provider $provider): ?User
    {
        $user = $this->findUserByPhones($allPhoneDigits, ['provider-serviceman']);
        if (! $user) {
            return null;
        }

        if ($provider && (string) $provider->user_id === (string) $user->id) {
            return null;
        }

        return $user;
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @param  array{owner_type: string, owner_id: string, label: string, via: string}|null  $owner
     */
    private function findCustomer(array $allPhoneDigits, ?array $owner): ?User
    {
        if (! Schema::hasTable('users')) {
            return null;
        }

        if ($owner && $owner['owner_type'] === PartyAlternatePhone::OWNER_CUSTOMER) {
            $user = User::query()->find($owner['owner_id']);
            if ($user) {
                return $user;
            }
        }

        $user = $this->findUserByPhones($allPhoneDigits, CUSTOMER_USER_TYPES);
        if ($user) {
            return $user;
        }

        if (! Schema::hasTable('user_addresses')) {
            return null;
        }

        $addressUserId = UserAddress::query()
            ->where(function (Builder $query) use ($allPhoneDigits) {
                foreach ($allPhoneDigits as $digits) {
                    $query->orWhere(function (Builder $inner) use ($digits) {
                        $this->wherePhoneMatches($inner, 'contact_person_number', $digits);
                    });
                }
            })
            ->orderByDesc('updated_at')
            ->value('user_id');

        if (! $addressUserId) {
            return null;
        }

        return User::query()
            ->whereIn('user_type', CUSTOMER_USER_TYPES)
            ->find($addressUserId);
    }

    /**
     * @param  list<string>  $allPhoneDigits
     */
    private function findStaff(array $allPhoneDigits): ?User
    {
        if (! Schema::hasTable('users')) {
            return null;
        }

        return $this->findUserByPhones($allPhoneDigits, ADMIN_USER_TYPES);
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @param  list<string>  $userTypes
     */
    private function findUserByPhones(array $allPhoneDigits, array $userTypes): ?User
    {
        if ($allPhoneDigits === [] || ! Schema::hasTable('users')) {
            return null;
        }

        return User::query()
            ->whereIn('user_type', $userTypes)
            ->where(function (Builder $query) use ($allPhoneDigits) {
                foreach ($allPhoneDigits as $digits) {
                    $query->orWhere(function (Builder $inner) use ($digits) {
                        $this->wherePhoneMatches($inner, 'phone', $digits);
                    });
                }
            })
            ->first();
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @return array{models: Collection<int, Lead>, items: list<array<string, mixed>>, open_count: int, total_count: int, deleted_count: int}
     */
    private function fetchLeads(array $allPhoneDigits): array
    {
        if (! Schema::hasTable('leads')) {
            return ['models' => collect(), 'items' => [], 'open_count' => 0, 'total_count' => 0, 'deleted_count' => 0];
        }

        $baseQuery = Lead::query()
            ->where(function (Builder $query) use ($allPhoneDigits) {
                foreach ($allPhoneDigits as $digits) {
                    $query->orWhere(function (Builder $inner) use ($digits) {
                        $this->wherePhoneMatches($inner, 'phone_number', $digits);
                    });
                }
            });

        $totalCount = (clone $baseQuery)->count();
        $deletedCount = (clone $baseQuery)->onlyTrashed()->count();

        $with = [];
        if (Schema::hasTable('sources')) {
            $with[] = 'source:id,name';
        }
        if (Schema::hasTable('ad_sources')) {
            $with[] = 'adSource:id,name';
        }

        $models = (clone $baseQuery)
            ->with($with)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        if ($models->isEmpty()) {
            return [
                'models' => $models,
                'items' => [],
                'open_count' => 0,
                'total_count' => $totalCount,
                'deleted_count' => $deletedCount,
            ];
        }

        $statusMeta = $this->safeLeadStatusMeta($models);
        $historySnapshots = $this->loadLeadHistorySnapshots($models);

        $typeLabels = Lead::leadTypes();
        $now = Carbon::now($this->displayTimezone());
        $openCount = 0;

        $items = $models->map(function (Lead $lead) use ($statusMeta, $historySnapshots, $typeLabels, $now, &$openCount): array {
            $meta = $statusMeta[(int) $lead->id] ?? [
                'is_open' => (bool) $lead->is_open,
                'label' => $lead->is_open ? 'Open' : 'Closed',
                'badge_class' => $lead->is_open ? 'bg-danger' : 'bg-success',
            ];
            if ($meta['is_open']) {
                $openCount++;
            }

            $snapshot = $historySnapshots[(int) $lead->id] ?? ['status_label' => null, 'context_summary' => null];
            $nextFollowupAt = $this->toDisplayCarbon($lead->next_followup_at);
            $followupOverdue = $meta['is_open'] && $nextFollowupAt !== null && $nextFollowupAt->lt($now);

            $receivedAt = ($lead->date_time_of_lead_received ?? $lead->created_at);

            return [
                'id' => (int) $lead->id,
                'name' => trim((string) ($lead->name ?? '')) ?: translate('Unknown'),
                'phone' => (string) ($lead->phone_number ?? ''),
                'type' => (string) $lead->lead_type,
                'type_label' => $typeLabels[$lead->lead_type] ?? ucfirst((string) $lead->lead_type),
                'is_open' => (bool) $meta['is_open'],
                'open_label' => (string) $meta['label'],
                'status_label' => $snapshot['status_label'],
                'context_summary' => $snapshot['context_summary'],
                'temperature' => $lead->lead_temperature ? Lead::leadTemperatureShortLabel($lead->lead_temperature) : null,
                'temperature_key' => $lead->lead_temperature,
                'handler' => $this->resolveHandlerName($lead->handled_by),
                'source' => $lead->relationLoaded('source') ? ($lead->source?->name ?? null) : null,
                'ad_source' => $lead->relationLoaded('adSource') ? ($lead->adSource?->name ?? null) : null,
                'received_at_label' => $this->formatIstDate($receivedAt),
                'received_at_human' => $this->formatHumanTime($receivedAt),
                'next_followup_label' => $nextFollowupAt ? $nextFollowupAt->format('d M Y, h:i A') : null,
                'next_followup_overdue' => $followupOverdue,
                'next_followup_reason' => trim((string) ($lead->next_followup_reason ?? '')) ?: null,
                'remarks' => Str::limit(trim((string) ($lead->remarks ?? '')), 180) ?: null,
                'url' => $this->safeRoute('admin.lead.show', [$lead->id]),
            ];
        })->sortByDesc(fn (array $item) => [$item['is_open'] ? 1 : 0, $item['id']])->values()->all();

        return [
            'models' => $models,
            'items' => $items,
            'open_count' => $openCount,
            'total_count' => $totalCount,
            'deleted_count' => $deletedCount,
        ];
    }

    /**
     * @param  Collection<int, Lead>  $leads
     * @return array<int, array{is_open: bool, label: string, badge_class: string}>
     */
    private function safeLeadStatusMeta(Collection $leads): array
    {
        if (! Schema::hasTable('lead_type_histories')
            || ! Schema::hasTable('customer_lead_statuses')
            || ! Schema::hasTable('provider_lead_statuses')
        ) {
            $fallback = [];
            foreach ($leads as $lead) {
                $isOpen = in_array($lead->lead_type, [Lead::TYPE_UNKNOWN, Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true)
                    && ! $lead->isNonResponsive();
                $fallback[(int) $lead->id] = [
                    'is_open' => $isOpen,
                    'label' => $isOpen ? 'Open' : ($lead->isNonResponsive() ? 'Non Responsive' : 'Closed'),
                    'badge_class' => $isOpen ? 'bg-danger' : 'bg-success',
                ];
            }

            return $fallback;
        }

        return $this->leadOpenStatus->buildLeadStatusMeta($leads);
    }

    /**
     * Load latest status / reason / service context from lead_type_histories in batch.
     *
     * @param  Collection<int, Lead>  $leads
     * @return array<int, array{status_label: ?string, context_summary: ?string}>
     */
    private function loadLeadHistorySnapshots(Collection $leads): array
    {
        if ($leads->isEmpty() || ! Schema::hasTable('lead_type_histories')) {
            return [];
        }

        $histories = LeadTypeHistory::query()
            ->whereIn('lead_id', $leads->pluck('id')->all())
            ->currentFirst()
            ->get();

        $latestByKey = [];
        foreach ($histories as $history) {
            $key = $history->lead_id.'|'.$history->type;
            if (! isset($latestByKey[$key])) {
                $latestByKey[$key] = $history;
            }
        }

        $customerStatusIds = [];
        $providerStatusIds = [];
        $invalidReasonIds = [];
        $futureCustomerIds = [];
        $futureProviderIds = [];
        $categoryIds = [];
        $serviceIds = [];
        $zoneIds = [];
        $districtIds = [];

        foreach ($leads as $lead) {
            $history = $latestByKey[$lead->id.'|'.$lead->lead_type] ?? null;
            $data = is_array($history?->data) ? $history->data : [];
            if (! empty($data['customer_lead_status_id'])) {
                $customerStatusIds[] = (int) $data['customer_lead_status_id'];
            }
            if (! empty($data['provider_lead_status_id'])) {
                $providerStatusIds[] = (int) $data['provider_lead_status_id'];
            }
            if (! empty($data['invalid_reason_id'])) {
                $invalidReasonIds[] = (int) $data['invalid_reason_id'];
            }
            if (! empty($data['future_customer_reason_id'])) {
                $futureCustomerIds[] = (int) $data['future_customer_reason_id'];
            }
            if (! empty($data['future_provider_reason_id'])) {
                $futureProviderIds[] = (int) $data['future_provider_reason_id'];
            }
            if (! empty($data['service_category'])) {
                $categoryIds[] = (string) $data['service_category'];
            }
            if (! empty($data['service_subcategory'])) {
                $categoryIds[] = (string) $data['service_subcategory'];
            }
            if (! empty($data['service_name'])) {
                $serviceIds[] = (string) $data['service_name'];
            }
            if (! empty($data['zone_id'])) {
                $zoneIds[] = (string) $data['zone_id'];
            }
            if (! empty($data['district_id'])) {
                $districtIds[] = (int) $data['district_id'];
            }
        }

        $customerStatuses = ($customerStatusIds !== [] && Schema::hasTable('customer_lead_statuses'))
            ? CustomerLeadStatus::query()->whereIn('id', array_unique($customerStatusIds))->pluck('name', 'id')->all()
            : [];
        $providerStatuses = ($providerStatusIds !== [] && Schema::hasTable('provider_lead_statuses'))
            ? ProviderLeadStatus::query()->whereIn('id', array_unique($providerStatusIds))->pluck('name', 'id')->all()
            : [];
        $invalidReasons = ($invalidReasonIds !== [] && Schema::hasTable('lead_invalid_reasons'))
            ? LeadInvalidReason::query()->whereIn('id', array_unique($invalidReasonIds))->pluck('name', 'id')->all()
            : [];
        $futureCustomerReasons = ($futureCustomerIds !== [] && Schema::hasTable('lead_future_customer_reasons'))
            ? LeadFutureCustomerReason::query()->whereIn('id', array_unique($futureCustomerIds))->pluck('name', 'id')->all()
            : [];
        $futureProviderReasons = ($futureProviderIds !== [] && Schema::hasTable('lead_future_provider_reasons'))
            ? LeadFutureProviderReason::query()->whereIn('id', array_unique($futureProviderIds))->pluck('name', 'id')->all()
            : [];
        $categories = ($categoryIds !== [] && Schema::hasTable('categories'))
            ? Category::query()->whereIn('id', array_unique($categoryIds))->pluck('name', 'id')->all()
            : [];
        $services = ($serviceIds !== [] && Schema::hasTable('services'))
            ? Service::query()->whereIn('id', array_unique($serviceIds))->pluck('name', 'id')->all()
            : [];
        $zones = ($zoneIds !== [] && Schema::hasTable('zones'))
            ? Zone::query()->whereIn('id', array_unique($zoneIds))->pluck('name', 'id')->all()
            : [];
        $districts = ($districtIds !== [] && Schema::hasTable('districts'))
            ? District::query()->whereIn('id', array_unique($districtIds))->pluck('name', 'id')->all()
            : [];

        $out = [];
        foreach ($leads as $lead) {
            $history = $latestByKey[$lead->id.'|'.$lead->lead_type] ?? null;
            $data = is_array($history?->data) ? $history->data : [];

            $statusLabel = match ($lead->lead_type) {
                Lead::TYPE_CUSTOMER => $customerStatuses[(int) ($data['customer_lead_status_id'] ?? 0)] ?? null,
                Lead::TYPE_PROVIDER => $providerStatuses[(int) ($data['provider_lead_status_id'] ?? 0)] ?? null,
                Lead::TYPE_INVALID => $invalidReasons[(int) ($data['invalid_reason_id'] ?? 0)] ?? null,
                Lead::TYPE_FUTURE_CUSTOMER => $futureCustomerReasons[(int) ($data['future_customer_reason_id'] ?? 0)] ?? null,
                Lead::TYPE_FUTURE_PROVIDER => $futureProviderReasons[(int) ($data['future_provider_reason_id'] ?? 0)] ?? null,
                default => null,
            };

            $contextParts = array_values(array_filter([
                $categories[(string) ($data['service_category'] ?? '')] ?? null,
                $categories[(string) ($data['service_subcategory'] ?? '')] ?? null,
                $services[(string) ($data['service_name'] ?? '')] ?? null,
                $zones[(string) ($data['zone_id'] ?? '')] ?? null,
                $districts[(int) ($data['district_id'] ?? 0)] ?? null,
                ! empty($data['service_description']) ? Str::limit(trim((string) $data['service_description']), 80) : null,
            ]));

            $out[(int) $lead->id] = [
                'status_label' => is_string($statusLabel) && $statusLabel !== '' ? $statusLabel : null,
                'context_summary' => $contextParts !== [] ? implode(' · ', array_unique($contextParts)) : null,
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @param  list<string>  $storedKeys
     * @return array{last_call: ?array<string, mixed>, stats: array<string, int>, recent_models: Collection<int, SuperfoneCall>}
     */
    private function fetchCalls(array $allPhoneDigits, array $storedKeys): array
    {
        $emptyStats = ['total' => 0, 'answered' => 0, 'missed' => 0, 'outbound' => 0, 'inbound' => 0];
        if (! Schema::hasTable('superfone_calls')) {
            return ['last_call' => null, 'stats' => $emptyStats, 'recent_models' => collect()];
        }

        $baseQuery = SuperfoneCall::query()
            ->where(function (Builder $query) use ($allPhoneDigits, $storedKeys) {
                $query->whereIn('customer_phone_digits', $allPhoneDigits);
                if ($storedKeys !== []) {
                    $query->orWhereIn('customer_phone', $storedKeys);
                }
                foreach ($allPhoneDigits as $digits) {
                    $query->orWhere(function (Builder $inner) use ($digits) {
                        $this->wherePhoneMatches($inner, 'customer_phone', $digits);
                    });
                }
            });

        $statsRow = (clone $baseQuery)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN outcome = 'answered' THEN 1 ELSE 0 END) as answered")
            ->selectRaw("SUM(CASE WHEN outcome = 'missed' AND (direction IS NULL OR direction != 'OUTBOUND') THEN 1 ELSE 0 END) as missed")
            ->selectRaw("SUM(CASE WHEN direction = 'OUTBOUND' THEN 1 ELSE 0 END) as outbound")
            ->selectRaw("SUM(CASE WHEN direction = 'INBOUND' THEN 1 ELSE 0 END) as inbound")
            ->first();

        $stats = [
            'total' => (int) ($statsRow->total ?? 0),
            'answered' => (int) ($statsRow->answered ?? 0),
            'missed' => (int) ($statsRow->missed ?? 0),
            'outbound' => (int) ($statsRow->outbound ?? 0),
            'inbound' => (int) ($statsRow->inbound ?? 0),
        ];

        if ($stats['total'] === 0) {
            return ['last_call' => null, 'stats' => $stats, 'recent_models' => collect()];
        }

        $with = ['employee:id,first_name,last_name'];
        if (Schema::hasTable('leads')) {
            $with[] = 'lead:id,name,lead_type';
        }
        if (Schema::hasTable('bookings')) {
            $with[] = 'booking:id,readable_id,booking_status';
        }
        if (Schema::hasTable('providers')) {
            $with[] = 'provider:id,company_name,contact_person_name';
        }
        if (Schema::hasTable('lead_followups')) {
            $with[] = 'followup:id,remarks';
        }

        $recentCalls = (clone $baseQuery)
            ->with($with)
            ->orderByRaw('COALESCE(started_at, created_at) DESC')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $latest = $recentCalls->first();
        $lastCall = $latest ? $this->formatCallSummary($latest) : null;

        return [
            'last_call' => $lastCall,
            'stats' => $stats,
            'recent_models' => $recentCalls,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCallSummary(SuperfoneCall $call): array
    {
        $moment = $this->callMoment($call);
        $employee = $call->relationLoaded('employee') ? $call->employee : null;
        $followup = $call->relationLoaded('followup') ? $call->followup : null;
        $booking = $call->relationLoaded('booking') ? $call->booking : null;
        $lead = $call->relationLoaded('lead') ? $call->lead : null;
        $provider = $call->relationLoaded('provider') ? $call->provider : null;

        $agentName = $this->formatUserFullName($employee) ?: (trim((string) ($call->staff_name ?? '')) ?: null);
        $humanRemarks = CallWrapupService::humanRemarksText($call->wrapup_remarks)
            ?: CallWrapupService::humanRemarksText($followup?->remarks, is_string($call->summary_text) ? $call->summary_text : null);
        $summaryText = trim((string) ($call->summary_text ?? '')) ?: null;

        $wrapupPending = $call->wrapup_required_at !== null && $call->wrapup_completed_at === null;
        $linkedLabel = null;
        $linkedUrl = null;
        if ($booking) {
            $linkedLabel = 'Booking #'.($booking->readable_id ?: $booking->id);
            $linkedUrl = $this->safeRoute('admin.booking.details', [$booking->id]);
        } elseif ($lead) {
            $leadName = trim((string) ($lead->name ?? ''));
            $linkedLabel = 'Lead #'.$lead->id.($leadName !== '' && strcasecmp($leadName, 'Unknown') !== 0 ? ' · '.$leadName : '');
            $linkedUrl = $this->safeRoute('admin.lead.show', [$lead->id]);
        } elseif ($provider) {
            $linkedLabel = trim((string) ($provider->company_name ?: $provider->contact_person_name));
            $linkedUrl = $this->safeRoute('admin.provider.details', [$provider->id]);
        }

        return [
            'id' => (int) $call->id,
            'source' => 'superfone',
            'source_label' => 'Superfone',
            'is_manual' => false,
            'is_conference' => false,
            'conference_label' => null,
            'direction' => strtoupper((string) ($call->direction ?? '')),
            'direction_label' => $call->directionLabel(),
            'outcome' => (string) ($call->outcome ?? ''),
            'outcome_label' => $call->outcomeLabel(),
            'disposition' => $call->disposition,
            'duration_seconds' => $call->duration_seconds,
            'duration_label' => $call->durationLabel(),
            'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
            'at_human' => $moment ? $moment->diffForHumans() : null,
            'agent_name' => $agentName,
            'remarks' => $humanRemarks !== '' ? Str::limit($humanRemarks, 240) : null,
            'summary' => $summaryText ? Str::limit($summaryText, 240) : null,
            'has_recording' => $call->hasRecording(),
            'wrapup_pending' => $wrapupPending,
            'wrapup_url' => $wrapupPending ? $this->safeRoute('admin.calls.wrap-up.show', [$call->id]) : null,
            'linked_label' => $linkedLabel,
            'linked_url' => $linkedUrl,
            'url' => $this->safeRoute('admin.calls.show', [$call->id]),
        ];
    }

    /**
     * Find booking IDs referenced directly by manual booking call logs matching the searched phone(s).
     *
     * @param  list<string>  $allPhoneDigits
     * @return list<string>
     */
    private function findBookingIdsFromManualCalls(array $allPhoneDigits): array
    {
        if ($allPhoneDigits === []
            || ! Schema::hasTable('booking_followups')
            || ! Schema::hasColumn('booking_followups', 'contact_channel')) {
            return [];
        }

        $hasCalledNumber = Schema::hasColumn('booking_followups', 'called_number');
        $hasConference = Schema::hasColumn('booking_followups', 'conference_participants');
        if (! $hasCalledNumber && ! $hasConference) {
            return [];
        }

        $hasFollowupAt = Schema::hasColumn('booking_followups', 'followup_at');

        $rows = BookingFollowup::query()
            ->where('contact_channel', BookingFollowup::CHANNEL_CALL)
            ->where(function (Builder $q) {
                $q->whereNull('status')->orWhere('status', 'completed');
            })
            ->where(function (Builder $q) use ($allPhoneDigits, $hasCalledNumber, $hasConference) {
                foreach ($allPhoneDigits as $digits) {
                    if ($hasCalledNumber) {
                        $q->orWhere(function (Builder $inner) use ($digits) {
                            $this->wherePhoneMatches($inner, 'called_number', $digits);
                        });
                    }
                    if ($hasConference) {
                        $q->orWhere('conference_participants', 'like', '%'.$digits.'%');
                    }
                }
            })
            ->orderByRaw($hasFollowupAt ? 'COALESCE(followup_at, date, created_at) DESC' : 'COALESCE(date, created_at) DESC')
            ->orderByDesc('id')
            ->limit(15)
            ->get(array_values(array_filter([
                'id',
                'booking_id',
                $hasCalledNumber ? 'called_number' : null,
                $hasConference ? 'conference_participants' : null,
            ])));

        $ids = [];
        foreach ($rows as $row) {
            if (! $row->booking_id) {
                continue;
            }
            if ($this->followupDirectPhoneMatches($row, $allPhoneDigits)) {
                $ids[(string) $row->booking_id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Merge Superfone calls with manual call logs (lead_followups & booking_followups with contact_channel = 'call')
     * so Last Call, Call Stats, and the Calls timeline reflect both sources without double-counting Superfone-synced follow-ups.
     *
     * @param  array{last_call: ?array<string, mixed>, stats: ?array<string, int>, recent_models: Collection<int, SuperfoneCall>}  $superfoneResult
     * @param  array<string, bool>  $permissions
     * @param  list<string>  $allPhoneDigits
     * @param  Collection<int, Lead>  $leadModels
     * @param  Collection<int, Booking>  $bookingModels
     * @return array{
     *     last_call: ?array<string, mixed>,
     *     stats: ?array<string, int>,
     *     recent_models: Collection<int, SuperfoneCall>,
     *     manual_timeline_items: list<array<string, mixed>>,
     *     manual_lead_timeline_ids: list<int>,
     *     manual_booking_timeline_ids: list<int>
     * }
     */
    private function mergeManualCalls(
        array $superfoneResult,
        array $permissions,
        array $allPhoneDigits,
        Collection $leadModels,
        Collection $bookingModels,
        ?string $customerId,
        ?string $providerId,
        ?string $servicemanId,
    ): array {
        $canSeeAnyCalls = ($permissions['lead_view'] ?? false) || ($permissions['booking_view'] ?? false);
        if (! $canSeeAnyCalls) {
            return [
                'last_call' => null,
                'stats' => null,
                'recent_models' => collect(),
                'manual_timeline_items' => [],
                'manual_lead_timeline_ids' => [],
                'manual_booking_timeline_ids' => [],
            ];
        }

        $sfStats = is_array($superfoneResult['stats'] ?? null)
            ? $superfoneResult['stats']
            : ['total' => 0, 'answered' => 0, 'missed' => 0, 'outbound' => 0, 'inbound' => 0];

        $stats = [
            'total' => (int) ($sfStats['total'] ?? 0),
            'answered' => (int) ($sfStats['answered'] ?? 0),
            'missed' => (int) ($sfStats['missed'] ?? 0),
            'outbound' => (int) ($sfStats['outbound'] ?? 0),
            'inbound' => (int) ($sfStats['inbound'] ?? 0),
            'superfone_total' => (int) ($sfStats['total'] ?? 0),
            'manual_total' => 0,
        ];

        $leadIds = $leadModels->pluck('id')->map(fn ($id) => (int) $id)->all();
        $leadsById = $leadModels->keyBy(fn (Lead $l) => (int) $l->id);
        $bookingsById = $bookingModels->keyBy(fn (Booking $b) => (string) $b->id);

        $manualLeadCalls = ($permissions['lead_view'] ?? false)
            ? $this->fetchManualLeadCalls($allPhoneDigits, $leadIds)
            : collect();

        $manualBookingCalls = ($permissions['booking_view'] ?? false)
            ? $this->fetchManualBookingCalls($allPhoneDigits, $bookingModels, $customerId, $providerId, $servicemanId)
            : collect();

        /** @var ?SuperfoneCall $latestSfModel */
        $latestSfModel = $superfoneResult['recent_models']->first();
        $bestCall = $superfoneResult['last_call'];
        $bestTs = $latestSfModel ? ($this->callMoment($latestSfModel)?->timestamp ?? 0) : -1;

        $manualTimelineCandidates = [];
        $manualLeadTimelineIds = [];
        $manualBookingTimelineIds = [];

        foreach ($manualLeadCalls as $lf) {
            $moment = $this->toDisplayCarbon($lf->followup_at ?? $lf->created_at);
            $ts = $moment ? (int) $moment->timestamp : 0;
            $lead = $lf->relationLoaded('lead') && $lf->lead ? $lf->lead : $leadsById->get((int) $lf->lead_id);
            $summary = $this->formatManualCallSummary($lf, $lead, null, $moment);

            $stats['total']++;
            $stats['manual_total']++;
            if ($summary['outcome'] === 'answered') {
                $stats['answered']++;
            } elseif ($summary['outcome'] === 'missed' && $summary['direction'] !== 'OUTBOUND') {
                $stats['missed']++;
            }
            if ($summary['direction'] === 'OUTBOUND') {
                $stats['outbound']++;
            } else {
                $stats['inbound']++;
            }

            if ($bestCall === null || $ts > $bestTs) {
                $bestCall = $summary;
                $bestTs = $ts;
            }

            if ($this->followupHasManualCallMetadata($lf)) {
                $manualLeadTimelineIds[] = (int) $lf->id;
                $manualTimelineCandidates[] = $this->buildManualCallTimelineEvent($summary, $ts);
            }
        }

        foreach ($manualBookingCalls as $bf) {
            $moment = $this->toDisplayCarbon($bf->followup_at ?? $bf->date ?? $bf->created_at);
            $ts = $moment ? (int) $moment->timestamp : 0;
            $booking = $bf->relationLoaded('booking') && $bf->booking ? $bf->booking : $bookingsById->get((string) $bf->booking_id);
            $summary = $this->formatManualCallSummary($bf, null, $booking, $moment);

            $stats['total']++;
            $stats['manual_total']++;
            if ($summary['outcome'] === 'answered') {
                $stats['answered']++;
            } elseif ($summary['outcome'] === 'missed' && $summary['direction'] !== 'OUTBOUND') {
                $stats['missed']++;
            }
            if ($summary['direction'] === 'OUTBOUND') {
                $stats['outbound']++;
            } else {
                $stats['inbound']++;
            }

            if ($bestCall === null || $ts > $bestTs) {
                $bestCall = $summary;
                $bestTs = $ts;
            }

            if ($this->followupHasManualCallMetadata($bf)) {
                $manualBookingTimelineIds[] = (int) $bf->id;
                $manualTimelineCandidates[] = $this->buildManualCallTimelineEvent($summary, $ts);
            }
        }

        usort($manualTimelineCandidates, fn (array $a, array $b) => ($b['_ts'] ?? 0) <=> ($a['_ts'] ?? 0));
        $manualTimelineItems = array_slice($manualTimelineCandidates, 0, 12);

        return [
            'last_call' => $bestCall,
            'stats' => $stats,
            'recent_models' => $superfoneResult['recent_models'],
            'manual_timeline_items' => $manualTimelineItems,
            'manual_lead_timeline_ids' => $manualLeadTimelineIds,
            'manual_booking_timeline_ids' => $manualBookingTimelineIds,
        ];
    }

    /**
     * Fetch non-Superfone-synced manual call logs from lead_followups matching the searched phone(s).
     *
     * @param  list<string>  $allPhoneDigits
     * @param  list<int>  $leadIds
     * @return Collection<int, LeadFollowup>
     */
    private function fetchManualLeadCalls(array $allPhoneDigits, array $leadIds): Collection
    {
        if (! Schema::hasTable('lead_followups') || ! Schema::hasColumn('lead_followups', 'contact_channel')) {
            return collect();
        }

        $hasCalledNumber = Schema::hasColumn('lead_followups', 'called_number');
        $hasConference = Schema::hasColumn('lead_followups', 'conference_participants');
        if ($leadIds === [] && ! $hasCalledNumber && ! $hasConference) {
            return collect();
        }

        $with = ['createdBy:id,first_name,last_name'];
        if (Schema::hasTable('leads')) {
            $with[] = 'lead:id,name,lead_type';
        }

        $candidates = LeadFollowup::query()
            ->with($with)
            ->where('contact_channel', LeadFollowup::CHANNEL_CALL)
            ->where(function (Builder $q) {
                $q->whereNull('followup_status')->orWhere('followup_status', '!=', LeadFollowup::STATUS_RESCHEDULE);
            })
            ->where(function (Builder $q) use ($allPhoneDigits, $leadIds, $hasCalledNumber, $hasConference) {
                if ($leadIds !== []) {
                    if ($hasCalledNumber) {
                        $q->orWhere(function (Builder $inner) use ($leadIds) {
                            $inner->whereIn('lead_id', $leadIds)
                                ->where(function (Builder $blank) {
                                    $blank->whereNull('called_number')->orWhere('called_number', '');
                                });
                        });
                    } else {
                        $q->orWhereIn('lead_id', $leadIds);
                    }
                }

                foreach ($allPhoneDigits as $digits) {
                    if ($hasCalledNumber) {
                        $q->orWhere(function (Builder $inner) use ($digits) {
                            $this->wherePhoneMatches($inner, 'called_number', $digits);
                        });
                    }
                    if ($hasConference) {
                        $q->orWhere('conference_participants', 'like', '%'.$digits.'%');
                    }
                }
            })
            ->orderByRaw('COALESCE(followup_at, created_at) DESC')
            ->orderByDesc('id')
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        $linkedIds = $this->superfoneLinkedFollowupIds('lead_followup_id', $candidates->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $candidates->filter(function (LeadFollowup $lf) use ($linkedIds, $allPhoneDigits, $leadIds): bool {
            if (isset($linkedIds[(int) $lf->id])) {
                return false;
            }

            $rawCalled = trim((string) ($lf->called_number ?? ''));
            if ($rawCalled !== '') {
                return $this->followupDirectPhoneMatches($lf, $allPhoneDigits);
            }

            if ($this->followupConferenceMatches($lf, $allPhoneDigits)) {
                return true;
            }

            return $lf->lead_id !== null && in_array((int) $lf->lead_id, $leadIds, true);
        })->values();
    }

    /**
     * Fetch non-Superfone-synced manual call logs from booking_followups matching the searched phone(s).
     *
     * @param  list<string>  $allPhoneDigits
     * @param  Collection<int, Booking>  $bookingModels
     * @return Collection<int, BookingFollowup>
     */
    private function fetchManualBookingCalls(
        array $allPhoneDigits,
        Collection $bookingModels,
        ?string $customerId,
        ?string $providerId,
        ?string $servicemanId,
    ): Collection {
        if (! Schema::hasTable('booking_followups') || ! Schema::hasColumn('booking_followups', 'contact_channel')) {
            return collect();
        }

        $bookingIds = $bookingModels->pluck('id')->map(fn ($id) => (string) $id)->all();
        $hasCalledNumber = Schema::hasColumn('booking_followups', 'called_number');
        $hasConference = Schema::hasColumn('booking_followups', 'conference_participants');
        if ($bookingIds === [] && ! $hasCalledNumber && ! $hasConference) {
            return collect();
        }

        $hasFollowupAt = Schema::hasColumn('booking_followups', 'followup_at');
        $with = ['createdBy:id,first_name,last_name'];
        if (Schema::hasTable('bookings')) {
            $bookingCols = ['id', 'readable_id', 'booking_status', 'customer_id', 'provider_id'];
            if (Schema::hasColumn('bookings', 'serviceman_id')) {
                $bookingCols[] = 'serviceman_id';
            }
            $with[] = 'booking:'.implode(',', $bookingCols);
        }

        $candidates = BookingFollowup::query()
            ->with($with)
            ->where('contact_channel', BookingFollowup::CHANNEL_CALL)
            ->where(function (Builder $q) {
                $q->whereNull('status')->orWhere('status', 'completed');
            })
            ->where(function (Builder $q) use ($allPhoneDigits, $bookingIds, $hasCalledNumber, $hasConference) {
                if ($bookingIds !== []) {
                    if ($hasCalledNumber) {
                        $q->orWhere(function (Builder $inner) use ($bookingIds) {
                            $inner->whereIn('booking_id', $bookingIds)
                                ->where(function (Builder $blank) {
                                    $blank->whereNull('called_number')->orWhere('called_number', '');
                                });
                        });
                    } else {
                        $q->orWhereIn('booking_id', $bookingIds);
                    }
                }

                foreach ($allPhoneDigits as $digits) {
                    if ($hasCalledNumber) {
                        $q->orWhere(function (Builder $inner) use ($digits) {
                            $this->wherePhoneMatches($inner, 'called_number', $digits);
                        });
                    }
                    if ($hasConference) {
                        $q->orWhere('conference_participants', 'like', '%'.$digits.'%');
                    }
                }
            })
            ->orderByRaw($hasFollowupAt ? 'COALESCE(followup_at, date, created_at) DESC' : 'COALESCE(date, created_at) DESC')
            ->orderByDesc('id')
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        $linkedIds = $this->superfoneLinkedFollowupIds('booking_followup_id', $candidates->pluck('id')->map(fn ($id) => (int) $id)->all());
        $bookingsById = $bookingModels->keyBy(fn (Booking $b) => (string) $b->id);

        return $candidates->filter(function (BookingFollowup $bf) use ($linkedIds, $allPhoneDigits, $bookingsById, $customerId, $providerId, $servicemanId): bool {
            if (isset($linkedIds[(int) $bf->id])) {
                return false;
            }

            $rawCalled = trim((string) ($bf->called_number ?? ''));
            if ($rawCalled !== '') {
                return $this->followupDirectPhoneMatches($bf, $allPhoneDigits);
            }

            if ($this->followupConferenceMatches($bf, $allPhoneDigits)) {
                return true;
            }

            $booking = $bf->relationLoaded('booking') && $bf->booking
                ? $bf->booking
                : $bookingsById->get((string) $bf->booking_id);
            if (! $booking) {
                return false;
            }

            $for = strtolower(trim((string) ($bf->for ?? '')));
            if ($for === 'provider') {
                return ($providerId !== null && (string) $booking->provider_id === $providerId)
                    || ($servicemanId !== null && (string) $booking->serviceman_id === $servicemanId);
            }
            if ($for === 'customer') {
                return $customerId !== null && (string) $booking->customer_id === $customerId;
            }

            return true;
        })->values();
    }

    /**
     * @param  list<int>  $candidateIds
     * @return array<int, true>
     */
    private function superfoneLinkedFollowupIds(string $column, array $candidateIds): array
    {
        if ($candidateIds === []
            || ! Schema::hasTable('superfone_calls')
            || ! Schema::hasColumn('superfone_calls', $column)) {
            return [];
        }

        $linked = DB::table('superfone_calls')
            ->whereIn($column, $candidateIds)
            ->pluck($column)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $map = [];
        foreach ($linked as $id) {
            $map[$id] = true;
        }

        return $map;
    }

    /**
     * @param  list<string>  $allPhoneDigits
     */
    private function followupDirectPhoneMatches(LeadFollowup|BookingFollowup $followup, array $allPhoneDigits): bool
    {
        $calledDigits = self::normalizeInputDigits((string) ($followup->called_number ?? ''));
        if ($calledDigits !== '' && in_array($calledDigits, $allPhoneDigits, true)) {
            return true;
        }

        return $this->followupConferenceMatches($followup, $allPhoneDigits);
    }

    /**
     * @param  list<string>  $allPhoneDigits
     */
    private function followupConferenceMatches(LeadFollowup|BookingFollowup $followup, array $allPhoneDigits): bool
    {
        $participants = $followup->conference_participants;
        if (! is_array($participants) || $participants === []) {
            return false;
        }

        foreach ($participants as $participant) {
            if (! is_array($participant)) {
                continue;
            }
            $digits = self::normalizeInputDigits((string) ($participant['phone'] ?? ''));
            if ($digits !== '' && in_array($digits, $allPhoneDigits, true)) {
                return true;
            }
        }

        return false;
    }

    private function followupHasManualCallMetadata(LeadFollowup|BookingFollowup $followup): bool
    {
        return trim((string) ($followup->call_medium ?? '')) !== ''
            || trim((string) ($followup->call_direction ?? '')) !== ''
            || trim((string) ($followup->call_status ?? '')) !== ''
            || trim((string) ($followup->called_number ?? '')) !== ''
            || trim((string) ($followup->called_party_type ?? '')) !== ''
            || $followup->call_duration_seconds !== null
            || (is_array($followup->conference_participants) && $followup->conference_participants !== []);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatManualCallSummary(
        LeadFollowup|BookingFollowup $followup,
        ?Lead $lead,
        ?Booking $booking,
        ?Carbon $moment,
    ): array {
        $rawMedium = trim((string) ($followup->call_medium ?? ''));
        $mediumMeta = $rawMedium !== '' ? ManualCallLogWrapupService::callMediumMeta($rawMedium) : null;
        $source = match ($mediumMeta['key'] ?? null) {
            ManualCallLogWrapupService::SOURCE_WHATSAPP => 'whatsapp',
            ManualCallLogWrapupService::SOURCE_DIRECT => 'direct',
            default => 'manual',
        };
        $sourceLabel = match ($source) {
            'whatsapp' => 'WhatsApp Call',
            'direct' => 'Direct Call',
            default => $mediumMeta ? $mediumMeta['label'] : 'Manual Call',
        };

        $rawDirection = strtolower(trim((string) ($followup->call_direction ?? '')));
        $direction = $rawDirection === ManualCallLogWrapupService::DIRECTION_INBOUND ? 'INBOUND' : 'OUTBOUND';
        $directionLabel = $direction === 'INBOUND' ? translate('Inbound') : translate('Outbound');

        $rawStatus = strtolower(trim((string) ($followup->call_status ?? '')));
        $statusMeta = $rawStatus !== '' ? CallWrapupService::callStatusMeta($rawStatus) : null;
        $baseOutcome = ManualCallLogWrapupService::outcomeForCallStatus($rawStatus !== '' ? $rawStatus : null);
        if ($baseOutcome === 'answered') {
            $outcome = 'answered';
            $outcomeLabel = $statusMeta ? $statusMeta['short_label'] : translate('Answered');
        } elseif ($direction === 'INBOUND' && in_array($rawStatus, [CallWrapupService::CALL_STATUS_NO_ANSWER, CallWrapupService::CALL_STATUS_NOT_CONNECTED], true)) {
            $outcome = 'missed';
            $outcomeLabel = $statusMeta ? $statusMeta['short_label'] : translate('Missed');
        } else {
            $outcome = 'unanswered';
            $outcomeLabel = $statusMeta ? $statusMeta['short_label'] : translate('Not_Connected');
        }

        $durationSeconds = $followup->call_duration_seconds !== null ? (int) $followup->call_duration_seconds : null;
        $durationLabel = ManualCallLogWrapupService::formatDuration($durationSeconds);

        $agent = $followup->relationLoaded('createdBy') ? $followup->createdBy : null;
        $agentName = $this->formatUserFullName($agent);

        $remarks = trim((string) ($followup->remarks ?? ''));
        $summaryText = trim((string) ($followup->recording_summary ?? ''));

        $linkedLabel = null;
        $linkedUrl = null;
        $callTabUrl = null;
        if ($booking) {
            $linkedLabel = 'Booking #'.($booking->readable_id ?: $booking->id);
            $linkedUrl = $this->safeRoute('admin.booking.details', [$booking->id]);
            $callTabUrl = $linkedUrl ? $linkedUrl.(str_contains($linkedUrl, '?') ? '&' : '?').'activity=call' : null;
        } elseif ($followup instanceof BookingFollowup && $followup->booking_id) {
            $linkedLabel = 'Booking #'.$followup->booking_id;
            $linkedUrl = $this->safeRoute('admin.booking.details', [$followup->booking_id]);
            $callTabUrl = $linkedUrl ? $linkedUrl.(str_contains($linkedUrl, '?') ? '&' : '?').'activity=call' : null;
        } elseif ($lead) {
            $leadName = trim((string) ($lead->name ?? ''));
            $linkedLabel = 'Lead #'.$lead->id.($leadName !== '' && strcasecmp($leadName, 'Unknown') !== 0 ? ' · '.$leadName : '');
            $linkedUrl = $this->safeRoute('admin.lead.show', [$lead->id]);
            $callTabUrl = $linkedUrl ? $linkedUrl.(str_contains($linkedUrl, '?') ? '&' : '?').'activity=call' : null;
        } elseif ($followup instanceof LeadFollowup && $followup->lead_id) {
            $linkedLabel = 'Lead #'.$followup->lead_id;
            $linkedUrl = $this->safeRoute('admin.lead.show', [$followup->lead_id]);
            $callTabUrl = $linkedUrl ? $linkedUrl.(str_contains($linkedUrl, '?') ? '&' : '?').'activity=call' : null;
        }

        $isConference = $followup->isConferenceCall();
        $conferenceLabel = $isConference ? $followup->conferenceSummaryLabel() : null;

        return [
            'id' => (int) $followup->id,
            'source' => $source,
            'source_label' => $sourceLabel,
            'is_manual' => true,
            'is_conference' => $isConference,
            'conference_label' => $conferenceLabel,
            'direction' => $direction,
            'direction_label' => $directionLabel,
            'outcome' => $outcome,
            'outcome_label' => $outcomeLabel,
            'disposition' => $rawStatus !== '' ? $rawStatus : null,
            'duration_seconds' => $durationSeconds,
            'duration_label' => $durationLabel,
            'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
            'at_human' => $moment ? $moment->diffForHumans() : null,
            'agent_name' => $agentName,
            'remarks' => $remarks !== '' ? Str::limit($remarks, 240) : null,
            'summary' => $summaryText !== '' ? Str::limit($summaryText, 240) : null,
            'has_recording' => $followup->hasRecording(),
            'wrapup_pending' => false,
            'wrapup_url' => null,
            'linked_label' => $linkedLabel,
            'linked_url' => $linkedUrl,
            'url' => $callTabUrl ?: $linkedUrl,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function buildManualCallTimelineEvent(array $summary, int $ts): array
    {
        $tone = match (true) {
            $summary['outcome'] === 'missed' && $summary['direction'] !== 'OUTBOUND' => 'danger',
            $summary['outcome'] === 'answered' => 'success',
            default => 'warning',
        };
        $icon = $summary['direction'] === 'OUTBOUND'
            ? 'call_made'
            : ($summary['outcome'] === 'missed' ? 'phone_missed' : 'call_received');

        $badgeParts = array_filter([
            $summary['source_label'],
            ! empty($summary['is_conference']) ? 'Conference' : null,
            $summary['direction_label'].' · '.$summary['outcome_label'],
        ]);

        $contextParts = array_filter([
            $summary['linked_label'] ?? null,
            $summary['conference_label'] ?? null,
        ]);

        return [
            'category' => 'call',
            'icon' => $icon,
            'tone' => $tone,
            'badge' => implode(' · ', $badgeParts),
            'title' => ($summary['duration_label'] ?? '—') !== '—'
                ? 'Duration '.$summary['duration_label']
                : ($summary['source_label'] ?: 'Manual Call'),
            'body' => $summary['remarks'] ?: $summary['summary'],
            'actor' => $summary['agent_name'],
            'context' => $contextParts !== [] ? implode(' · ', $contextParts) : null,
            'at_label' => $summary['at_label'],
            'at_human' => $summary['at_human'],
            'url' => $summary['url'],
            '_ts' => $ts,
        ];
    }

    /**
     * @param  list<int>  $leadIds
     * @param  list<string>  $allPhoneDigits
     * @param  list<string>  $callBookingIds
     * @return array{models: Collection<int, Booking>, items: list<array<string, mixed>>, counts: array{total: int, open: int, completed: int, cancelled: int}}
     */
    private function fetchBookings(
        ?string $customerId,
        ?string $providerId,
        array $leadIds,
        array $allPhoneDigits,
        ?string $servicemanId = null,
        array $callBookingIds = [],
    ): array {
        $emptyCounts = ['total' => 0, 'open' => 0, 'completed' => 0, 'cancelled' => 0];
        if (! Schema::hasTable('bookings')) {
            return ['models' => collect(), 'items' => [], 'counts' => $emptyCounts];
        }

        $addressIds = [];
        if (Schema::hasTable('user_addresses')) {
            $addressIds = UserAddress::query()
                ->where(function (Builder $query) use ($allPhoneDigits) {
                    foreach ($allPhoneDigits as $digits) {
                        $query->orWhere(function (Builder $inner) use ($digits) {
                            $this->wherePhoneMatches($inner, 'contact_person_number', $digits);
                        });
                    }
                })
                ->limit(100)
                ->pluck('id')
                ->all();
        }

        if ($customerId === null && $providerId === null && $servicemanId === null && $leadIds === [] && $addressIds === [] && $callBookingIds === []) {
            return ['models' => collect(), 'items' => [], 'counts' => $emptyCounts];
        }

        $baseQuery = Booking::query()
            ->where(function (Builder $query) use ($customerId, $providerId, $servicemanId, $leadIds, $addressIds, $callBookingIds) {
                if ($customerId !== null) {
                    $query->orWhere('customer_id', $customerId);
                }
                if ($providerId !== null) {
                    $query->orWhere('provider_id', $providerId);
                }
                if ($servicemanId !== null && Schema::hasColumn('bookings', 'serviceman_id')) {
                    $query->orWhere('serviceman_id', $servicemanId);
                }
                if ($leadIds !== [] && Schema::hasColumn('bookings', 'lead_id')) {
                    $query->orWhereIn('lead_id', $leadIds);
                }
                if ($addressIds !== [] && Schema::hasColumn('bookings', 'service_address_id')) {
                    $query->orWhereIn('service_address_id', $addressIds);
                }
                if ($callBookingIds !== []) {
                    $query->orWhereIn('id', $callBookingIds);
                }
            });

        $countRow = (clone $baseQuery)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN booking_status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN booking_status IN ('canceled', 'cancelled') THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN booking_status NOT IN ('completed', 'canceled', 'cancelled', 'refunded') THEN 1 ELSE 0 END) as open_count")
            ->first();

        $counts = [
            'total' => (int) ($countRow->total ?? 0),
            'open' => (int) ($countRow->open_count ?? 0),
            'completed' => (int) ($countRow->completed ?? 0),
            'cancelled' => (int) ($countRow->cancelled ?? 0),
        ];

        if ($counts['total'] === 0) {
            return ['models' => collect(), 'items' => [], 'counts' => $counts];
        }

        $with = [];
        if (Schema::hasTable('categories')) {
            $with[] = 'category:id,name';
            $with[] = 'subCategory:id,name';
        }
        if (Schema::hasTable('providers')) {
            $with[] = 'provider:id,company_name,contact_person_name';
        }
        if (Schema::hasTable('users')) {
            $with[] = 'customer:id,first_name,last_name,phone';
            $with[] = 'assignee:id,first_name,last_name';
        }

        $models = (clone $baseQuery)
            ->with($with)
            ->orderByRaw("CASE WHEN booking_status NOT IN ('completed', 'canceled', 'cancelled', 'refunded') THEN 0 ELSE 1 END ASC")
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        $items = $models->map(function (Booking $booking) use ($customerId, $providerId): array {
            $role = 'Contact';
            if ($providerId !== null && (string) $booking->provider_id === (string) $providerId) {
                $role = 'Provider';
            } elseif ($customerId !== null && (string) $booking->customer_id === (string) $customerId) {
                $role = 'Customer';
            }

            $serviceName = implode(' · ', array_values(array_filter([
                $booking->relationLoaded('category') ? ($booking->category?->name ?? null) : null,
                $booking->relationLoaded('subCategory') ? ($booking->subCategory?->name ?? null) : null,
            ])));

            $counterparty = null;
            if ($role === 'Customer' && $booking->relationLoaded('provider') && $booking->provider) {
                $counterparty = trim((string) ($booking->provider->company_name ?: $booking->provider->contact_person_name));
            } elseif ($role === 'Provider' && $booking->relationLoaded('customer') && $booking->customer) {
                $counterparty = $this->formatUserFullName($booking->customer);
            }

            $schedule = $booking->service_schedule ? $this->formatIstDate($booking->service_schedule) : null;
            $status = (string) ($booking->booking_status ?? '');

            return [
                'id' => (string) $booking->id,
                'readable_id' => (string) ($booking->readable_id ?: $booking->id),
                'role' => $role,
                'status' => $status,
                'status_label' => ucwords(str_replace('_', ' ', $status)),
                'is_open' => $booking->isOpenBookingStatus(),
                'service' => $serviceName !== '' ? $serviceName : null,
                'counterparty' => $counterparty ?: null,
                'schedule_label' => $schedule,
                'amount' => $booking->total_booking_amount !== null ? round((float) $booking->total_booking_amount, 2) : null,
                'is_paid' => (bool) $booking->is_paid,
                'assignee' => $booking->relationLoaded('assignee') ? $this->formatUserFullName($booking->assignee) : null,
                'created_at_label' => $this->formatIstDate($booking->created_at),
                'url' => $this->safeRoute('admin.booking.details', [$booking->id]),
            ];
        })->values()->all();

        return [
            'models' => $models,
            'items' => $items,
            'counts' => $counts,
        ];
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @param  list<string>  $storedKeys
     * @return array{profile: ?array<string, mixed>, recent_messages: Collection<int, WhatsAppMessage>}
     */
    private function fetchWhatsApp(array $allPhoneDigits, array $storedKeys): array
    {
        $usersTable = config('whatsappmodule.tables.users', 'whatsapp_users');
        $messagesTable = config('whatsappmodule.tables.messages', 'whatsapp_messages');

        $waUser = null;
        if (Schema::hasTable($usersTable)) {
            $hasAltPhone = Schema::hasColumn($usersTable, 'alternate_phone');
            $waUser = WhatsAppUser::withoutGlobalScope('social_inbox_channel')
                ->where(function (Builder $q) use ($usersTable) {
                    if (Schema::hasColumn($usersTable, 'channel')) {
                        $q->where($usersTable.'.channel', 'whatsapp')
                            ->orWhereNull($usersTable.'.channel')
                            ->orWhere($usersTable.'.channel', '');
                    }
                })
                ->where(function (Builder $query) use ($allPhoneDigits, $storedKeys, $hasAltPhone) {
                    if ($storedKeys !== []) {
                        $query->whereIn('phone', $storedKeys);
                        if ($hasAltPhone) {
                            $query->orWhereIn('alternate_phone', $storedKeys);
                        }
                    }
                    foreach ($allPhoneDigits as $digits) {
                        $query->orWhere('phone', 'like', '%'.$digits);
                        if ($hasAltPhone) {
                            $query->orWhere('alternate_phone', 'like', '%'.$digits);
                        }
                    }
                })
                ->orderByDesc('updated_at')
                ->first();
        }

        $recentMessages = collect();
        $unreadCount = 0;
        $totalMessages = 0;
        $aiMessageCount = 0;
        $lastMessageAt = null;
        $lastUserMessage = null;
        $lastAiMessage = null;
        $lastOutboundMessage = null;
        $chatPhone = $waUser?->phone;

        if (Schema::hasTable($messagesTable)) {
            $hasChannelCol = Schema::hasColumn($messagesTable, 'channel');
            $hasSentByCol = Schema::hasColumn($messagesTable, 'sent_by');
            $hasSentByIdCol = Schema::hasColumn($messagesTable, 'sent_by_id');

            $msgBase = WhatsAppMessage::withoutGlobalScope('social_inbox_channel')
                ->where(function (Builder $q) use ($messagesTable, $hasChannelCol) {
                    if ($hasChannelCol) {
                        $q->where($messagesTable.'.channel', 'whatsapp')
                            ->orWhereNull($messagesTable.'.channel')
                            ->orWhere($messagesTable.'.channel', '');
                    }
                })
                ->where(function (Builder $query) use ($allPhoneDigits, $storedKeys) {
                    if ($storedKeys !== []) {
                        $query->whereIn('phone', $storedKeys);
                    }
                    foreach ($allPhoneDigits as $digits) {
                        $query->orWhere('phone', 'like', '%'.$digits);
                    }
                });

            $totalMessages = (clone $msgBase)->count();
            if ($totalMessages > 0) {
                $unreadCount = (clone $msgBase)
                    ->whereRaw("UPPER(COALESCE(direction, '')) = 'IN'")
                    ->whereNull('admin_seen_at')
                    ->count();

                $recentMessages = (clone $msgBase)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(15)
                    ->get();

                $latestMsg = $recentMessages->first();
                $lastMessageAt = $latestMsg?->created_at;
                if (! $chatPhone && $latestMsg?->phone) {
                    $chatPhone = (string) $latestMsg->phone;
                }

                // Latest inbound message from the user
                $latestIn = (clone $msgBase)
                    ->whereRaw("UPPER(COALESCE(direction, '')) = 'IN'")
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();
                if ($latestIn) {
                    $lastUserMessage = $this->formatWhatsAppMessageSnippet($latestIn);
                }

                // Latest outbound message overall (AI or Staff)
                $latestOut = (clone $msgBase)
                    ->whereRaw("UPPER(COALESCE(direction, '')) = 'OUT'")
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();
                if ($latestOut) {
                    $lastOutboundMessage = $this->formatWhatsAppMessageSnippet($latestOut);
                }

                // Latest AI outbound message + AI message count
                $aiQuery = (clone $msgBase)
                    ->whereRaw("UPPER(COALESCE(direction, '')) = 'OUT'")
                    ->where(function (Builder $q) use ($hasSentByCol, $hasSentByIdCol) {
                        if ($hasSentByCol) {
                            $q->whereRaw("UPPER(COALESCE(sent_by, '')) = 'AI'");
                        }
                        if ($hasSentByCol && $hasSentByIdCol) {
                            $q->orWhere(function (Builder $inner) {
                                $inner->whereNull('sent_by_id')
                                    ->where(function (Builder $s) {
                                        $s->whereNull('sent_by')->orWhere('sent_by', '');
                                    });
                            });
                        } elseif ($hasSentByIdCol) {
                            $q->whereNull('sent_by_id');
                        }
                    });

                $aiMessageCount = (clone $aiQuery)->count();
                $latestAi = (clone $aiQuery)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();
                if ($latestAi) {
                    $lastAiMessage = $this->formatWhatsAppMessageSnippet($latestAi);
                }
            }
        }

        if ($waUser === null && $totalMessages === 0) {
            return ['profile' => null, 'recent_messages' => collect()];
        }

        $threadStatus = null;
        if ($chatPhone && Schema::hasTable('whatsapp_chat_thread_meta') && Schema::hasTable('whatsapp_chat_statuses')) {
            $meta = WhatsAppChatThreadMeta::query()
                ->with('status:id,name,color')
                ->whereIn('phone', WhatsAppThreadPhoneKeys::keys($chatPhone))
                ->first();
            if ($meta?->status) {
                $threadStatus = (string) $meta->status->name;
            }
        }

        $chatUrl = $chatPhone
            ? $this->safeRoute('admin.whatsapp.conversations.index', ['channel' => 'whatsapp', 'tab' => 'chats', 'phone' => $chatPhone])
            : null;

        $recentFormatted = $recentMessages
            ->map(fn (WhatsAppMessage $m): array => $this->formatWhatsAppMessageSnippet($m))
            ->values()
            ->all();

        return [
            'profile' => [
                'phone' => $chatPhone,
                'name' => trim((string) ($waUser?->name ?? '')) ?: null,
                'type' => $waUser?->type ? ucfirst(strtolower((string) $waUser->type)) : null,
                'handled_by' => $this->resolveHandlerName($waUser?->handled_by),
                'human_support_requested' => $waUser?->human_support_requested_at !== null,
                'thread_status' => $threadStatus,
                'total_messages' => $totalMessages,
                'ai_message_count' => $aiMessageCount,
                'unread_count' => $unreadCount,
                'last_message_label' => $this->formatIstDate($lastMessageAt),
                'last_message_human' => $this->formatHumanTime($lastMessageAt),
                'last_user_message' => $lastUserMessage,
                'last_ai_message' => $lastAiMessage,
                'last_outbound_message' => $lastOutboundMessage,
                'recent_messages' => $recentFormatted,
                'url' => $chatUrl,
            ],
            'recent_messages' => $recentMessages,
        ];
    }

    private function isAiWhatsAppMessage(WhatsAppMessage $msg): bool
    {
        if (strtoupper((string) $msg->direction) !== 'OUT') {
            return false;
        }
        $sentBy = trim((string) ($msg->sent_by ?? ''));
        if (strcasecmp($sentBy, 'AI') === 0) {
            return true;
        }

        return empty($msg->sent_by_id) && $sentBy === '';
    }

    /**
     * @return array<string, mixed>
     */
    private function formatWhatsAppMessageSnippet(WhatsAppMessage $msg): array
    {
        $moment = $this->toDisplayCarbon($msg->created_at);
        $isInbound = strtoupper((string) $msg->direction) === 'IN';
        $isAi = ! $isInbound && $this->isAiWhatsAppMessage($msg);

        $text = trim((string) ($msg->message_text ?? ''));
        if ($text === '') {
            $type = strtolower((string) ($msg->message_type ?? 'media'));
            $text = '['.ucfirst($type).']';
        }

        $senderLabel = 'User';
        if (! $isInbound) {
            if ($isAi) {
                $senderLabel = 'AI';
            } elseif (! empty($msg->sent_by_id)) {
                $senderLabel = $this->resolveHandlerName((string) $msg->sent_by_id) ?: (trim((string) ($msg->sent_by ?? '')) ?: 'Staff');
            } else {
                $senderLabel = trim((string) ($msg->sent_by ?? '')) ?: 'Staff';
            }
        }

        return [
            'id' => (int) $msg->id,
            'direction' => $isInbound ? 'IN' : 'OUT',
            'is_inbound' => $isInbound,
            'is_ai' => $isAi,
            'sender_label' => $senderLabel,
            'message_type' => strtolower((string) ($msg->message_type ?? 'text')),
            'text' => Str::limit($text, 280),
            'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
            'at_human' => $moment ? $moment->diffForHumans() : null,
        ];
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @return list<array{group_name: string, contact_name: ?string}>
     */
    private function fetchProviderGroupContacts(array $allPhoneDigits): array
    {
        if (! Schema::hasTable('whatsapp_provider_group_contacts') || ! Schema::hasTable('whatsapp_provider_groups')) {
            return [];
        }

        return WhatsAppProviderGroupContact::query()
            ->with('group:id,name')
            ->where(function (Builder $query) use ($allPhoneDigits) {
                foreach ($allPhoneDigits as $digits) {
                    $query->orWhere(function (Builder $inner) use ($digits) {
                        $this->wherePhoneMatches($inner, 'phone', $digits);
                    });
                }
            })
            ->limit(6)
            ->get()
            ->map(fn (WhatsAppProviderGroupContact $contact) => [
                'group_name' => (string) ($contact->group?->name ?? 'Provider Group'),
                'contact_name' => trim((string) ($contact->name ?? '')) ?: null,
            ])
            ->values()
            ->all();
    }

    /**
     * Merge all permitted interactions into one unified newest-first timeline.
     *
     * @param  array<string, bool>  $permissions
     * @param  list<string>  $allPhoneDigits
     * @param  Collection<int, SuperfoneCall>  $calls
     * @param  Collection<int, Lead>  $leadModels
     * @param  Collection<int, Booking>  $bookingModels
     * @param  Collection<int, WhatsAppMessage>  $whatsappMessages
     * @param  array<string, mixed>|null  $whatsappProfile
     * @param  list<array<string, mixed>>  $manualCallTimelineItems
     * @param  list<int>  $manualLeadCallTimelineIds
     * @param  list<int>  $manualBookingCallTimelineIds
     * @return list<array<string, mixed>>
     */
    private function buildInteractionsTimeline(
        array $permissions,
        array $allPhoneDigits,
        Collection $calls,
        Collection $leadModels,
        Collection $bookingModels,
        Collection $whatsappMessages,
        ?array $whatsappProfile,
        ?Provider $provider,
        ?User $customer,
        array $manualCallTimelineItems = [],
        array $manualLeadCallTimelineIds = [],
        array $manualBookingCallTimelineIds = [],
    ): array {
        $events = collect();
        $leadIds = $leadModels->pluck('id')->map(fn ($id) => (int) $id)->all();
        $bookingIds = $bookingModels->pluck('id')->map(fn ($id) => (string) $id)->all();
        $bookingReadableById = $bookingModels->mapWithKeys(fn (Booking $b) => [(string) $b->id => (string) ($b->readable_id ?: $b->id)])->all();
        $callLinkedLeadFollowupIds = $calls->pluck('lead_followup_id')->filter()->map(fn ($id) => (int) $id)->all();
        $callLinkedBookingFollowupIds = $calls->pluck('booking_followup_id')->filter()->map(fn ($id) => (int) $id)->all();

        // 1. Superfone Calls
        foreach ($calls as $call) {
            $moment = $this->callMoment($call);
            $summary = $this->formatCallSummary($call);
            $body = $summary['remarks'] ?: $summary['summary'];
            $tone = match (true) {
                $call->outcome === 'missed' && $call->direction !== 'OUTBOUND' => 'danger',
                $call->outcome === 'answered' => 'success',
                default => 'warning',
            };

            $events->push([
                'category' => 'call',
                'icon' => $call->direction === 'OUTBOUND' ? 'call_made' : ($call->outcome === 'missed' ? 'phone_missed' : 'call_received'),
                'tone' => $tone,
                'badge' => 'Superfone · '.$summary['direction_label'].' · '.$summary['outcome_label'],
                'title' => $summary['duration_label'] !== '—' ? 'Duration '.$summary['duration_label'] : ($call->disposition ?: 'Call'),
                'body' => $body,
                'actor' => $summary['agent_name'],
                'context' => $summary['linked_label'],
                'at_label' => $summary['at_label'],
                'at_human' => $summary['at_human'],
                'url' => $summary['url'],
                '_ts' => $moment?->timestamp ?? 0,
            ]);
        }

        // 1b. Manual Call Logs (Lead & Booking Call Logs)
        foreach ($manualCallTimelineItems as $manualEvent) {
            $events->push($manualEvent);
        }

        // 2. Lead Follow-ups (excluding pure auto-synced Superfone clones and manual call logs already shown as Calls)
        if ($permissions['lead_view'] && Schema::hasTable('lead_followups')) {
            $leadFollowups = LeadFollowup::query()
                ->with(['createdBy:id,first_name,last_name'])
                ->where(function (Builder $query) use ($leadIds, $allPhoneDigits) {
                    if ($leadIds !== []) {
                        $query->orWhereIn('lead_id', $leadIds);
                    }
                    foreach ($allPhoneDigits as $digits) {
                        $query->orWhere(function (Builder $inner) use ($digits) {
                            $this->wherePhoneMatches($inner, 'called_number', $digits);
                        });
                    }
                })
                ->orderByRaw('COALESCE(followup_at, created_at) DESC')
                ->orderByDesc('id')
                ->limit(12)
                ->get();

            foreach ($leadFollowups as $followup) {
                if (in_array((int) $followup->id, $manualLeadCallTimelineIds, true)) {
                    continue;
                }
                if (in_array((int) $followup->id, $callLinkedLeadFollowupIds, true)
                    && CallWrapupService::remarksAreAutoOnly($followup->remarks)
                ) {
                    continue;
                }

                $moment = $this->toIstCarbon($followup->followup_at ?? $followup->created_at);
                $channel = $followup->contactChannelLabel() ?: translate('Follow_up');
                $body = trim((string) ($followup->remarks ?: $followup->recording_summary ?: ''));

                $events->push([
                    'category' => 'followup',
                    'icon' => $followup->contact_channel === LeadFollowup::CHANNEL_WHATSAPP ? 'chat' : 'event_repeat',
                    'tone' => $followup->isRescheduled() ? 'warning' : 'primary',
                    'badge' => 'Lead Follow-up · '.$followup->followupStatusLabel(),
                    'title' => $channel.($followup->lead_id ? ' · Lead #'.$followup->lead_id : ''),
                    'body' => $body !== '' ? Str::limit($body, 220) : null,
                    'actor' => $this->formatUserFullName($followup->createdBy),
                    'context' => $followup->next_followup_at
                        ? 'Next: '.$this->formatIstDate($followup->next_followup_at)
                        : null,
                    'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'at_human' => $moment ? $moment->diffForHumans() : null,
                    'url' => $followup->lead_id ? $this->safeRoute('admin.lead.show', [$followup->lead_id]) : null,
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        // 3. Lead Comments
        if ($permissions['lead_view'] && $leadIds !== [] && Schema::hasTable('lead_comments')) {
            $comments = LeadComment::query()
                ->with('createdBy:id,first_name,last_name')
                ->whereIn('lead_id', $leadIds)
                ->orderByDesc('created_at')
                ->limit(6)
                ->get();

            foreach ($comments as $comment) {
                $moment = $this->toIstCarbon($comment->created_at);
                $events->push([
                    'category' => 'note',
                    'icon' => $comment->is_pinned ? 'push_pin' : 'sticky_note_2',
                    'tone' => 'neutral',
                    'badge' => $comment->is_pinned ? 'Pinned Lead Note' : 'Lead Note',
                    'title' => 'Lead #'.$comment->lead_id,
                    'body' => Str::limit(trim((string) $comment->body), 220) ?: null,
                    'actor' => $this->formatUserFullName($comment->createdBy),
                    'context' => null,
                    'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'at_human' => $moment ? $moment->diffForHumans() : null,
                    'url' => $this->safeRoute('admin.lead.show', [$comment->lead_id]),
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        // 4. Outbound Enquiries
        if ($permissions['lead_view'] && Schema::hasTable('lead_outbound_enquiries')) {
            $enquiries = LeadOutboundEnquiry::query()
                ->with(['createdBy:id,first_name,last_name', 'handledBy:id,first_name,last_name'])
                ->where(function (Builder $query) use ($leadIds, $allPhoneDigits) {
                    if ($leadIds !== []) {
                        $query->orWhereIn('lead_id', $leadIds);
                    }
                    foreach ($allPhoneDigits as $digits) {
                        $query->orWhere(function (Builder $inner) use ($digits) {
                            $this->wherePhoneMatches($inner, 'phone_number', $digits);
                        });
                    }
                })
                ->orderByRaw('COALESCE(contacted_at, created_at) DESC')
                ->limit(6)
                ->get();

            foreach ($enquiries as $enquiry) {
                $moment = $this->toIstCarbon($enquiry->contacted_at ?? $enquiry->created_at);
                $body = trim((string) ($enquiry->remarks ?: $enquiry->recording_summary ?: ''));
                $events->push([
                    'category' => 'followup',
                    'icon' => 'outbound',
                    'tone' => 'info',
                    'badge' => 'Outbound Enquiry'.($enquiry->status ? ' · '.ucwords(str_replace('_', ' ', (string) $enquiry->status)) : ''),
                    'title' => $enquiry->contacted_through ? ucfirst((string) $enquiry->contacted_through) : 'Outbound contact',
                    'body' => $body !== '' ? Str::limit($body, 220) : null,
                    'actor' => $this->formatUserFullName($enquiry->handledBy) ?: $this->formatUserFullName($enquiry->createdBy),
                    'context' => $enquiry->lead_id ? 'Lead #'.$enquiry->lead_id : null,
                    'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'at_human' => $moment ? $moment->diffForHumans() : null,
                    'url' => $enquiry->lead_id ? $this->safeRoute('admin.lead.show', [$enquiry->lead_id]) : null,
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        // 5. Booking Follow-ups
        if ($permissions['booking_view'] && Schema::hasTable('booking_followups')) {
            $bookingFollowups = BookingFollowup::query()
                ->with('createdBy:id,first_name,last_name')
                ->where(function (Builder $query) use ($bookingIds, $allPhoneDigits) {
                    if ($bookingIds !== []) {
                        $query->orWhereIn('booking_id', $bookingIds);
                    }
                    foreach ($allPhoneDigits as $digits) {
                        $query->orWhere(function (Builder $inner) use ($digits) {
                            $this->wherePhoneMatches($inner, 'called_number', $digits);
                        });
                    }
                })
                ->orderByRaw('COALESCE(followup_at, date, created_at) DESC')
                ->orderByDesc('id')
                ->limit(12)
                ->get();

            foreach ($bookingFollowups as $bf) {
                if (in_array((int) $bf->id, $manualBookingCallTimelineIds, true)) {
                    continue;
                }
                if (in_array((int) $bf->id, $callLinkedBookingFollowupIds, true)
                    && CallWrapupService::remarksAreAutoOnly($bf->remarks)
                ) {
                    continue;
                }

                $moment = $this->toIstCarbon($bf->followup_at ?? $bf->date ?? $bf->created_at);
                $readable = $bookingReadableById[(string) $bf->booking_id] ?? (string) $bf->booking_id;
                $body = trim((string) ($bf->remarks ?: $bf->recording_summary ?: $bf->reason ?: ''));

                $events->push([
                    'category' => 'followup',
                    'icon' => 'assignment_turned_in',
                    'tone' => $bf->isRescheduled() ? 'warning' : 'info',
                    'badge' => 'Booking Follow-up · '.$bf->followupStatusLabel(),
                    'title' => 'Booking #'.$readable.($bf->for ? ' ('.ucfirst((string) $bf->for).')' : ''),
                    'body' => $body !== '' ? Str::limit($body, 220) : null,
                    'actor' => $this->formatUserFullName($bf->createdBy),
                    'context' => $bf->reason && $bf->reason !== $body ? Str::limit((string) $bf->reason, 80) : null,
                    'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'at_human' => $moment ? $moment->diffForHumans() : null,
                    'url' => $bf->booking_id ? $this->safeRoute('admin.booking.details', [$bf->booking_id]) : null,
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        // 6. Booking Comments
        if ($permissions['booking_view'] && $bookingIds !== [] && Schema::hasTable('booking_comments')) {
            $bComments = BookingComment::query()
                ->with('createdBy:id,first_name,last_name')
                ->whereIn('booking_id', $bookingIds)
                ->orderByDesc('created_at')
                ->limit(6)
                ->get();

            foreach ($bComments as $comment) {
                $moment = $this->toIstCarbon($comment->created_at);
                $readable = $bookingReadableById[(string) $comment->booking_id] ?? (string) $comment->booking_id;
                $events->push([
                    'category' => 'note',
                    'icon' => $comment->is_pinned ? 'push_pin' : 'comment',
                    'tone' => 'neutral',
                    'badge' => $comment->is_pinned ? 'Pinned Booking Note' : 'Booking Note',
                    'title' => 'Booking #'.$readable,
                    'body' => Str::limit(trim((string) $comment->body), 220) ?: null,
                    'actor' => $this->formatUserFullName($comment->createdBy),
                    'context' => null,
                    'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'at_human' => $moment ? $moment->diffForHumans() : null,
                    'url' => $this->safeRoute('admin.booking.details', [$comment->booking_id]),
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        // 7. WhatsApp Messages (User inbound, AI replies, and Staff replies)
        if ($permissions['whatsapp_chat_view']) {
            $waUrl = $whatsappProfile['url'] ?? null;
            foreach ($whatsappMessages as $msg) {
                $moment = $this->toDisplayCarbon($msg->created_at);
                $snippet = $this->formatWhatsAppMessageSnippet($msg);
                $isInbound = $snippet['is_inbound'];
                $isAi = $snippet['is_ai'];

                $badge = $isInbound
                    ? 'WhatsApp · User'
                    : ($isAi ? 'WhatsApp · AI' : 'WhatsApp · Staff');
                $icon = $isInbound ? 'chat' : ($isAi ? 'smart_toy' : 'forum');
                $tone = $isInbound ? 'whatsapp' : ($isAi ? 'ai' : 'info');
                $title = $isInbound
                    ? 'User message'
                    : ($isAi ? 'AI reply' : 'Staff reply');

                $events->push([
                    'category' => 'whatsapp',
                    'icon' => $icon,
                    'tone' => $tone,
                    'badge' => $badge,
                    'title' => $title,
                    'body' => $snippet['text'],
                    'actor' => ! $isInbound ? $snippet['sender_label'] : null,
                    'context' => null,
                    'at_label' => $snippet['at_label'],
                    'at_human' => $snippet['at_human'],
                    'url' => $waUrl,
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        // 8. Provider / Customer Incidents (complaints, no-shows, feedback notes)
        if ($provider && $permissions['provider_view'] && Schema::hasTable('provider_incidents')) {
            $incidents = ProviderIncident::query()
                ->with('createdBy:id,first_name,last_name')
                ->where('provider_id', $provider->id)
                ->orderByDesc('created_at')
                ->limit(4)
                ->get();

            foreach ($incidents as $incident) {
                $moment = $this->toIstCarbon($incident->created_at);
                $tags = is_array($incident->tags) ? implode(', ', array_filter($incident->tags)) : '';
                $events->push([
                    'category' => 'note',
                    'icon' => 'flag',
                    'tone' => ((int) ($incident->score_delta ?? 0)) < 0 ? 'danger' : 'info',
                    'badge' => 'Provider Feedback · '.ucwords(strtolower(str_replace('_', ' ', (string) ($incident->incident_type ?? 'Note')))),
                    'title' => $tags !== '' ? $tags : 'Performance entry',
                    'body' => Str::limit(trim((string) ($incident->notes ?? '')), 200) ?: null,
                    'actor' => $this->formatUserFullName($incident->createdBy),
                    'context' => null,
                    'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'at_human' => $moment ? $moment->diffForHumans() : null,
                    'url' => $this->safeRoute('admin.provider.details', [$provider->id]),
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        if ($customer && $permissions['customer_view'] && Schema::hasTable('customer_incidents')) {
            $incidents = CustomerIncident::query()
                ->with('createdBy:id,first_name,last_name')
                ->where('customer_id', $customer->id)
                ->orderByDesc('created_at')
                ->limit(4)
                ->get();

            foreach ($incidents as $incident) {
                $moment = $this->toIstCarbon($incident->created_at);
                $tags = is_array($incident->tags) ? implode(', ', array_filter($incident->tags)) : '';
                $events->push([
                    'category' => 'note',
                    'icon' => 'flag',
                    'tone' => ((int) ($incident->score_delta ?? 0)) < 0 ? 'danger' : 'info',
                    'badge' => 'Customer Feedback · '.ucwords(strtolower(str_replace('_', ' ', (string) ($incident->incident_type ?? 'Note')))),
                    'title' => $tags !== '' ? $tags : 'Feedback entry',
                    'body' => Str::limit(trim((string) ($incident->notes ?? '')), 200) ?: null,
                    'actor' => $this->formatUserFullName($incident->createdBy),
                    'context' => null,
                    'at_label' => $moment ? $moment->format('d M Y, h:i A') : '—',
                    'at_human' => $moment ? $moment->diffForHumans() : null,
                    'url' => $this->safeRoute('admin.customer.detail', [$customer->id]),
                    '_ts' => $moment?->timestamp ?? 0,
                ]);
            }
        }

        return $events
            ->sortByDesc('_ts')
            ->take(25)
            ->map(function (array $item): array {
                unset($item['_ts']);

                return $item;
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProviderCard(Provider $provider, ?User $serviceman): array
    {
        $zoneName = null;
        if (Schema::hasTable('zones') && ! empty($provider->zone_id)) {
            $zoneName = Zone::query()->whereKey($provider->zone_id)->value('name');
        }

        $areaName = null;
        if (Schema::hasTable('provider_area') && Schema::hasTable('customer_lead_areas')) {
            $areaName = DB::table('provider_area')
                ->join('customer_lead_areas', 'customer_lead_areas.id', '=', 'provider_area.area_id')
                ->where('provider_area.provider_id', $provider->id)
                ->value('customer_lead_areas.name');
        }

        $services = [];
        if (Schema::hasTable('subscribed_services') && Schema::hasTable('categories')) {
            $services = DB::table('subscribed_services')
                ->join('categories', 'categories.id', '=', 'subscribed_services.sub_category_id')
                ->where('subscribed_services.provider_id', $provider->id)
                ->where('subscribed_services.is_subscribed', 1)
                ->limit(6)
                ->pluck('categories.name')
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $approvalLabel = match ((int) ($provider->is_approved ?? 0)) {
            1 => 'Approved',
            2 => 'Pending Approval',
            0 => 'Denied',
            default => 'Unknown',
        };

        $locationParts = array_values(array_filter([
            $areaName,
            $provider->district ?? null,
            $zoneName,
        ]));

        return [
            'id' => (string) $provider->id,
            'company_name' => trim((string) ($provider->company_name ?? '')) ?: trim((string) ($provider->contact_person_name ?? 'Provider')),
            'contact_person' => trim((string) ($provider->contact_person_name ?? '')) ?: null,
            'company_phone' => trim((string) ($provider->company_phone ?? '')) ?: null,
            'contact_phone' => trim((string) ($provider->contact_person_phone ?? '')) ?: null,
            'approval_status' => $approvalLabel,
            'is_approved' => (int) ($provider->is_approved ?? 0) === 1,
            'is_active' => (bool) ($provider->is_active ?? false),
            'is_suspended' => (bool) ($provider->is_suspended ?? false),
            'avg_rating' => $provider->avg_rating !== null ? round((float) $provider->avg_rating, 1) : null,
            'rating_count' => (int) ($provider->rating_count ?? 0),
            'order_count' => (int) ($provider->order_count ?? 0),
            'location' => $locationParts !== [] ? implode(' · ', array_unique($locationParts)) : (trim((string) ($provider->company_address ?? '')) ?: null),
            'services' => $services,
            'serviceman_name' => $serviceman ? $this->formatUserFullName($serviceman) : null,
            'url' => $this->safeRoute('admin.provider.details', [$provider->id]),
        ];
    }

    /**
     * @param  array{total: int, open: int, completed: int, cancelled: int}  $bookingCounts
     * @return array<string, mixed>
     */
    private function formatCustomerCard(User $customer, array $bookingCounts): array
    {
        $addressLine = null;
        if (Schema::hasTable('user_addresses')) {
            $addr = UserAddress::query()
                ->where('user_id', $customer->id)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->first();
            if ($addr) {
                $parts = array_values(array_filter([
                    trim((string) ($addr->address ?? '')),
                    trim((string) ($addr->landmark ?? '')),
                    trim((string) ($addr->city ?? '')),
                ]));
                $addressLine = $parts !== [] ? implode(', ', array_unique($parts)) : null;
            }
        }

        return [
            'id' => (string) $customer->id,
            'name' => $this->formatUserFullName($customer) ?: (string) ($customer->phone ?? 'Customer'),
            'phone' => trim((string) ($customer->phone ?? '')) ?: null,
            'email' => trim((string) ($customer->email ?? '')) ?: null,
            'is_active' => (bool) ($customer->is_active ?? true),
            'address' => $addressLine,
            'bookings_total' => $bookingCounts['total'],
            'bookings_open' => $bookingCounts['open'],
            'bookings_completed' => $bookingCounts['completed'],
            'created_at_label' => $this->formatIstDate($customer->created_at),
            'url' => $this->safeRoute('admin.customer.detail', [$customer->id]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStaffCard(User $staff): array
    {
        return [
            'id' => (string) $staff->id,
            'name' => $this->formatUserFullName($staff) ?: (string) ($staff->email ?? 'Staff'),
            'email' => trim((string) ($staff->email ?? '')) ?: null,
            'phone' => trim((string) ($staff->phone ?? '')) ?: null,
            'role_label' => $staff->user_type === 'super-admin' ? 'Super Admin' : 'Employee',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $leadsItems
     * @param  array<string, mixed>|null  $whatsappProfile
     * @param  list<array{group_name: string, contact_name: ?string}>  $providerGroups
     * @param  array{total: int, open: int, completed: int, cancelled: int}  $bookingsCounts
     * @return list<array{label: string, tone: string}>
     */
    private function buildClassifications(
        ?Provider $provider,
        ?User $serviceman,
        ?User $customer,
        ?User $staff,
        array $leadsItems,
        int $openLeadsCount,
        ?array $whatsappProfile,
        array $providerGroups,
        array $bookingsCounts,
    ): array {
        $badges = [];

        if ($staff) {
            $badges[] = ['label' => 'Internal Staff', 'tone' => 'violet'];
        }
        if ($provider) {
            $label = ((int) ($provider->is_approved ?? 0) === 1) ? 'Provider' : 'Provider (Pending)';
            if ($serviceman) {
                $label = 'Provider Serviceman';
            }
            $badges[] = ['label' => $label, 'tone' => 'cyan'];
        } elseif ($providerGroups !== []) {
            $badges[] = ['label' => 'Provider WA Group', 'tone' => 'cyan'];
        }
        if ($customer) {
            $badges[] = ['label' => 'Customer', 'tone' => 'blue'];
        }
        if ($openLeadsCount > 0) {
            $firstOpen = collect($leadsItems)->firstWhere('is_open', true);
            $label = $firstOpen && $firstOpen['type'] !== Lead::TYPE_UNKNOWN
                ? $firstOpen['type_label'].' Lead (Open)'
                : 'Open Lead';
            $badges[] = ['label' => $label, 'tone' => 'amber'];
        } elseif ($leadsItems !== []) {
            $firstLead = $leadsItems[0];
            $badges[] = ['label' => $firstLead['type_label'].' Lead ('.$firstLead['open_label'].')', 'tone' => 'slate'];
        }
        if ($bookingsCounts['open'] > 0) {
            $badges[] = ['label' => $bookingsCounts['open'].' Open Booking'.($bookingsCounts['open'] > 1 ? 's' : ''), 'tone' => 'green'];
        }
        if ($whatsappProfile !== null) {
            $badges[] = [
                'label' => ($whatsappProfile['unread_count'] ?? 0) > 0
                    ? 'WhatsApp ('.$whatsappProfile['unread_count'].' unread)'
                    : 'WhatsApp',
                'tone' => 'whatsapp',
            ];
        }

        if ($badges === []) {
            $badges[] = ['label' => 'New / Unknown Number', 'tone' => 'slate'];
        }

        return $badges;
    }

    /**
     * @param  Collection<int, Lead>  $leadModels
     * @param  array<string, mixed>|null  $whatsappProfile
     * @param  list<array{group_name: string, contact_name: ?string}>  $providerGroups
     */
    private function resolveDisplayName(
        ?Provider $provider,
        ?User $serviceman,
        ?User $customer,
        Collection $leadModels,
        ?array $whatsappProfile,
        array $providerGroups,
        ?User $staff,
    ): string {
        if ($serviceman) {
            $smName = $this->formatUserFullName($serviceman);
            if ($smName !== null) {
                return $smName;
            }
        }
        if ($provider) {
            $name = trim((string) ($provider->company_name ?: $provider->contact_person_name));
            if ($name !== '') {
                return $name;
            }
        }
        if ($customer) {
            $name = $this->formatUserFullName($customer);
            if ($name !== null) {
                return $name;
            }
        }
        foreach ($leadModels as $lead) {
            $name = trim((string) ($lead->name ?? ''));
            if ($name !== '' && strcasecmp($name, 'Unknown') !== 0) {
                return $name;
            }
        }
        if ($whatsappProfile && ! empty($whatsappProfile['name'])) {
            return (string) $whatsappProfile['name'];
        }
        foreach ($providerGroups as $pg) {
            if (! empty($pg['contact_name'])) {
                return (string) $pg['contact_name'];
            }
        }
        if ($staff) {
            $name = $this->formatUserFullName($staff);
            if ($name !== null) {
                return $name;
            }
        }

        return translate('Unknown_caller');
    }

    /**
     * @param  array<string, bool>  $permissions
     * @param  array<string, mixed>|null  $providerCard
     * @param  array<string, mixed>|null  $customerCard
     * @param  list<array<string, mixed>>  $leadsItems
     * @param  array<string, mixed>|null  $whatsappProfile
     * @param  array<string, int>|null  $callsStats
     * @return list<array{label: string, url: string, icon: string, tone: string}>
     */
    private function buildQuickActions(
        array $permissions,
        string $digits,
        string $displayPhone,
        ?array $providerCard,
        ?array $customerCard,
        array $leadsItems,
        ?array $whatsappProfile,
        ?array $callsStats,
    ): array {
        $actions = [];

        if ($providerCard && ! empty($providerCard['url'])) {
            $actions[] = [
                'label' => translate('Open_Provider'),
                'url' => $providerCard['url'],
                'icon' => 'engineering',
                'tone' => 'cyan',
            ];
        }

        if ($customerCard && ! empty($customerCard['url'])) {
            $actions[] = [
                'label' => translate('Open_Customer'),
                'url' => $customerCard['url'],
                'icon' => 'person',
                'tone' => 'blue',
            ];
        }

        if ($leadsItems !== [] && ! empty($leadsItems[0]['url'])) {
            $actions[] = [
                'label' => 'Open Lead #'.$leadsItems[0]['id'],
                'url' => $leadsItems[0]['url'],
                'icon' => 'leaderboard',
                'tone' => 'amber',
            ];
        }

        if ($whatsappProfile && ! empty($whatsappProfile['url'])) {
            $actions[] = [
                'label' => translate('WhatsApp_Chat'),
                'url' => $whatsappProfile['url'],
                'icon' => 'forum',
                'tone' => 'whatsapp',
            ];
        }

        $superfoneTotal = (int) ($callsStats['superfone_total'] ?? $callsStats['total'] ?? 0);
        if ($permissions['lead_view'] && $superfoneTotal > 0) {
            $callsUrl = $this->safeRoute('admin.calls.index', ['q' => $digits]);
            if ($callsUrl) {
                $actions[] = [
                    'label' => translate('All_Calls').' ('.$superfoneTotal.')',
                    'url' => $callsUrl,
                    'icon' => 'call',
                    'tone' => 'slate',
                ];
            }
        }

        if ($permissions['lead_add']) {
            $createLeadUrl = $this->safeRoute('admin.lead.create', ['phone' => $displayPhone]);
            if ($createLeadUrl) {
                $actions[] = [
                    'label' => translate('Create_Lead'),
                    'url' => $createLeadUrl,
                    'icon' => 'add_circle',
                    'tone' => 'primary',
                ];
            }
        }

        return $actions;
    }

    private function displayTimezone(): string
    {
        return (string) (config('timezone') ?: config('app.timezone') ?: self::DISPLAY_TIMEZONE);
    }

    private function callMoment(SuperfoneCall $call): ?Carbon
    {
        $fromPayload = SuperfoneCallService::instantFromPayloads(
            is_array($call->payloads) ? $call->payloads : [],
            'cdr_start'
        );
        if ($fromPayload !== null) {
            return $fromPayload->copy()->timezone($this->displayTimezone());
        }

        return $this->toDisplayCarbon($call->started_at ?? $call->created_at);
    }

    private function toDisplayCarbon(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if ($value instanceof CarbonInterface) {
                return Carbon::instance($value)->timezone($this->displayTimezone());
            }

            return Carbon::parse((string) $value)->timezone($this->displayTimezone());
        } catch (\Throwable) {
            return null;
        }
    }

    private function toIstCarbon(mixed $value): ?Carbon
    {
        return $this->toDisplayCarbon($value);
    }

    private function formatIstDate(mixed $value): ?string
    {
        $dt = $this->toIstCarbon($value);

        return $dt ? $dt->format('d M Y, h:i A') : null;
    }

    private function formatHumanTime(mixed $value): ?string
    {
        $dt = $this->toIstCarbon($value);

        return $dt ? $dt->diffForHumans() : null;
    }

    private function formatUserFullName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        $name = trim(trim((string) ($user->first_name ?? '')).' '.trim((string) ($user->last_name ?? '')));

        return $name !== '' ? $name : null;
    }

    private function resolveHandlerName(?string $handledBy): ?string
    {
        $val = trim((string) ($handledBy ?? ''));
        if ($val === '' || $val === '0') {
            return null;
        }
        if (strcasecmp($val, 'AI') === 0) {
            return 'AI';
        }

        if (array_key_exists($val, $this->userNameCache)) {
            return $this->userNameCache[$val];
        }

        $name = null;
        if (Schema::hasTable('users')) {
            $user = User::query()->find($val, ['id', 'first_name', 'last_name', 'email']);
            $name = $this->formatUserFullName($user) ?: ($user?->email ?? null);
        }

        return $this->userNameCache[$val] = ($name ?: $val);
    }

    private function resolveAvatarUrl(?Provider $provider, ?User $customer, ?User $staff): ?string
    {
        $isUsableFilename = static function (?string $val): bool {
            $clean = trim((string) $val);
            if ($clean === '') {
                return false;
            }
            $lower = strtolower($clean);

            return ! in_array($lower, ['default.png', 'def.png', 'placeholder.png', 'null'], true);
        };

        try {
            if ($provider) {
                if ($isUsableFilename($provider->contact_person_photo ?? null)) {
                    $url = (string) ($provider->contact_person_photo_full_path ?? '');
                    if ($url !== '' && ! str_contains($url, 'placeholder')) {
                        return $url;
                    }
                }
                if ($isUsableFilename($provider->logo ?? null)) {
                    $url = (string) ($provider->logo_full_path ?? '');
                    if ($url !== '' && ! str_contains($url, 'placeholder')) {
                        return $url;
                    }
                }
                if ($provider->relationLoaded('owner') && $provider->owner && $isUsableFilename($provider->owner->profile_image ?? null)) {
                    $url = (string) ($provider->owner->profile_image_full_path ?? '');
                    if ($url !== '' && ! str_contains($url, 'placeholder')) {
                        return $url;
                    }
                }
            }

            foreach ([$customer, $staff] as $person) {
                if ($person && $isUsableFilename($person->profile_image ?? null)) {
                    $url = (string) ($person->profile_image_full_path ?? '');
                    if ($url !== '' && ! str_contains($url, 'placeholder')) {
                        return $url;
                    }
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function formatDisplayPhone(string $digits): string
    {
        if (strlen($digits) === 10) {
            return '+91 '.$digits;
        }

        return $digits;
    }

    /**
     * @param  list<string>  $allPhoneDigits
     * @return list<string>
     */
    private function expandStoredPhoneKeys(array $allPhoneDigits): array
    {
        $keys = [];
        foreach ($allPhoneDigits as $digits) {
            foreach (PartyPhoneDirectory::storedPhoneKeys($digits) as $k) {
                $keys[] = $k;
            }
            foreach (WhatsAppThreadPhoneKeys::keys($digits) as $k) {
                $keys[] = $k;
            }
        }

        return array_values(array_unique(array_filter($keys)));
    }

    private function wherePhoneMatches(Builder $query, string $column, string $digits): void
    {
        $storedKeys = PartyPhoneDirectory::storedPhoneKeys($digits);
        $driver = DB::connection()->getDriverName();

        $query->where(function (Builder $inner) use ($column, $digits, $storedKeys, $driver) {
            if ($storedKeys !== []) {
                $inner->whereIn($column, $storedKeys);
            }
            if ($driver === 'mysql') {
                $inner->orWhereRaw(
                    "RIGHT(REGEXP_REPLACE(COALESCE({$column}, ''), '[^0-9]', ''), ?) = ?",
                    [strlen($digits), $digits]
                );
            } else {
                $inner->orWhere($column, 'like', '%'.$digits);
            }
        });
    }

    /**
     * @param  array<int|string, mixed>  $params
     */
    private function safeRoute(string $name, array $params = []): ?string
    {
        try {
            return route($name, $params);
        } catch (\Throwable) {
            return null;
        }
    }
}
