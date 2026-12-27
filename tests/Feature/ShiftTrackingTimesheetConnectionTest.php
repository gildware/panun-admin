<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Entities\PeopleHoliday;
use Modules\AdminModule\Entities\PeoplePayrollRun;
use Modules\AdminModule\Entities\PeoplePayslip;
use Modules\AdminModule\Entities\PeopleProfile;
use Modules\AdminModule\Entities\PeopleSalaryStructure;
use Modules\AdminModule\Entities\PeopleShiftOverride;
use Modules\AdminModule\Entities\PeopleShiftWeeklySchedule;
use Modules\AdminModule\Entities\PeopleTimesheet;
use Modules\AdminModule\Entities\StaffEngagementBucket;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Services\EmployeeShiftService;
use Modules\AdminModule\Services\PeoplePayroll;
use Modules\AdminModule\Services\PeopleWorkspace;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class ShiftTrackingTimesheetConnectionTest extends TestCase
{
    private PeopleWorkspace $workspace;

    private EmployeeShiftService $shiftService;

    private StaffPresenceService $presenceService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalSchema();
        $this->workspace = app(PeopleWorkspace::class);
        $this->shiftService = app(EmployeeShiftService::class);
        $this->presenceService = app(StaffPresenceService::class);
        $this->workspace->forgetShiftCache();
        $this->shiftService->clearCache();
    }

    public function test_shift_roster_weekly_off_and_date_overrides_drive_timesheet_attendance_and_payroll(): void
    {
        $user = $this->createEmployee('Asha', 'Koul');

        // Give Asha Tuesday OFF in Shift Roster (instead of Sunday) and Sunday WORKING
        foreach (['mon', 'wed', 'thu', 'fri', 'sat', 'sun'] as $workDay) {
            PeopleShiftWeeklySchedule::query()->create([
                'user_id' => $user->id,
                'day_of_week' => $workDay,
                'is_off' => false,
                'shift_slots' => [['start' => '09:00', 'end' => '18:00']],
            ]);
        }
        PeopleShiftWeeklySchedule::query()->create([
            'user_id' => $user->id,
            'day_of_week' => 'tue',
            'is_off' => true,
            'shift_slots' => null,
        ]);

        // Date override 1: Wednesday 2026-10-07 is a Day Off override
        PeopleShiftOverride::query()->create([
            'user_id' => $user->id,
            'shift_date' => '2026-10-07',
            'is_off' => true,
            'note' => 'Comp off',
        ]);

        // Date override 2: Tuesday 2026-10-06 (normally off) is scheduled to work 10:00–15:00 (5h)
        PeopleShiftOverride::query()->create([
            'user_id' => $user->id,
            'shift_date' => '2026-10-06',
            'start_time' => '10:00',
            'end_time' => '15:00',
            'shift_slots' => [['start' => '10:00', 'end' => '15:00']],
            'is_off' => false,
            'note' => 'Half shift override',
        ]);

        // Holiday on Friday 2026-10-02, plus explicit working override on that holiday
        PeopleHoliday::query()->create([
            'holiday_on' => '2026-10-02',
            'name' => 'Gandhi Jayanti',
        ]);
        PeopleShiftOverride::query()->create([
            'user_id' => $user->id,
            'shift_date' => '2026-10-02',
            'start_time' => '09:00',
            'end_time' => '18:00',
            'shift_slots' => [['start' => '09:00', 'end' => '18:00']],
            'is_off' => false,
            'note' => 'Holiday duty',
        ]);

        $this->workspace->forgetShiftCache($user);

        // 1. Recurring week off comes from Shift Roster (tue, NOT sun)
        $this->assertSame(['tue'], $this->workspace->weekOffDays($user));
        $this->assertTrue($this->workspace->isWeekOff(Carbon::parse('2026-10-13'), $user)); // Tue -> off
        $this->assertFalse($this->workspace->isWeekOff(Carbon::parse('2026-10-04'), $user)); // Sun -> working

        // 2. Date overrides supersede recurring week-offs
        $this->assertTrue($this->workspace->isWeekOff(Carbon::parse('2026-10-07'), $user)); // Wed override OFF
        $this->assertFalse($this->workspace->isWeekOff(Carbon::parse('2026-10-06'), $user)); // Tue override WORKING
        $this->assertTrue($this->workspace->isRosterWorkingOverride(Carbon::parse('2026-10-02'), $user)); // Holiday override WORKING

        // 3. Shorter rostered shift lowers daily required minimum automatically (5h vs 8h default)
        $this->assertSame(8.0, $this->workspace->requiredDayHours($user, Carbon::parse('2026-10-05'))); // 9h shift -> 8h min
        $this->assertSame(5.0, $this->workspace->requiredDayHours($user, Carbon::parse('2026-10-06'))); // 5h override -> 5h min

        // 4. HR Attendance respects Roster off-days & overrides
        Carbon::setTestNow(Carbon::parse('2026-10-09 12:00:00', EmployeeShiftService::TIMEZONE));
        try {
            $staff = User::query()->where('id', $user->id)->get();
            $profiles = PeopleProfile::query()->where('user_id', $user->id)->get()->keyBy('user_id');
            $grid = $this->workspace->attendanceMonth($staff, $profiles, '2026-10');
        } finally {
            Carbon::setTestNow();
        }

        $cells = [];
        foreach ($grid['rows'][0]['cells'] as $idx => $cell) {
            $cells[$grid['days'][$idx]['date']] = $cell;
        }

        $this->assertSame('off', $cells['2026-10-07']['kind']); // Wed override OFF -> WO
        $this->assertSame('WO', $cells['2026-10-07']['mark']);
        $this->assertSame('absent', $cells['2026-10-06']['kind']); // Tue override WORKING (no timesheet) -> Absent
        $this->assertSame('absent', $cells['2026-10-02']['kind']); // Holiday override WORKING (no timesheet) -> Absent
        $this->assertSame('absent', $cells['2026-10-04']['kind']); // Sunday working in roster (no timesheet) -> Absent

        // 5. Payroll working days honors weekly off + date overrides accurately
        // Oct 2026 has 31 days; Tuesdays are 6, 13, 20, 27 (4 days).
        // Oct 6 overridden WORKING (+1), Oct 7 overridden OFF (-1), Oct 2 holiday overridden WORKING (no holiday deduction).
        // Total working days = 31 - 4 + 1 - 1 = 27.
        $workingDays = $this->workspace->workingDaysForUser(
            $user,
            Carbon::parse('2026-10-01'),
            Carbon::parse('2026-10-31'),
            ['2026-10-02']
        );
        $this->assertSame(27, $workingDays);

        // Build payroll with missing days counted as LOP and confirm Wed 2026-10-07 (override OFF) is NOT charged LOP
        PeoplePayrollRun::query()->create([
            'period' => '2026-10',
            'status' => 'draft',
            'attendance_locked' => true,
        ]);
        PeopleSalaryStructure::query()->create([
            'user_id' => $user->id,
            'effective_from' => '2026-01-01',
            'basic' => 27000,
            'hra' => 0,
            'special_allowance' => 0,
            'pf_employee' => 0,
            'pf_employer' => 0,
            'professional_tax' => 0,
            'tds' => 0,
            'other_deduction' => 0,
        ]);

        // Submit timesheet for Oct 1, 2, 3, 4, 5, 6 (every working day before test "today" Oct 8)
        // Leave Oct 7 empty because it's a Shift Roster Day Off override!
        PeopleTimesheet::query()->create([
            'user_id' => $user->id,
            'week_starts_on' => '2026-09-28',
            'hours' => ['mon' => 0, 'tue' => 0, 'wed' => 0, 'thu' => 8, 'fri' => 8, 'sat' => 8],
            'entries' => [
                '2026-10-01' => ['status' => 'submitted', 'rows' => [['task' => 'Work', 'hours' => 8]]],
                '2026-10-02' => ['status' => 'submitted', 'rows' => [['task' => 'Work', 'hours' => 8]]],
                '2026-10-03' => ['status' => 'submitted', 'rows' => [['task' => 'Work', 'hours' => 8]]],
                '2026-10-04' => ['status' => 'submitted', 'rows' => [['task' => 'Work', 'hours' => 8]]],
            ],
            'status' => 'pending',
        ]);
        PeopleTimesheet::query()->create([
            'user_id' => $user->id,
            'week_starts_on' => '2026-10-05',
            'hours' => ['mon' => 8, 'tue' => 5, 'wed' => 0, 'thu' => 0, 'fri' => 0, 'sat' => 0],
            'entries' => [
                '2026-10-05' => ['status' => 'submitted', 'rows' => [['task' => 'Work', 'hours' => 8]]],
                '2026-10-06' => ['status' => 'submitted', 'rows' => [['task' => 'Work', 'hours' => 5]]],
            ],
            'status' => 'pending',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-10-08 10:00:00', EmployeeShiftService::TIMEZONE));
        try {
            app(PeoplePayroll::class)->buildMonth('2026-10', true);
        } finally {
            Carbon::setTestNow();
        }

        $slip = PeoplePayslip::query()->where('user_id', $user->id)->where('period', '2026-10')->firstOrFail();
        $this->assertSame(0.0, (float) $slip->lop_days);
    }

    public function test_daily_tracking_summaries_aggregate_presence_compliance_ghost_and_enrich_attendance(): void
    {
        $user = $this->createEmployee('Bilal', 'Dar');

        // Weekly shift: Mon 09:00–17:00 (8h = 28,800s)
        PeopleShiftWeeklySchedule::query()->create([
            'user_id' => $user->id,
            'day_of_week' => 'mon',
            'is_off' => false,
            'shift_slots' => [['start' => '09:00', 'end' => '17:00']],
        ]);

        // Online 09:00–15:00 IST (6h on-shift), then online 18:00–19:00 IST (1h off-shift)
        $startOn = EmployeeShiftService::toDbTime(Carbon::parse('2026-10-05 09:00:00', EmployeeShiftService::TIMEZONE));
        $endOn = EmployeeShiftService::toDbTime(Carbon::parse('2026-10-05 15:00:00', EmployeeShiftService::TIMEZONE));
        StaffPresencePeriod::query()->create([
            'user_id' => $user->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $startOn,
            'ended_at' => $endOn,
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);

        $startOff = EmployeeShiftService::toDbTime(Carbon::parse('2026-10-05 18:00:00', EmployeeShiftService::TIMEZONE));
        $endOff = EmployeeShiftService::toDbTime(Carbon::parse('2026-10-05 19:00:00', EmployeeShiftService::TIMEZONE));
        StaffPresencePeriod::query()->create([
            'user_id' => $user->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => $startOff,
            'ended_at' => $endOff,
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
        ]);

        // Two ghost-online 15-min buckets (900s online each, 0 interactions -> 30m ghost)
        foreach (['10:00:00', '10:15:00'] as $hm) {
            StaffEngagementBucket::query()->create([
                'user_id' => $user->id,
                'bucket_start' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-05 '.$hm, EmployeeShiftService::TIMEZONE)),
                'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
                'online_seconds' => 900,
                'meaningful_clicks' => 0,
                'keystrokes' => 0,
                'scrolls' => 0,
                'route_changes' => 0,
                'touch_events' => 0,
            ]);
        }

        Carbon::setTestNow(EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 10:00:00', EmployeeShiftService::TIMEZONE)));
        try {
            $summaries = $this->presenceService->dailyTrackingSummaries(
                [(string) $user->id],
                Carbon::parse('2026-10-05'),
                Carbon::parse('2026-10-05')
            );
            $day = $summaries[(string) $user->id]['2026-10-05'] ?? null;

            $this->assertNotNull($day);
            $this->assertTrue($day['has_presence']);
            $this->assertSame('9:00 AM', $day['first_login']);
            $this->assertSame(7 * 3600, $day['active_seconds']);
            $this->assertSame(6 * 3600, $day['on_shift_active_seconds']);
            $this->assertSame(1 * 3600, $day['off_shift_work_seconds']);
            $this->assertSame(75, $day['compliance_pct']); // 6h / 8h = 75%
            $this->assertSame(30, $day['ghost_minutes']);
            $this->assertStringContainsString('date=2026-10-05', $day['timeline_url']);

            // Confirm HR Attendance cell receives the tracking summary + enriched tooltip
            $staff = User::query()->where('id', $user->id)->get();
            $profiles = PeopleProfile::query()->where('user_id', $user->id)->get()->keyBy('user_id');
            $grid = $this->workspace->attendanceMonth($staff, $profiles, '2026-10');
            $oct5 = $grid['rows'][0]['cells'][4]; // 0-indexed: day 5 is index 4
            $this->assertSame(75, $oct5['tracking']['compliance_pct']);
            $this->assertStringContainsString('Tracked 7h', $oct5['title']);
            $this->assertStringContainsString('(75%)', $oct5['title']);

            // Confirm non-timesheet staff get a presence-backed attendance suggestion
            // (6h on-shift minus 30m ghost = 5.5h, just below 5.6h full-day threshold -> Suggested: HD)
            PeopleProfile::query()->where('user_id', $user->id)->update(['requires_timesheet' => false]);
            $profilesSkip = PeopleProfile::query()->where('user_id', $user->id)->get()->keyBy('user_id');
            $gridSkip = $this->workspace->attendanceMonth($staff, $profilesSkip, '2026-10');
            $this->assertStringContainsString('Suggested: HD', $gridSkip['rows'][0]['cells'][4]['title']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_leave_day_count_respects_shift_roster_date_overrides(): void
    {
        $user = $this->createEmployee('Sana', 'Mir');

        // Default Sunday week off, Monday-Saturday working
        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat'] as $dk) {
            PeopleShiftWeeklySchedule::query()->create([
                'user_id' => $user->id,
                'day_of_week' => $dk,
                'is_off' => false,
                'shift_slots' => [['start' => '09:00', 'end' => '18:00']],
            ]);
        }
        PeopleShiftWeeklySchedule::query()->create([
            'user_id' => $user->id,
            'day_of_week' => 'sun',
            'is_off' => true,
            'shift_slots' => null,
        ]);

        // Give Sunday 2026-10-04 a WORKING override, and Monday 2026-10-05 a DAY OFF override
        PeopleShiftOverride::query()->create([
            'user_id' => $user->id,
            'shift_date' => '2026-10-04',
            'start_time' => '09:00',
            'end_time' => '18:00',
            'shift_slots' => [['start' => '09:00', 'end' => '18:00']],
            'is_off' => false,
            'note' => 'Sunday duty',
        ]);
        PeopleShiftOverride::query()->create([
            'user_id' => $user->id,
            'shift_date' => '2026-10-05',
            'is_off' => true,
            'note' => 'Comp off',
        ]);

        $this->workspace->forgetShiftCache($user);

        // Leave across Sun Oct 4 -> Tue Oct 6:
        // Oct 4 (Working override) = 1, Oct 5 (Off override) = 0, Oct 6 (Normal Tue) = 1 => 2 working days
        $split = $this->workspace->daysByYearForUser(
            $user,
            Carbon::parse('2026-10-04'),
            Carbon::parse('2026-10-06'),
            []
        );
        $this->assertSame([2026 => 2.0], $split);
    }

    public function test_tracking_merges_overlapping_devices_excludes_background_and_blocks_self_review(): void
    {
        $user = $this->createEmployee('Zoya', 'Mir');
        $manager = $this->createEmployee('Bilal', 'Khan');
        $otherManager = $this->createEmployee('Sana', 'Shah');

        PeopleProfile::query()->where('user_id', $user->id)->update([
            'requires_timesheet' => false,
            'manager_id' => $manager->id,
            'joined_on' => '2026-10-01',
        ]);

        // Weekly shift: Mon–Sat 09:00–17:00
        foreach (PeopleWorkspace::DAY_KEYS as $dk) {
            PeopleShiftWeeklySchedule::query()->create([
                'user_id' => $user->id,
                'day_of_week' => $dk,
                'shift_slots' => $dk === 'sun' ? null : [['start' => '09:00', 'end' => '17:00']],
                'is_off' => $dk === 'sun',
            ]);
        }

        // Overlapping Laptop + Phone online sessions (09:00–11:00 and 10:00–11:00 => union is 2h, NOT 3h)
        // plus 3h of BACKGROUND tab (11:00–14:00 => must NOT count as active)
        // plus 3h of OFF-SHIFT online (18:00–21:00)
        // plus 60m Ghost Online during 09:00–10:00 => net on-shift real work = 1h (< 2.5h HD threshold)
        $tz = EmployeeShiftService::TIMEZONE;
        $p1 = StaffPresencePeriod::query()->create([
            'user_id' => $user->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 09:00:00', $tz)),
            'ended_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 11:00:00', $tz)),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $user->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 10:00:00', $tz)),
            'ended_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 11:00:00', $tz)),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $user->id,
            'status' => StaffPresenceService::STATUS_BACKGROUND,
            'started_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 11:00:00', $tz)),
            'ended_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 14:00:00', $tz)),
            'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
        ]);
        StaffPresencePeriod::query()->create([
            'user_id' => $user->id,
            'status' => StaffPresenceService::STATUS_ONLINE,
            'started_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 18:00:00', $tz)),
            'ended_at' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 21:00:00', $tz)),
            'shift_context' => StaffPresencePeriod::SHIFT_OFF_SHIFT,
        ]);
        foreach (['09:00:00', '09:15:00', '09:30:00', '09:45:00'] as $hm) {
            StaffEngagementBucket::query()->create([
                'user_id' => $user->id,
                'bucket_start' => EmployeeShiftService::toDbTime(Carbon::parse('2026-10-06 '.$hm, $tz)),
                'shift_context' => StaffPresencePeriod::SHIFT_ON_SHIFT,
                'online_seconds' => 900,
                'meaningful_clicks' => 0,
                'keystrokes' => 0,
                'scrolls' => 0,
                'route_changes' => 0,
                'touch_events' => 0,
            ]);
        }

        Carbon::setTestNow(EmployeeShiftService::toDbTime(Carbon::parse('2026-10-08 11:00:00', $tz)));
        try {
            $presence = app(StaffPresenceService::class);
            $summaries = $presence->dailyTrackingSummaries(
                [$user->id],
                Carbon::parse('2026-10-06', $tz),
                Carbon::parse('2026-10-06', $tz)
            );

            $day = $summaries[$user->id]['2026-10-06'];
            // Union of 09–11 (2h) + 18–21 (3h) = 5h (18000s); NOT 6h (overlap) and NOT 8h (background)
            $this->assertSame(18000, $day['active_seconds']);
            $this->assertSame(7200, $day['on_shift_active_seconds']);
            $this->assertSame(10800, $day['off_shift_work_seconds']);
            $this->assertSame(25, $day['compliance_pct']); // 2h / 8h = 25%

            // Attendance suggestion must NOT suggest HD because on-shift (2h) minus ghost (1h) = 1h < 2.5h
            $profiles = PeopleProfile::query()->where('user_id', $user->id)->get()->keyBy('user_id');
            $month = $this->workspace->attendanceMonth(collect([$user]), $profiles, '2026-10');
            $oct6 = $month['rows'][0]['cells'][5];
            $this->assertStringNotContainsString('Suggested: HD', $oct6['title']);
            $this->assertStringNotContainsString('Suggested: P', $oct6['title']);
            $this->assertFalse($month['rows'][0]['requires_timesheet']);

            // Away review permissions: no self-review; direct manager allowed; unrelated employee blocked
            $this->assertFalse($presence->canReviewAwayPeriod($user, $p1));
            $this->assertTrue($presence->canReviewAwayPeriod($manager, $p1));
            $this->assertFalse($presence->canReviewAwayPeriod($otherManager, $p1));
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createEmployee(string $first, string $last): User
    {
        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $id,
            'first_name' => $first,
            'last_name' => $last,
            'email' => strtolower($first).'.'.substr($id, 0, 6).'@example.test',
            'password' => 'secret',
            'user_type' => 'admin-employee',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        PeopleProfile::query()->create([
            'user_id' => $id,
            'employee_code' => 'PK'.random_int(100, 999),
            'department' => 'Ops',
            'employment_status' => 'active',
            'employment_stage' => 'permanent',
            'requires_timesheet' => true,
            'require_panel_login' => true,
        ]);

        return User::query()->findOrFail($id);
    }

    private function createMinimalSchema(): void
    {
        $tables = [
            'staff_engagement_buckets',
            'staff_presence_periods',
            'staff_shift_settings',
            'people_shift_overrides',
            'people_shift_weekly_schedules',
            'people_shift_templates',
            'people_pay_adjustments',
            'people_payslips',
            'people_payroll_runs',
            'people_salary_structures',
            'people_attendance_marks',
            'people_timesheets',
            'people_timesheet_settings',
            'people_holidays',
            'people_leave_types',
            'people_leave_requests',
            'people_profiles',
            'users',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('user_type')->default('admin-employee');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('people_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->unique();
            $table->string('employee_code')->nullable();
            $table->string('department')->nullable();
            $table->string('work_location')->nullable();
            $table->uuid('manager_id')->nullable();
            $table->date('joined_on')->nullable();
            $table->date('last_working_day')->nullable();
            $table->string('employment_status')->default('active');
            $table->string('employment_stage')->default('permanent');
            $table->string('billing_type')->default('billable');
            $table->string('work_schedule')->default('full_time');
            $table->boolean('requires_timesheet')->default(true);
            $table->date('timesheet_start_date')->nullable();
            $table->decimal('min_hours_override', 4, 1)->nullable();
            $table->json('week_off_override')->nullable();
            $table->uuid('shift_template_id')->nullable();
            $table->string('shift_start_time', 10)->nullable();
            $table->string('shift_end_time', 10)->nullable();
            $table->json('shift_slots')->nullable();
            $table->integer('shift_grace_minutes')->nullable();
            $table->boolean('require_panel_login')->default(true);
            $table->timestamps();
        });

        Schema::create('people_shift_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('start_time', 10)->default('09:00');
            $table->string('end_time', 10)->default('18:00');
            $table->json('shift_slots')->nullable();
            $table->integer('grace_minutes')->default(10);
            $table->integer('max_break_minutes')->default(45);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('people_shift_weekly_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('day_of_week', 10);
            $table->boolean('is_off')->default(false);
            $table->json('shift_slots')->nullable();
            $table->string('note')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('people_shift_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->date('shift_date');
            $table->string('start_time', 10)->nullable();
            $table->string('end_time', 10)->nullable();
            $table->json('shift_slots')->nullable();
            $table->boolean('is_off')->default(false);
            $table->string('note')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_shift_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('idle_cutoff_minutes')->default(5);
            $table->integer('offline_timeout_minutes')->default(5);
            $table->integer('background_flag_minutes')->default(15);
            $table->integer('away_modal_min_minutes')->default(5);
            $table->boolean('away_modal_allow_snooze')->default(true);
            $table->integer('nudge_after_minutes')->default(10);
            $table->integer('escalate_after_minutes')->default(20);
            $table->integer('mid_shift_drop_minutes')->default(15);
            $table->integer('mobile_shift_alert_minutes')->default(15);
            $table->integer('call_check_before_minutes')->default(2);
            $table->integer('call_check_after_minutes')->default(1);
            $table->integer('call_post_check_minutes')->default(15);
            $table->boolean('whatsapp_alerts_enabled')->default(false);
            $table->string('whatsapp_template_language', 10)->default('en');
            $table->string('default_shift_start', 10)->default('09:00');
            $table->string('default_shift_end', 10)->default('18:00');
            $table->timestamps();
        });

        Schema::create('staff_presence_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('status', 30);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('shift_context', 30)->nullable();
            $table->string('review_status', 30)->nullable();
            $table->timestamp('explained_at')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_engagement_buckets', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->timestamp('bucket_start');
            $table->string('shift_context', 30)->nullable();
            $table->integer('online_seconds')->default(0);
            $table->integer('background_seconds')->default(0);
            $table->integer('idle_seconds')->default(0);
            $table->integer('desktop_seconds')->default(0);
            $table->integer('mobile_seconds')->default(0);
            $table->integer('meaningful_clicks')->default(0);
            $table->integer('keystrokes')->default(0);
            $table->integer('scrolls')->default(0);
            $table->integer('route_changes')->default(0);
            $table->integer('touch_events')->default(0);
            $table->timestamps();
        });

        Schema::create('people_timesheet_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('min_hours', 4, 1)->default(8);
            $table->decimal('min_hours_full_time', 4, 1)->default(8);
            $table->decimal('min_hours_part_time', 4, 1)->default(4);
            $table->json('week_off')->nullable();
            $table->date('starts_on')->nullable();
            $table->boolean('popup_enabled')->default(true);
            $table->integer('popup_interval_seconds')->default(1800);
            $table->timestamps();
        });

        Schema::create('people_holidays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('holiday_on');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('people_leave_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->boolean('tracks_balance')->default(true);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('people_leave_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('leave_type');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('days', 6, 1);
            $table->decimal('hours', 4, 1)->nullable();
            $table->string('from_time', 5)->nullable();
            $table->string('to_time', 5)->nullable();
            $table->text('reason')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('people_timesheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->date('week_starts_on');
            $table->json('hours')->nullable();
            $table->json('entries')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
        });

        Schema::create('people_attendance_marks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->date('marked_on');
            $table->string('status', 20);
            $table->uuid('marked_by')->nullable();
            $table->timestamps();
        });

        Schema::create('people_salary_structures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->date('effective_from');
            $table->decimal('basic', 10, 2)->default(0);
            $table->decimal('hra', 10, 2)->default(0);
            $table->decimal('special_allowance', 10, 2)->default(0);
            $table->decimal('pf_employee', 10, 2)->default(0);
            $table->decimal('pf_employer', 10, 2)->default(0);
            $table->decimal('professional_tax', 10, 2)->default(0);
            $table->decimal('tds', 10, 2)->default(0);
            $table->decimal('other_deduction', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('people_payroll_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('period', 7)->unique();
            $table->string('status', 20)->default('draft');
            $table->boolean('attendance_locked')->default(false);
            $table->timestamps();
        });

        Schema::create('people_payslips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('period', 7);
            $table->decimal('gross', 10, 2)->default(0);
            $table->decimal('deductions', 10, 2)->default(0);
            $table->decimal('net', 10, 2)->default(0);
            $table->decimal('lop_days', 5, 1)->default(0);
            $table->json('breakdown')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->boolean('held')->default(false);
            $table->timestamps();
        });

        Schema::create('people_pay_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('period', 7);
            $table->string('label');
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamps();
        });
    }
}
