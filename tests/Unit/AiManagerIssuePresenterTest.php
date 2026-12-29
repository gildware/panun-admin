<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AiManager\AiManagerIssuePresenter;
use Tests\TestCase;

class AiManagerIssuePresenterTest extends TestCase
{
    public function test_whatsapp_waiting_issue_includes_customer_phone_and_last_message(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_users');
        Schema::create('whatsapp_users', function (Blueprint $table) {
            $table->id();
            $table->string('phone');
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->timestamp('human_support_requested_at')->nullable();
        });
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('phone');
            $table->text('message_text')->nullable();
            $table->string('direction');
            $table->timestamp('admin_seen_at')->nullable();
            $table->timestamps();
        });

        DB::table('whatsapp_users')->insert([
            'id' => 10,
            'phone' => '919000200007',
            'name' => 'Owais Shah',
            'type' => 'CUSTOMER',
            'human_support_requested_at' => '2026-12-28 20:24:27',
        ]);
        DB::table('whatsapp_messages')->insert([
            'phone' => '919000200007',
            'message_text' => 'Can I talk to someone from your team?',
            'direction' => 'IN',
            'admin_seen_at' => '2026-12-28 20:24:27',
            'created_at' => '2026-12-28 20:24:27',
            'updated_at' => '2026-12-28 20:24:27',
        ]);

        $finding = new AiManagerFinding;
        $finding->id = 'finding-wa-10';
        $finding->rule_key = 'whatsapp.human_waiting';
        $finding->entity_type = 'whatsapp_user';
        $finding->entity_id = '10';
        $finding->title = 'WhatsApp customer is waiting for a person';
        $finding->problem = 'A WhatsApp customer asked for a person more than 15 minutes ago and has not been answered.';
        $finding->fix_steps = ['Open the WhatsApp chat.'];
        $finding->visit_url = '/admin/social-inbox/whatsapp/conversations';
        $finding->visit_label = 'Visit WhatsApp';

        $detail = app(AiManagerIssuePresenter::class)->present($finding);

        $this->assertSame('Owais Shah', $detail['who']);
        $this->assertSame('919000200007', $detail['phone']);
        $this->assertStringContainsString('Owais Shah', $detail['what']);
        $this->assertStringContainsString('919000200007', $detail['what']);
        $this->assertStringContainsString('asked to speak with a person', $detail['what']);
        $this->assertSame('Asked to speak with a person at 28 Dec 2026, 8:24 PM and has not received a reply.', $detail['summary']);
        $this->assertSame('Can I talk to someone from your team?', $detail['quote']);
        $this->assertSame('Open chat', $detail['open_label']);
        $this->assertStringContainsString('ai_issue=finding-wa-10', $detail['open_url']);
        $this->assertNotEmpty($detail['why']);
        $this->assertTrue(collect($detail['facts'])->contains(fn (array $fact) => $fact['label'] === 'Asked for a person'));
    }

    public function test_lead_issue_includes_phone_and_plain_missing_fields(): void
    {
        Schema::dropIfExists('leads');
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('date_time_of_lead_received')->nullable();
            $table->timestamp('next_followup_at')->nullable();
            $table->string('next_followup_reason')->nullable();
            $table->softDeletes();
        });

        DB::table('leads')->insert([
            'id' => 58,
            'name' => 'Sana Mir',
            'phone_number' => '9000200002',
            'lead_type' => 'customer',
            'remarks' => 'Needs a plumber',
            'date_time_of_lead_received' => '2026-12-27 10:00:00',
            'next_followup_at' => '2026-12-29 10:00:00',
        ]);

        $finding = new AiManagerFinding;
        $finding->id = 'finding-lead-58';
        $finding->rule_key = 'lead.customer_missing_fields';
        $finding->entity_type = 'lead';
        $finding->entity_id = '58';
        $finding->title = 'Customer lead is missing details';
        $finding->problem = 'Sana Mir (#58): Missing: zone, area, service category.';
        $finding->fix_steps = ['Open the lead.', 'Fill the missing fields.', 'Save the lead.'];
        $finding->visit_url = '/admin/lead/58';

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator([$finding], 1, 25);
        $fromPage = app(AiManagerIssuePresenter::class)->forFindings($paginator);
        $this->assertArrayHasKey('finding-lead-58', $fromPage);

        $detail = app(AiManagerIssuePresenter::class)->present($finding);

        $this->assertSame('Sana Mir', $detail['who']);
        $this->assertSame('9000200002', $detail['phone']);
        $this->assertStringContainsString('Sana Mir (9000200002)', $detail['what']);
        $this->assertStringContainsString('Zone', $detail['what']);
        $this->assertSame('Missing details: Zone, Area, Service category.', $detail['summary']);
        $this->assertStringNotContainsString('Sana Mir', $detail['summary']);
        $this->assertTrue(collect($detail['facts'])->contains(fn (array $fact) => $fact['label'] === 'Missing details' && str_contains($fact['value'], 'Zone')));
        $this->assertSame('Open lead', $detail['open_label']);
        $this->assertStringContainsString('ai_issue=finding-lead-58', $detail['open_url']);
    }

    public function test_for_findings_reads_paginator_items(): void
    {
        $finding = new AiManagerFinding;
        $finding->id = 'finding-page-1';
        $finding->rule_key = 'lead.no_followup';
        $finding->entity_type = 'lead';
        $finding->entity_id = '18';
        $finding->title = 'Open lead has no follow-up date';
        $finding->problem = 'This open lead has no next follow-up date.';
        $finding->fix_steps = ['Open the lead.'];
        $finding->visit_url = '/admin/lead/18';

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator([$finding], 1, 25);

        $details = app(AiManagerIssuePresenter::class)->forFindings($paginator);

        $this->assertArrayHasKey('finding-page-1', $details);
        $this->assertNotEmpty($details['finding-page-1']['open_url']);
        $this->assertNotEmpty($details['finding-page-1']['open_label']);
    }
}
