<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Services\AiManager\AiManagerDailyWorkReportService;
use Modules\AdminModule\Services\AiManager\AiManagerDailyWorkWriter;
use Modules\AdminModule\Services\Report\DailyEmployeeReportService;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class AiManagerDailyWorkReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        config([
            'ai_manager.enabled' => true,
            'ai_manager.digest.use_ai' => false,
            'ai_manager.digest.daily_work_enabled' => true,
            'services.gemini.api_key' => '',
        ]);
    }

    public function test_plain_employee_report_covers_quantity_time_and_quality(): void
    {
        $writer = app(AiManagerDailyWorkWriter::class);
        $text = $writer->plainEmployee([
            'name' => 'Asha Khan',
            'worked' => true,
            'quantity' => [
                'leads_handled' => 4,
                'bookings_handled' => 2,
                'calls' => 6,
                'calls_answered' => 5,
                'whatsapp_replies' => 11,
                'call_logs' => 5,
                'lead_followups_taken' => 3,
                'booking_followups_taken' => 1,
            ],
            'time' => [
                'worked_label' => '7h 10m',
                'break_label' => '42m',
                'away_label' => '18m',
                'first_login' => '9:04 AM',
            ],
            'quality' => [
                'correct_leads' => 3,
                'incorrect_leads' => 1,
                'correct_bookings' => 2,
                'incorrect_bookings' => 0,
                'lead_quality_avg' => 72.5,
                'lead_quality_scored' => 4,
                'lead_quality_low' => 1,
                'open_findings' => 2,
                'critical_findings' => 0,
                'high_findings' => 1,
                'finding_titles' => ['Open lead has no follow-up date'],
            ],
        ]);

        $this->assertStringContainsString('Asha Khan worked today.', $text);
        $this->assertStringContainsString('4 leads handled', $text);
        $this->assertStringContainsString('2 bookings handled', $text);
        $this->assertStringContainsString('6 calls', $text);
        $this->assertStringContainsString('11 WhatsApp replies', $text);
        $this->assertStringContainsString('worked 7h 10m', $text);
        $this->assertStringContainsString('breaks 42m', $text);
        $this->assertStringContainsString('3 leads correct, 1 leads incorrect', $text);
        $this->assertStringContainsString('Open lead has no follow-up date', $text);
    }

    public function test_plain_team_report_keeps_idle_employees_on_one_line(): void
    {
        $writer = app(AiManagerDailyWorkWriter::class);
        $text = $writer->plainTeam([
            'date_label' => '02 Jan 2027',
            'team' => [
                'worked' => 1,
                'employees' => 3,
                'leads_handled' => 4,
                'bookings_handled' => 1,
                'calls' => 2,
                'whatsapp_replies' => 5,
                'incorrect_leads' => 1,
                'incorrect_bookings' => 0,
                'open_findings' => 3,
            ],
            'employees' => [
                [
                    'name' => 'Asha Khan',
                    'worked' => true,
                    'quantity' => ['leads_handled' => 4, 'bookings_handled' => 1, 'calls' => 2, 'whatsapp_replies' => 5],
                    'time' => ['worked_label' => '7h 10m', 'break_label' => '42m', 'away_label' => '18m'],
                    'quality' => ['correct_leads' => 3, 'incorrect_leads' => 1, 'correct_bookings' => 1, 'incorrect_bookings' => 0, 'open_findings' => 2],
                ],
                ['name' => 'Demo Employee', 'worked' => false],
                ['name' => 'HR Manager', 'worked' => false],
            ],
        ]);

        $this->assertStringContainsString('Asha Khan worked today.', $text);
        $this->assertStringContainsString('• No recorded work: Demo Employee, HR Manager', $text);
        $this->assertStringNotContainsString('Demo Employee had no recorded work today.', $text);
    }

    public function test_build_marks_incorrect_handled_records_and_time(): void
    {
        $employeeId = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('users')->insert([
            'id' => $employeeId,
            'first_name' => 'Asha',
            'last_name' => 'Khan',
            'user_type' => 'admin-employee',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $day = Carbon::parse('2027-01-03', 'Asia/Kolkata')->startOfDay();
        \Illuminate\Support\Facades\DB::table('lead_change_logs')->insert([
            'lead_id' => 21,
            'changed_by' => $employeeId,
            'created_at' => $day->copy()->setTime(11, 0),
            'updated_at' => $day->copy()->setTime(11, 0),
        ]);
        \Illuminate\Support\Facades\DB::table('booking_change_logs')->insert([
            'booking_id' => 'bk-1',
            'changed_by' => $employeeId,
            'property_key' => 'booking.status',
            'created_at' => $day->copy()->setTime(12, 0),
            'updated_at' => $day->copy()->setTime(12, 0),
        ]);
        \Illuminate\Support\Facades\DB::table('ai_manager_findings')->insert([
            'id' => (string) Str::uuid(),
            'rule_key' => 'lead.no_followup',
            'severity' => 'high',
            'entity_type' => 'lead',
            'entity_id' => '21',
            'fingerprint' => 'lead.no_followup:21',
            'owner_user_id' => $employeeId,
            'title' => 'Open lead has no follow-up date',
            'problem' => 'Missing follow-up',
            'fix_steps' => '[]',
            'visit_url' => '/admin/lead/21',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('superfone_calls')->insert([
            'id' => (string) Str::uuid(),
            'employee_user_id' => $employeeId,
            'outcome' => 'answered',
            'started_at' => $day->copy()->setTime(10, 15),
            'created_at' => $day->copy()->setTime(10, 15),
            'updated_at' => $day->copy()->setTime(10, 15),
        ]);

        $this->mock(DailyEmployeeReportService::class, function ($mock) use ($employeeId) {
            $mock->shouldReceive('buildReport')->andReturn([
                'employee_totals' => [[
                    'employee_id' => $employeeId,
                    'leads_handled' => 1,
                    'leads_added' => 0,
                    'lead_followups_taken' => 1,
                    'bookings_handled' => 1,
                    'bookings_created' => 0,
                    'booking_followups_taken' => 0,
                    'whatsapp_replies' => 3,
                    'whatsapp_chats_replied' => 2,
                    'whatsapp_assigned_from_ai' => 1,
                    'whatsapp_assigned_from_employee' => 0,
                    'call_logs' => 1,
                ]],
            ]);
        });
        $this->mock(StaffPresenceService::class, function ($mock) use ($employeeId, $day) {
            $mock->shouldReceive('dailyTrackingSummaries')->andReturn([
                $employeeId => [
                    $day->toDateString() => [
                        'active_seconds' => 25800,
                        'break_seconds' => 2520,
                        'away_seconds' => 1080,
                        'on_shift_active_seconds' => 24000,
                        'first_login' => '9:04 AM',
                        'shift_label' => '9:00 AM – 6:00 PM',
                        'compliance_pct' => 88,
                        'ghost_minutes' => 0,
                    ],
                ],
            ]);
            $mock->shouldReceive('computePresenceStatsForUsers')->andReturn([]);
            $mock->shouldReceive('formatDuration')->andReturnUsing(function (int $seconds) {
                $hours = intdiv($seconds, 3600);
                $minutes = intdiv($seconds % 3600, 60);

                return $hours > 0 ? $hours.'h '.$minutes.'m' : $minutes.'m';
            });
        });

        $payload = app(AiManagerDailyWorkReportService::class)->build($day);
        $row = $payload['employees'][0];

        $this->assertSame('Asha Khan', $row['name']);
        $this->assertTrue($row['worked']);
        $this->assertSame(1, $row['quantity']['leads_handled']);
        $this->assertSame(1, $row['quantity']['bookings_handled']);
        $this->assertSame(1, $row['quantity']['calls']);
        $this->assertSame(3, $row['quantity']['whatsapp_replies']);
        $this->assertSame('7h 10m', $row['time']['worked_label']);
        $this->assertSame('42m', $row['time']['break_label']);
        $this->assertSame(0, $row['quality']['correct_leads']);
        $this->assertSame(1, $row['quality']['incorrect_leads']);
        $this->assertSame(1, $row['quality']['correct_bookings']);
        $this->assertSame(0, $row['quality']['incorrect_bookings']);
        $this->assertSame(1, $row['quality']['open_findings']);
        $this->assertSame(1, $payload['team']['worked']);
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('user_type')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->string('ref_code')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::dropIfExists('lead_change_logs');
        Schema::create('lead_change_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('changed_by')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('booking_change_logs');
        Schema::create('booking_change_logs', function (Blueprint $table) {
            $table->id();
            $table->string('booking_id')->nullable();
            $table->string('changed_by')->nullable();
            $table->string('property_key')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('superfone_calls');
        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('employee_user_id')->nullable();
            $table->string('outcome')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::dropIfExists('ai_manager_findings');
        Schema::create('ai_manager_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('rule_key', 80);
            $table->string('severity', 16);
            $table->string('entity_type', 40);
            $table->string('entity_id', 64);
            $table->string('fingerprint', 191)->unique();
            $table->uuid('owner_user_id')->nullable();
            $table->string('title');
            $table->text('problem');
            $table->json('fix_steps');
            $table->string('visit_url', 500);
            $table->string('status', 20)->default('open');
            $table->timestamp('snoozed_until')->nullable();
            $table->timestamps();
        });
    }
}
