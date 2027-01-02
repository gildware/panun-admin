<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\ManualCallLogWrapupService;
use Modules\LeadManagement\Support\LeadProgressCatalog;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class SuperfoneCustomerConferenceTest extends TestCase
{
    public function test_customer_wrapup_saves_conference_provider_and_picker_lists_the_call(): void
    {
        $this->ensureTables();
        [$actor, $lead, $followup, $call, $provider] = $this->customerCallFixture();

        $wrapped = app(CallWrapupService::class)->complete($call, $actor, $this->wrapInput([
            'remarks' => 'Customer spoke with the provider on this same call.',
            'call_format' => ManualCallLogWrapupService::FORMAT_CONFERENCE,
            'conference_participants_json' => json_encode([
                ['type' => 'customer', 'id' => (string) $lead->id, 'name' => $lead->name, 'phone' => $lead->phone_number],
                ['type' => 'provider', 'id' => $provider->id],
            ]),
        ]));

        $saved = $followup->fresh();
        $this->assertNotNull($wrapped->wrapup_completed_at);
        $this->assertTrue($saved->isConferenceCall());
        $this->assertSame((string) $provider->id, collect($saved->conferenceParticipantList())->firstWhere('type', 'provider')['id'] ?? null);
        $this->assertNull($wrapped->provider_id);
        $this->assertSame(LeadFollowup::CALLED_PARTY_CUSTOMER, $wrapped->called_party_type);

        $html = $this->pickerHtml($saved, $wrapped, $provider->id);
        $this->assertStringContainsString('followup:'.$saved->id, $html);
        $this->assertStringContainsString('Conference', $html);
        $this->assertStringContainsString((string) $provider->id, $html);
    }

    public function test_conference_wrapup_requires_the_joined_provider(): void
    {
        $this->ensureTables();
        [$actor, $lead, $followup, $call] = $this->customerCallFixture();

        try {
            app(CallWrapupService::class)->complete($call, $actor, $this->wrapInput([
                'remarks' => 'Customer spoke with the provider on this same call.',
                'call_format' => ManualCallLogWrapupService::FORMAT_CONFERENCE,
                'conference_participants_json' => json_encode([
                    ['type' => 'customer', 'id' => (string) $lead->id, 'name' => $lead->name, 'phone' => $lead->phone_number],
                ]),
            ]));
            $this->fail('Expected conference wrap-up without a provider to be rejected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $this->assertNull($call->fresh()->wrapup_completed_at);
        $this->assertFalse($followup->fresh()->isConferenceCall());
    }

    public function test_customer_only_call_stays_out_of_the_provider_picker(): void
    {
        $this->ensureTables();
        [$actor, , $followup, $call, $provider] = $this->customerCallFixture();

        app(CallWrapupService::class)->complete($call, $actor, $this->wrapInput([
            'remarks' => 'Customer asked for a callback tomorrow morning.',
            'call_format' => ManualCallLogWrapupService::FORMAT_SINGLE,
        ]));

        $saved = $followup->fresh();
        $this->assertFalse($saved->isConferenceCall());

        $html = $this->pickerHtml($saved, $call->fresh(), $provider->id);
        $this->assertStringNotContainsString('followup:'.$saved->id, $html);
    }

    public function test_already_wrapped_customer_call_can_be_marked_as_conference(): void
    {
        $this->ensureTables();
        [$actor, $lead, $followup, $call, $provider] = $this->customerCallFixture();

        app(CallWrapupService::class)->complete($call, $actor, $this->wrapInput([
            'remarks' => 'Customer spoke with the provider on this same call.',
        ]));

        app(CallWrapupService::class)->saveCustomerConference($call->fresh(), [
            'call_format' => ManualCallLogWrapupService::FORMAT_CONFERENCE,
            'conference_participants_json' => json_encode([
                ['type' => 'provider', 'id' => $provider->id],
            ]),
        ]);

        $saved = $followup->fresh();
        $this->assertTrue($saved->isConferenceCall());
        $this->assertStringContainsString('followup:'.$saved->id, $this->pickerHtml($saved, $call->fresh(), $provider->id));
    }

    public function test_finished_wrapup_can_be_edited_with_corrected_remarks_and_conference(): void
    {
        $this->ensureTables();
        [$actor, $lead, $followup, $call, $provider] = $this->customerCallFixture();

        app(CallWrapupService::class)->complete($call, $actor, $this->wrapInput([
            'remarks' => 'Customer asked for a callback tomorrow morning.',
            'call_format' => ManualCallLogWrapupService::FORMAT_SINGLE,
        ]));

        $edited = app(CallWrapupService::class)->complete($call->fresh(), $actor, $this->wrapInput([
            'remarks' => 'Customer and Valley Plumbing Works spoke together on this call.',
            'call_format' => ManualCallLogWrapupService::FORMAT_CONFERENCE,
            'conference_participants_json' => json_encode([
                ['type' => 'customer', 'id' => (string) $lead->id, 'name' => $lead->name, 'phone' => $lead->phone_number],
                ['type' => 'provider', 'id' => $provider->id],
            ]),
        ]));

        $saved = $followup->fresh();
        $this->assertNotNull($edited->wrapup_completed_at);
        $this->assertSame('Customer and Valley Plumbing Works spoke together on this call.', $edited->wrapup_remarks);
        $this->assertStringContainsString('Valley Plumbing Works spoke together', (string) $saved->remarks);
        $this->assertStringNotContainsString('callback tomorrow morning', (string) $saved->remarks);
        $this->assertTrue($saved->isConferenceCall());
        $this->assertSame(
            \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_WRAPUP_EDITED,
            \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::query()->orderByDesc('id')->value('action')
        );
    }

    public function test_conference_is_not_saved_unless_linked_to_a_customer_lead(): void
    {
        $this->ensureTables();
        [$actor, $lead, $followup, $call, $provider] = $this->customerCallFixture();
        $lead->lead_type = Lead::TYPE_UNKNOWN;
        $lead->save();

        $wrapup = app(CallWrapupService::class);
        $this->assertFalse($wrapup->isCustomerLeadCall($call->fresh()));

        $wrapup->saveCustomerConference($call->fresh(), [
            'call_format' => ManualCallLogWrapupService::FORMAT_CONFERENCE,
            'conference_participants_json' => json_encode([
                ['type' => 'customer', 'id' => (string) $lead->id, 'name' => $lead->name, 'phone' => $lead->phone_number],
                ['type' => 'provider', 'id' => $provider->id],
            ]),
        ]);

        $this->assertFalse($followup->fresh()->isConferenceCall());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function wrapInput(array $extra): array
    {
        return array_merge([
            'wrapup_call_status' => CallWrapupService::CALL_STATUS_CONNECTED,
            'no_new_followup' => '1',
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Already messaged on WhatsApp',
        ], $extra);
    }

    /**
     * @return array{0: User, 1: Lead, 2: LeadFollowup, 3: SuperfoneCall, 4: Provider}
     */
    private function customerCallFixture(): array
    {
        $actor = new User;
        $actor->id = 'emp-conf-1';
        $actor->first_name = 'Mariya';
        $actor->last_name = 'Khan';
        $actor->user_type = 'admin-employee';

        $lead = Lead::query()->create([
            'name' => 'Shahid',
            'phone_number' => '6005408922',
            'lead_type' => Lead::TYPE_CUSTOMER,
            'handled_by' => 'emp-conf-1',
            'next_followup_at' => now()->addDay(),
            'next_followup_reason' => 'Confirm booking details',
        ]);

        $provider = new Provider;
        $provider->forceFill([
            'id' => '21aa8c94-d0a0-429d-b6a9-159583237551',
            'company_name' => 'aijaz ahmad wani',
            'company_phone' => '+917006196602',
            'contact_person_name' => 'aijaz ahmad wani',
            'contact_person_phone' => '+917006196602',
        ])->save();

        $followup = LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'remarks' => "Superfone outbound call\nAnswered · 4:09\nAgent: Mariya",
            'contact_channel' => LeadFollowup::CHANNEL_CALL,
            'called_party_type' => LeadFollowup::CALLED_PARTY_CUSTOMER,
            'called_name' => $lead->name,
            'called_number' => $lead->phone_number,
        ]);

        $call = SuperfoneCall::query()->create([
            'customer_phone' => '+916005408922',
            'customer_phone_digits' => '6005408922',
            'direction' => 'OUTBOUND',
            'disposition' => 'ANSWER',
            'outcome' => 'answered',
            'duration_seconds' => 249,
            'started_at' => now()->subMinutes(8),
            'ended_at' => now()->subMinutes(4),
            'employee_user_id' => 'emp-conf-1',
            'lead_id' => $lead->id,
            'lead_followup_id' => $followup->id,
            'called_party_type' => LeadFollowup::CALLED_PARTY_CUSTOMER,
            'wrapup_required_at' => now()->subMinutes(4),
        ]);

        return [$actor, $lead, $followup, $call, $provider];
    }

    private function pickerHtml(LeadFollowup $followup, SuperfoneCall $call, string $providerId): string
    {
        return view('leadmanagement::admin.leads.progress._call-log-options', [
            'C' => LeadProgressCatalog::class,
            'providerId' => (string) $providerId,
            'providerName' => 'aijaz ahmad wani',
            'callLogs' => collect([[
                'called_party_type' => $followup->called_party_type,
                'called_name' => $followup->called_name,
                'called_at' => $call->started_at,
                'provider_id' => $followup->called_provider_id,
                'provider_ids' => $followup->isConferenceCall()
                    ? collect($followup->conferenceParticipantList())->where('type', 'provider')->pluck('id')->filter()->values()->all()
                    : [],
                'followup' => $followup,
                'superfone' => $call,
            ]]),
        ])->render();
    }

    private function ensureTables(): void
    {
        foreach ([
            'superfone_call_change_logs',
            'superfone_calls',
            'lead_followups',
            'lead_type_histories',
            'leads',
            'providers',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number', 32)->nullable();
            $table->string('lead_type', 32)->default('customer');
            $table->string('handled_by', 64)->nullable();
            $table->dateTime('next_followup_at')->nullable();
            $table->string('next_followup_reason')->nullable();
            $table->dateTime('non_responsive_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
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
            $table->string('urgency')->nullable();
            $table->text('remarks')->nullable();
            $table->string('contact_channel', 32)->nullable();
            $table->string('call_format', 24)->nullable();
            $table->string('call_status', 32)->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->string('called_name')->nullable();
            $table->string('called_number')->nullable();
            $table->string('called_provider_id', 64)->nullable();
            $table->json('conference_participants')->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->string('customer_phone', 32)->nullable();
            $table->string('customer_phone_digits', 20)->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('disposition', 32)->nullable();
            $table->string('outcome', 24)->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('lead_followup_id')->nullable();
            $table->string('booking_id', 64)->nullable();
            $table->unsignedBigInteger('booking_followup_id')->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->string('customer_user_id', 64)->nullable();
            $table->string('called_party_type', 24)->nullable();
            $table->boolean('manual_unmatched')->default(false);
            $table->dateTime('wrapup_required_at')->nullable();
            $table->dateTime('wrapup_completed_at')->nullable();
            $table->string('wrapup_completed_by', 64)->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('wrapup_call_status', 32)->nullable();
            $table->string('wrapup_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_status', 24)->nullable();
            $table->dateTime('wrapup_whatsapp_sent_at')->nullable();
            $table->string('wrapup_whatsapp_message_id', 128)->nullable();
            $table->text('wrapup_whatsapp_body')->nullable();
            $table->string('wrapup_whatsapp_skip_reason', 500)->nullable();
            $table->string('wrapup_whatsapp_error', 500)->nullable();
            $table->text('summary_text')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('superfone_call_change_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('superfone_call_id');
            $table->string('action', 64);
            $table->string('summary', 500);
            $table->json('details')->nullable();
            $table->string('changed_by', 64)->nullable();
            $table->timestamps();
        });
    }
}
