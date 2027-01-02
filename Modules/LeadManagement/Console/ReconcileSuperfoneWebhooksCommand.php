<?php

namespace Modules\LeadManagement\Console;

use Illuminate\Console\Command;
use Modules\LeadManagement\Services\SuperfoneWebhookReconcileService;

class ReconcileSuperfoneWebhooksCommand extends Command
{
    protected $signature = 'superfone:reconcile-webhooks {--limit=100 : Max failed webhook logs to replay}';

    protected $description = 'Replay failed Superfone webhook logs and alert if no webhook arrives during shift hours';

    public function handle(SuperfoneWebhookReconcileService $reconcile): int
    {
        $stats = $reconcile->run(max(1, (int) $this->option('limit')));
        $this->info(sprintf(
            'Replayed %d webhook(s), %d still failing. Silence alert: %s.',
            $stats['replayed'],
            $stats['failed'],
            $stats['silenced'] ? 'yes' : 'no'
        ));

        return self::SUCCESS;
    }
}
