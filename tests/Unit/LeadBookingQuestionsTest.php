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
use Modules\LeadManagement\Support\LeadProgressCatalog as C;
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
        $this->assertContains('discussion_mode', $keys);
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
            'quoted_price' => 1500,
            'price_agreed' => 1,
            'no_quote' => 0,
            'advance_status' => 'paid',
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
        $this->assertNotContains('customer_budget', $missing);
        $this->assertSame('1', $questions['values']['price_quoted']);
    }

    public function test_direct_booking_does_not_require_customer_provider_contact(): void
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
            'discussion_mode' => 'not_needed',
            'quoted_price' => 1500,
            'price_agreed' => 1,
            'no_quote' => 0,
            'advance_status' => 'paid',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $questions = app(LeadProgressService::class)->bookingQuestions($lead->fresh());

        $this->assertTrue($questions['ready']);
        $this->assertSame('not_needed', $questions['values']['discussion_mode']);
        $this->assertSame('Customer will book without talking', \Modules\LeadManagement\Support\LeadProgressCatalog::DISCUSSION_MODES['not_needed']);
        $this->assertSame('Did not contact', \Modules\LeadManagement\Support\LeadProgressCatalog::CONTACT_METHODS['not_contacted']);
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

    public function test_saved_quote_requires_agreement_and_does_not_require_budget(): void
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
        $this->assertContains('price_agreed', $missing);
        $this->assertNotContains('customer_budget', $missing);
        $this->assertContains('customer_price_note', $missing);
    }

    public function test_agreed_quote_is_ready_without_budget_or_who_quoted(): void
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
            'price_agreed' => 1,
            'no_quote' => 0,
            'advance_status' => 'waived',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $questions = app(LeadProgressService::class)->bookingQuestions($lead->fresh());

        $this->assertTrue($questions['ready']);
        $this->assertSame([], $questions['missing']);
    }

    public function test_agreed_quote_still_needs_confirmation_amount_before_booking(): void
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
            'price_agreed' => 1,
            'no_quote' => 0,
            'advance_status' => 'requested',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $service = app(LeadProgressService::class);
        $questions = $service->bookingQuestions($lead->fresh());

        $this->assertFalse($questions['ready']);
        $this->assertContains('confirmation_amount', array_column($questions['missing'], 'key'));
        $this->assertSame('Collect the booking confirmation amount, then create the booking.', $service->bookingQuestionsMessage($questions));
    }

    public function test_disagreed_quote_cannot_create_a_booking(): void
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
            'price_agreed' => 0,
            'customer_price_note' => 'Too expensive, I can pay 1000',
            'no_quote' => 0,
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $service = app(LeadProgressService::class);
        $questions = $service->bookingQuestions($lead->fresh());

        $this->assertFalse($questions['ready']);
        $this->assertSame('The customer did not agree to the price. Keep negotiating, or cancel the lead.', $service->bookingQuestionsMessage($questions));
    }

    public function test_no_quote_is_not_ready_for_booking(): void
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
            'quoted_price' => null,
            'price_agreed' => 0,
            'no_quote' => 1,
            'quote_after_visit' => 1,
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $service = app(LeadProgressService::class);
        $questions = $service->bookingQuestions($lead->fresh());
        $missing = array_column($questions['missing'], 'key');

        $this->assertFalse($questions['ready']);
        $this->assertContains('price_quoted', $missing);
        $this->assertContains('quoted_price', $missing);
        $this->assertSame('0', $questions['values']['price_quoted']);
        $this->assertSame('The price is not quoted yet. Enter the quote, then ask whether the customer agreed.', $service->bookingQuestionsMessage($questions));
        $this->assertSame('price_negotiation', $service->inferredStep($lead->fresh(), LeadProgress::query()->where('lead_id', $lead->id)->first()));
    }

    public function test_quote_not_needed_does_not_block_booking_on_price(): void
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
            'discussion_mode' => 'not_needed',
            'quoted_price' => null,
            'price_agreed' => 0,
            'no_quote' => 0,
            'quote_not_needed' => 1,
            'quote_after_visit' => 0,
            'advance_status' => 'paid',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $service = app(LeadProgressService::class);
        $questions = $service->bookingQuestions($lead->fresh());
        $missing = array_column($questions['missing'], 'key');

        $this->assertNotContains('price_quoted', $missing);
        $this->assertNotContains('quoted_price', $missing);
        $this->assertNotContains('price_agreed', $missing);
        $this->assertSame(C::CONFIRM, $service->inferredStep($lead->fresh(), LeadProgress::query()->where('lead_id', $lead->id)->first()));
    }

    public function test_pay_on_site_settles_the_confirmation_amount(): void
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
            'price_agreed' => 1,
            'no_quote' => 0,
            'advance_status' => 'pay_on_site',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $service = app(LeadProgressService::class);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();
        $questions = $service->bookingQuestions($lead->fresh());

        $this->assertTrue($service->confirmationSettled($progress));
        $this->assertNotContains('confirmation_amount', array_column($questions['missing'], 'key'));
        $this->assertTrue($questions['ready']);
    }

    public function test_ready_to_pay_now_still_needs_payment_before_booking(): void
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
            'price_agreed' => 1,
            'no_quote' => 0,
            'advance_status' => 'pay_now',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $questions = app(LeadProgressService::class)->bookingQuestions($lead->fresh());

        $this->assertFalse($questions['ready']);
        $this->assertContains('confirmation_amount', array_column($questions['missing'], 'key'));
    }

    public function test_foreign_lead_requires_an_indian_mobile_before_booking(): void
    {
        $lead = $this->customerLead([
            'zone_id' => 'zone-1',
            'area_id' => '11',
            'service_category' => 'cat-1',
            'service_subcategory' => 'sub-1',
            'estimated_service_at' => '2026-12-31 10:00:00',
            'service_description' => 'Kitchen sink is blocked',
        ]);
        $lead->update(['phone_number' => '971585788217']);

        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'urgency' => 'today',
            'discussion_mode' => 'direct_call',
            'quoted_price' => 1500,
            'price_agreed' => 1,
            'no_quote' => 0,
            'advance_status' => 'paid',
        ]);
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);

        $service = app(LeadProgressService::class);
        $questions = $service->bookingQuestions($lead->fresh());

        $this->assertFalse($questions['ready']);
        $this->assertContains('indian_phone', array_column($questions['missing'], 'key'));
        $this->assertSame(
            'This lead uses a foreign number. Enter an Indian mobile number to create the booking.',
            $service->bookingQuestionsMessage($questions)
        );

        $service->applyBookedDetails($lead->fresh(), ['indian_booking_phone' => '9876543210']);
        $questions = $service->bookingQuestions($lead->fresh());

        $this->assertTrue($questions['ready']);
        $this->assertSame('9876543210', $questions['values']['indian_booking_phone']);
        $this->assertSame('971585788217', $lead->fresh()->phone_number);
    }

    public function test_indian_lead_does_not_ask_for_another_mobile(): void
    {
        $lead = $this->customerLead();
        $keys = array_column(app(LeadProgressService::class)->bookingQuestions($lead)['items'], 'key');

        $this->assertNotContains('indian_phone', $keys);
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
            $table->string('quoted_by', 32)->nullable();
            $table->decimal('customer_budget', 12, 2)->nullable();
            $table->boolean('budget_unknown')->default(false);
            $table->boolean('price_agreed')->default(false);
            $table->string('advance_status', 24)->default('not_asked');
            $table->boolean('no_quote')->default(false);
            $table->boolean('quote_not_needed')->default(false);
            $table->boolean('quote_after_visit')->default(false);
            $table->string('customer_price_note', 500)->nullable();
            $table->string('price_component', 24)->nullable();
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
