<?php

namespace Modules\AdminModule\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

class AdminDashboardCache
{
    /** Long enough that opening the dashboard is not a cold rebuild every couple of minutes. */
    public const METRICS_TTL = 600;

    public static function rememberMetrics(string $key, Closure $callback): mixed
    {
        return Cache::remember("admin_dashboard_metrics:{$key}", self::METRICS_TTL, $callback);
    }

    public static function forgetMetrics(): void
    {
        $keys = [
            'financial_summary:v3',
            'revenue_totals:v1',
            'top_providers:v1',
            'top_customers:v1',
            'operations_dashboard:v1',
            'operations_dashboard:v2',
            'work_team_progress:v4:'.date('Y-m').':'.date('Y-m-d'),
            'team_rank:daily:'.date('Y-m-d'),
            'team_rank:monthly:'.date('Y-m'),
            'work_attention:v2:admin:'.date('Y-m-d'),
        ];

        foreach ($keys as $key) {
            Cache::forget("admin_dashboard_metrics:{$key}");
        }

        $year = (int) date('Y');
        for ($y = $year - 2; $y <= $year + 1; $y++) {
            Cache::forget("admin_dashboard_metrics:revenue_by_month:{$y}");
            Cache::forget("admin_dashboard_metrics:commission_adj:{$y}");
        }
    }
}
