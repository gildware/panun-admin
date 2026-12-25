<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\AiManager\AiManagerAuditService;

class AiManagerAuditCommand extends Command
{
    protected $signature = 'ai-manager:audit';

    protected $description = 'Check leads, bookings, calls, WhatsApp and providers, and record open issues';

    public function handle(AiManagerAuditService $audit): int
    {
        $result = $audit->run();
        $this->info('AI Manager: '.$result['found'].' open matches across '.$result['rules'].' rules, '.$result['resolved'].' closed.');

        return self::SUCCESS;
    }
}
