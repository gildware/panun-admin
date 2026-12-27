<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\CallPanelAuditService;

class AuditSuperfoneCallPanelCommand extends Command
{
    protected $signature = 'staff-calls:audit-panel {--hours=24 : Lookback window in hours}';

    protected $description = 'Correlate answered Superfone calls against employee admin panel presence and lead views.';

    public function handle(CallPanelAuditService $auditService): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $count = $auditService->auditRecentCalls($hours, 500);
        $this->info("Audited {$count} answered Superfone call(s) from the last {$hours}h.");

        return self::SUCCESS;
    }
}
