<?php

namespace Tests\Unit;

use Modules\AdminModule\Services\AiManager\AiManagerSettings;
use Tests\TestCase;

class AiManagerSettingsTest extends TestCase
{
    public function test_defaults_include_remaining_rules_and_tabs(): void
    {
        $defaults = AiManagerSettings::defaults();

        $this->assertTrue($defaults['enabled']);
        $this->assertFalse($defaults['assistant_enabled']);
        $this->assertSame(5, $defaults['audit']['fast_minutes']);
        $this->assertArrayHasKey('booking.unassigned', $defaults['rules']);
        $this->assertArrayHasKey('whatsapp.human_waiting', $defaults['rules']);
        $this->assertArrayHasKey('whatsapp.unread_inbound', $defaults['rules']);
        $this->assertArrayNotHasKey('whatsapp.draft_stale', $defaults['rules']);
        $this->assertArrayNotHasKey('whatsapp.old_drafts', $defaults['rules']);
        $this->assertArrayHasKey('task.overdue', $defaults['rules']);
        $this->assertArrayHasKey('customer.phone_format', $defaults['rules']);
        $this->assertSame('lead.no_followup', array_key_exists('lead.no_followup', $defaults['rules']) ? 'lead.no_followup' : '');
        $this->assertContains('rules', AiManagerSettings::TABS);
        $this->assertContains('kb', AiManagerSettings::TABS);
        $this->assertFalse($defaults['digest']['whatsapp']);
        $this->assertTrue($defaults['digest']['daily_work_enabled']);
        $this->assertSame('22:30', $defaults['digest']['daily_work_at']);
    }

    public function test_tab_keys_cover_notification_hours(): void
    {
        $this->assertContains('assistant_enabled', AiManagerSettings::tabKeys('general'));
        $this->assertContains('assistant_enabled', AiManagerSettings::tabKeys('assistant'));
        $this->assertContains('notifications.working_hours_start', AiManagerSettings::tabKeys('notifications'));
        $this->assertContains('digest.daily_work_at', AiManagerSettings::tabKeys('notifications'));
        $this->assertContains('escalation.critical_minutes', AiManagerSettings::tabKeys('escalation'));
        $this->assertSame(30, (int) (config('ai_manager.rules')['lead.unassigned']['minutes'] ?? 0));
    }
}
