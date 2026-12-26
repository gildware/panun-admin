<?php

namespace Modules\ProviderManagement\Http\Controllers\Web\Admin;

use App\Lib\CommissionEntitySetup;
use App\Lib\CommissionTierPayload;
use App\Traits\UploadSizeHelperTrait;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\BookingModule\Entities\Booking;
use Modules\AdminModule\Services\Maintenance\AdminProviderDeletionService;
use Modules\BookingModule\Services\AdminBookingDeletionService;
use Modules\BookingModule\Services\AdminCompanyInflowPaymentService;
use Modules\BookingModule\Services\BookingFinancialSettlementService;
use Modules\BookingModule\Entities\BookingDetailsAmount;
use Modules\BookingModule\Entities\BookingExtraService;
use Modules\BookingModule\Entities\BookingRepeat;
use Modules\BookingModule\Entities\BookingStatusHistory;
use Modules\BusinessSettingsModule\Entities\PackageSubscriber;
use Modules\BusinessSettingsModule\Entities\Storage;
use Modules\BusinessSettingsModule\Entities\PackageSubscriberFeature;
use Modules\BusinessSettingsModule\Entities\PackageSubscriberLimit;
use Modules\BusinessSettingsModule\Entities\SubscriptionPackage;
use Modules\PaymentModule\Entities\PaymentRequest;
use Modules\PaymentModule\Traits\SubscriptionTrait;
use Modules\ProviderManagement\Services\ProviderManualPerformanceEnforcement;
use Modules\ProviderManagement\Services\ZoneProviderEligibilityService;
use Modules\ProviderManagement\Emails\AccountSuspendMail;
use Modules\ProviderManagement\Emails\AccountUnsuspendMail;
use Modules\ProviderManagement\Emails\NewJoiningRequestMail;
use Modules\ProviderManagement\Emails\RegistrationApprovedMail;
use Modules\ProviderManagement\Emails\RegistrationDeniedMail;
use Modules\ProviderManagement\Entities\BankDetail;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\ProviderManagement\Entities\Provider;
use Modules\ProviderManagement\Entities\ProviderChangeRequest;
use Modules\ProviderManagement\Entities\ProviderSetting;
use Modules\ProviderManagement\Entities\ProviderShowcaseItem;
use Modules\ProviderManagement\Services\ProviderOtherPhoneService;
use Modules\ProviderManagement\Services\ProviderProfileChangeDiffService;
use Modules\ProviderManagement\Services\ProviderProfileChangeRequestService;
use Modules\ProviderManagement\Entities\ProviderIncident;
use Modules\ProviderManagement\Entities\SubscribedService;
use Modules\ProviderManagement\Services\ProviderExpertiseService;
use Modules\ProviderManagement\Services\ProviderQuestionnaireService;
use Modules\ProviderManagement\Support\ProviderOnboardingQuestionnaire;
use Modules\ProviderManagement\Support\ProviderPhoneUpdateNormalizer;
use Modules\ProviderManagement\Traits\PreservesAdminProviderFormDrafts;
use Modules\ReviewModule\Entities\Review;
use Modules\ReviewModule\Entities\ProviderCustomerReview;
use Modules\ServiceManagement\Entities\Service;
use Modules\TransactionModule\Entities\Account;
use Modules\TransactionModule\Entities\LedgerTransaction;
use Modules\TransactionModule\Entities\Transaction;
use Modules\ProviderManagement\Services\ProviderBookingSettlementNetResolver;
use Modules\ProviderManagement\Services\ProviderContactUniquenessGuard;
use Modules\ProviderManagement\Services\ProviderDirectoryExcelExport;
use Modules\ProviderManagement\Services\ProviderDirectoryXlsxWriter;
use Modules\ProviderManagement\Services\ProviderPerformanceService;
use Modules\ProviderManagement\Services\WhatsAppProviderMatchService;
use Modules\WhatsAppModule\Services\BookingWhatsAppNotificationService;
use Modules\WhatsAppModule\Services\LedgerPaymentWhatsAppService;
use Modules\UserManagement\Entities\Serviceman;
use Modules\UserManagement\Entities\User;
use Modules\ZoneManagement\Entities\Zone;
use Modules\ZoneManagement\Services\ZoneCoverageNormalizationService;
use Modules\ZoneManagement\Services\ZoneGeometryService;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\StreamedResponse;
use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class ProviderController extends Controller
{
    protected Provider $provider;
    protected User $owner;
    protected User $user;
    protected Service $service;
    protected SubscribedService $subscribedService;
    protected Category $category;
    private Booking $booking;
    private Serviceman $serviceman;
    private SubscriptionPackage $subscriptionPackage;
    private PackageSubscriber $packageSubscriber;
    private PackageSubscriberFeature $packageSubscriberFeature;
    private PackageSubscriberLimit $packageSubscriberLimit;
    private Review $review;
    protected Transaction $transaction;
    protected Zone $zone;
    protected BankDetail $bank_detail;
    protected PaymentRequest $paymentRequest;
    protected BookingRepeat $bookingRepeat;
    private BookingStatusHistory $bookingStatusHistory;

    use AuthorizesRequests;
    use PreservesAdminProviderFormDrafts;
    use SubscriptionTrait;
    use UploadSizeHelperTrait;

    public function __construct
    (
        Transaction $transaction,
        Review $review,
        Serviceman $serviceman,
        Provider $provider,
        User $owner,
        Service $service,
        SubscribedService $subscribedService,
        Category $category,
        Booking $booking,
        Zone $zone,
        BankDetail $bank_detail,
        PackageSubscriber $packageSubscriber,
        SubscriptionPackage $subscriptionPackage,
        PackageSubscriberFeature $packageSubscriberFeature,
        PackageSubscriberLimit $packageSubscriberLimit,
        PaymentRequest $paymentRequest,
        BookingRepeat $bookingRepeat,
        BookingStatusHistory $bookingStatusHistory
    )
    {
        $this->provider = $provider;
        $this->owner = $owner;
        $this->user = $owner;
        $this->service = $service;
        $this->subscribedService = $subscribedService;
        $this->category = $category;
        $this->booking = $booking;
        $this->serviceman = $serviceman;
        $this->review = $review;
        $this->transaction = $transaction;
        $this->zone = $zone;
        $this->bank_detail = $bank_detail;
        $this->subscriptionPackage = $subscriptionPackage;
        $this->packageSubscriber = $packageSubscriber;
        $this->packageSubscriberFeature = $packageSubscriberFeature;
        $this->packageSubscriberLimit = $packageSubscriberLimit;
        $this->paymentRequest = $paymentRequest;
        $this->bookingRepeat = $bookingRepeat;
        $this->bookingStatusHistory = $bookingStatusHistory;
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return Renderable
     * @throws AuthorizationException
     */
    public function index(Request $request): Renderable
    {
        $this->authorize('provider_view');

        Validator::make($request->all(), [
            'search' => 'nullable|string',
            'status' => 'nullable|in:active,inactive,all',
            'performance_filter' => 'nullable|in:all,warning,blacklisted',
            'category_id' => 'nullable|string',
            'zone_id' => 'nullable|uuid',
            'sort' => 'nullable|in:latest,oldest,name_asc,name_desc,rating_desc,bookings_desc',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'limit' => 'nullable|integer|min:1',
            'rating_filter' => 'nullable|in:all,4_plus,3_plus,2_plus,1_plus,unrated',
            'app_filter' => 'nullable|in:all,active,registered,not_in_app',
            'whatsapp_group' => 'nullable|string|max:191',
            'district' => 'nullable|string|max:100',
        ]);

        $search = $request->input('search', '');
        $status = $request->input('status', 'all') ?: 'all';
        $performanceFilter = $request->input('performance_filter', 'all') ?: 'all';
        $categoryId = $request->input('category_id', '') ?: '';
        $zoneId = $request->input('zone_id', '') ?: '';
        $sort = $request->input('sort', 'latest') ?: 'latest';
        $from = $request->get('from', '');
        $to = $request->get('to', '');
        $limit = $request->get('limit');
        $ratingFilter = $request->get('rating_filter', 'all');
        $appFilter = $request->get('app_filter', 'all');
        $whatsappGroup = trim((string) $request->input('whatsapp_group', 'all')) ?: 'all';

        $queryParam = [
            'search' => $search,
            'status' => $status,
            'performance_filter' => $performanceFilter,
            'category_id' => $categoryId,
            'zone_id' => $zoneId,
            'sort' => $sort,
            'from' => $from,
            'to' => $to,
            'limit' => $limit,
            'rating_filter' => $ratingFilter,
            'app_filter' => $appFilter,
            'whatsapp_group' => $whatsappGroup,
            'district' => trim((string) $request->input('district', '')),
        ];

        // Keep this list lean: no incident/performance aggregates (unused on the table),
        // and avoid a correlated bookings withCount on every sort — that full-scans bookings
        // when provider_id is poorly indexed and made this page hang on live.
        $needsBookingCountForSort = $sort === 'bookings_desc';

        $query = $this->provider
            ->select([
                'id',
                'user_id',
                'zone_id',
                'company_name',
                'company_phone',
                'logo',
                'contact_person_name',
                'contact_person_phone',
                'contact_person_photo',
                'avg_rating',
                'rating_count',
                'is_active',
                'is_approved',
                'is_suspended',
                'service_availability',
                'app_availability',
                'performance_status',
                'manual_performance_status',
                'performance_suspended_until',
                'created_at',
                'updated_at',
            ])
            ->when($this->providersHaveDistrictColumn(), fn ($query) => $query->addSelect('district'))
            ->with([
                'owner' => function ($ownerQuery) {
                    $ownerQuery->select([
                        'id',
                        'phone',
                        'fcm_token',
                        'is_active',
                        'user_type',
                    ])->withCount([
                        'fcmDevices as fcm_devices_count',
                        'tokens as app_login_sessions_count',
                        'tokens as active_app_sessions_count' => function ($tokenQuery) {
                            $tokenQuery->where('revoked', false)
                                ->where(function ($inner) {
                                    $inner->whereNull('expires_at')
                                        ->orWhere('expires_at', '>', now());
                                });
                        },
                    ]);
                },
                'storage:id,model_id,storage_type',
                'subscribed_services' => function ($subscriptionQuery) {
                    $subscriptionQuery->select(['id', 'provider_id', 'category_id', 'is_subscribed'])
                        ->where('is_subscribed', 1);
                },
                'subscribed_services.category:id,name',
                'zone:id,name',
                'zones' => function ($zoneQuery) {
                    $zoneQuery->select('zones.id', 'zones.name')->orderBy('zones.name');
                },
            ])
            ->when($needsBookingCountForSort, function ($query) {
                $query->withCount(['bookings as bookings_count' => function ($bookingQuery) {
                    $bookingQuery->forRevenueReporting();
                }]);
            })
            ->where(['is_approved' => 1])
            ->ofApproval(1);

        $query = $this->applyProviderDirectoryListFilters($query, $request);

        if (isset($limit) && $limit > 0) {
            $providers = $query->take($limit)->get();
            $perPage = pagination_limit();
            $page = $request?->page ?? 1;
            $offset = ($page - 1) * $perPage;
            $itemsForCurrentPage = $providers->slice($offset, $perPage);
            $providers = new \Illuminate\Pagination\LengthAwarePaginator(
                $itemsForCurrentPage,
                $providers->count(),
                $perPage,
                $page,
                ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
            );
        } else {
            $providers = $query
                ->paginate(pagination_limit())
                ->appends($queryParam);
        }

        $categories = $this->category->ofType('main')->ofStatus(1)->ordered()->get(['id', 'name']);
        $zones = $this->zone->ofStatus(1)->orderBy('name')->get(['id', 'name']);
        $whatsAppMatchService = app(WhatsAppProviderMatchService::class);
        $whatsappGroupNames = $whatsAppMatchService->groupNames();

        $pageProviderIds = $providers->getCollection()->pluck('id')->filter()->values()->all();
        $bookingCountsByProvider = [];
        if (! $needsBookingCountForSort && $pageProviderIds !== []) {
            $bookingCountsByProvider = Booking::query()
                ->whereIn('provider_id', $pageProviderIds)
                ->forRevenueReporting()
                ->selectRaw('provider_id, COUNT(*) as bookings_count')
                ->groupBy('provider_id')
                ->pluck('bookings_count', 'provider_id')
                ->all();
        }

        $whatsAppGroupsByProvider = $whatsAppMatchService
            ->groupsForProviders($providers->getCollection());

        $providers->getCollection()->transform(function ($provider) use ($bookingCountsByProvider, $whatsAppGroupsByProvider, $needsBookingCountForSort) {
            $provider->setAppends(['list_avatar_full_path']);

            if (! $needsBookingCountForSort) {
                $provider->bookings_count = (int) ($bookingCountsByProvider[$provider->id] ?? 0);
            } else {
                $provider->bookings_count = (int) ($provider->bookings_count ?? 0);
            }
            $provider->whatsapp_groups = $whatsAppGroupsByProvider[(string) $provider->id] ?? [];

            return $provider;
        });

        return view('providermanagement::admin.provider.index', compact(
            'providers',
            'search',
            'status',
            'performanceFilter',
            'categoryId',
            'zoneId',
            'sort',
            'categories',
            'zones',
            'whatsappGroupNames',
            'queryParam'
        ));
    }

    /**
     * Show top providers by performance score (highest first), among those with at least one revenue-reporting completed booking.
     */
    public function topProviders(Request $request): Renderable
    {
        $this->authorize('provider_view');

        $providers = $this->provider
            ->with(['owner', 'subscribed_services.category'])
            ->ofApproval(1)
            ->withCount(['bookings as completed_bookings_count' => function ($query) {
                $query->forRevenueReporting();
            }])
            ->having('completed_bookings_count', '>', 0)
            ->get();

        $performanceService = app(ProviderPerformanceService::class);
        $metrics = $performanceService->getAggregatedProviderPerformanceMetrics($providers->pluck('id')->all());

        $providers = $providers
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
            ->map(function ($provider) use ($metrics) {
                $provider->performance_score = (int) ($metrics->get($provider->id)->performance_score ?? 0);

                return $provider;
            });

        return view('providermanagement::admin.provider.top_providers', compact('providers'));
    }

    /**
     * Show the form for creating a new resource.
     * @return Renderable
     * @throws AuthorizationException
     */
    public function create(Request $request): Renderable|RedirectResponse
    {
        $this->authorize('provider_add');

        if ($request->boolean('reset')) {
            $request->session()->forget('_old_input');
            $this->clearProviderFormDraft('create');

            return redirect()->route('admin.provider.create');
        }

        if (! $request->session()->has('_old_input')) {
            $this->clearProviderFormDraft('create');
        }

        $zones = $this->zone->get();
        $zoneTree = $this->zoneTreeForProviderForm();
        $commission = (int)((business_config('provider_commision', 'provider_config'))->live_values ?? null);
        $subscription = (int)((business_config('provider_subscription', 'provider_config'))->live_values ?? null);
        $duration = (int)((business_config('free_trial_period', 'subscription_Setting'))->live_values ?? null);
        $freeTrialStatus = (int)((business_config('free_trial_period', 'subscription_Setting'))->is_active ?? 0);
        $subscriptionPackages = $this->subscriptionPackage->OfStatus(1)->with('subscriptionPackageFeature', 'subscriptionPackageLimit')->get();
        $formattedPackages = $subscriptionPackages->map(function ($subscriptionPackage) {
            return formatSubscriptionPackage($subscriptionPackage, PACKAGE_FEATURES);
        });
        $providerFormDraft = $this->getProviderFormDraftManifest('create');
        $customerLeadAreas = CustomerLeadArea::activeOrdered();

        return view('providermanagement::admin.provider.create', compact('zones', 'zoneTree', 'commission', 'subscription', 'formattedPackages', 'duration', 'freeTrialStatus', 'providerFormDraft', 'customerLeadAreas'));
    }

    /**
     * Subcategories available for a zone (wizard step 2 — same rules as provider details › subscribed services).
     */
    public function subcategoriesForCreateWizard(Request $request): JsonResponse
    {
        $this->authorize('provider_add');

        $request->validate([
            'zone_id' => 'nullable|uuid',
            'zone_ids' => 'nullable|array',
            'zone_ids.*' => 'uuid',
            'zone_excluded_ids' => 'nullable|array',
            'zone_excluded_ids.*' => 'uuid',
        ]);

        $this->mergeLegacyZoneIdIntoZoneIds($request);
        $leafZoneIds = $this->normalizedProviderLeafZoneIdsFromRequest($request);
        if ($leafZoneIds === []) {
            return response()->json([
                'sub_categories' => [],
                'message' => translate('Select_Zone'),
            ], 422);
        }

        $rows = $this->subCategoriesForZonesQuery($leafZoneIds)
            ->orderBy('name')
            ->get();

        return response()->json([
            'sub_categories' => $rows->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'services_count' => (int) ($c->services_count ?? 0),
            ])->values(),
        ]);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function subCategoriesForZoneQuery(string $zoneId)
    {
        return $this->category->withCount('services')
            ->whereHas('parent.zones', function ($query) use ($zoneId) {
                $query->where('zone_id', $zoneId);
            })
            ->whereHas('parent', function ($query) {
                $query->where('is_active', 1);
            })
            ->ofStatus(1)
            ->ofType('sub');
    }

    /**
     * AJAX duplicate check for contact person phone/email (wizard step + live feedback).
     */
    public function checkOwnerContactUnique(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'contact_person_phone' => 'nullable|string|max:32',
            'contact_person_email' => 'nullable|email|max:191',
            'exclude_user_id' => 'nullable|uuid',
        ]);
        if ($validator->fails()) {
            $fieldErrors = [];
            if ($validator->errors()->has('contact_person_phone')) {
                $fieldErrors['contact_person_phone'] = $validator->errors()->first('contact_person_phone');
            }
            if ($validator->errors()->has('contact_person_email')) {
                $fieldErrors['contact_person_email'] = $validator->errors()->first('contact_person_email');
            }

            return response()->json([
                'valid' => false,
                'messages' => $validator->errors()->all(),
                'field_errors' => $fieldErrors,
            ], 422);
        }

        $phone = trim((string) $request->input('contact_person_phone', ''));
        $email = Str::lower(trim((string) $request->input('contact_person_email', '')));
        $excludeUserId = $request->input('exclude_user_id');

        $fieldErrors = [];

        if ($phone !== '') {
            if ($this->ownerContactPhoneTaken($phone, $excludeUserId)) {
                $fieldErrors['contact_person_phone'] = translate('The contact person phone has already been taken.');
            }
        }

        if ($email !== '') {
            $emailUser = User::findByContactEmail($email);
            if ($emailUser && (string) $emailUser->id !== (string) ($excludeUserId ?? '') && ! $emailUser->qualifiesForCustomerToProviderUpgrade()) {
                $fieldErrors['contact_person_email'] = translate('The contact person email has already been taken.');
            }
        }

        return response()->json([
            'valid' => count($fieldErrors) === 0,
            'field_errors' => $fieldErrors,
        ]);
    }

    /**
     * Resolve the map pin to leaf → parent → root zone names.
     */
    public function zoneFromLocation(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'path' => [],
                'label' => '',
            ], 422);
        }

        $path = app(ZoneGeometryService::class)->resolveZonePathForLatLng(
            $request->input('lat'),
            $request->input('lng')
        );
        $names = [];
        foreach ($path as $crumb) {
            $name = trim((string) ($crumb['name'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return response()->json([
            'ok' => $path !== [],
            'path' => $path,
            'label' => implode(' → ', $names),
        ]);
    }

    /**
     * True if another user already owns this phone (exact, digits-only, or normalized match on MySQL).
     */
    private function ownerContactPhoneTaken(string $phone, ?string $excludeUserId): bool
    {
        $user = User::findByContactPhoneScoped($phone, PROVIDER_USER_TYPES);
        if (! $user) {
            return false;
        }
        if ($excludeUserId && (string) $user->id === (string) $excludeUserId) {
            return false;
        }

        return true;
    }

    /**
     * Active zones nested by parent_id for admin provider create/edit (root = null parent).
     *
     * @return list<array{id: string, name: string, children: list<array{id: string, name: string, children: list}>}>
     */
    private function zoneTreeForProviderForm(): array
    {
        $zones = $this->zone->ofStatus(1)->orderBy('id')->get();
        $byParent = $zones->groupBy(fn (Zone $z) => $z->parent_id ?? '');

        $build = function (string $parentKey) use (&$build, $byParent): array {
            /** @var \Illuminate\Support\Collection<int, Zone> $rows */
            $rows = $byParent->get($parentKey, collect());

            return $rows->map(function (Zone $z) use ($build): array {
                return [
                    'id' => (string) $z->id,
                    'name' => (string) $z->name,
                    'children' => $build((string) $z->id),
                ];
            })->values()->all();
        };

        return $build('');
    }

    private function mergeLegacyZoneIdIntoZoneIds(Request $request): void
    {
        $ids = $request->input('zone_ids', []);
        if (! is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_filter($ids));
        if ($ids === [] && $request->filled('zone_id')) {
            $request->merge(['zone_ids' => [(string) $request->input('zone_id')]]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function normalizedProviderLeafZoneIdsFromRequest(Request $request): array
    {
        $included = $request->input('zone_ids', []);
        if (! is_array($included)) {
            $included = [];
        }
        $excluded = $request->input('zone_excluded_ids', []);
        if (! is_array($excluded)) {
            $excluded = [];
        }

        return app(ZoneCoverageNormalizationService::class)->normalizeToLeafZoneIds($included, $excluded);
    }

    private function subCategoriesForZonesQuery(array $zoneIds)
    {
        $zoneIds = array_values(array_unique(array_filter($zoneIds)));
        if ($zoneIds === []) {
            return $this->category->newQuery()->whereRaw('1 = 0');
        }

        return $this->category->withCount('services')
            ->whereHas('parent.zones', function ($query) use ($zoneIds) {
                $query->whereIn('category_zone.zone_id', $zoneIds);
            })
            ->whereHas('parent', function ($query) {
                $query->where('is_active', 1);
            })
            ->ofStatus(1)
            ->ofType('sub');
    }

    /**
     * Store a newly created resource in storage.
     * @param Request $request
     * @return RedirectResponse
     * @throws AuthorizationException
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('provider_add');

        if (!$request->filled('plan_type')) {
            $request->merge(['plan_type' => 'commission_based']);
        }

        if (! $request->filled('contact_person_email')) {
            $request->merge(['contact_person_email' => null]);
        }

        if (! $request->filled('company_email')) {
            $request->merge(['company_email' => null]);
        }

        if ($request->input('provider_type') === 'individual') {
            $request->request->remove('company_phone');
            $request->request->remove('company_phone_country_code');
        }

        $formKey = 'create';
        $this->attachProviderFormDraftToRequest($request, $formKey);

        $preserveDraft = function () use ($request, $formKey) {
            $this->persistProviderFormDraftAfterFailedValidation($request, $formKey);
        };

        $check = $this->validateUploadedFile($request, ['logo', 'contact_person_photo'], 'image', $preserveDraft);
        if ($check !== true) {
            return $check;
        }

        // Contact person identity (Box 5)
        $identityIn = 'passport,driving_license,nid';
        $allowedImageMimes = implode(',', array_column(IMAGEEXTENSION, 'key'));

        $this->mergeLegacyZoneIdIntoZoneIds($request);

        try {
            $validator = Validator::make($request->all(), [
            'provider_type' => 'required|in:company,individual',

            'contact_person_name' => 'required|string|max:191',
            'contact_person_phone' => 'required|regex:/^([0-9\s\-\+\(\)]*)$/|min:8',
            'contact_person_email' => 'nullable|email|max:191',

            // Account email/phone are derived from contact person details by default.
            // Keep them optional to avoid depending on front-end JS.
            'account_email' => 'nullable|email',
            'account_phone' => 'nullable|regex:/^([0-9\s\-\+\(\)]*)$/|min:8',

            'company_name' => 'exclude_if:provider_type,individual|required_if:provider_type,company|string|max:191',
            'company_phone' => 'exclude_if:provider_type,individual|required_if:provider_type,company|regex:/^([0-9\s\-\+\(\)]*)$/|min:8',
            'company_address' => 'required',
            'district' => ['nullable', 'string', Rule::in(Provider::KASHMIR_DISTRICTS)],
            'company_email' => 'exclude_if:provider_type,individual|nullable|email|max:191',
            'logo' => 'exclude_if:provider_type,individual|required_if:provider_type,company|image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),

            'contact_person_photo' => 'required|image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),

            'identity_type' => 'required|in:' . $identityIn,
            'identity_number' => 'required',
            'identity_images' => 'array',
            'identity_images.*' => 'image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),

            'identity_pdf_files' => 'nullable|array',
            'identity_pdf_files.*' => 'file|mimes:pdf|max:' . uploadMaxFileSizeInKB('file'),

            // Company identity docs & identity (Box 3)
            'company_identity_type' => 'exclude_if:provider_type,individual|required_if:provider_type,company|in:trade_license,company_id',
            'company_identity_number' => 'exclude_if:provider_type,individual|required_if:provider_type,company|string|max:191',
            'company_identity_images' => 'exclude_if:provider_type,individual|array',
            'company_identity_images.*' => 'image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),
            'company_identity_pdf_files' => 'exclude_if:provider_type,individual|nullable|array',
            'company_identity_pdf_files.*' => 'file|mimes:pdf|max:' . uploadMaxFileSizeInKB('file'),

            'additional_documents' => 'nullable|array',
            'additional_documents.*.name' => 'nullable|string|max:191',
            'additional_documents.*.description' => 'nullable|string',
            'additional_documents.*.files' => 'nullable|array',
            'additional_documents.*.files.*' => 'file|max:' . uploadMaxFileSizeInKB('file') . '|mimes:' . $allowedImageMimes . ',pdf',
            'latitude' => 'required',
            'longitude' => 'required',

            'zone_ids' => 'required|array|min:1',
            'zone_ids.*' => 'uuid',
            'zone_excluded_ids' => 'nullable|array',
            'zone_excluded_ids.*' => 'uuid',
            'area_id' => 'nullable|string|max:255',

            'subscribed_sub_category_ids' => 'nullable|array',
            'subscribed_sub_category_ids.*' => 'uuid',
        ]);
            $validator->after(function ($v) use ($request) {
                foreach (User::providerContactRegistrationErrors(
                    (string) $request->contact_person_phone,
                    (string) $request->contact_person_email
                ) as $field => $message) {
                    $v->errors()->add($field, $message);
                }
            });
            $validator->validate();
        } catch (ValidationException $e) {
            $this->persistProviderFormDraftAfterFailedValidation($request, $formKey);
            throw $e;
        }

        $leafZoneIds = $this->normalizedProviderLeafZoneIdsFromRequest($request);
        if ($leafZoneIds === []) {
            Toastr::error(translate('Select_Zone'));

            return $this->backWithInputAndDraft($request, $formKey);
        }

        // Enforce at least one contact identity image (PDF upload removed from UI).
        $hasContactImages = $this->requestHasValidUploadedFile($request, 'identity_images');
        if (!$hasContactImages) {
            Toastr::error(translate('Please upload at least one contact identity image'));

            return $this->backWithInputAndDraft($request, $formKey);
        }

        // Enforce at least one company identity image when provider is company.
        if ($request->provider_type === 'company') {
            $hasCompanyImages = $this->requestHasValidUploadedFile($request, 'company_identity_images');
            if (!$hasCompanyImages) {
                Toastr::error(translate('Please upload at least one company identity image'));

                return $this->backWithInputAndDraft($request, $formKey);
            }
        }


        if ($request->plan_type == 'subscription_based'){
            $package = $this->subscriptionPackage->where('id',$request->selected_package_id)->ofStatus(1)->first();
            $vatPercentage      = (int)((business_config('subscription_vat', 'subscription_Setting'))->live_values ?? 0);
            if (!$package){
                Toastr::error(translate('Please Select valid plan'));

                return $this->backWithInputAndDraft($request, $formKey);
            }

            $id                 = $package?->id;
            $price              = $package?->price;
            $name               = $package?->name;
        }

        $identityImages = [];
        if ($request->has('identity_images')) {
            foreach ($request->identity_images as $image) {
                if (! $image) {
                    continue;
                }
                $imageName = file_uploader('provider/identity/', APPLICATION_IMAGE_FORMAT, $image);
                $identityImages[] = ['image'=>$imageName, 'storage'=> getDisk()];
            }
        }

        if ($request->has('identity_pdf_files')) {
            foreach ($request->identity_pdf_files as $pdf) {
                if (! $pdf) {
                    continue;
                }
                $pdfName = file_uploader('provider/identity/', 'pdf', $pdf);
                $identityImages[] = ['image'=>$pdfName, 'storage'=> getDisk()];
            }
        }

        $companyIdentityImages = [];
        if ($request->has('company_identity_images')) {
            foreach ($request->company_identity_images as $image) {
                if (! $image) {
                    continue;
                }
                $imageName = file_uploader('provider/company-identity/', APPLICATION_IMAGE_FORMAT, $image);
                $companyIdentityImages[] = ['image' => $imageName, 'storage' => getDisk()];
            }
        }

        if ($request->has('company_identity_pdf_files')) {
            foreach ($request->company_identity_pdf_files as $pdf) {
                if (! $pdf) {
                    continue;
                }
                $pdfName = file_uploader('provider/company-identity/', 'pdf', $pdf);
                $companyIdentityImages[] = ['image' => $pdfName, 'storage' => getDisk()];
            }
        }

        $provider = $this->provider;
        $provider->provider_type = $request->provider_type;

        // For Individual providers, we don't ask company/contact duplication.
        // Still populate provider->company_* for compatibility with existing code/views.
        if ($request->provider_type === 'company') {
            $provider->company_name = $request->company_name;
            $provider->company_phone = $request->company_phone;
            $provider->company_email = $request->company_email;
        } else {
            $provider->company_name = $request->contact_person_name;
            $provider->company_phone = $request->contact_person_phone;
            $provider->company_email = $request->contact_person_email;
        }

        // Edit-mode remove support.
        if ($request->boolean('logo_remove')) {
            $provider->logo = null;
        }
        if ($request->has('logo')) {
            $provider->logo = file_uploader('provider/logo/', APPLICATION_IMAGE_FORMAT, $request->file('logo'));
        }
        $provider->company_address = $request->company_address;
        if (\Illuminate\Support\Facades\Schema::hasColumn('providers', 'district')) {
            $provider->district = $request->filled('district') ? $request->district : null;
        }

        $provider->contact_person_name = $request->contact_person_name;
        $provider->contact_person_phone = $request->contact_person_phone;
        $provider->contact_person_email = $request->contact_person_email;

        if ($request->boolean('contact_person_photo_remove')) {
            $provider->contact_person_photo = null;
        }
        if ($request->has('contact_person_photo')) {
            $provider->contact_person_photo = file_uploader('provider/contact_person_photo/', APPLICATION_IMAGE_FORMAT, $request->file('contact_person_photo'));
        }

        // Save company identity docs (only required for provider_type=company).
        if ($request->provider_type === 'company') {
            $provider->company_identity_type = $request->company_identity_type;
            $provider->company_identity_number = $request->company_identity_number;
            $provider->company_identity_images = $companyIdentityImages;
        } else {
            $provider->company_identity_type = null;
            $provider->company_identity_number = null;
            $provider->company_identity_images = [];
        }
        $provider->is_approved = 1;
        $provider->is_active = 1;
        $provider->zone_id = $leafZoneIds[0];
        $provider->coordinates = ['latitude' => $request['latitude'], 'longitude' => $request['longitude']];

        $upgradeOwner = User::resolveCustomerUserForProviderOnboarding(
            (string) $request->contact_person_phone,
            (string) $request->contact_person_email
        );
        if ($upgradeOwner) {
            $owner = User::query()->findOrFail($upgradeOwner->id);
            $owner->customer_app_access = true;
        } else {
            $owner = $this->owner;
            $owner->customer_app_access = false;
        }

        $nameParts = preg_split('/\s+/u', trim((string) $request->contact_person_name), 2, PREG_SPLIT_NO_EMPTY);
        $owner->first_name = $nameParts[0] ?? $owner->first_name ?? '';
        $owner->last_name = $nameParts[1] ?? $owner->last_name ?? '';

        $owner->email = $request->contact_person_email;
        $owner->phone = $request->contact_person_phone;
        $owner->identification_number = $request->identity_number;
        $owner->identification_type = $request->identity_type;
        $owner->is_active = 1;
        $owner->identification_image = $identityImages;
        $owner->password = bcrypt(provider_default_password_plain($request->contact_person_phone));
        $owner->user_type = 'provider-admin';

        app(ProviderContactUniquenessGuard::class)->run(
            (string) $request->contact_person_phone,
            (string) $request->contact_person_email,
            function () use ($provider, $owner, $request, $leafZoneIds) {
                DB::transaction(function () use ($provider, $owner, $request, $leafZoneIds) {
                    $owner->save();
                    $owner->zones()->sync($leafZoneIds);
                    $provider->user_id = $owner->id;
                    $provider->save();
                    $provider->zones()->sync(
                        collect($leafZoneIds)->mapWithKeys(fn (string $zid) => [$zid => []])->all()
                    );
                    $provider->syncServiceAreasFromInput($request->input('area_id', $request->input('area_ids')));

                    $serviceLocation = ['customer'];
                    ProviderSetting::create([
                        'provider_id'   => $provider->id,
                        'key_name'      => 'service_location',
                        'live_values'   => json_encode($serviceLocation),
                        'test_values'   => json_encode($serviceLocation),
                        'settings_type' => 'provider_config',
                        'mode'          => 'live',
                        'is_active'     => 1,
                    ]);

                    $allSubs = $this->subCategoriesForZonesQuery($leafZoneIds)->get();
                    $allowedIds = $allSubs->pluck('id')->all();
                    $rawIds = $request->input('subscribed_sub_category_ids', []);
                    if (! is_array($rawIds)) {
                        $rawIds = [];
                    }
                    $requested = [];
                    foreach ($rawIds as $rid) {
                        if (is_string($rid) && Str::isUuid($rid) && in_array($rid, $allowedIds, true)) {
                            $requested[] = $rid;
                        }
                    }
                    $requested = array_values(array_unique($requested));

                    foreach ($allSubs as $subCategory) {
                        $this->subscribedService->create([
                            'provider_id' => $provider->id,
                            'category_id' => $subCategory->parent_id,
                            'sub_category_id' => $subCategory->id,
                            'is_subscribed' => in_array($subCategory->id, $requested, true) ? 1 : 0,
                        ]);
                    }
                });
            }
        );

        // Upload additional documents (optional).
        $additionalDocuments = $request->input('additional_documents', []);
        if (is_array($additionalDocuments) && count($additionalDocuments) > 0) {
            foreach ($additionalDocuments as $docIndex => $doc) {
                $docName = trim($doc['name'] ?? '');
                $docDescription = $doc['description'] ?? null;
                $files = $request->file('additional_documents.' . $docIndex . '.files', []);
                if (! is_array($files)) {
                    $files = $files ? [$files] : [];
                }

                if (!$docName && empty($files)) {
                    continue; // Completely empty row.
                }

                if (empty($files)) {
                    Toastr::error(translate('Please upload at least one file for document'));

                    return $this->backWithInputAndDraft($request, $formKey);
                }

                if (!$docName && !empty($files)) {
                    Toastr::error(translate('Please enter document name'));

                    return $this->backWithInputAndDraft($request, $formKey);
                }

                $documentId = (string) \Illuminate\Support\Str::uuid();
                DB::table('providers_additional_documents')->insert([
                    'id' => $documentId,
                    'provider_id' => $provider->id,
                    'document_name' => $docName,
                    'document_description' => $docDescription,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($files as $file) {
                    if (!$file) continue;
                    $extension = $file->getClientOriginalExtension() ?: 'bin';
                    $filePath = file_uploader(
                        'provider/additional-documents/' . $documentId,
                        $extension,
                        $file
                    );

                    DB::table('providers_additional_document_files')->insert([
                        'id' => (string) \Illuminate\Support\Str::uuid(),
                        'document_id' => $documentId,
                        'file_path' => $filePath,
                        'storage' => getDisk(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        $emailStatus = business_config('email_config_status', 'email_config')->live_values;

        if ($emailStatus){
            try {
                Mail::to(User::where('user_type', 'super-admin')->value('email'))->send(new NewJoiningRequestMail($provider));
            } catch (\Exception $exception) {
                info($exception);
            }
        }


        if ($request->plan_type == 'subscription_based') {
            $provider_id = $provider?->id;
            if ($request->plan_price == 'received_money') {

                $payment = $this->paymentRequest;
                $payment->payment_amount = $price;
                $payment->success_hook = 'subscription_success';
                $payment->failure_hook = 'subscription_fail';
                $payment->payer_id = $provider->user_id;
                $payment->payment_method = 'manually';
                $payment->additional_data = json_encode($request->all());
                $payment->attribute = 'provider-reg';
                $payment->attribute_id = $provider_id;
                $payment->payment_platform = 'web';
                $payment->is_paid = 1;
                $payment->save();
                $request['payment_id'] = $payment->id;

                $result = $this->handlePurchasePackageSubscription($id, $provider_id, $request->all() , $price, $name);

                if (!$result) {
                    Toastr::error(translate('Something error'));

                    return $this->backWithInputAndDraft($request, $formKey);
                }
            }
            if ($request->plan_price == 'free_trial') {
                $result = $this->handleFreeTrialPackageSubscription($id, $provider_id, $price, $name);
                if (!$result) {
                    Toastr::error(translate('Something error'));

                    return $this->backWithInputAndDraft($request, $formKey);
                }
            }
        }

        $this->clearProviderFormDraft($formKey);

        return redirect()->route('admin.provider.create')->with('provider_created', [
            'id' => $provider->id,
            'name' => (string) ($provider->company_name ?: $provider->contact_person_name),
        ]);
    }

    /**
     * Show the specified resource.
     * @param int $id
     * @param Request $request
     * @return Application|Factory|View|\Illuminate\Foundation\Application|RedirectResponse
     */
    public function details($id, Request $request): \Illuminate\Foundation\Application|View|Factory|RedirectResponse|Application
    {
        $this->authorize('provider_view');
        $request->validate([
            'web_page' => 'in:overview,questionnaire,subscribed_services,expertise,work_showcase,bookings,withdrawn_bookings,special_bookings,serviceman_list,settings,bank_information,reviews,subscription,payment,performance',
        ]);

        $webPage = $request->has('web_page') ? $request['web_page'] : 'overview';

        if (! $this->provider->where('id', $id)->exists()) {
            Toastr::error(translate('Provider_or_account_not_found'));

            return redirect()->route('admin.provider.list');
        }

        //overview (no payment widgets; those are on the Payment tab)
        if ($request->web_page == 'overview') {
            $provider = $this->provider->with('owner.account', 'zone', 'areas')->withCount(['bookings'])->find($id);
            $bookingOverview = DB::table('bookings')->where('provider_id', $id)
                ->select('booking_status', DB::raw('count(*) as total'))
                ->groupBy('booking_status')
                ->get();

            $status = ['accepted', 'ongoing', 'completed', 'canceled'];
            $bookingStatusCounts = [];
            foreach ($status as $item) {
                $bookingStatusCounts[$item] = (int) ($bookingOverview->where('booking_status', $item)->first()->total ?? 0);
            }
            $total = array_values($bookingStatusCounts);

            $subscribedServiceCategoryCounts = DB::table('subscribed_services as ss')
                ->leftJoin('categories as c', 'c.id', '=', 'ss.category_id')
                ->where('ss.provider_id', $id)
                ->where('ss.is_subscribed', 1)
                ->select('ss.category_id', DB::raw('MAX(c.name) as category_name'), DB::raw('COUNT(*) as total'))
                ->groupBy('ss.category_id')
                ->orderByDesc('total')
                ->get();
            $totalSubscribedServices = (int) $subscribedServiceCategoryCounts->sum('total');

            $providerBookingIds = DB::table('bookings')->where('provider_id', $id)->pluck('id')->toArray();
            $bookingIdsWithRepeats = DB::table('booking_repeats')->whereNotNull('booking_id')->distinct()->pluck('booking_id')->toArray();
            $oneTimeQuery = DB::table('bookings')->where('provider_id', $id)->where(function ($q) {
                provider_payment_tab_one_time_revenue_bookings_inner($q);
            });
            if (!empty($bookingIdsWithRepeats)) {
                $oneTimeQuery->whereNotIn('id', $bookingIdsWithRepeats);
            }
            $completedOneTimeBookingIds = $oneTimeQuery->pluck('id');

            $oneTimeBookingsForRevenue = Booking::whereIn('id', $completedOneTimeBookingIds)->with('extra_services')->get();
            $completedRepeatIds = collect();
            if (!empty($providerBookingIds)) {
                $completedRepeatIds = DB::table('booking_repeats')
                    ->where('booking_status', 'completed')
                    ->whereIn('booking_id', $providerBookingIds)
                    ->pluck('id');
            }
            $repeatsForRevenue = $completedRepeatIds->isNotEmpty()
                ? BookingRepeat::whereIn('id', $completedRepeatIds)->with('booking.extra_services')->get()
                : collect();

            $paymentSummary = aggregate_provider_payment_summary_for_completed_jobs($oneTimeBookingsForRevenue, $repeatsForRevenue);
            $totalRevenue = $paymentSummary['total_revenue'];
            $totalCompanyCommission = $paymentSummary['total_company_commission'];
            $providerNetEarning = $paymentSummary['provider_net_earning'];
            $scaledLossProviderShareTotal = (float) ($paymentSummary['scaled_loss_provider_share_total'] ?? 0);
            $scaledLossCompanyShareTotal = (float) ($paymentSummary['scaled_loss_company_share_total'] ?? 0);

            $additionalDocuments = DB::table('providers_additional_documents')
                ->where('provider_id', $id)
                ->orderByDesc('created_at')
                ->get();
            $additionalDocumentFiles = collect();
            if ($additionalDocuments->isNotEmpty()) {
                $additionalDocumentFiles = DB::table('providers_additional_document_files')
                    ->whereIn('document_id', $additionalDocuments->pluck('id'))
                    ->orderBy('id')
                    ->get()
                    ->groupBy('document_id');
            }

            $pendingShowcaseItems = ProviderShowcaseItem::where('provider_id', $id)
                ->with('storage')
                ->where('is_approved', ProviderShowcaseItem::STATUS_PENDING)
                ->orderByDesc('created_at')
                ->get();
            $providerOtherPhones = app(ProviderOtherPhoneService::class)->displayForProvider((string) $id);

            return view('providermanagement::admin.provider.detail.overview', compact(
                'provider',
                'webPage',
                'total',
                'bookingStatusCounts',
                'totalSubscribedServices',
                'subscribedServiceCategoryCounts',
                'totalRevenue',
                'providerNetEarning',
                'totalCompanyCommission',
                'scaledLossProviderShareTotal',
                'scaledLossCompanyShareTotal',
                'additionalDocuments',
                'additionalDocumentFiles',
                'pendingShowcaseItems',
                'providerOtherPhones',
            ));

        } //subscribed_services
        elseif ($request->web_page == 'subscribed_services') {
            $search = $request->has('search') ? $request['search'] : '';
            $status = $request->has('status') ? $request['status'] : 'all';
            $rawCategoryIds = $request->input('category_ids', []);
            if (! is_array($rawCategoryIds)) {
                $rawCategoryIds = [];
            }
            $selectedCategoryIds = [];
            $subscribedFilterCategories = collect();

            $subscribedServicesEmptyState = null;
            $subscribedServicesZoneNames = [];
            $eligibleSubCategoryCountForZones = 0;

            // Subcategories union across all leaf zones this provider covers.
            // category_zone uses leaf IDs; provider_zone / zone_id may store parent zones — normalize like create/update.
            $provider = $this->provider->with(['owner', 'zones'])->find($id);
            $coverageZoneIds = $provider->zones->pluck('id')->map(fn ($zid) => (string) $zid)->filter()->values()->all();
            if ($coverageZoneIds === [] && $provider->zone_id) {
                $coverageZoneIds = [(string) $provider->zone_id];
            }
            $leafZoneIds = app(ZoneCoverageNormalizationService::class)->normalizeToLeafZoneIds($coverageZoneIds);

            if ($leafZoneIds === []) {
                $queryParam = array_filter([
                    'web_page' => $webPage,
                    'status' => $status,
                    'search' => trim((string) $search) !== '' ? $search : null,
                ], fn ($v) => $v !== null && $v !== '');

                $subCategories = new \Illuminate\Pagination\LengthAwarePaginator(
                    collect(),
                    0,
                    pagination_limit(),
                    1,
                    ['path' => $request->url()]
                );
                $subCategories->appends($queryParam);
                if ($coverageZoneIds === [] && !$provider->zone_id) {
                    $subscribedServicesEmptyState = 'no_zones';
                } else {
                    $subscribedServicesEmptyState = 'zones_unresolved';
                    $subscribedServicesZoneNames = $this->zone->withoutGlobalScope('translate')
                        ->whereIn('id', $coverageZoneIds)
                        ->orderBy('name')
                        ->pluck('name')
                        ->map(fn ($n) => (string) $n)
                        ->filter()
                        ->values()
                        ->all();
                }
            } else {
                $eligibleSubCategoryCountForZones = $this->subCategoriesForZonesQuery($leafZoneIds)->count();
                $subscribedServicesZoneNames = $this->zone->withoutGlobalScope('translate')
                    ->whereIn('id', $leafZoneIds)
                    ->orderBy('name')
                    ->pluck('name')
                    ->map(fn ($n) => (string) $n)
                    ->filter()
                    ->values()
                    ->all();

                $allowedParentIds = $this->subCategoriesForZonesQuery($leafZoneIds)
                    ->pluck('parent_id')
                    ->unique()
                    ->filter()
                    ->values()
                    ->all();

                $subscribedFilterCategories = $this->category
                    ->whereIn('id', $allowedParentIds)
                    ->ofType('main')
                    ->ofStatus(1)
                    ->orderBy('name')
                    ->get();

                $allowedParentIdSet = array_flip($allowedParentIds);
                foreach ($rawCategoryIds as $rid) {
                    if (is_string($rid) && Str::isUuid($rid) && isset($allowedParentIdSet[$rid])) {
                        $selectedCategoryIds[] = $rid;
                    }
                }
                $selectedCategoryIds = array_values(array_unique($selectedCategoryIds));

                $queryParam = array_filter([
                    'web_page' => $webPage,
                    'status' => $status,
                    'search' => trim((string) $search) !== '' ? $search : null,
                    'category_ids' => $selectedCategoryIds !== [] ? $selectedCategoryIds : null,
                ], fn ($v) => $v !== null && $v !== '');

                // Get all subcategories available for the provider's zones
                $subCategoriesQuery = $this->category->withCount('services')
                    ->with(['services'])
                    ->whereHas('parent.zones', function ($query) use ($leafZoneIds) {
                        $query->whereIn('category_zone.zone_id', $leafZoneIds);
                    })
                    ->whereHas('parent', function ($query) {
                        $query->where('is_active', 1);
                    })
                    ->ofStatus(1)
                    ->ofType('sub')
                    ->when($selectedCategoryIds !== [], function ($query) use ($selectedCategoryIds) {
                        $query->whereIn('parent_id', $selectedCategoryIds);
                    });

                // Apply search filter
                if ($search) {
                    $keys = explode(' ', $search);
                    $subCategoriesQuery->where(function ($query) use ($keys) {
                        foreach ($keys as $key) {
                            $query->orWhere('name', 'LIKE', '%' . $key . '%');
                        }
                    });
                }

                // Get all subcategories
                $allSubCategories = $subCategoriesQuery->get();

                if ($allSubCategories->isEmpty()) {
                    $subCategories = new \Illuminate\Pagination\LengthAwarePaginator(
                        collect(),
                        0,
                        pagination_limit(),
                        1,
                        ['path' => $request->url()]
                    );
                    $subCategories->appends($queryParam);
                } else {
                    // Ensure all subcategories have a subscribed_service record
                    foreach ($allSubCategories as $subCategory) {
                        $existingService = $this->subscribedService
                            ->where('provider_id', $id)
                            ->where('sub_category_id', $subCategory->id)
                            ->first();

                        if (!$existingService) {
                            $this->subscribedService->create([
                                'provider_id' => $id,
                                'sub_category_id' => $subCategory->id,
                                'category_id' => $subCategory->parent_id,
                                'is_subscribed' => 0
                            ]);
                        }
                    }

                    $subCategories = $this->subscribedService->newQuery()
                        ->where('subscribed_services.provider_id', $id)
                        ->whereIn('subscribed_services.sub_category_id', $allSubCategories->pluck('id')->toArray())
                        ->join('categories as ss_cat_parent', 'ss_cat_parent.id', '=', 'subscribed_services.category_id')
                        ->join('categories as ss_cat_sub', 'ss_cat_sub.id', '=', 'subscribed_services.sub_category_id')
                        ->select('subscribed_services.*')
                        ->with([
                            'category',
                            'sub_category' => function ($query) {
                                return $query->withCount('services')->with(['services', 'parent']);
                            },
                        ])
                        ->when($status != 'all', function ($query) use ($status) {
                            return $query->where('subscribed_services.is_subscribed', (($status == 'subscribed') ? 1 : 0));
                        })
                        ->when(trim((string) $search) !== '', function ($query) use ($search) {
                            $query->where(function ($q) use ($search) {
                                foreach (array_filter(explode(' ', $search)) as $key) {
                                    $q->orWhereHas('sub_category', function ($sub) use ($key) {
                                        $sub->where('name', 'LIKE', '%' . $key . '%');
                                    });
                                }
                            });
                        })
                        ->orderBy('ss_cat_parent.name')
                        ->orderBy('ss_cat_sub.name')
                        ->paginate(pagination_limit())
                        ->appends($queryParam);
                }
            }

            if ($subCategories->total() === 0 && $subscribedServicesEmptyState === null) {
                $subscribedServicesEmptyState = $eligibleSubCategoryCountForZones === 0
                    ? 'no_categories'
                    : 'no_results';
            }

            return view('providermanagement::admin.provider.detail.subscribed-services', compact(
                'subCategories',
                'webPage',
                'status',
                'search',
                'provider',
                'subscribedServicesEmptyState',
                'subscribedServicesZoneNames',
                'subscribedFilterCategories',
                'selectedCategoryIds'
            ));

        } elseif ($request->web_page == 'expertise') {
            $provider = $this->provider->with('owner')->find($id);
            $expertise = app(ProviderExpertiseService::class)->groupsForProvider((string) $id);
            $expertiseGroups = $expertise['groups'];
            $expertiseAllServicesCount = $expertise['all_services_count'];
            $expertiseSelectedServicesCount = $expertise['selected_services_count'];
            $canEditExpertise = Gate::allows('provider_update');

            return view('providermanagement::admin.provider.detail.expertise', compact(
                'webPage',
                'provider',
                'expertiseGroups',
                'expertiseAllServicesCount',
                'expertiseSelectedServicesCount',
                'canEditExpertise'
            ));

        } //bookings & special_bookings (special = non-empty financial settlement_outcome on parent booking)
        elseif ($request->web_page == 'bookings' || $request->web_page == 'special_bookings') {

            $webPage = $request->web_page;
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

            $provider = $this->provider->with('owner')->find($id);

            $bookingsQuery = $this->booking->where('provider_id', $id)
                ->with(['customer', 'details_amounts', 'booking_partial_payments'])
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
                });
            if ($webPage === 'bookings') {
                $bookingsQuery->where(function ($q) {
                    $q->whereNull('settlement_outcome')->orWhere('settlement_outcome', '');
                });
            } else {
                $bookingsQuery->whereNotNull('settlement_outcome')->where('settlement_outcome', '!=', '');
            }

            $bookings = $bookingsQuery->latest()
                ->paginate(pagination_limit())->appends($queryParam);

            return view('providermanagement::admin.provider.detail.bookings', compact(
                'bookings',
                'webPage',
                'search',
                'provider',
                'bookingStatus',
                'paymentStatus',
                'startDate',
                'endDate',
                'filterCounter'
            ));

        } elseif ($request->web_page == 'withdrawn_bookings') {
            return redirect()->route('admin.provider.details', [$id, 'web_page' => 'bookings']);

        } //serviceman_list
        elseif ($request->web_page == 'serviceman_list') {
            $queryParam = ['web_page' => $webPage];

            $provider = $this->provider->with('owner')->find($id);

            $servicemen = $this->serviceman
                ->with(['user'])
                ->where('provider_id', $id)
                ->latest()
                ->paginate(pagination_limit())->appends($queryParam);

            return view('providermanagement::admin.provider.detail.serviceman-list', compact('servicemen', 'webPage', 'provider'));

        } //questionnaire
        elseif ($request->web_page == 'questionnaire') {
            $provider = $this->provider->with(['owner', 'questionnaire.recorder', 'questionnaire.updater'])->find($id);
            $questionnaire = $provider?->questionnaire;
            $answers = is_array($questionnaire?->answers) ? $questionnaire->answers : [];
            $sections = ProviderOnboardingQuestionnaire::sections();
            $canEdit = Gate::allows('provider_update');
            $editing = $canEdit && ($questionnaire === null || $request->boolean('edit'));
            $answeredCount = ProviderOnboardingQuestionnaire::answeredCount($answers);
            $totalCount = ProviderOnboardingQuestionnaire::questionCount();

            return view('providermanagement::admin.provider.detail.questionnaire', compact(
                'webPage',
                'provider',
                'questionnaire',
                'answers',
                'sections',
                'canEdit',
                'editing',
                'answeredCount',
                'totalCount'
            ));

        } //settings
        elseif ($request->web_page == 'settings') {
            $provider = $this->provider->with('owner')->find($id);
            return view('providermanagement::admin.provider.detail.settings', compact('webPage', 'provider'));

        } //bank_info
        elseif ($request->web_page == 'bank_information') {
            $provider = $this->provider->with('owner.account', 'bank_details', 'bank_detail')->find($id);
            return view('providermanagement::admin.provider.detail.bank-information', compact('webPage', 'provider'));

        } //reviews
        elseif ($request->web_page == 'reviews') {

            $search = $request->has('search') ? $request['search'] : '';
            $reviewTab = $request->get('review_tab', 'received');
            if (!in_array($reviewTab, ['received', 'given'], true)) {
                $reviewTab = 'received';
            }
            $queryParam = ['search' => $search, 'web_page' => $request['web_page'], 'review_tab' => $reviewTab];

            $provider = $this->provider->with(['owner.account', 'reviews'])->withCount(['bookings'])->find($id);

            if ($reviewTab === 'given') {
                $reviews = ProviderCustomerReview::query()
                    ->with(['booking', 'customer'])
                    ->where('provider_id', $id)
                    ->when($search, function ($query) use ($search) {
                        $keys = explode(' ', $search);
                        foreach ($keys as $key) {
                            $query->where(function ($q) use ($key) {
                                $q->where('review_comment', 'LIKE', '%' . $key . '%')
                                    ->orWhere('readable_id', 'LIKE', '%' . $key . '%')
                                    ->orWhereHas('booking', fn ($bq) => $bq->where('readable_id', 'LIKE', '%' . $key . '%'))
                                    ->orWhereHas('customer', function ($cq) use ($key) {
                                        $cq->where('first_name', 'LIKE', '%' . $key . '%')
                                            ->orWhere('last_name', 'LIKE', '%' . $key . '%')
                                            ->orWhere('email', 'LIKE', '%' . $key . '%');
                                    });
                            });
                        }
                    })
                    ->latest()
                    ->paginate(pagination_limit())
                    ->appends($queryParam);
            } else {
                $reviews = $this->booking->with(['reviews.service'])
                    ->when($request->has('search'), function ($query) use ($request) {
                        $keys = explode(' ', $request['search']);
                        $query->whereHas('reviews', function ($query) use ($keys) {
                            foreach ($keys as $key) {
                                $query->where('review_comment', 'LIKE', '%' . $key . '%')
                                    ->orWhere('readable_id', 'LIKE', '%' . $key . '%');
                            }
                        });
                    })
                    ->whereHas('reviews', function ($query) use ($id) {
                        $query->where('provider_id', $id);
                    })
                    ->latest()
                    ->paginate(pagination_limit())
                    ->appends($queryParam);
            }

            $bookingOverview = DB::table('bookings')
                ->where('provider_id', $id)
                ->select('booking_status', DB::raw('count(*) as total'))
                ->groupBy('booking_status')
                ->get();

            $status = ['accepted', 'ongoing', 'completed', 'canceled'];
            $total = [];
            foreach ($status as $item) {
                if ($bookingOverview->where('booking_status', $item)->first() !== null) {
                    $total[] = $bookingOverview->where('booking_status', $item)->first()->total;
                } else {
                    $total[] = 0;
                }
            }


            return view('providermanagement::admin.provider.detail.reviews', compact('webPage', 'provider', 'reviews', 'search', 'provider', 'total', 'reviewTab'));

        }//reviews
        elseif ($request->web_page == 'performance') {
            $provider = $this->provider->with('owner.account')->find($id);
            $performanceService = app(ProviderPerformanceService::class);

            $metricsRow = $performanceService->getAggregatedProviderPerformanceMetrics([$id])->get($id);
            $metrics = (object) ($metricsRow ? (array) $metricsRow : []);

            $incidents = ProviderIncident::query()
                ->where('provider_id', $id)
                ->with(['createdBy', 'booking'])
                ->latest()
                ->paginate(20)
                ->withQueryString();

            return view('providermanagement::admin.provider.detail.performance', compact(
                'webPage',
                'provider',
                'metrics',
                'incidents'
            ));
        }
        elseif ($request->web_page == 'subscription') {

            $provider = $this->provider->with('owner')->where('id', $id)->first();
            $providerId = $provider->id;
            $subscriptionStatus = (int)((business_config('provider_subscription', 'provider_config'))->live_values);
            $commission = $provider->commission_status == 1 ? $provider->commission_percentage : (business_config('default_commission', 'business_information'))->live_values;
            $subscriptionDetails = $this->packageSubscriber->where('provider_id', $id)->first();
            $commissionTierForm = $this->commissionTierFormContext($provider);

            if ($subscriptionDetails){
                $subscriptionPrice = $this->subscriptionPackage->where('id', $subscriptionDetails?->subscription_package_id)->value('price');
                $vatPercentage      = (int)((business_config('subscription_vat', 'subscription_Setting'))->live_values ?? 0);

                $start = Carbon::parse($subscriptionDetails?->package_start_date)->subDay() ?? '';
                $end = Carbon::parse($subscriptionDetails?->package_end_date)?? '';
                $daysDifference = $start->diffInDays($end, false);

                $bookingCheck = $subscriptionDetails?->limits->where('provider_id', $id)->where('key', 'booking')->first();
                $categoryCheck = $subscriptionDetails?->limits->where('provider_id', $id)->where('key', 'category')->first();
                $isBookingLimit = $bookingCheck?->is_limited;
                $isCategoryLimit = $categoryCheck?->is_limited;

                $totalBill = $subscriptionDetails?->logs->where('provider_id', $providerId)->sum('package_price') ?? 0.00;
                $totalPurchase = $subscriptionDetails?->logs->where('provider_id', $providerId)->count() ?? 0;
                $calculationVat = $subscriptionPrice * ($vatPercentage / 100);
                $renewalPrice = $subscriptionPrice + $calculationVat;

                return view('providermanagement::admin.provider.detail.subscription', array_merge(
                    compact('webPage', 'provider', 'subscriptionDetails', 'daysDifference', 'bookingCheck', 'categoryCheck', 'isBookingLimit', 'isCategoryLimit', 'totalBill', 'totalPurchase', 'renewalPrice', 'commission', 'subscriptionStatus'),
                    $commissionTierForm
                ));
            }

            return view('providermanagement::admin.provider.detail.subscription', array_merge(
                compact('webPage', 'provider', 'subscriptionDetails', 'commission', 'subscriptionStatus'),
                $commissionTierForm
            ));

        }
        elseif ($request->web_page == 'payment') {
            $provider = $this->provider->with('owner.account')->find($id);
            $providerId = $provider->id;
            $providerBookingIds = DB::table('bookings')->where('provider_id', $providerId)->pluck('id')->toArray();
            $bookingIdsWithRepeats = DB::table('booking_repeats')->whereNotNull('booking_id')->distinct()->pluck('booking_id')->toArray();

            $oneTimeQuery = DB::table('bookings')->where('provider_id', $providerId)->where(function ($q) {
                provider_payment_tab_one_time_revenue_bookings_inner($q);
            });
            if (!empty($bookingIdsWithRepeats)) {
                $oneTimeQuery->whereNotIn('id', $bookingIdsWithRepeats);
            }
            $completedOneTimeBookingIds = $oneTimeQuery->pluck('id');

            $oneTimeSettlementById = $completedOneTimeBookingIds->isEmpty()
                ? collect()
                : Booking::whereIn('id', $completedOneTimeBookingIds)->pluck('settlement_outcome', 'id');

            $specialOneTimeIds = $completedOneTimeBookingIds->filter(function ($bid) use ($oneTimeSettlementById) {
                return $this->bookingHasSpecialFinancialSettlement($oneTimeSettlementById->get($bid));
            })->values();
            $normalOneTimeIds = $completedOneTimeBookingIds->diff($specialOneTimeIds)->values();

            $completedRepeatIds = collect();
            if (!empty($providerBookingIds)) {
                $completedRepeatIds = DB::table('booking_repeats')->where('booking_status', 'completed')->whereIn('booking_id', $providerBookingIds)->pluck('id');
            }

            $normalRepeatIds = collect();
            $specialRepeatIds = collect();
            if ($completedRepeatIds->isNotEmpty()) {
                foreach (BookingRepeat::whereIn('id', $completedRepeatIds)->with('booking')->get() as $repeatRow) {
                    if ($this->bookingHasSpecialFinancialSettlement($repeatRow->booking?->settlement_outcome ?? null)) {
                        $specialRepeatIds->push($repeatRow->id);
                    } else {
                        $normalRepeatIds->push($repeatRow->id);
                    }
                }
            }

            // Summary widgets: all completed one-time + repeats (includes special settlement bookings)
            $oneTimeBookingsForRevenue = Booking::whereIn('id', $completedOneTimeBookingIds)->with('extra_services')->get();
            $repeatsForRevenue = $completedRepeatIds->isNotEmpty()
                ? BookingRepeat::whereIn('id', $completedRepeatIds)->with('booking.extra_services')->get()
                : collect();
            $paymentSummary = aggregate_provider_payment_summary_for_completed_jobs($oneTimeBookingsForRevenue, $repeatsForRevenue);
            $totalRevenue = $paymentSummary['total_revenue'];
            $totalCompanyCommission = $paymentSummary['total_company_commission'];
            $providerNetEarning = $paymentSummary['provider_net_earning'];
            $scaledLossProviderShareTotal = (float) ($paymentSummary['scaled_loss_provider_share_total'] ?? 0);
            $scaledLossCompanyShareTotal = (float) ($paymentSummary['scaled_loss_company_share_total'] ?? 0);
            $bookingSettlementAggregate = aggregate_provider_booking_settlement_net_for_completed_jobs($oneTimeBookingsForRevenue, $repeatsForRevenue);
            $ledgerManualTotals = provider_ledger_manual_flow_totals_for_provider((string) $providerId);
            $bookingSettlementNetBeforeLedger = (float) $bookingSettlementAggregate['settlement_net'];
            $bookingSettlementNet = round(
                $bookingSettlementNetBeforeLedger - $ledgerManualTotals['payout_out_total'] + $ledgerManualTotals['collect_in_total'],
                2
            );
            $customerRefundDueTotal = $bookingSettlementAggregate['customer_refund_due_total'];
            $repeatGrandSumsByParentForReports = provider_payment_tab_sum_repeat_line_totals_by_parent_booking_id($repeatsForRevenue);

            $buildEarningReport = function ($oneTimeIds, $repeatIds) use ($repeatGrandSumsByParentForReports) {
                $report = collect();
                $oneTimeBookings = Booking::whereIn('id', $oneTimeIds)->with(['details_amounts', 'extra_services', 'booking_partial_payments'])->get();
                foreach ($oneTimeBookings as $b) {
                    $totalAmount = (float) get_provider_payment_tab_revenue_amount_for_booking($b);
                    $partsCharges = (float) get_booking_revenue_reporting_spare_parts_amount($b);
                    $extraServicesTotal = (float) booking_extra_services_total($b);
                    $extraServiceCharges = (float) ($b->extra_fee ?? 0) + ($extraServicesTotal - $partsCharges);
                    $serviceCharges = (float) $b->total_booking_amount;
                    $pair = provider_payment_tab_earning_commission_pair($b);
                    $providerEarning = $pair['provider_earning'];
                    $adminCommission = $pair['admin_commission'];
                    $settlementCols = provider_payment_tab_earning_report_settlement_columns_for_booking($b);
                    $report->push((object)[
                        'readable_id' => $b->readable_id ?? $b->id,
                        'booking_id' => $b->id,
                        'total_amount' => $totalAmount,
                        'service_charges' => $serviceCharges,
                        'extra_service_charges' => $extraServiceCharges,
                        'parts_charges' => $partsCharges,
                        'provider_earning' => $providerEarning,
                        'admin_commission' => $adminCommission,
                        'amount_received_by_company' => $settlementCols['amount_received_by_company'],
                        'amount_received_by_provider' => $settlementCols['amount_received_by_provider'],
                        'provider_owes_company' => $settlementCols['provider_owes_company'],
                        'company_owes_provider' => $settlementCols['company_owes_provider'],
                    ]);
                }
                $repeats = BookingRepeat::whereIn('id', $repeatIds)->with(['details_amounts', 'extra_services', 'booking.booking_partial_payments'])->get();
                foreach ($repeats as $r) {
                    $parentKey = (string) $r->booking_id;
                    $den = (float) ($repeatGrandSumsByParentForReports[$parentKey] ?? get_booking_total_amount($r));
                    $totalAmount = (float) get_provider_payment_tab_revenue_amount_for_repeat($r, $den);
                    $partsCharges = (float) get_booking_spare_parts_amount($r);
                    $extraServicesTotal = (float) booking_extra_services_total($r);
                    $extraServiceCharges = (float) ($r->extra_fee ?? 0) + ($extraServicesTotal - $partsCharges);
                    $serviceCharges = (float) $r->total_booking_amount;
                    $pair = provider_payment_tab_earning_commission_pair($r);
                    $providerEarning = $pair['provider_earning'];
                    $adminCommission = $pair['admin_commission'];
                    $settlementCols = provider_payment_tab_earning_report_settlement_columns_for_repeat($r, $den);
                    $report->push((object)[
                        'readable_id' => $r->readable_id ?? $r->id,
                        'booking_id' => $r->booking_id,
                        'total_amount' => $totalAmount,
                        'service_charges' => $serviceCharges,
                        'extra_service_charges' => $extraServiceCharges,
                        'parts_charges' => $partsCharges,
                        'provider_earning' => $providerEarning,
                        'admin_commission' => $adminCommission,
                        'amount_received_by_company' => $settlementCols['amount_received_by_company'],
                        'amount_received_by_provider' => $settlementCols['amount_received_by_provider'],
                        'provider_owes_company' => $settlementCols['provider_owes_company'],
                        'company_owes_provider' => $settlementCols['company_owes_provider'],
                    ]);
                }

                return $report;
            };

            $bookingEarningReport = $buildEarningReport($normalOneTimeIds, $normalRepeatIds);

            $settlementService = app(BookingFinancialSettlementService::class);
            $specialBookingEarningReport = collect();
            $specialOneTimeBookings = Booking::whereIn('id', $specialOneTimeIds)->with(['details_amounts', 'booking_partial_payments'])->get();
            foreach ($specialOneTimeBookings as $b) {
                $config = is_array($b->settlement_config) ? $b->settlement_config : [];
                $scaledLossMakingSplit = trim((string) ($b->settlement_outcome ?? '')) === BookingFinancialSettlementService::OUTCOME_SCALED_TO_PAYMENTS;
                $pair = provider_payment_tab_earning_commission_pair($b);
                $providerEarning = $pair['provider_earning'];
                $adminCommission = $pair['admin_commission'];
                $scaledCompanyLossLine = 0.0;
                $scaledProviderLossLine = 0.0;
                $scaledWriteoffLine = 0.0;
                $scaledWriteoffCompanyLine = 0.0;
                $scaledWriteoffProviderLine = 0.0;
                if ($scaledLossMakingSplit) {
                    $lossPreview = $settlementService->buildPreview($b);
                    $scaledCompanyLossLine = round((float) ($lossPreview['scaled_loss_company_share'] ?? 0), 2);
                    $scaledProviderLossLine = round((float) ($lossPreview['scaled_loss_provider_share'] ?? 0), 2);
                    $scaledWriteoffLine = round(max(0.0, (float) ($lossPreview['scaled_loss_writeoff_amount'] ?? 0)), 2);
                    $cfg = is_array($b->settlement_config) ? $b->settlement_config : [];
                    $scaledWriteoffCompanyLine = isset($cfg['scaled_loss_writeoff_company_amount']) && is_numeric($cfg['scaled_loss_writeoff_company_amount'])
                        ? round(max(0.0, (float) $cfg['scaled_loss_writeoff_company_amount']), 2) : 0.0;
                    $scaledWriteoffProviderLine = isset($cfg['scaled_loss_writeoff_provider_amount']) && is_numeric($cfg['scaled_loss_writeoff_provider_amount'])
                        ? round(max(0.0, (float) $cfg['scaled_loss_writeoff_provider_amount']), 2) : 0.0;
                    $grossOnFullBooking = provider_payment_tab_loss_making_earning_display_for_scaled($b, 1.0);
                    if ($grossOnFullBooking !== null) {
                        $providerEarning = (float) ($grossOnFullBooking['provider_earning_before_loss'] ?? 0);
                        $adminCommission = (float) ($grossOnFullBooking['admin_commission_before_loss'] ?? 0);
                    }
                }
                $settlementCols = provider_payment_tab_earning_report_settlement_columns_for_booking($b);
                $specialBookingEarningReport->push((object)[
                    'readable_id' => $b->readable_id ?? $b->id,
                    'booking_id' => $b->id,
                    'total_amount' => (float) get_provider_payment_tab_revenue_amount_for_booking($b),
                    'visiting_charges' => (float) $settlementService->resolveVisitChargesPaid($b, $config),
                    'closing_amount' => (float) $settlementService->resolveClosingAmountPaid($b, $config),
                    'provider_earning' => $providerEarning,
                    'admin_commission' => $adminCommission,
                    'scaled_loss_making_split' => $scaledLossMakingSplit,
                    'scaled_company_loss_line' => $scaledCompanyLossLine,
                    'scaled_provider_loss_line' => $scaledProviderLossLine,
                    'scaled_writeoff_line' => $scaledWriteoffLine,
                    'scaled_writeoff_company_line' => $scaledWriteoffCompanyLine,
                    'scaled_writeoff_provider_line' => $scaledWriteoffProviderLine,
                    'amount_received_by_company' => $settlementCols['amount_received_by_company'],
                    'amount_received_by_provider' => $settlementCols['amount_received_by_provider'],
                    'provider_owes_company' => $settlementCols['provider_owes_company'],
                    'company_owes_provider' => $settlementCols['company_owes_provider'],
                ]);
            }
            $specialRepeats = BookingRepeat::whereIn('id', $specialRepeatIds)->with(['details_amounts', 'booking.booking_partial_payments'])->get();
            foreach ($specialRepeats as $r) {
                $main = $r->booking;
                $config = is_array($main?->settlement_config) ? $main->settlement_config : [];
                $parentKey = (string) $r->booking_id;
                $den = (float) ($repeatGrandSumsByParentForReports[$parentKey] ?? get_booking_total_amount($r));
                $lineW = get_booking_total_amount($r) / max(0.01, $den);
                $scaledLossMakingSplit = $main instanceof Booking
                    && trim((string) ($main->settlement_outcome ?? '')) === BookingFinancialSettlementService::OUTCOME_SCALED_TO_PAYMENTS;
                $pair = provider_payment_tab_earning_commission_pair($r);
                $providerEarning = $pair['provider_earning'];
                $adminCommission = $pair['admin_commission'];
                $scaledCompanyLossLine = 0.0;
                $scaledProviderLossLine = 0.0;
                $scaledWriteoffLine = 0.0;
                $scaledWriteoffCompanyLine = 0.0;
                $scaledWriteoffProviderLine = 0.0;
                if ($scaledLossMakingSplit && $main instanceof Booking) {
                    $lossPreview = $settlementService->buildPreview($main);
                    $scaledCompanyLossLine = round((float) ($lossPreview['scaled_loss_company_share'] ?? 0) * $lineW, 2);
                    $scaledProviderLossLine = round((float) ($lossPreview['scaled_loss_provider_share'] ?? 0) * $lineW, 2);
                    $scaledWriteoffLine = round(max(0.0, (float) ($lossPreview['scaled_loss_writeoff_amount'] ?? 0)) * $lineW, 2);
                    $cfg = is_array($main->settlement_config) ? $main->settlement_config : [];
                    $scaledWriteoffCompanyLine = isset($cfg['scaled_loss_writeoff_company_amount']) && is_numeric($cfg['scaled_loss_writeoff_company_amount'])
                        ? round(max(0.0, (float) $cfg['scaled_loss_writeoff_company_amount']) * $lineW, 2) : 0.0;
                    $scaledWriteoffProviderLine = isset($cfg['scaled_loss_writeoff_provider_amount']) && is_numeric($cfg['scaled_loss_writeoff_provider_amount'])
                        ? round(max(0.0, (float) $cfg['scaled_loss_writeoff_provider_amount']) * $lineW, 2) : 0.0;
                    $grossOnFullBooking = provider_payment_tab_loss_making_earning_display_for_scaled($main, $lineW);
                    if ($grossOnFullBooking !== null) {
                        $providerEarning = (float) ($grossOnFullBooking['provider_earning_before_loss'] ?? 0);
                        $adminCommission = (float) ($grossOnFullBooking['admin_commission_before_loss'] ?? 0);
                    }
                }
                $settlementCols = provider_payment_tab_earning_report_settlement_columns_for_repeat($r, $den);
                $specialBookingEarningReport->push((object)[
                    'readable_id' => $r->readable_id ?? $r->id,
                    'booking_id' => $r->booking_id,
                    'total_amount' => (float) get_provider_payment_tab_revenue_amount_for_repeat($r, $den),
                    'visiting_charges' => $main ? (float) $settlementService->resolveVisitChargesPaid($main, $config) : 0.0,
                    'closing_amount' => $main ? (float) $settlementService->resolveClosingAmountPaid($main, $config) : 0.0,
                    'provider_earning' => $providerEarning,
                    'admin_commission' => $adminCommission,
                    'scaled_loss_making_split' => $scaledLossMakingSplit,
                    'scaled_company_loss_line' => $scaledCompanyLossLine,
                    'scaled_provider_loss_line' => $scaledProviderLossLine,
                    'scaled_writeoff_line' => $scaledWriteoffLine,
                    'scaled_writeoff_company_line' => $scaledWriteoffCompanyLine,
                    'scaled_writeoff_provider_line' => $scaledWriteoffProviderLine,
                    'amount_received_by_company' => $settlementCols['amount_received_by_company'],
                    'amount_received_by_provider' => $settlementCols['amount_received_by_provider'],
                    'provider_owes_company' => $settlementCols['provider_owes_company'],
                    'company_owes_provider' => $settlementCols['company_owes_provider'],
                ]);
            }

            $providerReceivedFromCompanyTotal = (float) ($ledgerManualTotals['payout_out_total'] ?? 0);
            $providerReceivedFromCustomerTotal = round(
                (float) $bookingEarningReport->sum(fn ($r) => (float) ($r->amount_received_by_provider ?? 0))
                + (float) $specialBookingEarningReport->sum(fn ($r) => (float) ($r->amount_received_by_provider ?? 0)),
                2
            );
            $providerReceivedTotalAllSources = round($providerReceivedFromCompanyTotal + $providerReceivedFromCustomerTotal, 2);

            $sumMoneyColumns = static function (\Illuminate\Support\Collection $collection, array $keys): array {
                $out = [];
                foreach ($keys as $key) {
                    $out[$key] = round((float) $collection->sum(fn ($r) => (float) ($r->{$key} ?? 0)), 2);
                }

                return $out;
            };

            $bookingEarningReportTotals = $sumMoneyColumns($bookingEarningReport, [
                'total_amount',
                'service_charges',
                'extra_service_charges',
                'parts_charges',
                'provider_earning',
                'admin_commission',
                'amount_received_by_company',
                'amount_received_by_provider',
                'provider_owes_company',
                'company_owes_provider',
            ]);

            $specialBookingEarningReportTotals = $sumMoneyColumns($specialBookingEarningReport, [
                'total_amount',
                'provider_earning',
                'admin_commission',
                'scaled_company_loss_line',
                'scaled_provider_loss_line',
                'scaled_writeoff_line',
                'scaled_writeoff_company_line',
                'scaled_writeoff_provider_line',
                'amount_received_by_company',
                'amount_received_by_provider',
                'provider_owes_company',
                'company_owes_provider',
            ]);
            // Visiting/closing are full-booking amounts repeated on each repeat row; sum once per booking_id.
            $specialVisitTotal = 0.0;
            $specialCloseTotal = 0.0;
            $specialVisitCloseSeenBookingId = [];
            foreach ($specialBookingEarningReport as $specialRow) {
                $bid = (string) ($specialRow->booking_id ?? '');
                if ($bid === '' || isset($specialVisitCloseSeenBookingId[$bid])) {
                    continue;
                }
                $specialVisitCloseSeenBookingId[$bid] = true;
                $specialVisitTotal += (float) ($specialRow->visiting_charges ?? 0);
                $specialCloseTotal += (float) ($specialRow->closing_amount ?? 0);
            }
            $specialBookingEarningReportTotals['visiting_charges'] = round($specialVisitTotal, 2);
            $specialBookingEarningReportTotals['closing_amount'] = round($specialCloseTotal, 2);

            $bookingReportPerPage = 20;
            $bookingReportPage = (int) $request->get('booking_page', 1);
            $bookingEarningReportPaginated = new \Illuminate\Pagination\LengthAwarePaginator(
                $bookingEarningReport->forPage($bookingReportPage, $bookingReportPerPage)->values(),
                $bookingEarningReport->count(),
                $bookingReportPerPage,
                $bookingReportPage,
                ['path' => $request->url(), 'pageName' => 'booking_page']
            );
            $bookingEarningReportPaginated->withQueryString();

            $specialBookingReportPage = (int) $request->get('special_booking_page', 1);
            $specialBookingEarningReportPaginated = new \Illuminate\Pagination\LengthAwarePaginator(
                $specialBookingEarningReport->forPage($specialBookingReportPage, $bookingReportPerPage)->values(),
                $specialBookingEarningReport->count(),
                $bookingReportPerPage,
                $specialBookingReportPage,
                ['path' => $request->url(), 'pageName' => 'special_booking_page']
            );
            $specialBookingEarningReportPaginated->withQueryString();

            $bookingMapForPaymentEvents = $providerBookingIds === []
                ? collect()
                : Booking::whereIn('id', $providerBookingIds)->get()->keyBy('id');

            $ledgerRowsForProvider = admin_ledger_company_counterparty_for_provider((string) $providerId, $providerBookingIds);

            $ledgerPage = max(1, (int) $request->get('ledger_page', 1));
            $providerLedger = new \Illuminate\Pagination\LengthAwarePaginator(
                $ledgerRowsForProvider->forPage($ledgerPage, 20)->values(),
                $ledgerRowsForProvider->count(),
                20,
                $ledgerPage,
                ['path' => $request->url(), 'pageName' => 'ledger_page']
            );
            $providerLedger->withQueryString();

            $mergedProviderPaymentEvents = admin_merged_payment_events_for_provider((string) $providerId, $providerBookingIds, $bookingMapForPaymentEvents);

            $trxPage = max(1, (int) $request->get('trx_page', 1));
            $providerPaymentEvents = new \Illuminate\Pagination\LengthAwarePaginator(
                $mergedProviderPaymentEvents->forPage($trxPage, 20)->values(),
                $mergedProviderPaymentEvents->count(),
                20,
                $trxPage,
                ['path' => $request->url(), 'pageName' => 'trx_page']
            );
            $providerPaymentEvents->withQueryString();

            $advancePaymentMethodGroups = AdminCompanyInflowPaymentService::advanceMethodGroups();

            $allowedPaymentSubs = ['ledger', 'recorded', 'earning', 'special_earning', 'disputed'];
            $paymentSub = (string) $request->get('payment_sub', 'ledger');
            if (! in_array($paymentSub, $allowedPaymentSubs, true)) {
                $paymentSub = 'ledger';
            }

            $disputedBookingsTotals = [];
            if ($paymentSub === 'disputed') {
                $disputedBookingsPaginated = Booking::query()
                    ->where('provider_id', $providerId)
                    ->whereNotNull('reopen_disputed_snapshot')
                    ->with(['customer'])
                    ->orderByDesc('reopen_resolved_at')
                    ->orderByDesc('updated_at')
                    ->paginate(20, ['*'], 'disputed_page');
                $disputedBookingsPaginated->withQueryString();

                $disputedBookingsTotals = [
                    'total_booking_amount' => 0.0,
                    'refund_company_amount' => 0.0,
                    'refund_provider_amount' => 0.0,
                    'provider_owes_company' => 0.0,
                    'company_owes_provider' => 0.0,
                    'retained_from_customer' => 0.0,
                    'final_admin_commission' => 0.0,
                    'final_provider_earning' => 0.0,
                ];
                foreach (Booking::query()
                    ->where('provider_id', $providerId)
                    ->whereNotNull('reopen_disputed_snapshot')
                    ->cursor() as $disputedRow) {
                    $snap = is_array($disputedRow->reopen_disputed_snapshot ?? null) ? $disputedRow->reopen_disputed_snapshot : [];
                    $disputedBookingsTotals['total_booking_amount'] += (float) ($disputedRow->total_booking_amount ?? 0);
                    $disputedBookingsTotals['refund_company_amount'] += (float) ($snap['refund_company_amount'] ?? 0);
                    $disputedBookingsTotals['refund_provider_amount'] += (float) ($snap['refund_provider_amount'] ?? 0);
                    $disputedBookingsTotals['provider_owes_company'] += (float) ($snap['provider_owes_company'] ?? 0);
                    $disputedBookingsTotals['company_owes_provider'] += (float) ($snap['company_owes_provider'] ?? 0);
                    $disputedBookingsTotals['retained_from_customer'] += (float) ($snap['retained_from_customer'] ?? $snap['final_net_to_customer'] ?? 0);
                    $disputedBookingsTotals['final_admin_commission'] += (float) ($snap['final_admin_commission'] ?? 0);
                    $disputedBookingsTotals['final_provider_earning'] += (float) ($snap['final_provider_earning'] ?? 0);
                }
                foreach (array_keys($disputedBookingsTotals) as $k) {
                    $disputedBookingsTotals[$k] = round($disputedBookingsTotals[$k], 2);
                }
            } else {
                $disputedBookingsPaginated = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20, 1, [
                    'path' => $request->url(),
                    'pageName' => 'disputed_page',
                ]);
                $disputedBookingsPaginated->withQueryString();
            }

            $providerPaymentLedgerContext = provider_payment_ledger_context([
                'collect_in_total' => $ledgerManualTotals['collect_in_total'] ?? 0,
                'payout_out_total' => $ledgerManualTotals['payout_out_total'] ?? 0,
                'booking_settlement_net_before_ledger' => $bookingSettlementNetBeforeLedger,
                'booking_settlement_net_after_ledger' => $bookingSettlementNet,
                'provider_account_payable' => (float) ($provider->owner->account->account_payable ?? 0),
                'provider_account_receivable' => (float) ($provider->owner->account->account_receivable ?? 0),
            ]);

            $providerCompensatedToCustomersTotal = (float) \Modules\BookingModule\Entities\BookingCompensation::query()
                ->where('provider_id', (string) $providerId)
                ->where('from_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_PROVIDER)
                ->where('to_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_CUSTOMER)
                ->sum('amount');
            $companyCompensatedToProviderTotal = (float) \Modules\BookingModule\Entities\BookingCompensation::query()
                ->where('provider_id', (string) $providerId)
                ->where('from_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_COMPANY)
                ->where('to_party', \Modules\BookingModule\Entities\BookingCompensation::PARTY_PROVIDER)
                ->sum('amount');

            $paymentNetBalance = provider_payment_net_balance_context(
                (string) $providerId,
                (string) $provider->user_id,
                $bookingSettlementNet,
                (float) ($provider->owner->account->account_receivable ?? 0),
                (float) ($provider->owner->account->account_payable ?? 0),
            );

            $commissionBreakdown = provider_payment_commission_breakdown(
                (float) $totalCompanyCommission,
                $bookingSettlementAggregate,
                $ledgerManualTotals
            );

            return view('providermanagement::admin.provider.detail.payment', compact(
                'provider',
                'webPage',
                'totalRevenue',
                'totalCompanyCommission',
                'providerNetEarning',
                'scaledLossProviderShareTotal',
                'scaledLossCompanyShareTotal',
                'bookingSettlementNet',
                'bookingSettlementNetBeforeLedger',
                'ledgerManualTotals',
                'providerPaymentLedgerContext',
                'customerRefundDueTotal',
                'bookingEarningReportPaginated',
                'bookingEarningReportTotals',
                'specialBookingEarningReportPaginated',
                'specialBookingEarningReportTotals',
                'providerLedger',
                'providerPaymentEvents',
                'advancePaymentMethodGroups',
                'providerReceivedFromCompanyTotal',
                'providerReceivedFromCustomerTotal',
                'providerReceivedTotalAllSources',
                'paymentSub',
                'disputedBookingsPaginated',
                'disputedBookingsTotals',
                'providerCompensatedToCustomersTotal',
                'companyCompensatedToProviderTotal',
                'paymentNetBalance',
                'commissionBreakdown'
            ));
        } elseif ($request->web_page == 'work_showcase') {
            $provider = $this->provider->with('owner')->find($id);
            $status = $request->get('status', 'all');
            if (! in_array($status, ['all', 'approved', 'pending', 'denied'], true)) {
                $status = 'all';
            }

            $rawCounts = ProviderShowcaseItem::query()
                ->where('provider_id', $id)
                ->select('is_approved', DB::raw('count(*) as total'))
                ->groupBy('is_approved')
                ->pluck('total', 'is_approved');

            $counts = [
                'all' => (int) $rawCounts->sum(),
                'approved' => (int) ($rawCounts[ProviderShowcaseItem::STATUS_APPROVED] ?? 0),
                'pending' => (int) ($rawCounts[ProviderShowcaseItem::STATUS_PENDING] ?? 0),
                'denied' => (int) ($rawCounts[ProviderShowcaseItem::STATUS_DENIED] ?? 0),
            ];

            $queryParam = ['web_page' => $webPage, 'status' => $status];
            $items = ProviderShowcaseItem::query()
                ->where('provider_id', $id)
                ->with('storage')
                ->when($status === 'approved', fn ($query) => $query->where('is_approved', ProviderShowcaseItem::STATUS_APPROVED))
                ->when($status === 'pending', fn ($query) => $query->where('is_approved', ProviderShowcaseItem::STATUS_PENDING))
                ->when($status === 'denied', fn ($query) => $query->where('is_approved', ProviderShowcaseItem::STATUS_DENIED))
                ->orderByDesc('sort_order')
                ->orderByDesc('created_at')
                ->paginate(pagination_limit())
                ->appends($queryParam);

            return view('providermanagement::admin.provider.detail.work-showcase', compact(
                'webPage',
                'provider',
                'items',
                'status',
                'counts'
            ));
        }
        return back();
    }

    /**
     * Record or update onboarding questionnaire answers for a provider.
     */
    public function updateQuestionnaire(string $id, Request $request): RedirectResponse
    {
        $this->authorize('provider_update');

        $provider = $this->provider->find($id);
        if (! $provider) {
            Toastr::error(translate('Provider_or_account_not_found'));

            return redirect()->route('admin.provider.list');
        }

        app(ProviderQuestionnaireService::class)->save(
            $provider,
            $request->input('answers', []),
            auth()->id() ? (string) auth()->id() : null
        );

        Toastr::success(translate('Questionnaire_saved_successfully'));

        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'questionnaire']);
    }

    public function updateExpertise(string $id, Request $request): RedirectResponse
    {
        $this->authorize('provider_update');

        $provider = $this->provider->find($id);
        if (! $provider) {
            Toastr::error(translate('Provider_or_account_not_found'));

            return redirect()->route('admin.provider.list');
        }

        app(ProviderExpertiseService::class)->save((string) $provider->id, $request->input('expertise', []));

        Toastr::success(translate('Expertise_saved_successfully'));

        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'expertise']);
    }

    /**
     * Record a manual payment from company to provider (Add Payment to Provider).
     * Reduces provider's account_receivable, creates ledger OUT and transactions.
     */
    public function addPaymentToProvider(string $id, Request $request): RedirectResponse
    {
        $this->authorize('provider_update');

        $provider = $this->provider->with('owner.account')->find($id);
        if (!$provider || !$provider->owner?->account) {
            Toastr::error(translate('Provider_or_account_not_found'));
            return back();
        }

        $maxPayoutAmount = 999999999.99;

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . $maxPayoutAmount],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'reference_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $paid = (float) $validated['amount'];

        $settlementResolver = app(ProviderBookingSettlementNetResolver::class);
        $bookingSettlementNetBefore = $settlementResolver->resolveForProviderId((string) $provider->id)['booking_settlement_net'];

        try {
            recordPaymentToProvider(
                (string) $provider->owner->id,
                $paid,
                $validated['transaction_id'] ?? null,
                $validated['reference_note'] ?? null,
                $provider->id,
                true
            );
        } catch (\InvalidArgumentException $e) {
            Toastr::error($e->getMessage());
            return back();
        }

        $ledgerWa = app(LedgerPaymentWhatsAppService::class);
        $waVars = $ledgerWa->varsPaymentSentToProvider($provider, $paid, $bookingSettlementNetBefore);
        $ledgerWa->notifications()->sendConfiguredLedgerMetaToProvider(
            $provider,
            'ledger_payment_sent_to_provider',
            $waVars,
            auth()->id() ? (string) auth()->id() : null
        );

        Toastr::success(translate('Payment_recorded_successfully'));
        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'payment']);
    }

    /**
     * Collect amount from provider (provider owes company). Records ledger IN and updates accounts.
     */
    /**
     * Entries behind the "How the net balance is calculated" figures on the payment tab (View modal).
     * Totals are rebuilt from the same sources as {@see provider_payment_commission_breakdown()}.
     */
    public function paymentBalanceEntries(string $id, Request $request): JsonResponse
    {
        $this->authorize('provider_view');

        $type = (string) $request->query('type', '');
        if (!in_array($type, ['direct', 'held', 'paid_by_provider', 'paid_to_provider'], true)) {
            return response()->json(['ok' => false, 'error' => 'invalid_type'], 422);
        }

        $provider = $this->provider->find($id);
        if (!$provider) {
            return response()->json(['ok' => false, 'error' => 'not_found'], 404);
        }
        $providerId = (string) $provider->id;

        if ($type === 'direct' || $type === 'held') {
            $entries = [];
            aggregate_provider_booking_settlement_net_for_provider_id($providerId, $entries);

            $rows = collect($entries)
                ->filter(fn (array $e) => $type === 'direct' ? $e['from_customer'] > 0.009 : $e['pay_to_provider'] > 0.009)
                ->sortByDesc('date')
                ->values();
            $amountKey = $type === 'direct' ? 'from_customer' : 'pay_to_provider';

            return response()->json([
                'ok' => true,
                'kind' => 'bookings',
                'type' => $type,
                'total' => with_currency_symbol((float) $rows->sum($amountKey)),
                'rows' => $rows->map(fn (array $e) => [
                    'date' => $e['date'] ? Carbon::parse($e['date'])->format('d M Y') : '—',
                    'readable_id' => $e['readable_id'],
                    'booking_url' => route('admin.booking.details', [$e['booking_id']]),
                    'is_repeat' => $e['is_repeat'],
                    'commission' => with_currency_symbol($e['commission']),
                    'received' => with_currency_symbol($e['company_received']),
                    'amount' => with_currency_symbol($e[$amountKey]),
                ])->all(),
            ]);
        }

        $query = LedgerTransaction::query()
            ->with(['booking:id,readable_id', 'creator'])
            ->where('provider_id', $providerId);

        if ($type === 'paid_by_provider') {
            $query->where('type', LedgerTransaction::TYPE_IN)
                ->where(function ($c) {
                    $c->where('payment_method', 'collect_from_provider')->orWhereNull('booking_id');
                });
        } else {
            $query->where('type', LedgerTransaction::TYPE_OUT)
                ->where('reason', LedgerTransaction::REASON_PROVIDER_PAYOUT);
        }

        $ledgerRows = $query->orderByDesc('created_at')->get();

        return response()->json([
            'ok' => true,
            'kind' => 'ledger',
            'type' => $type,
            'total' => with_currency_symbol((float) $ledgerRows->sum('amount')),
            'rows' => $ledgerRows->map(fn (LedgerTransaction $e) => [
                'date' => $e->created_at ? $e->created_at->format('d M Y') : '—',
                'date_full' => $e->created_at ? $e->created_at->format('d M Y, h:i A') : '',
                'method' => $e->formatPaymentMethodForDisplay(),
                'transaction_id' => (string) ($e->transaction_id ?? '') !== '' ? (string) $e->transaction_id : '—',
                'reference' => trim((string) ($e->reference_note ?? '')) !== '' ? trim((string) $e->reference_note) : '—',
                'entry_by' => $e->resolvedEntryByLabel(),
                'amount' => with_currency_symbol((float) $e->amount),
            ])->all(),
        ]);
    }

    public function collectAmountFromProvider(string $id, Request $request): RedirectResponse
    {
        $this->authorize('provider_update');

        $provider = $this->provider->with('owner.account')->find($id);
        if (!$provider || !$provider->owner?->account) {
            Toastr::error(translate('Provider_or_account_not_found'));
            return back();
        }

        $allowedInflow = AdminCompanyInflowPaymentService::allowedAdvanceMethodKeys();
        if ($allowedInflow === []) {
            Toastr::error(translate('No_active_payment_methods_for_advance'));
            return back();
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'advance_payment_method' => ['required', 'string', Rule::in($allowedInflow)],
            'advance_transaction_id' => ['nullable', 'string', 'max:191'],
            'advance_method_fields' => ['nullable', 'array'],
            'advance_method_fields.*' => ['nullable', 'string', 'max:2000'],
            'company_inflow_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $choice = (string) $validated['advance_payment_method'];
        AdminCompanyInflowPaymentService::validateAdvanceFollowUp($request, $choice);
        $payload = AdminCompanyInflowPaymentService::resolveLedgerPayloadForCompanyInflow($request, $choice);

        $settlementResolver = app(ProviderBookingSettlementNetResolver::class);
        $bookingSettlementNetBefore = $settlementResolver->resolveForProviderId((string) $id)['booking_settlement_net'];
        $collected = (float) $validated['amount'];

        collectCashTransaction(
            $id,
            $collected,
            $payload['ledger_transaction_id'],
            $payload['ledger_reference_note'],
            $payload['ledger_payment_method'],
        );

        $ledgerWa = app(LedgerPaymentWhatsAppService::class);
        $waVars = $ledgerWa->varsPaymentReceivedFromProvider($provider, $collected, $bookingSettlementNetBefore);
        $ledgerWa->notifications()->sendConfiguredLedgerMetaToProvider(
            $provider,
            'ledger_payment_received_from_provider',
            $waVars,
            auth()->id() ? (string) auth()->id() : null
        );

        Toastr::success(translate('Amount_collected_successfully'));
        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'payment']);
    }

    /**
     * Undo one manual payout to the provider or one collection from the provider.
     */
    public function revertProviderSettlementPayment(string $id, Request $request): RedirectResponse
    {
        $this->authorize('provider_update');

        $validated = $request->validate([
            'ledger_id' => ['required', 'uuid'],
        ]);

        $provider = $this->provider->find($id);
        if (! $provider) {
            Toastr::error(translate('Provider_or_account_not_found'));

            return back();
        }

        try {
            revertProviderSettlementLedger((string) $provider->id, (string) $validated['ledger_id']);
        } catch (\RuntimeException $e) {
            $message = match ($e->getMessage()) {
                'provider_settlement_already_reverted' => translate('Revert_provider_settlement_already_reverted'),
                'provider_settlement_transactions_missing' => translate('Revert_provider_settlement_transactions_missing'),
                'provider_settlement_withdrawn_short' => translate('Revert_provider_settlement_withdrawn_short'),
                'provider_settlement_received_short' => translate('Revert_provider_settlement_received_short'),
                default => translate('Revert_provider_settlement_not_revertible'),
            };
            Toastr::error($message);

            return back();
        }

        Toastr::success(translate('Revert_provider_settlement_success'));

        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'payment', 'payment_sub' => 'ledger']);
    }

    /**
     * JSON preview for provider payment reminder WhatsApp (Meta template).
     */
    public function whatsappProviderPaymentReminderPreview(string $id, Request $request): JsonResponse
    {
        $this->authorize('provider_update');

        $provider = $this->provider->with('owner')->find($id);
        if (!$provider || !$provider->owner) {
            return response()->json(['ok' => false, 'error' => 'not_found'], 404);
        }

        $net = app(ProviderBookingSettlementNetResolver::class)->resolveForProviderId((string) $id)['booking_settlement_net'];
        $ledgerWa = app(LedgerPaymentWhatsAppService::class);
        $vars = $ledgerWa->varsProviderPaymentReminder($provider, $net);
        $preview = $ledgerWa->notifications()->previewMetaTemplateForLedgerMessage('ledger_provider_payment_reminder', $vars);
        $errorMessage = null;
        if (!$preview['ok']) {
            $errorMessage = match ($preview['error']) {
                'no_template' => translate('WhatsApp_payment_reminder_no_template'),
                'template_inactive' => translate('whatsapp_template_not_found_or_inactive'),
                default => translate('WhatsApp_payment_reminder_failed'),
            };
        }

        $waTo = $ledgerWa->notifications()->providerLedgerRecipientPhoneDetail($provider);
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

    public function whatsappProviderPaymentReminderSend(string $id, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('provider_update');

        $json = $request->expectsJson();

        $provider = $this->provider->with('owner.account')->find($id);
        if (!$provider || !$provider->owner) {
            if ($json) {
                return response()->json([
                    'ok' => false,
                    'message' => translate('Provider_or_account_not_found'),
                ], 404);
            }
            Toastr::error(translate('Provider_or_account_not_found'));
            return back();
        }

        $ledgerWa = app(LedgerPaymentWhatsAppService::class);
        $result = $ledgerWa->trySendProviderPaymentReminder(
            $provider,
            auth()->id() ? (string) auth()->id() : null
        );

        if (($result['nothing_due'] ?? false) === true) {
            if ($json) {
                return response()->json([
                    'ok' => false,
                    'message' => $result['message'],
                ]);
            }
            Toastr::warning($result['message']);
            return redirect()->route('admin.provider.details', [$id, 'web_page' => 'payment']);
        }

        if ($json) {
            return response()->json([
                'ok' => $result['ok'],
                'message' => $result['message'],
                'meta_detail' => $result['meta_detail'],
                'chat_url' => $result['chat_url'],
                'show_chat_link' => $result['show_chat_link'],
                'attempted_recipient' => $result['attempted_recipient'],
                'attempted_raw' => $result['attempted_raw'],
                'attempted_normalized_digits' => $result['attempted_normalized_digits'],
            ]);
        }

        if ($result['ok']) {
            Toastr::success($result['message']);
        } else {
            Toastr::warning($result['message']);
        }

        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'payment']);
    }

    /**
     * Show the form for editing the specified resource.
     * @param $id
     * @param Request $request
     * @return RedirectResponse
     * @throws AuthorizationException
     */
    public function updateAccountInfo($id, Request $request): RedirectResponse
    {
        $this->authorize('provider_update');

        $validated = $request->validate([
            'bank_detail_id' => 'nullable|uuid|exists:bank_details,id',
            'bank_name' => 'nullable|string|max:191',
            'acc_no' => 'required|string|max:191',
            'acc_holder_name' => 'required|string|max:191',
            'routing_number' => 'required|string|max:191',
        ]);

        $providerId = $id;
        $payload = [
            'bank_name' => $validated['bank_name'],
            'acc_no' => $validated['acc_no'],
            'acc_holder_name' => $validated['acc_holder_name'],
            'routing_number' => $validated['routing_number'],
        ];

        if (!empty($validated['bank_detail_id'])) {
            $this->bank_detail
                ->where('provider_id', $providerId)
                ->where('id', $validated['bank_detail_id'])
                ->update($payload);
        } else {
            $this->bank_detail::create(array_merge($payload, ['provider_id' => $providerId]));
        }

        Toastr::success(translate(DEFAULT_UPDATE_200['message']));
        return back();
    }


    /**
     * Show the form for editing the specified resource.
     * @param $id
     * @param Request $request
     * @return JsonResponse
     * @throws AuthorizationException
     */
    public function deleteAccountInfo($id, Request $request): JsonResponse
    {
        $this->authorize('provider_delete');

        $provider = $this->provider->with(['bank_detail'])->find($id);

        if (!$provider->bank_detail) {
            return response()->json(response_formatter(DEFAULT_404), 200);
        }
        $provider->bank_detail->delete();
        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }


    /**
     * Show the form for editing the specified resource.
     * @param string $id
     * @return JsonResponse
     */
    public function updateSubscription($id): JsonResponse
    {
        $subscribedService = $this->subscribedService->find($id);
        $this->subscribedService->where('id', $id)->update(['is_subscribed' => !$subscribedService->is_subscribed]);

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }


    /**
     * Show the form for editing the specified resource.
     * @param string $id
     * @return Application|Factory|View
     */
    public function edit(string $id): View|Factory|Application
    {
        $this->authorize('provider_update');

        $zones = $this->zone->ofStatus(1)->get();
        $zoneTree = $this->zoneTreeForProviderForm();
        $provider = $this->provider->with(['owner', 'zone', 'zones', 'areas', 'storage'])->find($id);
        $commission = (int)((business_config('provider_commision', 'provider_config'))->live_values ?? null);
        $subscription = (int)((business_config('provider_subscription', 'provider_config'))->live_values ?? null);
        $duration = (int)((business_config('free_trial_period', 'subscription_Setting'))->live_values ?? null);
        $freeTrialStatus = (int)((business_config('free_trial_period', 'subscription_Setting'))->is_active ?? 0);
        $subscriptionPackages = $this->subscriptionPackage->OfStatus(1)->with('subscriptionPackageFeature', 'subscriptionPackageLimit')->get();
        $formattedPackages = $subscriptionPackages->map(function ($subscriptionPackage) {
            return formatSubscriptionPackage($subscriptionPackage, PACKAGE_FEATURES);
        });
        $packageSubscription = $this->packageSubscriber->where('provider_id', $id)->first();
        $providerFormDraft = $this->getProviderFormDraftManifest('edit_' . $id);
        $existingAdditionalDocuments = DB::table('providers_additional_documents')
            ->where('provider_id', $id)
            ->orderBy('created_at')
            ->get();
        $existingAdditionalDocumentFiles = collect();
        if ($existingAdditionalDocuments->isNotEmpty()) {
            $existingAdditionalDocumentFiles = DB::table('providers_additional_document_files')
                ->whereIn('document_id', $existingAdditionalDocuments->pluck('id'))
                ->orderBy('created_at')
                ->get()
                ->groupBy('document_id');
        }
        $customerLeadAreas = CustomerLeadArea::activeOrdered();
        $providerOtherPhones = app(ProviderOtherPhoneService::class)->displayForProvider((string) $id);

        return view('providermanagement::admin.provider.edit', compact(
            'provider',
            'zones',
            'zoneTree',
            'commission',
            'subscription',
            'formattedPackages',
            'duration',
            'freeTrialStatus',
            'packageSubscription',
            'providerFormDraft',
            'existingAdditionalDocuments',
            'existingAdditionalDocumentFiles',
            'customerLeadAreas',
            'providerOtherPhones'
        ));
    }

    public function storeOtherPhone(string $id, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('provider_update');
        $request->validate([
            'phone' => 'required|string|max:32',
        ]);

        if (! $this->provider->where('id', $id)->exists()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => translate('Provider_or_account_not_found')], 404);
            }
            Toastr::error(translate('Provider_or_account_not_found'));

            return redirect()->route('admin.provider.list');
        }

        try {
            app(ProviderOtherPhoneService::class)->add($id, (string) $request->input('phone'));
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            Toastr::error($e->getMessage());

            return back()->withInput();
        }

        $message = translate('Other_phone_added_to_provider') ?: 'Other phone added.';
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message]);
        }

        Toastr::success($message);

        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'overview']);
    }

    public function destroyOtherPhone(string $id, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('provider_update');
        $request->validate([
            'phone' => 'required|string|max:32',
        ]);

        try {
            app(ProviderOtherPhoneService::class)->remove($id, (string) $request->input('phone'));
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

        return redirect()->route('admin.provider.details', [$id, 'web_page' => 'overview']);
    }

    /**
     * Update the specified resource in storage.
     * @param Request $request
     * @param string $id
     * @return RedirectResponse
     * @throws ValidationException
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $this->authorize('provider_update');

        $formKey = 'edit_' . $id;
        $this->attachProviderFormDraftToRequest($request, $formKey);

        $preserveDraft = function () use ($request, $formKey) {
            $this->persistProviderFormDraftAfterFailedValidation($request, $formKey);
        };

        $check = $this->validateUploadedFile($request, ['logo', 'contact_person_photo'], 'image', $preserveDraft);
        if ($check !== true) {
            return $check;
        }

        $provider = $this->provider->with(['owner', 'zones'])->find($id);

        if (! $request->filled('contact_person_email')) {
            $request->merge(['contact_person_email' => null]);
        }

        if (! $request->filled('company_email')) {
            $request->merge(['company_email' => null]);
        }

        $this->mergeLegacyZoneIdIntoZoneIds($request);

        $allowedImageMimes = implode(',', array_column(IMAGEEXTENSION, 'key'));

        try {
            Validator::make($request->all(), [
            'provider_type' => 'required|in:company,individual',

            'contact_person_name' => 'required|string|max:191',
            'contact_person_phone' => [
                'required',
                'regex:/^([0-9\s\-\+\(\)]*)$/',
                'min:8',
                User::uniquePhoneAmongUserTypesRule((string) $provider->user_id, PROVIDER_USER_TYPES),
            ],
            'contact_person_email' => [
                'nullable',
                'email',
                'max:191',
                Rule::unique('users', 'email')->ignore($provider->user_id)->whereNull('deleted_at'),
            ],

            'company_name' => 'exclude_if:provider_type,individual|required_if:provider_type,company|string|max:191',
            'company_phone' => 'exclude_if:provider_type,individual|required_if:provider_type,company|regex:/^([0-9\s\-\+\(\)]*)$/|min:8',
            'company_address' => 'required',
            'district' => ['nullable', 'string', Rule::in(Provider::KASHMIR_DISTRICTS)],
            'company_email' => 'exclude_if:provider_type,individual|nullable|email|max:191',
            'logo' => 'image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),
            'contact_person_photo' => 'nullable|image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),

            // Contact person identity (Box 5)
            'identity_type' => 'required|in:passport,driving_license,nid',
            'identity_number' => 'required',
            'identity_images' => 'array',
            'identity_images.*' => 'image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),

            'identity_pdf_files' => 'nullable|array',
            'identity_pdf_files.*' => 'file|mimes:pdf|max:' . uploadMaxFileSizeInKB('file'),

            // Company identity docs & identity (Box 3)
            'company_identity_type' => 'exclude_if:provider_type,individual|required_if:provider_type,company|in:trade_license,company_id',
            'company_identity_number' => 'exclude_if:provider_type,individual|required_if:provider_type,company|string|max:191',
            'company_identity_images' => 'exclude_if:provider_type,individual|array',
            'company_identity_images.*' => 'image|max:'. uploadMaxFileSizeInKB('image') .'|mimes:' . implode(',', array_column(IMAGEEXTENSION, 'key')),
            'company_identity_pdf_files' => 'exclude_if:provider_type,individual|nullable|array',
            'company_identity_pdf_files.*' => 'file|mimes:pdf|max:' . uploadMaxFileSizeInKB('file'),

            'additional_documents' => 'nullable|array',
            'additional_documents.*.name' => 'nullable|string|max:191',
            'additional_documents.*.description' => 'nullable|string',
            'additional_documents.*.files' => 'nullable|array',
            'additional_documents.*.files.*' => 'file|max:' . uploadMaxFileSizeInKB('file') . '|mimes:' . $allowedImageMimes . ',pdf',
            'latitude' => 'required',
            'longitude' => 'required',

            'zone_ids' => 'required|array|min:1',
            'zone_ids.*' => 'uuid',
            'zone_excluded_ids' => 'nullable|array',
            'zone_excluded_ids.*' => 'uuid',
            'area_id' => 'nullable|string|max:255',
        ], [
            'contact_person_phone.unique' => translate('The contact person phone has already been taken.'),
        ])->validate();
        } catch (ValidationException $e) {
            $this->persistProviderFormDraftAfterFailedValidation($request, $formKey);
            throw $e;
        }

        if ($request->provider_type === 'company') {
            $alignedCompanyPhone = ProviderPhoneUpdateNormalizer::alignCompanyPhoneWithContactIfPreviouslyPaired(
                (string) $request->provider_type,
                $provider->company_phone,
                $provider->contact_person_phone,
                trim((string) $request->input('company_phone', '')),
                trim((string) $request->input('contact_person_phone', ''))
            );
            $request->merge(['company_phone' => $alignedCompanyPhone]);
        }

        $leafZoneIds = $this->normalizedProviderLeafZoneIdsFromRequest($request);
        if ($leafZoneIds === []) {
            Toastr::error(translate('Select_Zone'));

            return $this->backWithInputAndDraft($request, $formKey);
        }

        $previousLeafIds = collect($provider->coveredLeafZoneIds())->sort()->values()->all();
        $newLeafIds = collect($leafZoneIds)->sort()->values()->all();
        if ($previousLeafIds !== $newLeafIds) {
            app(ProviderProfileChangeRequestService::class)->unsubscribeSubCategoriesLostOnZoneRemoval(
                (string) $provider->id,
                $previousLeafIds,
                $newLeafIds
            );
        }

        // Contact identity is required (Box 5) unless provider already has saved identity docs.
        $hasContactImages = $this->requestHasValidUploadedFile($request, 'identity_images');
        $ownerHasExistingIdentity = $provider->owner && is_array($provider->owner->identification_image) && count($provider->owner->identification_image) > 0;
        if (!$hasContactImages && !$ownerHasExistingIdentity) {
            Toastr::error(translate('Please upload at least one contact identity image'));

            return $this->backWithInputAndDraft($request, $formKey);
        }

        // Company identity is required only for provider_type=company.
        if ($request->provider_type === 'company') {
            $hasCompanyImages = $this->requestHasValidUploadedFile($request, 'company_identity_images');
            $providerHasExistingCompanyIdentity = is_array($provider->company_identity_images) && count($provider->company_identity_images) > 0;

            if (!$hasCompanyImages && !$providerHasExistingCompanyIdentity) {
                Toastr::error(translate('Please upload at least one company identity image'));

                return $this->backWithInputAndDraft($request, $formKey);
            }
        }

        if ($request->plan_type == 'subscription_based'){
            $package = $this->subscriptionPackage->where('id',$request->selected_package_id)->ofStatus(1)->first();
            $vatPercentage      = (int)((business_config('subscription_vat', 'subscription_Setting'))->live_values ?? 0);
            if (!$package){
                Toastr::error(translate('Please Select valid plan'));

                return $this->backWithInputAndDraft($request, $formKey);
            }

            $packageId          = $package?->id;
            $price              = $package?->price;
            $name               = $package?->name;
        }

        $identityImages = [];
        if (! is_null($request->identity_images)) {
            foreach ($request->identity_images as $image) {
                if (! $image) {
                    continue;
                }
                $imageName = file_uploader('provider/identity/', APPLICATION_IMAGE_FORMAT, $image);
                $identityImages[] = ['image'=>$imageName, 'storage'=> getDisk()];
            }
        }

        if (! is_null($request->identity_pdf_files)) {
            foreach ($request->identity_pdf_files as $pdf) {
                if (! $pdf) {
                    continue;
                }
                $pdfName = file_uploader('provider/identity/', 'pdf', $pdf);
                $identityImages[] = ['image'=>$pdfName, 'storage'=> getDisk()];
            }
        }

        $companyIdentityImages = [];
        if (! is_null($request->company_identity_images)) {
            foreach ($request->company_identity_images as $image) {
                if (! $image) {
                    continue;
                }
                $imageName = file_uploader('provider/company-identity/', APPLICATION_IMAGE_FORMAT, $image);
                $companyIdentityImages[] = ['image' => $imageName, 'storage' => getDisk()];
            }
        }

        if (! is_null($request->company_identity_pdf_files)) {
            foreach ($request->company_identity_pdf_files as $pdf) {
                if (! $pdf) {
                    continue;
                }
                $pdfName = file_uploader('provider/company-identity/', 'pdf', $pdf);
                $companyIdentityImages[] = ['image' => $pdfName, 'storage' => getDisk()];
            }
        }

        $provider->provider_type = $request->provider_type;
        if ($request->provider_type === 'company') {
            $provider->company_name = $request->company_name;
            $provider->company_phone = $request->company_phone;
            $provider->company_email = $request->company_email;
        } else {
            $provider->company_name = $request->contact_person_name;
            $provider->company_phone = $request->contact_person_phone;
            $provider->company_email = $request->contact_person_email;
        }

        if ($request->has('logo')) {
            $provider->logo = file_uploader('provider/logo/', APPLICATION_IMAGE_FORMAT, $request->file('logo'));
        }
        $provider->company_address = $request->company_address;
        if (\Illuminate\Support\Facades\Schema::hasColumn('providers', 'district')) {
            $provider->district = $request->filled('district') ? $request->district : null;
        }

        if ($request->provider_type === 'company') {
            $provider->company_identity_type = $request->company_identity_type;
            $provider->company_identity_number = $request->company_identity_number;
            if (count($companyIdentityImages) > 0) {
                $provider->company_identity_images = $companyIdentityImages;
            }
        } else {
            $provider->company_identity_type = null;
            $provider->company_identity_number = null;
            $provider->company_identity_images = [];
        }
        $provider->contact_person_name = $request->contact_person_name;
        $provider->contact_person_phone = $request->contact_person_phone;
        $provider->contact_person_email = $request->contact_person_email;
        if ($request->has('contact_person_photo')) {
            $provider->contact_person_photo = file_uploader('provider/contact_person_photo/', APPLICATION_IMAGE_FORMAT, $request->file('contact_person_photo'));
        }
        $provider->zone_id = $leafZoneIds[0];
        $provider->coordinates = ['latitude' => $request['latitude'], 'longitude' => $request['longitude']];

        $owner = $provider->owner()->first();
        // Account (owner) information is derived from contact person by default.
        $owner->email = $request->contact_person_email;
        $owner->phone = $request->contact_person_phone;
        $owner->identification_number = $request->identity_number;
        $owner->identification_type = $request->identity_type;
        if (count($identityImages) > 0) {
            $owner->identification_image = $identityImages;
        }
        $owner->user_type = 'provider-admin';

        if ($provider->is_approved == '2' || $provider->is_approved == '0') {
            $provider->is_approved = 1;
            $provider->is_active = 1;
            $provider->approved_by = auth()->id();
            $provider->approved_at = now();
            $provider->denied_by = null;
            $provider->denial_reason = null;
            $owner->is_active = 1;

            $emailStatus = business_config('email_config_status', 'email_config')->live_values;

            if ($emailStatus){
                try {
                    Mail::to($provider?->owner?->email)->send(new RegistrationApprovedMail($provider));
                } catch (\Exception $exception) {
                    info($exception);
                }
            }

        }

        DB::transaction(function () use ($provider, $owner, $leafZoneIds, $request) {
            $owner->save();
            $owner->zones()->sync($leafZoneIds);
            $provider->save();
            $provider->zones()->sync(
                collect($leafZoneIds)->mapWithKeys(fn (string $zid) => [$zid => []])->all()
            );
            $provider->syncServiceAreasFromInput($request->input('area_id', $request->input('area_ids')));
        });

        // Upload additional documents (optional) - replace existing on edit.
        if ($request->has('additional_documents')) {
            $additionalDocuments = $request->input('additional_documents', []);
            $existingDocsBeforeReplace = DB::table('providers_additional_documents')
                ->where('provider_id', $id)
                ->get(['id']);
            $existingDocFileMap = [];
            if ($existingDocsBeforeReplace->isNotEmpty()) {
                $existingDocFiles = DB::table('providers_additional_document_files')
                    ->whereIn('document_id', $existingDocsBeforeReplace->pluck('id'))
                    ->get(['document_id', 'file_path', 'storage']);
                foreach ($existingDocFiles as $existingFile) {
                    $existingDocFileMap[$existingFile->document_id][] = [
                        'file_path' => $existingFile->file_path,
                        'storage' => $existingFile->storage,
                    ];
                }
            }

            if (is_array($additionalDocuments) && count($additionalDocuments) > 0) {
                foreach ($additionalDocuments as $docIndex => $doc) {
                    $docName = trim($doc['name'] ?? '');
                    $docDescription = $doc['description'] ?? null;
                    $existingDocumentId = (string) ($doc['existing_document_id'] ?? '');
                    $files = $request->file('additional_documents.' . $docIndex . '.files', []);
                    if (! is_array($files)) {
                        $files = $files ? [$files] : [];
                    }

                    if (!$docName && empty($files)) {
                        continue;
                    }

                    $hasExistingFiles = $existingDocumentId !== '' && !empty($existingDocFileMap[$existingDocumentId] ?? []);
                    if (empty($files) && !$hasExistingFiles) {
                        Toastr::error(translate('Please upload at least one file for document'));

                        return $this->backWithInputAndDraft($request, $formKey);
                    }
                }
            }

            DB::table('providers_additional_documents')->where('provider_id', $id)->delete();

            if (is_array($additionalDocuments) && count($additionalDocuments) > 0) {
                foreach ($additionalDocuments as $docIndex => $doc) {
                    $docName = trim($doc['name'] ?? '');
                    $docDescription = $doc['description'] ?? null;
                    $existingDocumentId = (string) ($doc['existing_document_id'] ?? '');
                    $files = $request->file('additional_documents.' . $docIndex . '.files', []);
                    if (! is_array($files)) {
                        $files = $files ? [$files] : [];
                    }
                    $hasExistingFiles = $existingDocumentId !== '' && !empty($existingDocFileMap[$existingDocumentId] ?? []);

                    if (!$docName && empty($files) && !$hasExistingFiles) {
                        continue;
                    }

                    $documentId = (string) \Illuminate\Support\Str::uuid();
                    DB::table('providers_additional_documents')->insert([
                        'id' => $documentId,
                        'provider_id' => $provider->id,
                        'document_name' => $docName,
                        'document_description' => $docDescription,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if ($hasExistingFiles) {
                        foreach (($existingDocFileMap[$existingDocumentId] ?? []) as $existingFileRow) {
                            $existingFilePath = (string) ($existingFileRow['file_path'] ?? '');
                            if ($existingFilePath !== '' && !str_contains($existingFilePath, '/')) {
                                // Preserve original physical location when historical rows stored filename only.
                                $existingFilePath = 'provider/additional-documents/' . $existingDocumentId . '/' . $existingFilePath;
                            }
                            DB::table('providers_additional_document_files')->insert([
                                'id' => (string) \Illuminate\Support\Str::uuid(),
                                'document_id' => $documentId,
                                'file_path' => $existingFilePath,
                                'storage' => $existingFileRow['storage'] ?? 'public',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }

                    foreach ($files as $file) {
                        if (!$file) continue;
                        $extension = $file->getClientOriginalExtension() ?: 'bin';
                        $filePath = file_uploader(
                            'provider/additional-documents/' . $documentId,
                            $extension,
                            $file
                        );

                        DB::table('providers_additional_document_files')->insert([
                            'id' => (string) \Illuminate\Support\Str::uuid(),
                            'document_id' => $documentId,
                            'file_path' => $filePath,
                            'storage' => getDisk(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }

        if ($request->plan_type == 'subscription_based') {
            $provider_id = optional($provider)->id;
            $result = true;

            $packageSubscription = $this->packageSubscriber->where('provider_id', $id)->first();

            if ($packageSubscription === null || $packageSubscription->subscription_package_id != $packageId) {

                if ($request->plan_price == 'received_money') {

                    $payment = $this->paymentRequest;
                    $payment->payment_amount = $price;
                    $payment->success_hook = 'subscription_success';
                    $payment->failure_hook = 'subscription_fail';
                    $payment->payer_id = $provider->user_id;
                    $payment->payment_method = 'manually';
                    $payment->additional_data = json_encode($request->all());
                    $payment->attribute = 'provider-reg';
                    $payment->attribute_id = $provider_id;
                    $payment->payment_platform = 'web';
                    $payment->is_paid = 1;
                    $payment->save();
                    $request['payment_id'] = $payment->id;

                    $result = $packageSubscription === null
                        ? $this->handlePurchasePackageSubscription($packageId, $provider_id, $request->all(), $price, $name)
                        : $this->handleShiftPackageSubscription($packageId, $provider_id, $request->all(), $price, $name);
                } elseif ($request->plan_price == 'free_trial') {
                    $result = $this->handleFreeTrialPackageSubscription($packageId, $provider_id, $price, $name);
                } else {
                    Toastr::error(translate('Invalid plan price'));

                    return $this->backWithInputAndDraft($request, $formKey);
                }
            }

            if (!$result) {
                Toastr::error(translate('Something went wrong'));

                return $this->backWithInputAndDraft($request, $formKey);
            }
        }

        if ($request->plan_type == 'commission_based'){
            $this->packageSubscriber->where('provider_id', $id)->delete();
        }


        Toastr::success(translate(DEFAULT_UPDATE_200['message']));
        $this->clearProviderFormDraft($formKey);

        return redirect()->route('admin.provider.edit', [$id])->with('provider_updated', [
            'id' => $provider->id,
            'name' => (string) ($provider->company_name ?: $provider->contact_person_name),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */
    public function destroy(Request $request, $id): RedirectResponse
    {
        $this->authorize('provider_delete');

        if (env('APP_ENV') === 'demo') {
            Toastr::info('This function is disabled for demo mode', '', ['closeButton' => true, 'progressBar' => true]);

            return back();
        }

        $provider = $this->provider->with(['owner', 'servicemen'])->find($id);

        if (! $provider) {
            Toastr::error(translate('Provider_or_account_not_found'));

            return redirect()->route('admin.provider.list');
        }

        try {
            DB::transaction(function () use ($provider) {
                app(AdminProviderDeletionService::class)->deleteProvider($provider);
            });
        } catch (\Throwable $e) {
            report($e);
            Toastr::error(translate(DEFAULT_FAIL_200['message']));

            // Settings page crashes if the provider row is gone/trashed; never return there blindly.
            if (! $this->provider->where('id', $id)->exists()) {
                return redirect()->route('admin.provider.list');
            }

            return back();
        }

        Toastr::success(translate(DEFAULT_DELETE_200['message']));

        return redirect()->route('admin.provider.list');
    }

    /**
     * Remove the specified resource from storage.
     * @param $id
     * @return JsonResponse
     */
    public function statusUpdate($id): JsonResponse
    {
        $this->authorize('provider_manage_status');

        $provider = $this->provider->where('id', $id)->first();
        $this->provider->where('id', $id)->update(['is_active' => !$provider->is_active]);
        $owner = $this->owner->where('id', $provider->user_id)->first();
        $owner->is_active = !$provider->is_active;
        $owner->save();

        $emailStatus = business_config('email_config_status', 'email_config')->live_values;
        if ($owner?->is_active == 1) {
            if ($emailStatus){
                try {
                    Mail::to($provider?->owner?->email)->send(new AccountUnsuspendMail($provider));
                } catch (\Exception $exception) {
                    info($exception);
                }
            }
        } else {
            if ($emailStatus) {
                try {
                    Mail::to($provider?->owner?->email)->send(new AccountSuspendMail($provider));
                } catch (\Exception $exception) {
                    info($exception);
                }
            }

        }

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    /**
     * Remove the specified resource from storage.
     * @param $id
     * @return JsonResponse
     */
    public function serviceAvailability($id): JsonResponse
    {
        $this->authorize('provider_manage_status');

        $provider = $this->provider->where('id', $id)->first();
        $this->provider->where('id', $id)->update(['service_availability' => !$provider->service_availability]);
        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    /**
     * Toggle provider visibility in customer app listing APIs.
     * @param $id
     * @return JsonResponse
     */
    public function appAvailability($id): JsonResponse
    {
        $this->authorize('provider_manage_status');

        $provider = $this->provider->where('id', $id)->first();
        $this->provider->where('id', $id)->update(['app_availability' => !$provider->app_availability]);
        ZoneProviderEligibilityService::invalidateCustomerCatalog();

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    /**
     * Toggle per-provider advertisement access override.
     * 1 = force enable (bypass minimum bookings), 0 = force disable, null = follow global rules.
     */
    public function advertisementAvailability($id): JsonResponse
    {
        $this->authorize('provider_manage_status');

        $provider = $this->provider->where('id', $id)->first();
        $current = $provider?->allow_advertisement;
        $next = (int) $current === 1 ? 0 : 1;
        $this->provider->where('id', $id)->update(['allow_advertisement' => $next]);
        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    /**
     * Remove the specified resource from storage.
     * @param $id
     * @return JsonResponse
     */
    public function suspendUpdate($id): JsonResponse
    {
        $this->authorize('provider_manage_status');

        $provider = $this->provider->where('id', $id)->first();
        $wasSuspended = (int) ($provider->is_suspended ?? 0) === 1;
        $this->provider->where('id', $id)->update(['is_suspended' => !$provider->is_suspended]);
        $provider_info = $this->provider->where('id', $id)->first();

        if ($wasSuspended && (int) ($provider_info?->is_suspended ?? 0) === 0) {
            ProviderManualPerformanceEnforcement::clearActiveSuspension($provider_info);
            $provider_info->refresh();
        }

        if ($provider_info?->is_suspended == '1') {
            send_provider_suspended_notification($provider_info);

            $emailStatus = business_config('email_config_status', 'email_config')->live_values;

            if ($emailStatus){
                try {
                    Mail::to($provider?->owner?->email)->send(new AccountSuspendMail($provider));
                } catch (\Exception $exception) {
                    info($exception);
                }
            }

        } else {
            send_provider_suspension_removed_notification($provider_info);

            $emailStatus = business_config('email_config_status', 'email_config')->live_values;

            if ($emailStatus){
                try {
                    Mail::to($provider?->owner?->email)->send(new AccountUnsuspendMail($provider));
                } catch (\Exception $exception) {
                    info($exception);
                }
            }

        }

        return response()->json(response_formatter(DEFAULT_SUSPEND_UPDATE_200), 200);
    }

    /**
     * Remove the specified resource from storage.
     * @param $id
     * @param Request $request
     * @return RedirectResponse
     */
    public function commissionUpdate($id, Request $request): RedirectResponse
    {
        $this->authorize('provider_manage_status');

        $request->validate([
            'commission_status' => 'required|in:default,custom',
        ]);

        $provider = $this->provider->where('id', $id)->first();

        $hadCustom = $provider && (int) $provider->commission_status === 1;
        $wantsCustom = $request->commission_status === 'custom';
        if (($hadCustom || $wantsCustom) && ! Gate::allows('commission_custom_provider_update')) {
            abort(403);
        }

        if ($request->commission_status === 'custom') {
            $rules = [
                'commission_service_mode' => 'required|in:fixed,tiered',
                'commission_spare_mode' => 'required|in:fixed,tiered',
                'commission_service_fixed_amount' => 'nullable|numeric|min:0',
                'commission_spare_fixed_amount' => 'nullable|numeric|min:0',
                'commission_service_tiers' => 'nullable|array',
                'commission_service_tiers.*.from' => 'nullable|numeric|min:0',
                'commission_service_tiers.*.to' => 'nullable|numeric|min:0',
                'commission_service_tiers.*.amount_type' => 'nullable|in:percentage,fixed',
                'commission_service_tiers.*.amount' => 'nullable|numeric|min:0',
                'commission_spare_tiers' => 'nullable|array',
                'commission_spare_tiers.*.from' => 'nullable|numeric|min:0',
                'commission_spare_tiers.*.to' => 'nullable|numeric|min:0',
                'commission_spare_tiers.*.amount_type' => 'nullable|in:percentage,fixed',
                'commission_spare_tiers.*.amount' => 'nullable|numeric|min:0',
            ];
            Validator::make($request->all(), $rules)
                ->after(fn (\Illuminate\Validation\Validator $v) => CommissionTierPayload::validateGroups($v, $request, CommissionTierPayload::defaultValidationGroups()))
                ->validate();

            $serviceGroup = CommissionTierPayload::normalizeGroupFromRequest(
                $request,
                'commission_service_mode',
                'commission_service_fixed_amount',
                'commission_service_tiers'
            );
            $spareGroup = CommissionTierPayload::normalizeGroupFromRequest(
                $request,
                'commission_spare_mode',
                'commission_spare_fixed_amount',
                'commission_spare_tiers'
            );
            $tierSetup = [
                'service' => $serviceGroup,
                'spare_parts' => $spareGroup,
            ];
            $provider->commission_status = 1;
            $provider->commission_tier_setup = $tierSetup;
            $provider->commission_percentage = (float) derive_default_commission_percentage_from_service_group($serviceGroup);
        } else {
            $provider->commission_status = 0;
        }
        $provider->save();

        Toastr::success(translate(DEFAULT_UPDATE_200['message']));
        return back();
    }

    /**
     * @return array{tierService: array, tierSpare: array, previewCurrencySymbol: string, previewCurrencyCode: string}
     */
    protected function commissionTierFormContext(Provider $provider): array
    {
        return CommissionEntitySetup::tierFormContext(
            is_array($provider->commission_tier_setup) ? $provider->commission_tier_setup : [],
            (int) $provider->commission_status === 1
        );
    }

    public function onboardingRequest(Request $request): Factory|View|Application
    {

        $this->authorize('onboarding_request_view');

        $status = match ($request->status) {
            'denied' => 'denied',
            'accepted' => 'accepted',
            default => 'onboarding',
        };
        $search = $request['search'];
        $queryParam = ['status' => $status, 'search' => $request['search']];
        $approvalStatus = match ($status) {
            'denied' => 0,
            'accepted' => 1,
            default => 2,
        };

        $providers = $this->provider->with([
            'owner',
            'zone',
            'deniedBy',
            'approvedBy',
            'subscribed_services.category',
            'subscribed_services.sub_category',
        ])
            ->when($request->has('search'), function ($query) use ($request) {
                $keys = explode(' ', $request['search']);
                foreach ($keys as $key) {
                    $query->orWhere('company_name', 'LIKE', '%' . $key . '%')
                        ->orWhere('contact_person_name', 'LIKE', '%' . $key . '%')
                        ->orWhere('contact_person_phone', 'LIKE', '%' . $key . '%')
                        ->orWhere('contact_person_email', 'LIKE', '%' . $key . '%');
                }
            })
            ->ofApproval($approvalStatus)
            ->when($status === 'accepted', fn ($query) => $query->orderByDesc('approved_at'))
            ->latest()
            ->paginate(pagination_limit())
            ->appends($queryParam);

        $providersCount = [
            'onboarding' => $this->provider->ofApproval(2)->count(),
            'denied' => $this->provider->ofApproval(0)->count(),
            'accepted' => $this->provider->ofApproval(1)->count(),
        ];

        return View('providermanagement::admin.provider.onboarding', compact('providers', 'search', 'status', 'providersCount'));
    }

    /**
     * Show the specified resource.
     * @param int $id
     * @param Request $request
     * @return View|\Illuminate\Foundation\Application|Factory|Application
     */
    public function onboardingDetails($id, Request $request): View|\Illuminate\Foundation\Application|Factory|Application
    {
        $this->authorize('onboarding_request_view');
        $provider = $this->provider
            ->with(['owner', 'owner.account', 'zone', 'zones.parentZone', 'areas', 'storage', 'deniedBy'])
            ->withCount(['bookings'])
            ->findOrFail($id);

        $leafZoneIds = method_exists($provider, 'coveredLeafZoneIds') ? $provider->coveredLeafZoneIds() : [];
        $leafZones = collect();
        if ($leafZoneIds !== []) {
            $leafZones = $this->zone->withoutGlobalScope('translate')
                ->with('parentZone')
                ->whereIn('id', $leafZoneIds)
                ->get();
        }

        $serviceZoneLines = [];
        $groupedZones = [];
        foreach ($leafZones as $leafZone) {
            $parentName = $leafZone->parentZone?->name ?? $leafZone->name;
            $groupedZones[$parentName] = $groupedZones[$parentName] ?? [];
            $groupedZones[$parentName][] = $leafZone->name;
        }
        foreach ($groupedZones as $parentName => $childNames) {
            $childNames = array_values(array_unique($childNames));
            $serviceZoneLines[] = $parentName . ': ' . implode(', ', $childNames);
        }

        $subscribedServicesByCategory = DB::table('subscribed_services as ss')
            ->leftJoin('categories as parent_cat', 'parent_cat.id', '=', 'ss.category_id')
            ->leftJoin('categories as sub_cat', 'sub_cat.id', '=', 'ss.sub_category_id')
            ->where('ss.provider_id', $id)
            ->where('ss.is_subscribed', 1)
            ->select(
                'ss.category_id',
                DB::raw('MAX(parent_cat.name) as category_name'),
                DB::raw('MAX(sub_cat.name) as subcategory_name')
            )
            ->groupBy('ss.category_id', 'ss.sub_category_id')
            ->orderBy('category_name')
            ->orderBy('subcategory_name')
            ->get()
            ->groupBy('category_id')
            ->map(function ($rows) {
                $first = $rows->first();

                return [
                    'category_name' => $first->category_name ?: translate('Category'),
                    'subcategories' => $rows->pluck('subcategory_name')->filter()->unique()->values()->all(),
                ];
            })
            ->values();

        $pendingShowcaseItems = ProviderShowcaseItem::where('provider_id', $id)
            ->with('storage')
            ->where('is_approved', ProviderShowcaseItem::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->get();

        $additionalDocuments = DB::table('providers_additional_documents')
            ->where('provider_id', $id)
            ->orderByDesc('created_at')
            ->get();
        $additionalDocumentFiles = collect();
        if ($additionalDocuments->isNotEmpty()) {
            $additionalDocumentFiles = DB::table('providers_additional_document_files')
                ->whereIn('document_id', $additionalDocuments->pluck('id'))
                ->orderBy('id')
                ->get()
                ->groupBy('document_id');
        }

        return view('providermanagement::admin.provider.detail.onboarding-details', compact(
            'provider',
            'serviceZoneLines',
            'subscribedServicesByCategory',
            'pendingShowcaseItems',
            'additionalDocuments',
            'additionalDocumentFiles'
        ));
    }

    public function showcaseApprovalRequest(Request $request): Factory|View|Application
    {
        $this->authorize('onboarding_request_view');

        $status = match ($request->status) {
            'denied' => 'denied',
            'accepted' => 'accepted',
            default => 'pending',
        };
        $search = $request['search'];
        $queryParam = ['status' => $status, 'search' => $request['search']];
        $approvalStatus = match ($status) {
            'denied' => ProviderShowcaseItem::STATUS_DENIED,
            'accepted' => ProviderShowcaseItem::STATUS_APPROVED,
            default => ProviderShowcaseItem::STATUS_PENDING,
        };

        $query = ProviderShowcaseItem::with(['provider.owner', 'storage', 'deniedBy', 'approvedBy'])
            ->where('is_approved', $approvalStatus)
            ->when($request->has('search'), function ($q) use ($request) {
                $keys = explode(' ', $request['search']);
                $q->whereHas('provider', function ($pq) use ($keys) {
                    foreach ($keys as $key) {
                        $pq->orWhere('company_name', 'LIKE', '%' . $key . '%')
                            ->orWhere('contact_person_name', 'LIKE', '%' . $key . '%');
                    }
                });
            });

        $items = $query
            ->when($status === 'accepted', fn ($q) => $q->latest('approved_at'), fn ($q) => $q->latest())
            ->paginate(pagination_limit())
            ->appends($queryParam);

        $counts = [
            'pending' => ProviderShowcaseItem::where('is_approved', ProviderShowcaseItem::STATUS_PENDING)->count(),
            'denied' => ProviderShowcaseItem::where('is_approved', ProviderShowcaseItem::STATUS_DENIED)->count(),
            'accepted' => ProviderShowcaseItem::where('is_approved', ProviderShowcaseItem::STATUS_APPROVED)->count(),
        ];

        return view('providermanagement::admin.provider.showcase-approval', compact('items', 'search', 'status', 'counts'));
    }

    public function updateShowcaseApproval(Request $request, string $id, string $status): JsonResponse
    {
        $this->authorize('onboarding_request_manage_status');

        $item = ProviderShowcaseItem::findOrFail($id);
        if ($status === 'approve') {
            $item->is_approved = ProviderShowcaseItem::STATUS_APPROVED;
            $item->approved_by = auth()->id();
            $item->approved_at = now();
            $item->denied_by = null;
            $item->denial_reason = null;
        } elseif ($status === 'deny') {
            $validator = Validator::make($request->all(), [
                'denial_reason' => 'required|string|max:1000',
            ]);
            if ($validator->fails()) {
                return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
            }

            $item->is_approved = ProviderShowcaseItem::STATUS_DENIED;
            $item->denied_by = auth()->id();
            $item->denial_reason = trim((string) $request->input('denial_reason'));
            $item->approved_by = null;
            $item->approved_at = null;
        } else {
            return response()->json(response_formatter(DEFAULT_400), 400);
        }
        $item->save();

        $messageKey = $status === 'approve' ? 'showcase_approve' : 'showcase_deny';
        send_showcase_provider_notification($item, $messageKey);

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    public function profileChangeRequest(Request $request): Factory|View|Application
    {
        $this->authorize('onboarding_request_view');

        $status = match ($request->status) {
            'denied' => 'denied',
            'accepted' => 'accepted',
            default => 'pending',
        };
        $search = $request['search'];
        $queryParam = ['status' => $status, 'search' => $request['search']];
        $requestStatus = match ($status) {
            'denied' => ProviderChangeRequest::STATUS_DENIED,
            'accepted' => ProviderChangeRequest::STATUS_APPROVED,
            default => ProviderChangeRequest::STATUS_PENDING,
        };

        $query = ProviderChangeRequest::with(['provider.owner', 'reviewer'])
            ->where('status', $requestStatus)
            ->when($request->has('search'), function ($q) use ($request) {
                $keys = explode(' ', $request['search']);
                $q->whereHas('provider', function ($pq) use ($keys) {
                    foreach ($keys as $key) {
                        $pq->orWhere('company_name', 'LIKE', '%' . $key . '%')
                            ->orWhere('contact_person_name', 'LIKE', '%' . $key . '%');
                    }
                });
            });

        $requests = $query
            ->when($status === 'accepted', fn ($q) => $q->latest('reviewed_at'), fn ($q) => $q->latest())
            ->paginate(pagination_limit())
            ->appends($queryParam);

        $counts = [
            'pending' => ProviderChangeRequest::where('status', ProviderChangeRequest::STATUS_PENDING)->count(),
            'denied' => ProviderChangeRequest::where('status', ProviderChangeRequest::STATUS_DENIED)->count(),
            'accepted' => ProviderChangeRequest::where('status', ProviderChangeRequest::STATUS_APPROVED)->count(),
        ];

        return view('providermanagement::admin.provider.profile-change-request', compact('requests', 'search', 'status', 'counts'));
    }

    public function profileChangeDetails(string $id): Factory|View|Application
    {
        $this->authorize('onboarding_request_view');

        $changeRequest = ProviderChangeRequest::with('provider.owner', 'provider.zones.parentZone', 'reviewer')
            ->findOrFail($id);

        $reviewService = app(ProviderProfileChangeRequestService::class);
        $proposedChanges = $reviewService->buildReviewDisplayChanges($changeRequest);
        $pendingReviewCount = $reviewService->pendingReviewCount($changeRequest);

        return view('providermanagement::admin.provider.detail.profile-change-details', compact(
            'changeRequest',
            'proposedChanges',
            'pendingReviewCount'
        ));
    }

    public function updateProfileChangeApproval(Request $request, string $id, string $status): JsonResponse
    {
        $this->authorize('onboarding_request_approve_or_deny');

        $changeRequest = ProviderChangeRequest::findOrFail($id);
        if ($changeRequest->status !== ProviderChangeRequest::STATUS_PENDING) {
            return response()->json(response_formatter(DEFAULT_400), 400);
        }

        if ($status === 'approve') {
            app(ProviderProfileChangeRequestService::class)->apply($changeRequest);
            $changeRequest->status = ProviderChangeRequest::STATUS_APPROVED;
            $changeRequest->denial_reason = null;
        } elseif ($status === 'deny') {
            $validator = Validator::make($request->all(), [
                'denial_reason' => 'required|string|max:1000',
            ]);
            if ($validator->fails()) {
                return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
            }

            $changeRequest->status = ProviderChangeRequest::STATUS_DENIED;
            $changeRequest->denial_reason = trim((string) $request->input('denial_reason'));
        } else {
            return response()->json(response_formatter(DEFAULT_400), 400);
        }

        $changeRequest->reviewed_by = auth()->id();
        $changeRequest->reviewed_at = now();
        $changeRequest->save();

        $messageKey = $status === 'approve' ? 'profile_change_approve' : 'profile_change_deny';
        send_profile_change_provider_notification($changeRequest->loadMissing('provider.owner'), $messageKey);

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    public function reviewProfileChange(Request $request, string $id): JsonResponse
    {
        $this->authorize('onboarding_request_approve_or_deny');

        $changeRequest = ProviderChangeRequest::with('provider')->findOrFail($id);
        if ($changeRequest->status !== ProviderChangeRequest::STATUS_PENDING) {
            return response()->json(response_formatter(DEFAULT_400), 400);
        }

        $validator = Validator::make($request->all(), [
            'decisions' => 'required|array|min:1',
            'decisions.*.approved' => 'required|in:0,1,true,false,on,yes',
            'denial_reason' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $service = app(ProviderProfileChangeRequestService::class);
        $denialReason = trim((string) $request->input('denial_reason', ''));
        $expectedKeys = collect($service->pendingFieldChangesForRequest($changeRequest))
            ->sort()
            ->values();
        $decisionKeys = collect($request->input('decisions', []))
            ->map(function (array $decision) {
                if (! empty($decision['field_key'])) {
                    return (string) $decision['field_key'];
                }

                return ! empty($decision['sub_category_id']) ? (string) $decision['sub_category_id'] : null;
            })
            ->filter()
            ->sort()
            ->values();

        if ($expectedKeys->isEmpty() || $expectedKeys->toJson() !== $decisionKeys->toJson()) {
            return response()->json(response_formatter(DEFAULT_400), 400);
        }

        foreach ($request->input('decisions', []) as $decision) {
            $fieldKey = ! empty($decision['field_key'])
                ? (string) $decision['field_key']
                : (string) ($decision['sub_category_id'] ?? '');
            $approved = in_array($decision['approved'] ?? false, [true, 1, '1', 'true', 'on', 'yes'], true);

            if ($fieldKey === '') {
                return response()->json(response_formatter(DEFAULT_400), 400);
            }

            try {
                $service->reviewSingleField(
                    $changeRequest,
                    $fieldKey,
                    $approved,
                    auth()->id(),
                    $denialReason !== '' ? $denialReason : null
                );
            } catch (\InvalidArgumentException) {
                return response()->json(response_formatter(DEFAULT_400), 400);
            }

            $changeRequest->refresh();
        }

        $changeRequest->loadMissing('provider.owner');
        $messageKey = $changeRequest->status === ProviderChangeRequest::STATUS_APPROVED
            ? 'profile_change_approve'
            : 'profile_change_deny';
        send_profile_change_provider_notification($changeRequest, $messageKey);

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200, [
            'request_closed' => true,
            'request_status' => $changeRequest->status,
            'remaining_count' => 0,
        ]), 200);
    }

    public function reviewProfileChangeField(Request $request, string $id): JsonResponse
    {
        $this->authorize('onboarding_request_approve_or_deny');

        $changeRequest = ProviderChangeRequest::with('provider.owner')->findOrFail($id);
        if ($changeRequest->status !== ProviderChangeRequest::STATUS_PENDING) {
            return response()->json(response_formatter(DEFAULT_400), 400);
        }

        $validator = Validator::make($request->all(), [
            'field_key' => 'required|string',
            'approved' => 'required|in:0,1,true,false,on,yes',
            'denial_reason' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
        }

        $approved = in_array($request->input('approved'), [true, 1, '1', 'true', 'on', 'yes'], true);
        $fieldKey = (string) $request->input('field_key');
        $denialReason = trim((string) $request->input('denial_reason', ''));

        try {
            $result = app(ProviderProfileChangeRequestService::class)->reviewSingleField(
                $changeRequest,
                $fieldKey,
                $approved,
                auth()->id(),
                $denialReason !== '' ? $denialReason : null
            );
        } catch (\InvalidArgumentException) {
            return response()->json(response_formatter(DEFAULT_400), 400);
        }

        send_profile_change_provider_notification(
            $changeRequest->fresh()->loadMissing('provider.owner'),
            $result['message_key']
        );

        $changeRequest->refresh();

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200, [
            'field_key' => $result['field_key'],
            'field_label' => $result['field_label'],
            'approved' => $result['approved'],
            'remaining_count' => $result['remaining_count'],
            'request_closed' => $result['request_closed'],
            'request_status' => $changeRequest->status,
        ]), 200);
    }

    public function updateApproval($id, $status, Request $request): JsonResponse
    {
        $this->authorize('onboarding_request_manage_status');

        $emailStatus = business_config('email_config_status', 'email_config')->live_values;

        if ($status == 'approve') {
            $this->provider->where('id', $id)->update([
                'is_active' => 1,
                'is_approved' => 1,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'denied_by' => null,
                'denial_reason' => null,
            ]);
            $provider = $this->provider->with('owner')->where('id', $id)->first();
            $provider->owner->is_active = 1;
            $provider->owner->save();

            $approval  = isNotificationActive(null, 'registration', 'email', 'provider');
            if ($approval && $emailStatus) {
                try {
                    Mail::to($provider?->owner?->email)->send(new RegistrationApprovedMail($provider));
                } catch (\Exception $exception) {
                    info($exception);
                }
            }

            send_provider_onboarding_status_notification($provider, 'onboarding_approve');

        } elseif ($status == 'deny') {
            $validator = Validator::make($request->all(), [
                'denial_reason' => 'required|string|max:1000',
            ]);
            if ($validator->fails()) {
                return response()->json(response_formatter(DEFAULT_400, null, error_processor($validator)), 400);
            }

            $this->provider->where('id', $id)->update([
                'is_active' => 0,
                'is_approved' => 0,
                'approved_by' => null,
                'approved_at' => null,
                'denied_by' => auth()->id(),
                'denial_reason' => trim((string) $request->input('denial_reason')),
            ]);
            $provider = $this->provider->with('owner')->where('id', $id)->first();
            $provider->owner->is_active = 0;
            $provider->owner->save();
            $deny  = isNotificationActive(null, 'registration', 'email', 'provider');
            if ($deny && $emailStatus) {
                try {
                    Mail::to($provider?->owner?->email)->send(new RegistrationDeniedMail($provider));
                } catch (\Exception $exception) {
                    info($exception);
                }
            }

            send_provider_onboarding_status_notification($provider, 'onboarding_deny');

        } elseif ($status == 'pending') {
            $provider = $this->provider->with('owner')->where('id', $id)->first();
            if (! $provider || ! in_array((int) $provider->is_approved, [0, 1], true)) {
                return response()->json(response_formatter(DEFAULT_400), 400);
            }

            $provider->is_active = 0;
            $provider->is_approved = 2;
            $provider->approved_by = null;
            $provider->approved_at = null;
            $provider->denied_by = null;
            $provider->denial_reason = null;
            $provider->save();

            if ($provider->owner) {
                $provider->owner->is_active = 0;
                $provider->owner->save();
            }
        } else {
            return response()->json(response_formatter(DEFAULT_400), 200);
        }

        return response()->json(response_formatter(DEFAULT_STATUS_UPDATE_200), 200);
    }

    public function export(Request $request, ProviderDirectoryExcelExport $export): Renderable
    {
        $this->authorize('provider_export');
        $this->normalizeProviderDirectoryExportRequest($request);

        $step = (int) $request->input('step', 1);
        if ($step === 3) {
            $step = 2;
        }
        if (! in_array($step, [1, 2], true)) {
            $step = 1;
        }

        $keys = $export->resolveKeys($request);
        if ($step === 2 && $keys === []) {
            $step = 1;
            Toastr::error(translate('Select_at_least_one_column'));
        }

        $sharedQuery = $export->sharedQuery($request);
        $total = 0;
        $previewRows = [];
        if ($step === 2) {
            $query = $this->providerDirectoryExportQuery($request, $export);
            $matched = (clone $query)->count();
            $limit = (int) $request->input('limit');
            $total = $limit > 0 ? min($matched, $limit) : $matched;
            $previewTake = min(ProviderDirectoryExcelExport::PREVIEW_LIMIT, $total);
            if ($previewTake > 0) {
                $previewRows = $export->valueRows((clone $query)->limit($previewTake)->get(), $keys);
            }
        }

        $categories = $step === 2
            ? $this->category->ofType('main')->ofStatus(1)->ordered()->get(['id', 'name'])
            : collect();
        $zones = $step === 2
            ? $this->zone->ofStatus(1)->orderBy('name')->get(['id', 'name'])
            : collect();
        $whatsappGroupNames = $step === 2
            ? app(WhatsAppProviderMatchService::class)->groupNames()
            : [];

        $backQuery = $sharedQuery;
        $backQuery['status'] = $request->input('status', 'all') ?: 'all';

        return view('providermanagement::admin.provider.export', [
            'step' => $step,
            'groups' => $export->groups(),
            'columns' => $export->flatColumns(),
            'selectedKeys' => $keys,
            'defaultKeys' => $export->defaultKeys(),
            'previewRows' => $previewRows,
            'total' => $total,
            'sharedQuery' => $sharedQuery,
            'columnSelection' => $request->boolean('column_selection'),
            'categories' => $categories,
            'zones' => $zones,
            'whatsappGroupNames' => $whatsappGroupNames,
            'search' => (string) $request->input('search', ''),
            'status' => (string) $request->input('status', 'all'),
            'performanceFilter' => (string) $request->input('performance_filter', 'all'),
            'categoryId' => (string) $request->input('category_id', ''),
            'zoneId' => (string) $request->input('zone_id', ''),
            'whatsappGroup' => (string) $request->input('whatsapp_group', 'all'),
            'sort' => (string) $request->input('sort', 'latest'),
            'from' => (string) $request->input('from', ''),
            'to' => (string) $request->input('to', ''),
            'limit' => $request->input('limit') ?: '',
            'ratingFilter' => (string) $request->input('rating_filter', 'all'),
            'appFilter' => (string) $request->input('app_filter', 'all'),
            'providerType' => (string) $request->input('provider_type', 'all'),
            'serviceAvailability' => (string) $request->input('service_availability', 'all'),
            'appAvailability' => (string) $request->input('app_availability', 'all'),
            'city' => (string) $request->input('city', ''),
            'pincode' => (string) $request->input('pincode', ''),
            'photo' => (string) $request->input('photo', 'all'),
            'identityType' => (string) $request->input('identity_type', 'all'),
            'commission' => (string) $request->input('commission', 'all'),
            'suspended' => (string) $request->input('suspended', 'all'),
            'hasExpertise' => (string) $request->input('has_expertise', 'all'),
            'hasQuestionnaire' => (string) $request->input('has_questionnaire', 'all'),
            'minBookings' => $request->input('min_bookings') ?: '',
            'imageKeys' => $export->imageKeys(),
            'customLabels' => $export->customLabels($request),
            'backUrl' => route('admin.provider.list', $backQuery),
        ]);
    }

    public function exportDownload(Request $request, ProviderDirectoryExcelExport $export): StreamedResponse|RedirectResponse
    {
        $this->authorize('provider_export');

        if (env('APP_ENV') === 'demo') {
            Toastr::info('This function is disable for demo mode');

            return back();
        }

        $this->normalizeProviderDirectoryExportRequest($request);
        $keys = $export->resolveKeys($request);
        if ($keys === []) {
            Toastr::error(translate('Select_at_least_one_column'));

            return back();
        }

        $query = $this->providerDirectoryExportQuery($request, $export);
        $limit = (int) $request->input('limit');
        $matched = (clone $query)->count();
        $total = $limit > 0 ? min($matched, $limit) : $matched;
        if ($total === 0) {
            Toastr::error(translate('No_results_found'));

            return back();
        }

        $format = $request->input('format') === 'csv' ? 'csv' : 'xlsx';
        $fileName = 'providers-'.now()->format('Y-m-d-His').'.'.$format;
        $labels = $export->labelsFor($request, $keys);

        if ($format === 'csv') {
            return (new FastExcel($export->streamLabeledRows($query, $keys, $limit, $labels)))->download($fileName);
        }

        $embedImages = ProviderDirectoryXlsxWriter::shouldEmbedImages($total, $keys, $export);
        $path = storage_path('app/temp/'.$fileName);

        return response()->streamDownload(function () use ($path, $export, $query, $keys, $limit, $labels, $embedImages) {
            @set_time_limit(0);
            try {
                (new ProviderDirectoryXlsxWriter($export))->write($path, $query, $keys, $limit, $labels, $embedImages);
                if (is_file($path)) {
                    readfile($path);
                }
            } finally {
                @unlink($path);
            }
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function onboardingExport(Request $request, ProviderDirectoryExcelExport $export): Renderable
    {
        $this->authorize('onboarding_request_export');
        $export->forOnboarding();
        $this->normalizeOnboardingExportRequest($request);

        $step = (int) $request->input('step', 1);
        if ($step === 3) {
            $step = 2;
        }
        if (! in_array($step, [1, 2], true)) {
            $step = 1;
        }

        $keys = $export->resolveKeys($request);
        if ($step === 2 && $keys === []) {
            $step = 1;
            Toastr::error(translate('Select_at_least_one_column'));
        }

        $requestStatus = (string) $request->input('request_status', 'onboarding');
        $sharedQuery = $export->sharedQuery($request);
        $sharedQuery['request_status'] = $requestStatus;
        $total = 0;
        $previewRows = [];
        if ($step === 2) {
            $query = $this->onboardingExportQuery($request, $export);
            $matched = (clone $query)->count();
            $limit = (int) $request->input('limit');
            $total = $limit > 0 ? min($matched, $limit) : $matched;
            $previewTake = min(ProviderDirectoryExcelExport::PREVIEW_LIMIT, $total);
            if ($previewTake > 0) {
                $previewRows = $export->valueRows((clone $query)->limit($previewTake)->get(), $keys);
            }
        }

        $categories = $step === 2
            ? $this->category->ofType('main')->ofStatus(1)->ordered()->get(['id', 'name'])
            : collect();
        $zones = $step === 2
            ? $this->zone->ofStatus(1)->orderBy('name')->get(['id', 'name'])
            : collect();

        $search = (string) $request->input('search', '');
        $backQuery = ['status' => $requestStatus === 'all' ? 'onboarding' : $requestStatus];
        if ($search !== '') {
            $backQuery['search'] = $search;
        }

        return view('providermanagement::admin.provider.export', [
            'step' => $step,
            'groups' => $export->groups(),
            'columns' => $export->flatColumns(),
            'selectedKeys' => $keys,
            'defaultKeys' => $export->defaultKeys(),
            'previewRows' => $previewRows,
            'total' => $total,
            'sharedQuery' => $sharedQuery,
            'columnSelection' => $request->boolean('column_selection'),
            'categories' => $categories,
            'zones' => $zones,
            'search' => $search,
            'status' => (string) $request->input('status', 'all'),
            'performanceFilter' => (string) $request->input('performance_filter', 'all'),
            'categoryId' => (string) $request->input('category_id', ''),
            'zoneId' => (string) $request->input('zone_id', ''),
            'sort' => (string) $request->input('sort', 'latest'),
            'from' => (string) $request->input('from', ''),
            'to' => (string) $request->input('to', ''),
            'limit' => $request->input('limit') ?: '',
            'ratingFilter' => (string) $request->input('rating_filter', 'all'),
            'appFilter' => (string) $request->input('app_filter', 'all'),
            'providerType' => (string) $request->input('provider_type', 'all'),
            'serviceAvailability' => (string) $request->input('service_availability', 'all'),
            'appAvailability' => (string) $request->input('app_availability', 'all'),
            'city' => (string) $request->input('city', ''),
            'pincode' => (string) $request->input('pincode', ''),
            'photo' => (string) $request->input('photo', 'all'),
            'identityType' => (string) $request->input('identity_type', 'all'),
            'commission' => (string) $request->input('commission', 'all'),
            'suspended' => (string) $request->input('suspended', 'all'),
            'hasExpertise' => (string) $request->input('has_expertise', 'all'),
            'hasQuestionnaire' => (string) $request->input('has_questionnaire', 'all'),
            'minBookings' => $request->input('min_bookings') ?: '',
            'imageKeys' => $export->imageKeys(),
            'customLabels' => $export->customLabels($request),
            'backUrl' => route('admin.provider.onboarding_request', $backQuery),
            'exportRoute' => 'admin.provider.onboarding.export',
            'downloadRoute' => 'admin.provider.onboarding.export.download',
            'pageTitle' => translate('Export_onboarding_requests'),
            'backTitle' => translate('Back_to_onboarding_requests'),
            'columnsHelp' => translate('Export_onboarding_columns_help'),
            'stepTwoTitle' => translate('Preview_the_requests_then_download'),
            'downloadNote' => translate('Export_onboarding_download_note'),
            'requestStatusFilter' => true,
            'requestStatus' => $requestStatus,
        ]);
    }

    public function onboardingExportDownload(Request $request, ProviderDirectoryExcelExport $export): StreamedResponse|RedirectResponse
    {
        $this->authorize('onboarding_request_export');

        if (env('APP_ENV') === 'demo') {
            Toastr::info('This function is disable for demo mode');

            return back();
        }

        $export->forOnboarding();
        $this->normalizeOnboardingExportRequest($request);
        $keys = $export->resolveKeys($request);
        if ($keys === []) {
            Toastr::error(translate('Select_at_least_one_column'));

            return back();
        }

        $query = $this->onboardingExportQuery($request, $export);
        $limit = (int) $request->input('limit');
        $matched = (clone $query)->count();
        $total = $limit > 0 ? min($matched, $limit) : $matched;
        if ($total === 0) {
            Toastr::error(translate('No_results_found'));

            return back();
        }

        $format = $request->input('format') === 'csv' ? 'csv' : 'xlsx';
        $fileName = 'onboarding-requests-'.now()->format('Y-m-d-His').'.'.$format;
        $labels = $export->labelsFor($request, $keys);

        if ($format === 'csv') {
            return (new FastExcel($export->streamLabeledRows($query, $keys, $limit, $labels)))->download($fileName);
        }

        $embedImages = ProviderDirectoryXlsxWriter::shouldEmbedImages($total, $keys, $export);
        $path = storage_path('app/temp/'.$fileName);

        return response()->streamDownload(function () use ($path, $export, $query, $keys, $limit, $labels, $embedImages) {
            @set_time_limit(0);
            try {
                (new ProviderDirectoryXlsxWriter($export))->write($path, $query, $keys, $limit, $labels, $embedImages);
                if (is_file($path)) {
                    readfile($path);
                }
            } finally {
                @unlink($path);
            }
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return string|StreamedResponse
     */
    public function download(Request $request): string|StreamedResponse
    {
        $this->authorize('provider_delete');

        $query = $this->provider
            ->with(['owner', 'zone'])
            ->where(['is_approved' => 1])
            ->withCount(['subscribed_services', 'bookings'])
            ->ofApproval(1);

        $items = $this->applyProviderDirectoryListFilters($query, $request)->get();

        return (new FastExcel($items))->download(time() . '-file.xlsx');
    }

    public function reviewsDownload(Request $request)
    {
        $items = $this->review->with(['booking'])
            ->when($request->has('search'), function ($query) use ($request) {
                $keys = explode(' ', $request['search']);
                foreach ($keys as $key) {
                    $query->orWhere('readable_id', 'LIKE', '%' . $key . '%');
                }
            })
            ->where('provider_id', $request->provider_id)
            ->latest()
            ->get();
        return (new FastExcel($items))->download(time() . '-file.xlsx');
    }

    public function availableProviderList(Request $request): JsonResponse
    {
        $sort_by = $request->input('sort_by', 'default');
        $search = $request->search;
        $bookingId = $request->booking_id;
        $booking = $this->booking->where('id', $bookingId)->first();

        if (!isset($booking)) {
            $bookingRepeat = $this->bookingRepeat->where('id', $bookingId)->first();
            if ($bookingRepeat) {
                $booking = $this->booking->where('id', $bookingRepeat->booking_id)->first();
                if ($booking) {
                    $bookingId = $bookingRepeat->booking_id;
                }
            }
        }

        if (! $booking) {
            return response()->json(['view' => '', 'message' => 'Booking not found'], 404);
        }

        $allProviders = $this->provider
            ->when($request->has('search'), function ($query) use ($request) {
                $keys = explode(' ', $request['search']);
                return $query->where(function ($query) use ($keys) {
                    foreach ($keys as $key) {
                        $query->orWhere('company_phone', 'LIKE', '%' . $key . '%')
                            ->orWhere('company_email', 'LIKE', '%' . $key . '%')
                            ->orWhere('company_name', 'LIKE', '%' . $key . '%');
                    }
                });
            })
            ->when($sort_by === 'top-rated', function ($query) {
                return $query->orderBy('avg_rating', 'desc');
            })
            ->when($sort_by === 'bookings-completed', function ($query) {
                $query->withCount(['bookings' => function ($query) {
                    $query->where('booking_status', 'completed');
                }]);
                $query->orderBy('bookings_count', 'desc');
            })
            ->when($sort_by !== 'bookings-completed', function ($query) {
                return $query->withCount('bookings');
            })
            ->when(filled($booking->sub_category_id), function ($query) use ($booking) {
                $query->whereHas('subscribed_services', function ($q) use ($booking) {
                    $q->where('sub_category_id', $booking->sub_category_id)->where('is_subscribed', 1);
                });
            })
            ->coveringLeafZone($booking->zone_id)
            ->when(business_config('suspend_on_exceed_cash_limit_provider', 'provider_config')->live_values, function ($query) {
                $query->where('is_suspended', 0);
            })
            ->where('service_availability', 1)
            ->where('is_active_for_jobs', 1)
            ->when($sort_by === 'default', function ($q) {
                // Deprioritize "warning" providers compared to "active" providers.
                $q->orderByRaw("CASE performance_status WHEN 'active' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END");
            })
            ->withCount('reviews')
            ->ofApproval(1)
            ->ofStatus(1)
            ->get();

        $providers = filter_providers_accepting_booking_service_location($allProviders, $booking->service_location);

        $booking = $this->booking->with(['detail.service' => function ($query) {
            $query->withTrashed();
        }, 'detail.service.category', 'detail.service.subCategory', 'detail.variation', 'customer', 'provider', 'service_address', 'serviceman', 'service_address', 'status_histories.user'])->find($bookingId);

        return response()->json([
            'view' => view('bookingmodule::admin.booking.partials.details.provider-info-modal-data', compact('providers', 'booking', 'search', 'sort_by'))->render(),
        ]);
    }

    public function providerInfo(Request $request): JsonResponse
    {
        $booking = $this->booking->where('id', $request->booking_id)->first();

        return response()->json([
            'view' => view('providermanagement::admin.partials.details._provider-data', compact('booking'))->render(),
            'serviceman_view' => view('providermanagement::admin.partials.details._serviceman-data', compact('booking'))->render(),
        ]);
    }

    public function reassignProvider(Request $request): JsonResponse
    {
        $changedBy = $request->user()->id;
        $providerId = $request->provider_id;

        if (!$providerId || !$request->booking_id) {
            return response()->json(['message' => 'Invalid request data'], 400);
        }

        $sort_by = $request->input('sort_by', 'default');
        $search = $request->search;

        $booking = $this->booking->find($request->booking_id);
        $bookingRepeat = $this->bookingRepeat->where('id', $request->booking_id)->with('booking')->first();

        if ($booking) {
            if (! booking_admin_can_reassign_provider($booking)) {
                return response()->json(response_formatter([
                    'response_code' => 'default_400',
                    'message' => translate('Provider_reassign_not_allowed_after_ongoing'),
                ]), 422);
            }

            $oldProviderId = $booking->provider_id;
            $this->updateBooking($booking, $providerId, $changedBy);

            if (!is_null($booking->repeat)) {
                $this->updateRepeatBookings($booking->repeat, $providerId, $booking->provider_id ? 1 : 0);
            }

            if ((string) $oldProviderId !== (string) $providerId) {
                $previousProvider = $oldProviderId ? $this->provider->with('owner')->find($oldProviderId) : null;
                $booking->refresh();
                $booking->loadMissing(['customer', 'provider.owner', 'service_address', 'detail', 'booking_partial_payments']);
                send_booking_provider_reassignment_notifications($booking, $oldProviderId ? (string) $oldProviderId : null, (string) $providerId);
                app(\Modules\WhatsAppModule\Services\BookingWhatsAppNotificationService::class)
                    ->sendBookingProviderChange($booking, $previousProvider);
            }

            $providers = $this->fetchProviders($request, $booking);

            return response()->json([
                'view' => view('bookingmodule::admin.booking.partials.details.provider-info-modal-data', compact('providers', 'booking', 'search', 'sort_by'))->render(),
            ]);
        }

        if ($bookingRepeat) {
            $bookingRepeat->loadMissing('booking');
            if (! booking_admin_can_reassign_provider($bookingRepeat)) {
                return response()->json(response_formatter([
                    'response_code' => 'default_400',
                    'message' => translate('Provider_reassign_not_allowed_after_ongoing'),
                ]), 422);
            }

            $oldProviderId = $bookingRepeat->booking?->provider_id;
            $this->updateBookingRepeat($bookingRepeat, $providerId, $changedBy);

            if ((string) $oldProviderId !== (string) $providerId) {
                $mainBooking = $this->booking->find($bookingRepeat->booking_id);
                if ($mainBooking) {
                    $previousProvider = $oldProviderId ? $this->provider->with('owner')->find($oldProviderId) : null;
                    $mainBooking->refresh();
                    $mainBooking->loadMissing(['customer', 'provider.owner', 'service_address', 'detail', 'booking_partial_payments']);
                    app(\Modules\WhatsAppModule\Services\BookingWhatsAppNotificationService::class)
                        ->sendBookingProviderChange($mainBooking, $previousProvider);
                }
            }

            $providers = $this->fetchProviders($request, $bookingRepeat->booking);

            return response()->json([
                'view' => view('bookingmodule::admin.booking.partials.details.provider-info-modal-data', [
                    'providers' => $providers,
                    'booking' => $bookingRepeat,
                    'search' => $search,
                    'sort_by' => $sort_by,
                ])->render(),
            ]);
        }

        return response()->json(response_formatter(DEFAULT_204), 200);
    }

    private function updateBooking($booking, $providerId, $changedBy): void
    {
        booking_clear_provider_ignore((string) $booking->id, (string) $providerId);

        $booking->update([
            'provider_id' => $providerId,
            'serviceman_id' => null,
            'booking_status' => 'accepted',
            'provider_cancelled_at' => null,
            'provider_cancelled_by_provider_id' => null,
            'assigned_by' => 'admin',
        ]);

        $this->bookingStatusHistory->create([
            'booking_id' => $booking->id,
            'changed_by' => $changedBy,
            'booking_status' => 'accepted',
        ]);
    }

    private function updateRepeatBookings($repeats, $providerId, $isReassign): void
    {
        foreach ($repeats->whereIn('booking_status', ['pending', 'accepted', 'ongoing']) as $repeat) {
            $repeat->update([
                'provider_id' => $providerId,
                'serviceman_id' => null,
                'booking_status' => 'accepted',
                'is_reassign' => $isReassign,
            ]);
        }
    }

    private function updateBookingRepeat($bookingRepeat, $providerId, $changedBy): void
    {
        $allBookingRepeat = $this->bookingRepeat->where('booking_id', $bookingRepeat->booking_id)->get();
        foreach ($allBookingRepeat as $item){
            $item->update([
                'provider_id' => $providerId,
                'serviceman_id' => null,
                'booking_status' => 'accepted',
            ]);

            $this->bookingStatusHistory->create([
                'booking_id' => 0,
                'booking_repeat_id' => $item->id,
                'changed_by' => $changedBy,
                'booking_status' => 'accepted',
            ]);
        }

        if ($bookingRepeat->booking) {
            $this->updateBooking($bookingRepeat->booking, $providerId, $changedBy);
        }
    }

    private function sendProviderNotification($providerId, $bookingId, $type): void
    {
        $provider = $this->provider->with('owner')->find($providerId);

        if ($provider && isset($provider->owner)) {
            $owner = $provider->owner;
            $languageKey = $owner->current_language_key;

            $bookingNotificationStatus = business_config('booking', 'notification_settings')->live_values;
            if (user_has_fcm_devices($owner) && $bookingNotificationStatus['push_notification_booking']) {
                $readableId = $this->booking->where('id', $bookingId)->value('readable_id');
                $title = translate('Admin has assigned you booking ID') . ' ' . $readableId;
                device_notification_for_user($owner, $title, null, null, $bookingId, 'booking', '', '', '', '', $type);
            }
        }
    }

    private function fetchProviders(Request $request, Booking $booking)
    {
        $allProviders = $this->provider
            ->when($request->has('search'), function ($query) use ($request) {
                $keys = explode(' ', $request->search);
                $query->where(function ($q) use ($keys) {
                    foreach ($keys as $key) {
                        $q->orWhere('company_phone', 'LIKE', "%{$key}%")
                            ->orWhere('company_email', 'LIKE', "%{$key}%")
                            ->orWhere('company_name', 'LIKE', "%{$key}%");
                    }
                });
            })
            ->when($request->sort_by === 'top-rated', fn ($q) => $q->orderBy('avg_rating', 'desc'))
            ->when($request->sort_by === 'bookings-completed', function ($q) {
                $q->withCount(['bookings' => fn ($query) => $query->where('booking_status', 'completed')])
                    ->orderBy('bookings_count', 'desc');
            })
            ->when(filled($booking->sub_category_id), function ($query) use ($booking) {
                $query->whereHas('subscribed_services', fn ($q) => $q->where('sub_category_id', $booking->sub_category_id)->where('is_subscribed', 1));
            })
            ->coveringLeafZone($booking->zone_id)
            ->when(business_config('suspend_on_exceed_cash_limit_provider', 'provider_config')->live_values, function ($query) {
                $query->where('is_suspended', 0);
            })
            ->when($request->sort_by !== 'bookings-completed', fn ($q) => $q->withCount('bookings'))
            ->where('service_availability', 1)
            ->where('is_active_for_jobs', 1)
            ->ofApproval(1)
            ->ofStatus(1)
            ->when($request->sort_by === 'default', fn ($q) => $q->orderByRaw("CASE performance_status WHEN 'active' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END"))
            ->get();

        return filter_providers_accepting_booking_service_location($allProviders, $booking->service_location);
    }

    public function getProviderInfo($providerId): JsonResponse
    {
        $provider = $this->provider->with('reviews')->findOrFail($providerId);
        $reviews = DB::table('reviews')->where('provider_id', $provider->id)->count();
        return response()->json(['reviews' => $reviews, 'rating' => $provider->avg_rating]);
    }

    private function bookingHasSpecialFinancialSettlement(?string $settlementOutcome): bool
    {
        return trim((string) $settlementOutcome) !== '';
    }

    private function normalizeProviderDirectoryExportRequest(Request $request): void
    {
        $status = (string) $request->input('status', 'all');
        if (! in_array($status, ['active', 'inactive', 'all'], true)) {
            $status = 'all';
        }

        $performance = (string) $request->input('performance_filter', 'all');
        if (! in_array($performance, ['all', 'warning', 'blacklisted'], true)) {
            $performance = 'all';
        }

        $sort = (string) $request->input('sort', 'latest');
        if (! in_array($sort, ['latest', 'oldest', 'name_asc', 'name_desc', 'rating_desc', 'bookings_desc'], true)) {
            $sort = 'latest';
        }

        $rating = (string) $request->input('rating_filter', 'all');
        if (! in_array($rating, ['all', '4_plus', '3_plus', '2_plus', '1_plus', 'unrated'], true)) {
            $rating = 'all';
        }

        $app = (string) $request->input('app_filter', 'all');
        if (! in_array($app, ['all', 'active', 'registered', 'not_in_app'], true)) {
            $app = 'all';
        }

        $providerType = (string) $request->input('provider_type', 'all');
        if (! in_array($providerType, ['all', 'individual', 'company'], true)) {
            $providerType = 'all';
        }

        $serviceAvailability = (string) $request->input('service_availability', 'all');
        $appAvailability = (string) $request->input('app_availability', 'all');
        if (! in_array($serviceAvailability, ['all', 'on', 'off'], true)) {
            $serviceAvailability = 'all';
        }
        if (! in_array($appAvailability, ['all', 'on', 'off'], true)) {
            $appAvailability = 'all';
        }

        $photo = (string) $request->input('photo', 'all');
        if (! in_array($photo, ['all', 'logo', 'cover', 'contact', 'none'], true)) {
            $photo = 'all';
        }

        $identityType = (string) $request->input('identity_type', 'all');
        if (! in_array($identityType, ['all', 'nid', 'passport', 'driving_license'], true)) {
            $identityType = 'all';
        }

        $commission = (string) $request->input('commission', 'all');
        if (! in_array($commission, ['all', 'custom', 'default'], true)) {
            $commission = 'all';
        }

        $suspended = (string) $request->input('suspended', 'all');
        $hasExpertise = (string) $request->input('has_expertise', 'all');
        $hasQuestionnaire = (string) $request->input('has_questionnaire', 'all');
        foreach (['suspended' => &$suspended, 'has_expertise' => &$hasExpertise, 'has_questionnaire' => &$hasQuestionnaire] as $value) {
            if (! in_array($value, ['all', 'yes', 'no'], true)) {
                $value = 'all';
            }
        }
        unset($value);

        $minBookings = $request->input('min_bookings');
        $minBookings = is_numeric($minBookings) && (int) $minBookings > 0 ? (int) $minBookings : '';

        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        if ($from !== '' && strtotime($from) === false) {
            $from = '';
        }
        if ($to !== '' && strtotime($to) === false) {
            $to = '';
        }

        $limit = $request->input('limit');
        $limit = is_numeric($limit) && (int) $limit > 0 ? (int) $limit : '';

        $categoryId = trim((string) $request->input('category_id', ''));
        if ($categoryId !== '' && $categoryId !== 'none' && ! Str::isUuid($categoryId)) {
            $categoryId = '';
        }

        $zoneId = trim((string) $request->input('zone_id', ''));
        if ($zoneId !== '' && ! Str::isUuid($zoneId)) {
            $zoneId = '';
        }

        $whatsappGroup = trim((string) $request->input('whatsapp_group', 'all'));
        if ($whatsappGroup === '') {
            $whatsappGroup = 'all';
        } elseif ($whatsappGroup !== 'all' && $whatsappGroup !== 'none') {
            $knownGroups = array_fill_keys(app(WhatsAppProviderMatchService::class)->groupNames(), true);
            if (! isset($knownGroups[$whatsappGroup])) {
                $whatsappGroup = 'all';
            }
        }

        $request->merge([
            'search' => trim((string) $request->input('search', '')),
            'status' => $status,
            'performance_filter' => $performance,
            'sort' => $sort,
            'rating_filter' => $rating,
            'app_filter' => $app,
            'from' => $from,
            'to' => $to,
            'limit' => $limit,
            'category_id' => $categoryId,
            'zone_id' => $zoneId,
            'whatsapp_group' => $whatsappGroup,
            'district' => trim((string) $request->input('district', '')),
            'provider_type' => $providerType,
            'service_availability' => $serviceAvailability,
            'app_availability' => $appAvailability,
            'city' => trim((string) $request->input('city', '')),
            'pincode' => trim((string) $request->input('pincode', '')),
            'photo' => $photo,
            'identity_type' => $identityType,
            'commission' => $commission,
            'suspended' => $suspended,
            'has_expertise' => $hasExpertise,
            'has_questionnaire' => $hasQuestionnaire,
            'min_bookings' => $minBookings,
        ]);
    }

    private function normalizeOnboardingExportRequest(Request $request): void
    {
        $requestStatus = (string) $request->input('request_status', 'onboarding');
        if (! in_array($requestStatus, ['onboarding', 'denied', 'accepted', 'all'], true)) {
            $requestStatus = 'onboarding';
        }

        $request->merge(['request_status' => $requestStatus]);
        $this->normalizeProviderDirectoryExportRequest($request);
    }

    private function onboardingExportQuery(Request $request, ProviderDirectoryExcelExport $export)
    {
        $requestStatus = (string) $request->input('request_status', 'onboarding');
        $approvalStatus = match ($requestStatus) {
            'denied' => 0,
            'accepted' => 1,
            'all' => null,
            default => 2,
        };

        $query = $this->provider
            ->with($export->eagerWith($export->resolveKeys($request)))
            ->withCount(['bookings as bookings_count' => function ($bookingQuery) {
                $bookingQuery->forRevenueReporting();
            }]);

        if ($approvalStatus === null) {
            $query->whereIn('is_approved', [0, 1, 2]);
        } else {
            $query->ofApproval($approvalStatus);
        }

        return $this->applyProviderDirectoryListFilters($query, $request);
    }

    private function providerDirectoryExportQuery(Request $request, ProviderDirectoryExcelExport $export)
    {
        $query = $this->provider
            ->with($export->eagerWith($export->resolveKeys($request)))
            ->withCount(['bookings as bookings_count' => function ($bookingQuery) {
                $bookingQuery->forRevenueReporting();
            }])
            ->where(['is_approved' => 1])
            ->ofApproval(1);

        return $this->applyProviderDirectoryListFilters($query, $request);
    }

    private function providersHaveDistrictColumn(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('providers', 'district');
    }

    private function applyProviderDirectoryListFilters($query, Request $request)
    {
        $search = $request->input('search', '');
        $status = $request->input('status', 'all') ?: 'all';
        $performanceFilter = $request->input('performance_filter', 'all') ?: 'all';
        $categoryId = $request->input('category_id', '') ?: '';
        $zoneId = $request->input('zone_id', '') ?: '';
        $sort = $request->input('sort', 'latest') ?: 'latest';
        $from = $request->get('from', '');
        $to = $request->get('to', '');
        $ratingFilter = $request->get('rating_filter', 'all');
        $appFilter = $request->get('app_filter', 'all');
        $whatsappGroup = trim((string) $request->input('whatsapp_group', 'all')) ?: 'all';
        $district = $this->providersHaveDistrictColumn() ? trim((string) $request->input('district', '')) : '';

        return $query
            ->when($district !== '', function ($query) use ($district) {
                if ($district === 'none') {
                    $query->where(fn ($q) => $q->whereNull('district')->orWhere('district', ''));
                } else {
                    $query->where('district', $district);
                }
            })
            ->when($search !== '' && $search !== null, function ($query) use ($search) {
                $keys = explode(' ', $search);
                $otherPhoneProviderIds = app(ProviderOtherPhoneService::class)->providerIdsMatchingSearch((string) $search);

                return $query->where(function ($query) use ($keys, $otherPhoneProviderIds) {
                    foreach ($keys as $key) {
                        $query->orWhere('company_phone', 'LIKE', '%' . $key . '%')
                            ->orWhere('company_email', 'LIKE', '%' . $key . '%')
                            ->orWhere('company_name', 'LIKE', '%' . $key . '%')
                            ->orWhere('contact_person_phone', 'LIKE', '%' . $key . '%')
                            ->orWhere('contact_person_name', 'LIKE', '%' . $key . '%');
                    }
                    if ($otherPhoneProviderIds !== []) {
                        $query->orWhereIn('id', $otherPhoneProviderIds);
                    }
                });
            })
            ->when($status != 'all', function ($query) use ($status) {
                return $query->ofStatus($status == 'active' ? 1 : 0);
            })
            ->when($categoryId !== '' && $categoryId !== null, function ($query) use ($categoryId) {
                if ($categoryId === 'none') {
                    $query->whereDoesntHave('subscribed_services');
                } elseif (Str::isUuid($categoryId)) {
                    $query->whereHas('subscribed_services', function ($q) use ($categoryId) {
                        $q->where('category_id', $categoryId)->where('is_subscribed', 1);
                    });
                }
            })
            ->when($zoneId !== '' && $zoneId !== null, function ($query) use ($zoneId) {
                // Providers are stored on leaf zones. Searching a parent (district) includes those child zones.
                $zoneIds = Zone::selfAndDescendantIds($zoneId);
                $query->where(function ($q) use ($zoneIds) {
                    $q->whereHas('zones', function ($zq) use ($zoneIds) {
                        $zq->whereIn('zones.id', $zoneIds);
                    })->orWhereIn('zone_id', $zoneIds);
                });
            })
            ->when($performanceFilter !== 'all', function ($query) use ($performanceFilter) {
                if ($performanceFilter === 'warning') {
                    $query->where('performance_status', 'warning');
                } elseif ($performanceFilter === 'blacklisted') {
                    $query->where('performance_status', 'blacklisted');
                }
            })
            ->when($from, function ($query) use ($from) {
                return $query->whereDate('created_at', '>=', $from);
            })
            ->when($to, function ($query) use ($to) {
                return $query->whereDate('created_at', '<=', $to);
            })
            ->when($ratingFilter === '4_plus', function ($query) {
                return $query->where('avg_rating', '>=', 4);
            })
            ->when($ratingFilter === '3_plus', function ($query) {
                return $query->where('avg_rating', '>=', 3);
            })
            ->when($ratingFilter === '2_plus', function ($query) {
                return $query->where('avg_rating', '>=', 2);
            })
            ->when($ratingFilter === '1_plus', function ($query) {
                return $query->where('avg_rating', '>=', 1);
            })
            ->when($ratingFilter === 'unrated', function ($query) {
                return $query->where('rating_count', 0);
            })
            ->when($appFilter === 'active', function ($query) {
                return $query->whereHas('owner.tokens', function ($tokenQuery) {
                    $tokenQuery->where('revoked', false)
                        ->where(function ($inner) {
                            $inner->whereNull('expires_at')
                                ->orWhere('expires_at', '>', now());
                        });
                });
            })
            ->when($appFilter === 'registered', function ($query) {
                return $query->whereHas('owner', function ($ownerQuery) {
                    $ownerQuery->where(function ($outer) {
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
                });
            })
            ->when($appFilter === 'not_in_app', function ($query) {
                return $query->whereHas('owner', function ($ownerQuery) {
                    $ownerQuery->whereDoesntHave('fcmDevices')
                        ->where(function ($legacy) {
                            $legacy->whereNull('fcm_token')
                                ->orWhere('fcm_token', '')
                                ->orWhere('fcm_token', '@');
                        })
                        ->whereDoesntHave('tokens');
                });
            })
            ->when($whatsappGroup !== '' && $whatsappGroup !== 'all', function ($query) use ($whatsappGroup) {
                $matchService = app(WhatsAppProviderMatchService::class);
                if ($whatsappGroup === 'none') {
                    $idsInAny = $matchService->providerIdsInAnyGroup();
                    if ($idsInAny !== []) {
                        return $query->whereNotIn('id', $idsInAny);
                    }

                    return $query;
                }

                $ids = $matchService->providerIdsInGroup($whatsappGroup);
                if ($ids === []) {
                    return $query->whereRaw('0 = 1');
                }

                return $query->whereIn('id', $ids);
            })
            ->when(in_array($request->input('provider_type'), ['individual', 'company'], true), function ($query) use ($request) {
                if ($request->input('provider_type') === 'company') {
                    return $query->where('provider_type', 'company');
                }

                return $query->where(function ($typeQuery) {
                    $typeQuery->where('provider_type', 'individual')
                        ->orWhereNull('provider_type')
                        ->orWhere('provider_type', '');
                });
            })
            ->when($request->input('service_availability') === 'on', fn ($query) => $query->where('service_availability', 1))
            ->when($request->input('service_availability') === 'off', fn ($query) => $query->where('service_availability', 0))
            ->when($request->input('app_availability') === 'on', fn ($query) => $query->where('app_availability', 1))
            ->when($request->input('app_availability') === 'off', fn ($query) => $query->where('app_availability', 0))
            ->when(trim((string) $request->input('city', '')) !== '', function ($query) use ($request) {
                $city = '%'.addcslashes(trim((string) $request->input('city')), '%_\\').'%';

                return $query->where('city', 'like', $city);
            })
            ->when(trim((string) $request->input('pincode', '')) !== '', function ($query) use ($request) {
                $pincode = '%'.addcslashes(trim((string) $request->input('pincode')), '%_\\').'%';

                return $query->where('pincode', 'like', $pincode);
            })
            ->when(in_array($request->input('photo'), ['logo', 'cover', 'contact', 'none'], true), function ($query) use ($request) {
                $filled = function ($column) {
                    return function ($photoQuery) use ($column) {
                        $photoQuery->whereNotNull($column)
                            ->where($column, '!=', '')
                            ->where($column, '!=', 'def.png');
                    };
                };
                $empty = function ($column) {
                    return function ($photoQuery) use ($column) {
                        $photoQuery->whereNull($column)
                            ->orWhere($column, '')
                            ->orWhere($column, 'def.png');
                    };
                };

                return match ($request->input('photo')) {
                    'logo' => $query->where($filled('logo')),
                    'cover' => $query->where($filled('cover_image')),
                    'contact' => $query->where($filled('contact_person_photo')),
                    default => $query->where($empty('logo'))->where($empty('cover_image'))->where($empty('contact_person_photo')),
                };
            })
            ->when(in_array($request->input('identity_type'), ['nid', 'passport', 'driving_license'], true), function ($query) use ($request) {
                return $query->whereHas('owner', function ($ownerQuery) use ($request) {
                    $ownerQuery->where('identification_type', $request->input('identity_type'));
                });
            })
            ->when($request->input('commission') === 'custom', fn ($query) => $query->where('commission_status', 1))
            ->when($request->input('commission') === 'default', function ($query) {
                return $query->where(function ($commissionQuery) {
                    $commissionQuery->where('commission_status', 0)->orWhereNull('commission_status');
                });
            })
            ->when($request->input('suspended') === 'yes', fn ($query) => $query->where('is_suspended', 1))
            ->when($request->input('suspended') === 'no', function ($query) {
                return $query->where(function ($suspendedQuery) {
                    $suspendedQuery->where('is_suspended', 0)->orWhereNull('is_suspended');
                });
            })
            ->when($request->input('has_expertise') === 'yes', fn ($query) => $query->whereHas('expertise'))
            ->when($request->input('has_expertise') === 'no', fn ($query) => $query->whereDoesntHave('expertise'))
            ->when($request->input('has_questionnaire') === 'yes', fn ($query) => $query->whereHas('questionnaire'))
            ->when($request->input('has_questionnaire') === 'no', fn ($query) => $query->whereDoesntHave('questionnaire'))
            ->when((int) $request->input('min_bookings') > 0, function ($query) use ($request) {
                return $query->whereHas('bookings', function ($bookingQuery) {
                    $bookingQuery->forRevenueReporting();
                }, '>=', (int) $request->input('min_bookings'));
            })
            ->when($sort === 'oldest', fn ($q) => $q->oldest())
            ->when($sort === 'name_asc', fn ($q) => $q->orderBy('company_name'))
            ->when($sort === 'name_desc', fn ($q) => $q->orderByDesc('company_name'))
            ->when($sort === 'rating_desc', fn ($q) => $q->orderByDesc('avg_rating'))
            ->when($sort === 'bookings_desc', fn ($q) => $q->orderByDesc('bookings_count'))
            ->when($sort === 'latest' || ! in_array($sort, ['oldest', 'name_asc', 'name_desc', 'rating_desc', 'bookings_desc'], true), fn ($q) => $q->latest());
    }

}
