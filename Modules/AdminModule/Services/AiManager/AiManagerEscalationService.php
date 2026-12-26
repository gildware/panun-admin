<?php

namespace Modules\AdminModule\Services\AiManager;

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;

class AiManagerEscalationService
{
    public function __construct(
        private readonly AiManagerNotifier $notifier,
        private readonly AiManagerStaff $staff,
    ) {}

    /**
     * @return array{flushed: int, team: int, super: int}
     */
    public function run(bool $dryRun = false): array
    {
        AiManagerSettings::apply();
        $flushed = $dryRun ? 0 : $this->notifier->flushDeferred();
        $team = 0;
        $super = 0;

        if (! config('ai_manager.enabled') || ! config('ai_manager.escalation.enabled') || config('ai_manager.escalation.chain') === 'none' || ! Schema::hasTable('ai_manager_findings')) {
            return ['flushed' => $flushed, 'team' => $team, 'super' => $super];
        }

        $criticalMinutes = (int) config('ai_manager.escalation.critical_minutes', 30);
        $highMinutes = (int) config('ai_manager.escalation.high_minutes', 240);
        $superHours = (int) config('ai_manager.escalation.super_admin_hours', 24);
        $recipients = $this->staff->escalationRecipients();

        $findings = AiManagerFinding::query()->currentlyOpen()->orderBy('first_detected_at')->limit(500)->get();
        foreach ($findings as $finding) {
            $started = $finding->first_detected_at ? Carbon::parse($finding->first_detected_at) : now();
            $ageMinutes = $started->diffInMinutes(now());
            $level = (int) ($finding->escalation_level ?? 0);

            $dueTeam = ($finding->severity === 'critical' && $ageMinutes >= $criticalMinutes)
                || ($finding->severity === 'high' && $ageMinutes >= $highMinutes)
                || ($finding->severity === 'critical' && $ageMinutes >= $highMinutes);

            if ($dueTeam && $level < 1) {
                $team++;
                if (! $dryRun && AiManagerClock::isWorkingHours()) {
                    $this->notifier->notifyEscalation($finding, $recipients);
                    $finding->escalation_level = 1;
                    $finding->escalated_at = now();
                    $finding->team_lead_user_id = $recipients->first()?->id;
                    $finding->save();
                    $level = 1;
                }
            }

            if ($ageMinutes >= ($superHours * 60) && $level < 2 && ($level >= 1 || ! $dueTeam)) {
                $super++;
                if (! $dryRun) {
                    $finding->escalation_level = 2;
                    $finding->escalated_at = $finding->escalated_at ?? now();
                    $finding->save();
                }
            }
        }

        return ['flushed' => $flushed, 'team' => $team, 'super' => $super];
    }
}
