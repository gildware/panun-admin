<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Entities\PeopleLeaveRequest;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\SuperfoneCallService;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class SuperfoneCallOwnerAssignTest extends TestCase
{
    private User $owner;

    private User $activeA;

    private User $activeB;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        foreach ([
            'staff_presence_periods',
            'people_leave_requests',
            'superfone_calls',
            'lead_type_histories',
            'leads',
            'providers',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('staff_presence_status', 20)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number', 32)->nullable();
            $table->string('lead_type', 32)->default('customer');
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('non_responsive_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('lead_type_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('customer_phone', 32)->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('disposition', 32)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('staff_name')->nullable();
            $table->string('staff_phone')->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_id', 64)->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('people_leave_requests', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id');
            $table->string('leave_type')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_presence_periods', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id');
            $table->string('status', 20);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
        });

        $this->owner = $this->makeEmployee('owner-1', 'Mariya', 'Bhat', StaffPresenceService::STATUS_ONLINE);
        $this->activeA = $this->makeEmployee('active-a', 'Saima', 'Shafi', StaffPresenceService::STATUS_ONLINE);
        $this->activeB = $this->makeEmployee('active-b', 'Pardeep', 'Singh', StaffPresenceService::STATUS_ONLINE);
    }

    public function test_finished_call_without_staff_is_assigned_to_linked_lead_owner(): void
    {
        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);

        app(SuperfoneCallService::class)->assignEmployee($call);

        $this->assertSame((string) $this->owner->id, (string) $call->employee_user_id);
    }

    public function test_short_break_keeps_incoming_call_with_owner(): void
    {
        $this->setPresence($this->owner, StaffPresenceService::STATUS_ON_BREAK);
        StaffPresencePeriod::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $this->owner->id,
            'status' => StaffPresenceService::STATUS_ON_BREAK,
            'started_at' => now()->subMinutes(10),
        ]);

        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertSame((string) $this->owner->id, (string) $call->employee_user_id);
    }

    public function test_incoming_call_moves_to_active_employee_when_owner_is_offline(): void
    {
        $this->setPresence($this->owner, StaffPresenceService::STATUS_OFFLINE);

        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertContains((string) $call->employee_user_id, [
            (string) $this->activeA->id,
            (string) $this->activeB->id,
        ]);
        $this->assertNotSame((string) $this->owner->id, (string) $call->employee_user_id);
    }

    public function test_incoming_call_moves_when_owner_is_on_approved_leave(): void
    {
        PeopleLeaveRequest::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $this->owner->id,
            'leave_type' => 'casual',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->toDateString(),
            'status' => 'approved',
        ]);

        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertNotSame((string) $this->owner->id, (string) $call->employee_user_id);
        $this->assertNotNull($call->employee_user_id);
    }

    public function test_incoming_call_moves_when_owner_break_is_longer_than_allowance(): void
    {
        $this->setPresence($this->owner, StaffPresenceService::STATUS_ON_BREAK);
        StaffPresencePeriod::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $this->owner->id,
            'status' => StaffPresenceService::STATUS_ON_BREAK,
            'started_at' => now()->subMinutes(50),
        ]);

        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertNotSame((string) $this->owner->id, (string) $call->employee_user_id);
        $this->assertNotNull($call->employee_user_id);
    }

    public function test_outbound_call_stays_with_unavailable_owner(): void
    {
        $this->setPresence($this->owner, StaffPresenceService::STATUS_OFFLINE);

        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);
        $call->direction = 'OUTBOUND';
        $call->outcome = 'unanswered';

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertSame((string) $this->owner->id, (string) $call->employee_user_id);
    }

    public function test_active_fallback_prefers_employee_with_fewer_pending_wrapups(): void
    {
        $this->setPresence($this->owner, StaffPresenceService::STATUS_OFFLINE);

        SuperfoneCall::query()->create([
            'customer_phone' => '+919999000001',
            'customer_phone_digits' => '9999000001',
            'direction' => 'INBOUND',
            'outcome' => 'missed',
            'ended_at' => now()->subMinutes(5),
            'employee_user_id' => $this->activeA->id,
            'wrapup_required_at' => now()->subMinutes(5),
        ]);

        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertSame((string) $this->activeB->id, (string) $call->employee_user_id);
    }

    public function test_unfinished_ringing_call_is_not_fallback_assigned(): void
    {
        $lead = $this->makeLead($this->owner->id);
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919876500001',
            'customer_phone_digits' => '9876500001',
            'direction' => 'INBOUND',
            'disposition' => 'RINGING',
            'outcome' => null,
            'started_at' => now(),
            'lead_id' => $lead->id,
        ]);

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertNull($call->employee_user_id);
    }

    public function test_call_with_no_guessed_owner_is_assigned_to_an_active_employee(): void
    {
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919811100001',
            'customer_phone_digits' => '9811100001',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
        ]);

        app(CallWrapupService::class)->assignFallbackOwner($call);

        $this->assertContains((string) $call->employee_user_id, [
            (string) $this->owner->id,
            (string) $this->activeA->id,
            (string) $this->activeB->id,
        ]);
    }

    public function test_dismissed_unassigned_call_is_passed_to_another_active_employee(): void
    {
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919811100002',
            'customer_phone_digits' => '9811100002',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
            'employee_user_id' => $this->activeA->id,
            'wrapup_required_at' => now(),
        ]);

        app(CallWrapupService::class)->passDismissedWrapupCall($call, $this->activeA);

        $fresh = $call->fresh();
        $this->assertNotSame((string) $this->activeA->id, (string) $fresh->employee_user_id);
        $this->assertNotNull($fresh->employee_user_id);
        $this->assertTrue(app(CallWrapupService::class)->isSnoozedFor($this->activeA, (int) $call->id));
    }

    public function test_exhausted_snooze_passes_pending_call_to_the_next_active_employee(): void
    {
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919811100003',
            'customer_phone_digits' => '9811100003',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
            'employee_user_id' => $this->activeA->id,
            'wrapup_required_at' => now(),
        ]);

        $service = app(CallWrapupService::class);
        $service->snoozeLockFor($this->activeA, $call);
        $this->travel($service->lockSnoozeMinutes() * 60 + 1)->seconds();

        try {
            $service->ensurePendingCallOwners(20);
            $fresh = $call->fresh();
            $this->assertNotSame((string) $this->activeA->id, (string) $fresh->employee_user_id);
            $this->assertNotNull($fresh->employee_user_id);
            $this->assertNotNull($service->pendingLockFor(User::query()->find($fresh->employee_user_id)));
        } finally {
            $service->clearLockSnoozeFor($this->activeA, (int) $call->id);
            $this->travelBack();
        }
    }

    public function test_linking_pending_unowned_call_claims_it_for_the_linker(): void
    {
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919811100004',
            'customer_phone_digits' => '9811100004',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
            'wrapup_required_at' => now(),
        ]);

        $claimed = app(CallWrapupService::class)->claimLinkerForPendingWrapup($call, $this->activeB);

        $this->assertSame((string) $this->activeB->id, (string) $claimed->employee_user_id);
        $this->assertNull($claimed->wrapup_completed_at);
        $this->assertNotNull($claimed->wrapup_required_at);
        $this->assertSame((int) $call->id, (int) app(CallWrapupService::class)->pendingLockFor($this->activeB)?->id);
    }

    public function test_linking_does_not_steal_a_call_already_assigned_to_someone_else(): void
    {
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919811100005',
            'customer_phone_digits' => '9811100005',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
            'employee_user_id' => $this->activeA->id,
            'wrapup_required_at' => now(),
        ]);

        $claimed = app(CallWrapupService::class)->claimLinkerForPendingWrapup($call, $this->activeB);

        $this->assertSame((string) $this->activeA->id, (string) $claimed->employee_user_id);
        $this->assertNull($claimed->wrapup_completed_at);
        $this->assertNull(app(CallWrapupService::class)->pendingLockFor($this->activeB));
        $this->assertSame((int) $call->id, (int) app(CallWrapupService::class)->pendingLockFor($this->activeA)?->id);
    }

    public function test_linking_does_not_claim_a_call_whose_wrapup_is_already_finished(): void
    {
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919811100006',
            'customer_phone_digits' => '9811100006',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
            'wrapup_required_at' => now()->subMinute(),
            'wrapup_completed_at' => now(),
        ]);

        $claimed = app(CallWrapupService::class)->claimLinkerForPendingWrapup($call, $this->activeB);

        $this->assertNull($claimed->employee_user_id);
        $this->assertNotNull($claimed->wrapup_completed_at);
    }

    public function test_remap_assigns_unmapped_missed_calls_without_staff(): void
    {
        $lead = $this->makeLead($this->owner->id);
        $call = $this->makeMissedInbound($lead->id);
        $call->wrapup_required_at = now();
        $call->save();

        $mapped = app(CallWrapupService::class)->remapUnmappedEmployees(10);

        $this->assertSame(1, $mapped);
        $this->assertSame((string) $this->owner->id, (string) $call->fresh()->employee_user_id);
    }

    private function setPresence(User $user, string $presence): void
    {
        DB::table('users')->where('id', $user->id)->update([
            'staff_presence_status' => $presence,
            'updated_at' => now(),
        ]);
        $user->staff_presence_status = $presence;
    }

    private function makeEmployee(string $id, string $first, string $last, string $presence): User
    {
        DB::table('users')->insert([
            'id' => $id,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $id.'@example.test',
            'user_type' => 'admin-employee',
            'is_active' => 1,
            'staff_presence_status' => $presence,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    private function makeLead(string $handledBy): Lead
    {
        return Lead::query()->create([
            'name' => 'Owner lead',
            'phone_number' => '+919876500001',
            'lead_type' => 'customer',
            'handled_by' => $handledBy,
        ]);
    }

    private function makeMissedInbound(int $leadId): SuperfoneCall
    {
        return SuperfoneCall::query()->create([
            'customer_phone' => '+919876500001',
            'customer_phone_digits' => '9876500001',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
            'lead_id' => $leadId,
        ]);
    }
}
