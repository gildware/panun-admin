<?php

/**
 * Rollback for seed-new-services-live.php: DEACTIVATES (is_active = 0) the services and
 * categories recorded in a backup file. Nothing is hard-deleted.
 *
 *   NEWSVC_BACKUP=scripts/backups/new-services-YYYYmmdd-HHMMSS.json \
 *   LIVE_DB_PASSWORD='...' php artisan tinker scripts/revert-new-services-live.php
 *
 * Only rows with created=true (created by that run) are deactivated for categories;
 * services are deactivated whether created or refreshed, because they are the 4 new slugs.
 */

use Illuminate\Support\Facades\DB;
use Modules\CategoryManagement\Entities\Category;
use Modules\ServiceManagement\Entities\Service;

$path = base_path((string) env('NEWSVC_BACKUP', ''));
if (! is_file($path)) {
    throw new RuntimeException('Set NEWSVC_BACKUP to a scripts/backups/new-services-*.json file.');
}
$backup = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

$conn = 'live_new_services_revert';
config(['database.connections.'.$conn => [
    'driver' => 'mysql',
    'host' => env('IMPORT_DB_HOST', env('TARGET_DB_HOST', '82.25.121.201')),
    'port' => env('IMPORT_DB_PORT', env('TARGET_DB_PORT', '3306')),
    'database' => env('IMPORT_DB_DATABASE', env('TARGET_DB_DATABASE', 'u397782854_live_pk_dec')),
    'username' => env('IMPORT_DB_USERNAME', env('TARGET_DB_USERNAME', 'u397782854_live_pk_usr')),
    'password' => env('LIVE_DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'prefix' => '',
    'strict' => true,
]]);
if ((string) config('database.connections.'.$conn.'.password') === '') {
    throw new RuntimeException('Set LIVE_DB_PASSWORD.');
}
DB::connection($conn)->getPdo();

foreach ($backup['services'] ?? [] as $row) {
    $n = Service::on($conn)->withoutGlobalScopes()->where('id', $row['id'])->update(['is_active' => 0]);
    echo "Deactivated service {$row['slug']}: {$n}\n";
}
foreach ($backup['categories'] ?? [] as $row) {
    if (! ($row['created'] ?? false)) {
        continue;
    }
    $n = Category::on($conn)->withoutGlobalScopes()->where('id', $row['id'])->update(['is_active' => 0]);
    echo "Deactivated category {$row['slug']}: {$n}\n";
}

DB::purge($conn);
echo "Revert complete.\n";
