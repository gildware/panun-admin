<?php

namespace Modules\CustomerModule\Http\Controllers\Web\Admin;

use App\Traits\UploadSizeHelperTrait;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Services\BookingFinancialSettlementService;
use Modules\CustomerModule\Emails\CustomerRegistrationMail;
use Modules\ProviderManagement\Entities\CustomerIncident;
use Modules\ProviderManagement\Services\CustomerPerformanceService;
use Modules\ReviewModule\Entities\Review;
use Modules\ReviewModule\Entities\ProviderCustomerReview;
use Modules\TransactionModule\Entities\LedgerTransaction;
use Modules\TransactionModule\Entities\Transaction;
use Modules\UserManagement\Entities\User;
use Modules\UserManagement\Entities\UserAddress;
use Modules\UserManagement\Entities\UserVerification;
use Modules\WhatsAppModule\Services\BookingWhatsAppNotificationService;
use Modules\WhatsAppModule\Services\LedgerPaymentWhatsAppService;
use Modules\WhatsAppModule\Services\WhatsAppMessagePersistenceService;
use Modules\ZoneManagement\Services\ZoneGeometryService;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\StreamedResponse;
use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class CustomerController extends Controller
{
    protected User $user;
    private Booking $booking;
    private Review $review;
    private UserAddress $address;
    private UserVerification $userVerification;

    use AuthorizesRequests;
    use UploadSizeHelperTrait;

    public function __construct(Booking $booking, User $user, Review $review, UserAddress $address, UserVerification $userVerification)
    {
        $this->booking = $booking;
        $this->user = $user;
        $this->review = $review;
        $this->address = $address;
        $this->userVerification = $userVerification;
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function create(Request $request): View|Factory|Application
    {
        $this->authorize('customer_add');
        return view('customermodule::admin.create');
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index(Request $request): View|Factory|Application
    {
        $this->authorize('customer_view');
        $search = $request->has('search') ? $request['search'] : '';
        $status = $request->has('status') ? $request['status'] : 'all';
        $from = $request->get('from', '');
        $to = $request->get('to', '');
        $sort_by = $request->get('sort_by', 'latest');
        $limit = $request->get('limit');
        $ratingFilter = $request->get('rating_filter', 'all');
        $appFilter = $request->get('app_filter', 'all');

        $queryParam = [
            'search' => $search,
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'sort_by' => $sort_by,
            'limit' => $limit,
            'rating_filter' => $ratingFilter,
            'app_filter' => $appFilter,
        ];

        $query = $this->user->withCount([
            'bookings',
            'fcmDevices as fcm_devices_count',
            'tokens as app_login_sessions_count',
            'tokens as active_app_sessions_count' => function ($query) {
                $query->where('revoked', false)
                    ->where(function ($inner) {
                        $inner->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    });
            },
        ])->inCustomerDirectory();

        $query = $this->applyCustomerDirectoryListFilters($query, $request);

        if (isset($limit) && $limit > 0) {
            $customers = $query->take($limit)->get(); // limit results
            $perPage = pagination_limit();
            $page =  $request?->page ?? 1;
            $offset = ($page - 1) * $perPage;
            $itemsForCurrentPage = $customers->slice($offset, $perPage);
            $customers = new \Illuminate\Pagination\LengthAwarePaginator(
                $itemsForCurrentPage,
                $customers->count(),
                $perPage,
                $page,
                ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
            );
        } else {
            $customers = $query
                ->paginate(pagination_limit())
                ->appends($queryParam);
        }


        return view('customermodule::admin.list', compact('customers', 'search', 'status', 'queryParam'));
    }

    /**
     * Show top customers by performance score (highest first), among those with at least one completed booking.
     */
    public function topCustomers(Request $request): View|Factory|Application
    {
        $this->authorize('customer_view');

        $customers = $this->user
            ->inCustomerDirectory()
            ->withCount(['bookings as completed_bookings_count' => function ($query) {
                $query->ofBookingStatus('completed');
            }])
            ->having('completed_bookings_count', '>', 0)
            ->get();

        $performanceService = app(CustomerPerformanceService::class);
        $metrics = $performanceService->getAggregatedCustomerPerformanceMetrics($customers->pluck('id')->all());

        $customers = $customers
            ->sort(function ($a, $b) use ($metrics) {
                $sa = (int) ($metrics->get($a->id)->performance_score ?? 0);
                $sb = (int) ($metrics->get($b->id)->performance_score ?? 0);
                if ($sa !== $sb) {
                    return $sb <=> $sa;
                }

                return ($b->completed_bookings_count ?? 0) <=> ($a->completed_bookings_count ?? 0);
            })
            ->values()
            ->take(20)
            ->map(function ($customer) use ($metrics) {
                $customer->performance_score = (int) ($metrics->get($customer->id)->performance_score ?? 0);

                return $customer;
            });

        return view('customermodule::admin.top_customers', compact('customers'));
    }

    /**
     * Store a newly created resource in storage.
     * @param Request $request
     * @return RedirectResponse
     * @throws AuthorizationException
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('customer_add');

        $check = $this->validateUploadedFile($request, ['profile_image']);
        if ($check !== true) {
            return $check;
        }

        $request->validate([
            'first_name' => 'required',
            'last_name' => 'required',
            'email' => 'nullable|email|unique:users,email',
            'phone' => [
                'required',
                'regex:/^([0-9\s\-\+\(\)]*)$/',
                'min:8',
                User::customerPhoneFormatRule(),
                User::uniquePhoneAmongUserTypesRule(null, CUSTOMER_USER_TYPES),
            ],
            'password' => 'required|min:6',
            'confirm_password' => 'same:password',
            'gender' => 'in:male,female,others',
            'profile_image' => 'image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),
        ]);

        $password = $request->password;

        $user = $this->user;
        $user->first_name = $request->first_name;
        $user->last_name = $request->last_name;
        $user->email = $request->filled('email') ? $request->email : null;
        $user->phone = $request->phone;
        $user->profile_image = $request->has('profile_image')
            ? media_file_uploader(
                \App\Support\MediaStoragePath::customerProfileDirFromName(trim($request->first_name.' '.$request->last_name)),
                APPLICATION_IMAGE_FORMAT,
                $request->profile_image
            )
            : 'default.png';
        $user->date_of_birth = $request->date_of_birth;
        $user->gender = $request->gender ?? 'male';
        $user->password = bcrypt($request->password);
        $user->user_type = 'customer';
        $user->customer_app_access = true;
        $user->is_active = 1;
        $user->save();

        try {
            $otp = env('APP_ENV') != 'live' ? '1234' : rand(1000, 9999);

            $webUrl = business_config('web_url', 'landing_button_and_links');
            $identity = $user->email ?? $user->phone;
            $identityType = $user->email ? 'email' : 'phone';
            $token = base64_encode(json_encode(["identity" => $identity, "identity_type" => $identityType, "otp" => $otp, "from_url" => 1]));

            if (str_ends_with($webUrl->live_values, '/')) {
                $url = $webUrl->live_values . 'change-password?token=' . urlencode($token);
            } else {
                $url = $webUrl->live_values . '/change-password?token=' . urlencode($token);
            }
            $regByAdmin = isNotificationActive(null, 'registration', 'email', 'user');
            if ($regByAdmin && $user->email) {
                $emailStatus = business_config('email_config_status', 'email_config')->live_values;

                if($emailStatus){
                    try {
                        Mail::to($user->email)->send(new CustomerRegistrationMail($user, $password, $otp, $url));
                    }catch (\Exception $exception){
                        //
                    }
                }
            }

            $this->userVerification->updateOrCreate([
                'identity' => $identity,
                'identity_type' => $identityType
            ], [
                'identity' => $identity,
                'identity_type' => $identityType,
                'user_id' => null,
                'otp' => $otp,
                'expires_at' => now()->addMinute(60),
            ]);


        } catch (\Exception $exception) {
            info($exception);
        }

        Toastr::success(translate(REGISTRATION_200['message']));
        return back();
    }

    /**
     * Quickly store a new customer from admin (e.g., booking form) with a default password.
     *
     * @param Request $request
     * @return JsonResponse
     * @throws AuthorizationException
     */
    public function quickStore(Request $request): JsonResponse
    {
        $this->authorize('customer_add');

        $validator = Validator::make($request->all(), [
            'first_name' => 'required',
            'last_name' => 'required',
            'email' => 'nullable|email|unique:users,email',
            'phone' => [
                'required',
                'regex:/^([0-9\s\-\+\(\)]*)$/',
                'min:8',
                User::customerPhoneFormatRule(),
                User::uniquePhoneAmongUserTypesRule(null, CUSTOMER_USER_TYPES),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        $defaultPassword = config('app.default_customer_password', '12345678');

        $user = new User();
        $user->first_name = $request->first_name;
        $user->last_name = $request->last_name;
        $user->email = $request->filled('email') ? $request->email : null;
        $user->phone = $request->phone;
        $user->profile_image = 'default.png';
        $user->gender = 'male';
        $user->password = bcrypt($defaultPassword);
        $user->user_type = 'customer';
        $user->customer_app_access = true;
        $user->is_active = 1;
        $user->save();

        return response()->json([
            'id' => $user->id,
            'name' => trim($user->first_name . ' ' . $user->last_name),
            'phone' => $user->phone,
        ], 200);
    }

    /**
     * Get all addresses for a given customer.
     *
     * @param string $id
     * @return JsonResponse
     * @throws AuthorizationException
     */
    public function addresses(string $id): JsonResponse
    {
        $this->authorize('customer_view');

        $addresses = $this->address
            ->where('user_id', $id)
            ->get(['id', 'address_label', 'address', 'landmark', 'lat', 'lon']);

        return response()->json($addresses, 200);
    }

    /**
     * Single address for admin quick edit (booking flow, customer detail).
     */
    public function quickShowAddress(string $id, string $addressId): JsonResponse
    {
        $this->authorize('customer_view');

        $address = $this->address
            ->where('user_id', $id)
            ->where('id', $addressId)
            ->first(['id', 'address', 'address_label', 'landmark', 'lat', 'lon']);

        if (!$address) {
            return response()->json(['message' => translate('not_found')], 404);
        }

        return response()->json($address, 200);
    }

    /**
     * Update address using the same fields as quickStoreAddress.
     */
    public function quickUpdateAddress(Request $request, string $id, string $addressId): JsonResponse
    {
        if (!$request->user()->can('customer_update') && !$request->user()->can('customer_add')) {
            throw new AuthorizationException();
        }

        $validator = Validator::make($request->all(), [
            'address' => 'required|string',
            'address_label' => 'required|string|max:191',
            'landmark' => 'nullable|string|max:500',
            'lat' => 'nullable|string|max:191',
            'lon' => 'nullable|string|max:191',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        $address = $this->address
            ->where('user_id', $id)
            ->where('id', $addressId)
            ->first();

        if (!$address) {
            return response()->json(['message' => translate('not_found')], 404);
        }

        $address->address = $request->address;
        $address->address_label = $request->address_label;
        $address->landmark = $request->landmark;
        $address->lat = $request->lat;
        $address->lon = $request->lon;
        $address->city = null;
        $address->street = null;
        $address->zip_code = null;
        $address->country = null;
        $this->applyZoneIdFromCoords($address, $request->lat, $request->lon);
        $address->save();

        return response()->json([
            'id' => $address->id,
            'label' => $address->address_label,
            'full_address' => $this->formatSimplifiedFullAddress($address),
        ], 200);
    }

    /**
     * Quickly store a new address for a customer.
     *
     * @param Request $request
     * @param string $id
     * @return JsonResponse
     * @throws AuthorizationException
     */
    public function quickStoreAddress(Request $request, string $id): JsonResponse
    {
        $this->authorize('customer_add');

        $validator = Validator::make($request->all(), [
            'address' => 'required|string',
            'address_label' => 'required|string|max:191',
            'landmark' => 'nullable|string|max:500',
            'lat' => 'nullable|string|max:191',
            'lon' => 'nullable|string|max:191',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        $address = $this->address;
        $address->user_id = $id;
        $address->address = $request->address;
        $address->address_label = $request->address_label;
        $address->landmark = $request->landmark;
        $address->lat = $request->lat;
        $address->lon = $request->lon;
        $address->city = null;
        $address->street = null;
        $address->zip_code = null;
        $address->country = null;
        $address->zone_id = $this->resolveZoneIdForAddressCoords($request->lat, $request->lon);
        $address->save();

        return response()->json([
            'id' => $address->id,
            'label' => $address->address_label,
            'full_address' => $this->formatSimplifiedFullAddress($address),
        ], 200);
    }

    public function overview(Request $request, string $id): JsonResponse
    {
        $search = $request->has('search') ? $request['search'] : '';
        $webPage = $request->has('web_page') ? 'review' : 'general';
        $queryParam = ['search' => $search, 'web_page' => $webPage];

        $customer = $this->user->where(['id' => $id])->with(['bookings', 'addresses', 'reviews'])->first();
        $totalBookingPlaced = $this->booking->where(['customer_id' => $id])->count();
        $totalBookingAmount = sum_customer_bookings_payable_grand_total($id);
        $completeBookings = $this->booking->where(['customer_id' => $id, 'booking_status' => 'completed'])->count();
        $canceledBookings = $this->booking->where(['customer_id' => $id, 'booking_status' => 'canceled'])->count();
        $ongoingBookings = $this->booking->where(['customer_id' => $id, 'booking_status' => 'ongoing'])->count();

        $data = [
            'total_booking_placed' => $totalBookingPlaced,
            'total_booking_amount' => $totalBookingAmount,
            'complete_bookings' => $completeBookings,
            'canceled_bookings' => $canceledBookings,
            'ongoing_bookings' => $ongoingBookings,
            'customer_details' => $customer
        ];

        return response()->json(response_formatter(DEFAULT_200, $data), 200);
    }

    public function bookings(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required|numeric|min:1|max:200',
            'offset' => 'required|numeric|min:1|max:100000'
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $bookings = $this->booking->with(['provider.owner'])->where(['customer_id' => $id])
            ->when($request->has('string'), function ($query) use ($request) {
                $query->where(function ($query) use ($request) {
                    $keys = explode(' ', base64_decode($request['string']));
                    foreach ($keys as $key) {
                        $query->orWhere('readable_id', 'LIKE', '%' . $key . '%');
                    }
                });
            })
            ->orderBy('created_at', 'desc')->paginate($request['limit'], ['*'], 'offset', $request['offset'])->withPath('');

        return response()->json(response_formatter(DEFAULT_200, $bookings), 200);
    }

    public function reviews(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required|numeric|min:1|max:200',
            'offset' => 'required|numeric|min:1|max:100000'
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $reviews = ProviderCustomerReview::query()
            ->with(['booking', 'provider.owner'])
            ->where('customer_id', $id)
            ->orderBy('created_at', 'desc')
            ->paginate($request['limit'], ['*'], 'offset', $request['offset'])
            ->withPath('');

        return response()->json(response_formatter(DEFAULT_200, $reviews), 200);
    }

    /**
     * Show the form for editing the specified resource.
     * @param string $id
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function edit(string $id): Application|Factory|View
    {
        $this->authorize('customer_update');
        $customer = $this->user->inCustomerDirectory()->find($id);
        return view('customermodule::admin.edit', compact('customer'));
    }

    /**
     * Update the specified resource in storage.
     * @param Request $request
     * @param string $id
     * @return Application|Redirector|RedirectResponse
     * @throws AuthorizationException
     */
    public function update(Request $request, string $id): Redirector|RedirectResponse|Application
    {
        $this->authorize('customer_update');

        $check = $this->validateUploadedFile($request, ['profile_image']);
        if ($check !== true) {
            return $check;
        }

        $customer = $this->user->inCustomerDirectory()->find($id);

        $phoneScopedUserTypes = $customer->user_type === 'customer'
            ? CUSTOMER_USER_TYPES
            : PROVIDER_USER_TYPES;

        $request->validate([
            'first_name' => 'required',
            'last_name' => 'required',
            'email' => 'nullable|email',
            'phone' => [
                'required',
                'regex:/^([0-9\s\-\+\(\)]*)$/',
                'min:10',
                User::customerPhoneFormatRule((string) $customer->id),
                User::uniquePhoneAmongUserTypesRule((string) $customer->id, $phoneScopedUserTypes),
            ],
            'confirm_password' => !is_null($request->password) ? 'required|same:password' : '',
            'gender' => 'in:male,female,others',
            'profile_image' => 'image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),
        ]);

        if ($request->filled('email') && User::where('email', $request['email'])->where('id', '!=', $customer->id)->exists()) {
            Toastr::error(translate('Email already taken'));
            return back();
        }

        $customer->first_name = $request->first_name;
        $customer->last_name = $request->last_name;
        if ($request->filled('email')) {
            $customer->email = $request->email;
        }
        $customer->phone = $request->phone;
        $customer->profile_image = $request->has('profile_image')
            ? media_file_uploader(
                \App\Support\MediaStoragePath::customerProfileDir($customer),
                APPLICATION_IMAGE_FORMAT,
                $request->profile_image,
                $customer->profile_image
            )
            : $customer->profile_image;
        $customer->date_of_birth = $request->date_of_birth;
        $customer->gender = $request->has('gender') ? $request->gender : $customer->gender;
        $customer->save();

        Toastr::success(translate(DEFAULT_UPDATE_200['message']));
        return redirect('admin/customer/list');
    }


    /**
     * Remove the specified resource from storage.
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     * @throws AuthorizationException
     */
    public function destroy(Request $request, $id): RedirectResponse
    {
        $this->authorize('customer_delete');
        $user = $this->user->inCustomerDirectory()->where('id', $id)->first();
        if (isset($user)) {
            if ($user->provider()->exists()) {
                Toastr::error(translate('This user is linked to a provider business and cannot be deleted as a customer.'));

                return back();
            }
            file_remover('user/profile_image/', $user->profile_image);
            foreach ($user->identification_image as $image_name) {
                file_remover('user/identity/', $image_name);
            }
            $user->delete();

            Toastr::success(translate(DEFAULT_DELETE_200['message']));
            return back();
        }
        Toastr::success(translate(DEFAULT_204['message']));
        return back();
    }


    /**
     * Update the specified resource in storage.
     * @param Request $request
     * @param $id
     * @return JsonResponse
     * @throws AuthorizationException
     */
    public function statusUpdate(Request $request, $id): JsonResponse
    {
        $this->authorize('customer_manage_status');
        $user = $this->user->inCustomerDirectory()->where('id', $id)->first();
        $user->is_active = !$user->is_active;
        $user->save();

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    /**
     * Store a newly created resource in storage.
     * @param Request $request
     * @return JsonResponse
     */
    public function storeAddress(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'address' => 'required|string',
            'address_label' => 'required|string|max:191',
            'landmark' => 'nullable|string|max:500',
            'lat' => 'nullable|string|max:191',
            'lon' => 'nullable|string|max:191',
            'address_type' => 'nullable|in:service,billing',
            'contact_person_name' => 'nullable|string|max:191',
            'contact_person_number' => 'nullable|string|max:191',
            'customer_id' => 'required|uuid',
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $address = $this->address;
        $address->user_id = $request['customer_id'];
        $address->address = $request->address;
        $address->address_label = $request->address_label;
        $address->landmark = $request->landmark;
        $address->lat = $request->lat;
        $address->lon = $request->lon;
        $address->city = null;
        $address->street = null;
        $address->zip_code = null;
        $address->country = null;
        $address->address_type = $request->input('address_type', 'service');
        $address->contact_person_name = $request->input('contact_person_name', '');
        $address->contact_person_number = $request->input('contact_person_number', '');
        $address->zone_id = $this->resolveZoneIdForAddressCoords($request->lat, $request->lon);
        $address->save();

        return response()->json(response_formatter(DEFAULT_STORE_200), 200);
    }

    /**
     * Show the form for editing the specified resource.
     * @param string $id
     * @return JsonResponse
     */
    public function editAddress(string $id): JsonResponse
    {
        $address = $this->address->where(['user_id' => $id])->where('id', $id)->first();
        if (isset($address)) {
            return response()->json(response_formatter(DEFAULT_200, $address), 200);
        }
        return response()->json(response_formatter(DEFAULT_204), 200);
    }

    /**
     * Store a newly created resource in storage.
     * @param Request $request
     * @param string $id
     * @return JsonResponse
     */
    public function updateAddress(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'address' => 'required|string',
            'address_label' => 'required|string|max:191',
            'landmark' => 'nullable|string|max:500',
            'lat' => 'nullable|string|max:191',
            'lon' => 'nullable|string|max:191',
            'address_type' => 'nullable|in:service,billing',
            'contact_person_name' => 'nullable|string|max:191',
            'contact_person_number' => 'nullable|string|max:191',
            'customer_id' => 'required|uuid',
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $address = $this->address->where(['user_id' => $request['customer_id']])->where('id', $id)->first();
        if (!isset($address)) {
            return response()->json(response_formatter(DEFAULT_204), 200);
        }

        $address->address = $request->address;
        $address->address_label = $request->address_label;
        $address->landmark = $request->landmark;
        $address->lat = $request->lat;
        $address->lon = $request->lon;
        $address->city = null;
        $address->street = null;
        $address->zip_code = null;
        $address->country = null;
        $address->address_type = $request->input('address_type', $address->address_type ?? 'service');
        $address->contact_person_name = $request->input('contact_person_name', $address->contact_person_name ?? '');
        $address->contact_person_number = $request->input('contact_person_number', $address->contact_person_number ?? '');
        $this->applyZoneIdFromCoords($address, $request->lat, $request->lon);
        $address->save();

        return response()->json(response_formatter(DEFAULT_UPDATE_200), 200);
    }

    /**
     * Remove the specified resource from storage.
     * @param Request $request
     * @param string $id
     * @return JsonResponse
     */
    public function destroyAddress(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|uuid',
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $address = $this->address->where(['user_id' => $request['customer_id']])->where('id', $id)->first();
        if (!isset($address)) {
            return response()->json(response_formatter(DEFAULT_204), 200);
        }
        $address->delete();
        return response()->json(response_formatter(DEFAULT_UPDATE_200), 200);
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return string|StreamedResponse
     */
    public function download(Request $request): string|StreamedResponse
    {
        $this->authorize('customer_export');

        $limit = $request->get('limit');

        $query = $this->user->withCount(['bookings'])->inCustomerDirectory();
        $query = $this->applyCustomerDirectoryListFilters($query, $request);

        if (isset($limit) && $limit > 0) {
            $customers = $query->take($limit)->get();
        }else{
            $customers = $query->get();
        }

        $formatted = $customers->map(function ($item, $key) {
            return [
                'Sl' => $key + 1,
                'Name' => $item->first_name . ' ' . $item->last_name,
                'Phone' => $item->phone,
                'Email' => $item->email,
                'Gender' => $item->gender,
                'Join Date' => $item->created_at->format('d M Y h:i A'),
            ];
        });

        return (new FastExcel($formatted))->download(time() . '-file.xlsx');
    }

    public function show($id, Request $request)
    {
        $this->authorize('customer_view');
        $request->validate([
            'web_page' => 'nullable|in:overview,bookings,reviews,performance,payments,wallet',
        ]);

        $webPage = $request->has('web_page') ? $request['web_page'] : 'overview';

        if ($webPage === 'overview') {
            $customer = $this->user->inCustomerDirectory()->with(['account', 'addresses'])->withCount(['bookings'])->find($id);
            $totalBookingAmount = sum_customer_bookings_payable_grand_total($id);

            $booking_overview = DB::table('bookings')->where('customer_id', $id)
                ->select('booking_status', DB::raw('count(*) as total'))
                ->groupBy('booking_status')
                ->get();

            $status = ['pending', 'accepted', 'ongoing', 'completed', 'canceled'];
            $bookingStatusCounts = [];
            foreach ($status as $item) {
                $bookingStatusCounts[$item] = (int) ($booking_overview->where('booking_status', $item)->first()->total ?? 0);
            }

            $customerOtherPhones = $customer
                ? app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)->displayForCustomer((string) $customer->id)
                : [];

            return view('customermodule::admin.detail.overview', compact(
                'customer',
                'totalBookingAmount',
                'webPage',
                'bookingStatusCounts',
                'customerOtherPhones'
            ));

        } elseif ($webPage == 'bookings') {
            $search = trim((string) $request->input('search', ''));
            $allowedBookingStatuses = array_merge(['all'], array_column(BOOKING_STATUSES, 'key'));
            $bookingStatus = (string) $request->input('booking_status', 'all');
            if (! in_array($bookingStatus, $allowedBookingStatuses, true)) {
                $bookingStatus = 'all';
            }
            $paymentStatus = (string) $request->input('payment_status', 'all');
            if (! in_array($paymentStatus, ['all', 'paid', 'unpaid'], true)) {
                $paymentStatus = 'all';
            }
            $startDate = trim((string) $request->input('start_date', ''));
            $endDate = trim((string) $request->input('end_date', ''));

            $queryParam = array_filter([
                'web_page' => $webPage,
                'search' => $search !== '' ? $search : null,
                'booking_status' => $bookingStatus !== 'all' ? $bookingStatus : null,
                'payment_status' => $paymentStatus !== 'all' ? $paymentStatus : null,
                'start_date' => $startDate !== '' ? $startDate : null,
                'end_date' => $endDate !== '' ? $endDate : null,
            ], fn ($value) => $value !== null && $value !== '');

            $filterCounter = collect([
                $bookingStatus !== 'all',
                $paymentStatus !== 'all',
                $startDate !== '',
                $endDate !== '',
            ])->filter()->count();

            $bookings = $this->booking
                ->with(['provider.owner', 'extra_services', 'details_amounts', 'booking_partial_payments'])
                ->where('customer_id', $id)
                ->when($search !== '', function ($query) use ($search) {
                    $query->where(function ($inner) use ($search) {
                        foreach (array_filter(explode(' ', $search)) as $key) {
                            $inner->where('readable_id', 'LIKE', '%' . $key . '%');
                        }
                    });
                })
                ->when($bookingStatus !== 'all', function ($query) use ($bookingStatus) {
                    $query->ofBookingStatus($bookingStatus);
                })
                ->when($paymentStatus === 'paid', function ($query) {
                    $query->where('is_paid', 1);
                })
                ->when($paymentStatus === 'unpaid', function ($query) {
                    $query->where('is_paid', 0);
                })
                ->when($startDate !== '', function ($query) use ($startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($endDate !== '', function ($query) use ($endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                })
                ->latest()
                ->paginate(pagination_limit())
                ->appends($queryParam);

            $customer = $this->user->inCustomerDirectory()->find($id);

            return view('customermodule::admin.detail.bookings', compact(
                'bookings',
                'webPage',
                'customer',
                'search',
                'bookingStatus',
                'paymentStatus',
                'startDate',
                'endDate',
                'filterCounter'
            ));

        } elseif ($webPage == 'reviews') {
            $search = $request->has('search') ? $request['search'] : '';
            $reviewTab = $request->get('review_tab', 'received');
            if (!in_array($reviewTab, ['received', 'given'], true)) {
                $reviewTab = 'received';
            }
            $queryParam = ['web_page' => $webPage, 'search' => $search, 'review_tab' => $reviewTab];
            $customer = $this->user->inCustomerDirectory()->find($id);

            if ($reviewTab === 'given') {
                $reviews = Review::query()
                    ->with(['booking', 'provider', 'service'])
                    ->where('customer_id', $id)
                    ->when($search, function ($query) use ($search) {
                        $keys = explode(' ', $search);
                        foreach ($keys as $key) {
                            $query->where(function ($q) use ($key) {
                                $q->where('review_comment', 'LIKE', '%' . $key . '%')
                                    ->orWhere('readable_id', 'LIKE', '%' . $key . '%')
                                    ->orWhereHas('booking', fn ($bq) => $bq->where('readable_id', 'LIKE', '%' . $key . '%'))
                                    ->orWhereHas('provider', fn ($pq) => $pq->where('company_name', 'LIKE', '%' . $key . '%'));
                            });
                        }
                    })
                    ->latest()
                    ->paginate(pagination_limit())->appends($queryParam);
            } else {
                $reviews = ProviderCustomerReview::query()
                    ->with(['booking', 'provider.owner'])
                    ->where('customer_id', $id)
                    ->when($search, function ($query) use ($search) {
                        $keys = explode(' ', $search);
                        foreach ($keys as $key) {
                            $query->where(function ($q) use ($key) {
                                $q->where('review_comment', 'LIKE', '%' . $key . '%')
                                    ->orWhere('readable_id', 'LIKE', '%' . $key . '%')
                                    ->orWhereHas('booking', fn ($bq) => $bq->where('readable_id', 'LIKE', '%' . $key . '%'));
                            });
                        }
                    })
                    ->latest()
                    ->paginate(pagination_limit())->appends($queryParam);
            }

            return view('customermodule::admin.detail.reviews', compact('reviews', 'webPage', 'customer', 'search', 'reviewTab'));

        } elseif ($webPage == 'performance') {
            $customer = $this->user->inCustomerDirectory()->find($id);
            $performanceService = app(CustomerPerformanceService::class);
            $metricsRow = $performanceService->getAggregatedCustomerPerformanceMetrics([$id])->get($id);
            $metrics = (object) ($metricsRow ? (array) $metricsRow : []);

            $incidents = CustomerIncident::query()
                ->where('customer_id', $id)
                ->with(['createdBy', 'booking'])
                ->latest()
                ->paginate(20)
                ->withQueryString();

            return view('customermodule::admin.detail.performance', compact('customer', 'webPage', 'metrics', 'incidents'));
        } elseif ($webPage == 'payments') {
            $customer = $this->user->inCustomerDirectory()->find($id);

            $bookingIds = $this->booking->where('customer_id', $id)->pluck('id')->toArray();
            $totals = (object) [
                'customer_paid_to_provider' => 0.0,
                'customer_paid_to_company' => 0.0,
                'company_paid_to_customer' => 0.0,
            ];
            $paymentTransactions = collect();
            $bookingReportRows = collect();
            $ledgerRowsForCustomer = collect();

            if (!empty($bookingIds)) {
                $allBookings = $this->booking->with(['booking_partial_payments', 'extra_services'])
                    ->whereIn('id', $bookingIds)
                    ->latest()
                    ->get();

                foreach ($allBookings as $bookingRow) {
                    $settlement = get_booking_received_and_settlement($bookingRow);
                    $totals->customer_paid_to_company += (float) ($settlement['amount_received_by_company'] ?? 0);
                    $totals->customer_paid_to_provider += (float) ($settlement['amount_received_by_provider'] ?? 0);
                    $isScaledSettlement = trim((string) ($bookingRow->settlement_outcome ?? '')) === BookingFinancialSettlementService::OUTCOME_SCALED_TO_PAYMENTS;
                    $isActiveLossMaking = $isScaledSettlement && $bookingRow->isLossMakingFinancialSettlement();
                    $isScaledLossRecovered = $isScaledSettlement && $bookingRow->isScaledSettlementLossRecovered();
                    $pendingDebitLossMaking = 0.0;
                    if ($isActiveLossMaking && ! in_array((string) ($bookingRow->booking_status ?? ''), ['canceled', 'cancelled', 'refunded'], true)) {
                        $preview = app(BookingFinancialSettlementService::class)->buildPreview($bookingRow);
                        $pendingDebitLossMaking = round((float) ($preview['scaled_bad_debt_balance_not_due'] ?? 0), 2);
                    }
                    $bookingReportRows->push((object) [
                        'booking_id' => $bookingRow->id,
                        'readable_id' => $bookingRow->readable_id ?? $bookingRow->id,
                        'total_amount' => round((float) get_booking_total_amount($bookingRow), 2),
                        'paid_to_provider' => round((float) ($settlement['amount_received_by_provider'] ?? 0), 2),
                        'paid_to_company' => round((float) ($settlement['amount_received_by_company'] ?? 0), 2),
                        'balance' => round((float) get_booking_invoice_due_amount($bookingRow), 2),
                        'is_loss_making' => $isActiveLossMaking,
                        'is_scaled_loss_recovered' => $isScaledLossRecovered,
                        'pending_debit_loss_making' => $pendingDebitLossMaking,
                    ]);
                }

                // Company-ledger refunds only (exclude provider-pool refunds; those are not company→customer).
                $totals->company_paid_to_customer = (float) LedgerTransaction::query()
                    ->whereIn('booking_id', $bookingIds)
                    ->where('type', LedgerTransaction::TYPE_OUT)
                    ->where('reason', LedgerTransaction::REASON_REFUND)
                    ->where(function ($q) {
                        $q->where('received_by', LedgerTransaction::RECEIVED_BY_COMPANY)
                            ->orWhereNull('received_by')
                            ->orWhere('received_by', '');
                    })
                    ->sum('amount');

                $bookingMap = $allBookings->keyBy('id');

                $ledgerRowsForCustomer = admin_ledger_company_counterparty_for_customer_bookings($bookingIds);

                $paymentTransactions = admin_merged_payment_events_for_customer_bookings($bookingIds, $bookingMap);
            }

            $perPage = 20;
            $page = (int) ($request->get('page', 1));
            $paginatedTransactions = new \Illuminate\Pagination\LengthAwarePaginator(
                $paymentTransactions->forPage($page, $perPage)->values(),
                $paymentTransactions->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'pageName' => 'page']
            );
            $paginatedTransactions->withQueryString();

            $ledgerPerPage = 20;
            $ledgerPage = max(1, (int) $request->get('ledger_page', 1));
            $paginatedLedger = new \Illuminate\Pagination\LengthAwarePaginator(
                $ledgerRowsForCustomer->forPage($ledgerPage, $ledgerPerPage)->values(),
                $ledgerRowsForCustomer->count(),
                $ledgerPerPage,
                $ledgerPage,
                ['path' => $request->url(), 'pageName' => 'ledger_page']
            );
            $paginatedLedger->withQueryString();

            $reportPerPage = 20;
            $reportPage = max(1, (int) $request->get('report_page', 1));
            $paginatedBookingReport = new \Illuminate\Pagination\LengthAwarePaginator(
                $bookingReportRows->forPage($reportPage, $reportPerPage)->values(),
                $bookingReportRows->count(),
                $reportPerPage,
                $reportPage,
                ['path' => $request->url(), 'pageName' => 'report_page']
            );
            $paginatedBookingReport->withQueryString();

            $pendingCollectionLossMaking = customer_pending_bad_debt_loss_making_bookings_total((string) $id);
            $lossMakingBadDebtNotDueTotal = customer_loss_making_bad_debt_not_due_total((string) $id);

            $customerCompFromCompanyTotal = (float) \Modules\BookingModule\Entities\BookingCompensation::query()
                ->where('customer_id', (string) $id)
                ->where('from_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_COMPANY)
                ->where('to_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_CUSTOMER)
                ->sum('amount');
            $customerCompFromProviderTotal = (float) \Modules\BookingModule\Entities\BookingCompensation::query()
                ->where('customer_id', (string) $id)
                ->where('from_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_PROVIDER)
                ->where('to_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_CUSTOMER)
                ->sum('amount');

            return view('customermodule::admin.detail.payments', compact(
                'customer',
                'webPage',
                'totals',
                'paginatedTransactions',
                'paginatedLedger',
                'paginatedBookingReport',
                'pendingCollectionLossMaking',
                'lossMakingBadDebtNotDueTotal',
                'customerCompFromCompanyTotal',
                'customerCompFromProviderTotal'
            ));
        } elseif ($webPage == 'wallet') {
            $customer = $this->user->inCustomerDirectory()->find($id);
            if (! $customer) {
                abort(404);
            }
            $walletType = (string) $request->input('wallet_type', 'all');
            if (! in_array($walletType, ['all', 'debit', 'credit'], true)) {
                $walletType = 'all';
            }
            $search = trim((string) $request->input('search', ''));

            $queryParam = array_filter([
                'web_page' => $webPage,
                'wallet_type' => $walletType !== 'all' ? $walletType : null,
                'search' => $search !== '' ? $search : null,
            ], fn ($value) => $value !== null && $value !== '');

            $walletBaseQuery = function () use ($id) {
                return Transaction::query()
                    ->where('to_user_id', $id)
                    ->whereIn('trx_type', array_values(WALLET_TRX_TYPE))
                    ->where(function ($query) {
                        $query->where('trx_type', '!=', WALLET_TRX_TYPE['booking_compensation'])
                            ->orWhere('credit', '>', 0);
                    });
            };

            $totalCredit = (float) $walletBaseQuery()
                ->where('to_user_account', '!=', 'balance_pending')
                ->sum('credit');
            $totalDebit = (float) $walletBaseQuery()
                ->where('to_user_account', '!=', 'balance_pending')
                ->sum('debit');

            $walletTransactions = $walletBaseQuery()
                ->with(['booking'])
                ->when($walletType === 'debit', fn ($query) => $query->where('debit', '!=', 0))
                ->when($walletType === 'credit', fn ($query) => $query->where('credit', '!=', 0))
                ->when($search !== '', function ($query) use ($search) {
                    $query->where(function ($inner) use ($search) {
                        $inner->where('id', 'LIKE', '%' . $search . '%')
                            ->orWhere('reference_note', 'LIKE', '%' . $search . '%')
                            ->orWhere('trx_type', 'LIKE', '%' . $search . '%')
                            ->orWhereHas('booking', fn ($bookingQuery) => $bookingQuery->where('readable_id', 'LIKE', '%' . $search . '%'));
                    });
                })
                ->latest()
                ->paginate(pagination_limit())
                ->appends($queryParam);

            $walletBalance = (float) ($customer->wallet_balance ?? 0);

            return view('customermodule::admin.detail.wallet', compact(
                'customer',
                'webPage',
                'walletBalance',
                'totalCredit',
                'totalDebit',
                'walletTransactions',
                'walletType',
                'search'
            ));
        }


    }

    public function whatsappCustomerPaymentReminderPreview(string $id, Request $request): JsonResponse
    {
        $this->authorize('customer_update');

        $customer = $this->user->inCustomerDirectory()->find($id);
        if (!$customer) {
            return response()->json(['ok' => false, 'error' => 'not_found'], 404);
        }

        $pending = (float) customer_pending_bad_debt_loss_making_bookings_total((string) $id);
        $ledgerWa = app(LedgerPaymentWhatsAppService::class);
        $vars = $ledgerWa->varsCustomerPaymentReminder($customer, $pending);
        $preview = $ledgerWa->notifications()->previewMetaTemplateForLedgerMessage('ledger_customer_payment_reminder', $vars);
        $errorMessage = null;
        if (!$preview['ok']) {
            $errorMessage = match ($preview['error']) {
                'no_template' => translate('WhatsApp_payment_reminder_no_template'),
                'template_inactive' => translate('whatsapp_template_not_found_or_inactive'),
                default => translate('WhatsApp_payment_reminder_failed'),
            };
        }

        $waTo = $ledgerWa->notifications()->customerLedgerRecipientPhoneDetail($customer);
        $phoneDigits = $waTo['normalized_digits']
            ?: (preg_replace('/\D+/', '', (string) ($waTo['raw'] ?? '')) ?: '');

        return response()->json([
            'ok' => $preview['ok'],
            'error' => $preview['error'],
            'message' => $errorMessage,
            'body' => $preview['body'],
            'phone' => $phoneDigits,
            'phone_raw_profile' => (string) ($waTo['raw'] ?? ''),
        ]);
    }

    public function whatsappCustomerPaymentReminderSend(string $id, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('customer_update');

        $json = $request->expectsJson();

        $customer = $this->user->inCustomerDirectory()->find($id);
        if (!$customer) {
            if ($json) {
                return response()->json([
                    'ok' => false,
                    'message' => translate('No_data_available'),
                ], 404);
            }
            Toastr::error(translate('No_data_available'));
            return back();
        }

        $pending = (float) customer_pending_bad_debt_loss_making_bookings_total((string) $id);
        if ($pending <= 0.009) {
            if ($json) {
                return response()->json([
                    'ok' => false,
                    'message' => translate('WhatsApp_customer_payment_reminder_nothing_due'),
                ]);
            }
            Toastr::warning(translate('WhatsApp_customer_payment_reminder_nothing_due'));
            return redirect()->route('admin.customer.detail', [$id, 'web_page' => 'payments']);
        }

        $ledgerWa = app(LedgerPaymentWhatsAppService::class);
        $waRecipientDetail = $ledgerWa->notifications()->customerLedgerRecipientPhoneDetail($customer);
        $waRecipientLabel = $ledgerWa->notifications()->customerLedgerRecipientLabelForErrors($customer);
        $vars = $ledgerWa->varsCustomerPaymentReminder($customer, $pending);
        $sent = $ledgerWa->notifications()->sendConfiguredLedgerMeta(
            'ledger_customer_payment_reminder',
            $vars,
            $customer->phone,
            $request->user()?->id ? (string) $request->user()->id : null
        );

        $failMessage = __('lang.WhatsApp_payment_reminder_failed_with_recipient', [
            'recipient' => $waRecipientLabel,
        ]);
        $metaRaw = $ledgerWa->notifications()->pullLedgerSendFailureDetail();
        if (!$sent && $metaRaw) {
            $failMessage .= ' ' . __('lang.WhatsApp_meta_api_detail_suffix', [
                'detail' => BookingWhatsAppNotificationService::formatMetaFailureForAdmin($metaRaw),
            ]);
        }

        $chatPhoneKey = app(WhatsAppMessagePersistenceService::class)->resolveAdminChatPhoneKey((string) ($customer->phone ?? ''));
        $canViewChat = $request->user()?->can('whatsapp_chat_view') ?? false;
        $chatUrl = ($sent && $chatPhoneKey !== null && $canViewChat)
            ? route('admin.whatsapp.conversations.chat', ['channel' => 'whatsapp', 'phone' => $chatPhoneKey])
            : null;

        if ($json) {
            return response()->json([
                'ok' => $sent,
                'message' => $sent
                    ? translate('WhatsApp_payment_reminder_sent')
                    : $failMessage,
                'meta_detail' => (!$sent && $metaRaw) ? BookingWhatsAppNotificationService::formatMetaFailureForAdmin($metaRaw) : null,
                'chat_url' => $chatUrl,
                'show_chat_link' => $chatUrl !== null,
                'attempted_recipient' => $waRecipientLabel,
                'attempted_raw' => $waRecipientDetail['raw'],
                'attempted_normalized_digits' => $waRecipientDetail['normalized_digits'],
            ]);
        }

        if ($sent) {
            Toastr::success(translate('WhatsApp_payment_reminder_sent'));
        } else {
            Toastr::warning($failMessage);
        }

        return redirect()->route('admin.customer.detail', [$id, 'web_page' => 'payments']);
    }

    private function resolveZoneIdForAddressCoords($lat, $lon): ?string
    {
        if ($lat === null || $lat === '' || $lon === null || $lon === '') {
            return null;
        }
        if (!is_numeric($lat) || !is_numeric($lon)) {
            return null;
        }
        $point = new Point((float) $lat, (float) $lon);

        return app(ZoneGeometryService::class)->resolveLeafZoneForPoint($point)?->id;
    }

    private function applyZoneIdFromCoords(UserAddress $address, $lat, $lon): void
    {
        if ($lat !== null && $lat !== '' && $lon !== null && $lon !== '' && is_numeric($lat) && is_numeric($lon)) {
            $address->zone_id = $this->resolveZoneIdForAddressCoords($lat, $lon);

            return;
        }
        if (($lat === null || $lat === '') && ($lon === null || $lon === '')) {
            return;
        }
        $address->zone_id = null;
    }

    private function formatSimplifiedFullAddress(UserAddress $address): string
    {
        $parts = array_filter([$address->address, $address->landmark]);

        return implode(', ', $parts);
    }

    private function applyCustomerDirectoryListFilters($query, Request $request)
    {
        $status = $request->get('status', 'all');
        $from = $request->get('from', '');
        $to = $request->get('to', '');
        $sortBy = $request->get('sort_by', 'latest');
        $ratingFilter = $request->get('rating_filter', 'all');
        $appFilter = $request->get('app_filter', 'all');

        return $query
            ->when($request->filled('search'), function ($query) use ($request) {
                $keys = explode(' ', (string) $request['search']);
                return $query->where(function ($query) use ($keys, $request) {
                    foreach ($keys as $key) {
                        $query->orWhere('first_name', 'LIKE', '%' . $key . '%')
                            ->orWhere('last_name', 'LIKE', '%' . $key . '%')
                            ->orWhere('phone', 'LIKE', '%' . $key . '%')
                            ->orWhere('email', 'LIKE', '%' . $key . '%');
                    }
                    $otherPhoneCustomerIds = app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)
                        ->customerIdsMatchingSearch((string) $request['search']);
                    if ($otherPhoneCustomerIds !== []) {
                        $query->orWhereIn('id', $otherPhoneCustomerIds);
                    }
                });
            })
            ->when($status != 'all', function ($query) use ($request) {
                return $query->ofStatus($request['status'] == 'active' ? 1 : 0);
            })
            ->when($from, function ($query) use ($from) {
                return $query->whereDate('created_at', '>=', $from);
            })
            ->when($to, function ($query) use ($to) {
                return $query->whereDate('created_at', '<=', $to);
            })
            ->when($ratingFilter === '4_plus', function ($query) {
                return $query->where('received_avg_rating', '>=', 4);
            })
            ->when($ratingFilter === '3_plus', function ($query) {
                return $query->where('received_avg_rating', '>=', 3);
            })
            ->when($ratingFilter === '2_plus', function ($query) {
                return $query->where('received_avg_rating', '>=', 2);
            })
            ->when($ratingFilter === '1_plus', function ($query) {
                return $query->where('received_avg_rating', '>=', 1);
            })
            ->when($ratingFilter === 'unrated', function ($query) {
                return $query->where('received_rating_count', 0);
            })
            ->when($appFilter === 'active', function ($query) {
                return $query->whereHas('tokens', function ($tokenQuery) {
                    $tokenQuery->where('revoked', false)
                        ->where(function ($inner) {
                            $inner->whereNull('expires_at')
                                ->orWhere('expires_at', '>', now());
                        });
                });
            })
            ->when($appFilter === 'registered', function ($query) {
                return $query->where(function ($outer) {
                    $outer->whereHas('fcmDevices')
                        ->orWhere(function ($legacy) {
                            $legacy->whereNotNull('fcm_token')
                                ->where('fcm_token', '!=', '')
                                ->where('fcm_token', '!=', '@');
                        })
                        ->orWhereHas('tokens');
                })->whereDoesntHave('tokens', function ($tokenQuery) {
                    $tokenQuery->where('revoked', false)
                        ->where(function ($inner) {
                            $inner->whereNull('expires_at')
                                ->orWhere('expires_at', '>', now());
                        });
                });
            })
            ->when($appFilter === 'not_in_app', function ($query) {
                return $query->whereDoesntHave('fcmDevices')
                    ->where(function ($legacy) {
                        $legacy->whereNull('fcm_token')
                            ->orWhere('fcm_token', '')
                            ->orWhere('fcm_token', '@');
                    })
                    ->whereDoesntHave('tokens');
            })
            ->when($sortBy === 'latest', function ($query) {
                return $query->latest();
            })
            ->when($sortBy === 'oldest', function ($query) {
                return $query->oldest();
            })
            ->when($sortBy === 'ascending', function ($query) {
                return $query->orderBy('first_name', 'asc');
            })
            ->when($sortBy === 'descending', function ($query) {
                return $query->orderBy('first_name', 'desc');
            });
    }

    public function storeOtherPhone(string $id, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('customer_update');
        $request->validate([
            'phone' => 'required|string|max:32',
        ]);

        if (! $this->user->inCustomerDirectory()->whereKey($id)->exists()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => translate('Customer_not_found')], 404);
            }
            Toastr::error(translate('Customer_not_found'));

            return redirect()->route('admin.customer.index');
        }

        try {
            app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)->add($id, (string) $request->input('phone'));
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            Toastr::error($e->getMessage());

            return back()->withInput();
        }

        $message = translate('Other_phone_added_to_customer') ?: 'Other phone added.';
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message]);
        }

        Toastr::success($message);

        return redirect()->route('admin.customer.detail', [$id, 'web_page' => 'overview']);
    }

    public function destroyOtherPhone(string $id, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('customer_update');
        $request->validate([
            'phone' => 'required|string|max:32',
        ]);

        try {
            app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)->remove($id, (string) $request->input('phone'));
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            Toastr::error($e->getMessage());

            return back();
        }

        $message = translate('Other_phone_removed') ?: 'Other phone removed.';
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message]);
        }

        Toastr::success($message);

        return redirect()->route('admin.customer.detail', [$id, 'web_page' => 'overview']);
    }

}
