<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\UnownedOpenWorkAssignService;

class AssignUnownedOpenWorkCommand extends Command
{
    protected $signature = 'work:assign-unowned {--limit=100 : Max rows to assign per queue}';

    protected $description = 'Assign unowned callbacks, open leads, and bookings, and fill missing open-lead follow-up dates';

    public function handle(UnownedOpenWorkAssignService $assign): int
    {
        $stats = $assign->assignAll(max(1, (int) $this->option('limit')));
        $this->info(sprintf(
            'Assigned %d callback(s), %d lead(s), %d booking(s); filled %d missing follow-up date(s).',
            $stats['calls'],
            $stats['leads'],
            $stats['bookings'],
            $stats['followups']
        ));

        return self::SUCCESS;
    }
}
