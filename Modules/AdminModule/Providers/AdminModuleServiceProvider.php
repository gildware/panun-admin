<?php

namespace Modules\AdminModule\Providers;

use App\Support\AdminChromeViewData;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Factory;

class AdminModuleServiceProvider extends ServiceProvider
{
    /**
     * @var string $moduleName
     */
    protected $moduleName = 'AdminModule';

    /**
     * @var string $moduleNameLower
     */
    protected $moduleNameLower = 'adminmodule';

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        try {
            \Modules\AdminModule\Services\AiManager\AiManagerSettings::apply();
        } catch (\Throwable) {
        }

        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->registerAdminMenuViewComposer();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\AdminModule\Console\BackfillStaffActivityReplyAssignCommand::class,
                \Modules\AdminModule\Console\SyncProcessGuideMiroBoardCommand::class,
                \Modules\AdminModule\Console\LayoutProcessGuideBoardCommand::class,
                \Modules\AdminModule\Console\WorkflowGateTestCommand::class,
                \Modules\AdminModule\Console\AccruePeopleLeaveCommand::class,
                \Modules\AdminModule\Console\AiManagerAuditCommand::class,
                \Modules\AdminModule\Console\AiManagerEscalateCommand::class,
                \Modules\AdminModule\Console\AiManagerDigestCommand::class,
                \Modules\AdminModule\Console\AiManagerDailyWorkReportCommand::class,
                \Modules\AdminModule\Console\AssistantBuildCatalogCommand::class,
                \Modules\AdminModule\Console\BuildLeadQualificationCourseCommand::class,
                \Modules\AdminModule\Console\BuildServiceProviderAgreementCourseCommand::class,
                \Modules\AdminModule\Console\SweepStaffPresenceCommand::class,
                \Modules\AdminModule\Console\RunStaffShiftWatchdogCommand::class,
                \Modules\AdminModule\Console\AuditSuperfoneCallPanelCommand::class,
                \Modules\AdminModule\Console\AssignUnownedOpenWorkCommand::class,
            ]);
        }
    }

    protected function registerAdminMenuViewComposer(): void
    {
        View::composer([
            'adminmodule::layouts.partials._top-chrome',
            'adminmodule::layouts.partials._header',
        ], function ($view) {
            $view->with(AdminChromeViewData::forView());
        });
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);

        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (\Config::get('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }
        return $paths;
    }
}
