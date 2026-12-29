<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\AiManager\AiManagerAuditService;
use Modules\AdminModule\Services\AiManager\AiManagerCatalogRules;
use Tests\TestCase;

class AiManagerLeadLinkRulesTest extends TestCase
{
    public function test_booked_lead_flags_customer_booking_that_is_not_linked(): void
    {
        $this->ensureLinkTables();

        DB::table('customer_lead_statuses')->insert([
            ['id' => 3, 'name' => 'Booked', 'base_type' => 'completed'],
        ]);
        $leadId = DB::table('leads')->insertGetId([
            'name' => 'Fatima Wani',
            'phone_number' => '9186915155',
            'lead_type' => 'customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lead_type_histories')->insert([
            'lead_id' => $leadId,
            'type' => 'customer',
            'data' => json_encode(['customer_lead_status_id' => 3]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'id' => '721bb88f-ded9-405e-acb6-b387ab0a5fd1',
            'phone' => '+919186915155',
            'user_type' => 'customer',
        ]);
        DB::table('bookings')->insert([
            'id' => '9ca5327b-a69e-4b0d-83be-29f030fd75f9',
            'readable_id' => 'PK16JUN26001',
            'customer_id' => '721bb88f-ded9-405e-acb6-b387ab0a5fd1',
            'lead_id' => null,
            'booking_status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $drafts = $this->detectAudit('lead.booked_without_booking');

        $this->assertCount(1, $drafts);
        $this->assertSame((string) $leadId, $drafts[0]->entityId);
        $this->assertSame('Booked lead booking is not linked', $drafts[0]->title);
        $this->assertStringContainsString('PK16JUN26001', $drafts[0]->problem);
        $this->assertStringContainsString('not linked with this lead', $drafts[0]->problem);
    }

    public function test_booked_lead_with_linked_booking_is_not_flagged(): void
    {
        $this->ensureLinkTables();

        DB::table('customer_lead_statuses')->insert([
            ['id' => 3, 'name' => 'Booked', 'base_type' => 'completed'],
        ]);
        $leadId = DB::table('leads')->insertGetId([
            'name' => 'Linked Customer',
            'phone_number' => '9419000301',
            'lead_type' => 'customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lead_type_histories')->insert([
            'lead_id' => $leadId,
            'type' => 'customer',
            'data' => json_encode(['customer_lead_status_id' => 3]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('bookings')->insert([
            'id' => '11111111-1111-1111-1111-111111111111',
            'readable_id' => 'PKLINKED01',
            'customer_id' => 'customer-linked',
            'lead_id' => $leadId,
            'booking_status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame([], $this->detectAudit('lead.booked_without_booking'));
    }

    public function test_unknown_non_responsive_lead_is_not_flagged_after_contact(): void
    {
        $this->ensureLinkTables();

        $closedId = DB::table('leads')->insertGetId([
            'name' => 'SKTHUSU',
            'phone_number' => '7889429366',
            'lead_type' => 'unknown',
            'non_responsive_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $openId = DB::table('leads')->insertGetId([
            'name' => 'Still Open Unknown',
            'phone_number' => '7889429000',
            'lead_type' => 'unknown',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lead_followups')->insert([
            ['lead_id' => $closedId, 'followup_status' => 'taken', 'created_at' => now(), 'updated_at' => now()],
            ['lead_id' => $openId, 'followup_status' => 'taken', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $drafts = app(AiManagerCatalogRules::class)->detect(
            'lead.stuck_unknown',
            config('ai_manager.rules')['lead.stuck_unknown']
        );

        $this->assertCount(1, $drafts);
        $this->assertSame((string) $openId, $drafts[0]->entityId);
    }

    public function test_completed_provider_lead_matches_company_contact_owner_and_other_phone(): void
    {
        $this->ensureLinkTables();

        DB::table('provider_lead_statuses')->insert([
            ['id' => 3, 'name' => 'Registered', 'base_type' => 'completed'],
        ]);

        $companyLead = $this->completedProviderLead('Company Phone Lead', '+916005703159');
        $contactLead = $this->completedProviderLead('Contact Phone Lead', '6006576545');
        $ownerLead = $this->completedProviderLead('Owner Phone Lead', '6005703000');
        $otherLead = $this->completedProviderLead('Other Phone Lead', '6005703111');
        $missingLead = $this->completedProviderLead('Missing Provider Lead', '6005703999');

        DB::table('users')->insert([
            'id' => 'provider-owner-1',
            'phone' => '+916005703000',
            'user_type' => 'provider-admin',
        ]);
        DB::table('providers')->insert([
            'id' => 'e4c7680b-459e-4dfd-9653-19e2ced48048',
            'user_id' => 'provider-owner-1',
            'company_name' => 'Bismillah Pest Control Services',
            'company_phone' => '+916005703159',
            'contact_person_phone' => '+916006576545',
            'contact_phone_digits' => '6006576545',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('party_alternate_phones')->insert([
            'owner_type' => 'provider',
            'owner_id' => 'e4c7680b-459e-4dfd-9653-19e2ced48048',
            'phone_digits' => '6005703111',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $drafts = app(AiManagerCatalogRules::class)->detect(
            'lead.provider_completed_no_provider',
            config('ai_manager.rules')['lead.provider_completed_no_provider']
        );
        $flagged = array_map(fn ($draft) => $draft->entityId, $drafts);

        $this->assertNotContains((string) $companyLead, $flagged);
        $this->assertNotContains((string) $contactLead, $flagged);
        $this->assertNotContains((string) $ownerLead, $flagged);
        $this->assertNotContains((string) $otherLead, $flagged);
        $this->assertContains((string) $missingLead, $flagged);
        $this->assertCount(1, $drafts);
    }

    /**
     * @return list<\Modules\AdminModule\Services\AiManager\FindingDraft>
     */
    private function detectAudit(string $ruleKey): array
    {
        $audit = app(AiManagerAuditService::class);
        $detect = new \ReflectionMethod($audit, 'detect');
        $detect->setAccessible(true);

        return $detect->invoke($audit, $ruleKey, config('ai_manager.rules')[$ruleKey]);
    }

    private function completedProviderLead(string $name, string $phone): int
    {
        $leadId = DB::table('leads')->insertGetId([
            'name' => $name,
            'phone_number' => $phone,
            'lead_type' => 'provider',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lead_type_histories')->insert([
            'lead_id' => $leadId,
            'type' => 'provider',
            'data' => json_encode(['provider_lead_status_id' => 3]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $leadId;
    }

    private function ensureLinkTables(): void
    {
        Schema::dropIfExists('party_alternate_phones');
        Schema::dropIfExists('superfone_calls');
        Schema::dropIfExists('lead_followups');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('providers');
        Schema::dropIfExists('users');
        Schema::dropIfExists('customer_lead_statuses');
        Schema::dropIfExists('provider_lead_statuses');
        Schema::dropIfExists('lead_type_histories');
        Schema::dropIfExists('leads');

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type', 64)->default('customer');
            $table->timestamp('non_responsive_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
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
            $table->string('name');
            $table->string('base_type', 32)->nullable();
        });
        Schema::create('provider_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_type', 32)->nullable();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->softDeletes();
        });
        Schema::create('providers', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->string('contact_phone_digits')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->string('customer_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('followup_status')->nullable();
            $table->timestamps();
        });
        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('outcome')->nullable();
        });
        Schema::create('party_alternate_phones', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 20);
            $table->string('owner_id');
            $table->string('phone_digits', 20);
            $table->timestamps();
        });
    }
}
