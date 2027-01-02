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

class SuperfoneProviderCallMatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'provider_zone',
            'zones',
            'subscribed_services',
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
            $table->string('zone_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('provider_zone', function (Blueprint $table) {
            $table->id();
            $table->string('provider_id');
            $table->string('zone_id');
            $table->timestamps();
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

        Schema::create('subscribed_services', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('provider_id')->nullable();
            $table->string('category_id')->nullable();
            $table->string('sub_category_id')->nullable();
            $table->boolean('is_subscribed')->default(true);
            $table->timestamps();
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
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->string('customer_user_id', 64)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_id', 64)->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_registered_provider_call_is_not_auto_attached_to_lead_or_booking(): void
    {
        $providerId = (string) Str::uuid();
        DB::table('providers')->insert([
            'id' => $providerId,
            'company_name' => 'Kashmir Cool Care',
            'company_phone' => '+919700011001',
            'contact_person_phone' => '+919700011001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Lead::query()->create([
            'name' => 'Provider onboarding',
            'phone_number' => '+919700011001',
            'lead_type' => Lead::TYPE_PROVIDER,
        ]);

        DB::table('bookings')->insert([
            'id' => (string) Str::uuid(),
            'readable_id' => 'PKPROV1',
            'provider_id' => $providerId,
            'booking_status' => 'accepted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919700011001',
            'customer_phone_digits' => '9700011001',
            'direction' => 'INBOUND',
            'disposition' => 'NOANSWER',
            'outcome' => 'missed',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
        ]);

        app(SuperfoneCallService::class)->matchParty($call);
        $call->save();

        $this->assertSame($providerId, (string) $call->provider_id);
        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
        $this->assertSame('provider', $call->called_party_type);

        $call->refresh();
        app(SuperfoneCallService::class)->matchParty($call);
        $call->save();
        $call->refresh();

        $this->assertSame($providerId, (string) $call->provider_id);
        $this->assertNull($call->lead_id);
        $this->assertNull($call->booking_id);
    }

    public function test_unregistered_provider_phone_attaches_the_open_provider_lead(): void
    {
        $lead = Lead::query()->create([
            'name' => 'Future technician',
            'phone_number' => '+919700022002',
            'lead_type' => Lead::TYPE_PROVIDER,
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919700022002',
            'customer_phone_digits' => '9700022002',
            'direction' => 'INBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
            'started_at' => now()->subMinute(),
            'ended_at' => now(),
        ]);

        app(SuperfoneCallService::class)->matchParty($call);

        $this->assertSame((int) $lead->id, (int) $call->lead_id);
        $this->assertNull($call->provider_id);
        $this->assertSame('provider', $call->called_party_type);
    }

    public function test_registered_provider_call_cannot_mint_a_new_unknown_lead(): void
    {
        $providerId = (string) Str::uuid();
        DB::table('providers')->insert([
            'id' => $providerId,
            'company_name' => 'Kashmir Cool Care',
            'company_phone' => '+919700033003',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919700033003',
            'customer_phone_digits' => '9700033003',
            'direction' => 'INBOUND',
            'provider_id' => $providerId,
            'called_party_type' => 'provider',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        app(SuperfoneCallService::class)->createLeadFromCall($call);
    }

    public function test_registered_provider_call_cannot_link_to_a_provider_lead(): void
    {
        $providerId = (string) Str::uuid();
        DB::table('providers')->insert([
            'id' => $providerId,
            'company_name' => 'Kashmir Cool Care',
            'company_phone' => '+919700044004',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lead = Lead::query()->create([
            'name' => 'Old provider lead',
            'phone_number' => '+919700044004',
            'lead_type' => Lead::TYPE_PROVIDER,
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919700044004',
            'customer_phone_digits' => '9700044004',
            'direction' => 'INBOUND',
            'provider_id' => $providerId,
            'called_party_type' => 'provider',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        app(SuperfoneCallService::class)->linkToLead($call, $lead);
    }

    public function test_unlinked_registered_provider_call_can_be_marked_not_relevant_despite_open_booking(): void
    {
        $providerId = (string) Str::uuid();
        DB::table('providers')->insert([
            'id' => $providerId,
            'company_name' => 'Kashmir Cool Care',
            'company_phone' => '+919700055005',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('bookings')->insert([
            'id' => (string) Str::uuid(),
            'readable_id' => 'PKPROV5',
            'provider_id' => $providerId,
            'booking_status' => 'accepted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+919700055005',
            'customer_phone_digits' => '9700055005',
            'direction' => 'INBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
            'duration_seconds' => 180,
            'provider_id' => $providerId,
            'called_party_type' => 'provider',
            'started_at' => now()->subMinutes(3),
            'ended_at' => now(),
        ]);

        $guard = app(\Modules\LeadManagement\Services\CallWrapupService::class)->evaluateNotRelevant($call);

        $this->assertNotSame(
            \Modules\LeadManagement\Services\CallLinkGuardService::STATUS_BLOCKED,
            $guard['status']
        );
        $this->assertContains('Provider general enquiry', \Modules\LeadManagement\Services\CallWrapupService::NOT_RELEVANT_REASONS);
        $this->assertNotContains('Provider general enquiry', $guard['disallowed_categories'] ?? []);
    }
}
