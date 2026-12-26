<?php

namespace App\Console\Commands;

use App\Support\CloudStorageConfigurator;
use App\Support\StoragePathPrefix;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\WhatsAppModule\Support\WhatsAppConversationMedia;

class SyncWhatsAppMediaToR2 extends Command
{
    protected $signature = 'whatsapp:sync-media-to-r2
                            {--dry-run : List files without uploading}
                            {--delete-local : Remove local copies after a successful upload}';

    protected $description = 'Copy existing WhatsApp/social inbox chat media from local public storage to R2';

    public function handle(): int
    {
        CloudStorageConfigurator::apply();

        if (! CloudStorageConfigurator::isConfigured()) {
            $this->error('R2/S3 is not configured. Set credentials first, then re-run.');

            return self::FAILURE;
        }

        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $paths = DB::table($table)
            ->whereNotNull('media_path')
            ->where('media_path', '!=', '')
            ->distinct()
            ->pluck('media_path');

        $dryRun = (bool) $this->option('dry-run');
        $deleteLocal = (bool) $this->option('delete-local');
        $uploaded = 0;
        $skipped = 0;
        $missing = 0;
        $failed = 0;

        if ($dryRun) {
            $this->warn('Dry run — no files will be uploaded.');
        }

        foreach ($paths as $relativePath) {
            $relativePath = ltrim(str_replace('\\', '/', (string) $relativePath), '/');
            if (! WhatsAppConversationMedia::isAllowedPath($relativePath)) {
                continue;
            }

            $remoteKey = StoragePathPrefix::apply($relativePath);

            try {
                if (Storage::disk('s3')->exists($remoteKey)) {
                    $skipped++;
                    if ($deleteLocal && ! $dryRun && WhatsAppConversationMedia::localExists($relativePath)) {
                        Storage::disk('public')->delete($relativePath);
                    }
                    continue;
                }

                if (! WhatsAppConversationMedia::localExists($relativePath)) {
                    $missing++;
                    $this->warn('Missing locally and on R2: '.$relativePath);
                    continue;
                }

                if ($dryRun) {
                    $this->line('Would upload: '.$remoteKey);
                    $uploaded++;
                    continue;
                }

                $contents = Storage::disk('public')->get($relativePath);
                if (! is_string($contents) || $contents === '') {
                    $failed++;
                    continue;
                }

                $mime = WhatsAppConversationMedia::mimeFor($relativePath, $contents);
                Storage::disk('s3')->put($remoteKey, $contents, [
                    'visibility' => 'public',
                    'ContentType' => $mime,
                ]);
                $uploaded++;

                if ($deleteLocal) {
                    Storage::disk('public')->delete($relativePath);
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->error('Failed: '.$relativePath.' — '.$e->getMessage());
            }
        }

        $this->newLine();
        $this->info($dryRun ? "Would upload: {$uploaded}" : "Uploaded: {$uploaded}");
        $this->info("Already on R2: {$skipped}");
        $this->info("Missing: {$missing}");
        if ($failed > 0) {
            $this->error("Failed: {$failed}");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
