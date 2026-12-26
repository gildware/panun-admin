<?php

namespace App\Console\Commands;

use App\Support\ProviderPhone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Read-only health check for provider phone numbers. Changes no data.
 *
 * Reports, for active (not soft-deleted) records:
 *  1. phones not stored as "+91" + 10 digits,
 *  2. different providers sharing the same last 10 digits,
 *  3. a provider whose contact phone differs from its login (owner) phone.
 */
class AuditProviderPhonesCommand extends Command
{
    protected $signature = 'providers:audit-phones';

    protected $description = 'Report provider phones with wrong format, last-10 duplicates, or contact/login mismatch (read-only)';

    public function handle(): int
    {
        $providers = DB::table('providers')
            ->whereNull('deleted_at')
            ->get(['id', 'user_id', 'company_name', 'contact_person_name', 'contact_person_phone', 'company_phone']);

        $owners = DB::table('users')
            ->whereNull('deleted_at')
            ->where('user_type', PROVIDER_USER_TYPES[0])
            ->get(['id', 'phone'])
            ->keyBy('id');

        $issues = [];
        $byKey = [];

        foreach ($providers as $p) {
            $name = trim((string) ($p->company_name ?: $p->contact_person_name)) ?: $p->id;

            foreach (['contact_person_phone' => $p->contact_person_phone, 'company_phone' => $p->company_phone] as $col => $value) {
                if ($value !== null && $value !== '' && ! ProviderPhone::isCanonical($value)) {
                    $issues[] = ['wrong format', $name, "{$col}={$value}"];
                }
            }

            $key = ProviderPhone::last10($p->contact_person_phone);
            if ($key !== null) {
                $byKey[$key][] = $name . ' (' . $p->id . ')';
            }

            $ownerPhone = $owners->get($p->user_id)->phone ?? null;
            if ($ownerPhone !== null && $ownerPhone !== '') {
                if (! ProviderPhone::isCanonical($ownerPhone)) {
                    $issues[] = ['wrong format', $name, "login phone={$ownerPhone}"];
                }
                if (ProviderPhone::last10($ownerPhone) !== $key) {
                    $issues[] = ['contact/login mismatch', $name, "contact={$p->contact_person_phone} login={$ownerPhone}"];
                }
            }
        }

        foreach ($byKey as $key => $names) {
            if (count($names) > 1) {
                $issues[] = ['duplicate', $key, implode(' | ', $names)];
            }
        }

        if ($issues === []) {
            $this->info('Provider phones OK: ' . $providers->count() . ' active providers checked, no issues.');

            return self::SUCCESS;
        }

        $this->table(['Issue', 'Provider / key', 'Detail'], $issues);
        Log::warning('providers:audit-phones found ' . count($issues) . ' issue(s)', ['issues' => $issues]);

        return self::FAILURE;
    }
}
