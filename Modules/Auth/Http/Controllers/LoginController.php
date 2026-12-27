<?php

namespace Modules\Auth\Http\Controllers;

use Brian2694\Toastr\Facades\Toastr;
use Carbon\CarbonInterval;
use Exception;
use GuzzleHttp\Client;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\ProviderManagement\Services\ProviderManualPerformanceEnforcement;
use Modules\UserManagement\Entities\User;

class LoginController extends Controller
{
    private User $user;
    private array $validation_array = [
        'email_or_phone' => 'required',
        'password' => 'required',
    ];

    public function __construct(User $user)
    {
        $this->user = $user;
        $this->middleware(function ($request, $next) {
            if ($request->user() !== null && in_array($request->user()->user_type, ADMIN_USER_TYPES)) {
                return redirect()->route('admin.workspace.choose');
            } elseif ($request->user() !== null && in_array($request->user()->user_type, PROVIDER_USER_TYPES)) {
                return redirect('provider/dashboard');
            }
            return $next($request);
        })->except('logout');
    }

    /**
     * Display a listing of the resource.
     * @return Application|Factory|View
     */
    public function loginForm(): Application|Factory|View
    {
        return view('auth::admin-login');
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return RedirectResponse
     */
    public function adminLogin(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'email_or_phone' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email_or_phone.required' => 'Email is required.',
            'email_or_phone.email' => 'Enter a valid email address.',
            'password.required' => 'Password is required.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only('email_or_phone'));
        }

        $recaptcha = business_config('recaptcha', 'third_party');

        if (isset($recaptcha) && $recaptcha->is_active) {
            $request->validate([
                'g-recaptcha-response' => [
                    function ($attribute, $value, $fail) use ($recaptcha) {
                        $secret_key = $recaptcha->live_values['secret_key'];

                        $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
                            'secret' => $secret_key,
                            'response' => $value,
                            'remoteip' => \request()->ip(),
                        ]);

                        if (!$response->successful()) {
                            $fail(translate('ReCaptcha Failed'));
                        }
                    },
                ],
            ]);
        }


        $user = $this->user->where(function ($query) use ($request) {
            $query->where('phone', $request['email_or_phone'])
                ->orWhere('email', $request['email_or_phone']);
        })->ofType(ADMIN_USER_TYPES)->first();

        if (isset($user) && Hash::check($request['password'], $user['password'])) {
            $canLogin = $user->is_active
                && ($user->user_type === 'super-admin'
                    || ($user->roles->count() > 0 && $user->roles[0]->is_active));

            if ($canLogin) {
                $remember = $request->has('remember');
                auth()->login($user, $remember);
                if ($remember) {
                    cookie()->queue('remember_email', $request->email_or_phone, 43200);
                    cookie()->queue('remember_password', $request->password, 43200);
                    cookie()->queue('remember_checked', true, 43200);
                    setcookie('admin_logged_in', 'true', time() + (86400 * 30), "/");
                } else {
                    cookie()->queue(cookie()->forget('remember_email'));
                    cookie()->queue(cookie()->forget('remember_password'));
                    cookie()->queue(cookie()->forget('remember_checked'));
                }
                if (!adminSetupGuideWelcomeAcknowledged($user->id)) {
                    session(['admin_show_setup_welcome' => true]);
                }
                $resolvedDevice = app(\Modules\AdminModule\Services\StaffDeviceService::class)->resolveDevice($request);
                $deviceType = $resolvedDevice['device_type'];
                $sessionId = $request->hasSession() ? $request->session()->getId() : null;
                app(StaffPresenceService::class)->markOnlineOnLogin(auth()->user(), $request->ip(), $deviceType, $sessionId, $resolvedDevice);
                app(\Modules\AdminModule\Services\StaffActivityTracker::class)->logAuth(auth()->user(), 'auth.login', $request->ip(), $deviceType);
                app(\Modules\ChattingModule\Services\StaffGroupChannelService::class)->ensureGroupForUser(auth()->user());
                return redirect()->route('admin.workspace.choose');
            }

            return back()
                ->withInput($request->only('email_or_phone'))
                ->withErrors(['login' => translate(ACCOUNT_DISABLED['message'])]);
        }

        return back()
            ->withInput($request->only('email_or_phone'))
            ->withErrors(['login' => 'The email or password is incorrect.']);
    }

    /**
     * Display a listing of the resource.
     * @return Application|Factory|View
     */
    public function providerLoginForm(): Application|Factory|View
    {
        return view('auth::provider-login');
    }

    /**
     * @param Request $request
     * @return \Illuminate\Foundation\Application|View|Factory|Redirector|Application|RedirectResponse
     * @throws Exception
     */
    public function providerLogin(Request $request): View|Factory|\Illuminate\Foundation\Application|Redirector|RedirectResponse|Application
    {
        $request->validate($this->validation_array);

        $recaptcha = business_config('recaptcha', 'third_party');

        if (isset($recaptcha) && $recaptcha->is_active) {
            $request->validate([
                'g-recaptcha-response' => [
                    function ($attribute, $value, $fail) use ($recaptcha) {
                        $secret_key = $recaptcha->live_values['secret_key'];

                        $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
                            'secret' => $secret_key,
                            'response' => $value,
                            'remoteip' => \request()->ip(),
                        ]);

                        if (!$response->successful()) {
                            $fail(translate('ReCaptcha Failed'));
                        }
                    },
                ],
            ]);
        }

        $user = $this->user
            ->with(['provider'])
            ->where(function ($query) use ($request) {
                $query->where('phone', $request['email_or_phone'])
                    ->orWhere('email', $request['email_or_phone']);
            })
            ->ofType(PROVIDER_USER_TYPES)
            ->first();

        if (!isset($user)) {
            Toastr::error(translate(AUTH_LOGIN_404['message']));
            return redirect(route('provider.auth.login'));
        }

        $temp_block_time = business_config('temporary_login_block_time', 'otp_login_setup')?->live_values ?? 600;

        if ($user->is_temp_blocked) {
            if (isset($user->temp_block_time) && Carbon::parse($user->temp_block_time)->DiffInSeconds() <= $temp_block_time) {
                $time = $temp_block_time - Carbon::parse($user->temp_block_time)->DiffInSeconds();
                Toastr::error(translate('Your account is temporarily blocked. Please_try_again_after_') . CarbonInterval::seconds($time)->cascade()->forHumans());
                return redirect(route('provider.auth.login'));
            }

            $user->login_hit_count = 0;
            $user->is_temp_blocked = 0;
            $user->temp_block_time = null;
            $user->save();
        }

        if (!Hash::check($request['password'], $user['password'])) {
            self::update_user_hit_count($user);
            Toastr::error(translate(AUTH_LOGIN_401['message']));
            return redirect(route('provider.auth.login'));
        }

        $phone_verification = login_setup('phone_verification')?->value ?? 0;
        if ($phone_verification && !$user->is_phone_verified) {
            self::update_user_hit_count($user);
            Toastr::error(translate('Verify your account'));
            return view('auth::verification.send-otp', compact('user'));
        }

        $email_verification = login_setup('email_verification')?->value ?? 0;
        if ($email_verification && !$user->is_email_verified) {
            self::update_user_hit_count($user);
            Toastr::error(translate('Verify your account'));
            return view('auth::verification.send-otp', compact('user'));
        }

        if ($user->provider->is_approved == '2') {
            self::update_user_hit_count($user);
            Toastr::error(translate(PROVIDER_ACCOUNT_NOT_APPROVED['message']));
            return redirect(route('provider.auth.login'));
        }

        if ($user->provider->is_approved == '0') {
            self::update_user_hit_count($user);
            Toastr::error(translate(ACCOUNT_REJECTED['message']));
            return redirect(route('provider.auth.login'));
        }

        if (!$user->is_active || !$user->provider->is_active) {
            self::update_user_hit_count($user);
            Toastr::error(translate(ACCOUNT_DISABLED['message']));
            return redirect(route('provider.auth.login'));
        }

        if ($manualBlock = ProviderManualPerformanceEnforcement::resolveLoginBlockMessage($user)) {
            self::update_user_hit_count($user);
            Toastr::error($manualBlock);
            return redirect(route('provider.auth.login'));
        }

        if (isset($user->temp_block_time) && Carbon::parse($user->temp_block_time)->DiffInSeconds() <= $temp_block_time) {
            $time = $temp_block_time - Carbon::parse($user->temp_block_time)->DiffInSeconds();
            Toastr::error(translate('Try_again_after') . ' ' . CarbonInterval::seconds($time)->cascade()->forHumans());
            return redirect()->route('provider.dashboard');
        }

        $remember = $request->has('remember_me');

        auth()->login($user, $remember);
        if ($remember) {
            cookie()->queue('provider_remember_email', $request->email_or_phone, 43200);
            cookie()->queue('provider_remember_password', $request->password, 43200);
            cookie()->queue('provider_remember_checked', true, 43200);
        } else {
            cookie()->queue(cookie()->forget('provider_remember_email'));
            cookie()->queue(cookie()->forget('provider_remember_password'));
            cookie()->queue(cookie()->forget('provider_remember_checked'));
        }

        return redirect()->route('provider.dashboard');
    }

    public function update_user_hit_count($user): void
    {
        $max_login_hit = business_config('maximum_login_hit', 'otp_login_setup')?->live_values ?? 5;

        $user->login_hit_count += 1;
        if ($user->login_hit_count >= $max_login_hit) {
            $user->is_temp_blocked = 1;
            $user->temp_block_time = now();
        }
        $user->save();
    }


    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return JsonResponse
     */
    public function customerLogin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->validation_array);
        if ($validator->fails()) return response()->json(response_formatter(AUTH_LOGIN_403, null, error_processor($validator)), 403);

        $user = $this->user->ofType(CUSTOMER_USER_TYPES)
            ->where(function ($q) use ($request) {
                $q->where('phone', $request['email_or_phone'])
                    ->orWhere('email', $request['email_or_phone']);
            })
            ->first();
        // Same number typed in another notation (+91 / 91 / 10 digits).
        $user ??= User::findByContactPhoneScoped((string) $request['email_or_phone'], CUSTOMER_USER_TYPES);

        if (isset($user) && Hash::check($request['password'], $user['password'])) {
            if ($manualBlock = $this->resolveManualPerformanceBlockForCustomer($user)) {
                return response()->json(response_formatter([
                    'response_code' => 'auth_login_401',
                    'message' => $manualBlock,
                ]), 401);
            }
            if ($user->is_active) {
                return response()->json(response_formatter(AUTH_LOGIN_200, self::authenticate($user, SERVICEMAN_APP_ACCESS)), 200);
            }
            return response()->json(response_formatter(DEFAULT_USER_DISABLED_401), 401);
        }

        return response()->json(response_formatter(AUTH_LOGIN_401), 401);
    }


    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return JsonResponse
     */
    public function servicemanLogin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'password' => 'required',
        ]);

        if ($validator->fails()) return response()->json(response_formatter(AUTH_LOGIN_403, null, error_processor($validator)), 403);

        $user = $this->user->where(['phone' => $request['phone']])->ofType([SERVICEMAN_USER_TYPES])->first();

        if (isset($user) && Hash::check($request['password'], $user['password'])) {
            if ($user->is_active) {
                return response()->json(response_formatter(AUTH_LOGIN_200, self::authenticate($user, SERVICEMAN_APP_ACCESS)), 200);
            }
            return response()->json(response_formatter(DEFAULT_USER_DISABLED_401), 401);
        }

        return response()->json(response_formatter(AUTH_LOGIN_401), 401);
    }


    public function socialCustomerLogin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            'unique_id' => 'required',
            'email' => 'required',
            'medium' => 'required|in:google,facebook',
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $client = new Client();
        $token = $request['token'];
        $email = $request['email'];
        $unique_id = $request['unique_id'];

        try {
            if ($request['medium'] == 'google') {
                $res = $client->request('GET', 'https://www.googleapis.com/oauth2/v1/userinfo?access_token=' . $token);
                $data = json_decode($res->getBody()->getContents(), true);
            } elseif ($request['medium'] == 'facebook') {
                $res = $client->request('GET', 'https://graph.facebook.com/' . $unique_id . '?access_token=' . $token . '&&fields=name,email');
                $data = json_decode($res->getBody()->getContents(), true);
            }
        } catch (Exception $exception) {
            return response()->json(response_formatter(DEFAULT_401), 200);
        }

        if (strcmp($email, $data['email']) === 0) {
            $user = $this->user->where('email', $request['email'])
                ->ofType(CUSTOMER_USER_TYPES)
                ->first();

            if (!isset($user)) {
                $name = explode(' ', $data['name']);
                if (count($name) > 1) {
                    $fast_name = implode(" ", array_slice($name, 0, -1));
                    $last_name = end($name);
                } else {
                    $fast_name = implode(" ", $name);
                    $last_name = '';
                }

                $user = $this->user;
                $user->first_name = $fast_name;
                $user->last_name = $last_name;
                $user->email = $data['email'];
                $user->phone = null;
                $user->profile_image = 'def.png';
                $user->date_of_birth = date('y-m-d');
                $user->gender = 'others';
                $user->password = bcrypt($request->ip());
                $user->user_type = 'customer';
                $user->is_active = 1;
                $user->save();
            }

            if ($manualBlock = $this->resolveManualPerformanceBlockForCustomer($user)) {
                return response()->json(response_formatter([
                    'response_code' => 'auth_login_401',
                    'message' => $manualBlock,
                ]), 401);
            }

            return response()->json(response_formatter(AUTH_LOGIN_200, self::authenticate($user, CUSTOMER_PANEL_ACCESS)), 200);
        }

        return response()->json(response_formatter(DEFAULT_404), 401);
    }

    /**
     * Show the form for creating a new resource.
     * @param $user
     * @param $access_type
     * @return array
     */
    protected function authenticate($user, $access_type): array
    {
        return ['token' => $user->createToken($access_type)->accessToken, 'is_active' => $user['is_active']];
    }

    /**
     * Show the form for creating a new resource.
     * @param Request $request
     * @return RedirectResponse
     */
    public function logout(Request $request): RedirectResponse
    {
        if (auth()->user()) {
            if (is_impersonating()) {
                app(\Modules\AdminModule\Services\ImpersonationService::class)->leave();
            }

            $redirect_route = in_array(auth()->user()->user_type, ADMIN_USER_TYPES) ? 'admin.auth.login' : 'provider.auth.login';

            if (in_array(auth()->user()->user_type, ADMIN_USER_TYPES)) {
                $resolvedDevice = app(\Modules\AdminModule\Services\StaffDeviceService::class)->resolveDevice($request);
                $deviceType = $resolvedDevice['device_type'];
                $sessionId = $request->hasSession() ? $request->session()->getId() : null;
                app(\Modules\AdminModule\Services\StaffActivityTracker::class)->logAuth(auth()->user(), 'auth.logout', $request->ip(), $deviceType);
                app(StaffPresenceService::class)->markOffline(auth()->user(), 'logout', $request->ip(), $deviceType, $sessionId);
            } else {
                $request->session()->forget('modalClosed');
            }

            auth()->guard('web')->logout();
            return redirect()->route($redirect_route);
        }

        return redirect()->back();
    }

    private function resolveManualPerformanceBlockForCustomer(User $user): ?string
    {
        $status = (string) ($user->manual_performance_status ?? '');
        if ($status === 'blacklisted') {
            return translate('Your account is blacklisted. Please contact with admin');
        }

        if ($status === 'suspended') {
            $until = $user->performance_suspended_until ? Carbon::parse($user->performance_suspended_until) : null;
            if ($until && $until->isFuture()) {
                return translate('Your account is suspended until') . ' ' . $until->format('Y-m-d H:i');
            }

            $user->manual_performance_status = 'active';
            $user->performance_suspended_until = null;
            $user->save();
        }

        return null;
    }
}
