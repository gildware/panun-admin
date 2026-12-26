<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\AiManager\AiManagerEscalationService;

class AiManagerEscalateCommand extends Command
{
    protected $signature = 'ai-manager:escalate {--dry-run : Show what would escalate without notifying}';

    protected $description = 'Send deferred AI Manager alerts and escalate unresolved high and critical issues';

    public function handle(AiManagerEscalationService $escalation): int
    {
        $result = $escalation->run((bool) $this->option('dry-run'));
        $prefix = $this->option('dry-run') ? 'Dry run: ' : '';
        $this->info($prefix.'flushed '.$result['flushed'].', team escalations '.$result['team'].', super-admin digest items '.$result['super'].'.');

        return self::SUCCESS;
    }
}
