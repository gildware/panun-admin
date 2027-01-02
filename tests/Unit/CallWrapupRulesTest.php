<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Tests\TestCase;

class CallWrapupRulesTest extends TestCase
{
    public function test_whatsapp_recipient_name_falls_back_across_customer_booking_and_lead(): void
    {
        $resolve = fn (array $candidates, array $ctx = [], ?string $bookingId = null) => \Modules\LeadManagement\Services\CallWrapupWhatsAppService::resolveRecipientName($candidates, $ctx, '+919999000123', $bookingId);

        $this->assertSame('Sana Mir', $resolve(['Unknown', '9999000123', 'Sana Mir']));
        $this->assertSame('Adnan Bhat', $resolve([''], ['profile' => ['fields' => ['customer_full_name' => 'Adnan Bhat']]]));
        $this->assertSame('Imran Dar', $resolve([''], ['bookings' => [
            ['id' => 'other', 'fields' => ['customer_full_name' => 'Someone Else', 'customer_phone' => '8888000000']],
            ['id' => 'mine', 'fields' => ['customer_full_name' => 'Imran Dar', 'customer_phone' => '9999000123']],
        ]]));
        $this->assertSame('Mehak Jan', $resolve([''], ['leads' => [['id' => 1, 'fields' => ['customer_full_name' => 'Mehak Jan']]]]));
        $this->assertSame('', $resolve(['', 'Unknown'], ['leads' => [['id' => 1, 'fields' => []]]]));
    }

    public function test_presence_heartbeat_is_allowed_during_wrapup(): void
    {
        $request = Request::create('/admin/staff-presence/heartbeat', 'POST');
        $route = new \Illuminate\Routing\Route(['POST'], 'admin/staff-presence/heartbeat', []);
        $route->name('admin.staff-presence.heartbeat');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);

        $this->assertTrue(app(CallWrapupService::class)->requestAllowedDuringWrapup($request, new SuperfoneCall()));
    }

    public function test_linked_record_order_after_wrapup(): void
    {
        $this->assertSame(['lead'], CallWrapupService::orderLinkedRecordUrls('lead', null, false));
        $this->assertSame(['booking'], CallWrapupService::orderLinkedRecordUrls(null, 'booking', false));
        $this->assertSame(['lead', 'booking'], CallWrapupService::orderLinkedRecordUrls('lead', 'booking', true));
        $this->assertSame(['booking', 'lead'], CallWrapupService::orderLinkedRecordUrls('lead', 'booking', false));
        $this->assertSame([], CallWrapupService::orderLinkedRecordUrls(null, null, false));
    }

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

    public function test_not_relevant_reasons_include_provider_help_and_enquiry(): void
    {
        $this->assertSame(
            [
                'Wrong number',
                'Spam / telemarketing',
                'Personal / internal call',
                'Duplicate / test call',
                'General enquiry (not a lead or booking)',
                'Provider app help',
                'Provider general enquiry',
                'Other',
            ],
            CallWrapupService::NOT_RELEVANT_REASONS
        );
        $this->assertNotContains('Provider app help', CallWrapupService::SKIP_DISALLOWED_KNOWN_PARTY_REASONS);
        $this->assertNotContains('Provider general enquiry', CallWrapupService::SKIP_DISALLOWED_KNOWN_PARTY_REASONS);
        $this->assertSame(
            'Provider app help — Provider could not open the job in the app.',
            CallWrapupService::buildSkipReason('Provider app help', 'Provider could not open the job in the app.')
        );
        $this->assertSame(
            'Provider general enquiry — Provider asked about payout timing.',
            CallWrapupService::buildSkipReason('Provider general enquiry', 'Provider asked about payout timing.')
        );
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

    public function test_lock_snooze_pauses_wrapup_lock_for_five_minutes_per_call(): void
    {
        $service = app(CallWrapupService::class);
        $userA = new \Modules\UserManagement\Entities\User;
        $userA->id = 'user-a-lock-test';
        $userB = new \Modules\UserManagement\Entities\User;
        $userB->id = 'user-b-lock-test';
        $callA = new SuperfoneCall;
        $callA->id = 91001;
        $callB = new SuperfoneCall;
        $callB->id = 91002;

        $service->clearLockSnoozeFor($userA, 91001);
        $service->clearLockSnoozeFor($userA, 91002);
        $service->clearLockSnoozeFor($userB, 91001);
        $this->travelTo(now()->startOfSecond());

        try {
            $this->assertSame(0, $service->lockSnoozeRemainingFor($userA, 91001));
            $this->assertSame(300, $service->snoozeLockFor($userA, $callA, 15));
            $this->assertSame(0, $service->lockSnoozeRemainingFor($userA, 91002));
            $this->assertSame(0, $service->lockSnoozeRemainingFor($userB, 91001));
            $this->assertTrue($service->lockSnoozeIsHiddenFor($userA, 91001));
            $this->assertFalse($service->lockSnoozeIsHiddenFor($userA, 91002));
            $this->assertSame(1, $service->lockSnoozeCountFor($userA, 91001));

            \Illuminate\Support\Facades\Cache::put(
                $service->lockSnoozeKey($userA, 91001),
                [
                    'until' => now()->addMinutes(15)->getTimestamp(),
                    'count' => 1,
                    'open' => false,
                ],
                now()->addDay()
            );
            $this->assertSame(300, $service->lockSnoozeRemainingFor($userA, 91001));
            $this->assertSame(300, $service->lockSnoozeRemainingFor($userA, 91001));

            $this->travel(299)->seconds();
            $this->assertSame(1, $service->lockSnoozeRemainingFor($userA, 91001));
            $this->travel(1)->seconds();
            $this->assertSame(0, $service->lockSnoozeRemainingFor($userA, 91001));
            $this->assertSame(1, $service->lockSnoozeCountFor($userA, 91001));
            $this->assertFalse($service->canSnoozeLockFor($userA, 91001));

            $this->assertSame(0, $service->snoozeLockFor($userA, $callA));
            $this->assertSame(1, $service->lockSnoozeCountFor($userA, 91001));
            $this->assertFalse($service->canSnoozeLockFor($userA, 91001));

            \Illuminate\Support\Facades\Cache::put(
                $service->lockSnoozeKey($userA, 91001),
                [
                    'until' => now()->addMinutes(5)->getTimestamp(),
                    'count' => 1,
                    'open' => false,
                ],
                now()->addDay()
            );
            $service->openLockSnoozeFor($userA, 91001);
            $this->assertTrue($service->lockSnoozeIsOpenFor($userA, 91001));
            $this->assertFalse($service->lockSnoozeIsHiddenFor($userA, 91001));
            $this->assertSame(1, $service->lockSnoozeCountFor($userA, 91001));

            $this->travel(300)->seconds();
            $this->assertSame(0, $service->lockSnoozeRemainingFor($userA, 91001));
            $service->openLockSnoozeFor($userA, 91001);
            $this->assertSame(1, $service->lockSnoozeCountFor($userA, 91001));
            $this->assertFalse($service->canSnoozeLockFor($userA, 91001));

            $service->clearLockSnoozeFor($userA, 91001);
            $this->assertSame(0, $service->lockSnoozeRemainingFor($userA, 91001));
            $this->assertSame(0, $service->lockSnoozeCountFor($userA, 91001));
        } finally {
            $service->clearLockSnoozeFor($userA, 91001);
            $service->clearLockSnoozeFor($userA, 91002);
            $this->travelBack();
        }
    }

    public function test_lock_snooze_uses_admin_settings_and_caps_concurrent_calls(): void
    {
        $service = app(CallWrapupService::class);
        $user = new \Modules\UserManagement\Entities\User;
        $user->id = 'user-concurrent-lock-test';

        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_calls');
        \Illuminate\Support\Facades\Schema::create('superfone_calls', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('employee_user_id')->nullable();
            $table->string('customer_phone')->nullable();
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        \Illuminate\Support\Facades\Schema::dropIfExists('business_settings');
        \Illuminate\Support\Facades\Schema::create('business_settings', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key_name')->nullable();
            $table->longText('live_values')->nullable();
            $table->longText('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode', 20)->default('live');
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });

        $callA = SuperfoneCall::query()->create([
            'employee_user_id' => $user->id,
            'customer_phone' => '+911111111111',
            'wrapup_required_at' => now()->subMinutes(3),
        ]);
        $callB = SuperfoneCall::query()->create([
            'employee_user_id' => $user->id,
            'customer_phone' => '+912222222222',
            'wrapup_required_at' => now()->subMinutes(2),
        ]);
        $callC = SuperfoneCall::query()->create([
            'employee_user_id' => $user->id,
            'customer_phone' => '+913333333333',
            'wrapup_required_at' => now()->subMinute(),
        ]);

        $service->clearLockSnoozeFor($user, (int) $callA->id);
        $service->clearLockSnoozeFor($user, (int) $callB->id);
        $service->clearLockSnoozeFor($user, (int) $callC->id);
        $this->travelTo(now()->startOfSecond());

        try {
            $service->saveLockSnoozeSettings(3, 2);
            $this->assertSame(3, $service->lockSnoozeMinutes());
            $this->assertSame(2, $service->lockSnoozeMaxConcurrent());
            $this->assertSame(180, $service->snoozeLockFor($user, $callA));
            $this->assertSame(180, $service->snoozeLockFor($user, $callB));
            $this->assertSame(2, $service->hiddenLockSnoozeCountFor($user));
            $this->assertFalse($service->canSnoozeLockFor($user, (int) $callC->id));
            $this->assertSame(0, $service->snoozeLockFor($user, $callC));
            $this->assertFalse($service->lockSnoozeIsHiddenFor($user, (int) $callC->id));
            $this->assertSame('You can snooze at most 2 calls at a time.', $service->lockSnoozeDeniedMessageFor($user, (int) $callC->id));

            $service->openLockSnoozeFor($user, (int) $callA->id);
            $this->assertSame(1, $service->hiddenLockSnoozeCountFor($user));
            $this->assertTrue($service->canSnoozeLockFor($user, (int) $callC->id));
            $this->assertSame(180, $service->snoozeLockFor($user, $callC));
        } finally {
            $service->clearLockSnoozeFor($user, (int) $callA->id);
            $service->clearLockSnoozeFor($user, (int) $callB->id);
            $service->clearLockSnoozeFor($user, (int) $callC->id);
            $this->travelBack();
        }
    }

    public function test_wrapup_status_distinguishes_not_required_pending_wrapped_and_not_relevant(): void
    {
        $notRequired = new SuperfoneCall(['wrapup_required_at' => null, 'wrapup_completed_at' => null, 'wrapup_skip_reason' => null]);
        $this->assertSame('not_required', $notRequired->wrapupStatus());
        $this->assertFalse($notRequired->isWrappedUp());

        $pending = new SuperfoneCall(['wrapup_required_at' => now(), 'wrapup_completed_at' => null, 'wrapup_skip_reason' => null]);
        $this->assertSame('pending', $pending->wrapupStatus());
        $this->assertFalse($pending->isWrappedUp());

        $wrapped = new SuperfoneCall(['wrapup_required_at' => now(), 'wrapup_completed_at' => now(), 'wrapup_skip_reason' => null]);
        $this->assertSame('wrapped', $wrapped->wrapupStatus());
        $this->assertTrue($wrapped->isWrappedUp());

        $notRelevant = new SuperfoneCall(['wrapup_required_at' => now(), 'wrapup_completed_at' => now(), 'wrapup_skip_reason' => 'Wrong number — Caller dialed by mistake.']);
        $this->assertSame('not_relevant', $notRelevant->wrapupStatus());
        $this->assertTrue($notRelevant->isWrappedUp());
    }

    public function test_pending_queue_and_alerts_exclude_pre_rollout_calls_without_wrapup_required_at(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_calls');
        \Illuminate\Support\Facades\Schema::dropIfExists('leads');
        \Illuminate\Support\Facades\Schema::dropIfExists('bookings');
        \Illuminate\Support\Facades\Schema::dropIfExists('lead_followups');
        \Illuminate\Support\Facades\Schema::dropIfExists('providers');
        \Illuminate\Support\Facades\Schema::dropIfExists('users');

        \Illuminate\Support\Facades\Schema::create('users', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('providers', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('id')->primary();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('leads', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number', 32)->nullable();
            $table->string('handled_by', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('bookings', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->string('assignee_id', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('lead_followups', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create('superfone_calls', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('customer_phone', 32)->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('disposition', 32)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('booking_id', 64)->nullable();
            $table->unsignedBigInteger('booking_followup_id')->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('wrapup_skip_reason', 500)->nullable();
            $table->text('summary_text')->nullable();
            $table->json('payloads')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Pre-rollout call from yesterday (no wrapup_required_at): must NOT enter queue or alerts.
        SuperfoneCall::query()->create([
            'customer_phone' => '9876500111',
            'customer_phone_digits' => '9876500111',
            'direction' => 'INBOUND',
            'outcome' => 'answered',
            'started_at' => now()->subDay(),
            'ended_at' => now()->subDay()->addMinutes(2),
            'employee_user_id' => null,
            'wrapup_required_at' => null,
            'wrapup_completed_at' => null,
        ]);

        // Post-rollout call (wrapup_required_at set): MUST enter queue and alerts.
        $requiredCall = SuperfoneCall::query()->create([
            'customer_phone' => '9876500222',
            'customer_phone_digits' => '9876500222',
            'direction' => 'INBOUND',
            'outcome' => 'answered',
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(8),
            'employee_user_id' => null,
            'wrapup_required_at' => now()->subMinutes(8),
            'wrapup_completed_at' => null,
        ]);

        $service = app(CallWrapupService::class);
        $queue = $service->pendingQueue();
        $this->assertSame([(int) $requiredCall->id], $queue->pluck('id')->map(fn ($id) => (int) $id)->all());

        $user = new \Modules\UserManagement\Entities\User;
        $user->id = 'emp-alert-test';
        $alert = $service->pendingAlertFor($user);
        $this->assertNotNull($alert);
        $this->assertSame((int) $requiredCall->id, (int) $alert['call_id']);
        $this->assertSame(1, (int) $alert['queue_count']);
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

    public function test_not_relevant_guard_blocks_answered_call_on_open_lead_for_staff(): void
    {
        $decision = CallWrapupService::evaluateNotRelevantDecision([
            'caller_kind' => 'customer',
            'caller_label' => 'Bilal Ahmad',
            'has_open_lead' => true,
            'open_lead_label' => 'Lead #412 · Bilal Ahmad',
            'outcome' => 'answered',
            'duration_seconds' => 42,
            'is_super_admin' => false,
        ]);

        $this->assertSame('blocked', $decision['status']);
        $this->assertTrue($decision['audit_flag']);
        $this->assertStringContainsString('Lead #412', (string) $decision['block_reason']);
        $this->assertContains('Wrong number', $decision['disallowed_categories']);
        $this->assertContains('Spam / telemarketing', $decision['disallowed_categories']);

        // Super-admin gets a guarded confirm override instead of a hard lockout.
        $superDecision = CallWrapupService::evaluateNotRelevantDecision([
            'caller_kind' => 'customer',
            'caller_label' => 'Bilal Ahmad',
            'has_open_lead' => true,
            'open_lead_label' => 'Lead #412 · Bilal Ahmad',
            'outcome' => 'answered',
            'duration_seconds' => 42,
            'is_super_admin' => true,
        ]);

        $this->assertSame('confirm', $superDecision['status']);
        $this->assertTrue($superDecision['requires_confirm']);
        $this->assertSame(CallWrapupService::SKIP_DETAILS_MIN_CONFIRM, $superDecision['min_details']);
    }

    public function test_not_relevant_guard_requires_confirm_for_known_party_or_long_answered_call(): void
    {
        $knownProviderShort = CallWrapupService::evaluateNotRelevantDecision([
            'caller_kind' => 'provider',
            'caller_label' => 'Kashmir Cool Care',
            'has_open_lead' => false,
            'has_open_booking' => false,
            'outcome' => 'answered',
            'duration_seconds' => 12,
        ]);

        $this->assertSame('confirm', $knownProviderShort['status']);
        $this->assertTrue($knownProviderShort['requires_confirm']);
        $this->assertTrue($knownProviderShort['audit_flag']);
        $this->assertSame(CallWrapupService::SKIP_DETAILS_MIN_CONFIRM, $knownProviderShort['min_details']);
        $this->assertContains('Wrong number', $knownProviderShort['disallowed_categories']);

        $unknownLong = CallWrapupService::evaluateNotRelevantDecision([
            'caller_kind' => 'unknown',
            'outcome' => 'answered',
            'duration_seconds' => 75,
        ]);

        $this->assertSame('confirm', $unknownLong['status']);
        $this->assertTrue($unknownLong['requires_confirm']);
        $this->assertTrue($unknownLong['audit_flag']);
        $this->assertSame([], $unknownLong['disallowed_categories']);

        $unknownQuickMiss = CallWrapupService::evaluateNotRelevantDecision([
            'caller_kind' => 'unknown',
            'outcome' => 'missed',
            'duration_seconds' => 0,
        ]);

        $this->assertSame('direct', $unknownQuickMiss['status']);
        $this->assertFalse($unknownQuickMiss['requires_confirm']);
        $this->assertFalse($unknownQuickMiss['audit_flag']);
        $this->assertSame(CallWrapupService::SKIP_DETAILS_MIN, $unknownQuickMiss['min_details']);
    }

    public function test_build_skip_reason_enforces_stricter_min_length_and_disallowed_categories(): void
    {
        try {
            CallWrapupService::buildSkipReason(
                'Wrong number',
                'This is a long enough explanation to pass length checks.',
                null,
                CallWrapupService::SKIP_DETAILS_MIN_CONFIRM,
                CallWrapupService::SKIP_DISALLOWED_KNOWN_PARTY_REASONS,
            );
            $this->fail('Expected disallowed category for known party to throw.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Wrong number', $e->getMessage());
        }

        try {
            CallWrapupService::buildSkipReason(
                'Personal / internal call',
                'Short reason',
                null,
                CallWrapupService::SKIP_DETAILS_MIN_CONFIRM,
                CallWrapupService::SKIP_DISALLOWED_KNOWN_PARTY_REASONS,
            );
            $this->fail('Expected short details under confirm threshold to throw.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('20', $e->getMessage());
        }

        $ok = CallWrapupService::buildSkipReason(
            'Personal / internal call',
            'Provider called only to confirm office address for document drop-off.',
            null,
            CallWrapupService::SKIP_DETAILS_MIN_CONFIRM,
            CallWrapupService::SKIP_DISALLOWED_KNOWN_PARTY_REASONS,
        );
        $this->assertSame(
            'Personal / internal call — Provider called only to confirm office address for document drop-off.',
            $ok
        );
    }

    public function test_skip_audit_flags_high_volume_high_rate_and_suspicious_skips_in_leader_digest(): void
    {
        $audit = CallWrapupService::summarizeSkipAudit([
            [
                'employee_id' => 'emp-1',
                'employee_name' => 'Amina',
                'wrapped_7d' => 20,
                'skips_7d' => 1,
                'skips_24h' => 1,
                'flagged_24h' => 0,
            ],
            [
                'employee_id' => 'emp-2',
                'employee_name' => 'Faisal',
                'wrapped_7d' => 10,
                'skips_7d' => 4,
                'skips_24h' => 3,
                'flagged_24h' => 1,
                'calls_url' => '/admin/calls?wrapup=not_relevant&employee=emp-2',
            ],
            [
                'employee_id' => 'emp-3',
                'employee_name' => 'Zoya',
                'wrapped_7d' => 12,
                'skips_7d' => 4,
                'skips_24h' => 0,
                'flagged_24h' => 0,
                'calls_url' => '/admin/calls?wrapup=not_relevant&employee=emp-3',
            ],
        ], [
            [
                'call_id' => 501,
                'employee' => 'Faisal',
                'phone' => '+919999999999',
                'duration' => '1:30',
                'outcome' => 'Answered',
                'reason' => 'General enquiry — Asked about timings only',
                'why_flagged' => 'answered 1:30',
                'url' => '/admin/calls/501',
            ],
        ], 4);

        $this->assertTrue($audit['has_alert']);
        $this->assertSame(4, $audit['total_24h']);
        $this->assertSame(1, $audit['flagged_24h']);
        $this->assertCount(2, $audit['high_skip_employees']);
        $this->assertSame('Faisal', $audit['high_skip_employees'][0]['name']);
        $this->assertSame(40, $audit['high_skip_employees'][0]['skip_rate_7d']);
        $this->assertSame('Zoya', $audit['high_skip_employees'][1]['name']);
        $this->assertSame(33, $audit['high_skip_employees'][1]['skip_rate_7d']);

        $writer = app(\Modules\AdminModule\Services\AiManager\AiManagerDigestWriter::class);
        $plain = $writer->plain('team_lead', [
            'open' => 0,
            'employees' => [],
            'counts' => ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0],
            'resolved_24h' => 2,
            'resolution_rate' => 100,
            'open_over_24h' => 0,
            'escalated_to_super' => 0,
            'call_wrapup_skips' => $audit,
        ]);

        $this->assertStringContainsString('Calls marked Not relevant (24h): 4 total, 1 flagged for review', $plain);
        $this->assertStringContainsString('Faisal marked 3 Not relevant in 24h', $plain);
        $this->assertStringContainsString('Flagged skip by Faisal on +919999999999', $plain);
    }

    public function test_post_call_whatsapp_applies_to_customer_calls_only(): void
    {
        $this->assertTrue(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::isCustomerCallFacts([
            'caller_kind' => 'customer',
            'lead_type' => 'customer',
            'phone_digits' => '9876543210',
        ]));

        $this->assertTrue(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::isCustomerCallFacts([
            'caller_kind' => 'unknown',
            'lead_type' => 'unknown',
            'phone_digits' => '9876543210',
        ]));

        // Provider calls / provider leads / invalid leads / missing phones are excluded.
        $this->assertFalse(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::isCustomerCallFacts([
            'has_provider_id' => true,
            'lead_type' => 'customer',
            'phone_digits' => '9876543210',
        ]));
        $this->assertFalse(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::isCustomerCallFacts([
            'called_party_type' => 'provider',
            'lead_type' => 'customer',
            'phone_digits' => '9876543210',
        ]));
        $this->assertFalse(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::isCustomerCallFacts([
            'caller_kind' => 'provider',
            'lead_type' => 'customer',
            'phone_digits' => '9876543210',
        ]));
        $this->assertFalse(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::isCustomerCallFacts([
            'caller_kind' => 'unknown',
            'lead_type' => 'provider',
            'phone_digits' => '9876543210',
        ]));
        $this->assertFalse(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::isCustomerCallFacts([
            'caller_kind' => 'customer',
            'lead_type' => 'customer',
            'phone_digits' => '12345',
        ]));
    }

    public function test_post_call_whatsapp_skip_reason_and_default_draft_rules(): void
    {
        $this->assertSame(
            'Customer has no WhatsApp',
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::buildSkipReason('Customer has no WhatsApp', '')
        );
        foreach (['User is a provider', 'I called a provider for this customer'] as $providerSkip) {
            $this->assertSame($providerSkip, \Modules\LeadManagement\Services\CallWrapupWhatsAppService::buildSkipReason($providerSkip, ''));
        }
        $this->assertSame(
            'Customer has no WhatsApp — Landline number',
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::buildSkipReason('Customer has no WhatsApp', 'Landline number')
        );
        $this->assertSame(
            'Customer asked to send details via email instead.',
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::buildSkipReason('Other', 'Customer asked to send details via email instead.')
        );

        try {
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::buildSkipReason('Other', 'short');
            $this->fail('Expected Other with short details to throw.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('8', $e->getMessage());
        }

        $missedDraft = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::defaultDraftForCall('unanswered', 'Suhail Dar');
        $this->assertStringContainsString('Hi Suhail,', $missedDraft);
        $this->assertStringContainsString('tried reaching you', $missedDraft);

        $answeredDraft = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::defaultDraftForCall('answered', 'Suhail Dar');
        $this->assertSame('', $answeredDraft);

        $this->assertSame(
            'non_responsive_user',
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::preferredTemplateForOutcome('missed')
        );
        $this->assertSame(
            'non_responsive_user',
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::preferredTemplateForOutcome('unanswered')
        );
        $this->assertSame(
            'customer_call_followup_summary',
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::preferredTemplateForOutcome('answered')
        );
        $missedSkip = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::skipReasonsForContext([
            'is_not_picked' => true,
            'cloud_configured' => true,
            'normalized_phone' => '919876543210',
        ]);
        $this->assertNotContains('Already messaged on WhatsApp', $missedSkip);
        $this->assertNotContains('Other', $missedSkip);
        $this->assertContains('Customer has no WhatsApp', $missedSkip);
        $answeredSkip = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::skipReasonsForContext([
            'is_not_picked' => false,
            'cloud_configured' => true,
        ]);
        $this->assertContains('Already messaged on WhatsApp', $answeredSkip);
        $this->assertSame(
            'Technician will visit tomorrow at 11 AM.',
            \Modules\LeadManagement\Services\CallWrapupWhatsAppService::sanitizeTemplateParam("Technician will visit\ntomorrow\t  at   11 AM. ")
        );
    }

    public function test_whatsapp_skip_audit_surfaces_in_leader_digest(): void
    {
        $audit = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::summarizeWhatsAppSkipAudit([
            [
                'employee_id' => 'emp-1',
                'employee_name' => 'Amina',
                'eligible_7d' => 15,
                'skipped_7d' => 1,
                'skipped_24h' => 0,
            ],
            [
                'employee_id' => 'emp-2',
                'employee_name' => 'Tariq',
                'eligible_7d' => 10,
                'skipped_7d' => 5,
                'skipped_24h' => 3,
                'calls_url' => '/admin/calls?wrapup=wrapped&employee=emp-2',
            ],
        ], 3, 12, 1);

        $this->assertTrue($audit['has_alert']);
        $this->assertSame(3, $audit['skipped_24h']);
        $this->assertSame(12, $audit['sent_24h']);
        $this->assertSame(1, $audit['failed_24h']);
        $this->assertCount(1, $audit['high_skip_employees']);
        $this->assertSame('Tariq', $audit['high_skip_employees'][0]['name']);
        $this->assertSame(50, $audit['high_skip_employees'][0]['skip_rate_7d']);

        $writer = app(\Modules\AdminModule\Services\AiManager\AiManagerDigestWriter::class);
        $plain = $writer->plain('team_lead', [
            'open' => 0,
            'employees' => [],
            'counts' => ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0],
            'resolved_24h' => 0,
            'resolution_rate' => 0,
            'open_over_24h' => 0,
            'escalated_to_super' => 0,
            'call_whatsapp_skips' => $audit,
        ]);

        $this->assertStringContainsString('Post-call WhatsApp updates (24h): 12 sent, 3 skipped, 1 failed', $plain);
        $this->assertStringContainsString('Tariq skipped post-call WhatsApp 3 time(s) in 24h (5/10 = 50% over 7d)', $plain);
    }

    public function test_revert_not_relevant_restores_call_to_pending_and_rejects_other_statuses(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_calls');
        \Illuminate\Support\Facades\Schema::create('superfone_calls', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('employee_user_id')->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->string('wrapup_completed_by')->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('wrapup_skip_reason', 500)->nullable();
            $table->dateTime('wrapup_reverted_at')->nullable();
            $table->string('wrapup_reverted_by', 64)->nullable();
            $table->string('wrapup_revert_reason', 500)->nullable();
            $table->string('wrapup_reverted_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_status', 24)->nullable();
            $table->string('wrapup_whatsapp_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_error', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $notRelevant = SuperfoneCall::query()->create([
            'employee_user_id' => 'emp-1',
            'manual_unmatched' => true,
            'wrapup_required_at' => now(),
            'wrapup_completed_at' => now(),
            'wrapup_completed_by' => 'emp-1',
            'wrapup_remarks' => 'Wrong number — Misdialed',
            'wrapup_skip_reason' => 'Wrong number — Misdialed',
            'wrapup_whatsapp_status' => \Modules\LeadManagement\Services\CallWrapupWhatsAppService::STATUS_NOT_APPLICABLE,
        ]);

        $service = app(CallWrapupService::class);

        try {
            $service->revertNotRelevant($notRelevant, null, '  no ');
            $this->fail('Expected short revert reason to throw.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('5', $e->getMessage());
        }

        $actor = new \Modules\UserManagement\Entities\User();
        $actor->id = 'emp-2';

        $reverted = $service->revertNotRelevant($notRelevant, $actor, 'Caller actually requested AC repair');

        $this->assertSame('pending', $reverted->wrapupStatus());
        $this->assertNull($reverted->wrapup_completed_at);
        $this->assertNull($reverted->wrapup_completed_by);
        $this->assertNull($reverted->wrapup_skip_reason);
        $this->assertNull($reverted->wrapup_remarks);
        $this->assertNull($reverted->wrapup_whatsapp_status);
        $this->assertFalse((bool) $reverted->manual_unmatched);
        $this->assertSame('emp-1', $reverted->employee_user_id);
        $this->assertNotNull($reverted->wrapup_reverted_at);
        $this->assertSame('emp-2', $reverted->wrapup_reverted_by);
        $this->assertSame('Caller actually requested AC repair', $reverted->wrapup_revert_reason);
        $this->assertSame('Wrong number — Misdialed', $reverted->wrapup_reverted_skip_reason);

        $wrapped = SuperfoneCall::query()->create([
            'employee_user_id' => 'emp-1',
            'wrapup_required_at' => now(),
            'wrapup_completed_at' => now(),
            'wrapup_completed_by' => 'emp-1',
            'wrapup_remarks' => 'Discussed service visit',
            'wrapup_skip_reason' => null,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $service->revertNotRelevant($wrapped, $actor, 'Trying to revert a wrapped call');
    }

    public function test_call_change_log_records_revert_and_backfills_contact_marks_without_duplicates(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_call_change_logs');
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_call_contacts');
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_calls');
        \Illuminate\Support\Facades\Schema::dropIfExists('users');

        \Illuminate\Support\Facades\Schema::create('users', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('superfone_calls', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('employee_user_id')->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->string('wrapup_completed_by')->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('wrapup_skip_reason', 500)->nullable();
            $table->dateTime('wrapup_reverted_at')->nullable();
            $table->string('wrapup_reverted_by', 64)->nullable();
            $table->string('wrapup_revert_reason', 500)->nullable();
            $table->string('wrapup_reverted_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_status', 24)->nullable();
            $table->string('wrapup_whatsapp_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_error', 500)->nullable();
            $table->string('deleted_by', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('superfone_call_contacts', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('superfone_call_id');
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('channel', 20);
            $table->text('remarks');
            $table->string('attachment_disk')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_mime')->nullable();
            $table->string('attachment_original_name')->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->dateTime('contacted_at');
            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create('superfone_call_change_logs', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('superfone_call_id');
            $table->string('action', 64);
            $table->string('summary', 500);
            $table->json('details')->nullable();
            $table->string('changed_by', 64)->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\DB::table('users')->insert([
            [
                'id' => 'emp-1',
                'first_name' => 'Amina',
                'last_name' => 'Khan',
                'email' => 'amina@example.com',
                'phone' => '9876543210',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'emp-2',
                'first_name' => 'Faisal',
                'last_name' => 'Mir',
                'email' => 'faisal@example.com',
                'phone' => '9876543211',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone_digits' => '9876543210',
            'employee_user_id' => 'emp-1',
            'manual_unmatched' => true,
            'started_at' => now()->subHour(),
            'wrapup_required_at' => now()->subMinutes(50),
            'wrapup_completed_at' => now()->subMinutes(40),
            'wrapup_completed_by' => 'emp-1',
            'wrapup_skip_reason' => 'Wrong number — Misdialed',
            'wrapup_remarks' => 'Wrong number — Misdialed',
        ]);

        // Legacy contact mark (without a change log row) -> should be backfilled.
        $legacyContact = \Modules\LeadManagement\Entities\SuperfoneCallContact::query()->create([
            'superfone_call_id' => $call->id,
            'customer_phone_digits' => '9876543210',
            'channel' => 'phone',
            'remarks' => 'Called customer back on personal number',
            'employee_user_id' => 'emp-1',
            'contacted_at' => now()->subMinutes(30)->format('Y-m-d H:i:s'),
        ]);

        // New contact mark WITH a change log row -> should appear once (not duplicated).
        $loggedContact = \Modules\LeadManagement\Entities\SuperfoneCallContact::query()->create([
            'superfone_call_id' => $call->id,
            'customer_phone_digits' => '9876543210',
            'channel' => 'chat',
            'remarks' => 'Sent WhatsApp message',
            'employee_user_id' => 'emp-2',
            'contacted_at' => now()->subMinutes(15)->format('Y-m-d H:i:s'),
        ]);

        $changeLogService = app(\Modules\LeadManagement\Services\SuperfoneCallChangeLogService::class);
        $changeLogService->record(
            (int) $call->id,
            \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_CONTACTED,
            $loggedContact->channelLabel(),
            ['contact_id' => $loggedContact->id, 'channel' => 'chat', 'remarks' => 'Sent WhatsApp message'],
            'emp-2'
        );

        $actor = \Modules\UserManagement\Entities\User::query()->findOrFail('emp-2');
        app(CallWrapupService::class)->revertNotRelevant($call, $actor, 'Customer called for plumbing work');

        $history = $changeLogService->historyForCall($call->fresh());

        $this->assertCount(3, $history);
        $actions = $history->pluck('action')->all();
        $this->assertContains(\Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_REVERTED_NOT_RELEVANT, $actions);
        $this->assertSame(
            2,
            $history->where('action', \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_CONTACTED)->count()
        );

        $revertEntry = $history->firstWhere('action', \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_REVERTED_NOT_RELEVANT);
        $this->assertSame('Faisal Mir', $revertEntry['actor']);
        $this->assertSame('Customer called for plumbing work', $revertEntry['details']['reason']);
        $this->assertSame('Wrong number — Misdialed', $revertEntry['details']['previous_reason']);

        $legacyEntry = $history->first(fn ($e) => ($e['details']['contact_id'] ?? null) === $legacyContact->id);
        $this->assertNotNull($legacyEntry);
        $this->assertSame('Amina Khan', $legacyEntry['actor']);
    }

    public function test_finish_call_whatsapp_send_overrides_ai_chat_and_assigns_employee(): void
    {
        $messagesTable = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $usersTable = config('whatsappmodule.tables.users', 'whatsapp_users');

        \Illuminate\Support\Facades\Schema::dropIfExists($messagesTable);
        \Illuminate\Support\Facades\Schema::dropIfExists($usersTable);
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_calls');
        \Illuminate\Support\Facades\Schema::dropIfExists('lead_type_histories');
        \Illuminate\Support\Facades\Schema::dropIfExists('leads');
        \Illuminate\Support\Facades\Schema::dropIfExists('lead_change_logs');
        \Illuminate\Support\Facades\Schema::dropIfExists('staff_activity_events');
        \Illuminate\Support\Facades\Schema::dropIfExists('users');

        \Illuminate\Support\Facades\Schema::create('users', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('lead_type_histories', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create($messagesTable, function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('phone', 64);
            $table->text('message_text')->nullable();
            $table->string('direction', 8);
            $table->string('message_type', 32)->default('TEXT');
            $table->string('wa_message_id')->nullable();
            $table->string('reply_to_wa_message_id')->nullable();
            $table->string('sent_by_id', 64)->nullable();
            $table->string('sent_by')->nullable();
            $table->string('status', 32)->nullable();
            $table->dateTime('status_updated_at')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        \Illuminate\Support\Facades\Schema::create($usersTable, function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('phone', 64);
            $table->string('name')->nullable();
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('human_support_requested_at')->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create('superfone_calls', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('customer_phone', 32)->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('wrapup_whatsapp_status', 24)->nullable();
            $table->dateTime('wrapup_whatsapp_sent_at')->nullable();
            $table->string('wrapup_whatsapp_message_id', 128)->nullable();
            $table->text('wrapup_whatsapp_body')->nullable();
            $table->string('wrapup_whatsapp_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_error', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('leads', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number', 32);
            $table->string('lead_type', 32)->default('customer');
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('next_followup_at')->nullable();
            $table->string('next_followup_reason')->nullable();
            $table->dateTime('non_responsive_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('lead_change_logs', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('changed_by', 64)->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create('staff_activity_events', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('employee_id', 64);
            $table->string('actor_id', 64)->nullable();
            $table->string('event_type', 64);
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 128)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        // Existing inbound WhatsApp thread handled by AI (with +91 stored phone key).
        \Illuminate\Support\Facades\DB::table($messagesTable)->insert([
            'channel' => 'whatsapp',
            'phone' => '+919876543210',
            'message_text' => 'Hello I need AC repair',
            'direction' => 'IN',
            'message_type' => 'TEXT',
            'created_at' => now()->subMinutes(10),
        ]);
        \Illuminate\Support\Facades\DB::table($usersTable)->insert([
            'channel' => 'whatsapp',
            'phone' => '+919876543210',
            'name' => 'Bilal',
            'handled_by' => 'AI',
            'human_support_requested_at' => now()->subMinutes(5),
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(5),
        ]);

        $openLead = \Modules\LeadManagement\Entities\Lead::query()->create([
            'name' => 'Bilal',
            'phone_number' => '9876543210',
            'lead_type' => \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER,
            'handled_by' => \Modules\LeadManagement\Entities\Lead::HANDLED_BY_AI,
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '9876543210',
            'customer_phone_digits' => '9876543210',
        ]);

        \Illuminate\Support\Facades\DB::table('users')->insert([
            'id' => 'emp-uuid-finish-1',
            'first_name' => 'Amina',
            'last_name' => 'Khan',
            'user_type' => 'admin-employee',
        ]);
        $employee = new \Modules\UserManagement\Entities\User();
        $employee->id = 'emp-uuid-finish-1';
        $employee->first_name = 'Amina';
        $employee->last_name = 'Khan';
        $employee->user_type = 'admin-employee';

        $cloudMock = \Mockery::mock(\Modules\WhatsAppModule\Services\WhatsAppCloudService::class)->makePartial();
        $cloudMock->shouldReceive('sendText')
            ->once()
            ->andReturn('wamid.text.123');
        $cloudMock->shouldReceive('sendTemplateMessage')
            ->once()
            ->andReturn('wamid.tpl.456');

        $service = new \Modules\LeadManagement\Services\CallWrapupWhatsAppService(
            $cloudMock,
            app(\Modules\WhatsAppModule\Services\WhatsAppMessagePersistenceService::class),
            app(\Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient::class),
            app(\Modules\LeadManagement\Services\CallLinkGuardService::class),
        );

        // 1) Free-text send overrides AI, clears human_support_requested_at, and syncs open lead.
        $textRes = $service->executePlan($call, $employee, [
            'action' => 'send_text',
            'raw_phone' => '9876543210',
            'graph_to' => '919876543210',
            'message' => 'Hi Bilal, thanks for speaking with us. Technician will visit tomorrow.',
        ]);

        $this->assertSame(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::STATUS_SENT, $textRes['status']);

        $waUser = \Illuminate\Support\Facades\DB::table($usersTable)->where('phone', '+919876543210')->first();
        $this->assertNotNull($waUser);
        $this->assertSame('emp-uuid-finish-1', $waUser->handled_by);
        $this->assertNull($waUser->human_support_requested_at);
        $this->assertSame('emp-uuid-finish-1', $openLead->fresh()->handled_by);

        $event = \Illuminate\Support\Facades\DB::table('staff_activity_events')
            ->where('employee_id', 'emp-uuid-finish-1')
            ->where('subject_type', 'whatsapp_thread')
            ->first();
        $this->assertNotNull($event);
        $this->assertSame(\Modules\AdminModule\Entities\StaffActivityEvent::TYPE_WHATSAPP_ASSIGNED_FROM_AI, $event->event_type);

        // 2) Template send for a brand-new thread creates WhatsAppUser assigned to the finishing employee.
        $call2 = SuperfoneCall::query()->create([
            'customer_phone' => '9876500001',
            'customer_phone_digits' => '9876500001',
        ]);
        $tplRes = $service->executePlan($call2, $employee, [
            'action' => 'send_template',
            'raw_phone' => '9876500001',
            'graph_to' => '919876500001',
            'template_name' => 'non_responsive_user',
            'template_language' => 'en',
            'template_row' => ['components' => []],
            'body_plan' => ['positional_count' => 0],
            'header_text_plan' => ['positional_count' => 0],
            'body_strings' => [],
            'header_text_strings' => [],
            'header_media_url' => null,
            'header_media_fmt' => null,
        ]);

        $this->assertSame(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::STATUS_SENT, $tplRes['status']);
        $waUser2 = \Illuminate\Support\Facades\DB::table($usersTable)->where('phone', '919876500001')->first();
        $this->assertNotNull($waUser2);
        $this->assertSame('emp-uuid-finish-1', $waUser2->handled_by);

        // 3) Failed send must NOT override an AI-assigned chat.
        \Illuminate\Support\Facades\DB::table($usersTable)->insert([
            'channel' => 'whatsapp',
            'phone' => '919876500002',
            'name' => 'Tariq',
            'handled_by' => 'AI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $call3 = SuperfoneCall::query()->create([
            'customer_phone' => '9876500002',
            'customer_phone_digits' => '9876500002',
        ]);
        $failingCloud = \Mockery::mock(\Modules\WhatsAppModule\Services\WhatsAppCloudService::class)->makePartial();
        $failingCloud->shouldReceive('sendText')->once()->andReturn(null);

        $failingService = new \Modules\LeadManagement\Services\CallWrapupWhatsAppService(
            $failingCloud,
            app(\Modules\WhatsAppModule\Services\WhatsAppMessagePersistenceService::class),
            app(\Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient::class),
            app(\Modules\LeadManagement\Services\CallLinkGuardService::class),
        );
        $failRes = $failingService->executePlan($call3, $employee, [
            'action' => 'send_text',
            'raw_phone' => '9876500002',
            'graph_to' => '919876500002',
            'message' => 'Hi Tariq, we tried calling you regarding your service.',
        ]);

        $this->assertSame(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::STATUS_FAILED, $failRes['status']);
        $waUser3 = \Illuminate\Support\Facades\DB::table($usersTable)->where('phone', '919876500002')->first();
        $this->assertSame('AI', $waUser3->handled_by);
    }

    public function test_call_status_options_defaults_and_answered_duration_guardrail(): void
    {
        $unanswered = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'OUTBOUND',
            'outcome' => 'unanswered',
            'disposition' => 'NOANSWER',
            'duration_seconds' => 0,
            'ringing_seconds' => 24,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_NO_ANSWER, $unanswered['default']);
        $this->assertFalse($unanswered['locked_to_connected']);
        $this->assertSame([
            CallWrapupService::CALL_STATUS_NO_ANSWER,
            CallWrapupService::CALL_STATUS_NOT_CONNECTED,
            CallWrapupService::CALL_STATUS_SWITCHED_OFF,
            CallWrapupService::CALL_STATUS_BUSY,
        ], $unanswered['allowed_keys']);
        $this->assertNotContains(CallWrapupService::CALL_STATUS_CONNECTED, $unanswered['allowed_keys']);
        $this->assertSame('Superfone: NOANSWER · rang 24s', $unanswered['superfone_badge']);

        $busy = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'OUTBOUND',
            'outcome' => 'unanswered',
            'disposition' => 'USER_BUSY',
            'duration_seconds' => 0,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_BUSY, $busy['default']);
        $this->assertNotContains(CallWrapupService::CALL_STATUS_CONNECTED, $busy['allowed_keys']);

        $chanUnavail = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'OUTBOUND',
            'outcome' => 'other',
            'disposition' => 'CHANUNAVAIL',
            'duration_seconds' => 0,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_NOT_CONNECTED, $chanUnavail['default']);
        $this->assertNotContains(CallWrapupService::CALL_STATUS_CONNECTED, $chanUnavail['allowed_keys']);

        $instantCancel = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'OUTBOUND',
            'outcome' => 'unanswered',
            'disposition' => 'ORIGINATOR_CANCEL',
            'duration_seconds' => 0,
            'ringing_seconds' => 1,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_NOT_CONNECTED, $instantCancel['default']);

        $inboundMissed = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'INBOUND',
            'outcome' => 'missed',
            'disposition' => 'MISSED',
            'duration_seconds' => 0,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_NO_ANSWER, $inboundMissed['default']);
        $this->assertSame([
            CallWrapupService::CALL_STATUS_NO_ANSWER,
            CallWrapupService::CALL_STATUS_NOT_CONNECTED,
        ], $inboundMissed['allowed_keys']);

        $inboundUnallocated = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'INBOUND',
            'outcome' => 'other',
            'disposition' => 'UNALLOCATED',
            'duration_seconds' => 0,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_NOT_CONNECTED, $inboundUnallocated['default']);

        $shortAnswered = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'OUTBOUND',
            'outcome' => 'answered',
            'disposition' => 'ANSWER',
            'duration_seconds' => 8,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_CONNECTED, $shortAnswered['default']);
        $this->assertFalse($shortAnswered['locked_to_connected']);
        $this->assertSame([
            CallWrapupService::CALL_STATUS_CONNECTED,
            CallWrapupService::CALL_STATUS_DISCONNECTED_EARLY,
        ], $shortAnswered['allowed_keys']);

        $longAnswered = CallWrapupService::callStatusOptionsForFacts([
            'direction' => 'OUTBOUND',
            'outcome' => 'answered',
            'disposition' => 'ANSWER',
            'duration_seconds' => 75,
        ]);
        $this->assertSame(CallWrapupService::CALL_STATUS_CONNECTED, $longAnswered['default']);
        $this->assertTrue($longAnswered['locked_to_connected']);
        $this->assertSame([CallWrapupService::CALL_STATUS_CONNECTED], $longAnswered['allowed_keys']);
        $this->assertSame('Superfone: ANSWER · 1:15', $longAnswered['superfone_badge']);
    }

    public function test_build_remarks_for_call_status_keeps_notes_mandatory_without_synthesizing_blank(): void
    {
        $this->assertSame(
            '',
            CallWrapupService::buildRemarksForCallStatus(CallWrapupService::CALL_STATUS_NO_ANSWER, '   ')
        );
        $this->assertSame(
            'Phone was switched off or out of reach.',
            CallWrapupService::buildRemarksForCallStatus(
                CallWrapupService::CALL_STATUS_SWITCHED_OFF,
                '  Phone was switched off or out of reach.  '
            )
        );
        $this->assertSame(
            'Short',
            CallWrapupService::buildRemarksForCallStatus(CallWrapupService::CALL_STATUS_CONNECTED, '  Short  ')
        );
    }

    public function test_complete_saves_non_connected_call_status_and_blocks_long_answered_bypass(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_call_change_logs');
        \Illuminate\Support\Facades\Schema::dropIfExists('superfone_calls');
        \Illuminate\Support\Facades\Schema::dropIfExists('lead_followups');
        \Illuminate\Support\Facades\Schema::dropIfExists('lead_type_histories');
        \Illuminate\Support\Facades\Schema::dropIfExists('leads');
        \Illuminate\Support\Facades\Schema::dropIfExists('providers');
        \Illuminate\Support\Facades\Schema::dropIfExists('users');

        \Illuminate\Support\Facades\Schema::create('users', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('providers', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('id')->primary();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('leads', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number', 32)->nullable();
            $table->string('lead_type', 32)->default('provider');
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('next_followup_at')->nullable();
            $table->string('next_followup_reason')->nullable();
            $table->dateTime('non_responsive_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('lead_type_histories', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create('lead_followups', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('urgency')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\Schema::create('superfone_calls', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('customer_phone', 32)->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('disposition', 32)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('booking_id', 64)->nullable();
            $table->unsignedBigInteger('booking_followup_id')->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->string('customer_user_id', 64)->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->string('wrapup_completed_by', 64)->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('wrapup_call_status', 32)->nullable();
            $table->string('wrapup_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_status', 24)->nullable();
            $table->dateTime('wrapup_whatsapp_sent_at')->nullable();
            $table->string('wrapup_whatsapp_message_id', 128)->nullable();
            $table->text('wrapup_whatsapp_body')->nullable();
            $table->string('wrapup_whatsapp_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_error', 500)->nullable();
            $table->text('summary_text')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\Schema::create('superfone_call_change_logs', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('superfone_call_id');
            $table->string('action', 64);
            $table->string('summary', 500);
            $table->json('details')->nullable();
            $table->string('changed_by', 64)->nullable();
            $table->timestamps();
        });

        $actor = new \Modules\UserManagement\Entities\User;
        $actor->id = 'emp-status-1';
        $actor->first_name = 'Amina';
        $actor->last_name = 'Khan';
        $actor->user_type = 'admin-employee';

        $lead = \Modules\LeadManagement\Entities\Lead::query()->create([
            'name' => 'Kashmir Plumbers',
            'phone_number' => '9876543210',
            'lead_type' => \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER,
            'handled_by' => 'emp-status-1',
            'next_followup_at' => now()->addDay(),
            'next_followup_reason' => 'Call back with documents',
        ]);
        $followup = \Modules\LeadManagement\Entities\LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'remarks' => "Superfone outbound call\nUnanswered · NOANSWER\nAgent: Amina",
        ]);

        // 1) Unanswered outbound call wrapped as Switched off with NO manual remarks -> succeeds & records auto remark.
        $unansweredCall = SuperfoneCall::query()->create([
            'customer_phone' => '9876543210',
            'customer_phone_digits' => '9876543210',
            'direction' => 'OUTBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'unanswered',
            'duration_seconds' => 0,
            'started_at' => now()->subMinutes(5),
            'ended_at' => now()->subMinutes(5),
            'employee_user_id' => 'emp-status-1',
            'lead_id' => $lead->id,
            'lead_followup_id' => $followup->id,
            'wrapup_required_at' => now()->subMinutes(5),
        ]);

        $service = app(CallWrapupService::class);

        // 1a) Even for non-connected statuses, blank remarks MUST be rejected (notes are mandatory).
        try {
            $service->complete($unansweredCall, $actor, [
                'wrapup_call_status' => CallWrapupService::CALL_STATUS_SWITCHED_OFF,
                'remarks' => '',
                'no_new_followup' => '1',
            ]);
            $this->fail('Expected blank remarks to be rejected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // 1b) Unanswered outbound call wrapped as Switched off with autofilled remarks -> succeeds & persists.
        $wrapped = $service->complete($unansweredCall, $actor, [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_SWITCHED_OFF,
            'remarks' => 'Phone was switched off or out of reach.',
            'no_new_followup' => '1',
        ]);

        $this->assertSame(CallWrapupService::CALL_STATUS_SWITCHED_OFF, $wrapped->wrapup_call_status);
        $this->assertSame('Switched off / Out of reach', $wrapped->wrapupCallStatusLabel());
        $this->assertSame('Phone was switched off or out of reach.', $wrapped->wrapup_remarks);
        $this->assertNotNull($wrapped->wrapup_completed_at);
        $this->assertStringContainsString('Phone was switched off or out of reach.', (string) $followup->fresh()->remarks);

        $log = \Illuminate\Support\Facades\DB::table('superfone_call_change_logs')
            ->where('superfone_call_id', $wrapped->id)
            ->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Switched off / Out of reach', (string) $log->summary);

        // 2) Long answered call (60s) CANNOT bypass remarks by selecting "not_connected".
        $longCall = SuperfoneCall::query()->create([
            'customer_phone' => '9876543210',
            'customer_phone_digits' => '9876543210',
            'direction' => 'OUTBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
            'duration_seconds' => 60,
            'started_at' => now()->subMinutes(3),
            'ended_at' => now()->subMinutes(2),
            'employee_user_id' => 'emp-status-1',
            'lead_id' => $lead->id,
            'wrapup_required_at' => now()->subMinutes(2),
        ]);

        try {
            $service->complete($longCall, $actor, [
                'wrapup_call_status' => CallWrapupService::CALL_STATUS_NOT_CONNECTED,
                'remarks' => '',
                'no_new_followup' => '1',
            ]);
            $this->fail('Expected long answered call with non-connected status to throw.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Spoke / Connected', $e->getMessage());
        }

        // 3) Connected status still enforces 12+ char human remarks.
        $this->expectException(\InvalidArgumentException::class);
        $service->complete($longCall, $actor, [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'too short',
            'no_new_followup' => '1',
        ]);
    }
}
