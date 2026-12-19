<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Services\WorkflowGate;
use Modules\AdminModule\Services\WorkflowNextStepService;
use Modules\AdminModule\Support\WorkflowStepDefinitions;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Tests\TestCase;

class WorkflowLeadBookingGateTest extends TestCase
{
    private WorkflowGate $gate;

    private WorkflowNextStepService $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureWorkflowTables();
        $this->gate = app(WorkflowGate::class);
        $this->workflow = app(WorkflowNextStepService::class);
    }

    public function test_booked_status_is_blocked_when_lead_has_no_booking(): void
    {
        $lead = $this->makePendingCustomerLead();

        $gate = $this->gate->checkLeadAction($lead, WorkflowStepDefinitions::ACTION_LEAD_STATUS_BOOKED);

        $this->assertFalse($gate['allowed']);
        $this->assertContains('lead.customer.create_booking', array_column($gate['hard_pending'], 'key'));
        $this->assertNull($this->workflow->resolveLeadBooking($lead));
    }

    public function test_booked_status_passes_hard_gate_when_booking_is_linked_by_lead_id(): void
    {
        $lead = $this->makePendingCustomerLead();
        $booking = $this->makeBookingForLead($lead);

        $history = LeadTypeHistory::query()->where('lead_id', $lead->id)->latest('id')->first();
        $this->assertEmpty($history?->data['booking_id'] ?? null);

        $lead = $lead->fresh(['followups']);
        $gate = $this->gate->checkLeadAction($lead, WorkflowStepDefinitions::ACTION_LEAD_STATUS_BOOKED);

        $this->assertSame([], $gate['hard_pending']);
        $this->assertSame('lead.customer.booked', $this->workflow->forLead($lead)['scenario'] ?? null);
        $this->assertSame((string) $booking->id, $this->workflow->resolveLeadBooking($lead)['id'] ?? null);
    }

    public function test_history_booking_id_still_counts_when_booking_row_exists(): void
    {
        $lead = $this->makePendingCustomerLead();
        $booking = $this->makeBookingForLead($lead, linkLeadId: false);

        $history = LeadTypeHistory::query()->where('lead_id', $lead->id)->latest('id')->first();
        $history?->update([
            'data' => [
                'customer_lead_status_id' => 1,
                'booking_status' => 'pending',
                'booking_id' => $booking->id,
            ],
        ]);

        $lead = $lead->fresh(['followups']);
        $gate = $this->gate->checkLeadAction($lead, WorkflowStepDefinitions::ACTION_LEAD_STATUS_BOOKED);

        $this->assertSame([], $gate['hard_pending']);
        $this->assertSame((string) $booking->id, $this->workflow->resolveLeadBooking($lead, $history?->fresh()->data ?? [])['id'] ?? null);
    }

    public function test_phone_match_on_another_leads_booking_does_not_unblock_booked_status(): void
    {
        $lead = $this->makePendingCustomerLead('9419417686');
        $other = $this->makePendingCustomerLead('9419417686');
        $this->makeBookingForLead($other);

        $gate = $this->gate->checkLeadAction($lead->fresh(['followups']), WorkflowStepDefinitions::ACTION_LEAD_STATUS_BOOKED);

        $this->assertFalse($gate['allowed']);
        $this->assertContains('lead.customer.create_booking', array_column($gate['hard_pending'], 'key'));
        $this->assertNull($this->workflow->resolveLeadBooking($lead));
    }

    public function test_marking_booked_can_persist_the_linked_booking_id(): void
    {
        $lead = $this->makePendingCustomerLead();
        $booking = $this->makeBookingForLead($lead);
        $data = [
            'customer_lead_status_id' => 1,
            'booking_status' => 'pending',
        ];

        $linked = $this->workflow->resolveLeadBooking($lead, $data);
        $this->assertSame((string) $booking->id, $linked['id'] ?? null);

        $data['booking_id'] = $linked['id'];
        $history = LeadTypeHistory::query()->where('lead_id', $lead->id)->latest('id')->first();
        $history?->update(['data' => $data]);

        $this->assertSame((string) $booking->id, $history?->fresh()->data['booking_id'] ?? null);
    }

    private function makePendingCustomerLead(?string $phone = null): Lead
    {
        $lead = Lead::query()->create([
            'name' => 'Workflow customer',
            'phone_number' => $phone ?? ('9'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT)),
            'lead_type' => Lead::TYPE_CUSTOMER,
            'remarks' => 'Customer called about a job',
            'date_time_of_lead_received' => now(),
        ]);

        LeadTypeHistory::query()->create([
            'lead_id' => $lead->id,
            'type' => Lead::TYPE_CUSTOMER,
            'data' => [
                'customer_lead_status_id' => 1,
                'booking_status' => 'pending',
            ],
        ]);

        return $lead->fresh(['followups']);
    }

    /**
     * @return object{id: string, readable_id: string}
     */
    private function makeBookingForLead(Lead $lead, bool $linkLeadId = true): object
    {
        $id = (string) Str::uuid();
        $readableId = 'PKWF'.strtoupper(Str::random(6));

        DB::table('bookings')->insert([
            'id' => $id,
            'readable_id' => $readableId,
            'lead_id' => $linkLeadId ? $lead->id : null,
            'booking_status' => 'completed',
            'payment_method' => 'cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (object) [
            'id' => $id,
            'readable_id' => $readableId,
        ];
    }

    private function ensureWorkflowTables(): void
    {
        Schema::dropIfExists('workflow_step_completions');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('lead_followups');
        Schema::dropIfExists('lead_type_histories');
        Schema::dropIfExists('leads');

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone_number');
            $table->string('lead_type', 64)->default('unknown');
            $table->text('remarks')->nullable();
            $table->dateTime('date_time_of_lead_received')->nullable();
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('next_followup_at')->nullable();
            $table->dateTime('non_responsive_at')->nullable();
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

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->dateTime('followup_at')->nullable();
            $table->string('followup_status', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('readable_id', 20);
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('booking_status')->default('pending');
            $table->string('payment_method')->default('cash');
            $table->uuid('provider_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('workflow_step_completions', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 32);
            $table->string('entity_id', 36);
            $table->string('step_key', 128);
            $table->boolean('is_done')->default(false);
            $table->uuid('done_by')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });
    }
}
