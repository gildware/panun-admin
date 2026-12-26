<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\AiManager\AiManagerAuditService;

class AiManagerAuditCommand extends Command
{
    protected $signature = 'ai-manager:audit {--tier= : fast, standard, or deep} {--dry-run : Count matches without writing findings} {--rule= : Run one rule}';

    protected $description = 'Check leads, bookings, calls, WhatsApp and providers, and record open issues';

    public function handle(AiManagerAuditService $audit): int
    {
        $tier = $this->option('tier') ?: null;
        $result = $audit->run(is_string($tier) ? $tier : null, (bool) $this->option('dry-run'), $this->option('rule') ?: null);
        $this->info('AI Manager: '.$result['found'].' open matches across '.$result['rules'].' rules, '.$result['resolved'].' closed.');

        return self::SUCCESS;
    }
}
