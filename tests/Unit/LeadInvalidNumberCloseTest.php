<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadInvalidReason;
use Modules\LeadManagement\Services\LeadProgressService;
use Tests\TestCase;

class LeadInvalidNumberCloseTest extends TestCase
{
    public function test_invalid_phone_can_close_as_invalid_without_contact_proof(): void
    {
        $this->ensureTables();
        $lead = $this->lead('0055279979');

        $errors = app(LeadProgressService::class)->closeErrors(
            $lead,
            'invalid',
            null,
            null,
            'The number 0055279979 is invalid and cannot be called.'
        );

        $this->assertSame([], $errors);
    }

    public function test_invalid_number_reason_can_close_without_contact_proof(): void
    {
        $this->ensureTables();
        $reason = LeadInvalidReason::query()->create([
            'name' => 'Invalid Number',
            'is_active' => true,
        ]);
        $lead = $this->lead('9000200001');

        $errors = app(LeadProgressService::class)->closeErrors(
            $lead,
            'invalid',
            (int) $reason->id,
            null,
            'Tried this number and it is not a working phone.'
        );

        $this->assertSame([], $errors);
    }

    public function test_valid_phone_still_needs_proof_for_other_invalid_reasons(): void
    {
        $this->ensureTables();
        $reason = LeadInvalidReason::query()->create([
            'name' => 'Wrong service',
            'is_active' => true,
        ]);
        $lead = $this->lead('9000200001');

        $errors = app(LeadProgressService::class)->closeErrors(
            $lead,
            'invalid',
            (int) $reason->id,
            null,
            'Customer asked for a service we do not provide.'
        );

        $this->assertContains(
            'No proof of customer contact. Add a recorded call, official inbox chat, AI voice call, or add an other contact.',
            $errors
        );
    }

    public function test_creating_an_invalid_lead_with_an_invalid_number_does_not_need_proof(): void
    {
        $this->ensureTables();

        $errors = app(LeadProgressService::class)->createProofErrors(
            '0055279979',
            null,
            now(),
            false,
            false,
            Lead::TYPE_INVALID
        );

        $this->assertSame([], $errors);
    }

    public function test_creating_an_unknown_lead_does_not_need_proof(): void
    {
        $this->ensureTables();

        $errors = app(LeadProgressService::class)->createProofErrors(
            '9000200001',
            null,
            now(),
            false,
            false,
            Lead::TYPE_UNKNOWN
        );

        $this->assertSame([], $errors);
    }

    private function lead(string $phone): Lead
    {
        return Lead::query()->create([
            'name' => 'Shayan',
            'phone_number' => $phone,
            'lead_type' => Lead::TYPE_UNKNOWN,
            'hunting_status' => 'off',
            'date_time_of_lead_received' => now(),
        ]);
    }

    private function ensureTables(): void
    {
        foreach ([
            'sources',
            'lead_invalid_reasons',
            'lead_contact_proofs',
            'lead_provider_attempts',
            'lead_followups',
            'superfone_calls',
            'lead_progress',
            'leads',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('lead_type', 64)->default('unknown');
            $table->string('hunting_status', 32)->default('off');
            $table->timestamp('date_time_of_lead_received')->nullable();
            $table->string('initial_call_recording_path')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('lead_progress', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->unique();
            $table->string('step', 32)->default('new');
            $table->timestamp('step_started_at')->nullable();
            $table->string('outcome', 24)->nullable();
            $table->timestamps();
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->timestamp('followup_at')->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->string('called_provider_id', 64)->nullable();
            $table->string('called_number')->nullable();
            $table->string('called_name')->nullable();
            $table->string('call_status', 32)->nullable();
            $table->string('call_direction', 16)->nullable();
            $table->json('conference_participants')->nullable();
            $table->string('followup_status', 24)->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('customer_phone')->nullable();
            $table->string('customer_phone_digits', 32)->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('wrapup_call_status', 32)->nullable();
            $table->softDeletes();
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
            $table->timestamps();
        });

        Schema::create('lead_invalid_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }
}
