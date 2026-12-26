<?php

/**
 * Refresh Waterproofing category + sub-category icons only.
 * Does not change services, prices, or provider subscriptions.
 *
 *   php artisan tinker scripts/refresh-waterproofing-icons.php
 */

use App\Support\CloudStorageConfigurator;
use App\Support\MediaStoragePath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\CategoryManagement\Entities\Category;

CloudStorageConfigurator::apply();

if (! defined('APPLICATION_IMAGE_FORMAT')) {
    define('APPLICATION_IMAGE_FORMAT', 'webp');
}

$slugs = [
    'waterproofing',
    'terrace-exterior-waterproofing',
    'bathroom-wet-area-waterproofing',
    'water-tank-waterproofing',
    'damp-seepage-treatment',
];

$themeLightDir = base_path('scripts/category-icons/light');
$themeDarkDir = base_path('scripts/category-icons/dark');

$storageType = 'local';
if (function_exists('getDisk')) {
    $storageType = (string) getDisk();
}

$uploadAsset = static function (string $sourcePath, string $storageDir, ?string $old = null): string {
    if (! is_file($sourcePath)) {
        throw new RuntimeException("Missing icon: {$sourcePath}");
    }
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

foreach ($slugs as $slug) {
    $category = Category::withoutGlobalScopes()->where('slug', $slug)->first();
    if (! $category) {
        throw new RuntimeException("Category not found: {$slug}");
    }

    $storageDir = MediaStoragePath::categoryDir($category);
    $newImage = $uploadAsset($themeLightDir.'/'.$slug.'.png', $storageDir, $category->image);
    $newImageDark = $uploadAsset($themeDarkDir.'/'.$slug.'.png', $storageDir, $category->image_dark);

    Category::withoutGlobalScopes()->where('id', $category->id)->update([
        'image' => $newImage,
        'image_dark' => $newImageDark,
    ]);
    $upsertStorage(Category::class, $category->id, 'image');
    $upsertStorage(Category::class, $category->id, 'image_dark');

    echo "UPDATED icons: {$slug} -> {$newImage} / {$newImageDark}\n";
}

echo "Done. Provider subscriptions were not changed.\n";
