<?php

namespace Modules\WhatsAppModule\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\District;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\ProviderManagement\Entities\Provider;
use Modules\ServiceManagement\Entities\Service;
use Modules\UserManagement\Entities\User;
use Modules\UserManagement\Entities\UserAddress;
use Modules\WhatsAppModule\Entities\WhatsAppUser;
use Modules\WhatsAppModule\Support\WhatsAppThreadPhoneKeys;
use Modules\ZoneManagement\Entities\Zone;

class WhatsAppTemplateContextService
{
    public const MAX_LEADS = 5;

    public const MAX_BOOKINGS = 5;

    /**
     * Canonical field key => human label (used in Insert picker UI).
     *
     * @var array<string, string>
     */
    public const FIELD_LABELS = [
        'customer_name' => 'First Name',
        'customer_full_name' => 'Full Name',
        'customer_phone' => 'Phone',
        'customer_address' => 'Address / Area',
        'customer_email' => 'Email',
        'booking_id' => 'Booking ID',
        'service_name' => 'Service',
        'service_category' => 'Category',
        'service_subcategory' => 'Sub-category',
        'service_description' => 'Service Details',
        'booking_datetime' => 'Booking Schedule',
        'booking_status' => 'Booking Status',
        'total_bill' => 'Total Bill',
        'amount_paid' => 'Amount Paid',
        'due_amount' => 'Due Amount',
        'provider_name' => 'Provider Name',
        'provider_phone' => 'Provider Phone',
        'serviceman_name' => 'Serviceman Name',
        'serviceman_phone' => 'Serviceman Phone',
        'lead_id' => 'Lead ID',
        'lead_status' => 'Lead Status',
        'preferred_datetime' => 'Preferred Date & Time',
        'callback_time' => 'Next Follow-up',
        'agent_name' => 'Agent Name',
    ];

    /**
     * Map Meta template variable names (lowercase) => canonical field key.
     *
     * @return array<string, string>
     */
    public static function aliasToCanonicalMap(): array
    {
        return [
            'customer_name' => 'customer_name',
            'user_name' => 'customer_name',
            'client_name' => 'customer_name',
            'first_name' => 'customer_name',
            'name' => 'customer_name',

            'customer_full_name' => 'customer_full_name',
            'full_name' => 'customer_full_name',

            'customer_phone' => 'customer_phone',
            'user_phone' => 'customer_phone',
            'phone' => 'customer_phone',
            'mobile' => 'customer_phone',
            'mobile_number' => 'customer_phone',

            'customer_email' => 'customer_email',
            'email' => 'customer_email',

            'customer_address' => 'customer_address',
            'service_address' => 'customer_address',
            'address' => 'customer_address',
            'location' => 'customer_address',
            'area' => 'customer_address',

            'booking_id' => 'booking_id',
            'booking_no' => 'booking_id',
            'booking_number' => 'booking_id',
            'order_id' => 'booking_id',
            'reference_id' => 'booking_id',

            'service_name' => 'service_name',
            'service' => 'service_name',
            'service_type' => 'service_name',

            'service_category' => 'service_category',
            'category' => 'service_category',
            'category_name' => 'service_category',

            'service_subcategory' => 'service_subcategory',
            'subcategory' => 'service_subcategory',
            'subcategory_name' => 'service_subcategory',

            'booking_datetime' => 'booking_datetime',
            'service_schedule' => 'booking_datetime',
            'schedule_datetime' => 'booking_datetime',
            'scheduled_at' => 'booking_datetime',
            'appointment_time' => 'booking_datetime',
            'visit_time' => 'booking_datetime',
            'service_date' => 'booking_datetime',

            'booking_status' => 'booking_status',
            'status' => 'booking_status',

            'total_bill' => 'total_bill',
            'booking_final_amount' => 'total_bill',
            'total_amount' => 'total_bill',
            'bill_amount' => 'total_bill',

            'amount_paid' => 'amount_paid',
            'paid_amount' => 'amount_paid',

            'due_amount' => 'due_amount',
            'balance_due' => 'due_amount',
            'pending_amount' => 'due_amount',
            'booking_customer_still_due' => 'due_amount',
            'customer_pending_balance' => 'due_amount',

            'provider_name' => 'provider_name',
            'technician_name' => 'provider_name',
            'partner_name' => 'provider_name',

            'provider_phone' => 'provider_phone',
            'technician_phone' => 'provider_phone',
            'partner_phone' => 'provider_phone',

            'serviceman_name' => 'serviceman_name',
            'serviceman_phone' => 'serviceman_phone',

            'lead_id' => 'lead_id',
            'lead_status' => 'lead_status',

            'preferred_datetime' => 'preferred_datetime',
            'preferred_time' => 'preferred_datetime',
            'estimated_service_at' => 'preferred_datetime',

            'callback_time' => 'callback_time',
            'followup_time' => 'callback_time',
            'follow_up_time' => 'callback_time',
            'next_followup' => 'callback_time',
            'next_followup_at' => 'callback_time',

            'agent_name' => 'agent_name',
            'staff_name' => 'agent_name',
            'executive_name' => 'agent_name',
        ];
    }

    public static function sanitizeValue(?string $value): string
    {
        $clean = trim((string) $value);
        if ($clean === '' || $clean === '—' || $clean === '-' || strcasecmp($clean, 'Unknown') === 0) {
            return '';
        }

        $clean = preg_replace('/[\r\n\t]+/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/ {2,}/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    public static function friendlyFirstName(?string $name): string
    {
        $clean = self::sanitizeValue($name);
        if ($clean === '' || preg_match('/^\+?\d[\d\s\-()]+$/', $clean)) {
            return '';
        }

        $parts = preg_split('/\s+/', $clean);

        return trim((string) ($parts[0] ?? ''));
    }

    /**
     * Resolve the best auto-fill value + source label for a single template placeholder.
     * Priority: Active Booking -> Active Lead -> Profile -> Staff.
     *
     * @param  array<string, mixed>  $context
     * @return array{value: string, source: string, key: string}
     */
    public static function resolveAutoValue(
        array $context,
        string $paramName,
        int $indexZeroBased,
        ?string $bookingId = null,
        ?int $leadId = null,
    ): array {
        $lower = strtolower(trim($paramName));
        $aliases = self::aliasToCanonicalMap();

        if ($lower !== '' && isset($aliases[$lower])) {
            $canonical = $aliases[$lower];
        } elseif ($lower === '' && $indexZeroBased === 0) {
            $canonical = ! empty($context['is_provider']) ? 'provider_name' : 'customer_name';
        } else {
            return ['value' => '', 'source' => '', 'key' => ''];
        }

        // For provider-only threads, generic `name` / `user_name` should prefer provider name if customer_name is absent.
        $candidateKeys = [$canonical];
        if (! empty($context['is_provider']) && $canonical === 'customer_name') {
            $candidateKeys = ['provider_name', 'customer_name'];
        } elseif ($canonical === 'callback_time') {
            $candidateKeys = ['callback_time', 'preferred_datetime', 'booking_datetime'];
        } elseif ($canonical === 'booking_datetime') {
            $candidateKeys = ['booking_datetime', 'preferred_datetime', 'callback_time'];
        } elseif ($canonical === 'service_name') {
            $candidateKeys = ['service_name', 'service_subcategory', 'service_category', 'service_description'];
        }

        $bookings = is_array($context['bookings'] ?? null) ? $context['bookings'] : [];
        $leads = is_array($context['leads'] ?? null) ? $context['leads'] : [];
        $profile = is_array($context['profile'] ?? null) ? $context['profile'] : [];
        $profileFields = is_array($profile['fields'] ?? null) ? $profile['fields'] : [];

        $targetBookingId = $bookingId !== null && $bookingId !== ''
            ? $bookingId
            : (isset($context['active_booking_id']) ? (string) $context['active_booking_id'] : '');
        $activeBooking = null;
        foreach ($bookings as $b) {
            if ((string) ($b['id'] ?? '') === $targetBookingId && $targetBookingId !== '') {
                $activeBooking = $b;
                break;
            }
        }
        if ($activeBooking === null && $bookings !== []) {
            $activeBooking = $bookings[0];
        }

        $targetLeadId = $leadId !== null && $leadId > 0
            ? $leadId
            : (int) ($context['active_lead_id'] ?? 0);
        $activeLead = null;
        foreach ($leads as $l) {
            if ((int) ($l['id'] ?? 0) === $targetLeadId && $targetLeadId > 0) {
                $activeLead = $l;
                break;
            }
        }
        if ($activeLead === null && $leads !== []) {
            $activeLead = $leads[0];
        }

        // Source priority:
        // - For `customer_name` / `customer_full_name` / `customer_phone`: Profile -> Active Booking -> Active Lead
        // - For `agent_name`: Staff
        // - For everything else: Active Booking -> Active Lead -> Profile
        if ($canonical === 'agent_name') {
            $agentVal = self::sanitizeValue((string) ($context['agent_name'] ?? ''));

            return $agentVal !== ''
                ? ['value' => $agentVal, 'source' => 'Staff', 'key' => 'agent_name']
                : ['value' => '', 'source' => '', 'key' => ''];
        }

        $sources = [];
        if (in_array($canonical, ['customer_name', 'customer_full_name', 'customer_phone', 'customer_email'], true)) {
            $sources[] = ['label' => (string) ($profile['label'] ?? 'Profile'), 'fields' => $profileFields];
            if ($activeBooking !== null) {
                $sources[] = ['label' => (string) ($activeBooking['short_label'] ?? $activeBooking['label'] ?? 'Booking'), 'fields' => (array) ($activeBooking['fields'] ?? [])];
            }
            if ($activeLead !== null) {
                $sources[] = ['label' => (string) ($activeLead['short_label'] ?? $activeLead['label'] ?? 'Lead'), 'fields' => (array) ($activeLead['fields'] ?? [])];
            }
        } else {
            if ($activeBooking !== null) {
                $sources[] = ['label' => (string) ($activeBooking['short_label'] ?? $activeBooking['label'] ?? 'Booking'), 'fields' => (array) ($activeBooking['fields'] ?? [])];
            }
            if ($activeLead !== null) {
                $sources[] = ['label' => (string) ($activeLead['short_label'] ?? $activeLead['label'] ?? 'Lead'), 'fields' => (array) ($activeLead['fields'] ?? [])];
            }
            $sources[] = ['label' => (string) ($profile['label'] ?? 'Profile'), 'fields' => $profileFields];
        }

        // Fallback to other linked records for the same phone when the active record is blank/unknown
        // (e.g., call linked to a newly created Unknown lead while an older named lead exists for the caller).
        if (in_array($canonical, ['customer_name', 'customer_full_name', 'customer_phone', 'customer_email', 'customer_address', 'service_name', 'service_category', 'service_subcategory', 'provider_name', 'provider_phone'], true)) {
            $activeBookingKey = $activeBooking !== null ? (string) ($activeBooking['id'] ?? '') : '';
            foreach ($bookings as $b) {
                if ((string) ($b['id'] ?? '') === $activeBookingKey) {
                    continue;
                }
                $sources[] = [
                    'label' => (string) ($b['short_label'] ?? $b['label'] ?? 'Booking'),
                    'fields' => (array) ($b['fields'] ?? []),
                ];
            }
            $activeLeadKey = $activeLead !== null ? (int) ($activeLead['id'] ?? 0) : 0;
            foreach ($leads as $l) {
                if ((int) ($l['id'] ?? 0) === $activeLeadKey) {
                    continue;
                }
                $sources[] = [
                    'label' => (string) ($l['short_label'] ?? $l['label'] ?? 'Lead'),
                    'fields' => (array) ($l['fields'] ?? []),
                ];
            }
        }

        foreach ($candidateKeys as $key) {
            foreach ($sources as $src) {
                $val = self::sanitizeValue((string) ($src['fields'][$key] ?? ''));
                if ($val !== '') {
                    return [
                        'value' => $val,
                        'source' => $src['label'],
                        'key' => $key,
                    ];
                }
            }
        }

        return ['value' => '', 'source' => '', 'key' => ''];
    }

    /**
     * Resolve full template autofill context for a WhatsApp chat phone or Call Wrap-up record.
     *
     * @return array<string, mixed>
     */
    public function resolveFor(
        ?string $phone,
        ?int $preferredLeadId = null,
        ?string $preferredBookingId = null,
        ?string $preferredCustomerId = null,
        ?string $preferredProviderId = null,
        ?User $agent = null,
    ): array {
        $rawPhone = trim((string) $phone);
        $suffix = PartyPhoneDirectory::normalizeDigits($rawPhone);

        $agentName = $agent
            ? self::sanitizeValue(trim(($agent->first_name ?? '').' '.($agent->last_name ?? '')))
            : '';

        $waUser = $this->findWhatsAppUser($rawPhone);
        $customers = $this->findMatchingCustomers($suffix, $preferredCustomerId);
        $providers = $this->findMatchingProviders($suffix, $preferredProviderId);
        $leads = $this->findMatchingLeads($suffix, $preferredLeadId);
        $bookings = $this->findMatchingBookings(
            $customers->pluck('id')->map(fn ($id) => (string) $id)->all(),
            $leads->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $providers->pluck('id')->map(fn ($id) => (string) $id)->all(),
            $preferredBookingId
        );

        $primaryCustomer = $customers->first();
        $primaryProvider = $providers->first();
        $isProvider = $primaryProvider !== null && $primaryCustomer === null;

        $profileFields = $this->buildProfileFields($rawPhone, $waUser, $primaryCustomer, $primaryProvider);
        $leadRows = $this->buildLeadRows($leads);
        $bookingRows = $this->buildBookingRows($bookings);

        // Determine active booking & lead defaults (preferred -> first open -> most recent)
        $activeBookingId = null;
        if ($preferredBookingId !== null && $preferredBookingId !== '') {
            foreach ($bookingRows as $b) {
                if ((string) $b['id'] === $preferredBookingId) {
                    $activeBookingId = (string) $b['id'];
                    break;
                }
            }
        }
        if ($activeBookingId === null && $bookingRows !== []) {
            $activeBookingId = (string) $bookingRows[0]['id'];
        }

        $activeLeadId = null;
        if ($preferredLeadId !== null && $preferredLeadId > 0) {
            foreach ($leadRows as $l) {
                if ((int) $l['id'] === $preferredLeadId) {
                    $activeLeadId = (int) $l['id'];
                    break;
                }
            }
        }
        if ($activeLeadId === null && $leadRows !== []) {
            $activeLeadId = (int) $leadRows[0]['id'];
        }

        return [
            'phone' => $rawPhone,
            'is_provider' => $isProvider,
            'agent_name' => $agentName,
            'profile' => [
                'label' => $isProvider ? 'Provider Profile' : 'Profile',
                'fields' => $profileFields,
            ],
            'leads' => $leadRows,
            'bookings' => $bookingRows,
            'active_booking_id' => $activeBookingId,
            'active_lead_id' => $activeLeadId,
            'field_labels' => self::FIELD_LABELS,
        ];
    }

    private function findWhatsAppUser(string $rawPhone): ?WhatsAppUser
    {
        if ($rawPhone === '') {
            return null;
        }

        try {
            $keys = WhatsAppThreadPhoneKeys::expand([$rawPhone]);
            if ($keys === []) {
                $keys = [$rawPhone];
            }

            return WhatsAppUser::query()
                ->whereIn('phone', $keys)
                ->first();
        } catch (\Throwable $e) {
            Log::debug('WhatsAppTemplateContextService: WhatsAppUser lookup skipped', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function findMatchingCustomers(?string $suffix, ?string $preferredCustomerId): Collection
    {
        $rows = collect();
        try {
            if ($preferredCustomerId !== null && $preferredCustomerId !== '') {
                $preferred = User::query()->find($preferredCustomerId);
                if ($preferred) {
                    $rows->push($preferred);
                }
            }

            if ($suffix !== null) {
                $matched = User::query()
                    ->whereIn('user_type', defined('CUSTOMER_USER_TYPES') ? CUSTOMER_USER_TYPES : ['customer'])
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '')
                    ->where(function ($q) use ($suffix) {
                        $q->where('phone', $suffix)
                            ->orWhere('phone', 'like', '%'.$suffix);
                    })
                    ->limit(5)
                    ->get();

                foreach ($matched as $u) {
                    if (! $rows->contains(fn ($existing) => (string) $existing->id === (string) $u->id)) {
                        $rows->push($u);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::debug('WhatsAppTemplateContextService: Customer lookup skipped', ['error' => $e->getMessage()]);
        }

        return $rows;
    }

    /**
     * @return Collection<int, Provider>
     */
    private function findMatchingProviders(?string $suffix, ?string $preferredProviderId): Collection
    {
        $rows = collect();
        try {
            if ($preferredProviderId !== null && $preferredProviderId !== '') {
                $preferred = Provider::query()->find($preferredProviderId);
                if ($preferred) {
                    $rows->push($preferred);
                }
            }

            if ($suffix !== null) {
                $matched = Provider::query()
                    ->where(function ($q) use ($suffix) {
                        $q->where('company_phone', 'like', '%'.$suffix)
                            ->orWhere('contact_person_phone', 'like', '%'.$suffix);
                    })
                    ->limit(3)
                    ->get();

                foreach ($matched as $p) {
                    if (! $rows->contains(fn ($existing) => (string) $existing->id === (string) $p->id)) {
                        $rows->push($p);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::debug('WhatsAppTemplateContextService: Provider lookup skipped', ['error' => $e->getMessage()]);
        }

        return $rows;
    }

    /**
     * @return Collection<int, Lead>
     */
    private function findMatchingLeads(?string $suffix, ?int $preferredLeadId): Collection
    {
        $leads = collect();
        try {
            $openStatusService = app(LeadOpenStatusService::class);

            if ($preferredLeadId !== null && $preferredLeadId > 0) {
                $preferred = Lead::query()->find($preferredLeadId);
                if ($preferred) {
                    $leads->push($preferred);
                }
            }

            if ($suffix !== null) {
                $byPhone = $openStatusService->leadsForPhoneDigits($suffix);
                foreach ($byPhone as $lead) {
                    if (! $leads->contains(fn ($existing) => (int) $existing->id === (int) $lead->id)) {
                        $leads->push($lead);
                    }
                }
            }

            if ($leads->isEmpty()) {
                return collect();
            }

            $metaMap = $openStatusService->buildLeadStatusMeta($leads);

            return $leads
                ->sort(function (Lead $a, Lead $b) use ($preferredLeadId, $metaMap): int {
                    $aPref = ($preferredLeadId !== null && (int) $a->id === $preferredLeadId) ? 0 : 1;
                    $bPref = ($preferredLeadId !== null && (int) $b->id === $preferredLeadId) ? 0 : 1;
                    if ($aPref !== $bPref) {
                        return $aPref <=> $bPref;
                    }
                    $aOpen = ! empty($metaMap[$a->id]['is_open']) ? 0 : 1;
                    $bOpen = ! empty($metaMap[$b->id]['is_open']) ? 0 : 1;
                    if ($aOpen !== $bOpen) {
                        return $aOpen <=> $bOpen;
                    }
                    $aClassified = ((string) ($a->lead_type ?? '') !== Lead::TYPE_UNKNOWN) ? 0 : 1;
                    $bClassified = ((string) ($b->lead_type ?? '') !== Lead::TYPE_UNKNOWN) ? 0 : 1;
                    if ($aClassified !== $bClassified) {
                        return $aClassified <=> $bClassified;
                    }

                    return ((int) $b->id) <=> ((int) $a->id);
                })
                ->take(self::MAX_LEADS)
                ->values();
        } catch (\Throwable $e) {
            Log::debug('WhatsAppTemplateContextService: Lead lookup skipped', ['error' => $e->getMessage()]);

            return collect();
        }
    }

    /**
     * @param  list<string>  $customerIds
     * @param  list<int>  $leadIds
     * @param  list<string>  $providerIds
     * @return Collection<int, Booking>
     */
    private function findMatchingBookings(
        array $customerIds,
        array $leadIds,
        array $providerIds,
        ?string $preferredBookingId,
    ): Collection {
        try {
            if ($customerIds === [] && $leadIds === [] && $providerIds === [] && ($preferredBookingId === null || $preferredBookingId === '')) {
                return collect();
            }

            $query = Booking::query()
                ->with([
                    'customer:id,first_name,last_name,phone,email',
                    'provider:id,company_name,contact_person_name,company_phone,contact_person_phone',
                    'serviceman.user:id,first_name,last_name,phone',
                    'category:id,name',
                    'subCategory:id,name',
                    'zone:id,name',
                    'area:id,name',
                    'lead:id,name,phone_number,lead_type',
                    'service_address',
                    'detail:id,booking_id,service_name',
                    'booking_partial_payments',
                ])
                ->where(function ($q) use ($customerIds, $leadIds, $providerIds, $preferredBookingId) {
                    if ($preferredBookingId !== null && $preferredBookingId !== '') {
                        $q->orWhere('id', $preferredBookingId);
                    }
                    if ($customerIds !== []) {
                        $q->orWhereIn('customer_id', $customerIds);
                    }
                    if ($leadIds !== []) {
                        $q->orWhereIn('lead_id', $leadIds);
                    }
                    // Pull provider bookings when no customer account matches this phone
                    if ($customerIds === [] && $providerIds !== []) {
                        $q->orWhereIn('provider_id', $providerIds);
                    }
                })
                ->orderByDesc('created_at')
                ->limit(15);

            $rows = $query->get();
            if ($rows->isEmpty()) {
                return collect();
            }

            return $rows
                ->sort(function (Booking $a, Booking $b) use ($preferredBookingId): int {
                    $aPref = ($preferredBookingId !== null && (string) $a->id === $preferredBookingId) ? 0 : 1;
                    $bPref = ($preferredBookingId !== null && (string) $b->id === $preferredBookingId) ? 0 : 1;
                    if ($aPref !== $bPref) {
                        return $aPref <=> $bPref;
                    }
                    $aOpen = $a->isOpenBookingStatus() ? 0 : 1;
                    $bOpen = $b->isOpenBookingStatus() ? 0 : 1;
                    if ($aOpen !== $bOpen) {
                        return $aOpen <=> $bOpen;
                    }

                    $aTs = $a->created_at ? $a->created_at->getTimestamp() : 0;
                    $bTs = $b->created_at ? $b->created_at->getTimestamp() : 0;

                    return $bTs <=> $aTs;
                })
                ->take(self::MAX_BOOKINGS)
                ->values();
        } catch (\Throwable $e) {
            Log::debug('WhatsAppTemplateContextService: Booking lookup skipped', ['error' => $e->getMessage()]);

            return collect();
        }
    }

    /**
     * @return array<string, string>
     */
    private function buildProfileFields(
        string $rawPhone,
        ?WhatsAppUser $waUser,
        ?User $customer,
        ?Provider $provider,
    ): array {
        $fields = [];

        $fullName = '';
        if ($customer) {
            $fullName = self::sanitizeValue(trim(($customer->first_name ?? '').' '.($customer->last_name ?? '')));
        }
        if ($fullName === '' && $waUser) {
            $fullName = self::sanitizeValue((string) ($waUser->name ?? ''));
        }
        if ($fullName !== '') {
            $first = self::friendlyFirstName($fullName);
            if ($first !== '') {
                $fields['customer_name'] = $first;
            }
            $fields['customer_full_name'] = $fullName;
        }

        $phoneDisplay = self::sanitizeValue((string) ($customer?->phone ?: $rawPhone));
        if ($phoneDisplay !== '') {
            $fields['customer_phone'] = $phoneDisplay;
        }

        $email = self::sanitizeValue((string) ($customer?->email ?: ($waUser?->email ?? '')));
        if ($email !== '') {
            $fields['customer_email'] = $email;
        }

        // Saved address from customer UserAddress or WhatsAppUser
        $address = '';
        if ($customer) {
            try {
                $addr = UserAddress::query()
                    ->where('user_id', $customer->id)
                    ->orderByDesc('id')
                    ->first();
                if ($addr) {
                    $address = $this->formatAddressModel($addr);
                }
            } catch (\Throwable) {
                // ignore
            }
        }
        if ($address === '' && $waUser) {
            $address = self::sanitizeValue((string) ($waUser->address ?? ''));
        }
        if ($address !== '') {
            $fields['customer_address'] = $address;
        }

        if ($provider) {
            $provName = self::sanitizeValue((string) ($provider->company_name ?: $provider->contact_person_name));
            if ($provName !== '') {
                $fields['provider_name'] = $provName;
            }
            $provPhone = self::sanitizeValue((string) ($provider->company_phone ?: $provider->contact_person_phone));
            if ($provPhone !== '') {
                $fields['provider_phone'] = $provPhone;
            }
            if ($address === '') {
                $provAddr = self::sanitizeValue((string) ($provider->company_address ?? ''));
                if ($provAddr !== '') {
                    $fields['customer_address'] = $provAddr;
                }
            }
        }

        // WhatsApp bot tables fallback (whatsapp_bookings / whatsapp_provider_leads)
        $suffix = PartyPhoneDirectory::normalizeDigits($rawPhone);
        if ($suffix !== '' && (empty($fields['customer_name']) || empty($fields['customer_address']) || empty($fields['service_name']))) {
            try {
                if (Schema::hasTable('whatsapp_bookings')) {
                    $wb = DB::table('whatsapp_bookings')
                        ->where('phone', 'like', '%'.$suffix)
                        ->orderByDesc('id')
                        ->first();
                    if ($wb) {
                        if (empty($fields['customer_name']) && ! empty($wb->name)) {
                            $wbName = self::sanitizeValue((string) $wb->name);
                            if ($wbName !== '') {
                                $fn = self::friendlyFirstName($wbName);
                                if ($fn !== '') {
                                    $fields['customer_name'] = $fn;
                                }
                                $fields['customer_full_name'] = $wbName;
                            }
                        }
                        if (empty($fields['customer_address']) && ! empty($wb->address)) {
                            $wbAddr = self::sanitizeValue((string) $wb->address);
                            if ($wbAddr !== '') {
                                $fields['customer_address'] = $wbAddr;
                            }
                        }
                        if (empty($fields['service_name']) && ! empty($wb->service)) {
                            $wbSvc = self::sanitizeValue((string) $wb->service);
                            if ($wbSvc !== '') {
                                $fields['service_name'] = $wbSvc;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // ignore
            }
            try {
                if (Schema::hasTable('whatsapp_provider_leads')) {
                    $wpl = DB::table('whatsapp_provider_leads')
                        ->where('phone', 'like', '%'.$suffix)
                        ->orderByDesc('id')
                        ->first();
                    if ($wpl) {
                        if (empty($fields['provider_name']) && ! empty($wpl->name)) {
                            $wplName = self::sanitizeValue((string) $wpl->name);
                            if ($wplName !== '') {
                                $fields['provider_name'] = $wplName;
                                if (empty($fields['customer_name'])) {
                                    $fn = self::friendlyFirstName($wplName);
                                    if ($fn !== '') {
                                        $fields['customer_name'] = $fn;
                                    }
                                    $fields['customer_full_name'] = $wplName;
                                }
                            }
                        }
                        if (empty($fields['customer_address']) && ! empty($wpl->address)) {
                            $wplAddr = self::sanitizeValue((string) $wpl->address);
                            if ($wplAddr !== '') {
                                $fields['customer_address'] = $wplAddr;
                            }
                        }
                        if (empty($fields['service_name']) && ! empty($wpl->service)) {
                            $wplSvc = self::sanitizeValue((string) $wpl->service);
                            if ($wplSvc !== '') {
                                $fields['service_name'] = $wplSvc;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // ignore
            }
        }

        return $fields;
    }

    /**
     * @param  Collection<int, Lead>  $leads
     * @return list<array<string, mixed>>
     */
    private function buildLeadRows(Collection $leads): array
    {
        if ($leads->isEmpty()) {
            return [];
        }

        $openMeta = [];
        try {
            $openMeta = app(LeadOpenStatusService::class)->buildLeadStatusMeta($leads);
        } catch (\Throwable) {
            // ignore
        }

        $out = [];
        foreach ($leads as $lead) {
            $fields = [];
            $isOpen = ! empty($openMeta[$lead->id]['is_open']);

            $fields['lead_id'] = '#'.$lead->id;

            $leadName = self::sanitizeValue((string) ($lead->name ?? ''));
            if ($leadName !== '') {
                $first = self::friendlyFirstName($leadName);
                if ($first !== '') {
                    $fields['customer_name'] = $first;
                }
                $fields['customer_full_name'] = $leadName;
            }

            $leadPhone = self::sanitizeValue((string) ($lead->phone_number ?? ''));
            if ($leadPhone !== '') {
                $fields['customer_phone'] = $leadPhone;
            }

            $history = null;
            try {
                $history = LeadTypeHistory::currentFor((int) $lead->id, (string) $lead->lead_type);
            } catch (\Throwable) {
                $history = null;
            }
            $data = is_array($history?->data) ? $history->data : [];

            $serviceName = '';
            $subcatName = '';
            $catName = '';
            $svcId = $data['service_name'] ?? null;
            $subId = $data['service_subcategory'] ?? ($data['provider_service_subcategory'] ?? null);
            $catId = $data['service_category'] ?? ($data['provider_service_category'] ?? null);

            if (! empty($svcId)) {
                $serviceName = self::sanitizeValue((string) (Service::withoutGlobalScopes()->where('id', $svcId)->value('name') ?? ''));
            }
            if (! empty($subId)) {
                $subcatName = self::sanitizeValue((string) (Category::withoutGlobalScopes()->where('id', $subId)->value('name') ?? ''));
            }
            if (! empty($catId)) {
                $catName = self::sanitizeValue((string) (Category::withoutGlobalScopes()->where('id', $catId)->value('name') ?? ''));
            }

            $serviceDesc = self::sanitizeValue((string) ($data['service_description'] ?? ($data['provider_service_details'] ?? '')));
            if ($serviceDesc !== '') {
                $fields['service_description'] = mb_strlen($serviceDesc) > 120
                    ? mb_substr($serviceDesc, 0, 119).'…'
                    : $serviceDesc;
            }

            if ($serviceName !== '') {
                $fields['service_name'] = $serviceName;
            } elseif ($subcatName !== '') {
                $fields['service_name'] = $subcatName;
            } elseif ($catName !== '') {
                $fields['service_name'] = $catName;
            } elseif ($serviceDesc !== '' && mb_strlen($serviceDesc) <= 80) {
                $fields['service_name'] = $serviceDesc;
            }
            if ($subcatName !== '') {
                $fields['service_subcategory'] = $subcatName;
            }
            if ($catName !== '') {
                $fields['service_category'] = $catName;
            }

            // Address / Area / Zone / District
            $addrParts = [];
            if (! empty($data['full_address'])) {
                $addrParts[] = self::sanitizeValue((string) $data['full_address']);
            }
            if (! empty($data['address'])) {
                $addrParts[] = self::sanitizeValue((string) $data['address']);
            }
            if ($addrParts === []) {
                if (! empty($data['area_id'])) {
                    try {
                        $areaName = self::sanitizeValue((string) (CustomerLeadArea::query()->where('id', $data['area_id'])->value('name') ?? ''));
                        if ($areaName !== '') {
                            $addrParts[] = $areaName;
                        }
                    } catch (\Throwable) {
                        // ignore
                    }
                }
                if (! empty($data['zone_id'])) {
                    try {
                        $zoneName = self::sanitizeValue((string) (Zone::query()->where('id', $data['zone_id'])->value('name') ?? ''));
                        if ($zoneName !== '') {
                            $addrParts[] = $zoneName;
                        }
                    } catch (\Throwable) {
                        // ignore
                    }
                }
                if (! empty($data['district_id'])) {
                    try {
                        $distName = self::sanitizeValue((string) (District::query()->where('id', $data['district_id'])->value('name') ?? ''));
                        if ($distName !== '') {
                            $addrParts[] = $distName;
                        }
                    } catch (\Throwable) {
                        // ignore
                    }
                }
            }
            $addrStr = self::sanitizeValue(implode(', ', array_unique(array_filter($addrParts))));
            if ($addrStr !== '') {
                $fields['customer_address'] = $addrStr;
            }

            // Lead status
            $statusLabel = '';
            if ($lead->lead_type === Lead::TYPE_CUSTOMER && ! empty($data['customer_lead_status_id'])) {
                $statusLabel = self::sanitizeValue((string) (CustomerLeadStatus::query()->where('id', $data['customer_lead_status_id'])->value('name') ?? ''));
            } elseif ($lead->lead_type === Lead::TYPE_PROVIDER && ! empty($data['provider_lead_status_id'])) {
                $statusLabel = self::sanitizeValue((string) (ProviderLeadStatus::query()->where('id', $data['provider_lead_status_id'])->value('name') ?? ''));
            }
            if ($lead->non_responsive_at !== null) {
                $statusLabel = $statusLabel !== '' ? ($statusLabel.' (Non Responsive)') : 'Non Responsive';
            }
            if ($statusLabel !== '') {
                $fields['lead_status'] = $statusLabel;
            }

            // Preferred service date/time
            if (! empty($data['estimated_service_at'])) {
                try {
                    $est = Carbon::parse($data['estimated_service_at'])->timezone('Asia/Kolkata');
                    $fields['preferred_datetime'] = $est->format('d M Y, h:i A');
                } catch (\Throwable) {
                    // ignore
                }
            }

            // Next follow-up time
            if ($lead->next_followup_at) {
                try {
                    $fields['callback_time'] = $lead->next_followup_at->copy()->timezone('Asia/Kolkata')->format('d M, h:i A');
                } catch (\Throwable) {
                    // ignore
                }
            }

            $shortLabel = 'Lead #'.$lead->id;
            $labelParts = [$shortLabel];
            if (! empty($fields['customer_full_name'])) {
                $labelParts[] = mb_strlen($fields['customer_full_name']) > 24
                    ? mb_substr($fields['customer_full_name'], 0, 23).'…'
                    : $fields['customer_full_name'];
            } elseif ((string) ($lead->lead_type ?? '') === Lead::TYPE_UNKNOWN) {
                $labelParts[] = 'Unknown';
            }
            if (! empty($fields['service_name'])) {
                $labelParts[] = mb_strlen($fields['service_name']) > 24
                    ? mb_substr($fields['service_name'], 0, 23).'…'
                    : $fields['service_name'];
            }
            if ($isOpen) {
                $labelParts[] = 'Open';
            } elseif ($statusLabel !== '') {
                $labelParts[] = $statusLabel;
            }

            $out[] = [
                'id' => (int) $lead->id,
                'short_label' => $shortLabel,
                'label' => implode(' · ', $labelParts),
                'is_open' => $isOpen,
                'lead_type' => (string) ($lead->lead_type ?? ''),
                'fields' => $fields,
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return list<array<string, mixed>>
     */
    private function buildBookingRows(Collection $bookings): array
    {
        if ($bookings->isEmpty()) {
            return [];
        }

        $bookingIds = $bookings->pluck('id')->all();
        $nextFollowupByBooking = [];
        try {
            $scheduled = BookingFollowup::query()
                ->whereIn('booking_id', $bookingIds)
                ->where('status', 'scheduled')
                ->orderBy('date')
                ->get(['booking_id', 'date']);
            foreach ($scheduled as $f) {
                $bid = (string) $f->booking_id;
                if (! isset($nextFollowupByBooking[$bid]) && $f->date) {
                    $nextFollowupByBooking[$bid] = $f->date;
                }
            }
        } catch (\Throwable) {
            // ignore
        }

        $out = [];
        foreach ($bookings as $booking) {
            $fields = [];
            $readable = self::sanitizeValue((string) ($booking->readable_id ?? $booking->id));
            $fields['booking_id'] = $readable;

            $serviceNames = '';
            if ($booking->detail && $booking->detail->isNotEmpty()) {
                $serviceNames = self::sanitizeValue(
                    $booking->detail->pluck('service_name')->filter()->unique()->implode(', ')
                );
            }
            $subName = self::sanitizeValue((string) ($booking->subCategory?->name ?? ''));
            $catName = self::sanitizeValue((string) ($booking->category?->name ?? ''));
            $bookingDesc = self::sanitizeValue((string) ($booking->service_description ?? ''));
            if ($bookingDesc !== '') {
                $fields['service_description'] = mb_strlen($bookingDesc) > 120
                    ? mb_substr($bookingDesc, 0, 119).'…'
                    : $bookingDesc;
            }

            if ($serviceNames !== '') {
                $fields['service_name'] = $serviceNames;
            } elseif ($subName !== '') {
                $fields['service_name'] = $subName;
            } elseif ($catName !== '') {
                $fields['service_name'] = $catName;
            } elseif ($bookingDesc !== '' && mb_strlen($bookingDesc) <= 80) {
                $fields['service_name'] = $bookingDesc;
            }
            if ($subName !== '') {
                $fields['service_subcategory'] = $subName;
            }
            if ($catName !== '') {
                $fields['service_category'] = $catName;
            }

            if ($booking->service_schedule) {
                try {
                    $dt = Carbon::parse($booking->service_schedule)->timezone('Asia/Kolkata');
                    $fields['booking_datetime'] = $dt->format('d M Y, h:i A');
                } catch (\Throwable) {
                    // ignore
                }
            }

            $statusKey = trim((string) ($booking->booking_status ?? ''));
            $statusLabel = $statusKey !== '' ? ucwords(str_replace('_', ' ', $statusKey)) : '';
            if ($statusLabel !== '') {
                $fields['booking_status'] = $statusLabel;
            }

            // Decode JSON address snapshot if present (used on guest / offline / repeat bookings)
            $addrSnapshot = null;
            if (! empty($booking->service_address_location)) {
                $decoded = is_string($booking->service_address_location)
                    ? json_decode($booking->service_address_location, true)
                    : (is_array($booking->service_address_location) ? $booking->service_address_location : null);
                if (is_array($decoded)) {
                    $addrSnapshot = $decoded;
                }
            }

            if ($booking->customer) {
                $cFull = self::sanitizeValue(trim(($booking->customer->first_name ?? '').' '.($booking->customer->last_name ?? '')));
                if ($cFull !== '') {
                    $first = self::friendlyFirstName($cFull);
                    if ($first !== '') {
                        $fields['customer_name'] = $first;
                    }
                    $fields['customer_full_name'] = $cFull;
                }
                $cPhone = self::sanitizeValue((string) ($booking->customer->phone ?? ''));
                if ($cPhone !== '') {
                    $fields['customer_phone'] = $cPhone;
                }
            }
            // Fallback to service_address / service_address_location contact person or linked lead
            if (empty($fields['customer_name'])) {
                $snapName = self::sanitizeValue((string) (
                    ($booking->service_address?->contact_person_name ?? '')
                    ?: ($addrSnapshot['contact_person_name'] ?? '')
                    ?: ($booking->lead?->name ?? '')
                ));
                if ($snapName !== '') {
                    $first = self::friendlyFirstName($snapName);
                    if ($first !== '') {
                        $fields['customer_name'] = $first;
                    }
                    $fields['customer_full_name'] = $snapName;
                }
            }
            if (empty($fields['customer_phone'])) {
                $snapPhone = self::sanitizeValue((string) (
                    ($booking->service_address?->contact_person_number ?? '')
                    ?: ($addrSnapshot['contact_person_number'] ?? '')
                    ?: ($booking->lead?->phone_number ?? '')
                ));
                if ($snapPhone !== '') {
                    $fields['customer_phone'] = $snapPhone;
                }
            }

            $resolvedAddr = '';
            if ($booking->service_address) {
                $resolvedAddr = $this->formatAddressModel($booking->service_address);
            }
            if ($resolvedAddr === '' && $addrSnapshot !== null) {
                $snapParts = array_filter([
                    self::sanitizeValue((string) ($addrSnapshot['address'] ?? '')),
                    self::sanitizeValue((string) ($addrSnapshot['street'] ?? '')),
                    self::sanitizeValue((string) ($addrSnapshot['city'] ?? '')),
                    self::sanitizeValue((string) ($addrSnapshot['zip_code'] ?? '')),
                ]);
                $resolvedAddr = self::sanitizeValue(implode(', ', array_unique($snapParts)));
            }
            if ($resolvedAddr === '') {
                $locParts = array_filter([
                    self::sanitizeValue((string) ($booking->area?->name ?? '')),
                    self::sanitizeValue((string) ($booking->zone?->name ?? '')),
                ]);
                $resolvedAddr = self::sanitizeValue(implode(', ', array_unique($locParts)));
            }
            if ($resolvedAddr !== '') {
                $fields['customer_address'] = $resolvedAddr;
            }

            if ($booking->provider) {
                $pName = self::sanitizeValue((string) ($booking->provider->company_name ?: $booking->provider->contact_person_name));
                if ($pName !== '') {
                    $fields['provider_name'] = $pName;
                }
                $pPhone = self::sanitizeValue((string) ($booking->provider->company_phone ?: $booking->provider->contact_person_phone));
                if ($pPhone !== '') {
                    $fields['provider_phone'] = $pPhone;
                }
            }

            if ($booking->serviceman?->user) {
                $smUser = $booking->serviceman->user;
                $smName = self::sanitizeValue(trim(($smUser->first_name ?? '').' '.($smUser->last_name ?? '')));
                if ($smName !== '') {
                    $fields['serviceman_name'] = $smName;
                }
                $smPhone = self::sanitizeValue((string) ($smUser->phone ?? ''));
                if ($smPhone !== '') {
                    $fields['serviceman_phone'] = $smPhone;
                }
            }

            // Amounts
            try {
                $totalBill = function_exists('get_booking_total_amount')
                    ? (float) get_booking_total_amount($booking)
                    : (float) ($booking->total_booking_amount ?? 0);
                $amountPaid = function_exists('get_booking_total_paid')
                    ? (float) get_booking_total_paid($booking)
                    : 0.0;
                $due = max(0.0, round($totalBill - $amountPaid, 2));

                if ($totalBill > 0) {
                    $fields['total_bill'] = $this->formatAmount($totalBill);
                    $fields['amount_paid'] = $this->formatAmount($amountPaid);
                    $fields['due_amount'] = $this->formatAmount($due);
                }
            } catch (\Throwable) {
                // ignore
            }

            $bid = (string) $booking->id;
            if (isset($nextFollowupByBooking[$bid])) {
                try {
                    $fields['callback_time'] = Carbon::parse($nextFollowupByBooking[$bid])
                        ->timezone('Asia/Kolkata')
                        ->format('d M, h:i A');
                } catch (\Throwable) {
                    // ignore
                }
            }

            $shortLabel = 'Booking #'.$readable;
            $labelParts = [$shortLabel];
            if (! empty($fields['service_name'])) {
                $labelParts[] = mb_strlen($fields['service_name']) > 32
                    ? mb_substr($fields['service_name'], 0, 31).'…'
                    : $fields['service_name'];
            }
            if ($statusLabel !== '') {
                $labelParts[] = $statusLabel;
            }

            $out[] = [
                'id' => $bid,
                'readable_id' => $readable,
                'short_label' => $shortLabel,
                'label' => implode(' · ', $labelParts),
                'is_open' => $booking->isOpenBookingStatus(),
                'status' => $statusLabel,
                'fields' => $fields,
            ];
        }

        return $out;
    }

    private function formatAddressModel(UserAddress $addr): string
    {
        $parts = array_filter([
            self::sanitizeValue((string) ($addr->address ?? '')),
            self::sanitizeValue((string) ($addr->street ?? '')),
            self::sanitizeValue((string) ($addr->city ?? '')),
            self::sanitizeValue((string) ($addr->zip_code ?? '')),
        ]);

        return self::sanitizeValue(implode(', ', array_unique($parts)));
    }

    private function formatAmount(float $amount): string
    {
        if (function_exists('with_currency_symbol')) {
            return self::sanitizeValue((string) with_currency_symbol($amount));
        }

        return number_format($amount, 2);
    }
}
