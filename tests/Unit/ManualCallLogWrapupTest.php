<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\CallWrapupWhatsAppService;
use Modules\LeadManagement\Services\ManualCallLogWrapupService;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;
use Tests\TestCase;

class ManualCallLogWrapupTest extends TestCase
{
    public function test_call_source_format_recording_and_duration_helpers(): void
    {
        $sources = ManualCallLogWrapupService::callSourceCatalog();
        $this->assertArrayHasKey(ManualCallLogWrapupService::SOURCE_WHATSAPP, $sources);
        $this->assertArrayHasKey(ManualCallLogWrapupService::SOURCE_DIRECT, $sources);
        $this->assertCount(2, $sources);

        $formats = ManualCallLogWrapupService::callFormatCatalog();
        $this->assertArrayHasKey(ManualCallLogWrapupService::FORMAT_SINGLE, $formats);
        $this->assertArrayHasKey(ManualCallLogWrapupService::FORMAT_CONFERENCE, $formats);

        $this->assertSame('WhatsApp', ManualCallLogWrapupService::callMediumMeta('whatsapp')['short_label']);
        $this->assertSame('WhatsApp', ManualCallLogWrapupService::callMediumMeta('whatsapp_call')['short_label']);
        $this->assertSame('Direct', ManualCallLogWrapupService::callMediumMeta('direct')['short_label']);
        $this->assertSame('Direct', ManualCallLogWrapupService::callMediumMeta('direct_call')['short_label']);
        $this->assertSame('Conference', ManualCallLogWrapupService::callMediumMeta('conference_call')['short_label']);
        $this->assertNull(ManualCallLogWrapupService::callMediumMeta('unknown_medium'));

        // Recording requirement rules: WhatsApp optional; Direct required only when Spoke / Connected
        $this->assertFalse(ManualCallLogWrapupService::requiresRecording('whatsapp', CallWrapupService::CALL_STATUS_CONNECTED));
        $this->assertFalse(ManualCallLogWrapupService::requiresRecording('whatsapp', CallWrapupService::CALL_STATUS_NO_ANSWER));
        $this->assertTrue(ManualCallLogWrapupService::requiresRecording('direct', CallWrapupService::CALL_STATUS_CONNECTED));
        $this->assertFalse(ManualCallLogWrapupService::requiresRecording('direct', CallWrapupService::CALL_STATUS_NO_ANSWER));
        $this->assertFalse(ManualCallLogWrapupService::requiresRecording('direct', CallWrapupService::CALL_STATUS_SWITCHED_OFF));
        $this->assertFalse(ManualCallLogWrapupService::requiresRecording('direct', CallWrapupService::CALL_STATUS_CONNECTED, true));

        // Called-from number validation
        $this->assertSame('+918899881555', ManualCallLogWrapupService::validateCalledFromNumber(' +918899881555 '));

        $this->assertSame(155, ManualCallLogWrapupService::parseDurationSeconds(2, 35));
        $this->assertSame(120, ManualCallLogWrapupService::parseDurationSeconds('2', ''));
        $this->assertSame(59, ManualCallLogWrapupService::parseDurationSeconds(0, 99));
        $this->assertNull(ManualCallLogWrapupService::parseDurationSeconds('', ''));
        $this->assertSame('2:35', ManualCallLogWrapupService::formatDuration(155));
        $this->assertSame('—', ManualCallLogWrapupService::formatDuration(null));

        $this->assertSame('answered', ManualCallLogWrapupService::outcomeForCallStatus(CallWrapupService::CALL_STATUS_CONNECTED));
        $this->assertSame('unanswered', ManualCallLogWrapupService::outcomeForCallStatus(CallWrapupService::CALL_STATUS_NO_ANSWER));
        $this->assertSame('unanswered', ManualCallLogWrapupService::outcomeForCallStatus(CallWrapupService::CALL_STATUS_BUSY));
    }

    public function test_called_from_number_validation_rejects_short_or_empty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ManualCallLogWrapupService::validateCalledFromNumber('12345');
    }

    public function test_conference_participants_resolution_and_validation(): void
    {
        Schema::dropIfExists('providers');
        Schema::dropIfExists('users');

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->string('ref_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        $providerId = '11111111-1111-1111-1111-111111111111';
        \Illuminate\Support\Facades\DB::table('providers')->insert([
            'id' => $providerId,
            'company_name' => 'Chinar Electric',
            'company_phone' => '+919906112233',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $staffId = '22222222-2222-2222-2222-222222222222';
        \Illuminate\Support\Facades\DB::table('users')->insert([
            'id' => $staffId,
            'first_name' => 'Aamir',
            'last_name' => 'Lone',
            'phone' => '+919876001122',
            'user_type' => 'admin-employee',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1) Customer + Provider + Staff conference
        $conf = ManualCallLogWrapupService::resolveConferenceParticipants([
            ['type' => 'customer'],
            ['type' => 'provider', 'id' => $providerId],
            ['type' => 'staff', 'id' => $staffId],
        ], [
            'id' => '33',
            'name' => 'Farooq Dar',
            'phone' => '+919876543210',
        ]);

        $this->assertTrue($conf['includes_customer']);
        $this->assertSame('customer', $conf['primary_party_type']);
        $this->assertSame($providerId, $conf['primary_provider_id']);
        $this->assertCount(3, $conf['participants']);
        $this->assertStringContainsString('Farooq Dar', $conf['summary_name']);
        $this->assertStringContainsString('Chinar Electric', $conf['summary_name']);
        $this->assertSame('+919876543210', $conf['summary_number']);

        // 2) Provider + Other (no Customer -> WhatsApp not eligible)
        $confNoCust = ManualCallLogWrapupService::resolveConferenceParticipants([
            ['type' => 'provider', 'id' => $providerId],
            ['type' => 'other', 'name' => 'Site Supervisor', 'phone' => '+919000111222'],
        ], ['name' => 'Farooq Dar', 'phone' => '+919876543210']);

        $this->assertFalse($confNoCust['includes_customer']);
        $this->assertSame('provider', $confNoCust['primary_party_type']);
        $this->assertSame($providerId, $confNoCust['primary_provider_id']);

        // 3) Fewer than 2 participants throws
        $this->expectException(\InvalidArgumentException::class);
        ManualCallLogWrapupService::resolveConferenceParticipants([
            ['type' => 'customer'],
        ], ['name' => 'Farooq Dar', 'phone' => '+919876543210']);
    }

    public function test_remarks_validation_autofills_non_connected_and_rejects_short_connected(): void
    {
        $autoNoAnswer = ManualCallLogWrapupService::resolveAndValidateRemarks(
            CallWrapupService::CALL_STATUS_NO_ANSWER,
            ''
        );
        $this->assertStringContainsString('did not answer', $autoNoAnswer);

        $validConnected = ManualCallLogWrapupService::resolveAndValidateRemarks(
            CallWrapupService::CALL_STATUS_CONNECTED,
            'Discussed AC installation quote on WhatsApp call with customer.'
        );
        $this->assertSame('Discussed AC installation quote on WhatsApp call with customer.', $validConnected);

        $this->expectException(\InvalidArgumentException::class);
        ManualCallLogWrapupService::resolveAndValidateRemarks(
            CallWrapupService::CALL_STATUS_CONNECTED,
            'too short'
        );
    }

    public function test_context_for_lead_and_booking_applies_only_to_customer_or_lead_user(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('lead_type_histories');
        Schema::dropIfExists('booking_followups');

        Schema::create('lead_type_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('booking_followups', function (Blueprint $table) {
            $table->id();
            $table->string('booking_id', 64);
            $table->string('for', 32)->nullable();
            $table->string('status', 32)->nullable();
            $table->dateTime('date')->nullable();
            $table->timestamps();
        });

        $whatsapp = app(CallWrapupWhatsAppService::class);

        $lead = new Lead([
            'name' => 'Farooq Dar',
            'phone_number' => '+919876543210',
            'lead_type' => Lead::TYPE_CUSTOMER,
        ]);
        $lead->id = 42;

        // Customer / lead user -> eligible
        $ctxCustomer = $whatsapp->contextForLead($lead, LeadFollowup::CALLED_PARTY_CUSTOMER, CallWrapupService::CALL_STATUS_CONNECTED);
        $this->assertTrue($ctxCustomer['applicable']);
        $this->assertSame('customer_call_followup_summary', $ctxCustomer['preferred_template']);
        $this->assertSame('Farooq', $ctxCustomer['friendly_name']);

        // Non-connected status switches preferred template
        $ctxNoAnswer = $whatsapp->contextForLead($lead, LeadFollowup::CALLED_PARTY_CUSTOMER, CallWrapupService::CALL_STATUS_NO_ANSWER);
        $this->assertTrue($ctxNoAnswer['applicable']);
        $this->assertSame('non_responsive_user', $ctxNoAnswer['preferred_template']);

        // Provider or Other -> not eligible
        $ctxProvider = $whatsapp->contextForLead($lead, LeadFollowup::CALLED_PARTY_PROVIDER, CallWrapupService::CALL_STATUS_CONNECTED);
        $this->assertFalse($ctxProvider['applicable']);

        $ctxOther = $whatsapp->contextForLead($lead, LeadFollowup::CALLED_PARTY_OTHER, CallWrapupService::CALL_STATUS_CONNECTED);
        $this->assertFalse($ctxOther['applicable']);

        // Invalid lead -> not eligible
        $invalidLead = new Lead([
            'name' => 'Spam',
            'phone_number' => '+919876543210',
            'lead_type' => Lead::TYPE_INVALID,
        ]);
        $invalidLead->id = 43;
        $this->assertFalse($whatsapp->contextForLead($invalidLead, LeadFollowup::CALLED_PARTY_CUSTOMER)['applicable']);

        // Booking customer -> eligible; booking provider -> not eligible
        $booking = new Booking;
        $booking->id = 'booking-uuid-1';
        $ctxBookingCust = $whatsapp->contextForBooking($booking, BookingFollowup::CALLED_PARTY_CUSTOMER, 'Sana Mir', '9906123456', CallWrapupService::CALL_STATUS_CONNECTED);
        $this->assertTrue($ctxBookingCust['applicable']);
        $this->assertSame('Sana', $ctxBookingCust['friendly_name']);

        $ctxBookingProv = $whatsapp->contextForBooking($booking, BookingFollowup::CALLED_PARTY_PROVIDER, 'Sana Mir', '9906123456', CallWrapupService::CALL_STATUS_CONNECTED);
        $this->assertFalse($ctxBookingProv['applicable']);
    }

    public function test_manual_call_log_whatsapp_send_and_skip_persist_on_lead_and_booking_followups(): void
    {
        config()->set('services.whatsapp_cloud.token', 'test-token');
        config()->set('services.whatsapp_cloud.phone_id', '123456789');

        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_users');
        Schema::dropIfExists('lead_followups');
        Schema::dropIfExists('booking_followups');

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('phone', 64);
            $table->string('direction', 8);
            $table->string('message_type', 32)->nullable();
            $table->text('message_text')->nullable();
            $table->string('wa_message_id', 191)->nullable();
            $table->string('sent_by_id', 64)->nullable();
            $table->string('sent_by', 120)->nullable();
            $table->string('status', 32)->nullable();
            $table->dateTime('status_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_users', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('phone', 64);
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('human_support_requested_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->text('remarks')->nullable();
            $table->string('contact_channel', 32)->nullable();
            $table->string('call_medium', 32)->nullable();
            $table->string('called_from_number', 32)->nullable();
            $table->string('call_direction', 16)->nullable();
            $table->string('call_format', 24)->nullable();
            $table->unsignedInteger('call_duration_seconds')->nullable();
            $table->string('call_status', 32)->nullable();
            $table->json('conference_participants')->nullable();
            $table->string('whatsapp_status', 24)->nullable();
            $table->dateTime('whatsapp_sent_at')->nullable();
            $table->string('whatsapp_message_id', 191)->nullable();
            $table->text('whatsapp_body')->nullable();
            $table->string('whatsapp_skip_reason', 500)->nullable();
            $table->string('whatsapp_error', 500)->nullable();
            $table->string('urgency', 16)->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('booking_followups', function (Blueprint $table) {
            $table->id();
            $table->string('booking_id', 64);
            $table->text('remarks')->nullable();
            $table->string('contact_channel', 32)->nullable();
            $table->string('call_medium', 32)->nullable();
            $table->string('called_from_number', 32)->nullable();
            $table->string('call_direction', 16)->nullable();
            $table->string('call_format', 24)->nullable();
            $table->unsignedInteger('call_duration_seconds')->nullable();
            $table->string('call_status', 32)->nullable();
            $table->json('conference_participants')->nullable();
            $table->string('whatsapp_status', 24)->nullable();
            $table->dateTime('whatsapp_sent_at')->nullable();
            $table->string('whatsapp_message_id', 191)->nullable();
            $table->text('whatsapp_body')->nullable();
            $table->string('whatsapp_skip_reason', 500)->nullable();
            $table->string('whatsapp_error', 500)->nullable();
            $table->string('urgency', 16)->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        // Mock WhatsAppCloudService so no real HTTP call is made
        $cloudMock = $this->createMock(WhatsAppCloudService::class);
        $cloudMock->method('normalizeRecipientPhone')->willReturn('919876543210');
        $cloudMock->method('sendText')->willReturn('wamid.manual.123');
        $this->app->instance(WhatsAppCloudService::class, $cloudMock);

        $whatsapp = app(CallWrapupWhatsAppService::class);
        $manualSvc = app(ManualCallLogWrapupService::class);

        $actor = new User;
        $actor->id = 'emp-manual-1';
        $actor->first_name = 'Bilal';
        $actor->last_name = 'Ahmad';

        // 1) Send free-text WhatsApp on a Lead manual WhatsApp single call log
        $ctx = [
            'applicable' => true,
            'cloud_configured' => true,
            'phone' => '+919876543210',
            'normalized_phone' => '919876543210',
            'session_open' => true,
            'already_sent' => false,
        ];

        $plan = $whatsapp->preparePlanForContext($ctx, [
            'whatsapp_mode' => 'send',
            'whatsapp_send_type' => 'text',
            'whatsapp_message' => 'Hi Farooq, thanks for speaking with Panun Kaergar on WhatsApp call today.',
        ]);
        $this->assertSame('send_text', $plan['action']);

        $leadFollowup = LeadFollowup::query()->create([
            'lead_id' => 101,
            'contact_channel' => LeadFollowup::CHANNEL_CALL,
            'call_medium' => ManualCallLogWrapupService::SOURCE_WHATSAPP,
            'called_from_number' => '+918899881555',
            'call_direction' => ManualCallLogWrapupService::DIRECTION_OUTBOUND,
            'call_format' => ManualCallLogWrapupService::FORMAT_SINGLE,
            'call_duration_seconds' => 185,
            'call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Spoke on WhatsApp call about plumbing inspection tomorrow.',
            'created_by' => $actor->id,
        ]);

        $waResult = $whatsapp->executePlanForTarget($actor, $plan, [
            'source' => 'manual_call_log_whatsapp',
            'lead_id' => 101,
            'lead_followup_id' => $leadFollowup->id,
        ]);
        $manualSvc->persistWhatsAppOutcome($leadFollowup, $waResult);

        $leadFollowup->refresh();
        $this->assertSame(CallWrapupWhatsAppService::STATUS_SENT, $leadFollowup->whatsapp_status);
        $this->assertSame('wamid.manual.123', $leadFollowup->whatsapp_message_id);
        $this->assertSame('WA Sent', $leadFollowup->whatsappStatusLabel());
        $this->assertSame('WhatsApp', $leadFollowup->callMediumLabel());
        $this->assertSame('+918899881555', $leadFollowup->called_from_number);
        $this->assertFalse($leadFollowup->isConferenceCall());
        $this->assertSame('3:05', $leadFollowup->callDurationLabel());
        $this->assertSame('Spoke', $leadFollowup->callStatusShortLabel());

        // 2) Skip WhatsApp with reason on a Booking Direct conference call log
        $skipPlan = $whatsapp->preparePlanForContext($ctx, [
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
            'whatsapp_skip_details' => 'Shared details on WhatsApp group chat',
        ]);
        $this->assertSame('skip', $skipPlan['action']);

        $bookingFollowup = BookingFollowup::query()->create([
            'booking_id' => 'booking-uuid-99',
            'contact_channel' => BookingFollowup::CHANNEL_CALL,
            'call_medium' => ManualCallLogWrapupService::SOURCE_DIRECT,
            'called_from_number' => '+918899881555',
            'call_direction' => ManualCallLogWrapupService::DIRECTION_OUTBOUND,
            'call_format' => ManualCallLogWrapupService::FORMAT_CONFERENCE,
            'conference_participants' => [
                ['type' => 'customer', 'id' => null, 'name' => 'Sana Mir', 'phone' => '+919906123456'],
                ['type' => 'provider', 'id' => 'prov-1', 'name' => 'Sopore Appliance Repair', 'phone' => '+919906100008'],
            ],
            'call_duration_seconds' => 240,
            'call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'remarks' => 'Conference call with customer and technician to confirm 2 PM visit.',
            'created_by' => $actor->id,
        ]);

        $skipResult = $whatsapp->executePlanForTarget($actor, $skipPlan, [
            'source' => 'manual_call_log_whatsapp',
            'booking_id' => 'booking-uuid-99',
            'booking_followup_id' => $bookingFollowup->id,
        ]);
        $manualSvc->persistWhatsAppOutcome($bookingFollowup, $skipResult);

        $bookingFollowup->refresh();
        $this->assertSame(CallWrapupWhatsAppService::STATUS_SKIPPED, $bookingFollowup->whatsapp_status);
        $this->assertSame('Already messaged on WhatsApp — Shared details on WhatsApp group chat', $bookingFollowup->whatsapp_skip_reason);
        $this->assertSame('WA Skipped', $bookingFollowup->whatsappStatusLabel());
        $this->assertSame('Direct', $bookingFollowup->callMediumLabel());
        $this->assertTrue($bookingFollowup->isConferenceCall());
        $this->assertSame('Customer: Sana Mir · Provider: Sopore Appliance Repair', $bookingFollowup->conferenceSummaryLabel());
        $this->assertSame('4:00', $bookingFollowup->callDurationLabel());
    }
}
