<?php

use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Http\Middleware\{ApiHitLimitMiddleware,
    Authenticate,
    EncryptCookies,
    EnsureAdminApiUser,
    Localization,
    LocalizationMiddleware,
    MaintenanceMode,
    RedirectIfAuthenticated,
    Subscription,
    SubscriptionModalMiddleware,
    VerifyCsrfToken,
    ZoneAdder};
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\BidModule\Http\Middleware\EnsureBiddingIsActive;
use Modules\InAppCallModule\Http\Middleware\EnsureInAppCallIsActive;
use Modules\ProviderManagement\Http\Middleware\ProviderMiddleware;
use Modules\UserManagement\Http\Middleware\AdminModulePermission;
use Modules\UserManagement\Http\Middleware\DetectUser;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withSchedule(function (Schedule $schedule) {
        $schedule->command('voice:whatsapp-followup-auto-dispatch')
            ->everyFiveMinutes()
            ->withoutOverlapping(15);
        $schedule->command('leads:progress --only=track')->everyFiveMinutes()->withoutOverlapping(15);
        $schedule->command('work:assign-unowned')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('superfone:reconcile-webhooks')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('leads:progress --only=ai')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();
        $fastMinutes = max(1, (int) config('ai_manager.audit.fast_minutes', 5));
        $standardMinutes = max(1, (int) config('ai_manager.audit.standard_minutes', 30));
        $schedule->command('ai-manager:audit --tier=fast')->cron('*/'.$fastMinutes.' * * * *')->withoutOverlapping();
        $schedule->command('ai-manager:audit --tier=standard')->cron('*/'.$standardMinutes.' * * * *')->withoutOverlapping();
        $schedule->command('ai-manager:audit --tier=deep')->dailyAt((string) config('ai_manager.audit.deep_at', '02:00'))->timezone((string) config('ai_manager.timezone', 'Asia/Kolkata'))->withoutOverlapping();
        $schedule->command('ai-manager:escalate')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('ai-manager:digest --kind=employee')->dailyAt((string) config('ai_manager.digest.employee_at', '09:30'))->timezone((string) config('ai_manager.timezone', 'Asia/Kolkata'))->withoutOverlapping();
        $schedule->command('ai-manager:digest --kind=leaders')->dailyAt((string) config('ai_manager.digest.leaders_at', '10:00'))->timezone((string) config('ai_manager.timezone', 'Asia/Kolkata'))->withoutOverlapping();
        $schedule->command('ai-manager:daily-work-report')->dailyAt((string) config('ai_manager.digest.daily_work_at', '22:30'))->timezone((string) config('ai_manager.timezone', 'Asia/Kolkata'))->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware) {
        // Traefik/Dokploy terminates TLS; trust forwarded proto/host.
        $middleware->trustProxies(at: '*');
        $middleware->use([
//            TrustHosts::class,
            TrustProxies::class,
            HandleCors::class,
            PreventRequestsDuringMaintenance::class,
            ValidatePostSize::class,
            TrimStrings::class,
            ConvertEmptyStringsToNull::class,
            ZoneAdder::class
        ]);
        $middleware->group('web', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            Localization::class,
            SubscriptionModalMiddleware::class,
            MaintenanceMode::class,
        ]);
        $middleware->group('api', [
//           EnsureFrontendRequestsAreStateful::class,
            'throttle:180,1',
            SubstituteBindings::class,
            LocalizationMiddleware::class
        ]);
        /*
        |--------------------------------------------------------------------------
        | Route Middleware (Aliases)
        |--------------------------------------------------------------------------
        */
        $middleware->alias([
            'auth' => Authenticate::class,
            'auth.basic' => AuthenticateWithBasicAuth::class,
            'cache.headers' => SetCacheHeaders::class,
            'can' => Authorize::class,
            'guest' => RedirectIfAuthenticated::class,
            'password.confirm' => RequirePassword::class,
            'signed' => ValidateSignature::class,
            'throttle' => ThrottleRequests::class,
            'verified' => EnsureEmailIsVerified::class,
            'mpc' => AdminModulePermission::class,
            'hitLimiter' => ApiHitLimitMiddleware::class,
            'detectUser' => DetectUser::class,
            'admin' => \Modules\AdminModule\Http\Middleware\AdminMiddleware::class,
            'admin.api' => EnsureAdminApiUser::class,
            'provider' => ProviderMiddleware::class,
            'ensureBiddingIsActive' => EnsureBiddingIsActive::class,
            'ensureInAppCallIsActive' => EnsureInAppCallIsActive::class,
            'subscription' => Subscription::class,
            'callcenter.service' => \Modules\CallCenterModule\Http\Middleware\EnsureCallCenterServiceToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            $errors = [];
            foreach ($e->errors() as $field => $messages) {
                $errors[] = [
                    'error_code' => $field,
                    'message' => translate($messages[0]),
                ];
            }

            return response()->json(
                response_formatter(DEFAULT_400, null, $errors),
                400
            );
        });
    })
    ->create();

return $app;
