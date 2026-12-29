<?php

namespace Modules\CustomerModule\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\UserManagement\Entities\User;

class CustomerOtherPhoneService
{
    public function __construct(
        private readonly PartyPhoneDirectory $phones,
    ) {}

    /**
     * @return list<array{
     *   phone_digits: string,
     *   display: string,
     *   linked_from_lead_id: int|null,
     *   linked_from_label: string|null,
     *   created_at: string|null,
     *   created_by_name: string|null
     * }>
     */
    public function displayForCustomer(string $customerId): array
    {
        return $this->displayForOwner(PartyAlternatePhone::OWNER_CUSTOMER, $customerId);
    }

    /**
     * @return list<array{
     *   phone_digits: string,
     *   display: string,
     *   linked_from_lead_id: int|null,
     *   linked_from_label: string|null,
     *   created_at: string|null,
     *   created_by_name: string|null
     * }>
     */
    public function displayForOwner(string $ownerType, string $ownerId): array
    {
        if ($ownerId === '' || ! Schema::hasTable('party_alternate_phones')) {
            return [];
        }

        if (! $this->isCustomerOwnerType($ownerType)) {
            return [];
        }

        $rows = $this->phones->alternatesForOwner($ownerType, $ownerId);
        try {
            $rows->load(['linkedFromLead', 'createdByUser']);
        } catch (\Throwable) {
            // Keep the phone list even if lead/user lookup is unavailable.
        }

        $primary = $this->primaryDigits($ownerType, $ownerId);
        $items = [];
        foreach ($rows as $row) {
            $digits = (string) $row->phone_digits;
            if ($digits === '' || in_array($digits, $primary, true)) {
                continue;
            }

            $fromLead = $row->linkedFromLead;
            $by = $row->createdByUser;
            $byName = null;
            if ($by) {
                $byName = trim((string) (($by->first_name ?? '').' '.($by->last_name ?? ''))) ?: ($by->email ?? null);
            }

            $items[] = [
                'phone_digits' => $digits,
                'display' => $this->phones->formatDigitsDisplay($digits),
                'linked_from_lead_id' => $fromLead?->id ? (int) $fromLead->id : ($row->linked_from_lead_id ? (int) $row->linked_from_lead_id : null),
                'linked_from_label' => $fromLead
                    ? ('#'.$fromLead->id.($fromLead->name ? ' — '.$fromLead->name : ''))
                    : ($row->linked_from_lead_id ? ('#'.$row->linked_from_lead_id) : null),
                'created_at' => $row->created_at?->format('d M Y, h:i A'),
                'created_by_name' => $byName,
            ];
        }

        return $items;
    }

    /**
     * Numbers this party can already receive on: main phone plus saved other phones.
     *
     * @return list<array{phone_digits: string, display: string, kind: string}>
     */
    public function recipientOptions(string $ownerType, string $ownerId, string $calledPhone): array
    {
        $calledDigits = PartyPhoneDirectory::normalizeDigits($calledPhone);
        $options = [];
        $seen = [];

        $primary = $this->primaryDigits($ownerType, $ownerId);
        foreach ($primary as $digits) {
            if (isset($seen[$digits])) {
                continue;
            }
            $seen[$digits] = true;
            $options[] = [
                'phone_digits' => $digits,
                'display' => $this->phones->formatDigitsDisplay($digits),
                'kind' => $calledDigits === $digits ? 'called' : 'main',
            ];
        }

        if ($calledDigits !== null && ! isset($seen[$calledDigits])) {
            $seen[$calledDigits] = true;
            array_unshift($options, [
                'phone_digits' => $calledDigits,
                'display' => $this->phones->formatDigitsDisplay($calledDigits),
                'kind' => 'called',
            ]);
        }

        foreach ($this->displayForOwner($ownerType, $ownerId) as $other) {
            $digits = (string) $other['phone_digits'];
            if ($digits === '' || isset($seen[$digits])) {
                continue;
            }
            $seen[$digits] = true;
            $options[] = [
                'phone_digits' => $digits,
                'display' => (string) $other['display'],
                'kind' => 'other',
            ];
        }

        return $options;
    }

    public function add(string $customerId, string $phone): PartyAlternatePhone
    {
        return $this->addForOwner(PartyAlternatePhone::OWNER_CUSTOMER, $customerId, $phone);
    }

    public function addForOwner(
        string $ownerType,
        string $ownerId,
        string $phone,
        ?int $linkedFromLeadId = null,
        ?string $createdBy = null,
    ): PartyAlternatePhone {
        $this->assertOwnerExists($ownerType, $ownerId);

        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            throw new \InvalidArgumentException(translate('Invalid_phone_number') ?: 'Invalid phone number');
        }

        if (in_array($digits, $this->primaryDigits($ownerType, $ownerId), true)) {
            throw new \InvalidArgumentException(
                translate('Other_phone_is_already_the_main_phone_customer') ?: 'This number is already the main phone for this customer.'
            );
        }

        $already = PartyAlternatePhone::query()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('phone_digits', $digits)
            ->exists();
        if ($already) {
            throw new \InvalidArgumentException(
                translate('This_number_is_already_an_other_phone_customer') ?: 'This number is already saved as another phone for this customer.'
            );
        }

        return $this->phones->addAlternate(
            $ownerType,
            $ownerId,
            $phone,
            $linkedFromLeadId ?? $this->matchingLeadId($digits),
            $createdBy ?? (Auth::id() ? (string) Auth::id() : null)
        );
    }

    /**
     * Save a new other phone when needed. Existing main/other numbers are left unchanged.
     */
    public function ensureSaved(
        string $ownerType,
        string $ownerId,
        string $phone,
        ?int $linkedFromLeadId = null,
        ?string $createdBy = null,
    ): void {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            throw new \InvalidArgumentException(translate('Invalid_phone_number') ?: 'Invalid phone number');
        }

        if (in_array($digits, $this->primaryDigits($ownerType, $ownerId), true)) {
            return;
        }

        $already = PartyAlternatePhone::query()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('phone_digits', $digits)
            ->exists();
        if ($already) {
            return;
        }

        $this->addForOwner($ownerType, $ownerId, $phone, $linkedFromLeadId, $createdBy);
    }

    public function remove(string $customerId, string $phone): void
    {
        $this->removeForOwner(PartyAlternatePhone::OWNER_CUSTOMER, $customerId, $phone);
    }

    public function removeForOwner(string $ownerType, string $ownerId, string $phone): void
    {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            throw new \InvalidArgumentException(translate('Invalid_phone_number') ?: 'Invalid phone number');
        }

        $row = PartyAlternatePhone::query()
            ->where('phone_digits', $digits)
            ->first();
        if (! $row
            || $row->owner_type !== $ownerType
            || (string) $row->owner_id !== $ownerId
        ) {
            throw new \InvalidArgumentException(
                translate('Other_phone_not_found_customer') ?: 'This other phone was not found on this customer.'
            );
        }

        $row->delete();
    }

    /**
     * @return list<string>
     */
    public function customerIdsMatchingSearch(string $search): array
    {
        $digits = PartyPhoneDirectory::normalizeDigits($search);
        if ($digits === null || ! Schema::hasTable('party_alternate_phones')) {
            return [];
        }

        return PartyAlternatePhone::query()
            ->where('owner_type', PartyAlternatePhone::OWNER_CUSTOMER)
            ->where('phone_digits', 'like', '%'.$digits.'%')
            ->pluck('owner_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function ownsPhone(string $ownerType, string $ownerId, string $phone): bool
    {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            return false;
        }

        return in_array($digits, $this->phones->phonesForOwner($ownerType, $ownerId), true);
    }

    /**
     * @return array{owner_type: string, owner_id: string}|null
     */
    public function resolveOwnerForCall(
        ?string $customerUserId,
        ?string $bookingCustomerId,
        ?int $leadId,
        ?string $calledPhone,
    ): ?array {
        $customerId = trim((string) ($customerUserId ?: $bookingCustomerId ?: ''));
        if ($customerId !== '' && User::query()->whereKey($customerId)->exists()) {
            return [
                'owner_type' => PartyAlternatePhone::OWNER_CUSTOMER,
                'owner_id' => $customerId,
            ];
        }

        $digits = PartyPhoneDirectory::normalizeDigits($calledPhone);
        if ($digits !== null) {
            $owner = $this->phones->findOwner($digits);
            if ($owner && in_array($owner['owner_type'], [
                PartyAlternatePhone::OWNER_CUSTOMER,
                PartyAlternatePhone::OWNER_CUSTOMER_LEAD,
            ], true)) {
                return [
                    'owner_type' => $owner['owner_type'],
                    'owner_id' => (string) $owner['owner_id'],
                ];
            }
        }

        if ($leadId) {
            $lead = Lead::query()->find($leadId);
            if ($lead) {
                $leadDigits = PartyPhoneDirectory::normalizeDigits((string) $lead->phone_number);
                if ($leadDigits !== null) {
                    $leadOwner = $this->phones->findOwner($leadDigits);
                    if ($leadOwner && $leadOwner['owner_type'] === PartyAlternatePhone::OWNER_CUSTOMER) {
                        return [
                            'owner_type' => PartyAlternatePhone::OWNER_CUSTOMER,
                            'owner_id' => (string) $leadOwner['owner_id'],
                        ];
                    }
                }

                return [
                    'owner_type' => PartyAlternatePhone::OWNER_CUSTOMER_LEAD,
                    'owner_id' => (string) $lead->id,
                ];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function primaryDigits(string $ownerType, string $ownerId): array
    {
        $digits = [];
        if ($ownerType === PartyAlternatePhone::OWNER_CUSTOMER) {
            $user = User::query()->find($ownerId);
            $normalized = PartyPhoneDirectory::normalizeDigits($user?->phone);
            if ($normalized) {
                $digits[] = $normalized;
            }
        } elseif ($ownerType === PartyAlternatePhone::OWNER_CUSTOMER_LEAD) {
            $lead = Lead::query()->withTrashed()->find($ownerId);
            $normalized = PartyPhoneDirectory::normalizeDigits($lead?->phone_number);
            if ($normalized) {
                $digits[] = $normalized;
            }
        }

        return array_values(array_unique($digits));
    }

    private function assertOwnerExists(string $ownerType, string $ownerId): void
    {
        if (! $this->isCustomerOwnerType($ownerType) || $ownerId === '') {
            throw new \InvalidArgumentException(translate('Customer_not_found') ?: 'Customer not found');
        }

        if ($ownerType === PartyAlternatePhone::OWNER_CUSTOMER) {
            if (! User::query()->whereKey($ownerId)->exists()) {
                throw new \InvalidArgumentException(translate('Customer_not_found') ?: 'Customer not found');
            }

            return;
        }

        if (! Lead::query()->withTrashed()->whereKey($ownerId)->exists()) {
            throw new \InvalidArgumentException(translate('Lead_not_found') ?: 'Lead not found');
        }
    }

    private function isCustomerOwnerType(string $ownerType): bool
    {
        return in_array($ownerType, [
            PartyAlternatePhone::OWNER_CUSTOMER,
            PartyAlternatePhone::OWNER_CUSTOMER_LEAD,
        ], true);
    }

    private function matchingLeadId(string $digits): ?int
    {
        if (! Schema::hasTable('leads')) {
            return null;
        }

        try {
            $query = DB::table('leads')
                ->where(function ($inner) use ($digits) {
                    $inner->where('phone_number', $digits)
                        ->orWhere('phone_number', '0'.$digits)
                        ->orWhere('phone_number', '91'.$digits)
                        ->orWhere('phone_number', '+91'.$digits)
                        ->orWhere('phone_number', 'like', '%'.$digits);
                })
                ->orderByDesc('id');
            if (Schema::hasColumn('leads', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            $id = $query->value('id');

            return $id ? (int) $id : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
