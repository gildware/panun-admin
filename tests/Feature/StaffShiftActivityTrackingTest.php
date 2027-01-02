<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Entities\PeopleProfile;
use Modules\AdminModule\Entities\PeopleShiftOverride;
use Modules\AdminModule\Entities\PeopleShiftTemplate;
use Modules\AdminModule\Entities\StaffActivityLog;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Entities\StaffShiftSetting;
use Modules\AdminModule\Entities\SuperfoneCallPanelAudit;
use Modules\AdminModule\Services\CallPanelAuditService;
use Modules\AdminModule\Services\EmployeeDayTimelineService;
use Modules\AdminModule\Services\EmployeeShiftService;
use Modules\AdminModule\Services\StaffActivityTracker;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class StaffShiftActivityTrackingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('profile_image')->nullable();
            $table->string('user_type')->default('admin-employee');
            $table->boolean('is_active')->default(true);
            $table->string('staff_presence_status', 20)->default('offline');
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_visited_page')->nullable();
            $table->string('ref_code')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('people_shift_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->json('shift_slots')->nullable();
            $table->unsignedSmallInteger('grace_minutes')->default(10);
            $table->unsignedSmallInteger('max_break_minutes')->default(45);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('people_shift_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->date('shift_date');
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->json('shift_slots')->nullable();
            $table->boolean('is_off')->default(false);
            $table->string('note', 255)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('people_shift_weekly_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('day_of_week', 3);
            $table->boolean('is_off')->default(false);
            $table->json('shift_slots')->nullable();
            $table->string('note', 120)->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'day_of_week']);
        });

        Schema::create('people_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('work_location')->nullable();
            $table->string('department')->nullable();
            $table->string('work_schedule')->default('full_time');
            $table->uuid('shift_template_id')->nullable();
            $table->string('shift_start_time', 5)->nullable();
            $table->string('shift_end_time', 5)->nullable();
            $table->json('shift_slots')->nullable();
            $table->unsignedSmallInteger('shift_grace_minutes')->nullable();
            $table->boolean('require_panel_login')->default(true);
            $table->json('week_off_override')->nullable();
            $table->uuid('manager_id')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_shift_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('idle_cutoff_minutes')->default(5);
            $table->unsignedSmallInteger('offline_timeout_minutes')->default(10);
            $table->unsignedSmallInteger('background_flag_minutes')->default(15);
            $table->unsignedSmallInteger('away_modal_min_minutes')->default(5);
            $table->boolean('away_modal_allow_snooze')->default(true);
            $table->unsignedSmallInteger('nudge_after_minutes')->default(10);
            $table->unsignedSmallInteger('escalate_after_minutes')->default(20);
            $table->unsignedSmallInteger('mid_shift_drop_minutes')->default(15);
            $table->unsignedSmallInteger('mobile_shift_alert_minutes')->default(15);
            $table->unsignedSmallInteger('call_check_before_minutes')->default(2);
            $table->unsignedSmallInteger('call_check_after_minutes')->default(1);
            $table->unsignedSmallInteger('call_post_check_minutes')->default(15);
            $table->boolean('whatsapp_alerts_enabled')->default(false);
            $table->string('whatsapp_template_name', 120)->nullable();
            $table->string('whatsapp_template_language', 16)->default('en');
            $table->string('default_shift_start', 5)->default('09:00');
            $table->string('default_shift_end', 5)->default('18:00');
            $table->timestamps();
        });

        Schema::create('staff_presence_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('status', 20);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('shift_context', 20)->default('on_shift');
            $table->string('trigger_source', 32)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('device_type', 16)->nullable();
            $table->unsignedSmallInteger('expected_minutes')->nullable();
            $table->string('reason_category', 64)->nullable();
            $table->text('reason_note')->nullable();
            $table->string('call_proof_path', 255)->nullable();
            $table->string('call_proof_original_name', 255)->nullable();
            $table->timestamp('explained_at')->nullable();
            $table->string('review_status', 20)->nullable();
            $table->uuid('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('staff_activity_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('user_id');
            $table->timestamp('occurred_at');
            $table->string('shift_context', 20)->default('on_shift');
            $table->string('category', 20);
            $table->string('event_type', 64);
            $table->string('subject_type', 32)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('phone_digits', 16)->nullable();
            $table->string('url_path', 255)->nullable();
            $table->unsignedInteger('dwell_seconds')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('superfone_calls', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('cdr_uuid')->nullable();
            $table->string('direction')->nullable();
            $table->string('outcome')->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_phone_digits')->nullable();
            $table->string('staff_name')->nullable();
            $table->uuid('employee_user_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->uuid('booking_id')->nullable();
            $table->timestamp('wrapup_required_at')->nullable();
            $table->timestamp('wrapup_completed_at')->nullable();
            $table->text('wrapup_remarks')->nullable();
            $table->string('wrapup_skip_reason')->nullable();
            $table->json('payloads')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('superfone_call_panel_audits', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('superfone_call_id')->unique();
            $table->uuid('employee_user_id')->nullable();
            $table->timestamp('call_started_at')->nullable();
            $table->timestamp('call_ended_at')->nullable();
            $table->string('presence_during_call', 24)->default('unknown');
            $table->string('audit_status', 32);
            $table->string('matched_surface', 40)->nullable();
            $table->string('matched_subject_type', 32)->nullable();
            $table->string('matched_subject_id', 64)->nullable();
            $table->timestamp('first_viewed_at')->nullable();
            $table->unsignedInteger('dwell_seconds')->default(0);
            $table->boolean('post_call_action_taken')->default(false);
            $table->json('details')->nullable();
            $table->timestamp('audited_at');
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('staff_shift_alerts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('user_id', 36);
            $table->date('shift_date');
            $table->string('alert_type', 40);
            $table->string('reference_key', 100);
            $table->json('sent_channels')->nullable();
            $table->json('meta')->nullable();
            $table->dateTime('sent_at');
            $table->timestamps();
            $table->unique(['user_id', 'alert_type', 'reference_key']);
        });

        Schema::create('staff_engagement_buckets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('user_id');
            $table->timestamp('bucket_start');
            $table->string('shift_context', 20)->default('on_shift');
            $table->unsignedSmallInteger('online_seconds')->default(0);
            $table->unsignedSmallInteger('background_seconds')->default(0);
            $table->unsignedSmallInteger('idle_seconds')->default(0);
            $table->unsignedSmallInteger('desktop_seconds')->default(0);
            $table->unsignedSmallInteger('mobile_seconds')->default(0);
            $table->unsignedInteger('mouse_moves')->default(0);
            $table->unsignedInteger('mouse_distance_px')->default(0);
            $table->unsignedInteger('meaningful_clicks')->default(0);
            $table->unsignedInteger('dead_clicks')->default(0);
            $table->unsignedInteger('keystrokes')->default(0);
            $table->unsignedInteger('scrolls')->default(0);
            $table->unsignedInteger('touch_events')->default(0);
            $table->unsignedSmallInteger('tab_switches')->default(0);
            $table->unsignedSmallInteger('route_changes')->default(0);
            $table->unsignedSmallInteger('max_same_url_seconds')->default(0);
            $table->unsignedSmallInteger('near_cutoff_resets')->default(0);
            $table->unsignedSmallInteger('desktop_mode_spoof_hits')->default(0);
            $table->json('urls_seen')->nullable();
            $table->string('last_url_path', 255)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'bucket_start']);
        });

        Schema::create('staff_active_devices', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('user_id');
            $table->string('device_key', 64);
            $table->string('session_id', 120)->nullable();
            $table->string('device_type', 16)->default('desktop');
            $table->boolean('is_desktop_mode_spoof')->default(false);
            $table->string('device_label', 120)->nullable();
            $table->string('platform', 40)->nullable();
            $table->string('browser', 40)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('presence_status', 20)->default('online');
            $table->string('last_url_path', 255)->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('logged_out_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_key']);
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->timestamp('followup_at')->nullable();
            $table->string('contact_channel', 32)->nullable();
            $table->string('call_medium', 32)->nullable();
            $table->string('call_direction', 32)->nullable();
            $table->string('call_status', 32)->nullable();
            $table->unsignedInteger('call_duration_seconds')->nullable();
            $table->string('recording_path', 255)->nullable();
            $table->string('urgency', 32)->nullable();
            $table->uuid('created_by')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        StaffShiftSetting::query()->create([
            'idle_cutoff_minutes' => 5,
            'offline_timeout_minutes' => 5,
            'background_flag_minutes' => 15,
            'away_modal_min_minutes' => 5,
            'away_modal_allow_snooze' => true,
            'nudge_after_minutes' => 10,
            'escalate_after_minutes' => 20,
            'mid_shift_drop_minutes' => 15,
            'call_check_before_minutes' => 2,
            'call_check_after_minutes' => 1,
            'call_post_check_minutes' => 15,
            'default_shift_start' => '09:00',
            'default_shift_end' => '18:00',
        ]);
    }

    private function makeEmployee(string $name = 'Sana Farooq', string $type = 'admin-employee'): User
    {
        [$first, $last] = array_pad(explode(' ', $name, 2), 2, '');
        $user = new User();
        $user->id = (string) Str::uuid();
        $user->first_name = $first;
        $user->last_name = $last;
        $user->email = strtolower($first).'@example.com';
        $user->user_type = $type;
        $user->is_active = 1;
        $user->staff_presence_status = 'offline';
        $user->save();

        return $user;
    }

    public function test_shift_resolution_respects_templates_custom_times_and_overrides(): void
    {
        $emp = $this->makeEmployee();
        $tpl = PeopleShiftTemplate::query()->create([
            'name' => 'Evening Shift',
            'start_time' => '12:00',
            'end_time' => '21:00',
            'grace_minutes' => 10,
            'max_break_minutes' => 45,
        ]);

        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'shift_template_id' => $tpl->id,
            'work_location' => 'work_from_home',
            'department' => 'Leads',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $svc = app(EmployeeShiftService::class);
        $monday = Carbon::parse('2026-12-28 13:00:00', EmployeeShiftService::TIMEZONE);
        $shift = $svc->resolveShiftForUser($emp, $monday);

        $this->assertTrue($shift['is_scheduled']);
        $this->assertSame('12:00 – 21:00', $shift['window_label']);
        $this->assertSame(StaffPresencePeriod::SHIFT_ON_SHIFT, $svc->shiftContextAt($emp, $monday));
        $this->assertSame(StaffPresencePeriod::SHIFT_OFF_SHIFT, $svc->shiftContextAt($emp, $monday->copy()->setTime(10, 0)));

        $presence = app(StaffPresenceService::class);
        $this->assertSame('Online', $presence->contextualStatusLabel($emp, StaffPresenceService::STATUS_ONLINE, $monday));
        $this->assertSame('Offline', $presence->contextualStatusLabel($emp, StaffPresenceService::STATUS_OFFLINE, $monday));
        $offMoment = $monday->copy()->setTime(10, 0);
        $this->assertSame('Working Off-Shift', $presence->contextualStatusLabel($emp, StaffPresenceService::STATUS_ONLINE, $offMoment));
        $this->assertSame('Idle · Off-Shift', $presence->contextualStatusLabel($emp, StaffPresenceService::STATUS_IDLE, $offMoment));
        $this->assertSame('Background · Off-Shift', $presence->contextualStatusLabel($emp, StaffPresenceService::STATUS_BACKGROUND, $offMoment));
        $this->assertSame('Off Shift', $presence->contextualStatusLabel($emp, StaffPresenceService::STATUS_OFFLINE, $offMoment));

        // Date override to Day Off
        PeopleShiftOverride::query()->create([
            'user_id' => $emp->id,
            'shift_date' => '2026-12-28',
            'is_off' => true,
            'note' => 'Comp off',
        ]);
        $svc->clearCache();
        $offShift = $svc->resolveShiftForUser($emp, $monday);
        $this->assertFalse($offShift['is_scheduled']);
        $this->assertSame(StaffPresencePeriod::SHIFT_WEEK_OFF, $offShift['day_status']);
    }

    public function test_heartbeat_transitions_idle_background_and_away_reason_lifecycle(): void
    {
        Carbon::setTestNow(EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 11:00:00', EmployeeShiftService::TIMEZONE)));

        $emp = $this->makeEmployee();
        $admin = $this->makeEmployee('Kamran Admin', 'super-admin');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $presence = app(StaffPresenceService::class);

        // Active heartbeat
        $presence->heartbeat($emp, 'Lead #4634', ['visibility' => 'visible', 'idle_seconds' => 10, 'url_path' => '/admin/lead/4634']);
        $this->assertSame(StaffPresenceService::STATUS_ONLINE, $presence->resolveDisplayStatus($emp->fresh()));

        // Idle after 6 minutes of no mouse/keyboard input
        Carbon::setTestNow(EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 11:06:00', EmployeeShiftService::TIMEZONE)));
        $presence->heartbeat($emp->fresh(), 'Lead #4634', ['visibility' => 'visible', 'idle_seconds' => 360]);
        $this->assertSame(StaffPresenceService::STATUS_IDLE, $presence->resolveDisplayStatus($emp->fresh()));

        // Returns active 12 minutes later
        Carbon::setTestNow(EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 11:18:00', EmployeeShiftService::TIMEZONE)));
        $presence->heartbeat($emp->fresh(), 'Lead #4634', ['visibility' => 'visible', 'idle_seconds' => 0]);
        $this->assertSame(StaffPresenceService::STATUS_ONLINE, $presence->resolveDisplayStatus($emp->fresh()));

        // Should have pending unexplained gaps (late login 09:00-11:00 + idle 11:06-11:18)
        $gaps = $presence->pendingAwayGapsForUser($emp->fresh());
        $this->assertGreaterThanOrEqual(2, count($gaps));

        // Submit away explanations
        $payload = array_map(fn ($g) => [
            'period_id' => $g['id'],
            'reason_category' => 'power_internet',
            'reason_note' => 'Router rebooted',
        ], $gaps);
        $saved = $presence->submitAwayExplanations($emp->fresh(), $payload);
        $this->assertSame(count($gaps), $saved);
        $this->assertEmpty($presence->pendingAwayGapsForUser($emp->fresh()));

        // Manager approves first gap
        $period = StaffPresencePeriod::query()->findOrFail($gaps[0]['id']);
        $reviewed = $presence->reviewAwayPeriod($period, $admin, StaffPresencePeriod::REVIEW_APPROVED, 'Verified');
        $this->assertSame(StaffPresencePeriod::REVIEW_APPROVED, $reviewed->review_status);

        // Sweeper closes stale sessions after timeout
        Carbon::setTestNow(EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 11:25:00', EmployeeShiftService::TIMEZONE)));
        $swept = $presence->sweepStaleSessions();
        $this->assertSame(1, $swept);
        $this->assertSame(StaffPresenceService::STATUS_OFFLINE, $emp->fresh()->staff_presence_status);

        Carbon::setTestNow();
    }

    public function test_call_panel_audit_detects_live_check_late_check_not_viewed_and_offline_call(): void
    {
        $emp = $this->makeEmployee();
        $base = EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 10:00:00', EmployeeShiftService::TIMEZONE));

        // Online period 09:30 - 11:00
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $base->copy()->subMinutes(30),
            'ended_at' => $base->copy()->addMinutes(60),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        // Offline period 11:00 - 12:00
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $base->copy()->addMinutes(60),
            'ended_at' => $base->copy()->addMinutes(120),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        // 1. Checked Live via Lead view
        $call1 = SuperfoneCall::query()->create([
            'direction' => 'INBOUND',
            'outcome' => 'answered',
            'duration_seconds' => 180,
            'started_at' => $base->copy(),
            'answered_at' => $base->copy(),
            'ended_at' => $base->copy()->addMinutes(3),
            'customer_phone' => '+919541111223',
            'customer_phone_digits' => '9541111223',
            'employee_user_id' => $emp->id,
            'lead_id' => 4634,
        ]);
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $base->copy()->addSeconds(20),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_VIEW,
            'event_type' => 'lead.viewed',
            'subject_type' => 'lead',
            'subject_id' => '4634',
            'phone_digits' => '9541111223',
            'dwell_seconds' => 95,
        ]);

        // 2. Panel open, Lead NOT viewed
        $call2 = SuperfoneCall::query()->create([
            'direction' => 'INBOUND',
            'outcome' => 'answered',
            'duration_seconds' => 120,
            'started_at' => $base->copy()->addMinutes(20),
            'answered_at' => $base->copy()->addMinutes(20),
            'ended_at' => $base->copy()->addMinutes(22),
            'customer_phone' => '+919906000001',
            'customer_phone_digits' => '9906000001',
            'employee_user_id' => $emp->id,
            'lead_id' => 4790,
        ]);

        // 3. Checked After Call Only (via Quick Phone Lookup 8m after call)
        $call3 = SuperfoneCall::query()->create([
            'direction' => 'OUTBOUND',
            'outcome' => 'answered',
            'duration_seconds' => 90,
            'started_at' => $base->copy()->addMinutes(35),
            'answered_at' => $base->copy()->addMinutes(35),
            'ended_at' => $base->copy()->addMinutes(36)->addSeconds(30),
            'customer_phone' => '+917006123456',
            'customer_phone_digits' => '7006123456',
            'employee_user_id' => $emp->id,
            'lead_id' => 4800,
        ]);
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $base->copy()->addMinutes(44),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_LOOKUP,
            'event_type' => 'phone_lookup.searched',
            'phone_digits' => '7006123456',
        ]);

        // 4. Offline / Blind Call
        $call4 = SuperfoneCall::query()->create([
            'direction' => 'INBOUND',
            'outcome' => 'answered',
            'duration_seconds' => 125,
            'started_at' => $base->copy()->addMinutes(80),
            'answered_at' => $base->copy()->addMinutes(80),
            'ended_at' => $base->copy()->addMinutes(82),
            'customer_phone' => '+919419000099',
            'customer_phone_digits' => '9419000099',
            'employee_user_id' => $emp->id,
            'lead_id' => 4712,
        ]);

        $auditSvc = app(CallPanelAuditService::class);

        $a1 = $auditSvc->auditCall($call1);
        $a2 = $auditSvc->auditCall($call2);
        $a3 = $auditSvc->auditCall($call3);
        $a4 = $auditSvc->auditCall($call4);

        $this->assertSame(SuperfoneCallPanelAudit::STATUS_CHECKED_LIVE, $a1->audit_status);
        $this->assertSame('lead_page', $a1->matched_surface);
        $this->assertSame(95, $a1->dwell_seconds);

        $this->assertSame(SuperfoneCallPanelAudit::STATUS_PANEL_OPEN_NOT_VIEWED, $a2->audit_status);

        $this->assertSame(SuperfoneCallPanelAudit::STATUS_CHECKED_AFTER, $a3->audit_status);
        $this->assertSame('phone_lookup', $a3->matched_surface);

        $this->assertSame(SuperfoneCallPanelAudit::STATUS_OFFLINE_CALL, $a4->audit_status);
        $this->assertSame(StaffPresenceService::STATUS_OFFLINE, $a4->presence_during_call);

        // Verify Timeline Service builds 100% Gantt bar + 4 call pins
        $timeline = app(EmployeeDayTimelineService::class)->build($emp, $base);
        $totalWidth = array_sum(array_column($timeline['segments'], 'width_pct'));
        $this->assertEqualsWithDelta(100.0, $totalWidth, 0.5);
        $this->assertCount(4, $timeline['call_pins']);
        $this->assertNotEmpty($timeline['feed']);
    }

    public function test_live_shift_board_and_watchdog_deduplicate_late_alerts(): void
    {
        Carbon::setTestNow(EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 09:25:00', EmployeeShiftService::TIMEZONE)));

        $admin = $this->makeEmployee('Kamran Admin', 'super-admin');
        $emp = $this->makeEmployee('Late Employee', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        // Live Shift Command Center flags employee as On-Shift · Not Logged In
        $board = app(StaffPresenceService::class)->listLiveShiftCommandCenter();
        $this->assertSame(1, $board['summary']['missing_on_shift']);
        $empRow = collect($board['rows'])->firstWhere('id', $emp->id);
        $this->assertNotNull($empRow);
        $this->assertTrue($empRow['is_missing_on_shift']);

        // Watchdog triggers T+10m nudge + T+20m escalation once, then deduplicates on repeat run
        $watchdog = app(\Modules\AdminModule\Services\StaffShiftWatchdogService::class);
        $first = $watchdog->run();
        $this->assertSame(1, $first['late_nudges']);
        $this->assertSame(1, $first['late_escalations']);

        $second = $watchdog->run();
        $this->assertSame(0, $second['late_nudges']);
        $this->assertSame(0, $second['late_escalations']);

        Carbon::setTestNow();
    }

    public function test_current_user_presence_timer_data_tracks_elapsed_and_today_totals(): void
    {
        $service = app(StaffPresenceService::class);
        $this->assertSame('0h 0m 0s', $service->formatTimer(0));
        $this->assertSame('0h 4m 9s', $service->formatTimer(249));
        $this->assertSame('1h 1m 5s', $service->formatTimer(3665));
        $this->assertSame(
            '<span class="staff-timer-part staff-timer-part--h">1h</span> <span class="staff-timer-part staff-timer-part--m">1m</span> <span class="staff-timer-part staff-timer-part--s">5s</span>',
            $service->formatTimerHtml(3665)
        );

        $emp = $this->makeEmployee('Timer Staff', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        // Seed realistic closed periods today:
        // 09:00–09:15 offline (late login), 09:15–09:30 online (15m), 09:30–09:35 idle (5m), 09:35–09:40 online (5m)
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('09:00:00'),
            'ended_at' => $t('09:15:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'trigger_source' => 'late_login',
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $t('09:15:00'),
            'ended_at' => $t('09:30:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_IDLE,
            'started_at' => $t('09:30:00'),
            'ended_at' => $t('09:35:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $t('09:35:00'),
            'ended_at' => $t('09:40:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ON_BREAK,
            'started_at' => $t('09:40:00'),
            'ended_at' => null,
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'expected_minutes' => 15,
            'reason_category' => 'tea_break',
        ]);

        // 4 minutes 30 seconds into the break (09:44:30), heartbeat received 10s ago
        Carbon::setTestNow($t('09:44:30'));
        $emp->update([
            'staff_presence_status' => StaffPresenceService::STATUS_ON_BREAK,
            'last_seen_at' => $t('09:44:20'),
        ]);
        $snapshot = $service->currentUserPresenceTimerData($emp->fresh());

        $this->assertSame(StaffPresenceService::STATUS_ON_BREAK, $snapshot['presence_status']);
        $this->assertSame(270, $snapshot['period_elapsed_seconds']);
        $this->assertSame(15, $snapshot['expected_minutes']);
        $this->assertSame(StaffPresencePeriod::AWAY_REASON_CATEGORIES['tea_break'], $snapshot['reason_label']);
        $this->assertSame(1200, $snapshot['today_totals'][StaffPresenceService::STATUS_ONLINE]); // 15m + 5m
        $this->assertSame(300, $snapshot['today_totals'][StaffPresenceService::STATUS_IDLE]);    // 5m
        $this->assertSame(270, $snapshot['today_totals'][StaffPresenceService::STATUS_ON_BREAK]); // 4m30s
        $this->assertSame(900, $snapshot['today_totals'][StaffPresenceService::STATUS_OFFLINE]); // 15m late login

        Carbon::setTestNow();
    }

    public function test_verified_superfone_call_removes_offline_gap_and_credits_active_time(): void
    {
        $emp = $this->makeEmployee('Call Staff', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('11:00:00'));

        // Employee was "offline" from 10:00 to 10:12 (12 min gap)
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('10:00:00'),
            'ended_at' => $t('10:12:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        $presence = app(StaffPresenceService::class);
        $day = Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE);

        // Before Superfone call exists: offline gap is pending
        $gapsBefore = $presence->pendingAwayGapsForUser($emp, $day);
        $this->assertCount(1, $gapsBefore);
        $this->assertSame(720, $gapsBefore[0]['duration_seconds']);

        // Record answered Superfone call covering 10:00:20 – 10:11:40 (with 30s buffer covers entire 12m gap)
        SuperfoneCall::query()->create([
            'employee_user_id' => $emp->id,
            'direction' => 'outbound',
            'outcome' => 'answered',
            'duration_seconds' => 680,
            'started_at' => $t('10:00:15'),
            'answered_at' => $t('10:00:20'),
            'ended_at' => $t('10:11:40'),
            'customer_phone' => '9876543210',
        ]);

        // After Superfone call exists: gap is automatically removed from pending offline gaps!
        $gapsAfter = $presence->pendingAwayGapsForUser($emp, $day);
        $this->assertCount(0, $gapsAfter);

        // Timeline Gantt renders verified call as seg-call instead of offline
        $timeline = app(\Modules\AdminModule\Services\EmployeeDayTimelineService::class)->build($emp, $day);
        $callSegments = array_values(array_filter($timeline['segments'], fn ($s) => $s['css'] === 'seg-call'));
        $this->assertNotEmpty($callSegments);

        Carbon::setTestNow();
    }

    public function test_timeline_after_now_is_upcoming_when_clock_has_microseconds(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('14:55:00')->addMicroseconds(500000));
        $day = Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE);

        foreach ([StaffPresenceService::STATUS_ONLINE, StaffPresenceService::STATUS_OFFLINE] as $status) {
            $emp = $this->makeEmployee('Now Staff '.$status, 'admin-employee');
            PeopleProfile::query()->create([
                'user_id' => $emp->id,
                'department' => 'Leads',
                'shift_start_time' => '14:00',
                'shift_end_time' => '18:00',
                'require_panel_login' => true,
                'week_off_override' => ['sun'],
            ]);
            StaffPresencePeriod::query()->create([
                'user_id' => $emp->id,
                'status' => $status,
                'started_at' => $t('14:00:00'),
                'ended_at' => null,
                'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            ]);

            $timeline = app(EmployeeDayTimelineService::class)->build($emp, $day);
            $nowTs = $timeline['axis']['now_ts'];
            $segments = collect($timeline['segments']);

            $before = $segments->first(fn ($s) => $s['end_ts'] === $nowTs);
            $this->assertNotNull($before);
            $this->assertSame($status === StaffPresenceService::STATUS_ONLINE ? 'seg-active' : 'seg-off-in', $before['css']);

            $after = $segments->filter(fn ($s) => $s['end_ts'] > $nowTs);
            $this->assertNotEmpty($after);
            $this->assertSame($nowTs, $after->first()['start_ts']);
            $this->assertSame($t('18:00:00')->timestamp, $after->first()['end_ts']);
            $this->assertStringContainsString('Upcoming Shift', $after->first()['info_html']);
            foreach ($after as $seg) {
                $this->assertSame('seg-off-out', $seg['css']);
                $this->assertFalse($seg['is_away_gap']);
            }
        }

        Carbon::setTestNow();
    }

    public function test_verified_direct_call_log_on_lead_removes_offline_gap(): void
    {
        $emp = $this->makeEmployee('Direct Call Staff', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('12:00:00'));

        // Employee was offline 11:00–11:08 (8 min)
        $period = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('11:00:00'),
            'ended_at' => $t('11:08:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        $presence = app(StaffPresenceService::class);
        $coverage = app(\Modules\AdminModule\Services\StaffCallCoverageService::class);
        $day = Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE);
        $this->assertCount(1, $presence->pendingAwayGapsForUser($emp, $day));

        // 1. A no_answer manual call (even with duration/recording) must NEVER erase the offline gap
        \Modules\LeadManagement\Entities\LeadFollowup::query()->create([
            'lead_id' => 41,
            'followup_at' => $t('11:00:10'),
            'contact_channel' => 'call',
            'call_medium' => 'direct',
            'call_direction' => 'outbound',
            'call_status' => 'no_answer',
            'call_duration_seconds' => 460,
            'recording_path' => 'recordings/no-answer.mp3',
            'created_by' => $emp->id,
        ]);
        $this->assertCount(1, $presence->pendingAwayGapsForUser($emp, $day));

        // 2. An unrecorded connected WhatsApp call must NOT auto-erase the gap,
        //    but IS surfaced as unverified_calls for Manager Approval
        $waLog = \Modules\LeadManagement\Entities\LeadFollowup::query()->create([
            'lead_id' => 42,
            'followup_at' => $t('11:00:10'),
            'contact_channel' => 'call',
            'call_medium' => 'whatsapp',
            'call_direction' => 'outbound',
            'call_status' => 'connected',
            'call_duration_seconds' => 460,
            'recording_path' => null,
            'created_by' => $emp->id,
        ]);

        $this->assertCount(1, $presence->pendingAwayGapsForUser($emp, $day));
        $verifyUnrecorded = $coverage->verifyPeriodForUser($emp, $period, 300);
        $this->assertFalse($verifyUnrecorded['verified']);
        $this->assertFalse($verifyUnrecorded['fully_covered']);
        $this->assertTrue($verifyUnrecorded['requires_manager_approval']);
        $this->assertTrue($verifyUnrecorded['has_unverified_calls']);
        $this->assertCount(1, $verifyUnrecorded['unverified_calls']);

        // 3. Once a call recording is attached to the connected manual call log, it auto-verifies & removes the gap
        $waLog->update(['recording_path' => 'recordings/lead-42-call.mp3']);
        $this->assertCount(0, $presence->pendingAwayGapsForUser($emp, $day));

        Carbon::setTestNow();
    }

    public function test_phone_call_away_reason_requires_verified_call_and_mandatory_brief_details(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $emp = $this->makeEmployee('Verify Staff', 'admin-employee');
        $mgr = $this->makeEmployee('Call Manager', 'super-admin');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
            'manager_id' => $mgr->id,
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('13:00:00'));

        // 15 minute offline gap (12:00–12:15)
        $period = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('12:00:00'),
            'ended_at' => $t('12:15:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffPresenceController::class);
        $presenceService = app(StaffPresenceService::class);
        $periodId = (string) $period->id;

        // 1. Short / blank note for ANY reason is rejected with 422
        $reqShort = \Illuminate\Http\Request::create('/admin/staff-presence/away-reason', 'POST', [
            'items' => [[
                'period_id' => $periodId,
                'reason_category' => 'tea_break',
                'reason_note' => 'tea',
            ]],
        ]);
        $reqShort->setUserResolver(fn () => $emp);
        $resShort = $controller->submitAwayReason($reqShort);
        $this->assertSame(422, $resShort->getStatusCode());

        // 2. Submitting an unrecorded WhatsApp phone_call with optional screenshot proof succeeds
        //    and routes to Manager Approval (pending) WITHOUT crediting Active time yet
        $fakeProof = \Illuminate\Http\UploadedFile::fake()->create('whatsapp-call-proof.png', 120, 'image/png');
        $reqWhatsApp = \Illuminate\Http\Request::create(
            '/admin/staff-presence/away-reason',
            'POST',
            [
                'items' => [[
                    'period_id' => $periodId,
                    'reason_category' => 'phone_call',
                    'reason_note' => 'WhatsApp call with customer about AC service',
                ]],
            ],
            [],
            [
                'items' => [[
                    'call_proof' => $fakeProof,
                ]],
            ]
        );
        $reqWhatsApp->setUserResolver(fn () => $emp);
        $resWhatsApp = $controller->submitAwayReason($reqWhatsApp);
        $this->assertSame(200, $resWhatsApp->getStatusCode());

        $period->refresh();
        $this->assertSame('phone_call', $period->reason_category);
        $this->assertSame(StaffPresencePeriod::REVIEW_PENDING, $period->review_status);
        $this->assertTrue($period->hasCallProof());
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists((string) $period->call_proof_path);

        // While Pending, the 15-min unrecorded call must NOT be credited as Active On-Shift
        $boardPending = $presenceService->listLiveShiftCommandCenter();
        $empRowPending = collect($boardPending['rows'])->firstWhere('id', (string) $emp->id);
        $this->assertNotNull($empRowPending);
        $this->assertSame(0, $empRowPending['on_shift_active_seconds']);

        // 3. Manager approves the call gap -> now the 15-min call IS credited as Active On-Shift
        $presenceService->reviewAwayPeriod($period, $mgr, StaffPresencePeriod::REVIEW_APPROVED, 'Screenshot verified');
        $boardApproved = $presenceService->listLiveShiftCommandCenter();
        $empRowApproved = collect($boardApproved['rows'])->firstWhere('id', (string) $emp->id);
        $this->assertGreaterThanOrEqual(900, $empRowApproved['on_shift_active_seconds']);

        // 4. Superfone answered call still verifies directly via verifyGapCall
        SuperfoneCall::query()->create([
            'employee_user_id' => $emp->id,
            'direction' => 'outbound',
            'outcome' => 'answered',
            'duration_seconds' => 300,
            'started_at' => $t('12:02:00'),
            'answered_at' => $t('12:02:00'),
            'ended_at' => $t('12:07:00'),
            'customer_phone' => '9900112233',
        ]);

        $reqVerify = \Illuminate\Http\Request::create('/admin/staff-presence/verify-gap-call', 'GET', [
            'period_id' => $periodId,
        ]);
        $reqVerify->setUserResolver(fn () => $emp);
        $verifyData = $controller->verifyGapCall($reqVerify)->getData(true)['data'];
        $this->assertTrue($verifyData['verified']);
        $this->assertFalse($verifyData['fully_covered']);
        $this->assertCount(1, $verifyData['matched_calls']);

        Carbon::setTestNow();
    }

    public function test_engagement_telemetry_detects_mouse_jiggler_tab_ping_pong_and_idle_gaming(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        $faker = $this->makeEmployee('Fake Active', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $faker->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $presence = app(StaffPresenceService::class);

        // Simulate 2 heartbeats in the 10:00 bucket with mouse-only jiggle + tab flips + near-cutoff resets
        Carbon::setTestNow($t('10:04:00'));
        $presence->heartbeat($faker, 'Dashboard', [
            'visibility' => 'visible',
            'idle_seconds' => 10,
            'url_path' => '/admin/dashboard',
            'interval_seconds' => 60,
            'mouse_moves' => 25,
            'mouse_distance_px' => 900,
            'meaningful_clicks' => 0,
            'keystrokes' => 0,
            'tab_switches' => 5,
            'same_url_seconds' => 600,
            'near_cutoff_resets' => 1,
        ]);

        Carbon::setTestNow($t('10:09:00'));
        $presence->heartbeat($faker->fresh(), 'Dashboard', [
            'visibility' => 'visible',
            'idle_seconds' => 5,
            'url_path' => '/admin/dashboard',
            'interval_seconds' => 60,
            'mouse_moves' => 30,
            'mouse_distance_px' => 1100,
            'meaningful_clicks' => 0,
            'keystrokes' => 0,
            'tab_switches' => 4,
            'same_url_seconds' => 960,
            'near_cutoff_resets' => 1,
        ]);

        // Verify rollup into single 10:00 bucket
        $bucket = \Modules\AdminModule\Entities\StaffEngagementBucket::query()
            ->where('user_id', $faker->id)
            ->first();
        $this->assertNotNull($bucket);
        $this->assertSame(55, $bucket->mouse_moves);
        $this->assertSame(9, $bucket->tab_switches);
        $this->assertSame(2, $bucket->near_cutoff_resets);
        $this->assertSame(960, $bucket->max_same_url_seconds);

        // Seed 3 full ghost-online 15-min windows (45m total) with mouse jiggles + tab ping-pong, 0 work
        $bucket->update(['online_seconds' => 900]);
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
            'user_id' => $faker->id,
            'bucket_start' => $t('10:15:00'),
            'shift_context' => 'on_shift',
            'online_seconds' => 900,
            'mouse_moves' => 40,
            'meaningful_clicks' => 0,
            'keystrokes' => 0,
            'tab_switches' => 8,
            'max_same_url_seconds' => 1800,
            'near_cutoff_resets' => 2,
            'urls_seen' => ['/admin/dashboard'],
            'last_url_path' => '/admin/dashboard',
        ]);
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
            'user_id' => $faker->id,
            'bucket_start' => $t('10:30:00'),
            'shift_context' => 'on_shift',
            'online_seconds' => 900,
            'mouse_moves' => 35,
            'meaningful_clicks' => 1,
            'keystrokes' => 0,
            'tab_switches' => 7,
            'max_same_url_seconds' => 2700,
            'near_cutoff_resets' => 1,
            'urls_seen' => ['/admin/dashboard'],
            'last_url_path' => '/admin/dashboard',
        ]);

        Carbon::setTestNow($t('11:00:00'));

        // Timeline builds aligned 100% engagement track + pattern flags + anomaly feed entries
        $timeline = app(EmployeeDayTimelineService::class)->build($faker->fresh(), Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE));
        $eng = $timeline['engagement'];

        $this->assertTrue($eng['has_anomaly']);
        $this->assertSame(0, $eng['engagement_score']);
        $this->assertSame(2700, $eng['ghost_online_seconds']);
        $patternKeys = array_column($eng['patterns'], 'key');
        $this->assertContains(\Modules\AdminModule\Entities\StaffEngagementBucket::PATTERN_MOUSE_JIGGLER, $patternKeys);
        $this->assertContains(\Modules\AdminModule\Entities\StaffEngagementBucket::PATTERN_TAB_PING_PONG, $patternKeys);
        $this->assertContains(\Modules\AdminModule\Entities\StaffEngagementBucket::PATTERN_IDLE_CUTOFF_GAMING, $patternKeys);
        $this->assertContains(\Modules\AdminModule\Entities\StaffEngagementBucket::PATTERN_PARKED_SCREEN, $patternKeys);

        $engSlotWidth = array_sum(array_column($timeline['engagement_slots'], 'width_pct'));
        $this->assertEqualsWithDelta(100.0, $engSlotWidth, 0.5);

        $anomalyFeed = array_values(array_filter($timeline['feed'], fn ($item) => in_array('anomaly', $item['tags'] ?? [], true)));
        $this->assertCount(3, $anomalyFeed);

        // Live Shift Command Center surfaces Low Engagement + primary pattern
        $board = $presence->listLiveShiftCommandCenter();
        $this->assertSame(1, $board['summary']['low_engagement']);
        $row = collect($board['rows'])->firstWhere('id', (string) $faker->id);
        $this->assertTrue($row['has_engagement_anomaly']);
        $this->assertSame(0, $row['engagement_score']);
        $this->assertNotNull($row['primary_pattern']);

        // Watchdog raises ghost_online alert once and deduplicates on repeat run
        $watchdog = app(\Modules\AdminModule\Services\StaffShiftWatchdogService::class);
        $first = $watchdog->run();
        $this->assertSame(1, $first['ghost_online_alerts']);
        $second = $watchdog->run();
        $this->assertSame(0, $second['ghost_online_alerts']);

        Carbon::setTestNow();
    }

    public function test_real_work_and_active_calls_score_high_without_false_positives(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        $worker = $this->makeEmployee('Real Worker', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $worker->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        // Bucket 1 (10:00–10:15): Online 15m + saved a lead follow-up (even with tab flips) => productive
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
            'user_id' => $worker->id,
            'bucket_start' => $t('10:00:00'),
            'shift_context' => 'on_shift',
            'online_seconds' => 900,
            'mouse_moves' => 45,
            'meaningful_clicks' => 12,
            'keystrokes' => 140,
            'tab_switches' => 6,
            'urls_seen' => ['/admin/lead/101', '/admin/social-inbox'],
            'last_url_path' => '/admin/lead/101',
        ]);
        \Illuminate\Support\Facades\DB::table('lead_followups')->insert([
            'lead_id' => 101,
            'created_by' => $worker->id,
            'remarks' => 'Confirmed technician slot',
            'created_at' => $t('10:06:00'),
            'updated_at' => $t('10:06:00'),
        ]);

        // Bucket 2 (10:15–10:30): Online 15m with 0 clicks/keys BUT on a verified Superfone call => productive (no false positive!)
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
            'user_id' => $worker->id,
            'bucket_start' => $t('10:15:00'),
            'shift_context' => 'on_shift',
            'online_seconds' => 900,
            'mouse_moves' => 20,
            'meaningful_clicks' => 0,
            'keystrokes' => 0,
            'tab_switches' => 0,
            'max_same_url_seconds' => 900,
            'urls_seen' => ['/admin/lead/101'],
            'last_url_path' => '/admin/lead/101',
        ]);
        SuperfoneCall::query()->create([
            'employee_user_id' => $worker->id,
            'direction' => 'INBOUND',
            'outcome' => 'answered',
            'duration_seconds' => 420,
            'started_at' => $t('10:17:00'),
            'answered_at' => $t('10:17:00'),
            'ended_at' => $t('10:24:00'),
            'customer_phone' => '9876543210',
        ]);

        Carbon::setTestNow($t('11:00:00'));

        $timeline = app(EmployeeDayTimelineService::class)->build($worker->fresh(), Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE));
        $eng = $timeline['engagement'];

        $this->assertFalse($eng['has_anomaly']);
        $this->assertSame(100, $eng['engagement_score']);
        $this->assertSame(0, $eng['ghost_online_seconds']);
        $this->assertEmpty($eng['patterns']);
        $this->assertGreaterThanOrEqual(2, $eng['work_actions']);

        Carbon::setTestNow();
    }

    public function test_device_resolver_catches_phone_desktop_site_spoof_without_false_positives(): void
    {
        $deviceService = app(\Modules\AdminModule\Services\StaffDeviceService::class);

        // Phone with Chrome "Request Desktop Site" enabled: Desktop UA + 980px viewport,
        // but hardware signals show coarse touch pointer, no hover, 390px physical screen.
        $spoofed = $deviceService->resolveDevice(null, [
            'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36',
            'device_type' => 'desktop',
            'is_coarse_pointer' => true,
            'has_hover' => false,
            'max_touch_points' => 5,
            'screen_min_px' => 390,
            'viewport_width' => 980,
        ]);

        $this->assertSame('mobile', $spoofed['device_type']);
        $this->assertTrue($spoofed['is_desktop_mode_spoof']);
        $this->assertStringContainsString('Desktop Mode', $spoofed['device_label']);

        // Resized narrow laptop window (700px wide) with mouse pointer + hover + 0 touch points => stays desktop!
        $narrowLaptop = $deviceService->resolveDevice(null, [
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36',
            'device_type' => 'desktop',
            'is_coarse_pointer' => false,
            'has_hover' => true,
            'max_touch_points' => 0,
            'screen_min_px' => 900,
            'viewport_width' => 700,
        ]);

        $this->assertSame('desktop', $narrowLaptop['device_type']);
        $this->assertFalse($narrowLaptop['is_desktop_mode_spoof']);
        $this->assertSame('macOS · Chrome', $narrowLaptop['device_label']);
    }

    public function test_concurrent_devices_and_laptop_vs_phone_time_split_with_single_device_logout(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        $emp = $this->makeEmployee('Dual Device', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $presence = app(StaffPresenceService::class);

        // 10:00:00 — Laptop + Phone both heartbeat
        Carbon::setTestNow($t('10:00:00'));
        $presence->heartbeat($emp, 'Dashboard', [
            'device_key' => 'laptop-key-1',
            'session_id' => 'sess-laptop',
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/126.0 Safari/537.36',
            'is_coarse_pointer' => false,
            'has_hover' => true,
            'max_touch_points' => 0,
            'screen_min_px' => 900,
            'viewport_width' => 1440,
            'interval_seconds' => 45,
        ]);
        $presence->heartbeat($emp->fresh(), 'Leads', [
            'device_key' => 'phone-key-1',
            'session_id' => 'sess-phone',
            'user_agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari/537.36 Chrome/126.0',
            'is_coarse_pointer' => true,
            'has_hover' => false,
            'max_touch_points' => 5,
            'screen_min_px' => 412,
            'viewport_width' => 412,
            'interval_seconds' => 45,
        ]);

        // 10:00:45 — Both devices send a second heartbeat (45s later)
        Carbon::setTestNow($t('10:00:45'));
        $presence->heartbeat($emp->fresh(), 'Dashboard', [
            'device_key' => 'laptop-key-1',
            'session_id' => 'sess-laptop',
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/126.0 Safari/537.36',
            'is_coarse_pointer' => false,
            'has_hover' => true,
            'max_touch_points' => 0,
            'screen_min_px' => 900,
            'viewport_width' => 1440,
            'interval_seconds' => 45,
        ]);
        $presence->heartbeat($emp->fresh(), 'Leads', [
            'device_key' => 'phone-key-1',
            'session_id' => 'sess-phone',
            'user_agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari/537.36 Chrome/126.0',
            'is_coarse_pointer' => true,
            'has_hover' => false,
            'max_touch_points' => 5,
            'screen_min_px' => 412,
            'viewport_width' => 412,
            'interval_seconds' => 45,
        ]);

        // Live Shift Board must show 2 active devices (Laptop + Phone) and 90s each
        $board = $presence->listLiveShiftCommandCenter(Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE));
        $row = collect($board['rows'])->firstWhere('id', (string) $emp->id);
        $this->assertNotNull($row);
        $this->assertSame(2, $row['active_devices_count']);
        $this->assertSame(1, $row['active_desktop_count']);
        $this->assertSame(1, $row['active_mobile_count']);
        $this->assertSame('Laptop + Phone', $row['active_devices_label']);
        $this->assertFalse($row['is_mobile_only_now']);
        $this->assertSame(90, $row['desktop_seconds']);
        $this->assertSame(90, $row['mobile_seconds']);

        // Logging out from Phone leaves Laptop still online and drops active device count to 1
        Carbon::setTestNow($t('10:01:00'));
        $presence->markOffline($emp->fresh(), 'logout', '127.0.0.1', 'mobile', 'sess-phone');

        $this->assertSame(StaffPresenceService::STATUS_ONLINE, $presence->resolveDisplayStatus($emp->fresh()));
        $devSummary = app(\Modules\AdminModule\Services\StaffDeviceService::class)->activeDevicesSummaryForUser($emp->fresh(), $t('10:01:00'));
        $this->assertSame(1, $devSummary['active_count']);
        $this->assertSame('Laptop', $devSummary['summary_label']);

        Carbon::setTestNow();
    }

    public function test_mobile_only_shift_alerts_manager_and_super_admin_once(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        $admin = $this->makeEmployee('Super Admin', 'super-admin');
        $manager = $this->makeEmployee('Team Lead', 'admin-employee');
        $phoneEmp = $this->makeEmployee('Phone Worker', 'admin-employee');

        PeopleProfile::query()->create([
            'user_id' => $phoneEmp->id,
            'department' => 'Support',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'manager_id' => $manager->id,
            'week_off_override' => ['sun'],
        ]);

        $presence = app(StaffPresenceService::class);

        // Phone-only login & heartbeat with Desktop Site spoof active
        Carbon::setTestNow($t('10:20:00'));
        $presence->heartbeat($phoneEmp, 'Dashboard', [
            'device_key' => 'phone-only-1',
            'session_id' => 'sess-phone-only',
            'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36',
            'is_coarse_pointer' => true,
            'has_hover' => false,
            'max_touch_points' => 5,
            'screen_min_px' => 390,
            'viewport_width' => 980,
            'interval_seconds' => 60,
            'touch_events' => 4,
            'dead_clicks' => 4,
            'meaningful_clicks' => 0,
        ]);

        // Seed 20m of on-shift phone time (0m laptop) + spoof hits so threshold (15m) is crossed
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()
            ->where('user_id', $phoneEmp->id)
            ->update([
                'online_seconds' => 900,
                'mobile_seconds' => 900,
                'desktop_seconds' => 0,
                'desktop_mode_spoof_hits' => 3,
            ]);
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
            'user_id' => $phoneEmp->id,
            'bucket_start' => $t('10:00:00'),
            'shift_context' => 'on_shift',
            'online_seconds' => 300,
            'mobile_seconds' => 300,
            'desktop_seconds' => 0,
            'touch_events' => 8,
            'desktop_mode_spoof_hits' => 2,
            'urls_seen' => ['/admin/dashboard'],
            'last_url_path' => '/admin/dashboard',
        ]);

        // Live Shift Board surfaces mobile_on_shift, active device count, phone time, and spoof flag
        $board = $presence->listLiveShiftCommandCenter(Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE));
        $this->assertSame(1, $board['summary']['mobile_on_shift']);
        $row = collect($board['rows'])->firstWhere('id', (string) $phoneEmp->id);
        $this->assertTrue($row['is_mobile_only_now']);
        $this->assertTrue($row['has_desktop_mode_spoof']);
        $this->assertSame(1, $row['active_devices_count']);
        $this->assertSame(1200, $row['mobile_seconds']);
        $this->assertSame(0, $row['desktop_seconds']);

        // Timeline exposes Laptop vs. Phone KPIs, active_devices, and detected patterns
        app(StaffActivityTracker::class)->logLeadView($phoneEmp, 501, '9876543210', '/admin/lead/501', ['device' => 'mobile']);
        $timeline = app(EmployeeDayTimelineService::class)->build($phoneEmp->fresh(), Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE));
        $this->assertSame(1, $timeline['active_devices']['active_count']);
        $this->assertSame('0m', $timeline['kpis']['desktop_time']);
        $this->assertSame('20m', $timeline['kpis']['mobile_time']);
        $this->assertGreaterThanOrEqual(1, $timeline['feed_device_counts']['mobile']);
        $leadViewItem = collect($timeline['feed'])->first(fn (array $item) => str_contains($item['html'], 'Lead #501'));
        $this->assertNotNull($leadViewItem);
        $this->assertSame('mobile', $leadViewItem['device']);
        $this->assertSame('Phone', $leadViewItem['device_label']);
        $this->assertContains('device_mobile', $leadViewItem['tags']);
        $patternKeys = collect($timeline['engagement']['patterns'])->pluck('key')->all();
        $this->assertContains(\Modules\AdminModule\Entities\StaffEngagementBucket::PATTERN_MOBILE_ONLY_SHIFT, $patternKeys);
        $this->assertContains(\Modules\AdminModule\Entities\StaffEngagementBucket::PATTERN_MOBILE_DESKTOP_SPOOF, $patternKeys);

        // Watchdog alerts Manager + Super Admin once and deduplicates on second run
        $watchdog = app(\Modules\AdminModule\Services\StaffShiftWatchdogService::class);
        $first = $watchdog->run();
        $this->assertSame(1, $first['mobile_shift_alerts']);

        $second = $watchdog->run();
        $this->assertSame(0, $second['mobile_shift_alerts']);

        $alertRow = \Modules\AdminModule\Entities\StaffShiftAlert::query()
            ->where('user_id', $phoneEmp->id)
            ->where('alert_type', \Modules\AdminModule\Entities\StaffShiftAlert::TYPE_MOBILE_SHIFT)
            ->first();
        $this->assertNotNull($alertRow);
        $this->assertTrue((bool) ($alertRow->meta['is_desktop_mode_spoof'] ?? false));

        // Clean self-view (includeManagerDiagnostics: false) hides Ghost/Device/Spoof diagnostics from regular staff
        $selfTimeline = app(EmployeeDayTimelineService::class)->build(
            $phoneEmp->fresh(),
            Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE),
            includeManagerDiagnostics: false
        );
        $this->assertEmpty($selfTimeline['engagement_slots']);
        $this->assertEmpty($selfTimeline['engagement']['patterns']);
        $this->assertSame(0, $selfTimeline['active_devices']['active_count']);
        $this->assertSame(0, $selfTimeline['feed_device_counts']['mobile']);
        $selfLeadItem = collect($selfTimeline['feed'])->first(fn (array $item) => str_contains($item['html'], 'Lead #501'));
        $this->assertNotNull($selfLeadItem);
        $this->assertNull($selfLeadItem['device']);
        $this->assertNull($selfLeadItem['device_label']);
        $this->assertNotContains('device_mobile', $selfLeadItem['tags']);
        foreach ($selfTimeline['feed'] as $item) {
            $this->assertNotContains('anomaly', $item['tags']);
        }

        // Authorization helper allows Super Admin & Managers, denies regular employee
        $this->assertTrue($presence->canManageAllStaffActivity($admin));
        $this->assertTrue($presence->canManageAllStaffActivity($manager));
        $this->assertFalse($presence->canManageAllStaffActivity($phoneEmp));

        // StaffPresenceController endpoints reject regular employee with 403
        $presenceController = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffPresenceController::class);
        foreach (['list', 'historyDates', 'history'] as $method) {
            $req = \Illuminate\Http\Request::create('/admin/staff-presence/'.$method, 'GET', ['date' => '2026-12-28']);
            $req->setUserResolver(fn () => $phoneEmp);
            $status = null;
            try {
                $presenceController->{$method}($req);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $status = $e->getStatusCode();
            }
            $this->assertSame(403, $status, "Expected 403 on StaffPresenceController::{$method} for regular employee");
        }

        // Manager can access StaffPresenceController::list
        $mgrReq = \Illuminate\Http\Request::create('/admin/staff-presence/list', 'GET');
        $mgrReq->setUserResolver(fn () => $manager);
        $mgrResp = $presenceController->list($mgrReq);
        $this->assertSame(200, $mgrResp->getStatusCode());

        Carbon::setTestNow();
    }

    public function test_breaks_require_manager_approval_cap_compliance_and_trigger_overdue_watchdog(): void
    {
        if (! Schema::hasTable('user_notifications')) {
            Schema::create('user_notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('user_id');
                $table->string('type', 60);
                $table->string('category', 60)->nullable();
                $table->string('title', 255);
                $table->text('body')->nullable();
                $table->string('action_url', 255)->nullable();
                $table->string('reference_type', 100)->nullable();
                $table->string('reference_id', 255)->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        $admin = $this->makeEmployee('Super Admin', 'super-admin');
        $manager = $this->makeEmployee('Ops Manager', 'admin-employee');
        $emp = $this->makeEmployee('Break Abuser', 'admin-employee');

        $tpl = PeopleShiftTemplate::query()->create([
            'name' => 'Day Shift',
            'start_time' => '09:00',
            'end_time' => '17:00',
            'grace_minutes' => 10,
            'max_break_minutes' => 45,
        ]);

        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'shift_template_id' => $tpl->id,
            'department' => 'Leads',
            'require_panel_login' => true,
            'manager_id' => $manager->id,
            'week_off_override' => ['sun'],
        ]);

        $presence = app(StaffPresenceService::class);

        // 09:00–12:00 Online (3h)
        Carbon::setTestNow($t('09:00:00'));
        $presence->markOnlineOnLogin($emp, '127.0.0.1', 'desktop');

        // 12:00 switches to On Break (expected 15m, tea_break) => MUST be pending review & notify manager + super-admin
        Carbon::setTestNow($t('12:00:00'));
        $presence->setStatus($emp->fresh(), StaffPresenceService::STATUS_ON_BREAK, 'tea_break', 'Quick tea', 15, '127.0.0.1', 'desktop');

        $breakPeriod = StaffPresencePeriod::query()
            ->where('user_id', $emp->id)
            ->where('status', StaffPresenceService::STATUS_ON_BREAK)
            ->first();
        $this->assertNotNull($breakPeriod);
        $this->assertSame(StaffPresencePeriod::REVIEW_PENDING, $breakPeriod->review_status);
        $this->assertNotNull($breakPeriod->explained_at);

        // Both manager and super-admin received break approval inbox notification
        $notifiedIds = \Modules\AdminModule\Entities\UserNotification::query()
            ->where('reference_type', 'staff_break_approval')
            ->where('reference_id', (string) $breakPeriod->id)
            ->pluck('user_id')
            ->all();
        $this->assertContains((string) $manager->id, $notifiedIds);
        $this->assertContains((string) $admin->id, $notifiedIds);

        // Simulate employee staying On Break for 5 hours (12:00–17:00) with heartbeat keeping last_seen_at fresh
        Carbon::setTestNow($t('17:00:00'));
        $emp->update(['last_seen_at' => $t('16:59:30')]);

        // Shift compliance MUST cap break deduction at max_break_minutes (45m), NOT give 100%:
        // 3h active / (8h shift - 45m allowed break) = 180 / 435 = 41%
        $day = Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE);
        $timeline = app(EmployeeDayTimelineService::class)->build($emp->fresh(), $day, includeManagerDiagnostics: true);
        $this->assertSame('41%', $timeline['kpis']['compliance_pct']);
        $this->assertTrue($timeline['kpis']['is_break_over_budget']);
        $this->assertSame(255 * 60, $timeline['kpis']['break_over_seconds']); // 5h - 45m = 4h 15m over

        // Break segment & feed row are reviewable by manager
        $breakSeg = collect($timeline['segments'])->firstWhere('css', 'seg-break');
        $this->assertNotNull($breakSeg);
        $this->assertTrue($breakSeg['can_review']);
        $this->assertTrue($breakSeg['needs_review']);

        $breakFeed = collect($timeline['feed'])->firstWhere('period_id', (string) $breakPeriod->id);
        $this->assertNotNull($breakFeed);
        $this->assertTrue($breakFeed['can_review']);

        // Live Shift Board reports pending review + over-budget break
        $board = $presence->listLiveShiftCommandCenter($day);
        $row = collect($board['rows'])->firstWhere('id', (string) $emp->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['is_break_over_budget']);
        $this->assertSame(1, $row['pending_away_reviews']);

        // Watchdog triggers both overdue break nudge & manager escalation once, then deduplicates
        $watchdog = app(\Modules\AdminModule\Services\StaffShiftWatchdogService::class);
        $first = $watchdog->run();
        $this->assertSame(2, $first['break_overdue_alerts']); // 1 nudge + 1 escalation

        $second = $watchdog->run();
        $this->assertSame(0, $second['break_overdue_alerts']);

        // If manager flags the break, 0m is deducted from compliance: 180 / 480 = 38%
        $presence->reviewAwayPeriod($breakPeriod, $manager, StaffPresencePeriod::REVIEW_FLAGGED, 'Unapproved 5h break');
        $timelineAfterFlag = app(EmployeeDayTimelineService::class)->build($emp->fresh(), $day, includeManagerDiagnostics: true);
        $this->assertSame('38%', $timelineAfterFlag['kpis']['compliance_pct']);

        Carbon::setTestNow();
    }

    public function test_manual_status_only_allows_break_reasons_and_rejects_busy(): void
    {
        $emp = $this->makeEmployee('Break Policy Staff', 'admin-employee');
        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffPresenceController::class);

        // Missing/empty reason must be rejected for on_break (reason is mandatory)
        $reqEmptyReason = \Illuminate\Http\Request::create('/admin/staff-presence/status', 'POST', [
            'status' => StaffPresenceService::STATUS_ON_BREAK,
            'reason_category' => '',
            'expected_minutes' => 15,
        ]);
        $reqEmptyReason->setUserResolver(fn () => $emp);
        $respEmpty = $controller->updateStatus($reqEmptyReason);
        $this->assertSame(422, $respEmpty->getStatusCode());

        // Working reason like "meeting" must be rejected for on_break
        $reqWorkingReason = \Illuminate\Http\Request::create('/admin/staff-presence/status', 'POST', [
            'status' => StaffPresenceService::STATUS_ON_BREAK,
            'reason_category' => 'meeting',
            'expected_minutes' => 15,
        ]);
        $reqWorkingReason->setUserResolver(fn () => $emp);
        $respWorking = $controller->updateStatus($reqWorkingReason);
        $this->assertSame(422, $respWorking->getStatusCode());

        // "away" (Busy) must be rejected as a manual status
        $reqBusy = \Illuminate\Http\Request::create('/admin/staff-presence/status', 'POST', [
            'status' => StaffPresenceService::STATUS_AWAY,
            'reason_category' => 'meeting',
            'expected_minutes' => 15,
        ]);
        $reqBusy->setUserResolver(fn () => $emp);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            $controller->updateStatus($reqBusy);
        } finally {
            // Valid break reason with custom hour-based duration (90m = 1.5 hrs) succeeds
            $reqValidBreak = \Illuminate\Http\Request::create('/admin/staff-presence/status', 'POST', [
                'status' => StaffPresenceService::STATUS_ON_BREAK,
                'reason_category' => 'lunch_break',
                'reason_note' => 'Lunch outside',
                'expected_minutes' => 90,
            ]);
            $reqValidBreak->setUserResolver(fn () => $emp->fresh());
            $respValid = $controller->updateStatus($reqValidBreak);
            $this->assertSame(200, $respValid->getStatusCode());

            $period = StaffPresencePeriod::query()
                ->where('user_id', $emp->id)
                ->where('status', StaffPresenceService::STATUS_ON_BREAK)
                ->latest('started_at')
                ->first();
            $this->assertNotNull($period);
            $this->assertSame('lunch_break', $period->reason_category);
            $this->assertSame(90, (int) $period->expected_minutes);
        }
    }

    public function test_away_modal_snooze_is_server_tracked_one_time_two_minutes_and_respects_setting(): void
    {
        \Illuminate\Support\Facades\Cache::flush();

        $emp = $this->makeEmployee('Snooze Tester', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('11:30:00'));

        // Create an unexplained 10-min offline gap
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('11:00:00'),
            'ended_at' => $t('11:10:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffPresenceController::class);

        // 1. When setting away_modal_allow_snooze is OFF, snooze is disallowed and rejected with 422
        StaffShiftSetting::query()->first()->update(['away_modal_allow_snooze' => false]);
        app(EmployeeShiftService::class)->clearCache();
        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffPresenceController::class);

        $reqPendingOff = \Illuminate\Http\Request::create('/admin/staff-presence/pending-away', 'GET');
        $reqPendingOff->setUserResolver(fn () => $emp);
        $dataOff = $controller->pendingAway($reqPendingOff)->getData(true)['data'];
        $this->assertFalse($dataOff['allow_snooze']);
        $this->assertFalse($dataOff['away_snooze']['can_snooze']);

        $reqSnoozeOff = \Illuminate\Http\Request::create('/admin/staff-presence/snooze-away', 'POST');
        $reqSnoozeOff->setUserResolver(fn () => $emp);
        $resSnoozeOff = $controller->snoozeAway($reqSnoozeOff);
        $this->assertSame(422, $resSnoozeOff->getStatusCode());
        $this->assertSame('disabled', $resSnoozeOff->getData(true)['code'] ?? null);

        // 2. When setting away_modal_allow_snooze is ON, user gets exactly 1x 2-min (120s) snooze
        StaffShiftSetting::query()->first()->update(['away_modal_allow_snooze' => true]);
        app(EmployeeShiftService::class)->clearCache();
        $controller = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffPresenceController::class);

        $dataBefore = $controller->pendingAway($reqPendingOff)->getData(true)['data'];
        $this->assertTrue($dataBefore['allow_snooze']);
        $this->assertTrue($dataBefore['away_snooze']['can_snooze']);
        $this->assertSame(0, $dataBefore['away_snooze']['snooze_remaining_seconds']);

        $resSnooze1 = $controller->snoozeAway($reqSnoozeOff);
        $this->assertSame(200, $resSnooze1->getStatusCode());
        $snoozeState1 = $resSnooze1->getData(true)['data']['away_snooze'];
        $this->assertFalse($snoozeState1['can_snooze']);
        $this->assertSame(120, $snoozeState1['snooze_remaining_seconds']);

        // 3. After 2 minutes elapse, snooze expires and cannot be used a second time for the same gap
        Carbon::setTestNow($t('11:32:05'));
        $dataAfter = $controller->pendingAway($reqPendingOff)->getData(true)['data'];
        $this->assertFalse($dataAfter['allow_snooze']);
        $this->assertFalse($dataAfter['away_snooze']['can_snooze']);
        $this->assertSame(0, $dataAfter['away_snooze']['snooze_remaining_seconds']);
        $this->assertTrue($dataAfter['away_snooze']['snooze_used']);

        $resSnooze2 = $controller->snoozeAway($reqSnoozeOff);
        $this->assertSame(422, $resSnooze2->getStatusCode());
        $this->assertSame('already_used', $resSnooze2->getData(true)['code'] ?? null);

        // 4. A brand-new offline gap later gets its own 1x 2-min snooze
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('11:20:00'),
            'ended_at' => $t('11:28:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        $dataNewGap = $controller->pendingAway($reqPendingOff)->getData(true)['data'];
        $this->assertTrue($dataNewGap['away_snooze']['can_snooze']);

        Carbon::setTestNow();
    }

    public function test_training_page_cap_and_single_action_gaming_downgrade(): void
    {
        $emp = $this->makeEmployee('Gaming Auditor', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('12:00:00'));

        // Issue #4: 3 consecutive /admin/training buckets with active scrolling:
        // First 2 get STATE_BROWSING; 3rd exceeds the 2-bucket (30m) cap.
        // 4th bucket sits on /admin/training with 0 scrolls/clicks/keys -> STATE_GHOST_ONLINE (parked_page)
        foreach ([
            ['10:00:00', 5, 900],
            ['10:15:00', 4, 900],
            ['10:30:00', 4, 900],
            ['10:45:00', 0, 900],
        ] as [$bTime, $scrolls, $sameUrlSec]) {
            \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
                'user_id' => $emp->id,
                'bucket_start' => $t($bTime),
                'shift_context' => 'on_shift',
                'online_seconds' => 720,
                'desktop_seconds' => 720,
                'scrolls' => $scrolls,
                'max_same_url_seconds' => $sameUrlSec,
                'urls_seen' => ['/admin/training/lesson-1'],
                'last_url_path' => '/admin/training/lesson-1',
            ]);
        }

        // Issue #7: 11:00 bucket has 1 work action, but 12 min online + blatant mouse jiggle & idle-cutoff resets + 0 views/keys
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
            'user_id' => $emp->id,
            'bucket_start' => $t('11:00:00'),
            'shift_context' => 'on_shift',
            'online_seconds' => 720,
            'desktop_seconds' => 720,
            'mouse_moves' => 25,
            'meaningful_clicks' => 1,
            'keystrokes' => 0,
            'near_cutoff_resets' => 2,
            'urls_seen' => ['/admin/dashboard'],
            'last_url_path' => '/admin/dashboard',
        ]);
        \Illuminate\Support\Facades\DB::table('lead_followups')->insert([
            'lead_id' => 99,
            'followup_at' => $t('11:05:00'),
            'contact_channel' => 'whatsapp',
            'created_by' => $emp->id,
            'created_at' => $t('11:05:00'),
            'updated_at' => $t('11:05:00'),
        ]);

        $day = Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE);
        $shift = app(EmployeeShiftService::class)->resolveShiftForUser($emp, $day);
        $analysis = app(\Modules\AdminModule\Services\StaffEngagementService::class)->analyzeDayForUser(
            $emp,
            $day->copy()->startOfDay(),
            Carbon::parse('2026-12-28 12:00:00', EmployeeShiftService::TIMEZONE),
            $shift
        );

        $byTime = [];
        foreach ($analysis['buckets'] as $b) {
            $byTime[Carbon::createFromTimestamp($b['start_ts'], EmployeeShiftService::TIMEZONE)->format('H:i')] = $b;
        }

        // First 2 active-scroll training buckets = browsing; 3rd capped out; 4th zero-scroll parked = ghost_online
        $this->assertSame(\Modules\AdminModule\Entities\StaffEngagementBucket::STATE_BROWSING, $byTime['10:00']['state']);
        $this->assertSame(\Modules\AdminModule\Entities\StaffEngagementBucket::STATE_BROWSING, $byTime['10:15']['state']);
        $this->assertNotSame(\Modules\AdminModule\Entities\StaffEngagementBucket::STATE_BROWSING, $byTime['10:30']['state']);
        $this->assertSame(\Modules\AdminModule\Entities\StaffEngagementBucket::STATE_GHOST_ONLINE, $byTime['10:45']['state']);
        $this->assertContains('parked_page', $byTime['10:45']['flags']);

        // Issue #7: 11:00 bucket downgraded from productive to low_signal and preserves gaming flags
        $this->assertSame(\Modules\AdminModule\Entities\StaffEngagementBucket::STATE_LOW_SIGNAL, $byTime['11:00']['state']);
        $this->assertContains('mouse_jiggle', $byTime['11:00']['flags']);
        $this->assertContains('idle_cutoff_gaming', $byTime['11:00']['flags']);

        Carbon::setTestNow();
    }

    public function test_server_delta_prevents_heartbeat_inflation_and_multi_device_status_and_idle_laptop_rules(): void
    {
        $emp = $this->makeEmployee('Multi Device', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        $presence = app(StaffPresenceService::class);
        $devices = app(\Modules\AdminModule\Services\StaffDeviceService::class);

        // Issue #6: Laptop sends 2 rapid heartbeats 3 seconds apart, each spoofing interval_seconds=120
        Carbon::setTestNow($t('10:00:00'));
        $presence->heartbeat($emp, 'Leads', [
            'device_key' => 'laptop-1',
            'device_type' => 'desktop',
            'visibility' => 'visible',
            'idle_seconds' => 0,
            'interval_seconds' => 120,
        ]);

        Carbon::setTestNow($t('10:00:03'));
        $presence->heartbeat($emp->fresh(), 'Leads', [
            'device_key' => 'laptop-1',
            'device_type' => 'desktop',
            'visibility' => 'visible',
            'idle_seconds' => 0,
            'interval_seconds' => 120,
        ]);

        $bucket = \Modules\AdminModule\Entities\StaffEngagementBucket::query()
            ->where('user_id', $emp->id)
            ->first();
        // First ping capped at 60s + second ping strictly 3s elapsed = 63s (NOT 240s!)
        $this->assertSame(63, (int) $bucket->online_seconds);

        // Issue #9: Phone sends an IDLE heartbeat 10s later while Laptop is still ONLINE -> user stays ONLINE!
        Carbon::setTestNow($t('10:00:13'));
        $presence->heartbeat($emp->fresh(), 'Dashboard', [
            'device_key' => 'phone-1',
            'device_type' => 'mobile',
            'visibility' => 'visible',
            'idle_seconds' => 600,
            'interval_seconds' => 45,
        ]);
        $this->assertSame(StaffPresenceService::STATUS_ONLINE, $emp->fresh()->staff_presence_status);

        // Issue #5: Now Laptop goes IDLE while Phone is actively ONLINE -> is_mobile_only MUST be true!
        Carbon::setTestNow($t('10:00:40'));
        $presence->heartbeat($emp->fresh(), 'Leads', [
            'device_key' => 'laptop-1',
            'device_type' => 'desktop',
            'visibility' => 'visible',
            'idle_seconds' => 600,
            'interval_seconds' => 27,
        ]);
        Carbon::setTestNow($t('10:00:45'));
        $presence->heartbeat($emp->fresh(), 'Leads', [
            'device_key' => 'phone-1',
            'device_type' => 'mobile',
            'visibility' => 'visible',
            'idle_seconds' => 0,
            'interval_seconds' => 32,
        ]);

        $summary = $devices->activeDevicesSummaryForUser($emp->fresh(), $t('10:00:45'));
        $this->assertTrue($summary['has_desktop']);
        $this->assertFalse($summary['has_active_desktop']);
        $this->assertTrue($summary['is_mobile_only']);

        Carbon::setTestNow();
    }

    public function test_hidden_tab_heartbeat_does_not_override_recent_visible_work_on_same_browser(): void
    {
        $emp = $this->makeEmployee('Tab Worker', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        $presence = app(StaffPresenceService::class);

        Carbon::setTestNow($t('11:00:00'));
        $presence->heartbeat($emp, 'Lead 58', [
            'device_key' => 'browser-1',
            'device_type' => 'desktop',
            'visibility' => 'visible',
            'idle_seconds' => 2,
        ]);
        $this->assertSame(StaffPresenceService::STATUS_ONLINE, $presence->resolveDisplayStatus($emp->fresh()));

        // Previous tab reports hidden a few seconds after the new tab claimed Online.
        Carbon::setTestNow($t('11:00:04'));
        $presence->heartbeat($emp->fresh(), 'Leads', [
            'device_key' => 'browser-1',
            'device_type' => 'desktop',
            'visibility' => 'hidden',
            'idle_seconds' => 6,
        ]);
        $this->assertSame(StaffPresenceService::STATUS_ONLINE, $presence->resolveDisplayStatus($emp->fresh()));

        // After the grace window, a truly hidden browser can move to Background.
        Carbon::setTestNow($t('11:00:20'));
        $presence->heartbeat($emp->fresh(), 'Leads', [
            'device_key' => 'browser-1',
            'device_type' => 'desktop',
            'visibility' => 'hidden',
            'idle_seconds' => 22,
        ]);
        $this->assertSame(StaffPresenceService::STATUS_BACKGROUND, $presence->resolveDisplayStatus($emp->fresh()));

        Carbon::setTestNow();
    }

    public function test_sustained_background_tab_triggers_watchdog_alert(): void
    {
        $emp = $this->makeEmployee('Background Staff', 'admin-employee');
        $mgr = $this->makeEmployee('Shift Mgr', 'super-admin');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
            'manager_id' => $mgr->id,
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('11:30:00'));

        $emp->update([
            'staff_presence_status' => StaffPresenceService::STATUS_BACKGROUND,
            'last_seen_at' => $t('11:29:40'),
        ]);

        // Open background period lasting 20 minutes (>= 15m background_flag_minutes) with 0 work actions
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_BACKGROUND,
            'started_at' => $t('11:10:00'),
            'ended_at' => null,
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        $stats = app(\Modules\AdminModule\Services\StaffShiftWatchdogService::class)->run();
        $this->assertSame(1, $stats['background_tab_alerts']);
        $this->assertTrue(
            \Modules\AdminModule\Entities\StaffShiftAlert::query()
                ->where('user_id', $emp->id)
                ->where('alert_type', \Modules\AdminModule\Entities\StaffShiftAlert::TYPE_BACKGROUND_TAB)
                ->exists()
        );

        Carbon::setTestNow();
    }

    public function test_offline_timeout_minutes_defaults_to_10_and_controls_when_offline_gap_starts(): void
    {
        $emp = $this->makeEmployee('Offline Grace Staff');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        $shiftSvc = app(EmployeeShiftService::class);
        $presence = app(StaffPresenceService::class);

        $shiftSvc->settings()->update(['offline_timeout_minutes' => 10]);
        $shiftSvc->clearCache();
        $this->assertSame(10, (int) $shiftSvc->settings()->offline_timeout_minutes);
        $this->assertSame(600, $presence->offlineThresholdSeconds());

        // Heartbeat at 10:00
        Carbon::setTestNow($t('10:00:00'));
        $presence->heartbeat($emp, 'Dashboard', ['visibility' => 'visible', 'idle_seconds' => 0]);

        // At 10:09 (9 min < 10 min default), user is still online and not swept offline
        Carbon::setTestNow($t('10:09:00'));
        $this->assertSame(StaffPresenceService::STATUS_ONLINE, $presence->resolveDisplayStatus($emp->fresh()));
        $this->assertSame(0, $presence->sweepStaleSessions());

        // At 10:10 (10 min >= 10 min default), sweeper marks offline and backdates offline gap start to last_seen_at (10:00)
        Carbon::setTestNow($t('10:10:00'));
        $this->assertSame(1, $presence->sweepStaleSessions());
        $this->assertSame(StaffPresenceService::STATUS_OFFLINE, $emp->fresh()->staff_presence_status);
        $offlinePeriod = StaffPresencePeriod::query()
            ->where('user_id', $emp->id)
            ->where('status', StaffPresenceService::STATUS_OFFLINE)
            ->where('trigger_source', 'heartbeat_timeout')
            ->latest('started_at')
            ->first();
        $this->assertNotNull($offlinePeriod);
        $this->assertSame($t('10:00:00')->toDateTimeString(), $offlinePeriod->started_at->toDateTimeString());

        // Returning at 10:12 closes the full 12-minute offline gap (10:00 -> 10:12)
        Carbon::setTestNow($t('10:12:00'));
        $presence->heartbeat($emp->fresh(), 'Dashboard', ['visibility' => 'visible', 'idle_seconds' => 0]);
        $this->assertSame(720, (int) $offlinePeriod->fresh()->started_at->diffInSeconds($offlinePeriod->fresh()->ended_at));

        // A closed offline period under 10 min (e.g. 3 min from 10:13 -> 10:16) is ignored across KPIs, Gantt, Feed & Pending Gaps
        $shortOffline = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('10:13:00'),
            'ended_at' => $t('10:16:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'trigger_source' => 'logout',
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $t('10:16:00'),
            'ended_at' => $t('10:21:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'trigger_source' => 'heartbeat',
        ]);

        Carbon::setTestNow($t('10:21:00'));
        $timeline = app(EmployeeDayTimelineService::class)->build($emp->fresh(), Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE));
        $this->assertNull(collect($timeline['segments'])->firstWhere('period_id', (string) $shortOffline->id));
        $this->assertNull(collect($timeline['feed'])->firstWhere('period_id', (string) $shortOffline->id));
        $this->assertNotNull(collect($timeline['segments'])->firstWhere('period_id', (string) $offlinePeriod->id));
        $this->assertNotNull(collect($timeline['feed'])->firstWhere('period_id', (string) $offlinePeriod->id));
        $pendingIds = array_column($presence->pendingAwayGapsForUser($emp->fresh()), 'id');
        $this->assertNotContains((string) $shortOffline->id, $pendingIds);
        $this->assertContains((string) $offlinePeriod->id, $pendingIds);

        // Lower setting to 2 minutes -> offline gap triggers after 2 min and backdates start to 10:22
        $shiftSvc->settings()->update(['offline_timeout_minutes' => 2]);
        $shiftSvc->clearCache();
        $this->assertSame(120, $presence->offlineThresholdSeconds());

        Carbon::setTestNow($t('10:22:00'));
        $presence->heartbeat($emp->fresh(), 'Dashboard', ['visibility' => 'visible', 'idle_seconds' => 0]);

        Carbon::setTestNow($t('10:23:30'));
        $this->assertSame(0, $presence->sweepStaleSessions());

        Carbon::setTestNow($t('10:24:00'));
        $this->assertSame(1, $presence->sweepStaleSessions());
        $secondOffline = StaffPresencePeriod::query()
            ->where('user_id', $emp->id)
            ->where('status', StaffPresenceService::STATUS_OFFLINE)
            ->where('trigger_source', 'heartbeat_timeout')
            ->latest('started_at')
            ->first();
        $this->assertNotNull($secondOffline);
        $this->assertSame($t('10:22:00')->toDateTimeString(), $secondOffline->started_at->toDateTimeString());

        Carbon::setTestNow();
    }

    public function test_timeline_feed_exposes_structured_tabular_columns_and_renders_events_table(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        $emp = $this->makeEmployee('Table Staff', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        // Online + Offline period + Lead View + Lead Follow-up + Answered Call
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $t('09:00:00'),
            'ended_at' => $t('10:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'device_type' => 'desktop',
        ]);
        $awayPeriod = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('10:00:00'),
            'ended_at' => $t('10:12:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'device_type' => 'desktop',
            'reason_category' => 'power_internet',
            'reason_note' => 'Router rebooted',
            'explained_at' => $t('10:13:00'),
            'review_status' => StaffPresencePeriod::REVIEW_PENDING,
        ]);
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $t('09:20:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_VIEW,
            'event_type' => 'lead.viewed',
            'subject_type' => 'lead',
            'subject_id' => '701',
            'dwell_seconds' => 120,
            'meta' => ['device' => 'desktop'],
        ]);
        \Illuminate\Support\Facades\DB::table('lead_followups')->insert([
            'lead_id' => 701,
            'created_by' => $emp->id,
            'remarks' => "Customer asked\nfor evening callback",
            'created_at' => $t('09:25:00'),
            'updated_at' => $t('09:25:00'),
        ]);
        SuperfoneCall::query()->create([
            'direction' => 'OUTBOUND',
            'outcome' => 'answered',
            'duration_seconds' => 75,
            'started_at' => $t('09:21:00'),
            'answered_at' => $t('09:21:00'),
            'ended_at' => $t('09:22:15'),
            'customer_phone' => '+919876500001',
            'customer_phone_digits' => '9876500001',
            'employee_user_id' => $emp->id,
            'lead_id' => 701,
        ]);

        Carbon::setTestNow($t('11:00:00'));

        $timeline = app(EmployeeDayTimelineService::class)->build($emp->fresh(), Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE), includeManagerDiagnostics: true);

        $viewItem = collect($timeline['feed'])->first(fn (array $it) => str_contains($it['html'], 'Lead #701') && ($it['type_label'] ?? '') === 'View');
        $this->assertNotNull($viewItem);
        $this->assertSame('On-Shift', $viewItem['shift_label']);
        $this->assertSame('record_view', $viewItem['action_type']);
        $this->assertSame('Record View', $viewItem['action_type_label']);
        $this->assertTrue($viewItem['has_range']);
        $this->assertSame('09:20 AM', $viewItem['time']);
        $this->assertSame('09:22 AM', $viewItem['end_time']);
        $this->assertSame('09:20 AM – 09:22 AM', $viewItem['time_range_label']);
        $this->assertSame('09:20 – 09:22', $viewItem['time_window']);
        $this->assertSame('2m', $viewItem['duration_label']);
        $this->assertSame('Laptop', $viewItem['device_label']);
        $this->assertStringNotContainsString('(2m)', $viewItem['details_html']);

        $awayItem = collect($timeline['feed'])->firstWhere('period_id', (string) $awayPeriod->id);
        $this->assertNotNull($awayItem);
        $this->assertSame('away_gap', $awayItem['action_type']);
        $this->assertSame('Away Gap', $awayItem['action_type_label']);
        $this->assertSame('Offline', $awayItem['type_label']);
        $this->assertSame('offline', $awayItem['highlight_kind']);
        $this->assertTrue($awayItem['has_range']);
        $this->assertSame('10:00 AM', $awayItem['time']);
        $this->assertSame('10:12 AM', $awayItem['end_time']);
        $this->assertSame('10:00 – 10:12', $awayItem['time_window']);
        $this->assertSame('12m', $awayItem['duration_label']);
        $this->assertTrue($awayItem['can_review']);

        $followupItem = collect($timeline['feed'])->first(fn (array $it) => ($it['type_label'] ?? '') === 'Action');
        $this->assertNotNull($followupItem);
        $this->assertSame('work_action', $followupItem['action_type']);
        $this->assertSame('Work Action', $followupItem['action_type_label']);
        $this->assertFalse($followupItem['has_range']);
        $this->assertNull($followupItem['end_time']);
        $this->assertStringContainsString('Customer asked for evening callback', $followupItem['details_html']);

        $callItem = collect($timeline['feed'])->first(fn (array $it) => ($it['type_label'] ?? '') === 'Call');
        $this->assertNotNull($callItem);
        $this->assertSame('call', $callItem['action_type']);
        $this->assertSame('Call', $callItem['action_type_label']);
        $this->assertTrue($callItem['has_range']);
        $this->assertSame('09:21 AM – 09:22 AM', $callItem['time_range_label']);
        $this->assertSame('1:15', $callItem['duration_label']);

        // Verify Blade template renders structured Activity Log (no vertical timeline rail) with highlighted gaps/breaks/idle
        $bladeSource = file_get_contents(base_path('Modules/AdminModule/Resources/views/admin/staff-activity/timeline.blade.php'));
        $this->assertStringContainsString('<b>Activity Log</b>', $bladeSource);
        $this->assertStringNotContainsString('<b>Activity Timeline</b>', $bladeSource);
        $this->assertStringNotContainsString('sa-tl-rail', $bladeSource);
        $this->assertStringContainsString('<ul class="sa-log-list" id="sa-log-list">', $bladeSource);
        $this->assertStringContainsString('id="sa-log-highlights"', $bladeSource);
        $this->assertStringContainsString('data-hl-filter="hl:offline"', $bladeSource);
        $this->assertStringContainsString('data-hl-filter="hl:break"', $bladeSource);
        $this->assertStringContainsString('data-hl-filter="hl:idle"', $bladeSource);
        $this->assertStringContainsString('class="sa-log-range"', $bladeSource);
        $this->assertStringContainsString('data-start-ts=', $bladeSource);
        $this->assertStringContainsString('data-end-ts=', $bladeSource);
        $this->assertStringContainsString('id="sa-log-sort"', $bladeSource);
        $this->assertStringContainsString('id="sa-filter-search"', $bladeSource);
        $this->assertStringContainsString('id="sa-filter-shift"', $bladeSource);
        $this->assertStringContainsString('id="sa-filter-action-type"', $bladeSource);
        $this->assertStringContainsString('id="sa-filter-device"', $bladeSource);
        $this->assertStringContainsString('id="sa-filter-status"', $bladeSource);
        $this->assertStringContainsString("jQuery(sel).on('change.saFeedFilter', handler)", $bladeSource);
        $styleSource = file_get_contents(base_path('Modules/AdminModule/Resources/views/admin/staff-activity/_styles.blade.php'));
        $this->assertStringContainsString('.sa-scope .sa-events-filters .select2-container', $styleSource);
        $this->assertStringContainsString('width:auto !important', $styleSource);

        // Verify page path formatter strips raw URLs and UUIDs into clean UI labels
        $this->assertSame('Staff Timeline', \Modules\AdminModule\Services\StaffEngagementService::formatPageLabel('/admin/staff-activity/employee/83d493c0-54ad-4670-a163-76891ed7386b'));
        $this->assertSame('Dashboard', \Modules\AdminModule\Services\StaffEngagementService::formatPageLabel('/admin/dashboard'));
        $this->assertSame('Lead #42', \Modules\AdminModule\Services\StaffEngagementService::formatPageLabel('/admin/lead/42'));

        Carbon::setTestNow();
    }

    public function test_activity_log_highlights_breaks_idle_and_hides_offshift_offline_gaps(): void
    {
        // Sunday 2026-12-27 is a week-off day
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-27 '.$time, EmployeeShiftService::TIMEZONE));

        $emp = $this->makeEmployee('Week Off Gap Staff', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        // Overnight unexplained offline block BEFORE active session -> should NOT flood feed
        $overnightOffline = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('02:00:00'),
            'ended_at' => $t('12:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
            'device_type' => 'desktop',
        ]);
        // Explained offline gap outside any scheduled shift -> hidden
        $explainedOffline = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('00:35:00'),
            'ended_at' => $t('00:47:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
            'device_type' => 'desktop',
            'reason_category' => 'phone_call',
            'reason_note' => 'Customer call',
            'explained_at' => $t('00:48:00'),
            'review_status' => StaffPresencePeriod::REVIEW_PENDING,
        ]);
        // Active session: online -> break -> mid-session offline -> idle -> online
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $t('13:00:00'),
            'ended_at' => $t('14:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
            'device_type' => 'desktop',
        ]);
        $breakPeriod = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ON_BREAK,
            'started_at' => $t('14:00:00'),
            'ended_at' => $t('14:15:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
            'device_type' => 'desktop',
            'expected_minutes' => 15,
        ]);
        $midOffline = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $t('14:15:00'),
            'ended_at' => $t('14:35:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
            'device_type' => 'desktop',
        ]);
        $idlePeriod = StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_IDLE,
            'started_at' => $t('14:35:00'),
            'ended_at' => $t('14:42:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
            'device_type' => 'desktop',
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $t('14:42:00'),
            'ended_at' => $t('16:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
            'device_type' => 'desktop',
        ]);

        Carbon::setTestNow($t('17:00:00'));

        $timeline = app(EmployeeDayTimelineService::class)->build($emp->fresh(), Carbon::parse('2026-12-27', EmployeeShiftService::TIMEZONE), includeManagerDiagnostics: true);
        $feed = collect($timeline['feed']);

        $this->assertNull($feed->firstWhere('period_id', (string) $overnightOffline->id));

        $this->assertNull($feed->firstWhere('period_id', (string) $explainedOffline->id));
        $this->assertNull($feed->firstWhere('period_id', (string) $midOffline->id));
        $this->assertCount(0, $feed->where('highlight_kind', 'offline'));

        $extraItems = $feed->where('highlight_kind', 'extra')->values();
        $this->assertCount(2, $extraItems);
        $this->assertSame(3600, $extraItems[0]['duration_seconds']);
        $this->assertSame('Worked Extra', $extraItems[0]['action_type_label']);

        $brkItem = $feed->firstWhere('period_id', (string) $breakPeriod->id);
        $this->assertNotNull($brkItem);
        $this->assertSame('break', $brkItem['highlight_kind']);
        $this->assertSame('15m', $brkItem['duration_label']);

        $idleItem = $feed->firstWhere('period_id', (string) $idlePeriod->id);
        $this->assertNotNull($idleItem);
        $this->assertSame('idle', $idleItem['highlight_kind']);
        $this->assertSame('7m', $idleItem['duration_label']);

        Carbon::setTestNow();
    }

    public function test_offline_gaps_are_clipped_to_shift_windows_and_extra_work_is_shown(): void
    {
        $admin = $this->makeEmployee('Extra Admin', 'super-admin');
        $emp = $this->makeEmployee('Extra Staff', 'admin-employee');
        PeopleProfile::query()->create(['user_id' => $emp->id, 'department' => 'Leads', 'require_panel_login' => true]);

        $days = [];
        foreach (array_keys(\Modules\AdminModule\Entities\PeopleShiftWeeklySchedule::DAYS) as $dk) {
            $days[$dk] = ['is_off' => false, 'slots' => [['start' => '08:00', 'end' => '11:00'], ['start' => '17:00', 'end' => '22:00']]];
        }
        $req = \Illuminate\Http\Request::create('/admin/staff-activity/shifts/weekly', 'POST', [
            'user_id' => (string) $emp->id,
            'require_panel_login' => 1,
            'days' => $days,
        ]);
        $req->headers->set('Accept', 'application/json');
        $req->setUserResolver(fn () => $admin);
        app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffShiftRosterController::class)->saveWeekly($req);
        app(EmployeeShiftService::class)->clearCache();

        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        $period = fn (string $status, string $from, ?string $to) => StaffPresencePeriod::query()->create([
            'user_id' => $emp->id,
            'status' => $status,
            'started_at' => $t($from),
            'ended_at' => $to ? $t($to) : null,
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'device_type' => 'desktop',
        ]);

        $period(StaffPresenceService::STATUS_ONLINE, '08:00:00', '09:00:00');
        $inShiftGap = $period(StaffPresenceService::STATUS_OFFLINE, '09:00:00', '09:30:00');
        $period(StaffPresenceService::STATUS_ONLINE, '09:30:00', '11:30:00');
        $spanningGap = $period(StaffPresenceService::STATUS_OFFLINE, '11:30:00', '17:30:00');
        $period(StaffPresenceService::STATUS_ONLINE, '17:30:00', '22:00:00');
        $afterShiftGap = $period(StaffPresenceService::STATUS_OFFLINE, '22:00:00', null);

        Carbon::setTestNow($t('23:00:00'));
        $timeline = app(EmployeeDayTimelineService::class)->build($emp->fresh(), Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE), includeManagerDiagnostics: true);
        $feed = collect($timeline['feed']);

        $this->assertSame('09:00 AM – 09:30 AM', $feed->firstWhere('period_id', (string) $inShiftGap->id)['time_range_label']);
        $clipped = $feed->where('period_id', (string) $spanningGap->id)->values();
        $this->assertCount(1, $clipped);
        $this->assertSame('05:00 PM – 05:30 PM', $clipped[0]['time_range_label']);
        $this->assertSame('On-Shift', $clipped[0]['shift_label']);
        $this->assertNull($feed->firstWhere('period_id', (string) $afterShiftGap->id));

        $extra = $feed->where('highlight_kind', 'extra')->values();
        $this->assertCount(1, $extra);
        $this->assertSame('11:00 AM – 11:30 AM', $extra[0]['time_range_label']);
        $this->assertSame('30m', $extra[0]['duration_label']);
        $this->assertSame('30m', $timeline['kpis']['off_shift_work']);

        $extraSeg = collect($timeline['segments'])->firstWhere('css', 'seg-overtime');
        $this->assertNotNull($extraSeg);
        $this->assertStringContainsString('Worked Extra', $extraSeg['info_html']);

        Carbon::setTestNow();
    }

    public function test_timeline_coalesces_consecutive_record_views_and_splits_resumed_tab_dwell(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));

        $emp = $this->makeEmployee('Timeline Range Staff', 'admin-employee');
        PeopleProfile::query()->create([
            'user_id' => $emp->id,
            'department' => 'Leads',
            'shift_start_time' => '09:00',
            'shift_end_time' => '18:00',
            'require_panel_login' => true,
            'week_off_override' => ['sun'],
        ]);

        // 3 consecutive reloads on Lead #88 from 10:00 -> 10:09 (should coalesce into one 10:00 AM – 10:09 AM session)
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $t('10:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_VIEW,
            'event_type' => 'lead.viewed',
            'subject_type' => 'lead',
            'subject_id' => '88',
            'url_path' => '/admin/lead/88',
            'dwell_seconds' => 180,
            'meta' => ['device' => 'desktop'],
        ]);
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $t('10:03:20'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_VIEW,
            'event_type' => 'lead.viewed',
            'subject_type' => 'lead',
            'subject_id' => '88',
            'url_path' => '/admin/lead/88',
            'dwell_seconds' => 120,
            'meta' => ['device' => 'desktop'],
        ]);
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $t('10:06:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_VIEW,
            'event_type' => 'lead.viewed',
            'subject_type' => 'lead',
            'subject_id' => '88',
            'url_path' => '/admin/lead/88',
            'dwell_seconds' => 180,
            'meta' => ['device' => 'desktop'],
        ]);

        // Intervening Phone Lookup at 10:10 -> MUST NOT merge Lead #88 view after it
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $t('10:10:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_LOOKUP,
            'event_type' => 'phone_lookup.searched',
            'phone_digits' => '9876543210',
            'url_path' => '/admin/dashboard/phone-lookup',
            'dwell_seconds' => 0,
            'meta' => ['device' => 'desktop'],
        ]);

        // Separate Lead #88 view after lookup (sub-minute 30s -> should include seconds in range)
        StaffActivityLog::query()->create([
            'user_id' => $emp->id,
            'occurred_at' => $t('10:11:10'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
            'category' => StaffActivityLog::CATEGORY_VIEW,
            'event_type' => 'lead.viewed',
            'subject_type' => 'lead',
            'subject_id' => '88',
            'url_path' => '/admin/lead/88',
            'dwell_seconds' => 30,
            'meta' => ['device' => 'desktop'],
        ]);

        // Returning to an already-open tab after >5m creates a fresh StaffActivityLog instead of inflating the old row
        Carbon::setTestNow($t('10:25:00'));
        app(StaffActivityTracker::class)->accumulateDwell($emp, '/admin/lead/88', 60);

        $timeline = app(EmployeeDayTimelineService::class)->build($emp->fresh(), Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE), includeManagerDiagnostics: true);

        $lead88Views = array_values(array_filter(
            $timeline['feed'],
            fn (array $it) => ($it['action_type'] ?? '') === 'record_view' && ($it['type_label'] ?? '') === 'View' && str_contains($it['html'], 'Lead #88')
        ));

        $this->assertCount(3, $lead88Views);

        // 1st coalesced session: 10:00 AM – 10:09 AM across 3 opens
        $this->assertTrue($lead88Views[0]['has_range']);
        $this->assertSame('10:00 AM – 10:09 AM', $lead88Views[0]['time_range_label']);
        $this->assertSame(3, $lead88Views[0]['session_count']);
        $this->assertCount(3, $lead88Views[0]['sub_events']);
        $this->assertSame('8m', $lead88Views[0]['duration_label']);
        $this->assertSame('3 opens', $lead88Views[0]['duration_sub']);

        // 2nd view (after intervening lookup): sub-minute precision 10:11:10 AM – 10:11:40 AM
        $this->assertTrue($lead88Views[1]['has_range']);
        $this->assertSame('10:11:10 AM – 10:11:40 AM', $lead88Views[1]['time_range_label']);
        $this->assertSame(1, $lead88Views[1]['session_count']);
        $this->assertEmpty($lead88Views[1]['sub_events']);

        // 3rd view (resumed tab at 10:24 – 10:25 via accumulateDwell)
        $this->assertTrue($lead88Views[2]['has_range']);
        $this->assertSame('10:24 AM – 10:25 AM', $lead88Views[2]['time_range_label']);
        $this->assertSame('1m', $lead88Views[2]['duration_label']);

        Carbon::setTestNow();
    }

    public function test_split_shifts_weekly_schedules_overrides_coverage_and_roster_controller(): void
    {
        $admin = $this->makeEmployee('Kamran Admin', 'super-admin');
        $saima = $this->makeEmployee('Saima Khan', 'admin-employee');
        $mariya = $this->makeEmployee('Mariya Jan', 'admin-employee');

        PeopleProfile::query()->create(['user_id' => $saima->id, 'department' => 'Leads', 'require_panel_login' => true]);
        PeopleProfile::query()->create(['user_id' => $mariya->id, 'department' => 'Support', 'require_panel_login' => true]);

        $rosterController = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffShiftRosterController::class);

        // 1. Regular employee AND manager/HR admin-employee cannot access settings or mutate shifts/templates (403)
        PeopleProfile::query()->where('user_id', $mariya->id)->update(['manager_id' => $saima->id]);
        $activityController = app(\Modules\AdminModule\Http\Controllers\Web\Admin\StaffActivityController::class);
        foreach (['saveWeekly', 'saveOverride', 'clearOverride'] as $mutMethod) {
            $reqDenied = \Illuminate\Http\Request::create('/admin/staff-activity/shifts', 'POST', []);
            $reqDenied->setUserResolver(fn () => $saima);
            $status = null;
            try {
                $rosterController->{$mutMethod}($reqDenied);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $status = $e->getStatusCode();
            }
            $this->assertSame(403, $status, "Expected 403 on StaffShiftRosterController::{$mutMethod} for admin-employee");
        }
        foreach (['settings', 'saveSettings', 'storeTemplate'] as $settingsMethod) {
            $reqDenied = \Illuminate\Http\Request::create('/admin/staff-activity/settings', 'GET', []);
            $reqDenied->setUserResolver(fn () => $saima);
            $status = null;
            try {
                $activityController->{$settingsMethod}($reqDenied);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $status = $e->getStatusCode();
            }
            $this->assertSame(403, $status, "Expected 403 on StaffActivityController::{$settingsMethod} for admin-employee");
        }
        // Admin-employee opening shifts?tab=weekly or ?tab=templates is forced to read-only monthly sheet
        $reqEmpIndex = \Illuminate\Http\Request::create('/admin/staff-activity/shifts', 'GET', ['tab' => 'weekly']);
        $reqEmpIndex->setUserResolver(fn () => $saima);
        $empView = $rosterController->index($reqEmpIndex);
        $this->assertFalse($empView->getData()['canManage']);
        $this->assertSame('monthly', $empView->getData()['activeTab']);

        // 2. Admin saves Saima's recurring split-shift weekly schedule: 8 AM–12 PM, 6 PM–10 PM, Wed OFF
        $saimaDays = [];
        foreach (array_keys(\Modules\AdminModule\Entities\PeopleShiftWeeklySchedule::DAYS) as $dk) {
            $saimaDays[$dk] = $dk === 'wed'
                ? ['is_off' => true, 'slots' => []]
                : ['is_off' => false, 'slots' => [['start' => '08:00', 'end' => '12:00'], ['start' => '18:00', 'end' => '22:00']]];
        }
        $reqSaveSaima = \Illuminate\Http\Request::create('/admin/staff-activity/shifts/weekly', 'POST', [
            'user_id' => (string) $saima->id,
            'require_panel_login' => 1,
            'shift_grace_minutes' => 10,
            'days' => $saimaDays,
        ]);
        $reqSaveSaima->headers->set('Accept', 'application/json');
        $reqSaveSaima->setUserResolver(fn () => $admin);
        $respSaima = $rosterController->saveWeekly($reqSaveSaima);
        $this->assertSame(200, $respSaima->getStatusCode());

        // 3. Admin saves Mariya's weekly schedule: 11:30 AM–4 PM, 5 PM–8:30 PM; Wed 1 PM–4 PM, 5 PM–10 PM; Sun OFF
        $mariyaDays = [];
        foreach (array_keys(\Modules\AdminModule\Entities\PeopleShiftWeeklySchedule::DAYS) as $dk) {
            if ($dk === 'sun') {
                $mariyaDays[$dk] = ['is_off' => true, 'slots' => []];
            } elseif ($dk === 'wed') {
                $mariyaDays[$dk] = ['is_off' => false, 'slots' => [['start' => '13:00', 'end' => '16:00'], ['start' => '17:00', 'end' => '22:00']]];
            } else {
                $mariyaDays[$dk] = ['is_off' => false, 'slots' => [['start' => '11:30', 'end' => '16:00'], ['start' => '17:00', 'end' => '20:30']]];
            }
        }
        $reqSaveMariya = \Illuminate\Http\Request::create('/admin/staff-activity/shifts/weekly', 'POST', [
            'user_id' => (string) $mariya->id,
            'require_panel_login' => 1,
            'days' => $mariyaDays,
        ]);
        $reqSaveMariya->headers->set('Accept', 'application/json');
        $reqSaveMariya->setUserResolver(fn () => $admin);
        $this->assertSame(200, $rosterController->saveWeekly($reqSaveMariya)->getStatusCode());

        $shiftSvc = app(EmployeeShiftService::class);
        $shiftSvc->clearCache();

        // Verify Tuesday 1 Dec 2026: Saima has split shift 8 AM–12 PM, 6 PM–10 PM (8h)
        $tue = Carbon::parse('2026-12-01', EmployeeShiftService::TIMEZONE);
        $saimaTue = $shiftSvc->resolveShiftForUser($saima, $tue);
        $this->assertTrue($saimaTue['is_scheduled']);
        $this->assertTrue($saimaTue['is_split_shift']);
        $this->assertCount(2, $saimaTue['shift_windows']);
        $this->assertSame('8 AM–12 PM, 6 PM–10 PM', $saimaTue['human_window_label']);
        $this->assertSame(480, $saimaTue['total_scheduled_minutes']);

        // Afternoon gap (14:00) is OFF_SHIFT, while 09:30 and 19:30 are ON_SHIFT
        $this->assertSame(StaffPresencePeriod::SHIFT_ON_SHIFT, $shiftSvc->shiftContextAt($saima, Carbon::parse('2026-12-01 09:30:00', EmployeeShiftService::TIMEZONE)));
        $this->assertSame(StaffPresencePeriod::SHIFT_OFF_SHIFT, $shiftSvc->shiftContextAt($saima, Carbon::parse('2026-12-01 14:00:00', EmployeeShiftService::TIMEZONE)));
        $this->assertSame(StaffPresencePeriod::SHIFT_ON_SHIFT, $shiftSvc->shiftContextAt($saima, Carbon::parse('2026-12-01 19:30:00', EmployeeShiftService::TIMEZONE)));

        // Verify Wednesday 2 Dec 2026: Saima is OFF, Mariya has Wednesday-specific shift 1 PM–4 PM, 5 PM–10 PM
        $wed = Carbon::parse('2026-12-02', EmployeeShiftService::TIMEZONE);
        $this->assertFalse($shiftSvc->resolveShiftForUser($saima, $wed)['is_scheduled']);
        $mariyaWed = $shiftSvc->resolveShiftForUser($mariya, $wed);
        $this->assertTrue($mariyaWed['is_scheduled']);
        $this->assertSame('1 PM–4 PM, 5 PM–10 PM', $mariyaWed['human_window_label']);

        // 4. Date Override: Mark Mariya OFF on Thu 3 Dec 2026 and Working on Sun 6 Dec 2026
        $reqOvOff = \Illuminate\Http\Request::create('/admin/staff-activity/shifts/override', 'POST', [
            'user_id' => (string) $mariya->id,
            'shift_date' => '2026-12-03',
            'is_off' => 1,
            'note' => 'Swapped with Sun 6 Dec',
        ]);
        $reqOvOff->headers->set('Accept', 'application/json');
        $reqOvOff->setUserResolver(fn () => $admin);
        $this->assertSame(200, $rosterController->saveOverride($reqOvOff)->getStatusCode());

        $reqOvWork = \Illuminate\Http\Request::create('/admin/staff-activity/shifts/override', 'POST', [
            'user_id' => (string) $mariya->id,
            'shift_date' => '2026-12-06',
            'is_off' => 0,
            'slots' => [['start' => '11:30', 'end' => '16:00'], ['start' => '17:00', 'end' => '20:30']],
            'note' => 'Working Sunday swap',
        ]);
        $reqOvWork->headers->set('Accept', 'application/json');
        $reqOvWork->setUserResolver(fn () => $admin);
        $this->assertSame(200, $rosterController->saveOverride($reqOvWork)->getStatusCode());

        $shiftSvc->clearCache();
        $mariyaThu = $shiftSvc->resolveShiftForUser($mariya, Carbon::parse('2026-12-03', EmployeeShiftService::TIMEZONE));
        $this->assertFalse($mariyaThu['is_scheduled']);
        $this->assertTrue($mariyaThu['is_override']);
        $mariyaSun = $shiftSvc->resolveShiftForUser($mariya, Carbon::parse('2026-12-06', EmployeeShiftService::TIMEZONE));
        $this->assertTrue($mariyaSun['is_scheduled']);
        $this->assertSame('11:30 AM–4 PM, 5 PM–8:30 PM', $mariyaSun['human_window_label']);

        // 5. Split-shift gap between 12:00 and 18:00 does NOT create an unexplained away gap,
        //    does NOT trigger watchdog alerts, and gives 100% compliance on Timeline with 2 brackets!
        $tTue = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-01 '.$time, EmployeeShiftService::TIMEZONE));
        StaffPresencePeriod::query()->create([
            'user_id' => $saima->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $tTue('08:00:00'),
            'ended_at' => $tTue('12:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $saima->id,
            'status' => StaffPresenceService::STATUS_OFFLINE,
            'started_at' => $tTue('12:00:00'),
            'ended_at' => $tTue('18:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $saima->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $tTue('18:00:00'),
            'ended_at' => $tTue('22:00:00'),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        // At 14:30 (during Saima's scheduled gap): Watchdog sends 0 late/mid-shift alerts for Saima
        Carbon::setTestNow($tTue('14:30:00'));
        $coverage = $shiftSvc->liveCoverageSnapshot(collect([$saima, $mariya]), Carbon::parse('2026-12-01 14:30:00', EmployeeShiftService::TIMEZONE));
        $this->assertSame([(string) $mariya->id], array_column($coverage['supposed_online'], 'user_id'));
        $this->assertSame([(string) $saima->id], array_column($coverage['between_or_upcoming'], 'user_id'));
        $this->assertTrue($coverage['between_or_upcoming'][0]['is_between_split']);

        // End of day timeline: 100% compliance, 0m Away/Offline, 2 shift brackets, 0 pending away gaps
        Carbon::setTestNow($tTue('22:30:00'));
        $presence = app(StaffPresenceService::class);
        $this->assertEmpty($presence->pendingAwayGapsForUser($saima, $tue));
        $timeline = app(EmployeeDayTimelineService::class)->build($saima, $tue, includeManagerDiagnostics: true);
        $this->assertSame('100%', $timeline['kpis']['compliance_pct']);
        $this->assertSame('0m', $timeline['kpis']['away_offline']);
        $this->assertCount(2, $timeline['shift_brackets']);

        // 6. Monthly roster builds all 31 days of Dec 2026 cleanly
        $monthly = $shiftSvc->buildMonthlyRoster(collect([$saima, $mariya]), Carbon::parse('2026-12-01', EmployeeShiftService::TIMEZONE));
        $this->assertCount(31, $monthly['days']);
        $this->assertSame('December 2026', $monthly['month_label']);

        // 7. Clear override reverts Thu 3 Dec back to Mariya's weekly working shift
        $reqClear = \Illuminate\Http\Request::create('/admin/staff-activity/shifts/override', 'DELETE', [
            'user_id' => (string) $mariya->id,
            'shift_date' => '2026-12-03',
        ]);
        $reqClear->headers->set('Accept', 'application/json');
        $reqClear->setUserResolver(fn () => $admin);
        $clearResp = $rosterController->clearOverride($reqClear);
        $this->assertSame(200, $clearResp->getStatusCode());
        $clearCell = $clearResp->getData(true)['data']['cell'];
        $this->assertTrue($clearCell['is_scheduled']);
        $this->assertFalse($clearCell['is_override']);
        $this->assertSame('11:30 AM–4 PM, 5 PM–8:30 PM', $clearCell['human_window_label']);

        // 8. Verify shifts.blade.php compiles, uses custom date/month pickers (no native date/month), and includes CSRF retry
        $rosterBlade = file_get_contents(base_path('Modules/AdminModule/Resources/views/admin/staff-activity/shifts.blade.php'));
        $this->assertStringContainsString('Monthly Shift Sheet', $rosterBlade);
        $this->assertStringContainsString('Weekly Default Schedules', $rosterBlade);
        $this->assertStringContainsString('Shift Templates', $rosterBlade);
        $this->assertStringContainsString('id="sr-override-modal"', $rosterBlade);
        $this->assertStringContainsString('id="sr-month-picker-btn"', $rosterBlade);
        $this->assertStringContainsString('id="sr-ov-date-end-btn"', $rosterBlade);
        $this->assertStringContainsString('ajaxWithCsrfRetry', $rosterBlade);
        $this->assertStringNotContainsString('type="date"', $rosterBlade);
        $this->assertStringNotContainsString('type="month"', $rosterBlade);

        Carbon::setTestNow();
    }

    public function test_staff_activity_board_builds_shared_presence_and_engagement_tracks_for_all_employees(): void
    {
        $t = fn (string $time) => EmployeeShiftService::toDbTime(Carbon::parse('2026-12-28 '.$time, EmployeeShiftService::TIMEZONE));
        Carbon::setTestNow($t('12:00:00'));

        $alpha = $this->makeEmployee('Alpha Staff');
        $beta = $this->makeEmployee('Beta Staff');

        StaffPresencePeriod::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $alpha->id,
            'status' => 'online',
            'started_at' => $t('09:00:00'),
            'ended_at' => $t('11:30:00'),
            'shift_context' => 'on_shift',
            'device_type' => 'desktop',
        ]);
        \Modules\AdminModule\Entities\StaffEngagementBucket::query()->create([
            'user_id' => $alpha->id,
            'bucket_start' => $t('10:00:00'),
            'shift_context' => 'on_shift',
            'online_seconds' => 900,
            'mouse_moves' => 12,
            'meaningful_clicks' => 4,
            'keystrokes' => 40,
            'last_url_path' => '/admin/dashboard',
        ]);
        StaffActivityLog::query()->create([
            'user_id' => $alpha->id,
            'occurred_at' => $t('10:12:00'),
            'shift_context' => 'on_shift',
            'category' => 'action',
            'event_type' => 'lead_followup',
            'url_path' => '/admin/lead/1',
        ]);

        $tracks = app(EmployeeDayTimelineService::class)->buildBoardTracks(
            Carbon::parse('2026-12-28', EmployeeShiftService::TIMEZONE)
        );

        $this->assertSame('2026-12-28', $tracks['date']);
        $this->assertCount(2, $tracks['rows']);
        $this->assertNotEmpty($tracks['axis']['start_label']);
        $this->assertNotEmpty($tracks['axis_ticks']);
        $this->assertArrayHasKey('start_sec', $tracks['axis']);
        $this->assertArrayHasKey('end_sec', $tracks['axis']);
        $this->assertArrayHasKey('fit_shift', $tracks);

        $alphaRow = collect($tracks['rows'])->firstWhere('id', (string) $alpha->id);
        $betaRow = collect($tracks['rows'])->firstWhere('id', (string) $beta->id);
        $this->assertNotNull($alphaRow);
        $this->assertNotNull($betaRow);
        $this->assertArrayHasKey('zoom_label_short', $alphaRow['segments'][0]);
        $this->assertArrayHasKey('zoom_label_full', $alphaRow['segments'][0]);
        $this->assertArrayHasKey('zoom_label', $alphaRow['engagement_slots'][0]);
        $this->assertNotEmpty($alphaRow['segments']);
        $this->assertNotEmpty($alphaRow['engagement_slots']);
        $this->assertNotEmpty($betaRow['segments']);
        $this->assertNotEmpty($betaRow['engagement_slots']);
        $this->assertEqualsWithDelta(100.0, array_sum(array_column($alphaRow['segments'], 'width_pct')), 0.6);
        $this->assertEqualsWithDelta(100.0, array_sum(array_column($alphaRow['engagement_slots'], 'width_pct')), 0.6);
        $this->assertEqualsWithDelta(100.0, array_sum(array_column($betaRow['segments'], 'width_pct')), 0.6);
        $this->assertTrue(collect($alphaRow['segments'])->contains(fn (array $seg) => ($seg['css'] ?? '') === 'seg-active'));

        $indexBlade = file_get_contents(base_path('Modules/AdminModule/Resources/views/admin/staff-activity/index.blade.php'));
        $tracksBlade = file_get_contents(base_path('Modules/AdminModule/Resources/views/admin/staff-activity/_board-timelines.blade.php'));
        $this->assertStringContainsString("adminmodule::admin.staff-activity._board-timelines", $indexBlade);
        $this->assertStringContainsString('Presence &amp; Shift Timeline', $tracksBlade);
        $this->assertStringContainsString('Work Engagement Track', $tracksBlade);
        $this->assertStringContainsString('id="sa-board-timelines"', $tracksBlade);
        $this->assertStringContainsString('id="sa-board-zoom-bar"', $tracksBlade);
        $this->assertStringContainsString('id="sa-board-tl-viewport"', $tracksBlade);
        $this->assertStringContainsString('id="sa-board-zoom-fit-shift"', $tracksBlade);
        $this->assertStringContainsString('sa-shift-bracket', $tracksBlade);
        $this->assertStringContainsString('sa-board-tl-shift', $tracksBlade);
        $this->assertStringContainsString('Shift Window', $tracksBlade);
        $this->assertStringContainsString('Drag on timeline to zoom', $tracksBlade);
        $this->assertStringContainsString('initBoardTimelineZoom', $indexBlade);

        Carbon::setTestNow();
    }
}
