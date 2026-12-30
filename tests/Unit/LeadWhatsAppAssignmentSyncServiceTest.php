<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\WhatsAppModule\Services\LeadWhatsAppAssignmentSyncService;
use Tests\TestCase;

class LeadWhatsAppAssignmentSyncServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        DB::table('users')->insert([
            ['id' => 'emp-uuid-1', 'first_name' => 'Pardeep', 'last_name' => 'Singh', 'user_type' => 'admin-employee'],
            ['id' => 'provider-uuid-1', 'first_name' => 'Sahil', 'last_name' => 'nazir', 'user_type' => 'provider-admin'],
        ]);
    }

    public function test_chat_handler_for_human_lead_assignee(): void
    {
        $this->assertSame(
            'emp-uuid-1',
            LeadWhatsAppAssignmentSyncService::chatHandlerForLead('emp-uuid-1')
        );
    }

    public function test_chat_handler_for_ai_or_unassigned_lead(): void
    {
        $this->assertSame(Lead::HANDLED_BY_AI, LeadWhatsAppAssignmentSyncService::chatHandlerForLead(null));
        $this->assertSame(Lead::HANDLED_BY_AI, LeadWhatsAppAssignmentSyncService::chatHandlerForLead(''));
        $this->assertSame(Lead::HANDLED_BY_AI, LeadWhatsAppAssignmentSyncService::chatHandlerForLead(Lead::HANDLED_BY_AI));
    }

    public function test_chat_handler_rejects_provider_assignee(): void
    {
        $this->assertSame(
            Lead::HANDLED_BY_AI,
            LeadWhatsAppAssignmentSyncService::chatHandlerForLead('provider-uuid-1')
        );
    }

    public function test_assignee_is_human_rejects_int_cast_zero(): void
    {
        $this->assertFalse(Lead::assigneeIsHuman(null));
        $this->assertFalse(Lead::assigneeIsHuman(''));
        $this->assertFalse(Lead::assigneeIsHuman('0'));
        $this->assertFalse(Lead::assigneeIsHuman(Lead::HANDLED_BY_AI));
        $this->assertTrue(Lead::assigneeIsHuman('emp-uuid-1'));
        $this->assertTrue(Lead::assigneeIsHuman('provider-uuid-1'));
    }

    public function test_assignee_is_staff_only_for_admin_accounts(): void
    {
        $this->assertTrue(Lead::assigneeIsStaff('emp-uuid-1'));
        $this->assertFalse(Lead::assigneeIsStaff('provider-uuid-1'));
        $this->assertFalse(Lead::assigneeIsStaff(Lead::HANDLED_BY_AI));
        $this->assertFalse(Lead::assigneeIsStaff(null));
    }
}
