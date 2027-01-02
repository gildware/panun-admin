<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param Schedule $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('people:accrue-leave')->dailyAt('00:20');
        $schedule->command('notifications:send-booking-reminders')->everyFiveMinutes();
        $schedule->command('notifications:send-lead-followup-reminders')->everyFiveMinutes();
        $schedule->command('bookings:record-followup-misses')->everyFiveMinutes();
        $schedule->command('staff-presence:sweep')->everyMinute()->withoutOverlapping();
        $schedule->command('staff-shift:watchdog')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('staff-calls:audit-panel --hours=6')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('work:assign-unowned')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('superfone:reconcile-webhooks')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('ai-manager:audit --tier=fast')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('ai-manager:audit --tier=standard')->everyThirtyMinutes()->withoutOverlapping();
        $schedule->command('ai-manager:audit --tier=deep')->dailyAt('02:00')->timezone('Asia/Kolkata')->withoutOverlapping();
        $schedule->command('ai-manager:escalate')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('ai-manager:digest --kind=employee')->dailyAt('09:30')->timezone('Asia/Kolkata')->withoutOverlapping();
        $schedule->command('ai-manager:digest --kind=leaders')->dailyAt('10:00')->timezone('Asia/Kolkata')->withoutOverlapping();
        $schedule->command('ai-manager:daily-work-report')->dailyAt('22:30')->timezone('Asia/Kolkata')->withoutOverlapping();
        // Read-only check; logs a warning when provider phones drift (wrong format / duplicates).
        $schedule->command('providers:audit-phones')->weeklyOn(1, '09:00');
        $schedule->command('customers:audit-phones')->weeklyOn(1, '09:05');
        // Home-bundle cache is manual-rebuild only (admin Reset home cache).
        // Do not schedule customer:home-cache:warm — Hostinger keeps last build forever.
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
