<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Entities\LeadProviderAttempt;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Services\LeadProgressService;
use Tests\TestCase;

class LeadBookingQuestionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureTables();
    }

    public function test_booked_status_helper_covers_booked_and_completed(): void
    {
        $this->assertTrue(CustomerLeadStatus::isBookedBaseType('booked'));
        $this->assertTrue(CustomerLeadStatus::isBookedBaseType('completed'));
        $this->assertFalse(CustomerLeadStatus::isBookedBaseType('pending'));
        $this->assertFalse(CustomerLeadStatus::isBookedBaseType('cancel'));
    }

    public function test_booking_questions_require_job_details_and_do_not_require_a_booking(): void
    {
        $lead = $this->customerLead();

        $questions = app(LeadProgressService::class)->bookingQuestions($lead);
        $keys = array_column($questions['items'], 'key');

        $this->assertFalse($questions['ready']);
        $this->assertContains('zone', $keys);
        $this->assertContains('area', $keys);
        $this->assertContains('category', $keys);
        $this->assertContains('job_text', $keys);
        $this->assertContains('available_provider', $keys);
        $this->assertContains('price_quoted', $keys);
        $this->assertNotContains('booking', $keys);
        $this->assertStringContainsString('Zone', app(LeadProgressService::class)->bookingQuestionsMessage($questions));
    }

    public function test_booking_questions_are_ready_when_required_answers_are_saved(): void
    {
        $lead = $this->customerLead([
            'zone_id' => 'zone-1',
            'area_id' => '11',
            'service_category' => 'cat-1',
            'service_subcategory' => 'sub-1',
            'estimated_service_at' => '2026-12-31 10:00:00',
            'service_description' => 'Kitchen sink is blocked',
        ]);

        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'urgency' => 'today',
            'discussion_mode' => 'direct_call',
            'no_quote' => 1,
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $questions = app(LeadProgressService::class)->bookingQuestions($lead->fresh());

        $this->assertTrue($questions['ready']);
        $this->assertSame([], $questions['missing']);
        $this->assertSame('', app(LeadProgressService::class)->bookingQuestionsMessage($questions));
    }

    public function test_unanswered_quote_decision_is_required_before_booking(): void
    {
        $lead = $this->customerLead([
            'zone_id' => 'zone-1',
            'area_id' => '11',
            'service_category' => 'cat-1',
            'service_subcategory' => 'sub-1',
            'estimated_service_at' => '2026-12-31 10:00:00',
            'service_description' => 'Kitchen sink is blocked',
        ]);

        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'urgency' => 'today',
            'discussion_mode' => 'direct_call',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $questions = app(LeadProgressService::class)->bookingQuestions($lead->fresh());
        $missing = array_column($questions['missing'], 'key');

        $this->assertFalse($questions['ready']);
        $this->assertContains('price_quoted', $missing);
        $this->assertContains('quoted_price', $missing);
        $this->assertSame('1', $questions['values']['price_quoted']);
    }

    public function test_created_booking_moves_progress_to_confirm_before_close(): void
    {
        $lead = $this->customerLead([
            'zone_id' => 'zone-1',
            'area_id' => '11',
            'service_category' => 'cat-1',
            'service_subcategory' => 'sub-1',
            'estimated_service_at' => '2026-12-31 10:00:00',
            'service_description' => 'Kitchen sink is blocked',
        ]);
        app(LeadProgressService::class)->bookingQuestions($lead);

        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => 'find_provider',
            'urgency' => 'today',
            'discussion_mode' => 'direct_call',
            'quoted_price' => 1500,
            'price_agreed' => 1,
        ]);

        app(LeadProgressService::class)->prepareCloseAsBooked($lead->fresh());

        $this->assertSame('confirm_booking', LeadProgress::query()->where('lead_id', $lead->id)->value('step'));
    }

    public function test_saved_quote_also_requires_budget_and_agreement(): void
    {
        $lead = $this->customerLead([
            'zone_id' => 'zone-1',
            'area_id' => '11',
            'service_category' => 'cat-1',
            'service_subcategory' => 'sub-1',
            'estimated_service_at' => '2026-12-31 10:00:00',
            'service_description' => 'Kitchen sink is blocked',
        ]);

        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'urgency' => 'today',
            'discussion_mode' => 'direct_call',
            'quoted_price' => 1500,
            'no_quote' => 0,
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $questions = app(LeadProgressService::class)->bookingQuestions($lead->fresh());
        $missing = array_column($questions['missing'], 'key');

        $this->assertFalse($questions['ready']);
        $this->assertContains('customer_budget', $missing);
        $this->assertContains('price_agreed', $missing);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function customerLead(array $data = []): Lead
    {
        $lead = Lead::query()->create([
            'name' => 'Booking questions customer',
            'phone_number' => '9000300001',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => 'off',
            'date_time_of_lead_received' => now(),
        ]);

        LeadTypeHistory::query()->create([
            'lead_id' => $lead->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => array_merge([
                'customer_lead_status_id' => 1,
                'booking_status' => 'pending',
            ], $data),
        ]);

        return $lead->fresh();
    }

    private function ensureTables(): void
    {
        foreach ([
            'lead_provider_attempts',
            'lead_step_events',
            'lead_progress',
            'lead_followups',
            'superfone_calls',
            'lead_type_histories',
            'customer_lead_statuses',
            'leads',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type', 64)->default('customer');
            $table->string('hunting_status', 32)->default('off');
            $table->timestamp('date_time_of_lead_received')->nullable();
            $table->timestamp('next_followup_at')->nullable();
            $table->timestamp('non_responsive_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('lead_type_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('customer_lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_type', 32)->nullable();
        });

        Schema::create('lead_progress', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->unique();
            $table->string('step', 32)->default('new');
            $table->timestamp('step_started_at')->nullable();
            $table->string('next_action', 32)->nullable();
            $table->string('waiting_on', 16)->nullable();
            $table->string('urgency', 16)->nullable();
            $table->string('discussion_mode', 24)->nullable();
            $table->decimal('quoted_price', 12, 2)->nullable();
            $table->decimal('customer_budget', 12, 2)->nullable();
            $table->boolean('budget_unknown')->default(false);
            $table->boolean('price_agreed')->default(false);
            $table->boolean('no_quote')->default(false);
            $table->timestamps();
        });

        Schema::create('lead_step_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('kind', 16)->default('step');
            $table->string('step', 32)->nullable();
            $table->string('title');
            $table->string('note', 1000)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->string('status', 16)->default('open');
            $table->string('actor_id', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('lead_provider_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('provider_id', 64)->nullable();
            $table->string('provider_name');
            $table->string('response', 16)->default('');
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->timestamp('followup_at')->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->string('called_provider_id', 64)->nullable();
            $table->string('call_status', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('direction', 16)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
