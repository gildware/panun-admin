<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\StaffPresenceService;

class SweepStaffPresenceCommand extends Command
{
    protected $signature = 'staff-presence:sweep';

    protected $description = 'Close stale open staff presence periods whose heartbeats timed out.';

    public function handle(StaffPresenceService $presenceService): int
    {
        $swept = $presenceService->sweepStaleSessions();
        $this->info("Swept {$swept} stale staff session(s).");

        return self::SUCCESS;
    }
}
