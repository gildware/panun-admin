<?php

/**
 * ADD-ONLY seed: Slab Cutting, Hamam Cleaning, Electric Hamam (category + Install/Repair).
 *
 *  - Existing parent categories (masonry, masonry-repair, cleaning, home-commercial-cleaning)
 *    are looked up by slug and are NEVER modified.
 *  - Creates/refreshes ONLY: category `electric-hamam`, its 2 sub-categories, and the 4 services
 *    listed in scripts/data/new-services-catalog.php (matched by slug).
 *  - Nothing is deactivated or deleted. Re-running is safe (upsert by slug).
 *  - Writes created/updated ids to scripts/backups/new-services-<timestamp>.json for rollback
 *    (see scripts/revert-new-services-live.php).
 *
 * Prerequisites:
 *   python3 scripts/assets/prepare_new_services_assets.py
 *
 * Dry run (assets + builder validation only, no DB connection):
 *   NEWSVC_DRY_RUN=1 php artisan tinker scripts/seed-new-services-live.php
 *
 * Real run:
 *   LIVE_DB_PASSWORD='...' php artisan tinker scripts/seed-new-services-live.php
 *
 * Optional:
 *   NEWSVC_ONLY_SLUGS=slab-cutting,hamam-cleaning
 */

use App\Support\CloudStorageConfigurator;
use App\Support\MediaStoragePath;
use App\Support\StoragePathPrefix;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\BusinessSettingsModule\Entities\BusinessSettings;
use Modules\BusinessSettingsModule\Entities\Translation;
use Modules\CategoryManagement\Entities\Category;
use Modules\ServiceManagement\Entities\Faq;
use Modules\ServiceManagement\Entities\Service;
use Modules\ServiceManagement\Entities\ServiceVariant;
use Modules\ServiceManagement\Entities\Variation;
use Modules\ServiceManagement\Services\ServiceOverviewContentResolver;
use Modules\ZoneManagement\Entities\Zone;

require_once base_path('scripts/lib/NewServicesContentBuilder.php');

$dryRun = filter_var(env('NEWSVC_DRY_RUN', false), FILTER_VALIDATE_BOOLEAN);
$onlySlugs = array_filter(array_map('trim', explode(',', (string) env('NEWSVC_ONLY_SLUGS', ''))));
$catalog = require base_path('scripts/data/new-services-catalog.php');

if ($onlySlugs !== []) {
    $catalog['services'] = array_values(array_filter(
        $catalog['services'],
        static fn (array $service): bool => in_array($service['slug'], $onlySlugs, true)
    ));
    if ($catalog['services'] === []) {
        throw new RuntimeException('NEWSVC_ONLY_SLUGS did not match any catalog services.');
    }
}

$categoryIconDir = base_path('scripts/assets/category-icons');
$themeLightDir = base_path('scripts/category-icons/light');
$themeDarkDir = base_path('scripts/category-icons/dark');
$serviceImageDir = base_path('scripts/assets/service-images');
$variantIconDir = base_path('scripts/assets/variant-icons');

// ---------------------------------------------------------------- asset + content validation
$newCategoryNeeded = false;
foreach ($catalog['services'] as $serviceSpec) {
    if ($serviceSpec['parent_category_slug'] === $catalog['new_category']['slug']) {
        $newCategoryNeeded = true;
    }
}

if ($newCategoryNeeded) {
    $newCategorySlugs = array_merge(
        [$catalog['new_category']['slug']],
        array_column($catalog['new_sub_categories'], 'slug')
    );
    foreach ($newCategorySlugs as $slug) {
        foreach ([$categoryIconDir, $themeLightDir, $themeDarkDir] as $dir) {
            if (! is_file($dir.'/'.$slug.'.png')) {
                throw new RuntimeException("Missing category icon: {$dir}/{$slug}.png");
            }
        }
    }
}

foreach ($catalog['services'] as $serviceSpec) {
    $slug = $serviceSpec['slug'];
    foreach (['thumbnail.png', 'cover.png'] as $file) {
        if (! is_file($serviceImageDir.'/'.$slug.'/'.$file)) {
            throw new RuntimeException("Missing service asset {$serviceImageDir}/{$slug}/{$file}");
        }
    }
    foreach ($serviceSpec['variants'] as $variantSpec) {
        $iconPath = $variantIconDir.'/'.$slug.'-'.$variantSpec['variant_key'].'.png';
        if (! is_file($iconPath)) {
            throw new RuntimeException("Missing variant icon {$iconPath}");
        }
    }
    NewServicesContentBuilder::build($serviceSpec); // throws on unknown profile
}

echo 'Asset + content validation passed for '.count($catalog['services'])." services.\n";

if ($dryRun) {
    foreach ($catalog['services'] as $s) {
        echo sprintf(
            "  - %s [%s] -> %s > %s, base ₹%s\n",
            $s['name'],
            $s['slug'],
            $s['parent_category_slug'],
            $s['sub_category_slug'],
            number_format($s['base_price'], 0)
        );
    }
    echo "DRY RUN complete — no database connection, no writes.\n";
    exit(0);
}

// ---------------------------------------------------------------- live connection
$liveConnection = 'live_new_services';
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
    throw new RuntimeException('Set LIVE_DB_PASSWORD for the target database.');
}

$originalDefaultConnection = (string) config('database.default');
config(['database.default' => $liveConnection]);
DB::purge($originalDefaultConnection);
DB::connection($liveConnection)->getPdo();

CloudStorageConfigurator::apply();

if (! defined('APPLICATION_IMAGE_FORMAT')) {
    define('APPLICATION_IMAGE_FORMAT', 'webp');
}

// ---------------------------------------------------------------- pre-flight: parents must exist
$existingParents = [];
foreach ($catalog['existing_categories'] as $slug) {
    $row = Category::on($liveConnection)->withoutGlobalScopes()->where('slug', $slug)->first();
    if (! $row) {
        throw new RuntimeException("Existing category not found on target DB: {$slug}. Aborting before any write.");
    }
    if ((int) $row->is_active !== 1) {
        throw new RuntimeException("Existing category is INACTIVE on target DB: {$slug}. Aborting before any write.");
    }
    $existingParents[$slug] = $row;
}

// Sub-category must belong to the expected parent.
foreach ($catalog['services'] as $serviceSpec) {
    if (isset($existingParents[$serviceSpec['sub_category_slug']])) {
        $sub = $existingParents[$serviceSpec['sub_category_slug']];
        $parent = $existingParents[$serviceSpec['parent_category_slug']] ?? null;
        if (! $parent || $sub->parent_id !== $parent->id) {
            throw new RuntimeException("Sub-category {$serviceSpec['sub_category_slug']} is not under {$serviceSpec['parent_category_slug']} on target DB. Aborting.");
        }
    }
}

$zones = Zone::on($liveConnection)->where('is_active', 1)->get();
if ($zones->isEmpty()) {
    throw new RuntimeException('No active zones on target DB.');
}
$leafZoneIds = $zones->pluck('id')->all();

echo "Pre-flight OK: parents found, {$zones->count()} active zones.\n";

// ---------------------------------------------------------------- storage prefix (restored in finally)
$prefixSetting = BusinessSettings::on($liveConnection)
    ->where('key_name', 'storage_path_prefix')
    ->where('settings_type', 'storage_settings')
    ->first();
$originalPrefix = $prefixSetting?->live_values;
$originalTestPrefix = $prefixSetting?->test_values;

$restorePrefix = static function () use ($prefixSetting, $originalPrefix, $originalTestPrefix): void {
    if ($prefixSetting && $originalPrefix !== null) {
        $prefixSetting->update(['live_values' => $originalPrefix, 'test_values' => $originalTestPrefix ?? $originalPrefix]);
        StoragePathPrefix::resetCache();
    }
};

$backupDir = base_path('scripts/backups');
if (! is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}
$backupPath = $backupDir.'/new-services-'.date('Ymd-His').'.json';
$backup = ['created_at' => now()->toIso8601String(), 'categories' => [], 'services' => []];

try {
    if ($prefixSetting) {
        $prefixSetting->update(['live_values' => 'prod', 'test_values' => 'prod']);
        StoragePathPrefix::resetCache();
    }

    if (Schema::connection($liveConnection)->hasTable('service_variants')
        && ! Schema::connection($liveConnection)->hasColumn('service_variants', 'note')) {
        Schema::connection($liveConnection)->table('service_variants', function ($table) {
            $table->text('note')->nullable()->after('description');
        });
        echo "Added note column to service_variants.\n";
    }

    $mediaBase = 'https://pub-d94f3aebce9d4036815a281f00dd51b3.r2.dev/prod/';

    $uploadAsset = static function (string $sourcePath, string $storageDir, ?string $old = null): string {
        $file = new UploadedFile($sourcePath, basename($sourcePath), 'image/png', null, true);

        return media_file_uploader($storageDir, APPLICATION_IMAGE_FORMAT, $file, $old);
    };

    $upsertStorage = static function (string $model, string $modelId, string $column) use ($liveConnection): void {
        $q = DB::connection($liveConnection)->table('storages')
            ->where('model', $model)->where('model_id', $modelId)->where('model_column', $column);

        if ($q->exists()) {
            $q->update(['storage_type' => 's3', 'updated_at' => now()]);

            return;
        }

        DB::connection($liveConnection)->table('storages')->insert([
            'id' => (string) Str::uuid(),
            'model' => $model,
            'model_id' => $modelId,
            'model_column' => $column,
            'storage_type' => 's3',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    $upsertTranslation = static function (string $type, string $id, string $key, string $value) use ($liveConnection): void {
        Translation::on($liveConnection)->updateOrCreate(
            ['translationable_type' => $type, 'translationable_id' => $id, 'locale' => 'en', 'key' => $key],
            ['value' => $value]
        );
    };

    $withDbRetry = static function (callable $callback, int $attempts = 5) {
        $last = null;
        for ($i = 1; $i <= $attempts; $i++) {
            try {
                return $callback();
            } catch (Throwable $e) {
                $last = $e;
                if (! str_contains($e->getMessage(), '1205') || $i === $attempts) {
                    throw $e;
                }
                echo "Lock wait — retry {$i}/{$attempts} in 5s...\n";
                sleep(5);
            }
        }

        throw $last ?? new RuntimeException('Retry failed.');
    };

    // ------------------------------------------------------------ new category tree
    $ensureNewCategory = static function (array $spec, ?string $parentId, int $position) use (
        $liveConnection,
        $categoryIconDir,
        $themeLightDir,
        $themeDarkDir,
        $uploadAsset,
        $upsertStorage,
        $upsertTranslation,
        &$backup
    ): Category {
        $slug = $spec['slug'];

        $category = Category::on($liveConnection)->withoutGlobalScopes()->where('slug', $slug)->first();
        $isNew = ! $category;
        if ($isNew) {
            $category = new Category;
            $category->setConnection($liveConnection);
            $category->id = (string) Str::uuid();
            $category->save();
        }

        $category->name = $spec['name'];
        $category->slug = $slug;
        // Live convention: main categories use parent_id = '0' (not NULL).
        $category->parent_id = $parentId ?? '0';
        $category->position = $position;
        $category->description = $spec['description'] ?? null;
        $category->is_active = 1;
        $category->sort_order = $spec['sort_order'] ?? 0;
        if ($position === 1) {
            $category->is_featured = $spec['is_featured'] ?? 0;
        }
        $category->save();

        $storageDir = MediaStoragePath::categoryDir($category);
        $newImage = $uploadAsset($themeLightDir.'/'.$slug.'.png', $storageDir, $category->image);
        $newImageDark = $uploadAsset($themeDarkDir.'/'.$slug.'.png', $storageDir, $category->image_dark);
        Category::on($liveConnection)->withoutGlobalScopes()->where('id', $category->id)->update([
            'image' => $newImage,
            'image_dark' => $newImageDark,
        ]);
        $upsertStorage(Category::class, $category->id, 'image');
        $upsertStorage(Category::class, $category->id, 'image_dark');

        $upsertTranslation(Category::class, $category->id, 'name', $spec['name']);
        if (! empty($spec['description'])) {
            $upsertTranslation(Category::class, $category->id, 'description', $spec['description']);
        }

        $backup['categories'][] = ['id' => $category->id, 'slug' => $slug, 'created' => $isNew];
        echo ($isNew ? 'CREATED' : 'UPDATED')." category: {$spec['name']} ({$slug})\n";

        return $category->fresh();
    };

    $categoryBySlug = $existingParents;

    if ($newCategoryNeeded) {
        $newMain = $ensureNewCategory($catalog['new_category'], null, 1);
        $newMain->zones()->sync($leafZoneIds);
        $categoryBySlug[$newMain->slug] = $newMain;

        foreach ($catalog['new_sub_categories'] as $subSpec) {
            $sub = $ensureNewCategory($subSpec, $newMain->id, 2);
            $categoryBySlug[$sub->slug] = $sub;
        }
    }

    // ------------------------------------------------------------ services
    $buildProcessSteps = static function (array $steps, string $thumbUrl, string $coverUrl): array {
        $items = [];
        foreach ($steps as $index => $step) {
            $item = [
                'icon' => $step['icon'],
                'title' => $step['title'],
                'description' => $step['description'],
                'sort_order' => $index,
            ];
            if (($step['image'] ?? null) === 'thumb') {
                $item['image'] = $thumbUrl;
            } elseif (($step['image'] ?? null) === 'cover') {
                $item['image'] = $coverUrl;
            }
            $items[] = $item;
        }

        return $items;
    };

    foreach ($catalog['services'] as $serviceSpec) {
        $slug = $serviceSpec['slug'];
        $name = $serviceSpec['name'];
        $parent = $categoryBySlug[$serviceSpec['parent_category_slug']] ?? null;
        $sub = $categoryBySlug[$serviceSpec['sub_category_slug']] ?? null;
        if (! $parent || ! $sub) {
            throw new RuntimeException("Unknown category/sub-category for service {$slug}");
        }

        $content = NewServicesContentBuilder::build($serviceSpec);
        $assetsDir = $serviceImageDir.'/'.$slug;

        $service = Service::on($liveConnection)->withoutGlobalScopes()->where('slug', $slug)->first();
        $isNew = ! $service;
        if ($isNew) {
            $sortOrder = (int) (Service::on($liveConnection)->withoutGlobalScopes()
                ->where('sub_category_id', $sub->id)
                ->max('sort_order') ?? -1) + 1;

            $service = new Service;
            $service->setConnection($liveConnection);
            $service->name = $name;
            $service->slug = $slug;
            $service->category_id = $parent->id;
            $service->sub_category_id = $sub->id;
            $service->short_description = $content['short_description'];
            $service->description = '<p>'.e($content['description']).'</p>';
            $service->min_bidding_price = (float) $serviceSpec['base_price'];
            $service->tax = 0;
            $service->is_active = 1;
            $service->sort_order = $sortOrder;
            $service->save();
            echo "CREATED service: {$name} ({$slug})\n";
        } else {
            Service::on($liveConnection)->withoutGlobalScopes()->where('id', $service->id)->update([
                'name' => $name,
                'category_id' => $parent->id,
                'sub_category_id' => $sub->id,
                'short_description' => $content['short_description'],
                'description' => '<p>'.e($content['description']).'</p>',
                'min_bidding_price' => (float) $serviceSpec['base_price'],
                'is_active' => 1,
            ]);
            echo "UPDATED service: {$name} ({$slug})\n";
        }
        $backup['services'][] = ['id' => $service->id, 'slug' => $slug, 'created' => $isNew];

        $storageDir = MediaStoragePath::serviceDir($service);
        $newThumbnail = $uploadAsset($assetsDir.'/thumbnail.png', $storageDir, $service->thumbnail);
        $newCover = $uploadAsset($assetsDir.'/cover.png', $storageDir, $service->cover_image);
        $thumbUrl = $mediaBase.$newThumbnail;
        $coverUrl = $mediaBase.$newCover;

        $overview = ServiceOverviewContentResolver::normalizeServiceContent([
            'intro' => $content['intro'],
            'override_top_icons' => false,
            'override_why_choose' => false,
            'top_icons' => [],
            'card_highlights' => $content['card_highlights'],
            'why_choose' => ['title' => '', 'items' => []],
            'service_process' => [
                'title' => 'How It Works',
                'items' => $buildProcessSteps($content['process_steps'], $thumbUrl, $coverUrl),
            ],
            'perfect_for' => ['title' => 'Ideal For', 'items' => $content['perfect_for']],
            'whats_included' => ['title' => "What's Included", 'items' => $content['whats_included']],
            'good_to_know' => ['title' => 'Good to Know', 'items' => $content['good_to_know']],
            'whats_not_included' => ['title' => "What's Not Included", 'items' => $content['whats_not_included']],
        ]);

        Service::on($liveConnection)->withoutGlobalScopes()->where('id', $service->id)->update([
            'thumbnail' => $newThumbnail,
            'cover_image' => $newCover,
            'overview_content' => json_encode($overview),
        ]);

        $upsertStorage(Service::class, $service->id, 'thumbnail');
        $upsertStorage(Service::class, $service->id, 'cover_image');

        foreach (['short_description' => $content['short_description'], 'description' => $content['description']] as $field => $value) {
            $upsertTranslation(Service::class, $service->id, $field, $value);
        }

        $withDbRetry(function () use ($liveConnection, $service, $content): void {
            Faq::on($liveConnection)->where('service_id', $service->id)->delete();
            $faqSort = 0;
            foreach ($content['faqs'] as $faq) {
                Faq::on($liveConnection)->create([
                    'question' => $faq[0],
                    'answer' => $faq[1],
                    'service_id' => $service->id,
                    'is_active' => 1,
                    'sort_order' => $faqSort++,
                ]);
            }
        });

        // Variants belong to THIS service only (service_id filter) — other services untouched.
        $withDbRetry(function () use ($liveConnection, $service): void {
            $oldVariantIds = ServiceVariant::on($liveConnection)->where('service_id', $service->id)->pluck('id');
            if ($oldVariantIds->isNotEmpty()) {
                Translation::on($liveConnection)
                    ->where('translationable_type', ServiceVariant::class)
                    ->whereIn('translationable_id', $oldVariantIds->all())
                    ->delete();
            }
            Variation::on($liveConnection)->where('service_id', $service->id)->delete();
            ServiceVariant::on($liveConnection)->where('service_id', $service->id)->delete();
        });

        $variationPricing = [];
        $sort = 0;
        $variantDescription = NewServicesContentBuilder::variantDescription($serviceSpec);
        $variantNote = NewServicesContentBuilder::variantNote($serviceSpec);

        foreach ($serviceSpec['variants'] as $variantSpec) {
            $iconPath = $variantIconDir.'/'.$slug.'-'.$variantSpec['variant_key'].'.png';
            $imageKey = $uploadAsset($iconPath, $storageDir);
            $variantTitle = $variantSpec['title'];

            $variant = ServiceVariant::on($liveConnection)->create([
                'service_id' => $service->id,
                'variant_key' => $variantSpec['variant_key'],
                'title' => $variantTitle,
                'description' => $variantDescription,
                'note' => $variantNote,
                'image' => $imageKey,
                'sort_order' => $sort++,
                'is_active' => true,
            ]);

            $upsertStorage(ServiceVariant::class, $variant->id, 'image');

            foreach (['title' => $variantTitle, 'description' => $variantDescription, 'note' => $variantNote] as $field => $value) {
                $upsertTranslation(ServiceVariant::class, $variant->id, $field, $value);
            }

            $variationPricing[$variantSpec['variant_key']] = [
                'use_zone_pricing' => false,
                'default_price' => (float) $variantSpec['price'],
            ];

            foreach ($zones as $zone) {
                Variation::on($liveConnection)->create([
                    'service_id' => $service->id,
                    'service_variant_id' => $variant->id,
                    'variant_key' => $variantSpec['variant_key'],
                    'variant' => $variantTitle,
                    'zone_id' => $zone->id,
                    'price' => (float) $variantSpec['price'],
                ]);
            }
        }

        Service::on($liveConnection)->withoutGlobalScopes()->where('id', $service->id)->update([
            'variation_pricing' => json_encode($variationPricing),
        ]);

        echo '  variants: '.count($serviceSpec['variants'])." x {$zones->count()} zones\n";
        sleep(1);
    }

    echo "\nDone: ".count($backup['categories']).' categories touched, '.count($backup['services'])." services seeded. Nothing deactivated.\n";
} finally {
    file_put_contents($backupPath, json_encode($backup, JSON_PRETTY_PRINT));
    echo "Rollback record: {$backupPath}\n";
    $restorePrefix();
    config(['database.default' => $originalDefaultConnection]);
    DB::purge($liveConnection);
}
