<?php

namespace Modules\ProviderManagement\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\ProviderManagement\Entities\Provider;

class ProviderOtherPhoneService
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
    public function displayForProvider(string $providerId): array
    {
        if ($providerId === '' || ! Schema::hasTable('party_alternate_phones')) {
            return [];
        }

        $rows = $this->phones->alternatesForOwner(PartyAlternatePhone::OWNER_PROVIDER, $providerId);
        try {
            $rows->load(['linkedFromLead', 'createdByUser']);
        } catch (\Throwable) {
            // Keep the phone list even if lead/user lookup is unavailable.
        }

        $primary = $this->primaryDigits($providerId);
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

    public function add(string $providerId, string $phone): PartyAlternatePhone
    {
        $provider = Provider::query()->find($providerId);
        if (! $provider) {
            throw new \InvalidArgumentException(translate('Provider_or_account_not_found') ?: 'Provider or account not found');
        }

        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            throw new \InvalidArgumentException(translate('Invalid_phone_number') ?: 'Invalid phone number');
        }

        if (in_array($digits, $this->primaryDigits($providerId), true)) {
            throw new \InvalidArgumentException(
                translate('Other_phone_is_already_the_main_phone') ?: 'This number is already the main phone for this provider.'
            );
        }

        $already = PartyAlternatePhone::query()
            ->where('owner_type', PartyAlternatePhone::OWNER_PROVIDER)
            ->where('owner_id', $providerId)
            ->where('phone_digits', $digits)
            ->exists();
        if ($already) {
            throw new \InvalidArgumentException(
                translate('This_number_is_already_an_other_phone') ?: 'This number is already saved as another phone for this provider.'
            );
        }

        return $this->phones->addAlternate(
            PartyAlternatePhone::OWNER_PROVIDER,
            $providerId,
            $phone,
            $this->matchingLeadId($digits),
            Auth::id() ? (string) Auth::id() : null
        );
    }

    public function ensureSaved(string $providerId, string $phone): void
    {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            throw new \InvalidArgumentException(translate('Invalid_phone_number') ?: 'Invalid phone number');
        }

        if (in_array($digits, $this->primaryDigits($providerId), true)) {
            return;
        }

        $already = PartyAlternatePhone::query()
            ->where('owner_type', PartyAlternatePhone::OWNER_PROVIDER)
            ->where('owner_id', $providerId)
            ->where('phone_digits', $digits)
            ->exists();
        if ($already) {
            return;
        }

        $this->add($providerId, $phone);
    }

    public function remove(string $providerId, string $phone): void
    {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            throw new \InvalidArgumentException(translate('Invalid_phone_number') ?: 'Invalid phone number');
        }

        $row = PartyAlternatePhone::query()
            ->where('phone_digits', $digits)
            ->first();
        if (! $row
            || $row->owner_type !== PartyAlternatePhone::OWNER_PROVIDER
            || (string) $row->owner_id !== $providerId
        ) {
            throw new \InvalidArgumentException(
                translate('Other_phone_not_found') ?: 'This other phone was not found on this provider.'
            );
        }

        $row->delete();
    }

    /**
     * @return list<string>
     */
    public function providerIdsMatchingSearch(string $search): array
    {
        $digits = PartyPhoneDirectory::normalizeDigits($search);
        if ($digits === null || ! Schema::hasTable('party_alternate_phones')) {
            return [];
        }

        return PartyAlternatePhone::query()
            ->where('owner_type', PartyAlternatePhone::OWNER_PROVIDER)
            ->where('phone_digits', 'like', '%'.$digits.'%')
            ->pluck('owner_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function primaryDigits(string $providerId): array
    {
        $provider = Provider::query()->with('owner')->find($providerId);
        $digits = [];
        foreach ([
            $provider?->company_phone,
            $provider?->contact_person_phone,
            $provider?->owner?->phone,
        ] as $raw) {
            $normalized = PartyPhoneDirectory::normalizeDigits($raw);
            if ($normalized) {
                $digits[] = $normalized;
            }
        }

        return array_values(array_unique($digits));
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
