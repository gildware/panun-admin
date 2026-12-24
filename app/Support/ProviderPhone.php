<?php

namespace App\Support;

/**
 * Single source of truth for how provider phone numbers are stored and compared.
 *
 * Canonical storage format: "+91" followed by the 10-digit national number.
 * Comparison key: the last 10 digits, so "9103926948", "09103926948",
 * "919103926948" and "+91 91039 26948" all identify the same person.
 */
final class ProviderPhone
{
    public const COUNTRY_PREFIX = '+91';

    public static function digits(?string $phone): string
    {
        return preg_replace('/\D+/', '', trim((string) $phone)) ?? '';
    }

    /**
     * National 10-digit number, or null when the input cannot be one
     * (too short, or an unexpected country code / length).
     */
    public static function nationalNumber(?string $phone): ?string
    {
        $digits = self::digits($phone);

        // International "00" call prefix (e.g. 0091XXXXXXXXXX).
        if (strlen($digits) === 14 && str_starts_with($digits, '0091')) {
            return substr($digits, -10);
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, -10);
        }
        // Trunk prefix (09103926948).
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, -10);
        }
        if (strlen($digits) === 10) {
            return $digits;
        }

        return null;
    }

    /**
     * "+91XXXXXXXXXX", or null when the input is not a recognisable 10-digit number.
     */
    public static function canonical(?string $phone): ?string
    {
        $national = self::nationalNumber($phone);

        return $national === null ? null : self::COUNTRY_PREFIX . $national;
    }

    /**
     * Last 10 digits, used as the duplicate-detection key. Null when fewer than 10 digits.
     */
    public static function last10(?string $phone): ?string
    {
        $digits = self::digits($phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }

    /**
     * True for a real Indian mobile number (10 digits, starting 6-9), in any accepted notation.
     */
    public static function isValidMobile(?string $phone): bool
    {
        $national = self::nationalNumber($phone);

        return $national !== null && preg_match('/^[6-9]\d{9}$/', $national) === 1;
    }

    /**
     * True for an explicit foreign number: a leading "+", a non-Indian country code and 8-15 digits
     * in total (E.164 allows at most 15). "+91..." is never foreign, so a malformed Indian number
     * such as "+91919541851070" is not accepted through this path.
     */
    public static function isForeignNumber(?string $phone): bool
    {
        $phone = trim((string) $phone);
        if ($phone === '' || $phone[0] !== '+') {
            return false;
        }
        if (preg_match('/^\+[0-9\s\-\(\)]+$/', $phone) !== 1) {
            return false;
        }

        $digits = self::digits($phone);

        return strlen($digits) >= 8
            && strlen($digits) <= 15
            && ! str_starts_with($digits, '91')
            && $digits[0] !== '0';
    }

    /**
     * What a customer phone may be: a real Indian mobile in any accepted notation, or an
     * explicit foreign number written with "+" and its country code.
     */
    public static function isAcceptableCustomerPhone(?string $phone): bool
    {
        return self::isValidMobile($phone) || self::isForeignNumber($phone);
    }

    /**
     * True when the value is already stored in the canonical "+91XXXXXXXXXX" form.
     */
    public static function isCanonical(?string $phone): bool
    {
        return preg_match('/^\+91[6-9]\d{9}$/', (string) $phone) === 1;
    }
}
