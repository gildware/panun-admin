<?php

namespace Tests\Unit;

use Modules\LeadManagement\Services\LeadCreateJobFillService;
use Tests\TestCase;

class LeadCreateJobFillServiceTest extends TestCase
{
    public function test_urgency_follows_the_words_already_in_remarks(): void
    {
        $service = new LeadCreateJobFillService();

        $this->assertSame('next_day', $service->inferUrgency('Technician tomorrow morning'));
        $this->assertSame('same_day', $service->inferUrgency('Need someone today'));
        $this->assertSame('this_week', $service->inferUrgency('Can come this week'));
        $this->assertSame('this_week', $service->inferUrgency('Customer needs wooden door repair in Srinagar on Thursday.'));
        $this->assertNull($service->inferUrgency('Kitchen tap dripping'));
    }

    public function test_auto_created_lead_remarks_are_treated_as_stubs(): void
    {
        $service = new LeadCreateJobFillService();

        $this->assertTrue($service->isStubRemarks('Created from an unmatched Superfone call.'));
        $this->assertTrue($service->isStubRemarks('Created by staff from a Superfone call (new enquiry).'));
        $this->assertTrue($service->isStubRemarks('Created by staff from a WhatsApp chat (new enquiry).'));
        $this->assertTrue($service->isStubRemarks('No existing lead or booking matched this number, so a new lead was created.'));
        $this->assertFalse($service->isStubRemarks('Geyser not heating at Lal Chowk. Customer wants a technician tomorrow morning.'));
        $this->assertTrue($service->isStubRemarks("[Image received]\n[Image received]"));
        $this->assertTrue($service->isPlaceholderText('[System message — WhatsApp API did not deliver content (often Facebook/Meta OTP, poll, GIF, sticker, or business-to-business message)]'));
    }
}
