<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Services\LeadAiInsightService;
use Modules\LeadManagement\Services\LeadCreateJobFillService;
use Modules\LeadManagement\Services\LeadEvidenceService;
use Modules\LeadManagement\Services\LeadProgressService;
use Tests\TestCase;

class LeadAiReviewEvidenceTest extends TestCase
{
    public function test_whatsapp_placeholders_are_not_treated_as_job_details(): void
    {
        $fill = new LeadCreateJobFillService();
        $garbage = "[System message — WhatsApp API did not deliver content (often Facebook/Meta OTP, poll, GIF, sticker, or business-to-business message)]\n[Image received]\n[Image received]";

        $this->assertTrue($fill->isPlaceholderText($garbage));
        $this->assertTrue($fill->isStubRemarks($garbage));
        $this->assertFalse($fill->isPlaceholderText('Bush LED TV showing negative colours in Sumbal'));

        $filled = $fill->complete(['service_description' => $garbage], $garbage);
        $this->assertNull($filled['details']['service_description']);
        $this->assertNull($fill->cleanJobText($garbage));
        $this->assertSame('TV backlight is dead', $fill->cleanJobText("TV backlight is dead\n[Image received]"));
    }

    public function test_call_logs_prove_the_customer_phone_even_when_digits_were_not_spoken(): void
    {
        $ai = $this->insight();
        $lead = new Lead(['phone_number' => '+918899670281']);
        $facts = ['superfone_calls' => 5, 'connected_calls' => 3];

        $this->assertTrue($ai->phoneProven($lead, $facts, 'Support asked for a TV photo. Customer agreed.', null));
    }

    public function test_phone_is_unproven_when_there_are_no_calls_or_chats(): void
    {
        $evidence = $this->createMock(LeadEvidenceService::class);
        $evidence->method('messages')->willReturn(collect());
        $ai = new LeadAiInsightService($evidence, $this->createMock(LeadProgressService::class));
        $lead = new Lead(['phone_number' => '+918899670281']);

        $this->assertFalse($ai->phoneProven($lead, ['superfone_calls' => 0, 'connected_calls' => 0], 'No contact yet.', null));
    }

    public function test_unproven_delay_and_vague_price_claims_are_dropped(): void
    {
        $ai = $this->insight();
        $lead = new Lead([
            'phone_number' => '+918899670281',
            'date_time_of_lead_received' => Carbon::parse('2027-01-02 12:03:55'),
        ]);
        $progress = new LeadProgress(['quoted_price' => null]);
        $facts = [
            'first_contact_at' => Carbon::parse('2027-01-02 12:08:27'),
            'superfone_calls' => 5,
            'connected_calls' => 3,
        ];
        $refs = [
            'F16766' => [
                'ref' => 'F16766',
                'title' => 'Customer call · connected',
                'body' => 'Support: isko 4000 lagenge. User: Aane ki zaroorat nahi hai usko.',
            ],
        ];

        $kept = $ai->verifiedHandlingIssues(
            ['delayed initial response', 'vague preliminary pricing'],
            $refs,
            $facts,
            $lead,
            $progress,
            $refs['F16766']['body']
        );

        $this->assertSame([], $kept);
    }

    public function test_self_resolved_pipe_is_not_classified_as_went_local(): void
    {
        $ai = $this->insight();
        $cause = $ai->reconcileCause(
            'went_local',
            'unserviceable',
            'The customer realized the pipe was simply frozen and unblocked itself naturally.',
            'Nahi phir woh ho gaya. Woh jam gayi thi pipe, woh khul gayi phir pani se.',
            'It got frozen, and it opened automatically.'
        );

        $this->assertSame('unserviceable', $cause);
    }

    public function test_spoken_repair_quote_is_detected_from_the_call(): void
    {
        $ai = $this->insight();

        $this->assertSame(4000, $ai->spokenQuote('technician se check kiya toh unhone bola isko 4000 lagenge'));
    }

    private function insight(): LeadAiInsightService
    {
        return new LeadAiInsightService(
            $this->createMock(LeadEvidenceService::class),
            $this->createMock(LeadProgressService::class),
        );
    }
}
