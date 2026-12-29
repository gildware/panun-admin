<?php

namespace Modules\LeadManagement\Console;

use Illuminate\Console\Command;
use Modules\LeadManagement\Services\LeadAiInsightService;
use Modules\LeadManagement\Services\LeadProgressService;

class LeadProgressCommand extends Command
{
    protected $signature = 'leads:progress {--only= : track or ai}';

    protected $description = 'Track lead progress, send next-step reminders and run AI transcription and review';

    public function handle(LeadProgressService $progress, LeadAiInsightService $ai): int
    {
        if (! LeadProgressService::ready()) {
            $this->warn('Lead progress tables are missing. Run migrations first.');

            return self::SUCCESS;
        }
        $only = $this->option('only');

        if ($only !== 'ai') {
            $created = $progress->initializeOpenLeads();
            $closed = $progress->initializeClosedLeads();
            $progress->reconcile();
            $reminders = $progress->sendReminders();
            $sla = $progress->sendFirstContactSlaAlerts();
            $confirms = app(\Modules\LeadManagement\Services\LeadCloseConfirmService::class)->sendDue();
            $this->info("Tracked $created new leads, backfilled $closed closed leads, sent $reminders reminders, $sla SLA alerts, $confirms close confirmations.");
        }

        if ($only !== 'track' && $ai->enabled()) {
            $transcribed = $ai->transcribePending();
            $summaries = $ai->refreshDue();
            $reviews = $ai->reviewDue();
            $this->info("Transcribed $transcribed, updated $summaries summaries, reviewed $reviews closed leads.");
        }

        return self::SUCCESS;
    }
}
