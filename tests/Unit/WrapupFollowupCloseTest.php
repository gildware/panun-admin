<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\FollowupLockService;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\WrapupFollowupCloseService;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class WrapupFollowupCloseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
    }

    public function test_answered_customer_wrapup_marks_lead_followup_taken(): void
    {
        [$actor, $call, $lead] = $this->openLeadCall();
        $due = $lead->next_followup_at->copy();

        $wrapped = app(CallWrapupService::class)->complete($call, $actor, $this->wrapupInput());

        $lead->refresh();
        $this->assertNotNull($wrapped->wrapup_completed_at);
        $this->assertTrue($lead->next_followup_at->isFuture());
        $this->assertSame('Call tomorrow', $lead->next_followup_reason);
        $followup = LeadFollowup::query()->find($call->lead_followup_id);
        $this->assertSame(LeadFollowup::STATUS_TAKEN, $followup->followup_status);
        $this->assertSame($due->format('Y-m-d H:i:s'), $followup->due_followup_at->format('Y-m-d H:i:s'));
        $this->assertTrue($lead->next_followup_at->gt(now()));
    }

    public function test_missed_call_leaves_overdue_lead_followup_open(): void
    {
        [$actor, $call, $lead] = $this->openLeadCall(outcome: 'missed');
        $due = $lead->next_followup_at->format('Y-m-d H:i:s');

        app(CallWrapupService::class)->complete($call, $actor, [
            'wrapup_call_status' => 'no_answer',
            'remarks' => 'Customer did not answer this missed call.',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Customer has no WhatsApp',
        ]);

        $this->assertSame($due, $lead->fresh()->next_followup_at->format('Y-m-d H:i:s'));
        $this->assertTrue($lead->fresh()->next_followup_at->lte(now()));
    }

    public function test_provider_call_on_customer_lead_does_not_close_customer_followup(): void
    {
        [$actor, $call, $lead] = $this->openLeadCall(providerCall: true);
        $due = $lead->next_followup_at->format('Y-m-d H:i:s');

        app(CallWrapupService::class)->complete($call, $actor, [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Spoke with the provider about this customer lead.',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
        ]);

        $this->assertSame($due, $lead->fresh()->next_followup_at->format('Y-m-d H:i:s'));
        $this->assertFalse(app(FollowupLockService::class)->leadHasCallSince($lead->fresh(), $lead->next_followup_at));
    }

    public function test_answered_booking_wrapup_marks_same_party_followup_taken(): void
    {
        [$actor, $call, $booking, $pending] = $this->openBookingCall();

        app(CallWrapupService::class)->complete($call, $actor, [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Customer confirmed the booking visit time.',
            'booking_next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'booking_next_followup_reason' => 'Confirm tomorrow',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
        ]);

        $pending->refresh();
        $this->assertSame('completed', $pending->status);
        $this->assertSame(BookingFollowup::CHANNEL_CALL, $pending->contact_channel);
        $this->assertSame(CallWrapupService::CALL_STATUS_CONNECTED, $pending->call_status);
        $this->assertTrue(
            BookingFollowup::query()
                ->where('booking_id', $booking->id)
                ->where('for', 'customer')
                ->where('status', 'scheduled')
                ->where('date', '>', now())
                ->exists()
        );
    }

    public function test_relink_restores_first_lead_followup_and_reopens_wrapup(): void
    {
        [$actor, $call, $lead] = $this->openLeadCall();
        $due = $lead->next_followup_at->format('Y-m-d H:i:s');
        $reason = $lead->next_followup_reason;

        app(CallWrapupService::class)->complete($call, $actor, $this->wrapupInput());
        $this->assertTrue($lead->fresh()->next_followup_at->isFuture());

        $other = Lead::query()->create([
            'name' => 'Other Lead',
            'phone_number' => '9876500099',
            'lead_type' => Lead::TYPE_UNKNOWN,
            'handled_by' => 'emp-followup-1',
            'next_followup_at' => now()->subHours(2),
            'next_followup_reason' => 'Call this lead',
        ]);

        $moved = $call->fresh();
        app(WrapupFollowupCloseService::class)->releaseFromCurrentLink($moved);
        $moved->refresh();
        $moved->lead_id = $other->id;
        $moved->lead_followup_id = null;
        $moved->save();

        $call->refresh();
        $lead->refresh();
        $this->assertSame((int) $other->id, (int) $call->lead_id);
        $this->assertNull($call->wrapup_completed_at);
        $this->assertSame($due, $lead->next_followup_at->format('Y-m-d H:i:s'));
        $this->assertSame($reason, $lead->next_followup_reason);
        $this->assertNull(LeadFollowup::query()->where('lead_id', $lead->id)->first());
    }

    /**
     * @return array<string, mixed>
     */
    private function wrapupInput(): array
    {
        return [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Customer asked us to call later today.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'next_followup_reason' => 'Call tomorrow',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
        ];
    }

    /**
     * @return array{0: User, 1: SuperfoneCall, 2: Lead}
     */
    private function openLeadCall(bool $providerCall = false, string $outcome = 'answered'): array
    {
        $actor = $this->actor();
        $lead = Lead::query()->create([
            'name' => 'Followup Lead',
            'phone_number' => '9876500001',
            'lead_type' => Lead::TYPE_UNKNOWN,
            'handled_by' => 'emp-followup-1',
            'next_followup_at' => now()->subHour(),
            'next_followup_reason' => 'Call now',
        ]);
        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'remarks' => "Superfone outbound call\nAnswered · 1:12\nAgent: Amina",
            'followup_status' => LeadFollowup::STATUS_TAKEN,
            'contact_channel' => LeadFollowup::CHANNEL_CALL,
            'called_party_type' => $providerCall ? LeadFollowup::CALLED_PARTY_PROVIDER : LeadFollowup::CALLED_PARTY_CUSTOMER,
        ]);
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '9876500001',
            'customer_phone_digits' => '9876500001',
            'direction' => 'OUTBOUND',
            'disposition' => $outcome === 'answered' ? 'ANSWER' : 'NO_ANSWER',
            'outcome' => $outcome,
            'duration_seconds' => $outcome === 'answered' ? 72 : 0,
            'started_at' => now()->subMinutes(4),
            'ended_at' => now()->subMinutes(2),
            'employee_user_id' => 'emp-followup-1',
            'lead_id' => $lead->id,
            'lead_followup_id' => $followup->id,
            'provider_id' => $providerCall ? 'prov-1' : null,
            'called_party_type' => $providerCall ? LeadFollowup::CALLED_PARTY_PROVIDER : LeadFollowup::CALLED_PARTY_CUSTOMER,
            'wrapup_required_at' => now()->subMinutes(2),
        ]);

        return [$actor, $call, $lead];
    }

    /**
     * @return array{0: User, 1: SuperfoneCall, 2: Booking, 3: BookingFollowup}
     */
    private function openBookingCall(): array
    {
        $actor = $this->actor();
        \Illuminate\Support\Facades\DB::table('bookings')->insert([
            'id' => 'bk-followup-1',
            'readable_id' => 'PKTESTFOLLOW1',
            'booking_status' => 'accepted',
            'customer_id' => 'cust-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $booking = Booking::query()->findOrFail('bk-followup-1');
        $pending = BookingFollowup::query()->create([
            'booking_id' => $booking->id,
            'for' => 'customer',
            'date' => now()->subHour(),
            'reason' => 'Call customer',
            'status' => 'scheduled',
        ]);
        $callLog = BookingFollowup::query()->create([
            'booking_id' => $booking->id,
            'for' => 'customer',
            'date' => now()->subMinutes(2),
            'reason' => 'Superfone call',
            'status' => 'completed',
            'contact_channel' => BookingFollowup::CHANNEL_CALL,
            'remarks' => "Superfone outbound call\nAnswered · 1:12",
        ]);
        $call = SuperfoneCall::query()->create([
            'customer_phone' => '9876500002',
            'customer_phone_digits' => '9876500002',
            'direction' => 'OUTBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
            'duration_seconds' => 72,
            'started_at' => now()->subMinutes(4),
            'ended_at' => now()->subMinutes(2),
            'employee_user_id' => 'emp-followup-1',
            'booking_id' => $booking->id,
            'booking_followup_id' => $callLog->id,
            'called_party_type' => BookingFollowup::CALLED_PARTY_CUSTOMER,
            'wrapup_required_at' => now()->subMinutes(2),
        ]);

        return [$actor, $call, $booking, $pending];
    }

    private function actor(): User
    {
        $actor = new User;
        $actor->id = 'emp-followup-1';
        $actor->first_name = 'Amina';
        $actor->last_name = 'Khan';
        $actor->user_type = 'admin-employee';

        return $actor;
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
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
            $table->string('lead_type', 32)->default('unknown');
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('next_followup_at')->nullable();
            $table->string('next_followup_reason')->nullable();
            $table->dateTime('non_responsive_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('lead_type_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });
        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->dateTime('followup_at')->nullable();
            $table->dateTime('due_followup_at')->nullable();
            $table->string('followup_status')->nullable();
            $table->string('contact_channel')->nullable();
            $table->string('called_party_type')->nullable();
            $table->string('urgency')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
        Schema::create('lead_change_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('changed_by', 64)->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->string('customer_id')->nullable();
            $table->string('provider_id')->nullable();
            $table->dateTime('customer_non_responsive_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('booking_followups', function (Blueprint $table) {
            $table->id();
            $table->string('booking_id');
            $table->dateTime('date')->nullable();
            $table->dateTime('followup_at')->nullable();
            $table->dateTime('due_followup_at')->nullable();
            $table->string('reason')->nullable();
            $table->string('for')->nullable();
            $table->string('status')->default('scheduled');
            $table->text('remarks')->nullable();
            $table->string('contact_channel')->nullable();
            $table->string('call_status')->nullable();
            $table->integer('call_duration_seconds')->nullable();
            $table->string('called_party_type')->nullable();
            $table->string('called_number')->nullable();
            $table->string('called_provider_id')->nullable();
            $table->string('urgency')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('superfone_calls', function (Blueprint $table) {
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
            $table->json('wrapup_followup_snapshot')->nullable();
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
        Schema::create('superfone_call_change_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('superfone_call_id');
            $table->string('action', 64);
            $table->string('summary', 500);
            $table->json('details')->nullable();
            $table->string('changed_by', 64)->nullable();
            $table->timestamps();
        });
    }
}
