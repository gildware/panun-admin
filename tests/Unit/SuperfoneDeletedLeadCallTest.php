<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\SuperfoneCallService;
use Tests\TestCase;

class SuperfoneDeletedLeadCallTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['superfone_call_change_logs', 'lead_followups', 'superfone_calls', 'bookings', 'leads'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number', 32)->nullable();
            $table->string('lead_type', 32)->default('customer');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('readable_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('customer_phone', 32)->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('booking_id', 64)->nullable();
            $table->unsignedBigInteger('booking_followup_id')->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->string('wrapup_completed_by', 64)->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('wrapup_skip_reason', 500)->nullable();
            $table->string('wrapup_call_status', 32)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_deleting_a_lead_unmatches_and_unwraps_its_calls(): void
    {
        $lead = Lead::query()->create([
            'name' => 'Open customer',
            'phone_number' => '+919711100101',
            'lead_type' => Lead::TYPE_CUSTOMER,
        ]);
        $call = $this->makeCall([
            'lead_id' => $lead->id,
            'wrapup_required_at' => now()->subMinutes(10),
            'wrapup_completed_at' => now()->subMinutes(2),
            'wrapup_completed_by' => 'emp-1',
            'wrapup_remarks' => 'Customer asked for a callback tomorrow.',
            'wrapup_call_status' => 'connected',
        ]);

        $lead->delete();
        $call->refresh();

        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
        $this->assertFalse((bool) $call->manual_unmatched);
        $this->assertNotNull($call->wrapup_required_at);
        $this->assertNull($call->wrapup_completed_at);
        $this->assertNull($call->wrapup_skip_reason);
        $this->assertSame('pending', $call->wrapupStatus());
        $this->assertFalse(app(CallWrapupService::class)->isLinked($call));
    }

    public function test_pre_rollout_call_is_unmatched_but_wrapup_stays_not_required(): void
    {
        $lead = Lead::query()->create([
            'name' => 'Old customer',
            'phone_number' => '+919711100102',
            'lead_type' => Lead::TYPE_CUSTOMER,
        ]);
        $call = $this->makeCall([
            'lead_id' => $lead->id,
            'wrapup_required_at' => null,
            'wrapup_completed_at' => null,
        ]);

        $lead->delete();
        $call->refresh();

        $this->assertNull($call->lead_id);
        $this->assertNull($call->wrapup_required_at);
        $this->assertSame('not_required', $call->wrapupStatus());
    }

    public function test_call_keeps_a_live_booking_when_its_lead_is_deleted(): void
    {
        $lead = Lead::query()->create([
            'name' => 'Booked customer',
            'phone_number' => '+919711100103',
            'lead_type' => Lead::TYPE_CUSTOMER,
        ]);
        $bookingId = (string) Str::uuid();
        DB::table('bookings')->insert([
            'id' => $bookingId,
            'readable_id' => 'PKDEL01',
            'lead_id' => $lead->id,
            'booking_status' => 'accepted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $call = $this->makeCall([
            'lead_id' => $lead->id,
            'booking_id' => $bookingId,
            'wrapup_required_at' => now()->subMinutes(8),
            'wrapup_completed_at' => now()->subMinutes(1),
            'wrapup_remarks' => 'Booking confirmed on the call.',
        ]);

        $lead->delete();
        $call->refresh();

        $this->assertNull($call->lead_id);
        $this->assertSame($bookingId, (string) $call->booking_id);
        $this->assertNotNull($call->wrapup_completed_at);
        $this->assertTrue(app(CallWrapupService::class)->isLinked($call));
    }

    public function test_repair_releases_calls_whose_lead_was_already_deleted(): void
    {
        $lead = Lead::query()->create([
            'name' => 'Gone customer',
            'phone_number' => '+919711100104',
            'lead_type' => Lead::TYPE_CUSTOMER,
        ]);
        $call = $this->makeCall([
            'lead_id' => $lead->id,
            'wrapup_required_at' => now()->subHour(),
            'wrapup_completed_at' => now()->subMinutes(20),
            'wrapup_remarks' => 'Wrapped before the lead was removed.',
        ]);

        Lead::withoutEvents(fn () => $lead->delete());
        $this->assertSame((int) $lead->id, (int) $call->fresh()->lead_id);

        $released = app(SuperfoneCallService::class)->releaseCallsWithMissingLeads();
        $call->refresh();

        $this->assertSame(1, $released);
        $this->assertNull($call->lead_id);
        $this->assertNull($call->wrapup_completed_at);
        $this->assertSame('pending', $call->wrapupStatus());
    }

    public function test_provider_only_call_is_not_linked(): void
    {
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919711100105',
            'customer_phone_digits' => '9711100105',
            'provider_id' => 'provider-1',
            'lead_id' => null,
            'booking_id' => null,
        ]);

        $this->assertFalse(app(CallWrapupService::class)->isLinked($call));
        $this->assertTrue(app(CallWrapupService::class)->requirements($call)['needs_link']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCall(array $overrides): SuperfoneCall
    {
        return SuperfoneCall::query()->create(array_merge([
            'customer_phone' => '+919711100100',
            'customer_phone_digits' => '9711100100',
            'manual_unmatched' => false,
        ], $overrides));
    }
}
