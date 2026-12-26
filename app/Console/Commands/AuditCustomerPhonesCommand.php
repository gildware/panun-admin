<?php

namespace App\Console\Commands;

use App\Support\ProviderPhone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Read-only health check for customer phone numbers. Changes no data.
 *
 * Reports, for active (not soft-deleted) customers:
 *  1. Indian numbers not stored as "+91" + 10 digits,
 *  2. numbers that are neither a valid Indian mobile nor an explicit foreign "+<country code>" number,
 *  3. different customers sharing the same number (last 10 digits for Indian numbers, all digits otherwise).
 */
class AuditCustomerPhonesCommand extends Command
{
    protected $signature = 'customers:audit-phones';

    protected $description = 'Report customer phones with wrong format or duplicates (read-only)';

    public function handle(): int
    {
        $issues = [];
        $byKey = [];
        $checked = 0;

        DB::table('users')
            ->whereIn('user_type', CUSTOMER_USER_TYPES)
            ->whereNull('deleted_at')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->orderBy('created_at')
            ->select(['id', 'first_name', 'last_name', 'phone'])
            ->chunk(500, function ($users) use (&$issues, &$byKey, &$checked) {
                foreach ($users as $u) {
                    $checked++;
                    $label = trim($u->first_name . ' ' . $u->last_name) ?: $u->id;
                    $phone = (string) $u->phone;

                    if (ProviderPhone::isValidMobile($phone)) {
                        if (! ProviderPhone::isCanonical($phone)) {
                            $issues[] = ['not +91 format', $label . ' (' . $u->id . ')', $phone];
                        }
                        $key = ProviderPhone::last10($phone);
                    } elseif (ProviderPhone::isForeignNumber($phone)) {
                        $key = ProviderPhone::digits($phone);
                    } else {
                        $issues[] = ['invalid number', $label . ' (' . $u->id . ')', $phone];
                        $key = null;
                    }

                    if ($key !== null) {
                        $byKey[$key][] = $label . ' (' . $u->id . ')';
                    }
                }
            });

        foreach ($byKey as $key => $names) {
            if (count($names) > 1) {
                $issues[] = ['duplicate', $key, implode(' | ', $names)];
            }
        }

        if ($issues === []) {
            $this->info("Customer phones OK: {$checked} active customers checked, no issues.");

            return self::SUCCESS;
        }

        $this->table(['Issue', 'Customer / key', 'Detail'], $issues);
        Log::warning('customers:audit-phones found ' . count($issues) . ' issue(s)', ['issues' => $issues]);

        return self::FAILURE;
    }
}
