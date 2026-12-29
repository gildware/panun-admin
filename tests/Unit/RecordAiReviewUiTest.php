<?php

namespace Tests\Unit;

use Tests\TestCase;

class RecordAiReviewUiTest extends TestCase
{
    public function test_lead_and_booking_details_include_ai_review_button(): void
    {
        $lead = (string) file_get_contents(base_path('Modules/LeadManagement/Resources/views/admin/leads/partials/_show-redesign-ai.blade.php'));
        $card = (string) file_get_contents(base_path('Modules/LeadManagement/Resources/views/admin/partials/_record-ai-review.blade.php'));
        $booking = (string) file_get_contents(base_path('Modules/BookingModule/Resources/views/admin/booking/details.blade.php'));
        $repeat = (string) file_get_contents(base_path('Modules/BookingModule/Resources/views/admin/booking/repeat-booking-details.blade.php'));

        $this->assertStringContainsString('_record-ai-review', $lead);
        $this->assertStringContainsString('admin.lead.ai-review', $lead);
        $this->assertStringContainsString('data-record-ai-review', $card);
        $this->assertStringContainsString('Run now', $card);
        $this->assertStringContainsString('AI review', $card);
        $this->assertStringNotContainsString('window.alert', $card);
        $this->assertStringNotContainsString('window.confirm', $card);
        $this->assertStringContainsString('_record-ai-review', $booking);
        $this->assertStringContainsString('admin.booking.ai-review', $booking);
        $this->assertStringContainsString('_record-ai-review', $repeat);
        $this->assertStringContainsString('admin.booking.ai-review', $repeat);
    }

    public function test_lead_ai_review_is_not_limited_to_closed_leads(): void
    {
        $lead = (string) file_get_contents(base_path('Modules/LeadManagement/Resources/views/admin/leads/partials/_show-redesign-ai.blade.php'));

        $this->assertStringNotContainsString('@if($p && $closed)', $lead);
        $this->assertStringContainsString('aiReviewCanRun', $lead);
    }
}
