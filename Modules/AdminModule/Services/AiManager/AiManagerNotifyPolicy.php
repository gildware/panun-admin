<?php

namespace Modules\AdminModule\Services\AiManager;

class AiManagerNotifyPolicy
{
    /**
     * @param  array{min_severity?: string, max_per_hour?: int, hold_presence?: list<string>, outside_hours?: string}  $settings
     * @return array{send: bool, reason: string}
     */
    public function decide(
        string $severity,
        string $presence,
        int $sentLastHour,
        bool $workingHours,
        array $settings = [],
    ): array {
        $minimum = (string) ($settings['min_severity'] ?? 'high');
        $cap = (int) ($settings['max_per_hour'] ?? 10);
        $hold = $settings['hold_presence'] ?? ['offline', 'on_break'];
        $outside = (string) ($settings['outside_hours'] ?? 'digest');

        if (! AiManagerSeverity::atLeast($severity, $minimum)) {
            return ['send' => false, 'reason' => 'below_severity'];
        }

        if (! $workingHours && $outside !== 'send') {
            return ['send' => false, 'reason' => 'quiet_hours'];
        }

        if (in_array($presence, $hold, true)) {
            return ['send' => false, 'reason' => 'presence'];
        }

        if ($cap > 0 && $sentLastHour >= $cap) {
            return ['send' => false, 'reason' => 'rate_cap'];
        }

        return ['send' => true, 'reason' => 'ok'];
    }

    /**
     * @return array{send: bool, reason: string}
     */
    public function decideFromConfig(string $severity, string $presence, int $sentLastHour, ?bool $workingHours = null): array
    {
        return $this->decide(
            $severity,
            $presence,
            $sentLastHour,
            $workingHours ?? AiManagerClock::isWorkingHours(),
            (array) config('ai_manager.notifications', []),
        );
    }
}
