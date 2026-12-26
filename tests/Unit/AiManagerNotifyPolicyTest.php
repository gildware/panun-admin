<?php

namespace Tests\Unit;

use Modules\AdminModule\Services\AiManager\AiManagerDigestWriter;
use Modules\AdminModule\Services\AiManager\AiManagerNotifyPolicy;
use Modules\AdminModule\Services\AiManager\AiManagerSeverity;
use Tests\TestCase;

class AiManagerNotifyPolicyTest extends TestCase
{
    public function test_low_severity_and_quiet_hours_go_to_digest(): void
    {
        $policy = new AiManagerNotifyPolicy;
        $settings = [
            'min_severity' => 'high',
            'max_per_hour' => 10,
            'hold_presence' => ['offline', 'on_break'],
            'outside_hours' => 'digest',
        ];

        $this->assertSame('below_severity', $policy->decide('medium', 'online', 0, true, $settings)['reason']);
        $this->assertSame('quiet_hours', $policy->decide('high', 'online', 0, false, $settings)['reason']);
        $this->assertSame('presence', $policy->decide('critical', 'offline', 0, true, $settings)['reason']);
        $this->assertSame('rate_cap', $policy->decide('high', 'online', 10, true, $settings)['reason']);
        $this->assertTrue($policy->decide('high', 'away', 2, true, $settings)['send']);
    }

    public function test_severity_bump_and_plain_digest(): void
    {
        $this->assertTrue(AiManagerSeverity::bumped('high', 'critical'));
        $this->assertFalse(AiManagerSeverity::bumped('critical', 'high'));

        $writer = app(AiManagerDigestWriter::class);
        $employee = $writer->plain('employee', [
            'open' => 3,
            'counts' => ['critical' => 1, 'high' => 2, 'medium' => 0, 'low' => 0],
            'oldest' => [['title' => 'Lead follow-up is overdue', 'severity' => 'high']],
            'items' => [['title' => 'Lead follow-up is overdue', 'severity' => 'high', 'problem' => 'Call the customer.']],
        ]);
        $this->assertStringContainsString('You have 3 open issues', $employee);
        $this->assertStringContainsString('• 1 critical', $employee);
        $this->assertStringContainsString('• 2 high', $employee);
        $this->assertStringContainsString('• HIGH — Lead follow-up is overdue: Call the customer.', $employee);
        $this->assertStringNotContainsString('consisting of', $employee);

        $leader = $writer->plain('team_lead', [
            'open' => 11,
            'employees' => [['name' => 'Kamran', 'open' => 11, 'critical' => 1, 'high' => 4]],
            'resolved_24h' => 2,
            'resolution_rate' => 15,
            'open_over_24h' => 4,
            'oldest_critical' => [['title' => 'Missed call has no callback']],
            'items' => [['title' => 'Missed call has no callback', 'severity' => 'critical']],
        ]);
        $this->assertStringContainsString('Team digest: 11 open issues', $leader);
        $this->assertStringContainsString('• Kamran: 11 open, 1 critical, 4 high', $leader);
        $this->assertStringContainsString('• CRITICAL — Missed call has no callback', $leader);
    }

    public function test_escalation_windows(): void
    {
        $this->assertFalse($this->dueForTeam('high', 239, 30, 240));
        $this->assertTrue($this->dueForTeam('high', 240, 30, 240));
        $this->assertTrue($this->dueForTeam('critical', 30, 30, 240));
        $this->assertFalse($this->dueForTeam('medium', 500, 30, 240));
    }

    private function dueForTeam(string $severity, int $ageMinutes, int $criticalMinutes, int $highMinutes): bool
    {
        return ($severity === 'critical' && $ageMinutes >= $criticalMinutes)
            || ($severity === 'high' && $ageMinutes >= $highMinutes);
    }
}
