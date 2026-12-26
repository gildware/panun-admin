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
        $this->assertSame('service_subcategory', $drafts[0]->focusKey);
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
