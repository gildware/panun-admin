<?php

namespace Modules\LeadManagement\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadHuntingInterest;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\ProviderManagement\Entities\Provider;
use Modules\ProviderManagement\Entities\SubscribedService;
use Modules\UserManagement\Entities\User;
use Modules\ZoneManagement\Entities\Zone;

class CallLinkGuardService
{
    public const STATUS_DIRECT = 'direct';

    public const STATUS_CONFIRM = 'confirm';

    public const STATUS_BLOCKED = 'blocked';

    public const CALLER_PROVIDER = 'provider';

    public const CALLER_CUSTOMER = 'customer';

    public const CALLER_UNKNOWN = 'unknown';

    public const REASON_PROVIDER_FOR_CUSTOMER = 'provider_for_customer';

    public const REASON_ALTERNATE_PHONE = 'alternate_phone';

    public const REASON_FAMILY_CONTACT = 'family_contact';

    public const REASON_CLOSED_RECORD = 'closed_record';

    /** @var list<string> */
    public const ALL_REASONS = [
        self::REASON_PROVIDER_FOR_CUSTOMER,
        self::REASON_ALTERNATE_PHONE,
        self::REASON_FAMILY_CONTACT,
        self::REASON_CLOSED_RECORD,
    ];

    public function __construct(
        private readonly PartyPhoneDirectory $phones,
        private readonly LeadOpenStatusService $openStatus,
    ) {}

    /**
     * Pure decision matrix for linking a call to a lead (safe for unit tests without DB).
     *
     * @param  array{
     *     caller_kind: 'provider'|'customer'|'unknown',
     *     caller_label: string,
     *     call_phone: string,
     *     lead_id: int,
     *     lead_type: string,
     *     lead_phone: string,
     *     lead_trashed: bool,
     *     lead_is_open: bool,
     *     lead_is_non_responsive: bool,
     *     phone_matches: bool,
     *     in_hunting?: bool,
     *     category_mismatch?: ?string,
     *     zone_mismatch?: ?string,
     *     category_matched?: bool,
     * }  $facts
     * @return array{
     *     status: 'direct'|'confirm'|'blocked',
     *     caller_kind: 'provider'|'customer'|'unknown',
     *     badge: string,
     *     badge_tone: 'ok'|'info'|'warn'|'danger',
     *     block_reason: ?string,
     *     warnings: list<string>,
     *     allowed_reasons: list<string>,
     *     default_reason: ?string,
     *     can_save_alternate: bool,
     *     suggested_called_party_type: ?string,
     * }
     */
    public static function evaluateLeadDecision(array $facts): array
    {
        $callerKind = (string) ($facts['caller_kind'] ?? self::CALLER_UNKNOWN);
        $callerLabel = trim((string) ($facts['caller_label'] ?? ''));
        $leadType = (string) ($facts['lead_type'] ?? Lead::TYPE_UNKNOWN);
        $leadIsOpen = (bool) ($facts['lead_is_open'] ?? true);
        $phoneMatches = (bool) ($facts['phone_matches'] ?? false);

        if (! empty($facts['lead_trashed']) || $leadType === Lead::TYPE_INVALID) {
            return self::blockedResult(
                $callerKind,
                'Invalid or deleted leads cannot be linked to calls.'
            );
        }

        if ($callerKind === self::CALLER_PROVIDER && in_array($leadType, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true)) {
            $who = $callerLabel !== '' ? $callerLabel : 'this provider';

            return self::blockedResult(
                $callerKind,
                'This call is from registered provider '.$who.'. Link a booking or customer lead, or mark it not relevant.'
            );
        }

        if ($phoneMatches) {
            if ($leadIsOpen) {
                return [
                    'status' => self::STATUS_DIRECT,
                    'caller_kind' => $callerKind,
                    'badge' => 'Number matches',
                    'badge_tone' => 'ok',
                    'block_reason' => null,
                    'warnings' => [],
                    'allowed_reasons' => [],
                    'default_reason' => null,
                    'can_save_alternate' => false,
                    'suggested_called_party_type' => null,
                ];
            }

            $warning = ! empty($facts['lead_is_non_responsive'])
                ? 'This lead is closed as Non Responsive. Linking will reopen it.'
                : 'This lead is closed. Confirm you want to attach this call to a closed lead.';

            return [
                'status' => self::STATUS_CONFIRM,
                'caller_kind' => $callerKind,
                'badge' => 'Closed lead',
                'badge_tone' => 'warn',
                'block_reason' => null,
                'warnings' => [$warning],
                'allowed_reasons' => [self::REASON_CLOSED_RECORD],
                'default_reason' => self::REASON_CLOSED_RECORD,
                'can_save_alternate' => false,
                'suggested_called_party_type' => null,
            ];
        }

        // Phone does NOT match the lead.
        if ($callerKind === self::CALLER_CUSTOMER) {
            $who = $callerLabel !== '' ? $callerLabel : 'another customer';

            return self::blockedResult(
                $callerKind,
                'This number belongs to customer '.$who.' and cannot be linked to a different person\'s lead.'
            );
        }

        if ($callerKind === self::CALLER_PROVIDER) {
            if (in_array($leadType, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true)) {
                $who = $callerLabel !== '' ? $callerLabel : 'this provider';

                return self::blockedResult(
                    $callerKind,
                    'This call is from provider '.$who.' and cannot be linked to another provider\'s lead.'
                );
            }

            $warnings = [];
            if (! $leadIsOpen) {
                $warnings[] = 'This customer lead is already closed.';
            }
            if (! empty($facts['category_mismatch'])) {
                $warnings[] = (string) $facts['category_mismatch'];
            }
            if (! empty($facts['zone_mismatch'])) {
                $warnings[] = (string) $facts['zone_mismatch'];
            }

            $strongMatch = $warnings === [] && (! empty($facts['in_hunting']) || ! empty($facts['category_matched']));

            return [
                'status' => self::STATUS_CONFIRM,
                'caller_kind' => $callerKind,
                'badge' => $warnings !== []
                    ? (! empty($facts['category_mismatch']) ? 'Category mismatch' : (! $leadIsOpen ? 'Closed lead' : 'Check details'))
                    : ($strongMatch ? 'Provider match' : 'Provider call'),
                'badge_tone' => $warnings !== [] ? 'warn' : 'info',
                'block_reason' => null,
                'warnings' => $warnings,
                'allowed_reasons' => [self::REASON_PROVIDER_FOR_CUSTOMER],
                'default_reason' => self::REASON_PROVIDER_FOR_CUSTOMER,
                'can_save_alternate' => false,
                'suggested_called_party_type' => LeadFollowup::CALLED_PARTY_PROVIDER,
            ];
        }

        // Unknown caller + different phone number.
        $callPhone = trim((string) ($facts['call_phone'] ?? ''));
        $leadPhone = trim((string) ($facts['lead_phone'] ?? ''));
        $warnings = [
            'Call number'.($callPhone !== '' ? ' ('.$callPhone.')' : '')
                .' does not match Lead #'.($facts['lead_id'] ?? '')
                .($leadPhone !== '' ? ' ('.$leadPhone.')' : '').'.',
        ];
        if (! $leadIsOpen) {
            $warnings[] = 'This lead is already closed.';
        }

        $isProviderLead = in_array($leadType, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true);
        $allowedReasons = $isProviderLead
            ? [self::REASON_ALTERNATE_PHONE, self::REASON_FAMILY_CONTACT]
            : [self::REASON_PROVIDER_FOR_CUSTOMER, self::REASON_ALTERNATE_PHONE, self::REASON_FAMILY_CONTACT];

        return [
            'status' => self::STATUS_CONFIRM,
            'caller_kind' => $callerKind,
            'badge' => 'Different number',
            'badge_tone' => 'warn',
            'block_reason' => null,
            'warnings' => $warnings,
            'allowed_reasons' => $allowedReasons,
            'default_reason' => $isProviderLead ? self::REASON_ALTERNATE_PHONE : null,
            'can_save_alternate' => true,
            'suggested_called_party_type' => null,
        ];
    }

    /**
     * Pure decision matrix for linking a call to a booking (safe for unit tests without DB).
     *
     * @param  array{
     *     caller_kind: 'provider'|'customer'|'unknown',
     *     caller_label: string,
     *     call_phone: string,
     *     booking_label: string,
     *     booking_status: string,
     *     booking_is_open: bool,
     *     phone_matches: bool,
     *     assigned_provider_name?: ?string,
     *     category_mismatch?: ?string,
     * }  $facts
     * @return array{
     *     status: 'direct'|'confirm'|'blocked',
     *     caller_kind: 'provider'|'customer'|'unknown',
     *     badge: string,
     *     badge_tone: 'ok'|'info'|'warn'|'danger',
     *     block_reason: ?string,
     *     warnings: list<string>,
     *     allowed_reasons: list<string>,
     *     default_reason: ?string,
     *     can_save_alternate: bool,
     *     suggested_called_party_type: ?string,
     * }
     */
    public static function evaluateBookingDecision(array $facts): array
    {
        $callerKind = (string) ($facts['caller_kind'] ?? self::CALLER_UNKNOWN);
        $callerLabel = trim((string) ($facts['caller_label'] ?? ''));
        $bookingIsOpen = (bool) ($facts['booking_is_open'] ?? true);
        $phoneMatches = (bool) ($facts['phone_matches'] ?? false);
        $bookingStatus = trim((string) ($facts['booking_status'] ?? ''));

        if ($phoneMatches) {
            if ($bookingIsOpen) {
                return [
                    'status' => self::STATUS_DIRECT,
                    'caller_kind' => $callerKind,
                    'badge' => 'Number matches',
                    'badge_tone' => 'ok',
                    'block_reason' => null,
                    'warnings' => [],
                    'allowed_reasons' => [],
                    'default_reason' => null,
                    'can_save_alternate' => false,
                    'suggested_called_party_type' => null,
                ];
            }

            return [
                'status' => self::STATUS_CONFIRM,
                'caller_kind' => $callerKind,
                'badge' => 'Closed booking',
                'badge_tone' => 'warn',
                'block_reason' => null,
                'warnings' => ['This booking is closed'.($bookingStatus !== '' ? ' ('.$bookingStatus.')' : '').'. Confirm you want to link this call to it.'],
                'allowed_reasons' => [self::REASON_CLOSED_RECORD],
                'default_reason' => self::REASON_CLOSED_RECORD,
                'can_save_alternate' => false,
                'suggested_called_party_type' => null,
            ];
        }

        if ($callerKind === self::CALLER_CUSTOMER) {
            $who = $callerLabel !== '' ? $callerLabel : 'another customer';

            return self::blockedResult(
                $callerKind,
                'This number belongs to customer '.$who.' and cannot be linked to another customer\'s booking.'
            );
        }

        if ($callerKind === self::CALLER_PROVIDER) {
            if (! $bookingIsOpen) {
                return self::blockedResult(
                    $callerKind,
                    'This closed booking belongs to a different provider and customer.'
                );
            }

            $warnings = [];
            $assignedProvider = trim((string) ($facts['assigned_provider_name'] ?? ''));
            if ($assignedProvider !== '') {
                $warnings[] = 'Booking is assigned to '.$assignedProvider.', not '.($callerLabel !== '' ? $callerLabel : 'this provider').'.';
            }
            if (! empty($facts['category_mismatch'])) {
                $warnings[] = (string) $facts['category_mismatch'];
            }

            return [
                'status' => self::STATUS_CONFIRM,
                'caller_kind' => $callerKind,
                'badge' => $warnings !== [] ? 'Different provider' : 'Provider call',
                'badge_tone' => $warnings !== [] ? 'warn' : 'info',
                'block_reason' => null,
                'warnings' => $warnings,
                'allowed_reasons' => [self::REASON_PROVIDER_FOR_CUSTOMER],
                'default_reason' => self::REASON_PROVIDER_FOR_CUSTOMER,
                'can_save_alternate' => false,
                'suggested_called_party_type' => BookingFollowup::CALLED_PARTY_PROVIDER,
            ];
        }

        $callPhone = trim((string) ($facts['call_phone'] ?? ''));
        $warnings = [
            'Call number'.($callPhone !== '' ? ' ('.$callPhone.')' : '')
                .' does not match booking '.($facts['booking_label'] ?? '').'\'s customer, provider, or site contact.',
        ];
        if (! $bookingIsOpen) {
            $warnings[] = 'This booking is already closed'.($bookingStatus !== '' ? ' ('.$bookingStatus.')' : '').'.';
        }

        return [
            'status' => self::STATUS_CONFIRM,
            'caller_kind' => $callerKind,
            'badge' => 'Different number',
            'badge_tone' => 'warn',
            'block_reason' => null,
            'warnings' => $warnings,
            'allowed_reasons' => [
                self::REASON_PROVIDER_FOR_CUSTOMER,
                self::REASON_ALTERNATE_PHONE,
                self::REASON_FAMILY_CONTACT,
            ],
            'default_reason' => null,
            'can_save_alternate' => true,
            'suggested_called_party_type' => null,
        ];
    }

    /**
     * Resolve caller identity purely from the call's phone number (and verified provider link).
     * Never treats a previously manually-linked customer_user_id as proof of phone ownership.
     *
     * @return array<string, mixed>
     */
    public function resolveCallerContext(SuperfoneCall $call): array
    {
        $digits = PartyPhoneDirectory::normalizeDigits($call->customer_phone_digits ?: $call->customer_phone);
        $owner = $digits !== null ? $this->phones->findOwner($digits) : null;

        $provider = null;
        if ($owner && $owner['owner_type'] === PartyAlternatePhone::OWNER_PROVIDER) {
            $provider = Provider::query()->find($owner['owner_id']);
        } elseif ($call->provider_id) {
            $candidate = $call->relationLoaded('provider') ? $call->provider : Provider::query()->find($call->provider_id);
            if ($candidate) {
                $provPhones = $this->phones->phonesForOwner(PartyAlternatePhone::OWNER_PROVIDER, (string) $candidate->id);
                if ($digits === null || in_array($digits, $provPhones, true)) {
                    $provider = $candidate;
                }
            }
        }

        if ($provider) {
            $providerId = (string) $provider->id;
            $ownedPhones = $this->phones->phonesForOwner(PartyAlternatePhone::OWNER_PROVIDER, $providerId);
            if ($digits !== null) {
                $ownedPhones[] = $digits;
            }
            $subs = SubscribedService::query()
                ->where('provider_id', $providerId)
                ->where('is_subscribed', 1)
                ->get(['category_id', 'sub_category_id']);

            $huntingLeadIds = Schema::hasTable('lead_hunting_interests')
                ? LeadHuntingInterest::query()
                    ->where('provider_id', $providerId)
                    ->where('status', LeadHuntingInterest::STATUS_INTERESTED)
                    ->pluck('lead_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
                : [];

            return [
                'digits' => $digits,
                'call_phone' => (string) ($call->customer_phone ?: $call->customer_phone_digits ?: ''),
                'caller_kind' => self::CALLER_PROVIDER,
                'caller_label' => trim((string) ($provider->company_name ?: $provider->contact_person_name ?: 'Provider')),
                'provider_id' => $providerId,
                'customer_id' => null,
                'owned_phones' => array_values(array_unique($ownedPhones)),
                'provider_category_ids' => $subs->pluck('category_id')->filter()->map(fn ($v) => (string) $v)->unique()->values()->all(),
                'provider_sub_category_ids' => $subs->pluck('sub_category_id')->filter()->map(fn ($v) => (string) $v)->unique()->values()->all(),
                'provider_zone_ids' => $provider->coveredLeafZoneIds(),
                'provider_hunting_lead_ids' => $huntingLeadIds,
            ];
        }

        if ($owner && $owner['owner_type'] === PartyAlternatePhone::OWNER_PROVIDER_LEAD) {
            $ownedPhones = $this->phones->phonesForOwner(PartyAlternatePhone::OWNER_PROVIDER_LEAD, (string) $owner['owner_id']);
            if ($digits !== null) {
                $ownedPhones[] = $digits;
            }

            return [
                'digits' => $digits,
                'call_phone' => (string) ($call->customer_phone ?: $call->customer_phone_digits ?: ''),
                'caller_kind' => self::CALLER_PROVIDER,
                'caller_label' => (string) $owner['label'],
                'provider_id' => null,
                'customer_id' => null,
                'owned_phones' => array_values(array_unique($ownedPhones)),
                'provider_category_ids' => [],
                'provider_sub_category_ids' => [],
                'provider_zone_ids' => [],
                'provider_hunting_lead_ids' => [],
            ];
        }

        if ($owner && $owner['owner_type'] === PartyAlternatePhone::OWNER_CUSTOMER) {
            $customerId = (string) $owner['owner_id'];
            $ownedPhones = $this->phones->phonesForOwner(PartyAlternatePhone::OWNER_CUSTOMER, $customerId);
            if ($digits !== null) {
                $ownedPhones[] = $digits;
            }

            return [
                'digits' => $digits,
                'call_phone' => (string) ($call->customer_phone ?: $call->customer_phone_digits ?: ''),
                'caller_kind' => self::CALLER_CUSTOMER,
                'caller_label' => (string) $owner['label'],
                'provider_id' => null,
                'customer_id' => $customerId,
                'owned_phones' => array_values(array_unique($ownedPhones)),
                'provider_category_ids' => [],
                'provider_sub_category_ids' => [],
                'provider_zone_ids' => [],
                'provider_hunting_lead_ids' => [],
            ];
        }

        return [
            'digits' => $digits,
            'call_phone' => (string) ($call->customer_phone ?: $call->customer_phone_digits ?: ''),
            'caller_kind' => self::CALLER_UNKNOWN,
            'caller_label' => '',
            'provider_id' => null,
            'customer_id' => null,
            'owned_phones' => $digits !== null ? [$digits] : [],
            'provider_category_ids' => [],
            'provider_sub_category_ids' => [],
            'provider_zone_ids' => [],
            'provider_hunting_lead_ids' => [],
        ];
    }

    /**
     * Evaluate linking $call to $lead.
     *
     * @param  array<string, mixed>|null  $callerContext
     * @return array<string, mixed>
     */
    public function evaluateLead(SuperfoneCall $call, Lead $lead, ?array $callerContext = null): array
    {
        $ctx = $callerContext ?? $this->resolveCallerContext($call);
        $leadPhones = $this->phonesForLead($lead);
        $callerPhones = $ctx['owned_phones'] ?? [];
        $phoneMatches = $callerPhones !== [] && count(array_intersect($callerPhones, $leadPhones)) > 0;

        $leadIsOpen = $lead->trashed() ? false : $this->openStatus->isLeadOpen($lead);
        $inHunting = in_array((int) $lead->id, $ctx['provider_hunting_lead_ids'] ?? [], true);

        $categoryMismatch = null;
        $zoneMismatch = null;
        $categoryMatched = false;

        if (! $phoneMatches && ($ctx['caller_kind'] ?? '') === self::CALLER_PROVIDER && ! $lead->trashed()) {
            $typeHistory = LeadTypeHistory::currentFor((int) $lead->id, (string) ($lead->lead_type ?: Lead::TYPE_UNKNOWN));
            $data = is_array($typeHistory?->data) ? $typeHistory->data : [];

            $leadCategoryId = ! empty($data['service_category']) ? (string) $data['service_category'] : null;
            $leadSubCategoryId = ! empty($data['service_subcategory']) ? (string) $data['service_subcategory'] : null;
            $leadZoneId = ! empty($data['zone_id']) ? (string) $data['zone_id'] : null;

            $provCats = $ctx['provider_category_ids'] ?? [];
            $provSubs = $ctx['provider_sub_category_ids'] ?? [];
            $provZones = $ctx['provider_zone_ids'] ?? [];

            if ($provCats !== [] && ($leadCategoryId !== null || $leadSubCategoryId !== null)) {
                $matchesCat = $leadCategoryId !== null && in_array($leadCategoryId, $provCats, true);
                $matchesSub = $leadSubCategoryId !== null && in_array($leadSubCategoryId, $provSubs, true);
                $categoryMatched = $matchesCat || $matchesSub;
                if (! $categoryMatched && ! $inHunting) {
                    $catName = $this->categoryLabel($leadCategoryId, $leadSubCategoryId);
                    $categoryMismatch = 'Service category mismatch: provider is not subscribed to '.$catName.'.';
                }
            }

            if ($provZones !== [] && $leadZoneId !== null && ! in_array($leadZoneId, $provZones, true) && ! $inHunting) {
                $zoneName = Zone::withoutGlobalScopes()->whereKey($leadZoneId)->value('name') ?: 'this zone';
                $zoneMismatch = 'Zone mismatch: provider does not cover '.$zoneName.'.';
            }
        }

        return self::evaluateLeadDecision([
            'caller_kind' => $ctx['caller_kind'] ?? self::CALLER_UNKNOWN,
            'caller_label' => (string) ($ctx['caller_label'] ?? ''),
            'call_phone' => (string) ($ctx['call_phone'] ?? ''),
            'lead_id' => (int) $lead->id,
            'lead_type' => (string) ($lead->lead_type ?: Lead::TYPE_UNKNOWN),
            'lead_phone' => (string) ($lead->phone_number ?: ''),
            'lead_trashed' => $lead->trashed(),
            'lead_is_open' => $leadIsOpen,
            'lead_is_non_responsive' => $lead->isNonResponsive(),
            'phone_matches' => $phoneMatches,
            'in_hunting' => $inHunting,
            'category_mismatch' => $categoryMismatch,
            'zone_mismatch' => $zoneMismatch,
            'category_matched' => $categoryMatched,
        ]);
    }

    /**
     * Evaluate linking $call to $booking.
     *
     * @param  array<string, mixed>|null  $callerContext
     * @return array<string, mixed>
     */
    public function evaluateBooking(SuperfoneCall $call, Booking $booking, ?array $callerContext = null): array
    {
        $ctx = $callerContext ?? $this->resolveCallerContext($call);
        $booking->loadMissing([
            'customer:id,first_name,last_name,phone',
            'provider:id,company_name,contact_person_name',
            'service_address:id,contact_person_number',
            'lead:id,phone_number',
            'category:id,name',
            'subCategory:id,name',
        ]);

        $bookingPhones = $this->phonesForBooking($booking);
        $callerPhones = $ctx['owned_phones'] ?? [];

        $directIdMatch = (! empty($ctx['provider_id']) && (string) $booking->provider_id === (string) $ctx['provider_id'])
            || (! empty($ctx['customer_id']) && (string) $booking->customer_id === (string) $ctx['customer_id']);
        $phoneMatches = $directIdMatch
            || ($callerPhones !== [] && count(array_intersect($callerPhones, $bookingPhones)) > 0);

        $bookingIsOpen = ! in_array(
            (string) $booking->booking_status,
            Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH,
            true
        );

        $categoryMismatch = null;
        if (! $phoneMatches && ($ctx['caller_kind'] ?? '') === self::CALLER_PROVIDER) {
            $provCats = $ctx['provider_category_ids'] ?? [];
            $provSubs = $ctx['provider_sub_category_ids'] ?? [];
            $bCat = $booking->category_id ? (string) $booking->category_id : null;
            $bSub = $booking->sub_category_id ? (string) $booking->sub_category_id : null;

            if ($provCats !== [] && ($bCat !== null || $bSub !== null)) {
                $matchesCat = $bCat !== null && in_array($bCat, $provCats, true);
                $matchesSub = $bSub !== null && in_array($bSub, $provSubs, true);
                if (! $matchesCat && ! $matchesSub) {
                    $catName = trim(implode(' · ', array_filter([
                        $booking->category?->name,
                        $booking->subCategory?->name,
                    ]))) ?: 'this service';
                    $categoryMismatch = 'Service category mismatch: provider is not subscribed to '.$catName.'.';
                }
            }
        }

        $assignedProviderName = trim((string) (
            $booking->provider?->company_name
            ?: $booking->provider?->contact_person_name
            ?: ''
        ));

        return self::evaluateBookingDecision([
            'caller_kind' => $ctx['caller_kind'] ?? self::CALLER_UNKNOWN,
            'caller_label' => (string) ($ctx['caller_label'] ?? ''),
            'call_phone' => (string) ($ctx['call_phone'] ?? ''),
            'booking_label' => '#'.($booking->readable_id ?: $booking->id),
            'booking_status' => ucfirst(str_replace('_', ' ', (string) $booking->booking_status)),
            'booking_is_open' => $bookingIsOpen,
            'phone_matches' => $phoneMatches,
            'assigned_provider_name' => $assignedProviderName,
            'category_mismatch' => $categoryMismatch,
        ]);
    }

    /**
     * Assert that $call may be linked to $lead with the supplied confirmation options.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed> The guard evaluation payload
     */
    public function assertCanLinkLead(SuperfoneCall $call, Lead $lead, array $options = []): array
    {
        $guard = $this->evaluateLead($call, $lead);
        $this->assertGuardSatisfied($guard, $options);

        return $guard;
    }

    /**
     * Assert that $call may be linked to $booking with the supplied confirmation options.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed> The guard evaluation payload
     */
    public function assertCanLinkBooking(SuperfoneCall $call, Booking $booking, array $options = []): array
    {
        $guard = $this->evaluateBooking($call, $booking);
        $this->assertGuardSatisfied($guard, $options);

        return $guard;
    }

    /**
     * Open customer leads relevant to a provider call, ranked by hunting interest,
     * recent calls with this provider, and subscribed category + employee ownership.
     *
     * @param  array<string, mixed>|null  $callerContext
     * @return Collection<int, Lead>
     */
    public function relevantCustomerLeadsForProvider(SuperfoneCall $call, ?array $callerContext = null, int $limit = 8): Collection
    {
        $ctx = $callerContext ?? $this->resolveCallerContext($call);
        $providerId = $ctx['provider_id'] ?? null;
        if (! $providerId) {
            return collect();
        }

        $rankedIds = [];
        foreach ($ctx['provider_hunting_lead_ids'] ?? [] as $id) {
            $rankedIds[(int) $id] = 100;
        }

        $recentCallLeadIds = SuperfoneCall::query()
            ->where('provider_id', $providerId)
            ->whereNotNull('lead_id')
            ->where('started_at', '>=', now()->subDays(30))
            ->orderByDesc('started_at')
            ->limit(20)
            ->pluck('lead_id');
        foreach ($recentCallLeadIds as $id) {
            $rankedIds[(int) $id] = max($rankedIds[(int) $id] ?? 0, 80);
        }

        $openCustomerLeadsQuery = Lead::query()
            ->with('source:id,name')
            ->where('lead_type', Lead::TYPE_CUSTOMER);
        $this->openStatus->restrictQueryToOpenLeads($openCustomerLeadsQuery);

        $provCats = $ctx['provider_category_ids'] ?? [];
        $provSubs = $ctx['provider_sub_category_ids'] ?? [];

        $candidates = (clone $openCustomerLeadsQuery)
            ->where(function ($q) use ($rankedIds, $call) {
                if ($rankedIds !== []) {
                    $q->whereIn('leads.id', array_keys($rankedIds));
                }
                if ($call->employee_user_id) {
                    $q->orWhere('leads.handled_by', (string) $call->employee_user_id);
                }
                if ($rankedIds === [] && ! $call->employee_user_id) {
                    $q->whereRaw('1 = 1');
                }
            })
            ->orderByDesc('updated_at')
            ->limit(40)
            ->get([
                'id',
                'name',
                'phone_number',
                'lead_type',
                'lead_temperature',
                'source_id',
                'handled_by',
                'date_time_of_lead_received',
                'next_followup_at',
                'remarks',
            ]);

        if ($candidates->isEmpty()) {
            return collect();
        }

        $histories = LeadTypeHistory::query()
            ->whereIn('lead_id', $candidates->pluck('id'))
            ->where('type', Lead::TYPE_CUSTOMER)
            ->currentFirst()
            ->get()
            ->unique('lead_id')
            ->keyBy('lead_id');

        $scored = [];
        foreach ($candidates as $lead) {
            $score = $rankedIds[(int) $lead->id] ?? 0;
            $history = $histories->get($lead->id);
            $data = is_array($history?->data) ? $history->data : [];
            $cat = ! empty($data['service_category']) ? (string) $data['service_category'] : null;
            $sub = ! empty($data['service_subcategory']) ? (string) $data['service_subcategory'] : null;
            $zone = ! empty($data['zone_id']) ? (string) $data['zone_id'] : null;

            $matchesCat = ($cat !== null && in_array($cat, $provCats, true))
                || ($sub !== null && in_array($sub, $provSubs, true));
            if ($matchesCat) {
                $score += 40;
            }
            if ($zone !== null && in_array($zone, $ctx['provider_zone_ids'] ?? [], true)) {
                $score += 15;
            }
            if ($call->employee_user_id && (string) $lead->handled_by === (string) $call->employee_user_id) {
                $score += 20;
            }

            if ($score > 0) {
                $scored[] = ['lead' => $lead, 'score' => $score];
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return collect(array_slice(array_column($scored, 'lead'), 0, $limit))->values();
    }

    /**
     * Register the call's phone number as an alternate phone on the target lead/booking owner
     * when staff confirmed "Customer's alternate number" and checked "Save as alternate phone".
     */
    public function maybeSaveAlternatePhoneForLead(SuperfoneCall $call, Lead $lead, ?string $actorUserId = null): void
    {
        $rawPhone = (string) ($call->customer_phone ?: $call->customer_phone_digits ?: '');
        $digits = PartyPhoneDirectory::normalizeDigits($rawPhone);
        if ($digits === null) {
            return;
        }

        $leadDigits = PartyPhoneDirectory::normalizeDigits($lead->phone_number);
        $owner = $leadDigits !== null ? $this->phones->findOwner($leadDigits) : null;

        if ($owner && in_array($owner['owner_type'], [
            PartyAlternatePhone::OWNER_CUSTOMER,
            PartyAlternatePhone::OWNER_PROVIDER,
        ], true)) {
            $ownerType = $owner['owner_type'];
            $ownerId = (string) $owner['owner_id'];
        } else {
            $ownerType = in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true)
                ? PartyAlternatePhone::OWNER_PROVIDER_LEAD
                : PartyAlternatePhone::OWNER_CUSTOMER_LEAD;
            $ownerId = (string) $lead->id;
        }

        $this->phones->addAlternate($ownerType, $ownerId, $rawPhone, (int) $lead->id, $actorUserId);
    }

    public function maybeSaveAlternatePhoneForBooking(SuperfoneCall $call, Booking $booking, ?string $actorUserId = null): void
    {
        $rawPhone = (string) ($call->customer_phone ?: $call->customer_phone_digits ?: '');
        $digits = PartyPhoneDirectory::normalizeDigits($rawPhone);
        if ($digits === null || ! $booking->customer_id) {
            return;
        }

        $this->phones->addAlternate(
            PartyAlternatePhone::OWNER_CUSTOMER,
            (string) $booking->customer_id,
            $rawPhone,
            $booking->lead_id ? (int) $booking->lead_id : null,
            $actorUserId
        );
    }

    /**
     * @param  array<string, mixed>  $guard
     * @param  array<string, mixed>  $options
     */
    private function assertGuardSatisfied(array $guard, array $options): void
    {
        if (($guard['status'] ?? '') === self::STATUS_BLOCKED) {
            throw new \InvalidArgumentException((string) ($guard['block_reason'] ?: 'This link is not allowed for this call.'));
        }

        if (($guard['status'] ?? '') !== self::STATUS_CONFIRM) {
            return;
        }

        $confirmed = ! empty($options['confirmed']);
        $reason = trim((string) ($options['link_reason'] ?? ''));
        $allowed = is_array($guard['allowed_reasons'] ?? null) ? $guard['allowed_reasons'] : [];

        if (! $confirmed) {
            throw new \InvalidArgumentException('Please review the details and confirm this link.');
        }

        if ($allowed !== [] && ! in_array($reason, $allowed, true)) {
            throw new \InvalidArgumentException('Select why this call should be linked to a different number.');
        }
    }

    /**
     * @return list<string>
     */
    private function phonesForLead(Lead $lead): array
    {
        $phones = [];
        $leadDigits = PartyPhoneDirectory::normalizeDigits($lead->phone_number);
        if ($leadDigits !== null) {
            $phones[] = $leadDigits;
            $owner = $this->phones->findOwner($leadDigits);
            if ($owner) {
                $phones = array_merge($phones, $this->phones->phonesForOwner($owner['owner_type'], (string) $owner['owner_id']));
            }
        }

        if (Schema::hasTable('party_alternate_phones')) {
            $extras = PartyAlternatePhone::query()
                ->whereIn('owner_type', PartyAlternatePhone::leadOwnerTypes())
                ->where('owner_id', (string) $lead->id)
                ->pluck('phone_digits')
                ->all();
            $phones = array_merge($phones, $extras);
        }

        return array_values(array_unique(array_filter($phones)));
    }

    /**
     * @return list<string>
     */
    private function phonesForBooking(Booking $booking): array
    {
        $phones = [];
        if ($booking->customer_id) {
            $phones = array_merge(
                $phones,
                $this->phones->phonesForOwner(PartyAlternatePhone::OWNER_CUSTOMER, (string) $booking->customer_id)
            );
        }
        if ($booking->customer?->phone) {
            $d = PartyPhoneDirectory::normalizeDigits($booking->customer->phone);
            if ($d !== null) {
                $phones[] = $d;
            }
        }
        if ($booking->provider_id) {
            $phones = array_merge(
                $phones,
                $this->phones->phonesForOwner(PartyAlternatePhone::OWNER_PROVIDER, (string) $booking->provider_id)
            );
        }
        if ($booking->service_address?->contact_person_number) {
            $d = PartyPhoneDirectory::normalizeDigits($booking->service_address->contact_person_number);
            if ($d !== null) {
                $phones[] = $d;
            }
        }
        if ($booking->lead?->phone_number) {
            $d = PartyPhoneDirectory::normalizeDigits($booking->lead->phone_number);
            if ($d !== null) {
                $phones[] = $d;
            }
        }

        return array_values(array_unique(array_filter($phones)));
    }

    private function categoryLabel(?string $categoryId, ?string $subCategoryId): string
    {
        $names = [];
        if ($categoryId) {
            $name = Category::withoutGlobalScopes()->whereKey($categoryId)->value('name');
            if ($name) {
                $names[] = $name;
            }
        }
        if ($subCategoryId) {
            $name = Category::withoutGlobalScopes()->whereKey($subCategoryId)->value('name');
            if ($name) {
                $names[] = $name;
            }
        }

        return $names !== [] ? implode(' › ', $names) : 'this service';
    }

    /**
     * @return array{
     *     status: 'blocked',
     *     caller_kind: 'provider'|'customer'|'unknown',
     *     badge: string,
     *     badge_tone: 'danger',
     *     block_reason: string,
     *     warnings: list<string>,
     *     allowed_reasons: list<string>,
     *     default_reason: null,
     *     can_save_alternate: false,
     *     suggested_called_party_type: null,
     * }
     */
    private static function blockedResult(string $callerKind, string $reason): array
    {
        return [
            'status' => self::STATUS_BLOCKED,
            'caller_kind' => $callerKind,
            'badge' => 'Cannot link',
            'badge_tone' => 'danger',
            'block_reason' => $reason,
            'warnings' => [$reason],
            'allowed_reasons' => [],
            'default_reason' => null,
            'can_save_alternate' => false,
            'suggested_called_party_type' => null,
        ];
    }
}
