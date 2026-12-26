<?php

/**
 * ADD-ONLY seed: Waterproofing Services category, 4 sub-categories, 7 inspection-first services.
 *
 *  - Creates/refreshes ONLY waterproofing slugs. Nothing else is deactivated or deleted.
 *  - Does NOT subscribe any provider.
 *  - Uses the current app database connection (local .env, or live container .env).
 *
 * Prerequisites:
 *   python3 scripts/assets/prepare_waterproofing_assets.py
 *
 * Dry run:
 *   WP_DRY_RUN=1 php artisan tinker scripts/seed-waterproofing.php
 *
 * Real run:
 *   php artisan tinker scripts/seed-waterproofing.php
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

require_once base_path('scripts/lib/WaterproofingContentBuilder.php');

$dryRun = filter_var(env('WP_DRY_RUN', false), FILTER_VALIDATE_BOOLEAN);
$catalog = require base_path('scripts/data/waterproofing-catalog.php');

$categoryIconDir = base_path('scripts/assets/category-icons');
$themeLightDir = base_path('scripts/category-icons/light');
$themeDarkDir = base_path('scripts/category-icons/dark');
$serviceImageDir = base_path('scripts/assets/service-images');
$variantIconDir = base_path('scripts/assets/variant-icons');

$categorySlugs = array_merge(
    [$catalog['category']['slug']],
    array_column($catalog['sub_categories'], 'slug')
);
foreach ($categorySlugs as $slug) {
    foreach ([$categoryIconDir, $themeLightDir, $themeDarkDir] as $dir) {
        if (! is_file($dir.'/'.$slug.'.png')) {
            throw new RuntimeException("Missing category icon: {$dir}/{$slug}.png");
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
    WaterproofingContentBuilder::build($serviceSpec);
}

echo 'Asset + content validation passed for '.count($catalog['services'])." services.\n";

if ($dryRun) {
    echo 'Category: '.$catalog['category']['name'].' ('.$catalog['category']['slug'].")\n";
    foreach ($catalog['sub_categories'] as $sub) {
        echo '  sub: '.$sub['name'].' ('.$sub['slug'].")\n";
    }
    foreach ($catalog['services'] as $s) {
        echo sprintf(
            "  - %s [%s] -> %s, base ₹%s\n",
            $s['name'],
            $s['slug'],
            $s['sub_category_slug'],
            number_format($s['base_price'], 0)
        );
    }
    echo "DRY RUN complete — no database writes. Providers are not subscribed.\n";
    exit(0);
}

CloudStorageConfigurator::apply();

if (! defined('APPLICATION_IMAGE_FORMAT')) {
    define('APPLICATION_IMAGE_FORMAT', 'webp');
}

$zones = Zone::query()->where('is_active', 1)->get();
if ($zones->isEmpty()) {
    throw new RuntimeException('No active zones on target DB.');
}
$leafZoneIds = $zones->pluck('id')->all();
echo "Pre-flight OK: {$zones->count()} active zones.\n";

$prefixSetting = BusinessSettings::query()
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
$backupPath = $backupDir.'/waterproofing-'.date('Ymd-His').'.json';
$backup = [
    'created_at' => now()->toIso8601String(),
    'database' => (string) config('database.connections.'.config('database.default').'.database'),
    'categories' => [],
    'services' => [],
    'providers_subscribed' => false,
];

$storageType = 'local';
if (function_exists('getDisk')) {
    $storageType = (string) getDisk();
}

$publicBase = CloudStorageConfigurator::publicBaseUrl();
$prefix = $prefixSetting?->live_values ?: 'prod';
$mediaBase = $publicBase
    ? rtrim($publicBase, '/').'/'.trim((string) $prefix, '/').'/'
    : rtrim((string) config('app.url'), '/').'/storage/';

try {
    if ($prefixSetting && $storageType === 's3') {
        $prefixSetting->update(['live_values' => 'prod', 'test_values' => 'prod']);
        StoragePathPrefix::resetCache();
        $mediaBase = rtrim((string) ($publicBase ?: 'https://pub-d94f3aebce9d4036815a281f00dd51b3.r2.dev'), '/').'/prod/';
    }

    if (Schema::hasTable('service_variants') && ! Schema::hasColumn('service_variants', 'note')) {
        Schema::table('service_variants', function ($table) {
            $table->text('note')->nullable()->after('description');
        });
        echo "Added note column to service_variants.\n";
    }

    $uploadAsset = static function (string $sourcePath, string $storageDir, ?string $old = null): string {
        $file = new UploadedFile($sourcePath, basename($sourcePath), 'image/png', null, true);

        return media_file_uploader($storageDir, APPLICATION_IMAGE_FORMAT, $file, $old);
    };

    $upsertStorage = static function (string $model, string $modelId, string $column) use ($storageType): void {
        $q = DB::table('storages')
            ->where('model', $model)->where('model_id', $modelId)->where('model_column', $column);

        if ($q->exists()) {
            $q->update(['storage_type' => $storageType, 'updated_at' => now()]);

            return;
        }

        DB::table('storages')->insert([
            'id' => (string) Str::uuid(),
            'model' => $model,
            'model_id' => $modelId,
            'model_column' => $column,
            'storage_type' => $storageType,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    $upsertTranslation = static function (string $type, string $id, string $key, string $value): void {
        Translation::query()->updateOrCreate(
            ['translationable_type' => $type, 'translationable_id' => $id, 'locale' => 'en', 'key' => $key],
            ['value' => $value]
        );
    };

    $ensureCategory = static function (array $spec, ?string $parentId, int $position) use (
        $themeLightDir,
        $themeDarkDir,
        $uploadAsset,
        $upsertStorage,
        $upsertTranslation,
        &$backup
    ): Category {
        $slug = $spec['slug'];
        $category = Category::withoutGlobalScopes()->where('slug', $slug)->first();
        $isNew = ! $category;
        if ($isNew) {
            $category = new Category;
            $category->id = (string) Str::uuid();
            $category->save();
        }

        $category->name = $spec['name'];
        $category->slug = $slug;
        $category->parent_id = $parentId ?? '0';
        $category->position = $position;
        $category->description = $spec['description'] ?? null;
        $category->is_active = 1;
        $category->is_visible_in_customer_app = 1;
        $category->sort_order = $spec['sort_order'] ?? 0;
        if ($position === 1) {
            $category->is_featured = $spec['is_featured'] ?? 0;
        }
        $category->save();
        // Category updating() rewrites slug from the display name; keep the catalog slug.
        DB::table('categories')->where('id', $category->id)->update(['slug' => $slug]);
        $category->slug = $slug;

        $storageDir = MediaStoragePath::categoryDir($category);
        $newImage = $uploadAsset($themeLightDir.'/'.$slug.'.png', $storageDir, $category->image);
        $newImageDark = $uploadAsset($themeDarkDir.'/'.$slug.'.png', $storageDir, $category->image_dark);
        Category::withoutGlobalScopes()->where('id', $category->id)->update([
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

    $main = $ensureCategory($catalog['category'], null, 1);
    $main->zones()->sync($leafZoneIds);

    $subsBySlug = [];
    foreach ($catalog['sub_categories'] as $subSpec) {
        $subsBySlug[$subSpec['slug']] = $ensureCategory($subSpec, $main->id, 2);
    }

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
        $sub = $subsBySlug[$serviceSpec['sub_category_slug']] ?? null;
        if (! $sub) {
            throw new RuntimeException("Unknown sub-category for service {$slug}");
        }

        $content = WaterproofingContentBuilder::build($serviceSpec);
        $assetsDir = $serviceImageDir.'/'.$slug;

        $service = Service::withoutGlobalScopes()->where('slug', $slug)->first();
        $isNew = ! $service;
        if ($isNew) {
            $sortOrder = (int) (Service::withoutGlobalScopes()
                ->where('sub_category_id', $sub->id)
                ->max('sort_order') ?? -1) + 1;

            $service = new Service;
            $service->name = $name;
            $service->slug = $slug;
            $service->category_id = $main->id;
            $service->sub_category_id = $sub->id;
            $service->short_description = $content['short_description'];
            $service->description = '<p>'.e($content['description']).'</p>';
            $service->min_bidding_price = (float) $serviceSpec['base_price'];
            $service->tax = 0;
            $service->is_active = 1;
            $service->is_visible_in_customer_app = 1;
            $service->sort_order = $sortOrder;
            $service->save();
            echo "CREATED service: {$name} ({$slug})\n";
        } else {
            Service::withoutGlobalScopes()->where('id', $service->id)->update([
                'name' => $name,
                'category_id' => $main->id,
                'sub_category_id' => $sub->id,
                'short_description' => $content['short_description'],
                'description' => '<p>'.e($content['description']).'</p>',
                'min_bidding_price' => (float) $serviceSpec['base_price'],
                'is_active' => 1,
                'is_visible_in_customer_app' => 1,
            ]);
            echo "UPDATED service: {$name} ({$slug})\n";
        }
        $backup['services'][] = ['id' => $service->id, 'slug' => $slug, 'created' => $isNew];

        $storageDir = MediaStoragePath::serviceDir($service);
        $newThumbnail = $uploadAsset($assetsDir.'/thumbnail.png', $storageDir, $service->thumbnail);
        $newCover = $uploadAsset($assetsDir.'/cover.png', $storageDir, $service->cover_image);
        $thumbUrl = $mediaBase.ltrim($newThumbnail, '/');
        $coverUrl = $mediaBase.ltrim($newCover, '/');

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

        Service::withoutGlobalScopes()->where('id', $service->id)->update([
            'thumbnail' => $newThumbnail,
            'cover_image' => $newCover,
            'overview_content' => json_encode($overview),
        ]);

        $upsertStorage(Service::class, $service->id, 'thumbnail');
        $upsertStorage(Service::class, $service->id, 'cover_image');

        foreach (['short_description' => $content['short_description'], 'description' => $content['description']] as $field => $value) {
            $upsertTranslation(Service::class, $service->id, $field, $value);
        }

        Faq::query()->where('service_id', $service->id)->delete();
        $faqSort = 0;
        foreach ($content['faqs'] as $faq) {
            Faq::query()->create([
                'question' => $faq[0],
                'answer' => $faq[1],
                'service_id' => $service->id,
                'is_active' => 1,
                'sort_order' => $faqSort++,
            ]);
        }

        $oldVariantIds = ServiceVariant::query()->where('service_id', $service->id)->pluck('id');
        if ($oldVariantIds->isNotEmpty()) {
            Translation::query()
                ->where('translationable_type', ServiceVariant::class)
                ->whereIn('translationable_id', $oldVariantIds->all())
                ->delete();
        }
        Variation::query()->where('service_id', $service->id)->delete();
        ServiceVariant::query()->where('service_id', $service->id)->delete();

        $variationPricing = [];
        $sort = 0;
        $variantDescription = WaterproofingContentBuilder::variantDescription($serviceSpec);
        $variantNote = WaterproofingContentBuilder::variantNote($serviceSpec);

        foreach ($serviceSpec['variants'] as $variantSpec) {
            $iconPath = $variantIconDir.'/'.$slug.'-'.$variantSpec['variant_key'].'.png';
            $imageKey = $uploadAsset($iconPath, $storageDir);
            $variantTitle = $variantSpec['title'];

            $variant = ServiceVariant::query()->create([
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
                Variation::query()->create([
                    'service_id' => $service->id,
                    'service_variant_id' => $variant->id,
                    'variant_key' => $variantSpec['variant_key'],
                    'variant' => $variantTitle,
                    'zone_id' => $zone->id,
                    'price' => (float) $variantSpec['price'],
                ]);
            }
        }

        Service::withoutGlobalScopes()->where('id', $service->id)->update([
            'variation_pricing' => json_encode($variationPricing),
        ]);

        echo '  variants: '.count($serviceSpec['variants'])." x {$zones->count()} zones\n";
    }

    $subscribed = 0;
    if (Schema::hasTable('subscribed_services')) {
        $subIds = collect($subsBySlug)->pluck('id')->all();
        $subscribed = (int) DB::table('subscribed_services')->whereIn('sub_category_id', $subIds)->count();
    }
    echo "Provider subscriptions for waterproofing sub-categories: {$subscribed} (none added by this seed).\n";
    echo "\nDone: ".count($backup['categories']).' categories touched, '.count($backup['services'])." services seeded. Nothing deactivated.\n";
} finally {
    file_put_contents($backupPath, json_encode($backup, JSON_PRETTY_PRINT));
    echo "Rollback record: {$backupPath}\n";
    $restorePrefix();
}
