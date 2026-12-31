<?php

namespace Tests\Unit;

use App\Observers\AdminWorkDashboardCacheObserver;
use Illuminate\Support\Facades\Cache;
use Modules\AdminModule\Services\AdminDashboardCache;
use Modules\AdminModule\Services\EmployeeDashboardService;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\TaskBoardModule\Entities\TaskTicket;
use Tests\TestCase;

class AdminDashboardCacheTest extends TestCase
{
    public function test_remember_work_metrics_is_invalidated_by_forget_work_metrics(): void
    {
        Cache::flush();

        $calls = 0;
        $first = AdminDashboardCache::rememberWorkMetrics('team_rank:daily:2026-12-27', function () use (&$calls) {
            return ++$calls;
        });
        $second = AdminDashboardCache::rememberWorkMetrics('team_rank:daily:2026-12-27', function () use (&$calls) {
            return ++$calls;
        });

        $this->assertSame(1, $first);
        $this->assertSame(1, $second);

        AdminDashboardCache::forgetWorkMetrics();

        $third = AdminDashboardCache::rememberWorkMetrics('team_rank:daily:2026-12-27', function () use (&$calls) {
            return ++$calls;
        });

        $this->assertSame(2, $third);
    }

    public function test_forget_metrics_also_invalidates_work_metrics(): void
    {
        Cache::flush();

        $calls = 0;
        $first = AdminDashboardCache::rememberWorkMetrics('work_team_progress:v4:2026-12:2026-12-27', function () use (&$calls) {
            return ++$calls;
        });

        $this->assertSame(1, $first);

        AdminDashboardCache::forgetMetrics();

        $second = AdminDashboardCache::rememberWorkMetrics('work_team_progress:v4:2026-12:2026-12-27', function () use (&$calls) {
            return ++$calls;
        });

        $this->assertSame(2, $second);
    }

    public function test_work_dashboard_cache_observer_invalidates_on_model_events(): void
    {
        Cache::flush();

        $observer = new AdminWorkDashboardCacheObserver();
        $this->assertTrue($observer->afterCommit);

        foreach (['created', 'updated', 'deleted', 'restored', 'forceDeleted'] as $event) {
            $before = AdminDashboardCache::workVersion();
            $observer->{$event}(new \stdClass());
            $after = AdminDashboardCache::workVersion();

            $this->assertNotSame($before, $after, "Expected {$event} to bump work dashboard cache version.");
        }
    }

    public function test_work_dashboard_observer_is_registered_on_followup_and_work_models(): void
    {
        $expectedModels = [
            Booking::class,
            BookingFollowup::class,
            Lead::class,
            LeadFollowup::class,
            LeadTypeHistory::class,
            SuperfoneCall::class,
            TaskTicket::class,
        ];

        $dispatcher = Lead::getEventDispatcher();
        $this->assertNotNull($dispatcher);

        foreach ($expectedModels as $modelClass) {
            $this->assertTrue(
                $dispatcher->hasListeners("eloquent.created: {$modelClass}"),
                "Expected created listener on {$modelClass}",
            );
            $this->assertTrue(
                $dispatcher->hasListeners("eloquent.updated: {$modelClass}"),
                "Expected updated listener on {$modelClass}",
            );
            $this->assertTrue(
                $dispatcher->hasListeners("eloquent.deleted: {$modelClass}"),
                "Expected deleted listener on {$modelClass}",
            );
        }
    }

    public function test_employee_dashboard_build_does_not_cache_work_attention_context(): void
    {
        $method = new \ReflectionMethod(EmployeeDashboardService::class, 'build');
        $lines = array_slice(
            file($method->getFileName()) ?: [],
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1,
        );
        $source = implode('', $lines);

        $this->assertStringNotContainsString('work_attention:', $source);
        $this->assertStringContainsString('$this->buildAttentionContext(', $source);
        $this->assertStringContainsString("\$payload['progress_deferred'] = true", $source);
        $this->assertStringNotContainsString("buildAdminProgressScope('__all__')", $source);
    }

    public function test_score_dashboard_caches_chart_and_employee_progress(): void
    {
        $service = file_get_contents(module_path('AdminModule', 'Services/EmployeeDashboardService.php'));
        $scripts = file_get_contents(module_path('AdminModule', 'Resources/views/partials/_admin-team-progress-scripts.blade.php'));
        $deferred = file_get_contents(module_path('AdminModule', 'Resources/views/partials/_admin-team-progress-deferred.blade.php'));
        $charts = file_get_contents(public_path('assets/admin-module/js/employee-dashboard-charts.js'));

        $this->assertNotFalse($service);
        $this->assertNotFalse($scripts);
        $this->assertNotFalse($deferred);
        $this->assertNotFalse($charts);
        $this->assertStringContainsString("rank_marks_chart:v1:", $service);
        $this->assertStringContainsString("work_employee_progress:v1:", $service);
        $this->assertStringContainsString('data-progress-prefetch', $deferred);
        $this->assertStringContainsString('PROGRESS_SCOPE_TIMEOUT_MS', $scripts);
        $this->assertStringContainsString('chartReloadRequests', $charts);
    }
}
