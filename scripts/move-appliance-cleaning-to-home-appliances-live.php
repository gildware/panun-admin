<?php

/**
 * Move appliance-cleaning services from Cleaning -> Home Appliances (each under its own appliance).
 *
 *   chimney-cleaning         -> Home Appliances / Small Appliances  (slug induction-heaters)
 *   fan-cleaning             -> Home Appliances / Small Appliances  (slug induction-heaters)
 *   oven-microwave-cleaning  -> Home Appliances / Small Appliances  (slug induction-heaters)
 *   fridge-cleaning          -> Home Appliances / Refrigerators     (slug refrigerators)
 *
 * Water Tank Cleaning stays in Cleaning. The leftover sub-category
 * "Appliance & Utility Cleaning" is renamed "Utility Cleaning" (slug is kept).
 *
 * Safe by design:
 *   - DRY RUN is the default. Nothing is written unless MOVE_DRY_RUN=0.
 *   - Service IDs never change, so price, variants, reviews and booking history stay intact.
 *   - Bookings / booking details are NOT touched (history keeps the old category).
 *   - Providers subscribed to the old sub-category but not to a target sub-category are
 *     subscribed to it, so they can still take these jobs (MOVE_SUBSCRIBE_OLD_PROVIDERS=0 to skip).
 *   - Everything runs in one transaction; a JSON backup of every changed row is written first.
 *   - Idempotent: services already in the target sub-category are skipped.
 *
 * Usage (dry run, then apply):
 *   LIVE_DB_PASSWORD='...' php artisan tinker scripts/move-appliance-cleaning-to-home-appliances-live.php
 *   MOVE_DRY_RUN=0 LIVE_DB_PASSWORD='...' php artisan tinker scripts/move-appliance-cleaning-to-home-appliances-live.php
 *
 * Optional: IMPORT_CONNECTION=mysql   use the default DB (e.g. a local/staging copy) instead of live.
 *
 * Revert:
 *   BACKUP_FILE=scripts/backups/move-appliance-cleaning-YYYYMMDD-HHMMSS.json LIVE_DB_PASSWORD='...' \
 *     php artisan tinker scripts/revert-move-appliance-cleaning-live.php
 *
 * Run this BEFORE re-running seed-cleaning-live.php, otherwise that seed will deactivate the
 * four services (they are no longer in the cleaning catalog).
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$dryRun = filter_var(env('MOVE_DRY_RUN', true), FILTER_VALIDATE_BOOLEAN);
$subscribeOldProviders = filter_var(env('MOVE_SUBSCRIBE_OLD_PROVIDERS', true), FILTER_VALIDATE_BOOLEAN);
$liveConnection = env('IMPORT_CONNECTION', 'live_move_appliance_cleaning');

$moves = [
    'chimney-cleaning' => 'induction-heaters',
    'fan-cleaning' => 'induction-heaters',
    'oven-microwave-cleaning' => 'induction-heaters',
    'fridge-cleaning' => 'refrigerators',
];
$oldSubSlug = 'appliance-utility-cleaning';
$newSubName = 'Utility Cleaning';
$newSubDescription = 'Water tank cleaning by trained professionals. Appliance cleaning (fan, fridge, oven, chimney) now lives under Home Appliances.';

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

echo $dryRun ? "=== DRY RUN (no changes will be written) ===\n" : "=== APPLYING CHANGES ===\n";
echo 'Database: '.$db->getDatabaseName()."\n\n";

// ---------------------------------------------------------------------------------------------
// 1. Resolve and validate categories
// ---------------------------------------------------------------------------------------------
$haMain = $db->table('categories')->where('slug', 'home-appliance')->where('position', 1)->first();
if (! $haMain) {
    throw new RuntimeException('Home Appliances main category (slug home-appliance) not found.');
}

$targetSubs = [];
foreach (array_unique(array_values($moves)) as $subSlug) {
    $sub = $db->table('categories')->where('parent_id', $haMain->id)->where('slug', $subSlug)->first();
    if (! $sub) {
        throw new RuntimeException("Home Appliances sub-category '{$subSlug}' not found.");
    }
    if ((int) $sub->is_active !== 1) {
        echo "WARN: target sub-category '{$sub->name}' ({$subSlug}) is inactive.\n";
    }
    $targetSubs[$subSlug] = $sub;
    echo "Target sub-category: {$sub->name} ({$subSlug}) id={$sub->id}\n";
}

$oldSub = $db->table('categories')->where('slug', $oldSubSlug)->first();
if (! $oldSub) {
    throw new RuntimeException("Sub-category '{$oldSubSlug}' not found.");
}
echo "Old sub-category:    {$oldSub->name} ({$oldSubSlug}) id={$oldSub->id}\n\n";

// ---------------------------------------------------------------------------------------------
// 2. Resolve services to move
// ---------------------------------------------------------------------------------------------
$plan = [];
foreach ($moves as $serviceSlug => $subSlug) {
    $service = $db->table('services')->where('slug', $serviceSlug)->first();
    if (! $service) {
        echo "SKIP {$serviceSlug}: service not found on this database.\n";
        continue;
    }
    $target = $targetSubs[$subSlug];
    if ($service->sub_category_id === $target->id && $service->category_id === $haMain->id) {
        echo "SKIP {$serviceSlug}: already in {$target->name}.\n";
        continue;
    }
    if ($service->sub_category_id !== $oldSub->id) {
        throw new RuntimeException("{$serviceSlug} is not in '{$oldSubSlug}' (found sub_category_id={$service->sub_category_id}). Review manually.");
    }
    $plan[$serviceSlug] = ['service' => $service, 'target' => $target];
}

$waterTank = $db->table('services')->where('slug', 'water-tank-cleaning')->first();
echo $waterTank
    ? "KEEP water-tank-cleaning in Cleaning (sub_category_id={$waterTank->sub_category_id}).\n"
    : "NOTE water-tank-cleaning not found.\n";

if ($plan === []) {
    echo "\nNothing to move (the sub-category rename is still applied when not in dry run).\n";
}

$serviceIds = array_map(static fn ($row) => $row['service']->id, $plan);

// ---------------------------------------------------------------------------------------------
// 3. Impact report (always printed)
// ---------------------------------------------------------------------------------------------
echo "\n=== Impact report ===\n";
foreach ($plan as $slug => $row) {
    echo sprintf(
        "MOVE %-26s %s -> %s / %s (active=%d)\n",
        $slug,
        'Cleaning / '.$oldSub->name,
        'Home Appliances',
        $row['target']->name,
        (int) $row['service']->is_active
    );
}

$counts = [];
if ($serviceIds !== []) {
    $counts = [
        'services (updated)' => count($serviceIds),
        'carts (updated)' => $db->table('carts')->whereIn('service_id', $serviceIds)->count(),
        'posts / bids not yet booked (updated)' => $db->table('posts')->whereIn('service_id', $serviceIds)->whereNull('booking_id')->where('is_booked', 0)->count(),
        'recent_views (updated)' => $db->table('recent_views')->whereIn('service_id', $serviceIds)->count(),
        'provider_expertise, service scope (updated)' => Schema::connection($liveConnection)->hasTable('provider_expertise')
            ? $db->table('provider_expertise')->whereIn('service_id', $serviceIds)->count() : 0,
        'booking_details (NOT touched, history)' => Schema::connection($liveConnection)->hasTable('booking_details')
            ? $db->table('booking_details')->whereIn('service_id', $serviceIds)->count() : 0,
        'posts already booked (NOT touched, history)' => $db->table('posts')->whereIn('service_id', $serviceIds)->where(function ($q) {
            $q->whereNotNull('booking_id')->orWhere('is_booked', 1);
        })->count(),
    ];
    foreach ($counts as $label => $n) {
        echo sprintf("  %-48s %d\n", $label, $n);
    }
}

// Provider visibility (subscriptions are per sub-category and are NOT changed)
echo "\nProvider visibility:\n";
$subscribed = static function (string $subId) use ($db) {
    return $db->table('subscribed_services')->where('sub_category_id', $subId)->where('is_subscribed', 1)->pluck('provider_id')->unique()->values();
};
$oldProviders = $subscribed($oldSub->id);
$toSubscribe = [];
foreach ($targetSubs as $subSlug => $sub) {
    $targetProviders = $subscribed($sub->id);
    $missing = $oldProviders->diff($targetProviders)->values();
    if ($subscribeOldProviders && $missing->isNotEmpty()) {
        $toSubscribe[$sub->id] = $missing->all();
    }
    echo sprintf(
        "  %-18s %d providers already subscribed; %d old-sub providers not subscribed here%s\n",
        $sub->name.':',
        $targetProviders->count(),
        $missing->count(),
        $subscribeOldProviders ? ' (will be subscribed)' : ' (will lose these services)'
    );
}
echo "  Utility Cleaning (old sub): {$oldProviders->count()} subscribed providers keep Water Tank Cleaning.\n";

// Zones
$zonesOf = static fn (string $categoryId) => $db->table('category_zone')->where('category_id', $categoryId)->pluck('zone_id')->all();
$cleaningMain = $db->table('categories')->where('id', $oldSub->parent_id)->first();
$cleaningZones = $cleaningMain ? $zonesOf($cleaningMain->id) : [];
$haZones = $zonesOf($haMain->id);
$missingZones = array_diff($cleaningZones, $haZones);
echo "\nZones: Cleaning main in ".count($cleaningZones).', Home Appliances main in '.count($haZones).".\n";
if ($missingZones !== []) {
    echo 'WARN: Home Appliances is NOT enabled in '.count($missingZones)." zone(s) where Cleaning is: ".implode(', ', $missingZones)."\n";
}
foreach ($targetSubs as $subSlug => $sub) {
    $subZones = $zonesOf($sub->id);
    $miss = array_diff($cleaningZones, $subZones);
    if ($miss !== [] && $subZones !== []) {
        echo "WARN: sub-category {$sub->name} is not enabled in ".count($miss)." zone(s) where Cleaning is.\n";
    }
}

echo "\nRename: '{$oldSub->name}' -> '{$newSubName}' (slug {$oldSubSlug} unchanged)\n";

if ($dryRun) {
    echo "\nDRY RUN complete. Re-run with MOVE_DRY_RUN=0 to apply.\n";
    exit(0);
}

// ---------------------------------------------------------------------------------------------
// 4. Backup (before any write)
// ---------------------------------------------------------------------------------------------
$backup = [
    'created_at' => now()->toDateTimeString(),
    'database' => $db->getDatabaseName(),
    'old_sub_category' => (array) $oldSub,
    'old_translations' => $db->table('translations')
        ->where('translationable_type', 'Modules\\CategoryManagement\\Entities\\Category')
        ->where('translationable_id', $oldSub->id)->get()->map(fn ($r) => (array) $r)->all(),
    'services' => [],
    'carts' => [],
    'posts' => [],
    'recent_views' => [],
    'provider_expertise' => [],
    'subscribed_services_updated' => [],
    'subscribed_services_inserted' => [],
];

if ($serviceIds !== []) {
    $backup['services'] = $db->table('services')->whereIn('id', $serviceIds)->get(['id', 'slug', 'category_id', 'sub_category_id', 'sort_order'])->map(fn ($r) => (array) $r)->all();
    $backup['carts'] = $db->table('carts')->whereIn('service_id', $serviceIds)->get(['id', 'service_id', 'category_id', 'sub_category_id'])->map(fn ($r) => (array) $r)->all();
    $backup['posts'] = $db->table('posts')->whereIn('service_id', $serviceIds)->whereNull('booking_id')->where('is_booked', 0)->get(['id', 'service_id', 'category_id', 'sub_category_id'])->map(fn ($r) => (array) $r)->all();
    $backup['recent_views'] = $db->table('recent_views')->whereIn('service_id', $serviceIds)->get(['id', 'service_id', 'category_id', 'sub_category_id'])->map(fn ($r) => (array) $r)->all();
    if (Schema::connection($liveConnection)->hasTable('provider_expertise')) {
        $backup['provider_expertise'] = $db->table('provider_expertise')->whereIn('service_id', $serviceIds)->get(['id', 'service_id', 'category_id', 'sub_category_id'])->map(fn ($r) => (array) $r)->all();
    }
}

foreach ($toSubscribe as $subId => $providerIds) {
    $backup['subscribed_services_updated'] = array_merge(
        $backup['subscribed_services_updated'],
        $db->table('subscribed_services')->where('sub_category_id', $subId)->whereIn('provider_id', $providerIds)
            ->get(['id', 'provider_id', 'sub_category_id', 'is_subscribed'])->map(fn ($r) => (array) $r)->all()
    );
}

$backupDir = base_path('scripts/backups');
if (! is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}
$backupFile = $backupDir.'/move-appliance-cleaning-'.now()->format('Ymd-His').'.json';
file_put_contents($backupFile, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
echo "\nBackup written: {$backupFile}\n";

// ---------------------------------------------------------------------------------------------
// 5. Apply in one transaction
// ---------------------------------------------------------------------------------------------
$db->transaction(function () use ($db, $plan, $haMain, $oldSub, $newSubName, $newSubDescription, $liveConnection, $toSubscribe, &$backup) {
    $nextSort = [];

    foreach ($toSubscribe as $subId => $providerIds) {
        foreach ($providerIds as $providerId) {
            $existing = $db->table('subscribed_services')->where('provider_id', $providerId)->where('sub_category_id', $subId)->first();
            if ($existing) {
                $db->table('subscribed_services')->where('id', $existing->id)->update(['is_subscribed' => 1, 'updated_at' => now()]);
            } else {
                $id = (string) \Illuminate\Support\Str::uuid();
                $db->table('subscribed_services')->insert([
                    'id' => $id,
                    'provider_id' => $providerId,
                    'category_id' => $haMain->id,
                    'sub_category_id' => $subId,
                    'is_subscribed' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $backup['subscribed_services_inserted'][] = $id;
            }
        }
        echo 'SUBSCRIBED '.count($providerIds)." provider(s) to sub-category {$subId}\n";
    }

    foreach ($plan as $slug => $row) {
        $target = $row['target'];
        $service = $row['service'];

        if (! isset($nextSort[$target->id])) {
            $nextSort[$target->id] = (int) ($db->table('services')->where('sub_category_id', $target->id)->max('sort_order') ?? -1);
        }
        $sortOrder = ++$nextSort[$target->id];

        $db->table('services')->where('id', $service->id)->update([
            'category_id' => $haMain->id,
            'sub_category_id' => $target->id,
            'sort_order' => $sortOrder,
            'updated_at' => now(),
        ]);

        $ref = ['category_id' => $haMain->id, 'sub_category_id' => $target->id];

        $db->table('carts')->where('service_id', $service->id)->update($ref + ['updated_at' => now()]);
        $db->table('posts')->where('service_id', $service->id)->whereNull('booking_id')->where('is_booked', 0)->update($ref + ['updated_at' => now()]);
        $db->table('recent_views')->where('service_id', $service->id)->update($ref);
        if (Schema::connection($liveConnection)->hasTable('provider_expertise')) {
            $db->table('provider_expertise')->where('service_id', $service->id)->update($ref + ['updated_at' => now()]);
        }

        echo "MOVED {$slug} -> {$target->name} (sort_order {$sortOrder})\n";
    }

    // Rename the leftover sub-category (slug unchanged so seed scripts keep working).
    $update = ['name' => $newSubName, 'updated_at' => now()];
    if (Schema::connection($liveConnection)->hasColumn('categories', 'description')) {
        $update['description'] = $newSubDescription;
    }
    $db->table('categories')->where('id', $oldSub->id)->update($update);

    $translationType = 'Modules\\CategoryManagement\\Entities\\Category';
    foreach (['name' => $newSubName, 'description' => $newSubDescription] as $key => $value) {
        $db->table('translations')
            ->where('translationable_type', $translationType)
            ->where('translationable_id', $oldSub->id)
            ->where('key', $key)
            ->update(['value' => $value]);
    }
    echo "RENAMED sub-category to '{$newSubName}'\n";
});

file_put_contents($backupFile, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

echo "\nDone. Next steps:\n";
echo "  1. php artisan cache:clear (live) so category/service lists refresh.\n";
echo "  2. Check the Home Appliances sub-categories in the admin panel and customer app.\n";
echo "  3. cd panun-marketing && npm run sync-catalog   (refresh marketing catalog)\n";
echo "  Revert with: BACKUP_FILE={$backupFile} php artisan tinker scripts/revert-move-appliance-cleaning-live.php\n";
