<?php

namespace Modules\LeadManagement\Console;

use Illuminate\Console\Command;
use Modules\LeadManagement\Services\CallWrapupService;

class RemapSuperfoneCallEmployeesCommand extends Command
{
    protected $signature = 'superfone:remap-call-employees {--limit=500 : Max unmapped calls to remap}';

    protected $description = 'Map Superfone calls to employees by staff phone or unique staff name';

    public function handle(CallWrapupService $wrapup): int
    {
        $mapped = $wrapup->remapUnmappedEmployees(max(1, (int) $this->option('limit')));
        $this->info('Mapped '.$mapped.' Superfone call(s) to employees.');

        return self::SUCCESS;
    }
}
