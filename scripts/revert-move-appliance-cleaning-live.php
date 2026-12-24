<?php

/**
 * Revert scripts/move-appliance-cleaning-to-home-appliances-live.php using its backup JSON.
 * Restores category/sub-category/sort_order on the moved services (and their carts, bids, recent
 * views, provider expertise), provider subscriptions, and the renamed sub-category's name/description.
 *
 *   BACKUP_FILE=scripts/backups/move-appliance-cleaning-YYYYMMDD-HHMMSS.json LIVE_DB_PASSWORD='...' \
 *     php artisan tinker scripts/revert-move-appliance-cleaning-live.php
 *
 * Optional: IMPORT_CONNECTION=mysql   use the default DB instead of live.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$backupFile = env('BACKUP_FILE', '');
if ($backupFile === '' || ! is_file($backupFile)) {
    throw new RuntimeException('Set BACKUP_FILE to a valid backup JSON from move-appliance-cleaning-to-home-appliances-live.php');
}

$backup = json_decode((string) file_get_contents($backupFile), true, 512, JSON_THROW_ON_ERROR);

$liveConnection = env('IMPORT_CONNECTION', 'live_move_appliance_cleaning_revert');
if ($liveConnection !== (string) config('database.default')) {
    config(['database.connections.'.$liveConnection => [
        'driver' => 'mysql',
        'host' => env('IMPORT_DB_HOST', env('TARGET_DB_HOST', '82.25.121.201')),
        'port' => env('IMPORT_DB_PORT', env('TARGET_DB_PORT', '3306')),
        'database' => env('IMPORT_DB_DATABASE', env('TARGET_DB_DATABASE', 'u397782854_live_pk_dec')),
        'username' => env('IMPORT_DB_USERNAME', env('TARGET_DB_USERNAME', 'u397782854_live_pk_usr')),
        'password' => env('LIVE_DB_PASSWORD', env('IMPORT_DB_PASSWORD', env('TARGET_DB_PASSWORD', env('DB_PASSWORD', '')))),
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '',
        'strict' => true,
    ]]);

    if ((string) config('database.connections.'.$liveConnection.'.password') === '') {
        throw new RuntimeException('Set LIVE_DB_PASSWORD for the live database.');
    }
}

$db = DB::connection($liveConnection);
$db->getPdo();

if (($backup['database'] ?? null) !== $db->getDatabaseName()) {
    throw new RuntimeException('Backup was taken on database '.($backup['database'] ?? '?').', connected to '.$db->getDatabaseName().'. Aborting.');
}

$db->transaction(function () use ($db, $backup, $liveConnection) {
    foreach ($backup['services'] as $row) {
        $db->table('services')->where('id', $row['id'])->update([
            'category_id' => $row['category_id'],
            'sub_category_id' => $row['sub_category_id'],
            'sort_order' => $row['sort_order'],
            'updated_at' => now(),
        ]);
        echo "RESTORED service {$row['slug']}\n";
    }

    foreach (['carts', 'posts', 'recent_views', 'provider_expertise'] as $table) {
        if (! Schema::connection($liveConnection)->hasTable($table)) {
            continue;
        }
        foreach ($backup[$table] ?? [] as $row) {
            $db->table($table)->where('id', $row['id'])->update([
                'category_id' => $row['category_id'],
                'sub_category_id' => $row['sub_category_id'],
            ]);
        }
        echo 'RESTORED '.count($backup[$table] ?? [])." rows in {$table}\n";
    }

    foreach ($backup['subscribed_services_updated'] ?? [] as $row) {
        $db->table('subscribed_services')->where('id', $row['id'])->update(['is_subscribed' => $row['is_subscribed'], 'updated_at' => now()]);
    }
    if (($backup['subscribed_services_inserted'] ?? []) !== []) {
        $db->table('subscribed_services')->whereIn('id', $backup['subscribed_services_inserted'])->delete();
    }
    echo 'RESTORED '.count($backup['subscribed_services_updated'] ?? []).' provider subscriptions, removed '
        .count($backup['subscribed_services_inserted'] ?? [])." inserted\n";

    $old = $backup['old_sub_category'];
    $db->table('categories')->where('id', $old['id'])->update([
        'name' => $old['name'],
        'description' => $old['description'] ?? null,
        'updated_at' => now(),
    ]);
    foreach ($backup['old_translations'] ?? [] as $t) {
        $db->table('translations')->where('id', $t['id'])->update(['value' => $t['value']]);
    }
    echo "RESTORED sub-category '{$old['name']}'\n";
});

echo "\nRevert complete. Clear the app cache and verify in the admin panel.\n";
