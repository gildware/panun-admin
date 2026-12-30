<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadProviderAttempt;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\LeadProgressService;
use Tests\TestCase;

class LeadProgressProviderCallAttemptTest extends TestCase
{
    public function test_provider_followup_is_added_to_tried_providers(): void
    {
        $this->ensureTables();
        $lead = $this->customerLead();

        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'followup_at' => now(),
            'called_party_type' => LeadFollowup::CALLED_PARTY_PROVIDER,
            'called_provider_id' => 'prov-1',
            'called_name' => 'Mushtaq Wani',
            'call_status' => CallWrapupService::CALL_STATUS_NO_ANSWER,
        ]);

        app(LeadProgressService::class)->onFollowup($followup);

        $attempt = LeadProviderAttempt::query()->where('lead_id', $lead->id)->first();
        $this->assertNotNull($attempt);
        $this->assertSame('prov-1', $attempt->provider_id);
        $this->assertSame('Mushtaq Wani', $attempt->provider_name);
        $this->assertSame(CallWrapupService::CALL_STATUS_NO_ANSWER, $attempt->call_status);
        $this->assertSame('', $attempt->response);
        $this->assertSame('Logged from provider call', $attempt->note);
    }

    public function test_customer_followup_does_not_create_a_provider_attempt(): void
    {
        $this->ensureTables();
        $lead = $this->customerLead();

        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'followup_at' => now(),
            'called_party_type' => LeadFollowup::CALLED_PARTY_CUSTOMER,
            'called_name' => 'Adnan Bhat',
            'call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
        ]);

        app(LeadProgressService::class)->onFollowup($followup);

        $this->assertSame(0, LeadProviderAttempt::query()->where('lead_id', $lead->id)->count());
    }

    public function test_linking_and_finishing_a_provider_call_adds_and_updates_the_tried_provider(): void
    {
        $this->ensureTables();
        $lead = $this->customerLead();

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '9419000999',
            'lead_id' => $lead->id,
            'provider_id' => 'prov-2',
            'called_party_type' => LeadFollowup::CALLED_PARTY_PROVIDER,
            'outcome' => 'answered',
            'direction' => 'OUTBOUND',
        ]);
        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'followup_at' => now(),
            'called_party_type' => LeadFollowup::CALLED_PARTY_PROVIDER,
            'called_provider_id' => 'prov-2',
            'called_name' => 'Saima Works',
        ]);
        $call->lead_followup_id = $followup->id;
        $call->save();

        $progress = app(LeadProgressService::class);
        $progress->recordTriedProviderFromCall($call->fresh());

        $attempt = LeadProviderAttempt::query()->where('lead_id', $lead->id)->first();
        $this->assertNotNull($attempt);
        $this->assertSame('Saima Works', $attempt->provider_name);
        $this->assertSame(CallWrapupService::CALL_STATUS_CONNECTED, $attempt->call_status);
        $this->assertSame('', $attempt->response);

        $call->wrapup_call_status = CallWrapupService::CALL_STATUS_BUSY;
        $call->save();
        $progress->recordTriedProviderFromCall($call->fresh());

        $this->assertSame(1, LeadProviderAttempt::query()->where('lead_id', $lead->id)->count());
        $this->assertSame(CallWrapupService::CALL_STATUS_BUSY, $attempt->fresh()->call_status);
        $this->assertSame('', $attempt->fresh()->response);
        $this->assertSame(CallWrapupService::CALL_STATUS_BUSY, $followup->fresh()->call_status);
    }

    public function test_staff_response_is_kept_when_the_lead_is_opened_again(): void
    {
        $this->ensureTables();
        $lead = $this->customerLead();

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '9419000888',
            'lead_id' => $lead->id,
            'provider_id' => 'prov-4',
            'called_party_type' => LeadFollowup::CALLED_PARTY_PROVIDER,
            'outcome' => 'answered',
            'direction' => 'OUTBOUND',
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
        ]);
        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'followup_at' => now(),
            'called_party_type' => LeadFollowup::CALLED_PARTY_PROVIDER,
            'called_provider_id' => 'prov-4',
            'called_name' => 'Staff Edit Works',
            'call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
        ]);
        $call->lead_followup_id = $followup->id;
        $call->save();

        $progress = app(LeadProgressService::class);
        $progress->recordTriedProviderFromCall($call->fresh());

        $attempt = LeadProviderAttempt::query()->where('lead_id', $lead->id)->first();
        $this->assertSame(CallWrapupService::CALL_STATUS_CONNECTED, $attempt->call_status);
        $this->assertSame('', $attempt->response);

        $attempt->update([
            'response' => 'available',
            'note' => 'Ready tomorrow',
            'staff_locked' => true,
        ]);
        $progress->syncTriedProvidersFromCalls($lead->fresh());

        $this->assertSame('available', $attempt->fresh()->response);
        $this->assertSame(CallWrapupService::CALL_STATUS_CONNECTED, $attempt->fresh()->call_status);
    }

    public function test_conference_customer_call_adds_the_joined_provider_as_tried(): void
    {
        $this->ensureTables();
        $lead = $this->customerLead();

        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'followup_at' => now(),
            'called_party_type' => LeadFollowup::CALLED_PARTY_CUSTOMER,
            'called_name' => 'Adnan Bhat',
            'call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'call_format' => 'conference',
            'conference_participants' => [
                ['type' => 'customer', 'id' => (string) $lead->id, 'name' => 'Adnan Bhat', 'phone' => '9000200001'],
                ['type' => 'provider', 'id' => 'prov-conf-1', 'name' => 'Joined Provider', 'phone' => '9419000111'],
            ],
        ]);

        app(LeadProgressService::class)->onFollowup($followup);

        $attempt = LeadProviderAttempt::query()->where('lead_id', $lead->id)->first();
        $this->assertNotNull($attempt);
        $this->assertSame('prov-conf-1', $attempt->provider_id);
        $this->assertSame('Joined Provider', $attempt->provider_name);
        $this->assertSame('Joined conference call', $attempt->note);

        $this->assertSame(1, LeadProviderAttempt::query()->where('lead_id', $lead->id)->count());
        app(LeadProgressService::class)->syncTriedProvidersFromCalls($lead->fresh());
        $this->assertSame(1, LeadProviderAttempt::query()->where('lead_id', $lead->id)->count());
    }

    public function test_opening_the_lead_backfills_already_linked_provider_calls(): void
    {
        $this->ensureTables();
        $lead = $this->customerLead();

        \Illuminate\Support\Facades\DB::table('lead_followups')->insert([
            'lead_id' => $lead->id,
            'followup_at' => now(),
            'called_party_type' => LeadFollowup::CALLED_PARTY_PROVIDER,
            'called_provider_id' => 'prov-3',
            'called_name' => 'Backfill Provider',
            'call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(0, LeadProviderAttempt::query()->where('lead_id', $lead->id)->count());

        app(LeadProgressService::class)->panel($lead);

        $attempt = LeadProviderAttempt::query()->where('lead_id', $lead->id)->first();
        $this->assertNotNull($attempt);
        $this->assertSame('Backfill Provider', $attempt->provider_name);
        $this->assertSame(CallWrapupService::CALL_STATUS_CONNECTED, $attempt->call_status);
        $this->assertSame('', $attempt->response);
    }

    private function customerLead(): Lead
    {
        return Lead::query()->create([
            'name' => 'Adnan Bhat',
            'phone_number' => '9000200001',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'hunting_status' => 'off',
        ]);
    }

    private function ensureTables(): void
    {
        foreach ([
            'lead_ai_reviews',
            'lead_comments',
            'lead_contact_proofs',
            'lead_provider_attempts',
            'lead_step_events',
            'lead_progress',
            'lead_followups',
            'superfone_calls',
            'lead_type_histories',
            'customer_lead_statuses',
            'provider_lead_statuses',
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
            $table->string('handled_by', 64)->nullable();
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

        Schema::create('lead_progress', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->unique();
            $table->string('step', 32)->default('new');
            $table->timestamp('step_started_at')->nullable();
            $table->string('next_action', 32)->nullable();
            $table->string('waiting_on', 16)->nullable();
            $table->string('urgency', 16)->nullable();
            $table->string('discussion_mode', 24)->nullable();
            $table->string('discussion_provider_id', 64)->nullable();
            $table->string('discussion_provider_name')->nullable();
            $table->decimal('quoted_price', 12, 2)->nullable();
            $table->boolean('price_agreed')->default(false);
            $table->string('outcome', 24)->nullable();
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
            $table->string('call_status', 32)->nullable();
            $table->decimal('quote', 12, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('staff_locked')->default(false);
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->timestamp('followup_at')->nullable();
            $table->timestamp('due_followup_at')->nullable();
            $table->text('remarks')->nullable();
            $table->string('contact_channel', 24)->nullable();
            $table->string('call_format', 24)->nullable();
            $table->string('call_medium', 24)->nullable();
            $table->string('call_status', 32)->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->string('called_name')->nullable();
            $table->string('called_number')->nullable();
            $table->string('called_provider_id', 64)->nullable();
            $table->json('conference_participants')->nullable();
            $table->string('followup_status', 24)->nullable();
            $table->string('urgency', 16)->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('lead_ai_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->unique();
            $table->timestamps();
        });

        Schema::create('lead_contact_proofs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->timestamps();
        });

        Schema::create('lead_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->text('body')->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('customer_phone')->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->string('wrapup_call_status', 32)->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
