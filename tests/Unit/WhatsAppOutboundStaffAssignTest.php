<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\WhatsAppModule\Entities\WhatsAppUser;
use Modules\WhatsAppModule\Services\LeadWhatsAppAssignmentSyncService;
use Modules\WhatsAppModule\Services\WhatsAppMessagePersistenceService;
use Tests\TestCase;

class WhatsAppOutboundStaffAssignTest extends TestCase
{
    private string $staffId = 'emp-uuid-staff-1';

    private string $providerId = 'provider-uuid-sahil-1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamp('deleted_at')->nullable();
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

        Schema::create('lead_change_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('changed_by', 64)->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('phone', 64);
            $table->text('message_text')->nullable();
            $table->string('direction', 8);
            $table->string('message_type', 32)->default('TEXT');
            $table->string('wa_message_id')->nullable();
            $table->string('sent_by_id', 64)->nullable();
            $table->string('sent_by')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('whatsapp_users', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('phone', 64);
            $table->string('name')->nullable();
            $table->string('handled_by', 64)->nullable();
            $table->timestamps();
        });

        DB::table('users')->insert([
            [
                'id' => $this->staffId,
                'first_name' => 'Pardeep',
                'last_name' => 'Singh',
                'user_type' => 'admin-employee',
            ],
            [
                'id' => $this->providerId,
                'first_name' => 'Sahil',
                'last_name' => 'nazir',
                'user_type' => 'provider-admin',
            ],
        ]);

        DB::table('whatsapp_users')->insert([
            'channel' => 'whatsapp',
            'phone' => '919797793070',
            'name' => 'Sahil nazir',
            'handled_by' => $this->staffId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Lead::query()->create([
            'name' => 'sahil nazir',
            'phone_number' => '+919797793070',
            'lead_type' => Lead::TYPE_UNKNOWN,
            'handled_by' => $this->staffId,
        ]);
    }

    public function test_provider_triggered_outbound_does_not_steal_chat_or_lead(): void
    {
        app(WhatsAppMessagePersistenceService::class)->persistOutboundAutomation(
            '919797793070',
            'Template: provider_booking_ongoing',
            'wamid.provider.1',
            'Booking',
            $this->providerId
        );

        $message = DB::table('whatsapp_messages')->where('wa_message_id', 'wamid.provider.1')->first();
        $this->assertNotNull($message);
        $this->assertSame($this->providerId, $message->sent_by_id);

        $waUser = WhatsAppUser::query()->where('phone', '919797793070')->first();
        $this->assertSame($this->staffId, $waUser?->handled_by);

        $lead = Lead::query()->where('phone_number', '+919797793070')->first();
        $this->assertSame($this->staffId, $lead?->handled_by);
        $this->assertSame(0, DB::table('lead_change_logs')->count());
    }

    public function test_staff_triggered_outbound_assigns_chat_and_open_lead(): void
    {
        DB::table('whatsapp_users')->where('phone', '919797793070')->update(['handled_by' => 'AI']);
        Lead::query()->where('phone_number', '+919797793070')->update(['handled_by' => Lead::HANDLED_BY_AI]);

        app(WhatsAppMessagePersistenceService::class)->persistOutboundAutomation(
            '919797793070',
            'Staff reply',
            'wamid.staff.1',
            'Booking',
            $this->staffId
        );

        $waUser = WhatsAppUser::query()->where('phone', '919797793070')->first();
        $this->assertSame($this->staffId, $waUser?->handled_by);

        $lead = Lead::query()->where('phone_number', '+919797793070')->first();
        $this->assertSame($this->staffId, $lead?->handled_by);
    }

    public function test_chat_sync_ignores_provider_handler(): void
    {
        app(LeadWhatsAppAssignmentSyncService::class)->onChatHandlerAssigned(
            '919797793070',
            $this->providerId
        );

        $lead = Lead::query()->where('phone_number', '+919797793070')->first();
        $this->assertSame($this->staffId, $lead?->handled_by);
    }
}
