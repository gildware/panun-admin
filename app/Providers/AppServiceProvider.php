<?php

namespace App\Providers;

use App\Routing\StaticAwareUrlGenerator;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\UrlGenerator as LaravelUrlGenerator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Laravel\Passport\Passport;
use Modules\AddonModule\Traits\AddonHelper;
use Modules\BusinessSettingsModule\Entities\BusinessSettings;

ini_set('memory_limit', '512M');

class AppServiceProvider extends ServiceProvider
{
    use AddonHelper;

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        require_once app_path('Lib/UserFcmDeviceHelpers.php');
        require_once app_path('Lib/NotificationMessageHelpers.php');
        require_once app_path('Lib/MobileInboxNotificationHelpers.php');
        require_once app_path('Lib/AdminInboxNotificationHelpers.php');
        require_once app_path('Lib/AppCustomRequestNotificationHelpers.php');
        require_once app_path('Lib/AdminInboxNotificationAvatarHelpers.php');
        require_once base_path('Modules/PromotionManagement/Lib/Promotion.php');

        // Serve public/assets/* from R2/CDN when STATIC_ASSET_URL is set; keep /storage on origin.
        $this->app->extend('url', function (LaravelUrlGenerator $url, $app) {
            if ($url instanceof StaticAwareUrlGenerator) {
                return $url;
            }

            $generator = new StaticAwareUrlGenerator(
                $app['router']->getRoutes(),
                $app->rebinding('request', function ($app, $request) {
                    $app['url']->setRequest($request);
                }),
                $app['config']['app.asset_url'] ?? null
            );

            $generator->setSessionResolver(function () use ($app) {
                return $app['session'] ?? null;
            });

            $generator->setKeyResolver(function () use ($app) {
                $config = $app->make('config');

                return [$config->get('app.key'), ...($config->get('app.previous_keys') ?? [])];
            });

            return $generator;
        });

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if ($event->connection->getDriverName() !== 'mysql') {
                return;
            }

            $timeoutMs = (int) config('database.mysql_max_execution_time', 30000);
            if ($timeoutMs <= 0) {
                return;
            }

            // Use PDO directly. Connection::statement() treats a refused MySQL
            // socket as a lost connection and reconnects, which fires this
            // event again and can exhaust memory during Docker image builds.
            static $applying = false;
            if ($applying) {
                return;
            }

            try {
                $applying = true;
                $pdo = $event->connection->getPdo();
                if ($pdo instanceof \PDO) {
                    $pdo->exec('SET SESSION max_execution_time = '.$timeoutMs);
                }
            } catch (\Throwable) {
            } finally {
                $applying = false;
            }
        });
    }

    /**
     * Bootstrap any application services.
     *
     */
    public function boot(Request $request)
    {
        if(env('FORCE_HTTPS', false)) {
            \URL::forceScheme('https');
        }

        Config::set('addon_admin_routes', Cache::remember('addon_admin_routes', 3600, fn () => $this->get_addon_admin_routes()));
        Config::set('get_payment_publish_status', Cache::remember('get_payment_publish_status', 3600, fn () => $this->get_payment_publish_status()));

        try {
            Config::set('default_pagination', 25);
            Paginator::useBootstrap();
        } catch (\Exception $ex) {
            info($ex);
        }

        URL::defaults(['channel' => 'whatsapp']);
    }

    protected function registerAliases(array $aliases): void
    {
        $loader = AliasLoader::getInstance();

        foreach ($aliases as $alias => $class) {
            if (class_exists($class)) {
                $loader->alias($alias, $class);
            }
        }
    }
}
