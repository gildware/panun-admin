<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Services\Report\DailyEmployeeReportService;
use Modules\UserManagement\Entities\User;
use Tests\TestCase;

class DailyEmployeeReportPresenceHoursTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('staff_presence_periods');
        Schema::create('staff_presence_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('status', 20);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_monthly_presence_hours_use_one_query_and_keep_day_totals(): void
    {
        $employeeA = (string) Str::uuid();
        $employeeB = (string) Str::uuid();
        $dayOne = Carbon::parse('2026-12-01 00:00:00');
        $dayTwo = Carbon::parse('2026-12-02 00:00:00');

        DB::table('staff_presence_periods')->insert([
            [
                'id' => (string) Str::uuid(),
                'user_id' => $employeeA,
                'status' => 'online',
                'started_at' => '2026-12-01 09:00:00',
                'ended_at' => '2026-12-01 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'user_id' => $employeeA,
                'status' => 'online',
                'started_at' => '2026-12-01 09:30:00',
                'ended_at' => '2026-12-01 11:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'user_id' => $employeeB,
                'status' => 'online',
                'started_at' => '2026-12-01 22:00:00',
                'ended_at' => '2026-12-02 01:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $employees = collect([
            (new User())->forceFill(['id' => $employeeA, 'first_name' => 'A', 'last_name' => 'One']),
            (new User())->forceFill(['id' => $employeeB, 'first_name' => 'B', 'last_name' => 'Two']),
        ]);

        $service = app(DailyEmployeeReportService::class);
        $method = new \ReflectionMethod($service, 'aggregatePresenceHours');
        $method->setAccessible(true);
        $init = new \ReflectionMethod($service, 'initializeMetrics');
        $init->setAccessible(true);

        $metrics = $init->invoke($service, [$employeeA, $employeeB], $dayOne, $dayTwo);
        $presenceQueries = 0;
        DB::listen(function ($query) use (&$presenceQueries) {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'from "staff_presence_periods"') || str_contains($sql, 'from `staff_presence_periods`')) {
                $presenceQueries++;
            }
        });

        $method->invokeArgs($service, [&$metrics, $employees, $dayOne, $dayTwo]);

        $this->assertSame(1, $presenceQueries);
        $this->assertSame(7200, $metrics['2026-12-01'][$employeeA]['online_seconds']);
        $this->assertSame(7199, $metrics['2026-12-01'][$employeeB]['online_seconds']);
        $this->assertSame(3600, $metrics['2026-12-02'][$employeeB]['online_seconds']);
        $this->assertSame(0, $metrics['2026-12-02'][$employeeA]['online_seconds']);
    }

    public function test_admin_work_dashboard_does_not_render_team_progress(): void
    {
        $work = file_get_contents(module_path('AdminModule', 'Resources/views/dashboard-employee.blade.php'));
        $operations = file_get_contents(module_path('AdminModule', 'Resources/views/dashboard-operations.blade.php'));
        $score = file_get_contents(module_path('AdminModule', 'Resources/views/dashboard-score.blade.php'));
        $progressScripts = file_get_contents(module_path('AdminModule', 'Resources/views/partials/_admin-team-progress-scripts.blade.php'));
        $adminNav = file_get_contents(module_path('AdminModule', 'Resources/views/layouts/partials/top-nav/group-admin-dashboard.blade.php'));
        $employeeNav = file_get_contents(module_path('AdminModule', 'Resources/views/layouts/partials/top-nav/group-employee-dashboard.blade.php'));

        $this->assertNotFalse($work);
        $this->assertNotFalse($operations);
        $this->assertNotFalse($score);
        $this->assertNotFalse($progressScripts);
        $this->assertNotFalse($adminNav);
        $this->assertNotFalse($employeeNav);
        $this->assertStringNotContainsString('js-progress-scope-wrapper', $work);
        $this->assertStringNotContainsString('_admin-team-progress-deferred', $operations);
        $this->assertStringContainsString('_admin-team-progress-deferred', $score);
        $this->assertStringContainsString("ensureProgressScope('__all__')", $progressScripts);
        $this->assertStringContainsString("route('admin.dashboard.score')", $adminNav);
        $this->assertStringContainsString("route('admin.dashboard.score')", $employeeNav);
        $this->assertStringContainsString("translate('Score')", $adminNav);
    }
}
