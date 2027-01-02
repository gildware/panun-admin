<?php

namespace Modules\LeadManagement\Support;

use App\Support\ProviderPhone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\UserManagement\Entities\User;

/**
 * Booking from a foreign lead needs a separate Indian mobile.
 * The foreign number stays on the lead; the Indian number is the customer phone.
 */
final class LeadBookingPhone
{
    public static function needsIndianNumber(Lead $lead): bool
    {
        return self::isForeignLeadPhone($lead->phone_number) && self::indianNumber($lead) === null;
    }

    public static function isForeignLeadPhone(?string $phone): bool
    {
        $phone = trim((string) $phone);

        return $phone !== '' && ! ProviderPhone::isValidMobile($phone);
    }

    public static function indianNumber(Lead $lead): ?string
    {
        if (ProviderPhone::isValidMobile($lead->phone_number)) {
            return ProviderPhone::nationalNumber($lead->phone_number);
        }

        $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
        $saved = is_array($history?->data) ? ($history->data['indian_booking_phone'] ?? '') : '';
        if (ProviderPhone::isValidMobile($saved)) {
            return ProviderPhone::nationalNumber($saved);
        }

        if (! Schema::hasTable('party_alternate_phones')) {
            return null;
        }

        $leadLast10 = PartyPhoneDirectory::normalizeDigits($lead->phone_number);
        $alternates = PartyAlternatePhone::query()
            ->where('owner_type', PartyAlternatePhone::OWNER_CUSTOMER_LEAD)
            ->where('owner_id', (string) $lead->id)
            ->pluck('phone_digits');

        foreach ($alternates as $digits) {
            $digits = (string) $digits;
            if ($leadLast10 !== null && $digits === $leadLast10) {
                continue;
            }
            if (ProviderPhone::isValidMobile($digits)) {
                return ProviderPhone::nationalNumber($digits);
            }
        }

        return null;
    }

    public static function customerPhone(Lead $lead): string
    {
        return self::indianNumber($lead) ?? trim((string) $lead->phone_number);
    }

    public static function saveIndianNumber(Lead $lead, string $phone): string
    {
        if (! self::isForeignLeadPhone($lead->phone_number)) {
            throw new InvalidArgumentException('This lead already has an Indian mobile number.');
        }
        if (! ProviderPhone::isValidMobile($phone)) {
            throw new InvalidArgumentException('Enter a valid 10-digit Indian mobile number.');
        }

        $national = (string) ProviderPhone::nationalNumber($phone);
        $leadLast10 = PartyPhoneDirectory::normalizeDigits($lead->phone_number);
        if ($leadLast10 !== null && $national === $leadLast10) {
            throw new InvalidArgumentException('Enter a different Indian mobile number. This lead already uses a foreign number.');
        }

        $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
        $data = is_array($history?->data) ? $history->data : [];
        $data['indian_booking_phone'] = $national;
        if ($history) {
            $history->update(['data' => $data]);
        } else {
            LeadTypeHistory::query()->create([
                'lead_id' => $lead->id,
                'type' => Lead::TYPE_CUSTOMER,
                'data' => $data,
                'created_by' => Auth::id(),
            ]);
        }

        self::rememberAlternate($lead, $national);

        return $national;
    }

    private static function rememberAlternate(Lead $lead, string $national): void
    {
        if (! Schema::hasTable('party_alternate_phones')) {
            return;
        }

        $directory = app(PartyPhoneDirectory::class);
        $existing = $directory->findOwner($national);
        if ($existing) {
            $sameLead = $existing['owner_type'] === PartyAlternatePhone::OWNER_CUSTOMER_LEAD
                && (string) $existing['owner_id'] === (string) $lead->id;
            $isCustomer = $existing['owner_type'] === PartyAlternatePhone::OWNER_CUSTOMER;
            if ($sameLead || $isCustomer) {
                return;
            }

            $who = match ($existing['owner_type']) {
                PartyAlternatePhone::OWNER_PROVIDER_LEAD => 'Provider lead',
                PartyAlternatePhone::OWNER_CUSTOMER_LEAD => 'Customer lead',
                default => 'Provider',
            };
            throw new InvalidArgumentException('This number already belongs to '.$who.' '.$existing['label']);
        }

        try {
            $directory->addAlternate(
                PartyAlternatePhone::OWNER_CUSTOMER_LEAD,
                (string) $lead->id,
                $national,
                (int) $lead->id,
                Auth::id() ? (string) Auth::id() : null
            );
        } catch (InvalidArgumentException $e) {
            $customer = User::findByContactPhoneScoped($national, CUSTOMER_USER_TYPES);
            if ($customer) {
                return;
            }
            throw $e;
        }
    }
}
