<?php

namespace Modules\AdminModule\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

class AdminDashboardCache
{
    /** Long enough that opening the dashboard is not a cold rebuild every couple of minutes. */
    public const METRICS_TTL = 600;

    private const WORK_VERSION_KEY = 'admin_dashboard_metrics:work_version';

    public static function rememberMetrics(string $key, Closure $callback): mixed
    {
        return Cache::remember("admin_dashboard_metrics:{$key}", self::METRICS_TTL, $callback);
    }

    public static function rememberWorkMetrics(string $key, Closure $callback): mixed
    {
        $version = self::workVersion();

        return Cache::remember("admin_dashboard_metrics:{$key}:v{$version}", self::METRICS_TTL, $callback);
    }

    public static function workVersion(): string
    {
        try {
            $version = Cache::get(self::WORK_VERSION_KEY);
            if (is_string($version) && $version !== '') {
                return $version;
            }
        } catch (\Throwable) {
        }

        return '1';
    }

    public static function forgetWorkMetrics(): void
    {
        try {
            Cache::forever(
                self::WORK_VERSION_KEY,
                str_replace('.', '_', (string) microtime(true)).'_'.bin2hex(random_bytes(4)),
            );

            $keys = [
                'work_team_progress:v4:'.date('Y-m').':'.date('Y-m-d'),
                'team_rank:daily:'.date('Y-m-d'),
                'team_rank:monthly:'.date('Y-m'),
                'work_attention:v2:admin:'.date('Y-m-d'),
                'work_attention:v4:admin:'.date('Y-m-d'),
            ];

            foreach ($keys as $key) {
                Cache::forget("admin_dashboard_metrics:{$key}");
            }
        } catch (\Throwable) {
        }
    }

    public static function forgetMetrics(): void
    {
        self::forgetWorkMetrics();

        $keys = [
            'financial_summary:v3',
            'revenue_totals:v1',
            'top_providers:v1',
            'top_customers:v1',
            'operations_dashboard:v1',
            'operations_dashboard:v2',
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
