<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\SuperfoneCallService;
use Tests\TestCase;

class SuperfoneOpenRecordMatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'bookings',
            'lead_type_histories',
            'provider_lead_statuses',
            'customer_lead_statuses',
            'party_alternate_phones',
            'superfone_calls',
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
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->string('provider_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id')->nullable();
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

        Schema::create('customer_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('base_type')->nullable();
        });

        Schema::create('provider_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('base_type')->nullable();
        });

        Schema::create('party_alternate_phones', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 20);
            $table->string('owner_id');
            $table->string('phone_digits', 20)->unique();
            $table->unsignedBigInteger('linked_from_lead_id')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('customer_id')->nullable();
            $table->string('provider_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('customer_phone', 32)->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('disposition', 32)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->string('customer_user_id', 64)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('booking_id', 64)->nullable();
            $table->unsignedBigInteger('booking_followup_id')->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->string('wrapup_skip_reason', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_one_open_lead_is_auto_attached(): void
    {
        $lead = $this->makeLead('+919711100001', 'Open customer');
        $call = $this->makeCall('9711100001', '+919711100001');

        app(SuperfoneCallService::class)->matchParty($call);

        $this->assertSame((int) $lead->id, (int) $call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_one_open_booking_is_auto_attached_and_closed_lead_is_left_alone(): void
    {
        $lead = $this->makeLead('+919711100002', 'Closed customer', closed: true);
        $bookingId = $this->makeBooking($lead->id, 'accepted');
        $call = $this->makeCall('9711100002', '+919711100002');

        app(SuperfoneCallService::class)->matchParty($call);

        $this->assertSame($bookingId, (string) $call->booking_id);
        $this->assertNull($call->lead_id);
    }

    public function test_closed_lead_or_closed_booking_is_not_auto_attached(): void
    {
        $lead = $this->makeLead('+919711100003', 'Closed customer', closed: true);
        $this->makeBooking($lead->id, 'completed');
        $call = $this->makeCall('9711100003', '+919711100003');

        app(SuperfoneCallService::class)->matchParty($call);

        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_one_open_lead_and_one_open_booking_are_left_for_wrapup(): void
    {
        $lead = $this->makeLead('+919711100004', 'Open customer');
        $this->makeBooking($lead->id, 'accepted');
        $call = $this->makeCall('9711100004', '+919711100004');

        app(SuperfoneCallService::class)->matchParty($call);

        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_two_open_leads_are_left_for_wrapup(): void
    {
        $this->makeLead('+919711100005', 'First open');
        $this->makeLead('+919711100005', 'Second open');
        $call = $this->makeCall('9711100005', '+919711100005');

        app(SuperfoneCallService::class)->matchParty($call);

        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_two_open_bookings_are_left_for_wrapup(): void
    {
        $lead = $this->makeLead('+919711100006', 'Closed customer', closed: true);
        $this->makeBooking($lead->id, 'accepted');
        $this->makeBooking($lead->id, 'ongoing');
        $call = $this->makeCall('9711100006', '+919711100006');

        app(SuperfoneCallService::class)->matchParty($call);

        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_later_rematch_attaches_when_only_one_record_stays_open(): void
    {
        $keep = $this->makeLead('+919711100007', 'Keep open');
        $close = $this->makeLead('+919711100007', 'Will close');
        $call = $this->makeCall('9711100007', '+919711100007');

        app(SuperfoneCallService::class)->matchParty($call);
        $call->save();
        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);

        $close->non_responsive_at = now();
        $close->save();

        $call->refresh();
        app(SuperfoneCallService::class)->matchParty($call);
        $call->save();
        $call->refresh();

        $this->assertSame((int) $keep->id, (int) $call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_later_rematch_still_waits_when_two_records_stay_open(): void
    {
        $this->makeLead('+919711100008', 'First open');
        $this->makeLead('+919711100008', 'Second open');
        $call = $this->makeCall('9711100008', '+919711100008');
        $call->customer_user_id = 'cust-8';
        $call->save();

        app(SuperfoneCallService::class)->matchParty($call);
        $call->save();
        $call->refresh();
        app(SuperfoneCallService::class)->matchParty($call);
        $call->save();
        $call->refresh();

        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_later_rematch_does_not_reattach_a_not_relevant_call(): void
    {
        $this->makeLead('+919711100009', 'Open customer');
        $call = $this->makeCall('9711100009', '+919711100009');
        $call->manual_unmatched = true;
        $call->wrapup_completed_at = now();
        $call->wrapup_skip_reason = 'Wrong number';
        $call->save();

        app(SuperfoneCallService::class)->matchParty($call);
        $call->save();
        $call->refresh();

        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
    }

    private function makeLead(string $phone, string $name, bool $closed = false): Lead
    {
        return Lead::query()->create([
            'name' => $name,
            'phone_number' => $phone,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'non_responsive_at' => $closed ? now() : null,
        ]);
    }

    private function makeBooking(int $leadId, string $status): string
    {
        $id = (string) Str::uuid();
        DB::table('bookings')->insert([
            'id' => $id,
            'readable_id' => 'PK'.substr($id, 0, 6),
            'lead_id' => $leadId,
            'booking_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function makeCall(string $digits, string $phone): SuperfoneCall
    {
        return SuperfoneCall::query()->create([
            'customer_phone' => $phone,
            'customer_phone_digits' => $digits,
            'direction' => 'INBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
        ]);
    }
}
