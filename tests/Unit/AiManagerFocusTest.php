<?php

namespace Tests\Unit;

use Modules\AdminModule\Services\AiManager\AiManagerFocus;
use PHPUnit\Framework\TestCase;

class AiManagerFocusTest extends TestCase
{
    public function test_rule_focus_and_url(): void
    {
        $this->assertSame('next_followup_at', AiManagerFocus::forRule('lead.no_followup'));
        $this->assertSame('area_id', AiManagerFocus::forRule('lead.customer_missing_fields', 'area_id'));
        $this->assertSame('start_hunting', AiManagerFocus::forRule('lead.customer_not_hunting'));
        $this->assertSame('booking_followup', AiManagerFocus::forRule('booking.followup_overdue'));

        $url = AiManagerFocus::url('http://127.0.0.1:8000/admin/lead/21', 'next_followup_at');
        $this->assertSame('http://127.0.0.1:8000/admin/lead/21?focus=next_followup_at', $url);

        $withQuery = AiManagerFocus::url('/admin/booking/details/abc?web_page=followups', 'booking_followup');
        $this->assertStringContainsString('web_page=followups', $withQuery);
        $this->assertStringContainsString('focus=booking_followup', $withQuery);
    }

    public function test_step_focus_map(): void
    {
        $this->assertSame('create_booking', AiManagerFocus::forStep('lead.customer.create_booking'));
        $this->assertSame('booking_status', AiManagerFocus::forStep('booking.touchpoint.service_day'));
        $this->assertSame('', AiManagerFocus::forStep('unknown.step'));
    }
}
