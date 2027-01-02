<?php

namespace Modules\AdminModule\Http\Middleware;

use App\Support\AdminWorkspace;
use Brian2694\Toastr\Facades\Toastr;
use Closure;
use Illuminate\Http\Request;

class AdminMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if (auth()->check() && in_array(auth()->user()->user_type, ADMIN_USER_TYPES)) {

            $user = auth()->user();

            if ($user->user_type === 'admin-employee') {
                if ($user->is_active == 0) {
                    auth()->guard('web')->logout();

                    return $this->deny(
                        $request,
                        translate('Your account is inactive. Please contact the admin.'),
                        'warning'
                    );
                }

                $role = $user->roles->first();
                if (!$role || $role->is_active == 0) {
                    auth()->guard('web')->logout();

                    return $this->deny(
                        $request,
                        translate('Your role is inactive or not assigned. Please contact the admin.'),
                        'warning'
                    );
                }

                if (
                    (AdminWorkspace::requestIsSettings($request) && ! AdminWorkspace::userCanEnter(AdminWorkspace::SETTINGS))
                    || (AdminWorkspace::requestIsAccounts($request) && ! AdminWorkspace::userCanEnter(AdminWorkspace::ACCOUNTS))
                ) {
                    abort(403);
                }
            }

            $wrapupResponse = $this->redirectIfCallWrapupPending($request, $user);
            if ($wrapupResponse) {
                return $wrapupResponse;
            }

            $callbackLockResponse = $this->redirectIfCallbackLockPending($request, $user);
            if ($callbackLockResponse) {
                return $callbackLockResponse;
            }

            $followupLockResponse = $this->redirectIfFollowupLockPending($request, $user);
            if ($followupLockResponse) {
                return $followupLockResponse;
            }

            return $next($request);
        }

        return $this->deny($request, ACCESS_DENIED['message'] ?? 'Unauthorized', 'info');
    }

    private function redirectIfCallWrapupPending(Request $request, $user)
    {
        if (! $user instanceof \Modules\UserManagement\Entities\User) {
            return null;
        }

        if (! \Illuminate\Support\Facades\Schema::hasTable('superfone_calls')
            || ! \Illuminate\Support\Facades\Schema::hasColumn('superfone_calls', 'wrapup_required_at')) {
            return null;
        }

        $wrapup = app(\Modules\LeadManagement\Services\CallWrapupService::class);
        $pending = $wrapup->pendingLockFor($user);
        if (! $pending || $wrapup->requestAllowedDuringWrapup($request, $pending)) {
            return null;
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return null;
        }

        $url = route('admin.dashboard');
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => translate('Finish_this_call_before_continuing'),
                'wrapup_url' => $url,
            ], 423);
        }

        Toastr::error(translate('Finish_this_call_before_continuing'));

        return redirect()->back();
    }

    private function redirectIfCallbackLockPending(Request $request, $user)
    {
        if (! $user instanceof \Modules\UserManagement\Entities\User) {
            return null;
        }

        $lock = app(\Modules\AdminModule\Services\CallbackLockService::class);
        $pending = $lock->pendingLockFor($user);
        if (! $pending || $lock->requestAllowedDuringLock($request, $pending)) {
            return null;
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return null;
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'ok' => false,
                'message' => translate('Finish_this_callback_before_continuing'),
            ], 423);
        }

        Toastr::error(translate('Finish_this_callback_before_continuing'));

        return redirect()->back();
    }

    private function redirectIfFollowupLockPending(Request $request, $user)
    {
        if (! $user instanceof \Modules\UserManagement\Entities\User) {
            return null;
        }

        $lock = app(\Modules\AdminModule\Services\FollowupLockService::class);
        $pending = $lock->pendingLockFor($user);
        if (! $pending || $lock->requestAllowedDuringLock($request, $pending)) {
            return null;
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return null;
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'ok' => false,
                'message' => translate('Finish_this_follow_up_before_continuing'),
            ], 423);
        }

        Toastr::error(translate('Finish_this_follow_up_before_continuing'));

        return redirect()->back();
    }

    private function deny(Request $request, string $message, string $toastLevel)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 401);
        }

        Toastr::{$toastLevel}($message);

        return redirect('admin/auth/login');
    }
}
