<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Make the provider phone unique keys compare the LAST 10 DIGITS.
 *
 * Before: "9103926948" and "919103926948" produced different keys, so the same
 * person could be registered twice. After: both produce "9103926948" and collide.
 *
 * Column names are unchanged (`providers.contact_phone_digits`,
 * `users.provider_admin_phone_digits`) so existing readers keep working.
 * Aborts without touching the schema if last-10 duplicates already exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->assertNoLast10Duplicates();

        $this->rebuild(
            table: 'users',
            column: 'provider_admin_phone_digits',
            index: 'users_provider_admin_phone_digits_unique',
            digitsExpr: "NULLIF(RIGHT(REGEXP_REPLACE(`phone`, '[^0-9]', ''), 10), '')",
            condition: "`deleted_at` IS NULL AND `user_type` = 'provider-admin' AND `phone` IS NOT NULL AND `phone` <> ''"
        );

        $this->rebuild(
            table: 'providers',
            column: 'contact_phone_digits',
            index: 'providers_contact_phone_digits_unique',
            digitsExpr: "NULLIF(RIGHT(REGEXP_REPLACE(`contact_person_phone`, '[^0-9]', ''), 10), '')",
            condition: "`deleted_at` IS NULL AND `contact_person_phone` IS NOT NULL AND `contact_person_phone` <> ''"
        );
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->rebuild(
            table: 'users',
            column: 'provider_admin_phone_digits',
            index: 'users_provider_admin_phone_digits_unique',
            digitsExpr: "NULLIF(REGEXP_REPLACE(`phone`, '[^0-9]', ''), '')",
            condition: "`deleted_at` IS NULL AND `user_type` = 'provider-admin' AND `phone` IS NOT NULL AND `phone` <> ''"
        );

        $this->rebuild(
            table: 'providers',
            column: 'contact_phone_digits',
            index: 'providers_contact_phone_digits_unique',
            digitsExpr: "NULLIF(REGEXP_REPLACE(`contact_person_phone`, '[^0-9]', ''), '')",
            condition: "`deleted_at` IS NULL AND `contact_person_phone` IS NOT NULL AND `contact_person_phone` <> ''"
        );
    }

    private function rebuild(string $table, string $column, string $index, string $digitsExpr, string $condition): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        if (Schema::hasColumn($table, $column)) {
            DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$index}`, DROP COLUMN `{$column}`");
        }

        DB::statement("
            ALTER TABLE `{$table}`
            ADD COLUMN `{$column}` VARCHAR(32)
                GENERATED ALWAYS AS (IF({$condition}, {$digitsExpr}, NULL)) STORED,
            ADD UNIQUE KEY `{$index}` (`{$column}`)
        ");
    }

    private function assertNoLast10Duplicates(): void
    {
        $users = DB::select("
            SELECT RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), 10) AS k,
                   COUNT(*) AS c,
                   GROUP_CONCAT(id ORDER BY created_at SEPARATOR ',') AS ids
            FROM users
            WHERE deleted_at IS NULL
              AND user_type = 'provider-admin'
              AND phone IS NOT NULL
              AND phone <> ''
            GROUP BY k
            HAVING c > 1
        ");

        $providers = DB::select("
            SELECT RIGHT(REGEXP_REPLACE(contact_person_phone, '[^0-9]', ''), 10) AS k,
                   COUNT(*) AS c,
                   GROUP_CONCAT(id ORDER BY created_at SEPARATOR ',') AS ids
            FROM providers
            WHERE deleted_at IS NULL
              AND contact_person_phone IS NOT NULL
              AND contact_person_phone <> ''
            GROUP BY k
            HAVING c > 1
        ");

        $rows = array_merge($users, $providers);
        if ($rows !== []) {
            $sample = collect($rows)->map(fn ($r) => "{$r->k} => {$r->ids}")->implode('; ');
            throw new \RuntimeException(
                'Cannot switch provider phone unique keys to last-10 digits; duplicates exist: '.$sample
            );
        }
    }
};
