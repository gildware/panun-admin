<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Entities\LeadProviderAttempt;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadProgressController;
use Modules\LeadManagement\Services\LeadProgressService;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;
use Tests\TestCase;

class LeadProgressQuoteAfterVisitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureTables();
    }

    public function test_site_visit_quote_can_wait_until_the_provider_checks_the_site(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::DISCUSSION,
            'discussion_mode' => 'site_visit',
            'quote_after_visit' => true,
        ]);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();

        $service = app(LeadProgressService::class);

        $this->assertTrue($service->progressQuotesAfterVisit($progress));
        $this->assertSame(C::NEGOTIATION, $service->inferredStep($lead, $progress));
        $this->assertContains('quoted price after the site visit', $service->missingFor($progress, C::CONFIRM));
        $this->assertSame('Quote after the site visit', $service->nextStepText($lead, $progress->fill(['step' => C::NEGOTIATION])));
    }

    public function test_call_quote_is_still_required_when_the_price_is_not_waiting_on_a_visit(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::DISCUSSION,
            'discussion_mode' => 'direct_call',
            'quote_after_visit' => false,
        ]);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();

        $service = app(LeadProgressService::class);

        $this->assertFalse($service->progressQuotesAfterVisit($progress));
        $this->assertSame(C::NEGOTIATION, $service->inferredStep($lead, $progress));
        $this->assertContains('quoted price', $service->missingFor($progress, C::CONFIRM));
    }

    public function test_waiting_for_a_site_visit_does_not_require_a_quoted_price(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::NEGOTIATION,
            'discussion_mode' => 'site_visit',
            'quoted_price' => null,
            'quote_after_visit' => true,
        ]);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();
        $missing = app(LeadProgressService::class)->missingFor($progress, C::CONFIRM);

        $this->assertContains('quoted price after the site visit', $missing);
        $this->assertNotContains('quoted price', $missing);
        $this->assertNotContains('who quoted the price', $missing);
        $this->assertNotContains('customer budget', $missing);
    }

    public function test_confirm_needs_customer_agreement_after_a_price_is_entered(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::NEGOTIATION,
            'discussion_mode' => 'direct_call',
            'quoted_price' => 1800,
            'quoted_by' => null,
            'price_agreed' => false,
            'quote_after_visit' => false,
        ]);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();
        $missing = app(LeadProgressService::class)->missingFor($progress, C::CONFIRM);

        $this->assertContains('customer agreement on the price', $missing);
        $this->assertNotContains('who quoted the price', $missing);
        $this->assertNotContains('customer budget', $missing);
    }

    public function test_agreed_price_can_confirm_without_budget_or_who_quoted(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::NEGOTIATION,
            'discussion_mode' => 'direct_call',
            'quoted_price' => 1800,
            'quoted_by' => null,
            'price_agreed' => true,
            'quote_after_visit' => false,
        ]);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();

        $missing = app(LeadProgressService::class)->missingFor($progress, C::CONFIRM);
        $this->assertNotContains('quoted price', $missing);
        $this->assertNotContains('customer agreement on the price', $missing);
        $this->assertNotContains('who quoted the price', $missing);
        $this->assertNotContains('customer budget', $missing);
        $this->assertSame('provider_call', app(LeadProgressService::class)->inferredQuotedBy('direct_call'));
        $this->assertSame('provider_visit', app(LeadProgressService::class)->inferredQuotedBy('site_visit'));
    }

    public function test_saving_the_visit_quote_clears_the_waiting_flag(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::NEGOTIATION,
            'discussion_mode' => 'site_visit',
            'quote_after_visit' => true,
        ]);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();

        app(LeadProgressService::class)->applyBookedDetails($lead, [
            'progress_quoted_price' => 1800,
            'progress_price_quoted' => 1,
        ]);

        $progress->refresh();
        $this->assertSame(1800.0, (float) $progress->quoted_price);
        $this->assertFalse((bool) $progress->quote_after_visit);
        $this->assertFalse(app(LeadProgressService::class)->progressQuotesAfterVisit($progress));
    }

    public function test_not_yet_quoted_can_be_saved_after_the_choice_is_selected(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::NEGOTIATION,
            'discussion_mode' => 'direct_call',
            'quoted_price' => null,
            'price_agreed' => false,
            'quote_after_visit' => false,
            'no_quote' => false,
        ]);

        $request = Request::create('/admin/lead/'.$lead->id.'/progress/details', 'POST', [
            'quote_after_visit' => '0',
            'price_agreed' => '0',
            'price_quoted_choice' => 'wait',
        ]);
        $request->headers->set('Accept', 'application/json');

        $response = app(LeadProgressController::class)->details($request, $lead);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue((bool) $progress->no_quote);
        $this->assertFalse((bool) $progress->quote_after_visit);
        $this->assertNull($progress->quoted_price);
        $this->assertTrue(app(LeadProgressService::class)->progressQuoteWaiting($progress));
    }

    public function test_not_yet_quoted_clears_a_previously_saved_quote(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::NEGOTIATION,
            'discussion_mode' => 'not_needed',
            'quoted_price' => 1800,
            'quoted_by' => 'staff',
            'price_agreed' => false,
            'customer_price_note' => 'Too expensive, I can pay 1000',
            'quote_after_visit' => false,
            'no_quote' => false,
        ]);

        $request = Request::create('/admin/lead/'.$lead->id.'/progress/details', 'POST', [
            'quote_after_visit' => '0',
            'price_agreed' => '0',
            'price_quoted_choice' => 'wait',
        ]);
        $request->headers->set('Accept', 'application/json');

        $response = app(LeadProgressController::class)->details($request, $lead);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue((bool) $progress->no_quote);
        $this->assertNull($progress->quoted_price);
        $this->assertNull($progress->quoted_by);
        $this->assertNull($progress->customer_price_note);
        $this->assertFalse((bool) $progress->price_agreed);
        $this->assertTrue(app(LeadProgressService::class)->progressQuoteWaiting($progress));
        $this->assertContains('quoted price', app(LeadProgressService::class)->missingFor($progress, C::CONFIRM));
    }

    public function test_no_quote_needed_can_move_to_confirm_without_a_price(): void
    {
        $lead = $this->customerLead();
        LeadProviderAttempt::query()->create([
            'lead_id' => $lead->id,
            'provider_name' => 'Available plumber',
            'response' => 'available',
        ]);
        LeadProgress::query()->where('lead_id', $lead->id)->update([
            'step' => C::NEGOTIATION,
            'discussion_mode' => 'not_needed',
            'quoted_price' => 1800,
            'quoted_by' => 'staff',
            'price_agreed' => false,
            'customer_price_note' => 'Too expensive, I can pay 1000',
            'quote_after_visit' => false,
            'no_quote' => false,
            'quote_not_needed' => false,
        ]);

        $request = Request::create('/admin/lead/'.$lead->id.'/progress/details', 'POST', [
            'quote_after_visit' => '0',
            'price_agreed' => '0',
            'price_quoted_choice' => 'none',
        ]);
        $request->headers->set('Accept', 'application/json');

        $response = app(LeadProgressController::class)->details($request, $lead);
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();
        $service = app(LeadProgressService::class);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue((bool) $progress->quote_not_needed);
        $this->assertFalse((bool) $progress->no_quote);
        $this->assertNull($progress->quoted_price);
        $this->assertFalse($service->progressQuoteWaiting($progress));
        $this->assertTrue($service->progressQuoteNotNeeded($progress));
        $missing = $service->missingFor($progress, C::CONFIRM);
        $this->assertNotContains('quoted price', $missing);
        $this->assertNotContains('customer agreement on the price', $missing);
        $this->assertSame(C::CONFIRM, $service->inferredStep($lead->fresh(), $progress));
    }

    private function customerLead(): Lead
    {
        return Lead::query()->create([
            'name' => 'Visit quote customer',
            'phone_number' => '9000300099',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => 'off',
            'date_time_of_lead_received' => now(),
        ]);
    }

    private function ensureTables(): void
    {
        foreach ([
            'lead_change_logs',
            'lead_contact_proofs',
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
            $table->string('next_followup_reason')->nullable();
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
            $table->boolean('no_quote')->default(false);
            $table->boolean('quote_not_needed')->default(false);
            $table->string('customer_price_note', 500)->nullable();
            $table->boolean('quote_after_visit')->default(false);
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

        Schema::create('lead_change_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->string('changed_by', 64)->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_contact_proofs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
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
