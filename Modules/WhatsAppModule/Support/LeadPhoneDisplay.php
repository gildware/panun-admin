<?php

namespace Modules\WhatsAppModule\Support;

use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\WhatsAppModule\Entities\WhatsAppConversation;
use Modules\WhatsAppModule\Entities\WhatsAppUser;

/**
 * Lead phone labels: recover the full WhatsApp number when the lead still
 * stores last-10 digits, then format with a country flag.
 */
final class LeadPhoneDisplay
{
    /** @var array<string, string> last-10 => full digits */
    private static array $fullByLast10 = [];

    /** @var array<string, true> */
    private static array $lookedUp = [];

    public static function resetCache(): void
    {
        self::$fullByLast10 = [];
        self::$lookedUp = [];
    }

    /**
     * @param  iterable<int, mixed>  $phones
     */
    public static function warmup(iterable $phones): void
    {
        $needed = [];
        foreach ($phones as $phone) {
            $last10 = self::lookupKey($phone);
            if ($last10 !== null && ! isset(self::$lookedUp[$last10])) {
                $needed[$last10] = true;
            }
        }

        if ($needed !== []) {
            self::lookupLast10s(array_map('strval', array_keys($needed)));
        }
    }

    public static function resolve(?string $stored): string
    {
        $raw = trim((string) $stored);
        if ($raw === '' || WhatsAppPhoneDisplay::isSocialId($raw)) {
            return $raw;
        }

        $digits = WhatsAppPhoneDisplay::digits($raw);
        if ($digits === '') {
            return $raw;
        }

        if (strlen($digits) > 10) {
            return $digits;
        }

        $last10 = self::lookupKey($raw);
        if ($last10 === null) {
            return $digits;
        }

        if (! isset(self::$lookedUp[$last10])) {
            self::lookupLast10s([$last10]);
        }

        return self::$fullByLast10[$last10] ?? $digits;
    }

    public static function format(?string $stored): string
    {
        $resolved = self::resolve($stored);

        return $resolved === '' ? '—' : WhatsAppPhoneDisplay::format($resolved);
    }

    public static function html(?string $stored): string
    {
        $resolved = self::resolve($stored);
        if ($resolved === '') {
            return '—';
        }

        return WhatsAppPhoneDisplay::html($resolved);
    }

    public static function telHref(?string $stored): string
    {
        $resolved = self::resolve($stored);
        $digits = WhatsAppPhoneDisplay::digits($resolved);
        if ($digits === '') {
            return '';
        }

        if (WhatsAppPhoneDisplay::isIndian($digits)) {
            return (string) WhatsAppPhoneDisplay::indianNational($digits);
        }

        if (strlen($digits) <= 10) {
            return $digits;
        }

        return '+'.$digits;
    }

    public static function copyValue(?string $stored): string
    {
        return self::telHref($stored);
    }

    /**
     * Persist the full international WhatsApp number on leads that still store last-10.
     */
    public static function restoreStoredInternationalPhones(): int
    {
        $updated = 0;

        Lead::query()
            ->withTrashed()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($leads) use (&$updated) {
                self::warmup($leads->pluck('phone_number'));
                foreach ($leads as $lead) {
                    $stored = trim((string) $lead->phone_number);
                    $resolved = self::resolve($stored);
                    $resolvedDigits = WhatsAppPhoneDisplay::digits($resolved);
                    $storedDigits = WhatsAppPhoneDisplay::digits($stored);
                    if (
                        $resolvedDigits === ''
                        || strlen($resolvedDigits) <= 10
                        || WhatsAppPhoneDisplay::isIndian($resolvedDigits)
                        || $resolvedDigits === $storedDigits
                    ) {
                        continue;
                    }

                    $lead->phone_number = $resolvedDigits;
                    $lead->save();
                    $updated++;
                }
            });

        return $updated;
    }

    private static function lookupKey(mixed $phone): ?string
    {
        $raw = trim((string) $phone);
        if ($raw === '' || WhatsAppPhoneDisplay::isSocialId($raw)) {
            return null;
        }

        $digits = WhatsAppPhoneDisplay::digits($raw);
        if (strlen($digits) !== 10) {
            return null;
        }

        return $digits;
    }

    /**
     * @param  list<string>  $last10s
     */
    private static function lookupLast10s(array $last10s): void
    {
        $last10s = array_values(array_unique(array_map('strval', $last10s)));
        foreach ($last10s as $last10) {
            self::$lookedUp[$last10] = true;
        }

        $candidates = [];
        foreach (self::whatsappPhonesEndingWith($last10s) as $phone) {
            $digits = WhatsAppPhoneDisplay::digits($phone);
            if (strlen($digits) <= 10) {
                continue;
            }
            $last10 = substr($digits, -10);
            if (! in_array($last10, $last10s, true)) {
                continue;
            }
            $candidates[$last10][$digits] = true;
        }

        foreach ($candidates as $last10 => $fullNumbers) {
            if (count($fullNumbers) === 1) {
                self::$fullByLast10[$last10] = (string) array_key_first($fullNumbers);
            }
        }
    }

    /**
     * @param  list<string>  $last10s
     * @return list<string>
     */
    private static function whatsappPhonesEndingWith(array $last10s): array
    {
        if ($last10s === []) {
            return [];
        }

        $phones = [];
        try {
            if (Schema::hasTable((new WhatsAppUser)->getTable())) {
                $phones = array_merge($phones, self::phonesFromQuery(
                    WhatsAppUser::query()->where(function ($query) use ($last10s) {
                        foreach ($last10s as $last10) {
                            $query->orWhere('phone', 'like', '%'.$last10);
                        }
                    }),
                    'phone'
                ));
            }

            $conversationTable = (new WhatsAppConversation)->getTable();
            if (Schema::hasTable($conversationTable)) {
                $phones = array_merge($phones, self::phonesFromQuery(
                    WhatsAppConversation::query()->where(function ($query) use ($last10s) {
                        foreach ($last10s as $last10) {
                            $query->orWhere('phone', 'like', '%'.$last10);
                        }
                    }),
                    'phone'
                ));
            }
        } catch (\Throwable) {
            return $phones;
        }

        return $phones;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @return list<string>
     */
    private static function phonesFromQuery($query, string $column): array
    {
        return $query->pluck($column)
            ->map(fn ($phone) => trim((string) $phone))
            ->filter()
            ->values()
            ->all();
    }
}
