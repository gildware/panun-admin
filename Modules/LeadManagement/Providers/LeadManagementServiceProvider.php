<?php

namespace Modules\LeadManagement\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Factory;

class LeadManagementServiceProvider extends ServiceProvider
{
    protected $moduleName = 'LeadManagement';
    protected $moduleNameLower = 'leadmanagement';

    public function boot()
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));

        $this->registerProgressHooks();
        $this->registerLeadCallHooks();

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\LeadManagement\Console\LeadProgressCommand::class,
                \Modules\LeadManagement\Console\WhatsAppVoiceFollowupAutoDispatchCommand::class,
                \Modules\LeadManagement\Console\LeadSanityTestCommand::class,
                \Modules\LeadManagement\Console\RemapSuperfoneCallEmployeesCommand::class,
                \Modules\LeadManagement\Console\ReconcileSuperfoneWebhooksCommand::class,
            ]);
        }
    }

    private function registerLeadCallHooks(): void
    {
        \Modules\LeadManagement\Entities\Lead::deleted(function ($lead) {
            try {
                app(\Modules\LeadManagement\Services\SuperfoneCallService::class)
                    ->releaseCallsAfterLeadDeleted((int) $lead->id);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    private function registerProgressHooks(): void
    {
        $service = \Modules\LeadManagement\Services\LeadProgressService::class;
        $guard = function (callable $fn) use ($service) {
            if (! $service::ready()) {
                return;
            }
            try {
                $fn(app($service));
            } catch (\Throwable $e) {
                report($e);
            }
        };

        \Modules\LeadManagement\Entities\Lead::created(fn ($lead) => $guard(fn ($s) => $s->syncLifecycle($lead)));
        \Modules\LeadManagement\Entities\Lead::updated(function ($lead) use ($guard) {
            $lifecycle = $lead->wasChanged(['lead_type', 'non_responsive_at']);
            $followup = $lead->wasChanged(['next_followup_at', 'next_followup_reason']);
            $activity = $lead->wasChanged(['hunting_status', 'initial_call_recording_path']);
            if (! $lifecycle && ! $followup && ! $activity) {
                return;
            }
            $guard(function ($s) use ($lead, $lifecycle, $followup, $activity) {
                if ($lifecycle) {
                    $s->syncLifecycle($lead);
                }
                if ($followup) {
                    $s->syncFollowup($lead);
                }
                if ($activity && ($p = $s->ensure($lead))) {
                    $s->autoAdvance($lead, $p);
                }
            });
        });

        \Modules\LeadManagement\Entities\LeadTypeHistory::saved(function ($history) use ($guard) {
            if ($history->type !== \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER) {
                return;
            }
            $guard(function ($s) use ($history) {
                $lead = \Modules\LeadManagement\Entities\Lead::query()->find($history->lead_id);
                if ($lead) {
                    $s->syncLifecycle($lead);
                }
            });
        });

        \Modules\LeadManagement\Entities\LeadFollowup::created(fn ($followup) => $guard(fn ($s) => $s->onFollowup($followup)));
        \Modules\LeadManagement\Entities\LeadFollowup::updated(function ($followup) use ($guard) {
            if ($followup->wasChanged(['call_status', 'recording_path', 'conference_participants', 'called_party_type', 'called_provider_id', 'called_name', 'lead_id'])) {
                $guard(fn ($s) => $s->onFollowup($followup));
            }
        });
    }

    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'),
            $this->moduleNameLower
        );
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);
        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
    }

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
