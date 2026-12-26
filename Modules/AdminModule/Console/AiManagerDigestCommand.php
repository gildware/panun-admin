<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\AiManager\AiManagerDigestService;

class AiManagerDigestCommand extends Command
{
    protected $signature = 'ai-manager:digest
        {--kind=employee : employee or leaders}
        {--dry-run : Write the digest text without saving or notifying}
        {--force : Replace today\'s digest and notify again}
        {--user= : Limit the digest to one admin user id}';

    protected $description = 'Write the AI Manager morning digest for employees or team leads';

    public function handle(AiManagerDigestService $digests): int
    {
        $kind = (string) $this->option('kind');
        if (! in_array($kind, ['employee', 'leaders'], true)) {
            $this->error('Kind must be employee or leaders.');

            return self::FAILURE;
        }

        $userId = trim((string) $this->option('user'));
        $result = $digests->run($kind, (bool) $this->option('dry-run'), (bool) $this->option('force'), $userId !== '' ? $userId : null);
        foreach ($result['previews'] as $preview) {
            $this->line($preview['name'].' — '.$preview['title'].' ('.$preview['open'].' open'.($preview['used_ai'] ? ', AI' : ', plain').')');
            $this->line($preview['summary']);
            $this->newLine();
        }

        $prefix = $result['dry_run'] ? 'Dry run: ' : '';
        $this->info($prefix.$result['sent'].' digests, '.$result['skipped'].' skipped.');

        return self::SUCCESS;
    }
}
