<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\QuickPhoneLookupService;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class QuickPhoneLookupServiceTest extends TestCase
{
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('provider_id')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('user_addresses', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->nullable();
            $table->string('address')->nullable();
            $table->string('landmark')->nullable();
            $table->string('city')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_number')->nullable();
            $table->timestamps();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->string('company_address')->nullable();
            $table->string('district')->nullable();
            $table->uuid('zone_id')->nullable();
            $table->integer('is_approved')->default(1);
            $table->integer('is_active')->default(1);
            $table->integer('is_suspended')->default(0);
            $table->float('avg_rating')->default(0);
            $table->integer('rating_count')->default(0);
            $table->integer('order_count')->default(0);
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('party_alternate_phones', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 20);
            $table->uuid('owner_id');
            $table->string('phone_digits', 20)->unique();
            $table->unsignedBigInteger('linked_from_lead_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('customer_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_type')->default('pending');
            $table->timestamps();
        });

        Schema::create('provider_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_type')->default('pending');
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('ad_source_id')->nullable();
            $table->string('lead_type')->default('unknown');
            $table->string('lead_temperature')->nullable();
            $table->string('handled_by')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('date_time_of_lead_received')->nullable();
            $table->timestamp('next_followup_at')->nullable();
            $table->string('next_followup_reason')->nullable();
            $table->timestamp('non_responsive_at')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('lead_type_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type');
            $table->text('data')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->timestamp('followup_at')->nullable();
            $table->timestamp('next_followup_at')->nullable();
            $table->text('remarks')->nullable();
            $table->text('recording_summary')->nullable();
            $table->string('contact_channel')->nullable();
            $table->string('call_medium', 32)->nullable();
            $table->string('call_direction', 16)->nullable();
            $table->string('call_format', 16)->nullable();
            $table->unsignedInteger('call_duration_seconds')->nullable();
            $table->string('call_status', 32)->nullable();
            $table->string('called_party_type', 32)->nullable();
            $table->string('called_name')->nullable();
            $table->string('followup_status')->default('taken');
            $table->string('called_number')->nullable();
            $table->text('conference_participants')->nullable();
            $table->string('recording_path')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->uuid('created_by')->nullable();
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('pinned_at')->nullable();
            $table->uuid('pinned_by')->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('cdr_uuid')->unique();
            $table->string('direction')->nullable();
            $table->string('disposition')->nullable();
            $table->string('outcome')->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_phone_digits')->nullable();
            $table->string('staff_name')->nullable();
            $table->uuid('employee_user_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->uuid('provider_id')->nullable();
            $table->uuid('customer_user_id')->nullable();
            $table->uuid('booking_id')->nullable();
            $table->unsignedBigInteger('booking_followup_id')->nullable();
            $table->timestamp('wrapup_required_at')->nullable();
            $table->timestamp('wrapup_completed_at')->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('recording_path')->nullable();
            $table->text('summary_text')->nullable();
            $table->text('payloads')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('translationable_type');
            $table->string('translationable_id');
            $table->string('locale');
            $table->string('key')->nullable();
            $table->text('value')->nullable();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->uuid('customer_id')->nullable();
            $table->uuid('provider_id')->nullable();
            $table->uuid('category_id')->nullable();
            $table->uuid('sub_category_id')->nullable();
            $table->uuid('assignee_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('service_address_id')->nullable();
            $table->string('booking_status')->default('pending');
            $table->float('total_booking_amount')->default(0);
            $table->integer('is_paid')->default(0);
            $table->timestamp('service_schedule')->nullable();
            $table->timestamps();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('booking_followups', function (Blueprint $table) {
            $table->id();
            $table->uuid('booking_id');
            $table->timestamp('date')->nullable();
            $table->timestamp('followup_at')->nullable();
            $table->string('reason')->nullable();
            $table->string('for')->nullable();
            $table->string('status')->default('completed');
            $table->text('remarks')->nullable();
            $table->text('recording_summary')->nullable();
            $table->string('contact_channel')->nullable();
            $table->string('call_medium', 32)->nullable();
            $table->string('call_direction', 16)->nullable();
            $table->string('call_format', 16)->nullable();
            $table->unsignedInteger('call_duration_seconds')->nullable();
            $table->string('call_status', 32)->nullable();
            $table->string('called_party_type', 32)->nullable();
            $table->string('called_name')->nullable();
            $table->string('called_number')->nullable();
            $table->text('conference_participants')->nullable();
            $table->string('recording_path')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_users', function (Blueprint $table) {
            $table->id();
            $table->string('channel')->default('whatsapp');
            $table->string('phone');
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->string('handled_by')->nullable();
            $table->timestamp('human_support_requested_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel')->default('whatsapp');
            $table->string('phone');
            $table->text('message_text')->nullable();
            $table->string('direction')->default('IN');
            $table->string('message_type')->default('text');
            $table->timestamp('admin_seen_at')->nullable();
            $table->string('sent_by')->nullable();
            $table->uuid('sent_by_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        DB::table('users')->insert([
            'id' => '00000000-0000-0000-0000-000000000001',
            'first_name' => 'Kamran',
            'last_name' => 'Admin',
            'email' => 'admin@example.com',
            'phone' => '+919000000001',
            'user_type' => 'super-admin',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->superAdmin = User::query()->findOrFail('00000000-0000-0000-0000-000000000001');
        $this->be($this->superAdmin);
    }

    public function test_rejects_phone_with_fewer_than_seven_digits(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(QuickPhoneLookupService::class)->lookup('12345', $this->superAdmin);
    }

    public function test_fetches_provider_profile_last_call_bookings_whatsapp_and_interactions(): void
    {
        $providerUserId = '11111111-1111-1111-1111-111111111111';
        $providerId = '22222222-2222-2222-2222-222222222222';
        $customerId = '33333333-3333-3333-3333-333333333333';
        $catId = '44444444-4444-4444-4444-444444444444';
        $bookingId = '55555555-5555-5555-5555-555555555555';

        DB::table('users')->insert([
            [
                'id' => $providerUserId,
                'first_name' => 'Tariq',
                'last_name' => 'Plumber',
                'phone' => '+919876543210',
                'user_type' => 'provider-admin',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $customerId,
                'first_name' => 'Bilal',
                'last_name' => 'Mir',
                'phone' => '+919111222333',
                'user_type' => 'customer',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('providers')->insert([
            'id' => $providerId,
            'user_id' => $providerUserId,
            'company_name' => 'Kashmir Plumbing Co',
            'contact_person_name' => 'Tariq Ahmad',
            'company_phone' => '+919876543210',
            'district' => 'Srinagar',
            'is_approved' => 1,
            'is_active' => 1,
            'avg_rating' => 4.8,
            'rating_count' => 14,
            'order_count' => 27,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('categories')->insert([
            'id' => $catId,
            'name' => 'Plumbing',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('bookings')->insert([
            'id' => $bookingId,
            'readable_id' => 'PK-9001',
            'customer_id' => $customerId,
            'provider_id' => $providerId,
            'category_id' => $catId,
            'booking_status' => 'ongoing',
            'total_booking_amount' => 1200,
            'is_paid' => 0,
            'service_schedule' => Carbon::now('Asia/Kolkata')->addHours(2),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('superfone_calls')->insert([
            'cdr_uuid' => 'cdr-old',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'duration_seconds' => 0,
            'started_at' => Carbon::now()->subHours(3),
            'customer_phone' => '+919876543210',
            'customer_phone_digits' => '9876543210',
            'provider_id' => $providerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('superfone_calls')->insert([
            'cdr_uuid' => 'cdr-latest',
            'direction' => 'OUTBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
            'duration_seconds' => 145,
            'started_at' => Carbon::now()->subMinutes(15),
            'customer_phone' => '+919876543210',
            'customer_phone_digits' => '9876543210',
            'staff_name' => 'Kamran Admin',
            'employee_user_id' => $this->superAdmin->id,
            'provider_id' => $providerId,
            'booking_id' => $bookingId,
            'wrapup_remarks' => 'Provider confirmed reaching customer site at 3 PM.',
            'recording_path' => 'sample.mp3',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_users')->insert([
            'channel' => 'whatsapp',
            'phone' => '919876543210',
            'name' => 'Tariq WA',
            'type' => 'PROVIDER',
            'handled_by' => 'AI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_messages')->insert([
            'channel' => 'whatsapp',
            'phone' => '919876543210',
            'message_text' => 'I am on the way to the customer location.',
            'direction' => 'IN',
            'message_type' => 'text',
            'admin_seen_at' => null,
            'created_at' => Carbon::now()->subMinutes(5),
        ]);

        $result = app(QuickPhoneLookupService::class)->lookup('+91 98765-43210', $this->superAdmin);

        $this->assertTrue($result['found']);
        $this->assertSame('9876543210', $result['digits']);
        $this->assertSame('Kashmir Plumbing Co', $result['display_name']);
        $this->assertNotNull($result['provider']);
        $this->assertSame('Approved', $result['provider']['approval_status']);
        $this->assertSame(4.8, $result['provider']['avg_rating']);

        // Last call assertions
        $this->assertNotNull($result['last_call']);
        $this->assertSame('OUTBOUND', $result['last_call']['direction']);
        $this->assertSame('answered', $result['last_call']['outcome']);
        $this->assertSame('2:25', $result['last_call']['duration_label']);
        $this->assertTrue($result['last_call']['has_recording']);
        $this->assertStringContainsString('reaching customer site', (string) $result['last_call']['remarks']);
        $this->assertSame(2, $result['call_stats']['total']);
        $this->assertSame(1, $result['call_stats']['answered']);
        $this->assertSame(1, $result['call_stats']['missed']);
        $this->assertSame(1, $result['call_stats']['outbound']);

        // Bookings assertions
        $this->assertSame(1, $result['bookings']['counts']['open']);
        $this->assertSame('PK-9001', $result['bookings']['items'][0]['readable_id']);
        $this->assertSame('Provider', $result['bookings']['items'][0]['role']);

        // WhatsApp assertions
        $this->assertNotNull($result['whatsapp']);
        $this->assertSame(1, $result['whatsapp']['unread_count']);

        // Interactions timeline sorted newest first: WA msg (5m ago) -> Latest call (15m ago) -> Missed call (3h ago)
        $this->assertCount(3, $result['interactions']);
        $this->assertSame('whatsapp', $result['interactions'][0]['category']);
        $this->assertSame('call', $result['interactions'][1]['category']);
        $this->assertSame('call', $result['interactions'][2]['category']);
    }

    public function test_returns_last_user_whatsapp_message_and_ai_reply_clearly(): void
    {
        DB::table('whatsapp_users')->insert([
            'channel' => 'whatsapp',
            'phone' => '919111222333',
            'name' => 'Aamir Khan',
            'handled_by' => 'AI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_messages')->insert([
            'channel' => 'whatsapp',
            'phone' => '919111222333',
            'message_text' => 'Need a plumber in Rajbagh tomorrow morning',
            'direction' => 'IN',
            'message_type' => 'text',
            'sent_by' => 'Customer',
            'created_at' => Carbon::now()->subMinutes(10),
        ]);

        DB::table('whatsapp_messages')->insert([
            'channel' => 'whatsapp',
            'phone' => '919111222333',
            'message_text' => 'Sure! I can book a plumber for Rajbagh tomorrow at 10 AM. Please confirm your address.',
            'direction' => 'OUT',
            'message_type' => 'text',
            'sent_by' => 'AI',
            'created_at' => Carbon::now()->subMinutes(9),
        ]);

        $result = app(QuickPhoneLookupService::class)->lookup('9111222333', $this->superAdmin);

        $this->assertTrue($result['found']);
        $this->assertNotNull($result['whatsapp']);
        $this->assertSame(2, $result['whatsapp']['total_messages']);
        $this->assertSame(1, $result['whatsapp']['ai_message_count']);
        $this->assertSame('AI', $result['whatsapp']['handled_by']);
        $this->assertSame('Need a plumber in Rajbagh tomorrow morning', $result['whatsapp']['last_user_message']['text']);
        $this->assertSame('Sure! I can book a plumber for Rajbagh tomorrow at 10 AM. Please confirm your address.', $result['whatsapp']['last_ai_message']['text']);
        $this->assertTrue($result['whatsapp']['last_ai_message']['is_ai']);

        $badges = array_column($result['interactions'], 'badge');
        $this->assertContains('WhatsApp · User', $badges);
        $this->assertContains('WhatsApp · AI', $badges);
    }

    public function test_lookup_reads_whatsapp_thread_status_without_status_color_column(): void
    {
        Schema::create('whatsapp_chat_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('channel')->default('whatsapp');
            $table->string('name');
            $table->string('bucket', 16)->default('open');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('whatsapp_chat_thread_meta', function (Blueprint $table) {
            $table->string('phone', 50)->primary();
            $table->string('channel')->default('whatsapp');
            $table->unsignedBigInteger('whatsapp_chat_status_id')->nullable();
            $table->timestamps();
        });

        DB::table('whatsapp_chat_statuses')->insert([
            'id' => 2,
            'channel' => 'whatsapp',
            'name' => 'Closed',
            'bucket' => 'closed',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_users')->insert([
            'channel' => 'whatsapp',
            'phone' => '919797115111',
            'name' => 'Status Contact',
            'handled_by' => 'Staff',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_messages')->insert([
            'channel' => 'whatsapp',
            'phone' => '919797115111',
            'message_text' => 'Need an electrician',
            'direction' => 'IN',
            'message_type' => 'text',
            'created_at' => now(),
        ]);

        DB::table('whatsapp_chat_thread_meta')->insert([
            'phone' => '919797115111',
            'channel' => 'whatsapp',
            'whatsapp_chat_status_id' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(QuickPhoneLookupService::class)->lookup('9797115111', $this->superAdmin);

        $this->assertTrue($result['found']);
        $this->assertNotNull($result['whatsapp']);
        $this->assertSame('Closed', $result['whatsapp']['thread_status']);
    }

    public function test_resolves_customer_open_lead_followups_and_alternate_phone(): void
    {
        $customerId = '66666666-6666-6666-6666-666666666666';

        DB::table('users')->insert([
            'id' => $customerId,
            'first_name' => 'Asha',
            'last_name' => 'Khan',
            'email' => 'asha@example.com',
            'phone' => '+919988776655',
            'user_type' => 'customer',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Link an alternate phone to Asha
        app(PartyPhoneDirectory::class)->addAlternate(
            PartyAlternatePhone::OWNER_CUSTOMER,
            $customerId,
            '917766554433'
        );

        $statusId = DB::table('customer_lead_statuses')->insertGetId([
            'name' => 'Quoted',
            'base_type' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $leadId = DB::table('leads')->insertGetId([
            'name' => 'Asha Khan',
            'phone_number' => '+919988776655',
            'lead_type' => 'customer',
            'lead_temperature' => 'hot',
            'handled_by' => $this->superAdmin->id,
            'remarks' => 'Needs AC gas refill at Rajbagh',
            'date_time_of_lead_received' => Carbon::now()->subDay(),
            'next_followup_at' => Carbon::now()->subHours(2),
            'next_followup_reason' => 'Confirm slot timing',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('lead_type_histories')->insert([
            'lead_id' => $leadId,
            'type' => 'customer',
            'data' => json_encode(['customer_lead_status_id' => $statusId]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('lead_followups')->insert([
            'lead_id' => $leadId,
            'followup_at' => Carbon::now()->subHours(4),
            'remarks' => 'Shared quotation of Rs 1800, customer will confirm by evening.',
            'contact_channel' => 'call',
            'followup_status' => 'taken',
            'created_by' => $this->superAdmin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('lead_comments')->insert([
            'lead_id' => $leadId,
            'created_by' => $this->superAdmin->id,
            'body' => 'VIP repeat customer, prioritize technician.',
            'is_pinned' => 1,
            'created_at' => Carbon::now()->subHour(),
            'updated_at' => now(),
        ]);

        // Search using the ALTERNATE number!
        $result = app(QuickPhoneLookupService::class)->lookup('7766554433', $this->superAdmin);

        $this->assertTrue($result['found']);
        $this->assertTrue($result['matched_via_alternate']);
        $this->assertSame('Asha Khan', $result['display_name']);
        $this->assertNotNull($result['customer']);
        $this->assertSame('9988776655', $result['other_phones'][0]['digits']);

        // Lead details resolved via primary phone of the owner
        $this->assertSame(1, $result['leads']['total']);
        $this->assertSame(1, $result['leads']['open']);
        $this->assertSame('Quoted', $result['leads']['items'][0]['status_label']);
        $this->assertTrue($result['leads']['items'][0]['next_followup_overdue']);
        $this->assertSame('Kamran Admin', $result['leads']['items'][0]['handler']);

        // Timeline includes both the pinned note and the follow-up
        $categories = array_column($result['interactions'], 'category');
        $this->assertContains('note', $categories);
        $this->assertContains('followup', $categories);
    }

    public function test_returns_clean_unknown_result_with_create_lead_action(): void
    {
        $result = app(QuickPhoneLookupService::class)->lookup('9012345678', $this->superAdmin);

        $this->assertFalse($result['found']);
        $this->assertSame('9012345678', $result['digits']);
        $this->assertSame('New / Unknown Number', $result['classifications'][0]['label']);
        $this->assertNull($result['last_call']);

        $actionLabels = array_column($result['quick_actions'], 'label');
        $this->assertContains('Create Lead', $actionLabels);
    }

    public function test_respects_gate_permissions_for_restricted_employee(): void
    {
        $employeeId = '77777777-7777-7777-7777-777777777777';
        $customerId = '88888888-8888-8888-8888-888888888888';

        DB::table('users')->insert([
            [
                'id' => $employeeId,
                'first_name' => 'Limited',
                'last_name' => 'Staff',
                'phone' => '+919000000099',
                'user_type' => 'admin-employee',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $customerId,
                'first_name' => 'Secret',
                'last_name' => 'Customer',
                'phone' => '+919555444333',
                'user_type' => 'customer',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('leads')->insert([
            'name' => 'Lead Visible',
            'phone_number' => '+919555444333',
            'lead_type' => 'customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_messages')->insert([
            'channel' => 'whatsapp',
            'phone' => '919555444333',
            'message_text' => 'Private WA text',
            'direction' => 'IN',
            'message_type' => 'text',
            'created_at' => now(),
        ]);

        $employee = User::query()->findOrFail($employeeId);
        $this->be($employee);

        Gate::define('lead_view', fn () => true);
        Gate::define('lead_add', fn () => false);
        Gate::define('provider_view', fn () => false);
        Gate::define('customer_view', fn () => false);
        Gate::define('booking_view', fn () => false);
        Gate::define('whatsapp_chat_view', fn () => false);

        $result = app(QuickPhoneLookupService::class)->lookup('9555444333', $employee);

        $this->assertTrue($result['found']);
        $this->assertSame(1, $result['leads']['total']);
        $this->assertNull($result['customer']);
        $this->assertNull($result['whatsapp']);
        $this->assertSame([], $result['interactions']);
    }

    public function test_controller_endpoint_returns_validation_error_and_success_payload(): void
    {
        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\AdminController::class);
        $service = app(QuickPhoneLookupService::class);

        $emptyReq = \Illuminate\Http\Request::create('/admin/dashboard/phone-lookup', 'GET', ['phone' => '123']);
        $badResp = $controller->quickPhoneLookup($emptyReq, $service);

        $this->assertSame(422, $badResp->getStatusCode());
        $badData = $badResp->getData(true);
        $this->assertNotEmpty($badData['message'] ?? null);

        $okReq = \Illuminate\Http\Request::create('/admin/dashboard/phone-lookup', 'GET', ['phone' => '+91 90001 11222']);
        $okResp = $controller->quickPhoneLookup($okReq, $service);

        $this->assertSame(200, $okResp->getStatusCode());
        $okData = $okResp->getData(true);
        $this->assertSame('9000111222', $okData['data']['digits']);
        $this->assertSame('+91 90001 11222', $okData['data']['query']);
    }

    public function test_suggest_returns_deduped_quick_pick_matches_for_partial_digits(): void
    {
        $ownerId = '55555555-5555-5555-5555-555555555555';
        $providerId = '66666666-6666-6666-6666-666666666666';

        DB::table('users')->insert([
            'id' => $ownerId,
            'first_name' => 'Bilal',
            'last_name' => 'Plumber',
            'phone' => '+919906100001',
            'user_type' => 'provider-admin',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('providers')->insert([
            'id' => $providerId,
            'user_id' => $ownerId,
            'company_name' => 'Valley Plumbing Works',
            'company_phone' => '+919906100001',
            'contact_person_name' => 'Bilal Ahmad',
            'contact_person_phone' => '+919906100001',
            'is_approved' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('leads')->insert([
            'name' => 'Valley Plumber Lead',
            'phone_number' => '+919906100001',
            'lead_type' => 'provider',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(QuickPhoneLookupService::class);
        $this->assertSame([], $service->suggest('99', $this->superAdmin));

        $matches = $service->suggest('9906', $this->superAdmin);
        $this->assertCount(1, $matches);
        $this->assertSame('9906100001', $matches[0]['digits']);
        $this->assertSame('Valley Plumbing Works', $matches[0]['name']);
        $roleLabels = array_column($matches[0]['roles'], 'label');
        $this->assertContains('Provider', $roleLabels);
        $this->assertContains('Provider Lead', $roleLabels);

        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\AdminController::class);
        $req = \Illuminate\Http\Request::create('/admin/dashboard/phone-suggest', 'GET', ['q' => '9906']);
        $resp = $controller->quickPhoneSuggest($req, $service);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertCount(1, $resp->getData(true)['data']);
    }

    public function test_last_call_includes_manual_lead_and_booking_call_logs_without_duplicating_superfone(): void
    {
        $customerId = '99999999-1111-1111-1111-111111111111';
        $providerId = '99999999-2222-2222-2222-222222222222';
        $providerUserId = '99999999-3333-3333-3333-333333333333';
        $bookingId = '99999999-4444-4444-4444-444444444444';

        DB::table('users')->insert([
            [
                'id' => $customerId,
                'first_name' => 'Farooq',
                'last_name' => 'Ahmad',
                'phone' => '+919700112233',
                'user_type' => 'customer',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $providerUserId,
                'first_name' => 'Imran',
                'last_name' => 'Technician',
                'phone' => '+919700445566',
                'user_type' => 'provider-admin',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('providers')->insert([
            'id' => $providerId,
            'user_id' => $providerUserId,
            'company_name' => 'Imran Electricals',
            'company_phone' => '+919700445566',
            'contact_person_name' => 'Imran Technician',
            'contact_person_phone' => '+919700445566',
            'is_approved' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $leadId = DB::table('leads')->insertGetId([
            'name' => 'Farooq Ahmad',
            'phone_number' => '+919700112233',
            'lead_type' => 'customer',
            'created_at' => now()->subDays(2),
            'updated_at' => now(),
        ]);

        DB::table('bookings')->insert([
            'id' => $bookingId,
            'readable_id' => '100999',
            'customer_id' => $customerId,
            'provider_id' => $providerId,
            'lead_id' => $leadId,
            'booking_status' => 'accepted',
            'total_booking_amount' => 1500,
            'created_at' => now()->subDay(),
            'updated_at' => now(),
        ]);

        // 1) Older Superfone call to Customer + its auto-synced lead_followup (must NOT be double-counted)
        $syncedLeadFollowupId = DB::table('lead_followups')->insertGetId([
            'lead_id' => $leadId,
            'followup_at' => Carbon::now()->subHours(5),
            'remarks' => 'Auto synced Superfone remark',
            'contact_channel' => 'call',
            'called_number' => '+919700112233',
            'followup_status' => 'taken',
            'created_by' => $this->superAdmin->id,
            'created_at' => Carbon::now()->subHours(5),
            'updated_at' => Carbon::now()->subHours(5),
        ]);

        DB::table('superfone_calls')->insert([
            'cdr_uuid' => 'cdr-manual-merge-1',
            'direction' => 'INBOUND',
            'outcome' => 'answered',
            'duration_seconds' => 90,
            'started_at' => Carbon::now()->subHours(5),
            'customer_phone' => '+919700112233',
            'customer_phone_digits' => '9700112233',
            'employee_user_id' => $this->superAdmin->id,
            'lead_id' => $leadId,
            'lead_followup_id' => $syncedLeadFollowupId,
            'wrapup_remarks' => 'Customer asked for visit tomorrow.',
            'created_at' => Carbon::now()->subHours(5),
            'updated_at' => Carbon::now()->subHours(5),
        ]);

        // 2) Newer Manual WhatsApp Call on Lead to Customer
        DB::table('lead_followups')->insert([
            'lead_id' => $leadId,
            'followup_at' => Carbon::now()->subMinutes(30),
            'remarks' => 'Confirmed morning slot on WhatsApp call.',
            'contact_channel' => 'call',
            'call_medium' => 'whatsapp',
            'call_direction' => 'outbound',
            'call_format' => 'single',
            'call_duration_seconds' => 195,
            'call_status' => 'connected',
            'called_party_type' => 'customer',
            'called_name' => 'Farooq Ahmad',
            'called_number' => '+919700112233',
            'followup_status' => 'taken',
            'created_by' => $this->superAdmin->id,
            'created_at' => Carbon::now()->subMinutes(30),
            'updated_at' => Carbon::now()->subMinutes(30),
        ]);

        // 3) Manual Direct Call on Booking to PROVIDER (must show for Provider, NOT leak into Customer's Last Call)
        DB::table('booking_followups')->insert([
            'booking_id' => $bookingId,
            'date' => Carbon::now()->subMinutes(10),
            'followup_at' => Carbon::now()->subMinutes(10),
            'for' => 'provider',
            'status' => 'completed',
            'remarks' => 'Provider phone rang, no answer.',
            'contact_channel' => 'call',
            'call_medium' => 'direct',
            'call_direction' => 'outbound',
            'call_format' => 'single',
            'call_duration_seconds' => 0,
            'call_status' => 'no_answer',
            'called_party_type' => 'provider',
            'called_name' => 'Imran Technician',
            'called_number' => '+919700445566',
            'created_by' => $this->superAdmin->id,
            'created_at' => Carbon::now()->subMinutes(10),
            'updated_at' => Carbon::now()->subMinutes(10),
        ]);

        $service = app(QuickPhoneLookupService::class);

        // Customer lookup: most recent call is the Manual WhatsApp Call (not the older Superfone call, and not the Provider's call)
        $custResult = $service->lookup('9700112233', $this->superAdmin);
        $this->assertNotNull($custResult['last_call']);
        $this->assertTrue($custResult['last_call']['is_manual']);
        $this->assertSame('whatsapp', $custResult['last_call']['source']);
        $this->assertSame('WhatsApp Call', $custResult['last_call']['source_label']);
        $this->assertSame('OUTBOUND', $custResult['last_call']['direction']);
        $this->assertSame('answered', $custResult['last_call']['outcome']);
        $this->assertSame('3:15', $custResult['last_call']['duration_label']);
        $this->assertStringContainsString('WhatsApp call', (string) $custResult['last_call']['remarks']);

        // Combined call stats: 1 Superfone + 1 Manual (auto-synced lead_followup NOT double-counted)
        $this->assertSame(2, $custResult['call_stats']['total']);
        $this->assertSame(1, $custResult['call_stats']['superfone_total']);
        $this->assertSame(1, $custResult['call_stats']['manual_total']);
        $this->assertSame(2, $custResult['call_stats']['answered']);
        $this->assertSame(1, $custResult['call_stats']['outbound']);
        $this->assertSame(1, $custResult['call_stats']['inbound']);

        // Timeline: both Superfone and Manual WhatsApp Call appear under category = 'call', with no duplicate followup
        $callEvents = array_values(array_filter(
            $custResult['interactions'],
            fn (array $ev) => ($ev['category'] ?? null) === 'call'
        ));
        $this->assertCount(2, $callEvents);
        $this->assertStringContainsString('WhatsApp Call', (string) $callEvents[0]['badge']);
        $this->assertStringContainsString('Superfone', (string) $callEvents[1]['badge']);

        // Provider lookup: sees the Manual Direct Call on the booking as Last Call even with 0 Superfone calls
        $provResult = $service->lookup('9700445566', $this->superAdmin);
        $this->assertNotNull($provResult['last_call']);
        $this->assertTrue($provResult['last_call']['is_manual']);
        $this->assertSame('direct', $provResult['last_call']['source']);
        $this->assertSame('Direct Call', $provResult['last_call']['source_label']);
        $this->assertSame('unanswered', $provResult['last_call']['outcome']);
        $this->assertSame('No answer', $provResult['last_call']['outcome_label']);
        $this->assertSame('Booking #100999', $provResult['last_call']['linked_label']);
        $this->assertSame(1, $provResult['call_stats']['total']);
        $this->assertSame(0, $provResult['call_stats']['superfone_total']);
        $this->assertSame(1, $provResult['call_stats']['manual_total']);

        // Conference call involving both Customer & Provider matches secondary participant too
        DB::table('booking_followups')->insert([
            'booking_id' => $bookingId,
            'date' => Carbon::now()->subMinutes(2),
            'followup_at' => Carbon::now()->subMinutes(2),
            'for' => 'customer',
            'status' => 'completed',
            'remarks' => 'Conference call aligned arrival time.',
            'contact_channel' => 'call',
            'call_medium' => 'whatsapp',
            'call_direction' => 'outbound',
            'call_format' => 'conference',
            'call_duration_seconds' => 140,
            'call_status' => 'connected',
            'called_party_type' => 'customer',
            'called_name' => 'Farooq Ahmad',
            'called_number' => '+919700112233',
            'conference_participants' => json_encode([
                ['type' => 'customer', 'id' => $customerId, 'name' => 'Farooq Ahmad', 'phone' => '+919700112233'],
                ['type' => 'provider', 'id' => $providerId, 'name' => 'Imran Technician', 'phone' => '+919700445566'],
            ]),
            'created_by' => $this->superAdmin->id,
            'created_at' => Carbon::now()->subMinutes(2),
            'updated_at' => Carbon::now()->subMinutes(2),
        ]);

        $provAfterConf = $service->lookup('9700445566', $this->superAdmin);
        $this->assertTrue($provAfterConf['last_call']['is_conference']);
        $this->assertSame('WhatsApp Call', $provAfterConf['last_call']['source_label']);
        $this->assertSame(2, $provAfterConf['call_stats']['total']);
        $this->assertSame(2, $provAfterConf['call_stats']['manual_total']);
    }
}
