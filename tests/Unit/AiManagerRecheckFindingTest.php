<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AiManager\AiManagerAuditService;
use Modules\AdminModule\Services\AiManager\AiManagerCatalogRules;
use Tests\TestCase;

class AiManagerRecheckFindingTest extends TestCase
{
    public function test_recheck_closes_only_the_requested_issue(): void
    {
        config([
            'ai_manager.enabled' => true,
            'ai_manager.notifications.bell' => false,
            'ai_manager.notifications.fcm' => false,
        ]);

        $this->createTables();

        $openId = '11111111-1111-1111-1111-111111111111';
        $fixedId = '22222222-2222-2222-2222-222222222222';

        DB::table('bookings')->insert([
            [
                'id' => $openId,
                'readable_id' => 'TEST-OPEN',
                'assignee_id' => null,
                'booking_status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $fixedId,
                'readable_id' => 'TEST-FIXED',
                'assignee_id' => '33333333-3333-3333-3333-333333333333',
                'booking_status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $openFinding = $this->makeFinding('booking.unassigned', $openId, 'TEST-OPEN has no assignee.');
        $otherFinding = $this->makeFinding('booking.unassigned', $fixedId, 'TEST-FIXED has no assignee.');

        $rule = config('ai_manager.rules')['booking.unassigned'];
        $scoped = app(AiManagerCatalogRules::class)->detect('booking.unassigned', $rule, 'booking', $fixedId);
        $this->assertSame([], $scoped);

        $result = app(AiManagerAuditService::class)->recheckFinding($otherFinding);

        $this->assertFalse($result['still_open']);
        $this->assertTrue($result['resolved']);
        $this->assertSame('auto_resolved', $otherFinding->fresh()->status);
        $this->assertSame('open', $openFinding->fresh()->status);
        $this->assertSame(1, AiManagerFinding::query()->where('status', 'open')->count());
    }

    public function test_recheck_keeps_an_issue_open_when_the_record_is_still_broken(): void
    {
        config([
            'ai_manager.enabled' => true,
            'ai_manager.notifications.bell' => false,
            'ai_manager.notifications.fcm' => false,
        ]);

        $this->createTables();

        $bookingId = '11111111-1111-1111-1111-111111111111';
        DB::table('bookings')->insert([
            'id' => $bookingId,
            'readable_id' => 'TEST-OPEN',
            'assignee_id' => null,
            'booking_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $finding = $this->makeFinding('booking.unassigned', $bookingId, 'Old problem text');
        $before = $finding->last_detected_at;

        $this->travel(2)->minutes();

        $result = app(AiManagerAuditService::class)->recheckFinding($finding);
        $finding->refresh();

        $this->assertTrue($result['still_open']);
        $this->assertSame('open', $finding->status);
        $this->assertTrue($finding->last_detected_at->greaterThan($before));
        $this->assertStringContainsString('TEST-OPEN', $finding->problem);
    }

    public function test_recheck_record_updates_stale_customer_missing_fields_to_hunt_ready_gaps(): void
    {
        config([
            'ai_manager.enabled' => true,
            'ai_manager.notifications.bell' => false,
            'ai_manager.notifications.fcm' => false,
        ]);

        $this->createLeadFindingTables();

        $leadId = DB::table('leads')->insertGetId([
            'name' => 'Adnan Bhat',
            'phone_number' => '9000200001',
            'lead_type' => 'customer',
            'remarks' => 'Created by staff',
            'hunting_status' => 'off',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lead_type_histories')->insert([
            'lead_id' => $leadId,
            'type' => 'customer',
            'data' => json_encode([
                'zone_id' => 'zone-1',
                'area_id' => 3,
                'service_category' => 'cat-1',
                'service_subcategory' => null,
                'estimated_service_at' => '2026-12-30T11:00',
                'service_description' => 'Inverter not charging',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $finding = AiManagerFinding::query()->create([
            'rule_key' => 'lead.customer_missing_fields',
            'severity' => 'medium',
            'entity_type' => 'lead',
            'entity_id' => (string) $leadId,
            'fingerprint' => 'lead.customer_missing_fields:lead:'.$leadId,
            'title' => 'Customer lead is missing details',
            'problem' => 'Adnan Bhat (#'.$leadId.'): Missing: zone, service category, sub-category.',
            'fix_steps' => ['Open the lead.'],
            'visit_url' => '/admin/lead/'.$leadId,
            'status' => 'open',
            'first_detected_at' => now()->subHours(4),
            'last_detected_at' => now()->subHours(4),
        ]);

        app(AiManagerAuditService::class)->recheckRecord('lead', (string) $leadId);
        $finding->refresh();

        $this->assertSame('open', $finding->status);
        $this->assertStringContainsString('Missing: sub-category.', $finding->problem);
        $this->assertStringNotContainsString('zone', $finding->problem);
        $this->assertStringNotContainsString('service category', $finding->problem);
        $this->assertSame('service_subcategory', $finding->focus_key);
    }

    private function createTables(): void
    {
        Schema::dropIfExists('ai_manager_findings');
        Schema::dropIfExists('bookings');

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->uuid('assignee_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ai_manager_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('rule_key', 80);
            $table->string('severity', 16);
            $table->string('entity_type', 40);
            $table->string('entity_id', 64);
            $table->string('fingerprint', 191)->unique();
            $table->uuid('owner_user_id')->nullable();
            $table->string('title');
            $table->text('problem');
            $table->json('fix_steps');
            $table->string('visit_url', 500);
            $table->string('visit_label', 80)->default('Visit page');
            $table->string('focus_key', 80)->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamp('first_detected_at')->nullable();
            $table->timestamp('last_detected_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->string('notified_severity', 16)->nullable();
            $table->timestamp('notify_deferred_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->timestamp('snoozed_until')->nullable();
            $table->string('dismiss_reason', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->timestamps();
        });
    }

    private function createLeadFindingTables(): void
    {
        $this->createTables();

        Schema::dropIfExists('customer_lead_statuses');
        Schema::dropIfExists('provider_lead_statuses');
        Schema::dropIfExists('lead_type_histories');
        Schema::dropIfExists('leads');

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type', 64)->default('customer');
            $table->text('remarks')->nullable();
            $table->string('handled_by', 64)->nullable();
            $table->string('hunting_status', 32)->default('off');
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
    }

    private function makeFinding(string $ruleKey, string $entityId, string $problem): AiManagerFinding
    {
        return AiManagerFinding::query()->create([
            'rule_key' => $ruleKey,
            'severity' => 'medium',
            'entity_type' => 'booking',
            'entity_id' => $entityId,
            'fingerprint' => $ruleKey.':booking:'.$entityId,
            'title' => 'Booking has no assignee',
            'problem' => $problem,
            'fix_steps' => ['Assign someone'],
            'visit_url' => '/admin/booking/details/'.$entityId,
            'status' => 'open',
            'first_detected_at' => now()->subHour(),
            'last_detected_at' => now()->subHour(),
        ]);
    }
}
