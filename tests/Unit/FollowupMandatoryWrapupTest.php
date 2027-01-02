<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class FollowupMandatoryWrapupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
    }

    public function test_open_lead_cannot_finish_wrapup_without_next_followup(): void
    {
        [$actor, $call] = $this->openLeadCall();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('still open');

        app(CallWrapupService::class)->complete($call, $actor, [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Customer asked us to call later today.',
            'no_new_followup' => '1',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
        ]);
    }

    public function test_open_lead_can_keep_existing_future_followup(): void
    {
        [$actor, $call, $lead] = $this->openLeadCall(true);

        $wrapped = app(CallWrapupService::class)->complete($call, $actor, [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Customer asked us to call later today.',
            'no_new_followup' => '1',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
        ]);

        $this->assertNotNull($wrapped->wrapup_completed_at);
        $this->assertTrue($lead->fresh()->next_followup_at->isFuture());
    }

    public function test_closed_lead_can_finish_without_next_followup(): void
    {
        [$actor, $call, $lead] = $this->openLeadCall();
        $lead->lead_type = Lead::TYPE_INVALID;
        $lead->save();

        $wrapped = app(CallWrapupService::class)->complete($call->fresh(), $actor, [
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Customer asked us to call later today.',
            'no_new_followup' => '1',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
        ]);

        $this->assertNotNull($wrapped->wrapup_completed_at);
    }

    public function test_booking_close_is_allowed_during_wrapup(): void
    {
        $service = app(CallWrapupService::class);
        $request = \Illuminate\Http\Request::create('/admin/booking/status-update/bk-1', 'POST');
        $route = new \Illuminate\Routing\Route(['POST'], 'admin/booking/status-update/{id}', []);
        $route->name('admin.booking.status_update');
        $route->bind($request);
        $route->setParameter('id', 'bk-1');
        $request->setRouteResolver(fn () => $route);

        $this->assertTrue($service->bookingCloseAllowed($request, 'bk-1'));
        $this->assertFalse($service->bookingCloseAllowed($request, 'other'));
    }

    /**
     * @return array{0: User, 1: SuperfoneCall, 2: Lead}
     */
    private function openLeadCall(bool $withFutureFollowup = false): array
    {
        $actor = new User;
        $actor->id = 'emp-followup-1';
        $actor->first_name = 'Amina';
        $actor->last_name = 'Khan';
        $actor->user_type = 'admin-employee';

        $lead = Lead::query()->create([
            'name' => 'Followup Lead',
            'phone_number' => '9876500001',
            'lead_type' => Lead::TYPE_UNKNOWN,
            'handled_by' => 'emp-followup-1',
            'next_followup_at' => $withFutureFollowup ? now()->addDay() : now()->subHour(),
            'next_followup_reason' => $withFutureFollowup ? 'Call back tomorrow' : 'Call now',
        ]);

        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'remarks' => "Superfone outbound call\nAnswered · 1:12\nAgent: Amina",
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '9876500001',
            'customer_phone_digits' => '9876500001',
            'direction' => 'OUTBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
            'duration_seconds' => 72,
            'started_at' => now()->subMinutes(4),
            'ended_at' => now()->subMinutes(2),
            'employee_user_id' => 'emp-followup-1',
            'lead_id' => $lead->id,
            'lead_followup_id' => $followup->id,
            'wrapup_required_at' => now()->subMinutes(2),
        ]);

        return [$actor, $call, $lead];
    }

    private function createSchema(): void
    {
        Schema::create('providers', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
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
            $table->string('urgency')->nullable();
            $table->text('remarks')->nullable();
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
