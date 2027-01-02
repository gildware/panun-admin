<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\Source;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Support\LeadCreatedByDisplay;
use Tests\TestCase;

class LeadCreatedByDisplayTest extends TestCase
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
            $table->string('email')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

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
            $table->string('lead_type')->nullable();
            $table->text('remarks')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('employee_user_id', 64)->nullable();
            $table->string('staff_name')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_manual_lead_shows_creator_and_manual_origin(): void
    {
        $employeeId = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $employeeId,
            'first_name' => 'Aisha',
            'last_name' => 'Khan',
            'email' => 'aisha@example.com',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sourceId = DB::table('sources')->insertGetId([
            'name' => 'Walk-in',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lead = Lead::query()->create([
            'name' => 'Manual lead',
            'phone_number' => '+919700000001',
            'source_id' => $sourceId,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'created_by' => $employeeId,
        ]);

        $display = LeadCreatedByDisplay::forLead($lead->fresh(['createdBy', 'source']));

        $this->assertSame('Aisha Khan', $display['name']);
        $this->assertSame('AK', $display['initials']);
        $this->assertSame(LeadCreatedByDisplay::ORIGIN_MANUAL, $display['origin']);
        $this->assertSame('Manual', $display['origin_label']);
    }

    public function test_call_created_lead_falls_back_to_the_employee_on_the_call(): void
    {
        $employeeId = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $employeeId,
            'first_name' => 'Rahul',
            'last_name' => 'Sharma',
            'email' => 'rahul@example.com',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sourceId = DB::table('sources')->insertGetId([
            'name' => Source::NAME_SUPERFONE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lead = Lead::query()->create([
            'name' => 'Unknown',
            'phone_number' => '+919700000002',
            'source_id' => $sourceId,
            'lead_type' => Lead::TYPE_UNKNOWN,
            'remarks' => 'Created from an unmatched Superfone call.',
            'created_by' => null,
        ]);

        SuperfoneCall::query()->create([
            'lead_id' => $lead->id,
            'employee_user_id' => $employeeId,
            'staff_name' => 'Rahul Sharma',
            'started_at' => now(),
        ]);

        $display = LeadCreatedByDisplay::forLead($lead->fresh(['createdBy', 'source']));

        $this->assertSame('Rahul Sharma', $display['name']);
        $this->assertSame('RS', $display['initials']);
        $this->assertSame(LeadCreatedByDisplay::ORIGIN_CALL, $display['origin']);
        $this->assertSame('From call', $display['origin_label']);
    }
}
