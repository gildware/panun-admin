<?php

namespace App\Observers;

use Modules\AdminModule\Services\AdminDashboardCache;

class AdminWorkDashboardCacheObserver
{
    public bool $afterCommit = true;

    public function created($model): void
    {
        AdminDashboardCache::forgetWorkMetrics();
    }

    public function updated($model): void
    {
        AdminDashboardCache::forgetWorkMetrics();
    }

    public function deleted($model): void
    {
        AdminDashboardCache::forgetWorkMetrics();
    }

    public function restored($model): void
    {
        AdminDashboardCache::forgetWorkMetrics();
    }

    public function forceDeleted($model): void
    {
        AdminDashboardCache::forgetWorkMetrics();
    }
}
