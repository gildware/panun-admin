<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Services\LeadFollowupService;
use Tests\TestCase;

class LeadFollowupServiceTest extends TestCase
{
    private LeadFollowupService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new LeadFollowupService;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_ai_default_followup_is_tomorrow_at_eleven(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-11 15:40:00'));

        $followUpAt = $this->service->defaultAiNextFollowupAt();

        $this->assertTrue($followUpAt->equalTo(Carbon::parse('2026-09-12 11:00:00')));
    }

    public function test_first_human_assign_pushes_past_due_by_one_hour(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-11 10:30:00'));
        $lead = new Lead([
            'lead_type' => Lead::TYPE_UNKNOWN,
            'handled_by' => Lead::HANDLED_BY_AI,
            'next_followup_at' => Carbon::parse('2026-09-11 10:00:00'),
        ]);

        $changed = $this->service->applyFirstHumanAssignFollowupGrace(
            $lead,
            Lead::HANDLED_BY_AI,
            'employee-uuid'
        );

        $this->assertTrue($changed);
        $this->assertTrue($lead->next_followup_at->equalTo(Carbon::parse('2026-09-11 11:30:00')));
    }

    public function test_first_human_assign_keeps_due_when_more_than_one_hour_remains(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-11 11:00:00'));
        $originalDue = Carbon::parse('2026-09-11 16:00:00');
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
            'handled_by' => Lead::HANDLED_BY_AI,
            'next_followup_at' => $originalDue->copy(),
        ]);

        $changed = $this->service->applyFirstHumanAssignFollowupGrace(
            $lead,
            Lead::HANDLED_BY_AI,
            'employee-uuid'
        );

        $this->assertFalse($changed);
        $this->assertTrue($lead->next_followup_at->equalTo($originalDue));
    }

    public function test_human_to_human_reassign_does_not_move_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-11 10:30:00'));
        $originalDue = Carbon::parse('2026-09-11 10:00:00');
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
            'handled_by' => 'employee-a',
            'next_followup_at' => $originalDue->copy(),
        ]);

        $changed = $this->service->applyFirstHumanAssignFollowupGrace(
            $lead,
            'employee-a',
            'employee-b'
        );

        $this->assertFalse($changed);
        $this->assertTrue($lead->next_followup_at->equalTo($originalDue));
    }

    public function test_clear_pending_followup_when_lead_is_closed(): void
    {
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
            'next_followup_at' => Carbon::parse('2026-10-20 16:00:00'),
        ]);

        $cleared = $this->service->clearPendingFollowupIfClosed($lead, false);

        $this->assertTrue($cleared);
        $this->assertNull($lead->next_followup_at);
    }

    public function test_clear_pending_followup_keeps_due_when_lead_is_open(): void
    {
        $due = Carbon::parse('2026-10-20 16:00:00');
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
            'next_followup_at' => $due->copy(),
        ]);

        $cleared = $this->service->clearPendingFollowupIfClosed($lead, true);

        $this->assertFalse($cleared);
        $this->assertTrue($lead->next_followup_at->equalTo($due));
    }

    public function test_closed_customer_lead_cannot_keep_a_pending_followup(): void
    {
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
        ]);

        $this->assertFalse($this->service->leadAllowsPendingFollowup($lead, false));
        $this->assertTrue($this->service->leadAllowsPendingFollowup($lead, true));
    }

    public function test_future_customer_keeps_followup_when_closed(): void
    {
        $due = Carbon::parse('2026-10-20 16:00:00');
        $lead = new Lead([
            'lead_type' => Lead::TYPE_FUTURE_CUSTOMER,
            'next_followup_at' => $due->copy(),
        ]);

        $this->assertTrue($this->service->leadAllowsPendingFollowup($lead, false));

        $cleared = $this->service->clearPendingFollowupIfClosed($lead, false);

        $this->assertFalse($cleared);
        $this->assertTrue($lead->next_followup_at->equalTo($due));
    }

    public function test_closed_customer_clear_also_removes_followup_reason(): void
    {
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
            'next_followup_at' => Carbon::parse('2027-01-01 11:24:00'),
            'next_followup_reason' => 'Call tomorrow',
        ]);

        $cleared = $this->service->clearPendingFollowupIfClosed($lead, false);

        $this->assertTrue($cleared);
        $this->assertNull($lead->next_followup_at);
        $this->assertNull($lead->next_followup_reason);
    }

    public function test_superfone_due_on_closed_lead_uses_call_time_not_stale_next(): void
    {
        $takenAt = Carbon::parse('2026-10-21 15:34:33');
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
            'next_followup_at' => Carbon::parse('2026-10-20 16:00:00'),
        ]);

        $due = $this->service->dueFollowupAtForCallSync($lead, $takenAt, false);

        $this->assertTrue($due->equalTo($takenAt));
    }

    public function test_superfone_due_on_open_lead_uses_next_followup_at(): void
    {
        $takenAt = Carbon::parse('2026-10-21 15:34:33');
        $next = Carbon::parse('2026-10-22 10:00:00');
        $lead = new Lead([
            'lead_type' => Lead::TYPE_CUSTOMER,
            'next_followup_at' => $next->copy(),
        ]);

        $due = $this->service->dueFollowupAtForCallSync($lead, $takenAt, true);

        $this->assertTrue($due->equalTo($next));
    }

    public function test_reschedule_after_due_is_marked_missed(): void
    {
        $lead = new Lead([
            'date_time_of_lead_received' => Carbon::parse('2026-11-17 21:19:48'),
        ]);

        $reschedule = new LeadFollowup([
            'followup_status' => LeadFollowup::STATUS_RESCHEDULE,
            'due_followup_at' => Carbon::parse('2026-11-18 10:00:00'),
            'next_followup_at' => Carbon::parse('2026-11-19 12:00:00'),
        ]);
        $reschedule->id = 9466;
        $reschedule->created_at = Carbon::parse('2026-11-18 10:02:32');

        $early = new LeadFollowup([
            'followup_status' => LeadFollowup::STATUS_RESCHEDULE,
            'due_followup_at' => Carbon::parse('2026-11-18 10:00:00'),
            'next_followup_at' => Carbon::parse('2026-11-18 11:00:00'),
        ]);
        $early->id = 1;
        $early->created_at = Carbon::parse('2026-11-18 09:30:00');

        $meta = $this->service->buildFollowupDelayMeta($lead, new Collection([$reschedule, $early]));

        $this->assertFalse($meta[9466]['on_time']);
        $this->assertSame(3, $meta[9466]['delay_minutes']);
        $this->assertNull($meta[9466]['early_label']);
        $this->assertTrue($meta[1]['on_time']);
        $this->assertSame(30, $meta[1]['early_minutes']);
        $this->assertNotEmpty($meta[1]['early_label']);
    }
}
