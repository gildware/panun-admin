<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\StaffShiftWatchdogService;

class RunStaffShiftWatchdogCommand extends Command
{
    protected $signature = 'staff-shift:watchdog';

    protected $description = 'Check on-shift staff logins, mid-shift away drops, and offline Superfone calls.';

    public function handle(StaffShiftWatchdogService $watchdog): int
    {
        $stats = $watchdog->run();
        $this->info(sprintf(
            'Shift watchdog complete: swept=%d, late_nudges=%d, late_escalations=%d, mid_shift_alerts=%d, calls_audited=%d, offline_call_alerts=%d',
            $stats['swept'],
            $stats['late_nudges'],
            $stats['late_escalations'],
            $stats['mid_shift_alerts'],
            $stats['calls_audited'],
            $stats['offline_call_alerts']
        ));

        return self::SUCCESS;
    }
}
