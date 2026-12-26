<?php

namespace Tests\Unit;

use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Tests\TestCase;

class CallWrapupRulesTest extends TestCase
{
    public function test_superfone_auto_remarks_are_not_human_notes(): void
    {
        $auto = "Superfone inbound call\nAnswered · 1:12\nAgent: Saima";

        $this->assertFalse(CallWrapupService::remarksAreHuman($auto));
        $this->assertTrue(CallWrapupService::remarksAreAutoOnly($auto));
        $this->assertFalse(CallWrapupService::remarksAreHuman($auto, 'Customer asked for AC service'));
        $this->assertFalse(CallWrapupService::remarksAreHuman($auto."\n\nCustomer asked for AC service", 'Customer asked for AC service'));
    }

    public function test_human_remarks_count_after_auto_call_text(): void
    {
        $merged = "Superfone inbound call\nAnswered · 1:12\nAgent: Saima\n\nCustomer wants a callback tomorrow morning.";

        $this->assertTrue(CallWrapupService::remarksAreHuman($merged));
        $this->assertFalse(CallWrapupService::remarksAreAutoOnly($merged));
        $this->assertTrue(CallWrapupService::remarksAreHuman('Customer wants a callback tomorrow morning.'));
        $this->assertFalse(CallWrapupService::remarksAreHuman('too short'));
        $this->assertFalse(CallWrapupService::remarksAreHuman('Superfone outbound call'));
    }

    public function test_finished_calls_include_ended_and_final_outcomes(): void
    {
        $ended = new SuperfoneCall(['ended_at' => now(), 'outcome' => null, 'disposition' => 'ACTIVE']);
        $this->assertTrue(CallWrapupService::callIsFinished($ended));

        $answered = new SuperfoneCall(['ended_at' => null, 'outcome' => 'answered', 'disposition' => 'ANSWER']);
        $this->assertTrue(CallWrapupService::callIsFinished($answered));

        $ringing = new SuperfoneCall(['ended_at' => null, 'outcome' => 'answered', 'disposition' => 'RINGING']);
        $this->assertFalse(CallWrapupService::callIsFinished($ringing));

        $active = new SuperfoneCall(['ended_at' => null, 'outcome' => null, 'disposition' => 'ACTIVE']);
        $this->assertFalse(CallWrapupService::callIsFinished($active));
    }

    public function test_staff_name_normalization_collapses_case_and_spaces(): void
    {
        $this->assertSame('saima khan', CallWrapupService::normalizeStaffName('  Saima   Khan '));
        $this->assertSame('mariya', CallWrapupService::normalizeStaffName('Mariya'));
    }

    public function test_not_relevant_reason_combines_preset_and_details(): void
    {
        $this->assertSame(
            'Wrong number — Caller was looking for another business.',
            CallWrapupService::buildSkipReason('Wrong number', 'Caller was looking for another business.')
        );
        $this->assertSame(
            'Courier delivery driver calling for gate.',
            CallWrapupService::buildSkipReason('Other', 'Courier delivery driver calling for gate.')
        );

        try {
            CallWrapupService::buildSkipReason('Wrong number', '');
            $this->fail('Expected missing details for selected reason to throw InvalidArgumentException.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        CallWrapupService::buildSkipReason('Other', 'short');
    }

    public function test_unassigned_call_snooze_is_scoped_per_user_and_call(): void
    {
        $service = app(CallWrapupService::class);
        $userA = new \Modules\UserManagement\Entities\User;
        $userA->id = 'user-a-test';
        $userB = new \Modules\UserManagement\Entities\User;
        $userB->id = 'user-b-test';
        $call = new SuperfoneCall;
        $call->id = 999991;

        \Illuminate\Support\Facades\Cache::forget($service->snoozeKey($userA, 999991));
        \Illuminate\Support\Facades\Cache::forget($service->snoozeKey($userB, 999991));

        $this->assertFalse($service->isSnoozedFor($userA, 999991));
        $service->snoozeFor($userA, $call, 15);
        $this->assertTrue($service->isSnoozedFor($userA, 999991));
        $this->assertFalse($service->isSnoozedFor($userB, 999991));

        \Illuminate\Support\Facades\Cache::forget($service->snoozeKey($userA, 999991));
    }

    public function test_wrapup_status_distinguishes_pending_wrapped_and_not_relevant(): void
    {
        $pending = new SuperfoneCall(['wrapup_completed_at' => null, 'wrapup_skip_reason' => null]);
        $this->assertSame('pending', $pending->wrapupStatus());
        $this->assertFalse($pending->isWrappedUp());

        $wrapped = new SuperfoneCall(['wrapup_completed_at' => now(), 'wrapup_skip_reason' => null]);
        $this->assertSame('wrapped', $wrapped->wrapupStatus());
        $this->assertTrue($wrapped->isWrappedUp());

        $notRelevant = new SuperfoneCall(['wrapup_completed_at' => now(), 'wrapup_skip_reason' => 'Wrong number — Caller dialed by mistake.']);
        $this->assertSame('not_relevant', $notRelevant->wrapupStatus());
        $this->assertTrue($notRelevant->isWrappedUp());
    }

    public function test_snooze_many_snoozes_multiple_calls_for_one_user_only(): void
    {
        $service = app(CallWrapupService::class);
        $userA = new \Modules\UserManagement\Entities\User;
        $userA->id = 'user-a-bulk';
        $userB = new \Modules\UserManagement\Entities\User;
        $userB->id = 'user-b-bulk';

        foreach ([999992, 999993] as $id) {
            \Illuminate\Support\Facades\Cache::forget($service->snoozeKey($userA, $id));
            \Illuminate\Support\Facades\Cache::forget($service->snoozeKey($userB, $id));
        }

        $count = $service->snoozeManyFor($userA, [999992, '999993', 999992, 0, -5], 15);
        $this->assertSame(2, $count);
        $this->assertTrue($service->isSnoozedFor($userA, 999992));
        $this->assertTrue($service->isSnoozedFor($userA, 999993));
        $this->assertFalse($service->isSnoozedFor($userB, 999992));

        foreach ([999992, 999993] as $id) {
            \Illuminate\Support\Facades\Cache::forget($service->snoozeKey($userA, $id));
        }
    }
}
