<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\AiManager\AiManagerCatalogRules;
use Tests\TestCase;

class AiManagerCatalogRulesTest extends TestCase
{
    public function test_booking_unassigned_detects_active_booking_without_assignee(): void
    {
        Schema::dropIfExists('bookings');
        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->uuid('assignee_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        \Illuminate\Support\Facades\DB::table('bookings')->insert([
            'id' => '11111111-1111-1111-1111-111111111111',
            'readable_id' => 'TEST-1',
            'assignee_id' => null,
            'booking_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rule = config('ai_manager.rules')['booking.unassigned'];
        $drafts = app(AiManagerCatalogRules::class)->detect('booking.unassigned', $rule);

        $this->assertCount(1, $drafts);
        $this->assertSame('booking.unassigned', $drafts[0]->ruleKey);
        $this->assertSame('11111111-1111-1111-1111-111111111111', $drafts[0]->entityId);
    }

    public function test_customer_not_hunting_flags_only_hunt_ready_leads_still_off(): void
    {
        \Carbon\Carbon::setTestNow('2026-04-06 12:00:00');
        $this->ensureLeadAiTables();

        // 1. Hunt-ready, hunting off, updated 2h ago -> SHOULD flag
        $leadFlagged = \Illuminate\Support\Facades\DB::table('leads')->insertGetId([
            'name' => 'Skipped Hunt Lead',
            'phone_number' => '9419000101',
            'lead_type' => 'customer',
            'hunting_status' => 'off',
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(2),
        ]);
        \Illuminate\Support\Facades\DB::table('lead_type_histories')->insert([
            'lead_id' => $leadFlagged,
            'type' => 'customer',
            'data' => json_encode([
                'service_subcategory' => 'sub-1',
                'zone_id' => 'zone-1',
                'area_id' => '1',
                'estimated_service_at' => '2026-04-06 16:00:00',
                'service_description' => 'Fix tap',
            ]),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        // 2. Manually unpublished -> should NOT flag
        $leadUnpublished = \Illuminate\Support\Facades\DB::table('leads')->insertGetId([
            'name' => 'Unpublished Lead',
            'phone_number' => '9419000102',
            'lead_type' => 'customer',
            'hunting_status' => 'unpublished',
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(2),
        ]);
        \Illuminate\Support\Facades\DB::table('lead_type_histories')->insert([
            'lead_id' => $leadUnpublished,
            'type' => 'customer',
            'data' => json_encode([
                'service_subcategory' => 'sub-1',
                'zone_id' => 'zone-1',
                'area_id' => '1',
                'estimated_service_at' => '2026-04-06 16:00:00',
                'service_description' => 'Fix tap',
            ]),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        // 3. Incomplete fields -> should NOT flag here (handled by lead.customer_missing_fields)
        $leadIncomplete = \Illuminate\Support\Facades\DB::table('leads')->insertGetId([
            'name' => 'Incomplete Lead',
            'phone_number' => '9419000103',
            'lead_type' => 'customer',
            'hunting_status' => 'off',
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(2),
        ]);
        \Illuminate\Support\Facades\DB::table('lead_type_histories')->insert([
            'lead_id' => $leadIncomplete,
            'type' => 'customer',
            'data' => json_encode(['zone_id' => 'zone-1']),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        $rule = config('ai_manager.rules')['lead.customer_not_hunting'];
        $drafts = app(AiManagerCatalogRules::class)->detect('lead.customer_not_hunting', $rule);

        $this->assertCount(1, $drafts);
        $this->assertSame('lead.customer_not_hunting', $drafts[0]->ruleKey);
        $this->assertSame((string) $leadFlagged, $drafts[0]->entityId);
        $this->assertSame('start_hunting', $drafts[0]->focusKey);
    }

    public function test_customer_missing_fields_flags_missing_hunt_ready_fields(): void
    {
        $this->ensureLeadAiTables();

        $leadMissing = \Illuminate\Support\Facades\DB::table('leads')->insertGetId([
            'name' => 'Missing Subcategory & Details',
            'phone_number' => '9419000201',
            'lead_type' => 'customer',
            'remarks' => 'Customer called',
            'hunting_status' => 'off',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('lead_type_histories')->insert([
            'lead_id' => $leadMissing,
            'type' => 'customer',
            'data' => json_encode([
                'zone_id' => 'zone-1',
                'area_id' => '1',
                'service_category' => 'cat-1',
                'estimated_service_at' => '2026-04-06 16:00:00',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $leadCompleteWithServiceName = \Illuminate\Support\Facades\DB::table('leads')->insertGetId([
            'name' => 'Complete Lead',
            'phone_number' => '9419000202',
            'lead_type' => 'customer',
            'remarks' => 'Customer called',
            'hunting_status' => 'off',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('lead_type_histories')->insert([
            'lead_id' => $leadCompleteWithServiceName,
            'type' => 'customer',
            'data' => json_encode([
                'zone_id' => 'zone-1',
                'area_id' => '1',
                'service_category' => 'cat-1',
                'service_subcategory' => 'sub-1',
                'estimated_service_at' => '2026-04-06 16:00:00',
                'service_name' => 'svc-1',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rule = config('ai_manager.rules')['lead.customer_missing_fields'];
        $audit = app(\Modules\AdminModule\Services\AiManager\AiManagerAuditService::class);
        $method = new \ReflectionMethod($audit, 'customerLeadsMissingFields');
        $method->setAccessible(true);
        $drafts = $method->invoke($audit, 'lead.customer_missing_fields', $rule);

        $this->assertCount(1, $drafts);
        $this->assertSame((string) $leadMissing, $drafts[0]->entityId);
        $this->assertStringContainsString('sub-category', $drafts[0]->problem);
        $this->assertStringContainsString('job details', $drafts[0]->problem);
        $this->assertStringNotContainsString('zone', $drafts[0]->problem);
        $this->assertStringNotContainsString('service category', $drafts[0]->problem);
        $this->assertSame('service_subcategory', $drafts[0]->focusKey);
    }

    public function test_customer_missing_fields_matches_hunt_ready_when_only_subcategory_is_missing(): void
    {
        $this->ensureLeadAiTables();

        $leadId = \Illuminate\Support\Facades\DB::table('leads')->insertGetId([
            'name' => 'Adnan Bhat',
            'phone_number' => '9000200001',
            'lead_type' => 'customer',
            'remarks' => 'Created by staff',
            'hunting_status' => 'off',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('lead_type_histories')->insert([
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

        $rule = config('ai_manager.rules')['lead.customer_missing_fields'];
        $audit = app(\Modules\AdminModule\Services\AiManager\AiManagerAuditService::class);
        $method = new \ReflectionMethod($audit, 'customerLeadsMissingFields');
        $method->setAccessible(true);
        $drafts = $method->invoke($audit, 'lead.customer_missing_fields', $rule);

        $this->assertCount(1, $drafts);
        $this->assertSame((string) $leadId, $drafts[0]->entityId);
        $this->assertStringContainsString('Missing: sub-category.', $drafts[0]->problem);
        $this->assertStringNotContainsString('zone', $drafts[0]->problem);
        $this->assertStringNotContainsString('service category', $drafts[0]->problem);
        $this->assertSame('service_subcategory', $drafts[0]->focusKey);
    }

    public function test_customer_missing_fields_ignores_category_when_hunt_ready_fields_are_filled(): void
    {
        $this->ensureLeadAiTables();

        \Illuminate\Support\Facades\DB::table('leads')->insertGetId([
            'name' => 'Hunt Ready Lead',
            'phone_number' => '9419000203',
            'lead_type' => 'customer',
            'remarks' => 'Customer called',
            'hunting_status' => 'off',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $leadId = (int) \Illuminate\Support\Facades\DB::table('leads')->where('phone_number', '9419000203')->value('id');
        \Illuminate\Support\Facades\DB::table('lead_type_histories')->insert([
            'lead_id' => $leadId,
            'type' => 'customer',
            'data' => json_encode([
                'zone_id' => 'zone-1',
                'area_id' => '1',
                'service_subcategory' => 'sub-1',
                'estimated_service_at' => '2026-04-06 16:00:00',
                'service_description' => 'Fix tap',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rule = config('ai_manager.rules')['lead.customer_missing_fields'];
        $audit = app(\Modules\AdminModule\Services\AiManager\AiManagerAuditService::class);
        $method = new \ReflectionMethod($audit, 'customerLeadsMissingFields');
        $method->setAccessible(true);
        $drafts = $method->invoke($audit, 'lead.customer_missing_fields', $rule);

        $this->assertSame([], $drafts);
    }

    public function test_whatsapp_draft_findings_are_excluded_from_my_issues_and_purged_by_audit(): void
    {
        Schema::dropIfExists('ai_manager_findings');
        Schema::dropIfExists('ai_manager_runs');
        Schema::dropIfExists('whatsapp_bookings');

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
            $table->timestamp('snoozed_until')->nullable();
            $table->string('dismiss_reason', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_manager_runs', function (Blueprint $table) {
            $table->id();
            $table->string('rule_key', 80)->nullable();
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('resolved')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('status', 40);
            $table->string('system_booking_id')->nullable();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\DB::table('whatsapp_bookings')->insert([
            'status' => 'DRAFT',
            'system_booking_id' => null,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        $now = now();
        \Modules\AdminModule\Entities\AiManagerFinding::query()->create([
            'rule_key' => 'whatsapp.draft_stale',
            'severity' => 'high',
            'entity_type' => 'whatsapp_booking',
            'entity_id' => '1',
            'fingerprint' => 'whatsapp.draft_stale:whatsapp_booking:1',
            'title' => 'WhatsApp booking draft is not converted',
            'problem' => 'Stale draft',
            'fix_steps' => ['Open chat'],
            'visit_url' => '/admin/social-inbox/whatsapp/conversations',
            'status' => 'open',
            'first_detected_at' => $now,
            'last_detected_at' => $now,
        ]);
        \Modules\AdminModule\Entities\AiManagerFinding::query()->create([
            'rule_key' => 'whatsapp.old_drafts',
            'severity' => 'medium',
            'entity_type' => 'whatsapp_booking',
            'entity_id' => 'old',
            'fingerprint' => 'whatsapp.old_drafts:whatsapp_booking:old',
            'title' => 'Old WhatsApp booking drafts need a clean-up',
            'problem' => 'Old drafts',
            'fix_steps' => ['Open chat'],
            'visit_url' => '/admin/social-inbox/whatsapp/conversations',
            'status' => 'open',
            'first_detected_at' => $now,
            'last_detected_at' => $now,
        ]);
        \Modules\AdminModule\Entities\AiManagerFinding::query()->create([
            'rule_key' => 'whatsapp.human_waiting',
            'severity' => 'critical',
            'entity_type' => 'whatsapp_user',
            'entity_id' => '42',
            'fingerprint' => 'whatsapp.human_waiting:whatsapp_user:42',
            'title' => 'WhatsApp customer is waiting for a person',
            'problem' => 'Waiting for agent',
            'fix_steps' => ['Reply'],
            'visit_url' => '/admin/social-inbox/whatsapp/conversations',
            'status' => 'open',
            'first_detected_at' => $now,
            'last_detected_at' => $now,
        ]);

        $super = new \Modules\UserManagement\Entities\User;
        $super->id = '00000000-0000-0000-0000-000000000001';
        $super->user_type = 'super-admin';

        $findingService = app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class);
        $this->assertSame(1, $findingService->openCount($super));
        $this->assertSame(
            ['whatsapp.human_waiting'],
            \Modules\AdminModule\Entities\AiManagerFinding::query()->currentlyOpen()->pluck('rule_key')->all()
        );

        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\AiManagerController::class);
        $visibleMethod = new \ReflectionMethod($controller, 'visibleQuery');
        $visibleMethod->setAccessible(true);
        $visibleKeys = $visibleMethod->invoke($controller, $super, true)->pluck('rule_key')->all();
        $this->assertSame(['whatsapp.human_waiting'], $visibleKeys);

        $audit = app(\Modules\AdminModule\Services\AiManager\AiManagerAuditService::class);
        $detectMethod = new \ReflectionMethod($audit, 'detect');
        $detectMethod->setAccessible(true);
        $this->assertSame([], $detectMethod->invoke($audit, 'whatsapp.draft_stale', ['severity' => 'high', 'steps' => []]));
        $this->assertSame([], $detectMethod->invoke($audit, 'whatsapp.old_drafts', ['severity' => 'medium', 'steps' => []]));

        config(['ai_manager.rules' => []]);
        $audit->run('fast');

        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('ai_manager_findings')->whereIn('rule_key', ['whatsapp.draft_stale', 'whatsapp.old_drafts'])->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('ai_manager_findings')->where('entity_type', 'whatsapp_booking')->count());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('ai_manager_findings')->where('rule_key', 'whatsapp.human_waiting')->count());
    }

    private function ensureLeadAiTables(): void
    {
        Schema::dropIfExists('bookings');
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

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_status')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
