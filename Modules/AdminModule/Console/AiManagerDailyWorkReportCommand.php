<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService;

class AiManagerDailyWorkReportCommand extends Command
{
    protected $signature = 'ai-manager:daily-work-report
        {--dry-run : Write the report text without saving or notifying}
        {--force : Replace today\'s report and notify again}
        {--user= : Limit the report to one admin user id}
        {--date= : Report date in YYYY-MM-DD, default today}';

    protected $description = 'Check today\'s work for each employee and write the 10:30 PM daily report';

    public function handle(AiManagerDailyWorkReportService $reports): int
    {
        $userId = trim((string) $this->option('user'));
        $date = trim((string) $this->option('date'));
        $day = $date !== '' ? \Carbon\Carbon::parse($date, \Modules\AdminModule\Services\AiManager\AiManagerClock::timezone()) : null;
        $result = $reports->run(
            (bool) $this->option('dry-run'),
            (bool) $this->option('force'),
            $userId !== '' ? $userId : null,
            $day,
        );

        foreach ($result['previews'] as $preview) {
            $this->line($preview['name'].' — '.$preview['title'].' ('.$preview['employees'].' employees'.($preview['used_ai'] ? ', AI' : ', plain').')');
            $this->line($preview['summary']);
            $this->newLine();
        }

        $prefix = $result['dry_run'] ? 'Dry run: ' : '';
        $this->info($prefix.$result['sent'].' reports, '.$result['skipped'].' skipped.');

        return self::SUCCESS;
    }
}
