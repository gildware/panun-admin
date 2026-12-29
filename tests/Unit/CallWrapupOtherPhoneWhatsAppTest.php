<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\CallWrapupWhatsAppService;
use Tests\TestCase;

class CallWrapupOtherPhoneWhatsAppTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        config()->set('services.whatsapp_cloud.token', 'test-token');
        config()->set('services.whatsapp_cloud.phone_id', '123456789');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->uuid('provider_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type', 32)->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('party_alternate_phones', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 20);
            $table->string('owner_id', 36);
            $table->string('phone_digits', 20)->unique();
            $table->unsignedBigInteger('linked_from_lead_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('phone', 64);
            $table->text('message_text')->nullable();
            $table->string('direction', 8);
            $table->string('message_type', 32)->default('TEXT');
            $table->dateTime('created_at')->nullable();
        });

        DB::table('users')->insert([
            'id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'first_name' => 'Amina',
            'last_name' => 'Khan',
            'phone' => '+919876543210',
            'user_type' => 'customer',
        ]);
    }

    public function test_prepare_plan_sends_to_new_other_number_and_marks_it_for_save(): void
    {
        $whatsapp = app(CallWrapupWhatsAppService::class);
        $ctx = $whatsapp->withCustomerOtherPhones([
            'applicable' => true,
            'cloud_configured' => true,
            'phone' => '+919876543210',
            'normalized_phone' => '919876543210',
            'session_open' => true,
            'already_sent' => false,
            'customer_id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'lead_id' => null,
            'other_phone_lead_id' => null,
            'started_at' => null,
        ]);

        $this->assertTrue($ctx['can_send_other_phone']);
        $this->assertSame(PartyAlternatePhone::OWNER_CUSTOMER, $ctx['other_phone_owner_type']);

        DB::table('whatsapp_messages')->insert([
            'channel' => 'whatsapp',
            'phone' => '+919123456780',
            'message_text' => 'Please WhatsApp me on this number',
            'direction' => 'IN',
            'message_type' => 'TEXT',
            'created_at' => now()->subMinutes(5),
        ]);

        $plan = $whatsapp->preparePlanForContext($ctx, [
            'whatsapp_mode' => 'send',
            'whatsapp_send_type' => 'text',
            'whatsapp_message' => 'Hi Amina, thanks for speaking with us today.',
            'whatsapp_send_to' => 'other',
            'whatsapp_recipient_phone' => '9123456780',
        ]);

        $this->assertSame('send_text', $plan['action']);
        $this->assertSame('+919123456780', $plan['raw_phone']);
        $this->assertTrue($plan['save_other_phone']);

        $whatsapp->saveRecipientOtherPhoneFromPlan($plan, 'staff-1');

        $this->assertDatabaseHas('party_alternate_phones', [
            'owner_type' => PartyAlternatePhone::OWNER_CUSTOMER,
            'owner_id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'phone_digits' => '9123456780',
        ]);
    }

    public function test_prepare_plan_rejects_number_owned_by_another_customer(): void
    {
        DB::table('users')->insert([
            'id' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
            'first_name' => 'Other',
            'last_name' => 'Customer',
            'phone' => '+919000000001',
            'user_type' => 'customer',
        ]);

        $whatsapp = app(CallWrapupWhatsAppService::class);
        $ctx = $whatsapp->withCustomerOtherPhones([
            'applicable' => true,
            'cloud_configured' => true,
            'phone' => '+919876543210',
            'normalized_phone' => '919876543210',
            'session_open' => true,
            'already_sent' => false,
            'customer_id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'lead_id' => null,
            'other_phone_lead_id' => null,
            'started_at' => null,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $whatsapp->preparePlanForContext($ctx, [
            'whatsapp_mode' => 'send',
            'whatsapp_send_type' => 'text',
            'whatsapp_message' => 'Hi Amina, thanks for speaking with us today.',
            'whatsapp_send_to' => 'other',
            'whatsapp_recipient_phone' => '9000000001',
        ]);
    }
}
