<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Services\LeadHuntingBoardService;
use Tests\TestCase;

class LeadHuntingBoardServiceTest extends TestCase
{
    public function test_hunt_ready_requires_all_job_fields(): void
    {
        $service = new LeadHuntingBoardService();

        $this->assertFalse($service->isHuntReady([]));
        $this->assertFalse($service->isHuntReady([
            'service_subcategory' => 'sub-1',
            'zone_id' => 'zone-1',
            'area_id' => '1',
            'estimated_service_at' => '2026-04-06 10:00:00',
        ]));

        $this->assertTrue($service->isHuntReady([
            'service_subcategory' => 'sub-1',
            'zone_id' => 'zone-1',
            'area_id' => '1',
            'estimated_service_at' => '2026-04-06 10:00:00',
            'service_description' => 'Kitchen sink blocked',
        ]));

        $this->assertTrue($service->isHuntReady([
            'service_subcategory' => 'sub-1',
            'zone_id' => 'zone-1',
            'area_id' => '1',
            'estimated_service_at' => '2026-04-06 10:00:00',
            'service_name' => 'svc-1',
        ]));
    }

    public function test_unpublish_reasons(): void
    {
        $this->assertSame(
            ['found_provider', 'cancelled'],
            LeadHuntingBoardService::unpublishReasons()
        );
    }

    public function test_unpublish_if_published_skips_when_not_on_board(): void
    {
        $service = $this->getMockBuilder(LeadHuntingBoardService::class)
            ->onlyMethods(['unpublish', 'schemaReady'])
            ->getMock();
        $service->method('schemaReady')->willReturn(true);
        $service->expects($this->never())->method('unpublish');

        $lead = new \Modules\LeadManagement\Entities\Lead();
        $lead->hunting_status = \Modules\LeadManagement\Entities\Lead::HUNTING_OFF;

        $this->assertSame(
            $lead,
            $service->unpublishIfPublished($lead, LeadHuntingBoardService::UNPUBLISH_FOUND_PROVIDER)
        );
    }

    public function test_unpublish_if_published_unpublishes_published_leads(): void
    {
        $lead = new \Modules\LeadManagement\Entities\Lead();
        $lead->hunting_status = \Modules\LeadManagement\Entities\Lead::HUNTING_PUBLISHED;

        $service = $this->getMockBuilder(LeadHuntingBoardService::class)
            ->onlyMethods(['unpublish', 'schemaReady'])
            ->getMock();
        $service->method('schemaReady')->willReturn(true);
        $service->expects($this->once())
            ->method('unpublish')
            ->with($lead, LeadHuntingBoardService::UNPUBLISH_FOUND_PROVIDER, 'booked')
            ->willReturn($lead);

        $this->assertSame(
            $lead,
            $service->unpublishIfPublished($lead, LeadHuntingBoardService::UNPUBLISH_FOUND_PROVIDER, 'booked')
        );
    }

    public function test_public_jobs_are_hidden_until_provider_is_approved(): void
    {
        $provider = new \Modules\ProviderManagement\Entities\Provider();
        $provider->is_approved = 2;

        $service = new LeadHuntingBoardService();
        $result = $service->publicJobsForProvider($provider);

        $this->assertSame([], $result['data']);
        $this->assertSame(0, $result['total']);
        $this->assertSame(0, $result['pending_action_count']);
        $this->assertSame(0, $service->pendingActionCountForProvider($provider));
    }

    public function test_auto_start_hunting_publishes_complete_pending_customer_lead(): void
    {
        Carbon::setTestNow('2026-04-06 09:00:00');
        $this->ensureHuntingTables();

        $lead = Lead::query()->create([
            'name' => 'Aamir',
            'phone_number' => '9419000001',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => Lead::HUNTING_OFF,
        ]);

        $data = [
            'service_subcategory' => 'sub-1',
            'zone_id' => 'zone-1',
            'area_id' => '1',
            'estimated_service_at' => '2026-04-06 14:00:00',
            'service_description' => 'AC gas refill needed',
        ];

        $service = $this->getMockBuilder(LeadHuntingBoardService::class)
            ->onlyMethods(['startHunting'])
            ->getMock();
        $service->expects($this->once())
            ->method('startHunting')
            ->with($lead)
            ->willReturn($lead);

        $this->assertTrue($service->autoStartHuntingIfEligible($lead, false, $data));
    }

    public function test_auto_start_hunting_respects_guardrails_and_opt_out(): void
    {
        Carbon::setTestNow('2026-04-06 09:00:00');
        $this->ensureHuntingTables();

        DB::table('customer_lead_statuses')->insert([
            'id' => 9,
            'name' => 'Booked',
            'base_type' => 'booked',
        ]);

        $baseData = [
            'service_subcategory' => 'sub-1',
            'zone_id' => 'zone-1',
            'area_id' => '1',
            'estimated_service_at' => '2026-04-06 14:00:00',
            'service_description' => 'Kitchen sink leak',
        ];

        $service = $this->getMockBuilder(LeadHuntingBoardService::class)
            ->onlyMethods(['startHunting'])
            ->getMock();
        $service->expects($this->never())->method('startHunting');

        $lead = Lead::query()->create([
            'name' => 'Bilal',
            'phone_number' => '9419000002',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => Lead::HUNTING_OFF,
        ]);

        // Opt-out checkbox ticked
        $this->assertFalse($service->autoStartHuntingIfEligible($lead, true, $baseData));

        // Previously manually unpublished
        $lead->hunting_status = Lead::HUNTING_UNPUBLISHED;
        $this->assertFalse($service->autoStartHuntingIfEligible($lead, false, $baseData));

        // Reset to off, test other guardrails
        $lead->hunting_status = Lead::HUNTING_OFF;
        $this->assertFalse($service->autoStartHuntingIfEligible($lead, false, array_merge($baseData, ['customer_lead_status_id' => 9])));
        $this->assertFalse($service->autoStartHuntingIfEligible($lead, false, array_merge($baseData, ['temporary_provider_id' => 'prov-1'])));
        $this->assertFalse($service->autoStartHuntingIfEligible($lead, false, array_merge($baseData, ['booking_id' => 'book-1'])));
        $this->assertFalse($service->autoStartHuntingIfEligible($lead, false, array_merge($baseData, ['estimated_service_at' => '2026-04-06 06:00:00'])));

        // Non-responsive lead
        $lead->non_responsive_at = now();
        $this->assertFalse($service->autoStartHuntingIfEligible($lead, false, $baseData));
    }

    public function test_unpublish_for_created_booking_closes_direct_lead_id(): void
    {
        $this->ensureHuntingTables();

        $lead = Lead::query()->create([
            'name' => 'Direct Lead',
            'phone_number' => '9419000010',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => Lead::HUNTING_PUBLISHED,
        ]);

        $booking = new Booking();
        $booking->id = 'book-direct-1';
        $booking->readable_id = 'PK06APR26001';
        $booking->lead_id = $lead->id;
        $booking->booking_status = 'accepted';

        $service = $this->getMockBuilder(LeadHuntingBoardService::class)
            ->onlyMethods(['unpublish'])
            ->getMock();
        $service->expects($this->once())
            ->method('unpublish')
            ->with(
                $this->callback(fn (Lead $l) => (int) $l->id === (int) $lead->id),
                LeadHuntingBoardService::UNPUBLISH_FOUND_PROVIDER,
                $this->stringContains('PK06APR26001')
            )
            ->willReturn($lead);

        $this->assertSame(1, $service->unpublishForCreatedBooking($booking));
    }

    public function test_unpublish_for_created_booking_matches_phone_and_subcategory_when_lead_id_missing(): void
    {
        $this->ensureHuntingTables();

        $plumbingLead = Lead::query()->create([
            'name' => 'Same Customer Plumbing',
            'phone_number' => '+91 94190 00020',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => Lead::HUNTING_PUBLISHED,
        ]);
        DB::table('lead_type_histories')->insert([
            'lead_id' => $plumbingLead->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => json_encode(['service_subcategory' => 'sub-plumbing']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $acLead = Lead::query()->create([
            'name' => 'Same Customer AC',
            'phone_number' => '9419000020',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => Lead::HUNTING_PUBLISHED,
        ]);
        DB::table('lead_type_histories')->insert([
            'lead_id' => $acLead->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => json_encode(['service_subcategory' => 'sub-ac']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->insert([
            'id' => 'cust-1',
            'phone' => '9419000020',
        ]);

        $booking = new Booking();
        $booking->id = 'book-standalone-1';
        $booking->readable_id = 'PK06APR26002';
        $booking->lead_id = null;
        $booking->customer_id = 'cust-1';
        $booking->sub_category_id = 'sub-ac';
        $booking->booking_status = 'pending';

        $unpublishedIds = [];
        $service = $this->getMockBuilder(LeadHuntingBoardService::class)
            ->onlyMethods(['unpublish'])
            ->getMock();
        $service->expects($this->once())
            ->method('unpublish')
            ->willReturnCallback(function (Lead $l) use (&$unpublishedIds) {
                $unpublishedIds[] = (int) $l->id;

                return $l;
            });

        $this->assertSame(1, $service->unpublishForCreatedBooking($booking));
        $this->assertSame([(int) $acLead->id], $unpublishedIds);
    }

    private function ensureHuntingTables(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('users');
        Schema::dropIfExists('user_addresses');
        Schema::dropIfExists('customer_lead_statuses');
        Schema::dropIfExists('lead_type_histories');
        Schema::dropIfExists('leads');

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type', 64)->default('customer');
            $table->string('hunting_status', 32)->default('off');
            $table->timestamp('hunting_started_at')->nullable();
            $table->string('hunting_started_by', 64)->nullable();
            $table->timestamp('hunting_unpublished_at')->nullable();
            $table->string('hunting_unpublished_by', 64)->nullable();
            $table->string('hunting_unpublish_reason', 64)->nullable();
            $table->text('hunting_unpublish_notes')->nullable();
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

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('phone')->nullable();
        });

        Schema::create('user_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('contact_person_number')->nullable();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('customer_id')->nullable();
            $table->string('sub_category_id')->nullable();
            $table->string('booking_status')->default('pending');
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
