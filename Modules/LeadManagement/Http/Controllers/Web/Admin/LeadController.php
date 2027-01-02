<?php

namespace Modules\LeadManagement\Http\Controllers\Web\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\LeadManagement\Services\LeadListExcelExport;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\LeadManagement\Entities\AdSource;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\Source;
use Modules\LeadManagement\Services\LeadCtwaDisplayService;
use Modules\LeadManagement\Entities\LeadInvalidReason;
use Modules\LeadManagement\Entities\LeadFutureCustomerReason;
use Modules\LeadManagement\Entities\LeadFutureCustomerReasonOption;
use Modules\LeadManagement\Entities\LeadFutureProviderReason;
use Modules\LeadManagement\Entities\LeadReasonFollowupOption;
use Modules\LeadManagement\Entities\LeadCancellationReason;
use Modules\LeadManagement\Entities\LeadHoldReason;
use Modules\LeadManagement\Entities\ProviderHoldReason;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\CustomerLeadTag;
use Modules\LeadManagement\Entities\LeadProviderChecklist;
use Modules\LeadManagement\Entities\ProviderChecklistItem;
use Modules\LeadManagement\Entities\ProviderCancellationReason;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\LeadManagement\Entities\District;
use Modules\LeadManagement\Entities\LeadChangeLog;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\AdminModule\Services\StaffActivityLogger;
use Modules\LeadManagement\Entities\LeadOutboundEnquiryStatus;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\CallWrapupWhatsAppService;
use Modules\LeadManagement\Services\LeadChangeLogService;
use Modules\LeadManagement\Services\LeadFollowupRecordingTranscriptionService;
use Modules\LeadManagement\Services\LeadInitialCallRecordingTranscriptionService;
use Modules\LeadManagement\Services\LeadFollowupService;
use Modules\LeadManagement\Services\LeadHuntingBoardService;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\LeadManagement\Services\ManualCallLogWrapupService;
use Modules\LeadManagement\Services\ProviderLeadChecklistService;
use Modules\LeadManagement\Services\ProviderLeadPanelMatchService;
use Modules\ZoneManagement\Entities\Zone;
use Modules\UserManagement\Entities\User;
use Modules\CategoryManagement\Entities\Category;
use Modules\ServiceManagement\Entities\Service;
use Modules\BookingModule\Entities\Booking;
use Modules\ProviderManagement\Entities\Provider;
use Modules\WhatsAppModule\Entities\ProviderLead;
use Modules\WhatsAppModule\Entities\WhatsAppBooking;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;
use Modules\WhatsAppModule\Entities\WhatsAppUser;
use Modules\WhatsAppModule\Services\LeadWhatsAppAssignmentSyncService;
use Modules\WhatsAppModule\Services\WhatsAppLeadLifecycleService;
use Modules\WhatsAppModule\Support\SocialInboxChannel;

class LeadController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $tab = $request->get('tab', 'all');
        $validTabs = ['all', 'unknown', 'customer', 'future_customer', 'future_provider', 'provider', 'invalid'];
        if (!in_array($tab, $validTabs)) {
            $tab = 'all';
        }

        $search = (string) ($request->input('search') ?? '');
        $sourceIds = array_filter((array) $request->input('source_id', []));
        $adSourceIds = array_filter((array) $request->input('ad_source_id', []));
        $handledByInput = array_values(array_filter(array_map('strval', (array) $request->input('handled_by', []))));
        $filterHandledUnassigned = in_array(Lead::FILTER_UNASSIGNED_VALUE, $handledByInput, true);
        $handledByFilterIds = array_values(array_filter(
            $handledByInput,
            static fn (string $v) => $v !== Lead::FILTER_UNASSIGNED_VALUE
        ));
        $dateFrom = $request->get('date_from');
        $dateTo = $request->get('date_to');
        $followupFrom = $request->get('followup_from');
        $followupTo = $request->get('followup_to');
        $leadStatusFilter = $request->get('lead_status', 'all');
        if (!in_array($leadStatusFilter, ['all', 'open', 'closed'], true)) {
            $leadStatusFilter = 'all';
        }

        $filterStatusIds = array_filter((array) $request->input('status_ids', []));
        $filterDistrictIds = array_filter((array) $request->input('district_ids', []));
        $filterZoneIds = array_filter((array) $request->input('zone_ids', []));
        $filterCategoryIds = array_filter((array) $request->input('category_ids', []));
        $hasProviderFilters = $tab === 'provider' && ($filterStatusIds !== [] || $filterDistrictIds !== [] || $filterZoneIds !== [] || $filterCategoryIds !== []);

        $filterCustomerStatusIds = array_filter((array) $request->input('customer_status_ids', []));
        $filterCustomerZoneIds = array_filter((array) $request->input('customer_zone_ids', []));
        $filterCustomerCategoryIds = array_filter((array) $request->input('customer_category_ids', []));
        $filterCustomerSubCategoryIds = array_filter((array) $request->input('customer_sub_category_ids', []));
        $estimatedDateFrom = $request->get('estimated_date_from');
        $estimatedDateTo = $request->get('estimated_date_to');
        $customerHasBooking = (string) $request->get('customer_has_booking', 'all');
        if (!in_array($customerHasBooking, ['all', 'yes', 'no'], true)) {
            $customerHasBooking = 'all';
        }
        $hasCustomerFilters = $tab === 'customer' && (
            $filterCustomerStatusIds !== []
            || $filterCustomerZoneIds !== []
            || $filterCustomerCategoryIds !== []
            || $filterCustomerSubCategoryIds !== []
            || ($estimatedDateFrom && $estimatedDateTo)
            || $customerHasBooking !== 'all'
        );

        $leadTemperatures = array_values(array_unique(array_intersect(
            array_map('strval', (array) $request->input('lead_temperature', [])),
            Lead::TEMPERATURES
        )));
        $leadTemperatureScope = in_array($tab, [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true) ? $tab : null;

        $outboundEnquiryFilter = (string) $request->get('outbound_enquiry_filter', 'all');
        if (!in_array($outboundEnquiryFilter, ['all', 'none', 'exact', 'min'], true)) {
            $outboundEnquiryFilter = 'all';
        }
        $outboundEnquiryCount = $request->filled('outbound_enquiry_count')
            ? max(0, (int) $request->get('outbound_enquiry_count'))
            : null;

        $with = ['source'];
        if ($tab === 'customer') {
            $with[] = 'customerLeadTags';
        }

        $query = $this->adminLeadListFilteredBaseQuery(
            $tab,
            $search,
            $sourceIds,
            $adSourceIds,
            $filterHandledUnassigned,
            $handledByFilterIds,
            $dateFrom,
            $dateTo,
            $hasProviderFilters,
            $hasCustomerFilters,
            $filterStatusIds,
            $filterDistrictIds,
            $filterZoneIds,
            $filterCategoryIds,
            $filterCustomerStatusIds,
            $filterCustomerZoneIds,
            $filterCustomerCategoryIds,
            $filterCustomerSubCategoryIds,
            $estimatedDateFrom,
            $estimatedDateTo,
            $customerHasBooking,
            $outboundEnquiryFilter,
            $outboundEnquiryCount,
            $followupFrom,
            $followupTo,
            $leadTemperatures,
            $leadTemperatureScope
        );
        $this->applyLeadOpenClosedFilterToQuery($query, $leadStatusFilter);

        $leadTabCounts = $this->adminLeadListTabCountsFiltered(
            $leadStatusFilter,
            $search,
            $sourceIds,
            $adSourceIds,
            $filterHandledUnassigned,
            $handledByFilterIds,
            $dateFrom,
            $dateTo,
            $hasProviderFilters,
            $hasCustomerFilters,
            $filterStatusIds,
            $filterDistrictIds,
            $filterZoneIds,
            $filterCategoryIds,
            $filterCustomerStatusIds,
            $filterCustomerZoneIds,
            $filterCustomerCategoryIds,
            $filterCustomerSubCategoryIds,
            $estimatedDateFrom,
            $estimatedDateTo,
            $customerHasBooking,
            $outboundEnquiryFilter,
            $outboundEnquiryCount,
            $followupFrom,
            $followupTo,
            $leadTemperatures,
            $leadTemperatureScope
        );

        $query->with($with)->latest('date_time_of_lead_received');

        $queryParams = [
            'tab' => $tab,
            'search' => $search,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
        if ($leadStatusFilter !== 'all') {
            $queryParams['lead_status'] = $leadStatusFilter;
        }
        if ($sourceIds !== []) {
            $queryParams['source_id'] = $sourceIds;
        }
        if ($adSourceIds !== []) {
            $queryParams['ad_source_id'] = $adSourceIds;
        }
        if ($handledByInput !== []) {
            $queryParams['handled_by'] = $handledByInput;
        }
        if ($tab === 'provider') {
            if ($filterStatusIds !== []) {
                $queryParams['status_ids'] = $filterStatusIds;
            }
            if ($filterDistrictIds !== []) {
                $queryParams['district_ids'] = $filterDistrictIds;
            }
            if ($filterZoneIds !== []) {
                $queryParams['zone_ids'] = $filterZoneIds;
            }
            if ($filterCategoryIds !== []) {
                $queryParams['category_ids'] = $filterCategoryIds;
            }
        }
        if ($tab === 'customer') {
            if ($filterCustomerStatusIds !== []) {
                $queryParams['customer_status_ids'] = $filterCustomerStatusIds;
            }
            if ($filterCustomerZoneIds !== []) {
                $queryParams['customer_zone_ids'] = $filterCustomerZoneIds;
            }
            if ($filterCustomerCategoryIds !== []) {
                $queryParams['customer_category_ids'] = $filterCustomerCategoryIds;
            }
            if ($filterCustomerSubCategoryIds !== []) {
                $queryParams['customer_sub_category_ids'] = $filterCustomerSubCategoryIds;
            }
            if ($estimatedDateFrom) {
                $queryParams['estimated_date_from'] = $estimatedDateFrom;
            }
            if ($estimatedDateTo) {
                $queryParams['estimated_date_to'] = $estimatedDateTo;
            }
            if ($customerHasBooking !== 'all') {
                $queryParams['customer_has_booking'] = $customerHasBooking;
            }
        }
        if ($leadTemperatures !== [] && $leadTemperatureScope !== null) {
            $queryParams['lead_temperature'] = $leadTemperatures;
        }
        if ($tab === 'future_customer' && $outboundEnquiryFilter !== 'all') {
            $queryParams['outbound_enquiry_filter'] = $outboundEnquiryFilter;
            if (in_array($outboundEnquiryFilter, ['exact', 'min'], true) && $outboundEnquiryCount !== null) {
                $queryParams['outbound_enquiry_count'] = $outboundEnquiryCount;
            }
        }
        if (in_array($tab, ['all', 'unknown', 'customer', 'provider'], true)) {
            if ($followupFrom) {
                $queryParams['followup_from'] = $followupFrom;
            }
            if ($followupTo) {
                $queryParams['followup_to'] = $followupTo;
            }
        }

        if ($tab === 'future_customer') {
            $query->withCount('outboundEnquiries');
        }

        $leads = $query->paginate(pagination_limit())->appends($queryParams);
        $this->rememberLeadIndexReturnUrl($queryParams, $leads->currentPage());

        // handled_by stores the user ID (string/UUID). Build a map id => display name.
        $handledByIds = $leads->pluck('handled_by')
            ->filter(fn ($value) => !empty($value))
            ->unique()
            ->values()
            ->all();

        $handledByNames = [];
        if (!empty($handledByIds)) {
            $users = User::whereIn('id', $handledByIds)->get(['id', 'first_name', 'last_name', 'email']);
            foreach ($users as $user) {
                $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
                $handledByNames[(string) $user->id] = $fullName ?: $user->email;
            }
        }

        $filterSources = Source::active()->orderBy('name')->get(['id', 'name']);
        $filterAdSources = AdSource::active()->orderBy('name')->get(['id', 'name']);
        $filterEmployees = User::whereIn('user_type', ['super-admin', 'admin-employee'])
            ->ofStatus(1)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);

        $filterProviderStatuses = ProviderLeadStatus::where('is_active', true)->orderBy('name')->get(['id', 'name', 'color']);
        $filterCustomerStatuses = CustomerLeadStatus::where('is_active', true)->orderBy('name')->get(['id', 'name', 'color']);
        $filterDistricts = District::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $filterZones = Zone::ofStatus(1)->orderBy('name')->get(['id', 'name']);
        $filterCategories = Category::withoutGlobalScopes()->ofType('main')->orderBy('name')->get(['id', 'name']);
        $filterSubCategories = Category::withoutGlobalScopes()->ofType('sub')->orderBy('name')->get(['id', 'name']);

        $providerLeadData = [];
        if ($tab === 'provider' && $leads->isNotEmpty()) {
            $leadIds = $leads->pluck('id')->all();
            $histories = LeadTypeHistory::whereIn('lead_id', $leadIds)
                ->where('type', 'provider')
                ->currentFirst()
                ->get();
            $latestByLead = $histories->groupBy('lead_id')->map(fn ($group) => $group->first());

            $statusIds = [];
            $districtIds = [];
            $zoneIds = [];
            $categoryIds = [];
            $cancelReasonIds = [];
            foreach ($latestByLead as $h) {
                $d = is_array($h->data) ? $h->data : [];
                if (!empty($d['provider_lead_status_id'])) {
                    $statusIds[] = $d['provider_lead_status_id'];
                }
                if (!empty($d['district_id'])) {
                    $districtIds[] = $d['district_id'];
                }
                foreach ($this->providerLeadZoneIdsFromData($d) as $zid) {
                    $zoneIds[] = $zid;
                }
                if (!empty($d['provider_service_category'])) {
                    $categoryIds[] = $d['provider_service_category'];
                }
                if (!empty($d['provider_cancellation_reason_id'])) {
                    $cancelReasonIds[] = $d['provider_cancellation_reason_id'];
                }
            }
            $statuses = ProviderLeadStatus::whereIn('id', array_unique($statusIds))->get()->keyBy('id');
            $districts = District::whereIn('id', array_unique($districtIds))->get()->keyBy('id');
            $zones = Zone::withoutGlobalScopes()->whereIn('id', array_unique($zoneIds))->get()->keyBy('id');
            $categories = Category::withoutGlobalScopes()->whereIn('id', array_unique($categoryIds))->get()->keyBy('id');
            $cancelReasons = $cancelReasonIds !== []
                ? ProviderCancellationReason::whereIn('id', array_unique($cancelReasonIds))->get()->keyBy('id')
                : collect();

            $checklistDone = LeadProviderChecklist::whereIn('lead_id', $leadIds)
                ->where('is_done', true)
                ->selectRaw('lead_id, count(*) as cnt')
                ->groupBy('lead_id')
                ->pluck('cnt', 'lead_id')
                ->all();
            $checklistTotal = ProviderChecklistItem::active()->count();
            $panelMatches = app(ProviderLeadPanelMatchService::class)->matchForLeads($leads->getCollection());

            foreach ($leadIds as $lid) {
                $h = $latestByLead->get($lid);
                $d = ($h && is_array($h->data)) ? $h->data : [];
                $statusId = $d['provider_lead_status_id'] ?? null;
                $status = $statusId ? $statuses->get($statusId) : null;
                $districtId = $d['district_id'] ?? null;
                $leadZoneIds = $this->providerLeadZoneIdsFromData($d);
                $zoneNames = [];
                foreach ($leadZoneIds as $zid) {
                    $zn = $zones->get($zid)?->name;
                    if ($zn) {
                        $zoneNames[] = $zn;
                    }
                }
                $categoryId = $d['provider_service_category'] ?? null;
                $cancelReasonId = $d['provider_cancellation_reason_id'] ?? null;
                $cancelReason = $cancelReasonId ? $cancelReasons->get($cancelReasonId) : null;
                $providerLeadData[$lid] = [
                    'status_name' => $status?->name ?? '—',
                    'status_color' => $status && !empty($status->color) ? $status->color : '#0d6efd',
                    'district_name' => $districtId ? ($districts->get($districtId)?->name ?? '—') : '—',
                    'zone_name' => $zoneNames !== [] ? implode(', ', $zoneNames) : '—',
                    'category_name' => $categoryId ? ($categories->get($categoryId)?->name ?? '—') : '—',
                    'cancellation_reason' => $cancelReason?->name ?? '—',
                    'checklist_done' => (int) ($checklistDone[$lid] ?? 0),
                    'checklist_total' => (int) $checklistTotal,
                    'panel_provider' => $panelMatches[$lid] ?? null,
                ];
            }
        }

        $customerLeadData = [];
        if ($tab === 'customer' && $leads->isNotEmpty()) {
            $leadIds = $leads->pluck('id')->all();
            $histories = LeadTypeHistory::whereIn('lead_id', $leadIds)
                ->where('type', 'customer')
                ->currentFirst()
                ->get();
            $latestByLead = $histories->groupBy('lead_id')->map(fn ($group) => $group->first());

            // Fallback source of truth: bookings table (when history doesn't have booking_id yet)
            $latestBookingByLead = Booking::whereIn('lead_id', $leadIds)
                ->orderByDesc('created_at')
                ->get(['id', 'lead_id', 'readable_id'])
                ->groupBy('lead_id')
                ->map(fn ($group) => $group->first());

            $statusIds = [];
            $zoneIds = [];
            $categoryIds = [];
            $subCategoryIds = [];
            $cancelReasonIds = [];
            $bookingIds = [];
            foreach ($latestByLead as $h) {
                $d = is_array($h->data) ? $h->data : [];
                if (!empty($d['customer_lead_status_id'])) {
                    $statusIds[] = $d['customer_lead_status_id'];
                }
                if (!empty($d['zone_id'])) {
                    $zoneIds[] = $d['zone_id'];
                }
                if (!empty($d['service_category'])) {
                    $categoryIds[] = $d['service_category'];
                }
                if (!empty($d['service_subcategory'])) {
                    $subCategoryIds[] = $d['service_subcategory'];
                }
                if (!empty($d['cancellation_reason_id'])) {
                    $cancelReasonIds[] = $d['cancellation_reason_id'];
                }
                if (!empty($d['booking_id'])) {
                    $bookingIds[] = $d['booking_id'];
                }
            }
            $statuses = CustomerLeadStatus::whereIn('id', array_unique($statusIds))->get()->keyBy('id');
            $zones = Zone::withoutGlobalScopes()->whereIn('id', array_unique($zoneIds))->get()->keyBy('id');
            $categories = Category::withoutGlobalScopes()->whereIn('id', array_unique($categoryIds))->get()->keyBy('id');
            $subCategories = Category::withoutGlobalScopes()->ofType('sub')->whereIn('id', array_unique($subCategoryIds))->get()->keyBy('id');
            $cancelReasons = $cancelReasonIds !== []
                ? LeadCancellationReason::whereIn('id', array_unique($cancelReasonIds))->get()->keyBy('id')
                : collect();
            $bookings = $bookingIds !== []
                ? Booking::whereIn('id', array_unique($bookingIds))->get(['id', 'readable_id'])->keyBy('id')
                : collect();

            foreach ($leadIds as $lid) {
                $h = $latestByLead->get($lid);
                $d = ($h && is_array($h->data)) ? $h->data : [];
                $statusId = $d['customer_lead_status_id'] ?? null;
                $status = $statusId ? $statuses->get($statusId) : null;
                $zoneId = $d['zone_id'] ?? null;
                $categoryId = $d['service_category'] ?? null;
                $subCategoryId = $d['service_subcategory'] ?? null;
                $cancelReasonId = $d['cancellation_reason_id'] ?? null;
                $cancelReason = $cancelReasonId ? $cancelReasons->get($cancelReasonId) : null;
                $estAtFormatted = $this->formatEstimatedServiceAtForDisplay($d['estimated_service_at'] ?? null);

                $bookingId = $d['booking_id'] ?? null;
                $booking = $bookingId ? $bookings->get($bookingId) : null;
                if (!$booking) {
                    $booking = $latestBookingByLead->get($lid);
                }
                $customerLeadData[$lid] = [
                    'status_name' => $status?->name ?? '—',
                    'status_color' => $status && !empty($status->color) ? $status->color : '#0d6efd',
                    'status_base_type' => $status?->base_type ?? 'pending',
                    'zone_name' => $zoneId ? ($zones->get($zoneId)?->name ?? '—') : '—',
                    'category_name' => $categoryId ? ($categories->get($categoryId)?->name ?? '—') : '—',
                    'sub_category_name' => $subCategoryId ? ($subCategories->get($subCategoryId)?->name ?? '—') : '—',
                    'cancellation_reason' => $cancelReason?->name ?? '—',
                    'estimated_service_at' => $estAtFormatted,
                    'booking_id' => $booking?->id,
                    'booking_readable_id' => $booking?->readable_id,
                ];
            }
        }

        $reasonLeadData = [];
        if (in_array($tab, ['invalid', 'future_customer', 'future_provider'], true) && $leads->isNotEmpty()) {
            $leadIds = $leads->pluck('id')->all();
            $histories = LeadTypeHistory::whereIn('lead_id', $leadIds)
                ->where('type', $tab)
                ->currentFirst()
                ->get();
            $latestByLead = $histories->groupBy('lead_id')->map(fn ($group) => $group->first());
            if ($tab === 'invalid') {
                $reasonIds = $latestByLead->map(fn ($h) => is_array($h->data ?? null) ? ($h->data['invalid_reason_id'] ?? null) : null)->filter()->unique()->values()->all();
                $optionIds = $latestByLead->map(fn ($h) => is_array($h->data ?? null) ? ($h->data['invalid_reason_option_id'] ?? null) : null)->filter()->unique()->values()->all();
                $reasons = LeadInvalidReason::whereIn('id', $reasonIds)->get()->keyBy('id');
                $options = LeadReasonFollowupOption::where('reason_type', 'invalid_reason')->whereIn('id', $optionIds)->get()->keyBy('id');
                foreach ($leadIds as $lid) {
                    $h = $latestByLead->get($lid);
                    $reasonId = ($h && is_array($h->data ?? null)) ? ($h->data['invalid_reason_id'] ?? null) : null;
                    $optionId = ($h && is_array($h->data ?? null)) ? ($h->data['invalid_reason_option_id'] ?? null) : null;
                    $label = $reasonId ? ($reasons->get($reasonId)?->name ?? '—') : '—';
                    $optionName = $optionId ? ($options->get($optionId)?->name) : null;
                    $reasonLeadData[$lid] = $optionName ? ($label.' — '.$optionName) : $label;
                }
            } elseif ($tab === 'future_provider') {
                $reasonIds = $latestByLead->map(fn ($h) => is_array($h->data ?? null) ? ($h->data['future_provider_reason_id'] ?? null) : null)->filter()->unique()->values()->all();
                $optionIds = $latestByLead->map(fn ($h) => is_array($h->data ?? null) ? ($h->data['future_provider_reason_option_id'] ?? null) : null)->filter()->unique()->values()->all();
                $reasons = LeadFutureProviderReason::whereIn('id', $reasonIds)->get()->keyBy('id');
                $options = LeadReasonFollowupOption::where('reason_type', 'future_provider_reason')->whereIn('id', $optionIds)->get()->keyBy('id');
                foreach ($leadIds as $lid) {
                    $h = $latestByLead->get($lid);
                    $reasonId = ($h && is_array($h->data ?? null)) ? ($h->data['future_provider_reason_id'] ?? null) : null;
                    $optionId = ($h && is_array($h->data ?? null)) ? ($h->data['future_provider_reason_option_id'] ?? null) : null;
                    $label = $reasonId ? ($reasons->get($reasonId)?->name ?? '—') : '—';
                    $optionName = $optionId ? ($options->get($optionId)?->name) : null;
                    $reasonLeadData[$lid] = $optionName ? ($label.' — '.$optionName) : $label;
                }
            } else {
                $reasonIds = $latestByLead->map(fn ($h) => is_array($h->data ?? null) ? ($h->data['future_customer_reason_id'] ?? null) : null)->filter()->unique()->values()->all();
                $optionIds = $latestByLead->map(fn ($h) => is_array($h->data ?? null) ? ($h->data['future_customer_reason_option_id'] ?? null) : null)->filter()->unique()->values()->all();
                $reasons = LeadFutureCustomerReason::whereIn('id', $reasonIds)->get()->keyBy('id');
                $options = LeadFutureCustomerReasonOption::whereIn('id', $optionIds)->get()->keyBy('id');
                foreach ($leadIds as $lid) {
                    $h = $latestByLead->get($lid);
                    $reasonId = ($h && is_array($h->data ?? null)) ? ($h->data['future_customer_reason_id'] ?? null) : null;
                    $optionId = ($h && is_array($h->data ?? null)) ? ($h->data['future_customer_reason_option_id'] ?? null) : null;
                    $label = $reasonId ? ($reasons->get($reasonId)?->name ?? '—') : '—';
                    $optionName = $optionId ? ($options->get($optionId)?->name) : null;
                    $reasonLeadData[$lid] = $optionName ? ($label.' — '.$optionName) : $label;
                }
            }
        }

        $leadStatusMeta = [];
        $followupListMeta = [];
        $leadOtherPhones = [];
        if ($leads->isNotEmpty()) {
            $collection = $leads->getCollection();
            $leadStatusMeta = $this->buildLeadStatusMeta($collection);
            $followupListMeta = app(LeadFollowupService::class)->buildLeadFollowupListMeta($collection, $leadStatusMeta);
            $leadOtherPhones = app(\Modules\LeadManagement\Services\PartyPhoneDirectory::class)
                ->otherPhoneDisplaysForLeadIds($collection->pluck('id')->map(fn ($id) => (int) $id)->all());
            \Modules\WhatsAppModule\Support\LeadPhoneDisplay::warmup(
                $collection->pluck('phone_number')->merge(collect($leadOtherPhones)->flatten())
            );
        }

        if ($request->ajax() || $request->boolean('ajax')) {
            $handledByFilterSelections = count($handledByFilterIds) + ($filterHandledUnassigned ? 1 : 0);
            $filtersAppliedCount = count($sourceIds) + count($adSourceIds) + $handledByFilterSelections
                + (!empty($dateFrom) && !empty($dateTo) ? 1 : 0);
            if ($leadStatusFilter !== 'all') {
                $filtersAppliedCount += 1;
            }
            if (in_array($tab, ['all', 'unknown', 'customer', 'provider'], true) && !empty($followupFrom) && !empty($followupTo)) {
                $filtersAppliedCount += 1;
            }
            if ($tab === 'provider') {
                $filtersAppliedCount += count($filterStatusIds) + count($filterDistrictIds) + count($filterZoneIds) + count($filterCategoryIds) + count($leadTemperatures);
            }
            if ($tab === 'customer') {
                $filtersAppliedCount += count($filterCustomerStatusIds) + count($filterCustomerZoneIds) + count($filterCustomerCategoryIds) + count($filterCustomerSubCategoryIds) + (!empty($estimatedDateFrom) && !empty($estimatedDateTo) ? 1 : 0) + count($leadTemperatures);
                if ($customerHasBooking !== 'all') {
                    $filtersAppliedCount += 1;
                }
            }
            if ($tab === 'future_customer' && $outboundEnquiryFilter !== 'all') {
                $filtersAppliedCount += 1;
            }
            $html = view('leadmanagement::admin.leads.partials._table', compact('leads', 'handledByNames', 'tab', 'providerLeadData', 'customerLeadData', 'reasonLeadData', 'leadStatusMeta', 'followupListMeta', 'leadOtherPhones'))->render();
            return response()->json([
                'html' => $html,
                'total' => $leads->total(),
                'filters_applied_count' => $filtersAppliedCount,
                'lead_tab_counts' => $leadTabCounts,
            ]);
        }

        $activeFollowupOptions = fn ($q) => $q->where('is_active', true);
        $invalidReasons = LeadInvalidReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->orderBy('name')->get();
        $futureCustomerReasons = LeadFutureCustomerReason::with(['options' => $activeFollowupOptions])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $futureProviderReasons = LeadFutureProviderReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->orderBy('name')->get();

        $zones = Zone::query()->ofStatus(1)->forAdminList()->orderBy('name')->get();
        $zoneTreeOptions = Zone::flatTreeOptionsForSelect($zones);
        $customerLeadAreas = CustomerLeadArea::where('is_active', true)->orderBy('name')->get();
        $leadCreateSubcategories = Category::withoutGlobalScopes()->ofType('sub')->where('is_active', 1)->get(['id', 'name', 'parent_id']);

        return view('leadmanagement::admin.leads.index', compact(
            'leads',
            'tab',
            'leadTabCounts',
            'handledByNames',
            'providerLeadData',
            'customerLeadData',
            'reasonLeadData',
            'leadStatusMeta',
            'followupListMeta',
            'leadOtherPhones',
            'filterSources',
            'filterAdSources',
            'filterEmployees',
            'filterProviderStatuses',
            'filterCustomerStatuses',
            'filterDistricts',
            'filterZones',
            'filterCategories',
            'filterSubCategories',
            'search',
            'sourceIds',
            'adSourceIds',
            'handledByInput',
            'leadStatusFilter',
            'filterStatusIds',
            'filterDistrictIds',
            'filterZoneIds',
            'filterCategoryIds',
            'filterCustomerStatusIds',
            'filterCustomerZoneIds',
            'filterCustomerCategoryIds',
            'filterCustomerSubCategoryIds',
            'estimatedDateFrom',
            'estimatedDateTo',
            'customerHasBooking',
            'leadTemperatures',
            'dateFrom',
            'dateTo',
            'followupFrom',
            'followupTo',
            'outboundEnquiryFilter',
            'outboundEnquiryCount',
            'invalidReasons',
            'futureCustomerReasons',
            'futureProviderReasons',
            'zoneTreeOptions',
            'customerLeadAreas',
            'leadCreateSubcategories'
        ));
    }

    /**
     * Base list query for admin leads: global filters plus provider/customer sub-filters when the corresponding flags are true.
     *
     * @param  string  $scopeTab  Tab whose rows are included ('all' = every lead_type).
     */
    protected function adminLeadListFilteredBaseQuery(
        string $scopeTab,
        string $search,
        array $sourceIds,
        array $adSourceIds,
        bool $filterHandledUnassigned,
        array $handledByFilterIds,
        ?string $dateFrom,
        ?string $dateTo,
        bool $hasProviderFilters,
        bool $hasCustomerFilters,
        array $filterStatusIds,
        array $filterDistrictIds,
        array $filterZoneIds,
        array $filterCategoryIds,
        array $filterCustomerStatusIds,
        array $filterCustomerZoneIds,
        array $filterCustomerCategoryIds,
        array $filterCustomerSubCategoryIds,
        ?string $estimatedDateFrom,
        ?string $estimatedDateTo,
        string $customerHasBooking = 'all',
        string $outboundEnquiryFilter = 'all',
        ?int $outboundEnquiryCount = null,
        ?string $followupFrom = null,
        ?string $followupTo = null,
        array $leadTemperatures = [],
        ?string $leadTemperatureScope = null
    ): Builder {
        $query = Lead::query()
            ->ofType($scopeTab === 'all' ? null : $scopeTab)
            ->when($search, function ($q) use ($search) {
                $relatedIds = app(\Modules\LeadManagement\Services\PartyPhoneDirectory::class)
                    ->relatedLeadIdsForSearch($search);
                $q->where(function ($sub) use ($search, $relatedIds) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', "%{$search}%")
                        ->orWhereRaw('CAST(id AS CHAR) LIKE ?', ['%' . $search . '%']);
                    if ($relatedIds !== []) {
                        $sub->orWhereIn('id', $relatedIds);
                    }
                });
            })
            ->when($sourceIds !== [], function ($q) use ($sourceIds) {
                $q->whereIn('source_id', $sourceIds);
            })
            ->when($adSourceIds !== [], function ($q) use ($adSourceIds) {
                $q->whereIn('ad_source_id', $adSourceIds);
            })
            ->when($filterHandledUnassigned || $handledByFilterIds !== [], function ($q) use ($filterHandledUnassigned, $handledByFilterIds) {
                if ($filterHandledUnassigned && $handledByFilterIds === []) {
                    $q->where(function ($sub) {
                        $sub->whereNull('handled_by')
                            ->orWhere('handled_by', '')
                            ->orWhere('handled_by', Lead::HANDLED_BY_AI);
                    });
                } elseif (!$filterHandledUnassigned && $handledByFilterIds !== []) {
                    $q->whereIn('handled_by', $handledByFilterIds);
                } elseif ($filterHandledUnassigned && $handledByFilterIds !== []) {
                    $q->where(function ($sub) use ($handledByFilterIds) {
                        $sub->where(function ($u) {
                            $u->whereNull('handled_by')
                                ->orWhere('handled_by', '')
                                ->orWhere('handled_by', Lead::HANDLED_BY_AI);
                        })->orWhereIn('handled_by', $handledByFilterIds);
                    });
                }
            })
            ->when($dateFrom && $dateTo, function ($q) use ($dateFrom, $dateTo) {
                $q->whereBetween('date_time_of_lead_received', [
                    $dateFrom . ' 00:00:00',
                    $dateTo . ' 23:59:59',
                ]);
            })
            ->when(
                in_array($scopeTab, ['all', 'unknown', 'customer', 'provider'], true) && $followupFrom && $followupTo,
                function ($q) use ($followupFrom, $followupTo) {
                    try {
                        $from = \Carbon\Carbon::parse(str_replace('T', ' ', $followupFrom));
                        $to = \Carbon\Carbon::parse(str_replace('T', ' ', $followupTo));
                        $q->whereNotNull('next_followup_at')
                            ->whereBetween('next_followup_at', [$from, $to]);
                    } catch (\Throwable $e) {
                        // Ignore invalid follow-up datetime values.
                    }
                }
            );

        if ($leadTemperatures !== [] && $leadTemperatureScope !== null && $scopeTab === $leadTemperatureScope) {
            $query->whereIn('lead_temperature', $leadTemperatures);
        }

        if ($hasProviderFilters && $scopeTab === 'provider') {
            $providerLeadIds = Lead::ofType('provider')->pluck('id')->all();
            if ($providerLeadIds !== []) {
                $histories = LeadTypeHistory::whereIn('lead_id', $providerLeadIds)
                    ->where('type', 'provider')
                    ->currentFirst()
                    ->get();
                $latestByLead = $histories->groupBy('lead_id')->map(fn ($group) => $group->first());
                $matchingLeadIds = $latestByLead->filter(function ($h) use ($filterStatusIds, $filterDistrictIds, $filterZoneIds, $filterCategoryIds) {
                    $d = is_array($h->data) ? $h->data : [];
                    if ($filterStatusIds !== [] && !in_array($d['provider_lead_status_id'] ?? null, $filterStatusIds)) {
                        return false;
                    }
                    if ($filterDistrictIds !== [] && !in_array($d['district_id'] ?? null, $filterDistrictIds)) {
                        return false;
                    }
                    if ($filterZoneIds !== []) {
                        $leadZones = $this->providerLeadZoneIdsFromData($d);
                        if ($leadZones === [] || empty(array_intersect($filterZoneIds, $leadZones))) {
                            return false;
                        }
                    }
                    if ($filterCategoryIds !== [] && !in_array($d['provider_service_category'] ?? null, $filterCategoryIds)) {
                        return false;
                    }

                    return true;
                })->keys()->all();
                $query->whereIn('id', $matchingLeadIds);
            }
        }

        if ($hasCustomerFilters && $scopeTab === 'customer') {
            $customerLeadIds = Lead::ofType('customer')->pluck('id')->all();
            if ($customerLeadIds !== []) {
                $histories = LeadTypeHistory::whereIn('lead_id', $customerLeadIds)
                    ->where('type', 'customer')
                    ->currentFirst()
                    ->get();
                $latestByLead = $histories->groupBy('lead_id')->map(fn ($group) => $group->first());
                $leadIdsWithBookingRow = Booking::whereIn('lead_id', $customerLeadIds)
                    ->pluck('lead_id')
                    ->unique()
                    ->values()
                    ->all();
                $hasHistoryFilters = $filterCustomerStatusIds !== []
                    || $filterCustomerZoneIds !== []
                    || $filterCustomerCategoryIds !== []
                    || $filterCustomerSubCategoryIds !== []
                    || ($estimatedDateFrom && $estimatedDateTo);
                $matchingLeadIds = [];

                foreach ($customerLeadIds as $leadId) {
                    $history = $latestByLead->get($leadId);
                    $d = $history && is_array($history->data) ? $history->data : null;

                    if ($hasHistoryFilters) {
                        if ($d === null) {
                            continue;
                        }
                        if ($filterCustomerStatusIds !== [] && !in_array($d['customer_lead_status_id'] ?? null, $filterCustomerStatusIds)) {
                            continue;
                        }
                        if ($filterCustomerZoneIds !== [] && !in_array($d['zone_id'] ?? null, $filterCustomerZoneIds)) {
                            continue;
                        }
                        if ($filterCustomerCategoryIds !== [] && !in_array($d['service_category'] ?? null, $filterCustomerCategoryIds)) {
                            continue;
                        }
                        if ($filterCustomerSubCategoryIds !== [] && !in_array($d['service_subcategory'] ?? null, $filterCustomerSubCategoryIds)) {
                            continue;
                        }
                        if ($estimatedDateFrom && $estimatedDateTo) {
                            $estAt = $d['estimated_service_at'] ?? null;
                            if (!$estAt) {
                                continue;
                            }
                            try {
                                $est = \Carbon\Carbon::parse($estAt);
                                $from = \Carbon\Carbon::parse($estimatedDateFrom)->startOfDay();
                                $to = \Carbon\Carbon::parse($estimatedDateTo)->endOfDay();
                                if ($est->lt($from) || $est->gt($to)) {
                                    continue;
                                }
                            } catch (\Throwable $e) {
                                continue;
                            }
                        }
                    }

                    if ($customerHasBooking !== 'all') {
                        $hasBooking = (is_array($d) && !empty($d['booking_id']))
                            || in_array($leadId, $leadIdsWithBookingRow, true);
                        if ($customerHasBooking === 'yes' && !$hasBooking) {
                            continue;
                        }
                        if ($customerHasBooking === 'no' && $hasBooking) {
                            continue;
                        }
                    }

                    $matchingLeadIds[] = $leadId;
                }

                $query->whereIn('id', $matchingLeadIds);
            }
        }

        if ($scopeTab === 'future_customer' && $outboundEnquiryFilter !== 'all') {
            match ($outboundEnquiryFilter) {
                'none' => $query->whereDoesntHave('outboundEnquiries'),
                'exact' => $query->has('outboundEnquiries', '=', $outboundEnquiryCount ?? 0),
                'min' => $query->has('outboundEnquiries', '>=', max(1, $outboundEnquiryCount ?? 1)),
                default => null,
            };
        }

        return $query;
    }

    protected function applyLeadOpenClosedFilterToQuery(Builder $query, string $leadStatusFilter): void
    {
        app(LeadOpenStatusService::class)->applyOpenClosedFilter($query, $leadStatusFilter);
    }

    /**
     * Per-tab totals with the same filters as the list (including open/closed).
     *
     * @return array<string, int>
     */
    protected function adminLeadListTabCountsFiltered(
        string $leadStatusFilter,
        string $search,
        array $sourceIds,
        array $adSourceIds,
        bool $filterHandledUnassigned,
        array $handledByFilterIds,
        ?string $dateFrom,
        ?string $dateTo,
        bool $hasProviderFilters,
        bool $hasCustomerFilters,
        array $filterStatusIds,
        array $filterDistrictIds,
        array $filterZoneIds,
        array $filterCategoryIds,
        array $filterCustomerStatusIds,
        array $filterCustomerZoneIds,
        array $filterCustomerCategoryIds,
        array $filterCustomerSubCategoryIds,
        ?string $estimatedDateFrom,
        ?string $estimatedDateTo,
        string $customerHasBooking = 'all',
        string $outboundEnquiryFilter = 'all',
        ?int $outboundEnquiryCount = null,
        ?string $followupFrom = null,
        ?string $followupTo = null,
        array $leadTemperatures = [],
        ?string $leadTemperatureScope = null
    ): array {
        $tabs = ['all', 'unknown', 'customer', 'future_customer', 'future_provider', 'provider', 'invalid'];
        $sharedFiltersOnly = $leadStatusFilter === 'all'
            && ! $hasProviderFilters
            && ! $hasCustomerFilters
            && $outboundEnquiryFilter === 'all'
            && $leadTemperatures === []
            && ! $followupFrom
            && ! $followupTo;

        if ($sharedFiltersOnly) {
            $byType = $this->adminLeadListFilteredBaseQuery(
                'all',
                $search,
                $sourceIds,
                $adSourceIds,
                $filterHandledUnassigned,
                $handledByFilterIds,
                $dateFrom,
                $dateTo,
                false,
                false,
                $filterStatusIds,
                $filterDistrictIds,
                $filterZoneIds,
                $filterCategoryIds,
                $filterCustomerStatusIds,
                $filterCustomerZoneIds,
                $filterCustomerCategoryIds,
                $filterCustomerSubCategoryIds,
                $estimatedDateFrom,
                $estimatedDateTo,
                $customerHasBooking,
                'all',
                null,
                null,
                null,
                [],
                null
            )
                ->select('lead_type')
                ->selectRaw('COUNT(*) as aggregate')
                ->groupBy('lead_type')
                ->pluck('aggregate', 'lead_type');

            $out = [];
            foreach ($tabs as $scopeTab) {
                if ($scopeTab === 'all') {
                    continue;
                }
                $out[$scopeTab] = (int) ($byType[$scopeTab] ?? 0);
            }
            $out['all'] = (int) $byType->sum();

            return $out;
        }

        $out = [];
        foreach ($tabs as $scopeTab) {
            $q = $this->adminLeadListFilteredBaseQuery(
                $scopeTab,
                $search,
                $sourceIds,
                $adSourceIds,
                $filterHandledUnassigned,
                $handledByFilterIds,
                $dateFrom,
                $dateTo,
                $hasProviderFilters,
                $hasCustomerFilters,
                $filterStatusIds,
                $filterDistrictIds,
                $filterZoneIds,
                $filterCategoryIds,
                $filterCustomerStatusIds,
                $filterCustomerZoneIds,
                $filterCustomerCategoryIds,
                $filterCustomerSubCategoryIds,
                $estimatedDateFrom,
                $estimatedDateTo,
                $customerHasBooking,
                $outboundEnquiryFilter,
                $outboundEnquiryCount,
                $followupFrom,
                $followupTo,
                $leadTemperatures,
                $leadTemperatureScope
            );
            $this->applyLeadOpenClosedFilterToQuery($q, $leadStatusFilter);
            $out[$scopeTab] = $q->count();
        }

        return $out;
    }

    /**
     * Open the Add Lead form prefilled from a WhatsApp provider request.
     */
    public function createFromWhatsAppProvider(Request $request, string $lead_id): View|RedirectResponse
    {
        return $this->leadCreateModalResponse($request, $this->whatsAppProviderLeadForm($request, $lead_id));
    }

    /**
     * Inside the Add Lead modal iframe, send redirects to the top window so flash messages survive.
     */
    protected function leadCreateModalResponse(Request $request, View|RedirectResponse $response): View|RedirectResponse
    {
        if ($response instanceof RedirectResponse && $request->boolean('in_modal')) {
            return view('leadmanagement::admin.leads.create-modal-redirect', ['url' => $response->getTargetUrl()]);
        }

        return $response;
    }

    protected function whatsAppProviderLeadForm(Request $request, string $lead_id): View|RedirectResponse
    {
        $channel = $this->whatsAppBookingChannel($request->query('channel'));

        return SocialInboxChannel::using($channel, function () use ($request, $lead_id, $channel) {
            $lifecycle = app(WhatsAppLeadLifecycleService::class);
            $providerLead = $this->openWhatsAppProviderLeadForLead($lead_id);
            if ($providerLead instanceof RedirectResponse) {
                return $providerLead;
            }

            $openId = $lifecycle->openLeadIdsForProviderLeads([$providerLead])[(string) $providerLead->lead_id] ?? null;
            if ($openId) {
                toastr()->info(translate('WhatsApp_provider_lead_open_lead_exists'));

                return redirect()->route('admin.lead.show', $openId);
            }

            $session = $request->session();
            if (! $session->has('_old_input')) {
                $session->now('_old_input', $lifecycle->leadFormPrefillForProviderLead($providerLead));
            }

            $zones = Zone::query()->ofStatus(1)->forAdminList()->orderBy('name')->get();

            return $this->create()->with([
                'whatsAppProviderLead' => $providerLead,
                'whatsAppProviderLeadChannel' => $channel,
                'zoneTreeOptions' => Zone::flatTreeOptionsForSelect($zones),
                'customerLeadAreas' => CustomerLeadArea::where('is_active', true)->orderBy('name')->get(),
                'districts' => District::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            ]);
        });
    }

    protected function openWhatsAppProviderLeadForLead(string $leadId): ProviderLead|RedirectResponse
    {
        $back = redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'leads']);
        $providerLead = ProviderLead::query()->where('lead_id', $leadId)->first();
        if (! $providerLead) {
            toastr()->error(translate('Not_found'));

            return $back;
        }
        if (! $providerLead->isAwaitingStaff()) {
            toastr()->error(translate('WhatsApp_provider_lead_not_allowed'));

            return $back;
        }

        return $providerLead;
    }

    /**
     * Staff override: open the create form prefilled for a new enquiry on this phone.
     */
    public function createForPhone(int $id): RedirectResponse
    {
        $lead = Lead::query()->findOrFail($id);

        return redirect()->route('admin.lead.create')->withInput([
            'name' => $lead->name,
            'phone_number' => $lead->phone_number,
            'lead_type' => Lead::TYPE_UNKNOWN,
            'source_id' => $lead->source_id,
            'remarks' => trim('New enquiry (staff). Previous lead #'.$lead->id),
        ]);
    }

    /**
     * Open the Add Lead form prefilled from a WhatsApp booking request.
     */
    public function createFromWhatsAppBooking(Request $request, string $booking_id): View|RedirectResponse
    {
        return $this->leadCreateModalResponse($request, $this->whatsAppBookingLeadForm($request, $booking_id));
    }

    protected function whatsAppBookingLeadForm(Request $request, string $booking_id): View|RedirectResponse
    {
        $channel = $this->whatsAppBookingChannel($request->query('channel'));

        return SocialInboxChannel::using($channel, function () use ($request, $booking_id, $channel) {
            $lifecycle = app(WhatsAppLeadLifecycleService::class);
            $booking = $this->openWhatsAppBookingForLead($booking_id);
            if ($booking instanceof RedirectResponse) {
                return $booking;
            }

            $openId = $lifecycle->openLeadIdsForBookings([$booking])[(int) $booking->id] ?? null;
            if ($openId) {
                toastr()->info(translate('WhatsApp_booking_open_lead_exists'));

                return redirect()->route('admin.lead.show', $openId);
            }

            $session = $request->session();
            if (! $session->has('_old_input')) {
                $session->now('_old_input', $lifecycle->leadFormPrefillForBooking($booking));
            }

            $zones = Zone::query()->ofStatus(1)->forAdminList()->orderBy('name')->get();

            return $this->create()->with([
                'whatsAppBooking' => $booking,
                'whatsAppBookingChannel' => $channel,
                'zoneTreeOptions' => Zone::flatTreeOptionsForSelect($zones),
                'customerLeadAreas' => CustomerLeadArea::where('is_active', true)->orderBy('name')->get(),
            ]);
        });
    }

    protected function whatsAppBookingChannel(mixed $channel): string
    {
        $channel = is_string($channel) ? $channel : '';

        return SocialInboxChannel::isValid($channel) ? $channel : SocialInboxChannel::WHATSAPP;
    }

    protected function openWhatsAppBookingForLead(string $bookingId): WhatsAppBooking|RedirectResponse
    {
        $back = redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'bookings']);
        $booking = WhatsAppBooking::query()->where('booking_id', $bookingId)->first();
        if (! $booking) {
            toastr()->error(translate('Not_found'));

            return $back;
        }
        if (trim((string) ($booking->system_booking_id ?? '')) !== ''
            || (string) ($booking->status ?? '') === WhatsAppBooking::STATUS_CANCELLED) {
            toastr()->error(translate('WhatsApp_booking_lead_not_allowed'));

            return $back;
        }

        return $booking;
    }

    public function create(): View
    {
        $sources = Source::active()->orderBy('name')->get();
        $adSources = AdSource::active()->orderBy('name')->get();
        $employees = User::whereIn('user_type', ['super-admin', 'admin-employee'])
            ->ofStatus(1)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);
        $currentEmployeeId = Auth::id();
        $activeFollowupOptions = fn ($q) => $q->where('is_active', true);
        $invalidReasons = LeadInvalidReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->orderBy('name')->get();
        $futureCustomerReasons = LeadFutureCustomerReason::with(['options' => $activeFollowupOptions])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $futureProviderReasons = LeadFutureProviderReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->orderBy('name')->get();

        $zones = Zone::query()->ofStatus(1)->forAdminList()->orderBy('name')->get();
        $zoneTreeOptions = Zone::flatTreeOptionsForSelect($zones);
        $customerLeadAreas = CustomerLeadArea::where('is_active', true)->orderBy('name')->get();
        $leadCreateSubcategories = Category::withoutGlobalScopes()->ofType('sub')->where('is_active', 1)->get(['id', 'name', 'parent_id']);

        return view('leadmanagement::admin.leads.create', compact('sources', 'adSources', 'employees', 'currentEmployeeId', 'invalidReasons', 'futureCustomerReasons', 'futureProviderReasons', 'zoneTreeOptions', 'customerLeadAreas', 'leadCreateSubcategories'));
    }

    /**
     * JSON: open leads (same definition as {@see LeadOpenStatusService}) matching the given phone, for duplicate hints on create.
     */
    public function openLeadsByPhone(Request $request): JsonResponse
    {
        $phone = trim((string) $request->query('phone', ''));
        if ($phone === '') {
            return response()->json(['leads' => []]);
        }

        $last10 = $this->digitsLast10($phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        $query = Lead::query()
            ->whereIn('lead_type', [Lead::TYPE_UNKNOWN, Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER])
            ->orderByDesc('id')
            ->limit(50);

        if ($last10 !== null) {
            $query->where('phone_number', 'like', '%' . $last10);
        } elseif (strlen($digits) >= 4) {
            $query->where('phone_number', 'like', '%' . $digits . '%');
        } else {
            return response()->json(['leads' => []]);
        }

        $candidates = $query->get(['id', 'name', 'phone_number', 'lead_type', 'created_at']);
        $meta = $this->buildLeadStatusMeta($candidates);
        $typeLabels = Lead::leadTypes();

        $openLeads = $candidates->filter(function (Lead $lead) use ($meta) {
            return ($meta[$lead->id]['is_open'] ?? false) === true;
        })->take(25)->values();

        return response()->json([
            'leads' => $openLeads->map(function (Lead $lead) use ($typeLabels) {
                $typeKey = $typeLabels[$lead->lead_type] ?? $lead->lead_type;

                return [
                    'id' => $lead->id,
                    'name' => $lead->name ?? '—',
                    'phone_number' => \Modules\WhatsAppModule\Support\LeadPhoneDisplay::format($lead->phone_number),
                    'lead_type' => $lead->lead_type,
                    'lead_type_label' => translate($typeKey),
                    'created_at' => $lead->created_at?->format('d M Y, h:i a'),
                    'url' => route('admin.lead.show', $lead->id),
                ];
            }),
        ]);
    }

    public function store(Request $request): View|RedirectResponse
    {
        if (! $request->boolean('in_modal')) {
            return $this->storeFromRequest($request);
        }

        try {
            return $this->leadCreateModalResponse($request, $this->storeFromRequest($request));
        } catch (\Illuminate\Validation\ValidationException $e) {
            $back = $this->leadCreateModalUrl($request);
            if ($back === null) {
                throw $e;
            }

            return redirect($back)->withErrors($e->errors())->withInput($request->except(['_token', 'in_modal']));
        }
    }

    protected function leadCreateModalUrl(Request $request): ?string
    {
        $bookingId = $request->input('whatsapp_booking_id');
        if (is_string($bookingId) && trim($bookingId) !== '') {
            return route('admin.lead.create-from-whatsapp-booking', [
                'booking_id' => trim($bookingId),
                'channel' => $this->whatsAppBookingChannel($request->input('whatsapp_booking_channel')),
                'in_modal' => 1,
            ]);
        }

        $providerLeadId = $request->input('whatsapp_provider_lead_id');
        if (is_string($providerLeadId) && trim($providerLeadId) !== '') {
            return route('admin.lead.create-from-whatsapp-provider', [
                'lead_id' => trim($providerLeadId),
                'channel' => $this->whatsAppBookingChannel($request->input('whatsapp_provider_lead_channel')),
                'in_modal' => 1,
            ]);
        }

        return null;
    }

    protected function storeFromRequest(Request $request): RedirectResponse
    {
        $providerLeadId = $request->input('whatsapp_provider_lead_id');
        if (is_string($providerLeadId) && trim($providerLeadId) !== '') {
            $channel = $this->whatsAppBookingChannel($request->input('whatsapp_provider_lead_channel'));

            return SocialInboxChannel::using($channel, function () use ($request, $providerLeadId, $channel) {
                $providerLead = $this->openWhatsAppProviderLeadForLead(trim($providerLeadId));
                if ($providerLead instanceof RedirectResponse) {
                    return $providerLead;
                }

                $lock = \Illuminate\Support\Facades\Cache::lock('whatsapp_provider_lead_create_lead:'.$providerLead->phone, 30);
                if (! $lock->get()) {
                    toastr()->warning(translate('WhatsApp_booking_lead_in_progress'));

                    return redirect()->route('admin.whatsapp.conversations.index', ['channel' => $channel, 'tab' => 'leads']);
                }

                try {
                    $providerLead = $this->openWhatsAppProviderLeadForLead(trim($providerLeadId));
                    if ($providerLead instanceof RedirectResponse) {
                        return $providerLead;
                    }
                    $lifecycle = app(WhatsAppLeadLifecycleService::class);
                    $openId = $lifecycle->openLeadIdsForProviderLeads([$providerLead])[(string) $providerLead->lead_id] ?? null;
                    $openLead = $openId ? Lead::query()->find($openId) : null;
                    if ($openLead) {
                        $lifecycle->markProviderLeadHandled($providerLead, $openLead);
                        toastr()->info(translate('WhatsApp_provider_lead_linked'));

                        return redirect()->route('admin.lead.show', $openLead->id);
                    }

                    return $this->storeLead($request, null, $providerLead);
                } finally {
                    $lock->release();
                }
            });
        }

        $bookingId = $request->input('whatsapp_booking_id');
        if (! is_string($bookingId) || trim($bookingId) === '') {
            return $this->storeLead($request);
        }

        $channel = $this->whatsAppBookingChannel($request->input('whatsapp_booking_channel'));

        return SocialInboxChannel::using($channel, function () use ($request, $bookingId, $channel) {
            $booking = $this->openWhatsAppBookingForLead(trim($bookingId));
            if ($booking instanceof RedirectResponse) {
                return $booking;
            }

            $lock = \Illuminate\Support\Facades\Cache::lock('whatsapp_booking_create_lead:'.$booking->phone, 30);
            if (! $lock->get()) {
                toastr()->warning(translate('WhatsApp_booking_lead_in_progress'));

                return redirect()->route('admin.whatsapp.conversations.index', ['channel' => $channel, 'tab' => 'bookings']);
            }

            try {
                $booking = $booking->fresh() ?? $booking;
                $lifecycle = app(WhatsAppLeadLifecycleService::class);
                $openId = $lifecycle->openLeadIdsForBookings([$booking])[(int) $booking->id] ?? null;
                if ($openId) {
                    $lifecycle->createLeadForBooking($booking, true);
                    \Illuminate\Support\Facades\Cache::forget('whatsapp_bookings_page1_v3');
                    toastr()->info(translate('WhatsApp_booking_lead_linked'));

                    return redirect()->route('admin.lead.show', $openId);
                }

                return $this->storeLead($request, $booking);
            } finally {
                $lock->release();
            }
        });
    }

    protected function storeLead(Request $request, ?WhatsAppBooking $whatsAppBooking = null, ?ProviderLead $whatsAppProviderLead = null): RedirectResponse
    {
        if (in_array($request->input('lead_type'), [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true) && ! $request->filled('lead_temperature')) {
            $request->merge(['lead_temperature' => Lead::TEMPERATURE_WARM]);
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'phone_number' => 'required|string|max:32',
            'source_id' => 'nullable|exists:sources,id',
            'initial_call_recording' => voice_recording_file_rules(),
            'contact_proof' => 'nullable|file|max:10240',
            'contact_proof_channel' => 'nullable|string|max:32',
            'contact_proof_account' => 'nullable|string|max:100',
            'lead_type' => 'required|in:unknown,customer,provider,invalid,future_customer,future_provider',
            'lead_temperature' => 'nullable|required_if:lead_type,customer,provider|in:'.implode(',', Lead::TEMPERATURES),
            'date_time_of_lead_received' => 'nullable|date',
            'ad_source_id' => 'nullable|exists:adsources,id',
            'handled_by' => 'nullable|string|max:64',
            'remarks' => 'nullable|string|max:1000',
            'next_followup_at' => ['nullable', 'date', 'after:now'],
            'invalid_reason_id' => 'nullable|required_if:lead_type,invalid|exists:lead_invalid_reasons,id',
            'invalid_reason_option_id' => 'nullable|integer',
            'invalid_remarks' => 'nullable|string|max:1000',
            'future_customer_reason_id' => 'nullable|required_if:lead_type,future_customer|exists:lead_future_customer_reasons,id',
            'future_customer_reason_option_id' => 'nullable|string|max:255',
            'future_customer_remarks' => 'nullable|string|max:1000',
            'future_provider_reason_id' => 'nullable|required_if:lead_type,future_provider|exists:lead_future_provider_reasons,id',
            'future_provider_reason_option_id' => 'nullable|integer',
            'future_provider_remarks' => 'nullable|string|max:1000',
        ]);

        $customerDetails = [];
        $customerUrgency = null;
        if ($validated['lead_type'] === Lead::TYPE_CUSTOMER) {
            $customerDetails = $request->validate([
                'zone_id' => 'nullable|exists:zones,id',
                'area_id' => 'nullable|string|max:255',
                'service_category' => 'nullable|exists:categories,id',
                'service_subcategory' => 'nullable|exists:categories,id',
                'service_name' => 'nullable|exists:services,id',
                'variant_key' => 'nullable|string|max:255',
                'service_description' => 'nullable|string|max:1000',
                'estimated_service_at' => 'nullable|date',
                'estimated_service_value' => 'nullable|numeric|min:0|max:99999999',
                'urgency' => 'nullable|in:'.implode(',', array_keys(\Modules\LeadManagement\Support\LeadProgressCatalog::URGENCY)),
            ]);
            $customerUrgency = $customerDetails['urgency'] ?? null;
            unset($customerDetails['urgency']);
            $filled = app(\Modules\LeadManagement\Services\LeadCreateJobFillService::class)->completeWithAi(
                $customerDetails,
                $validated['remarks'] ?? null,
                is_string($customerUrgency) ? $customerUrgency : null
            );
            $customerDetails = $filled['details'];
            $customerDetails['service_description'] = app(\Modules\LeadManagement\Services\LeadCreateJobFillService::class)
                ->cleanJobText($customerDetails['service_description'] ?? null);
            $customerUrgency = $filled['urgency'];
            $customerDetails['area_id'] = $this->resolveAreaId($customerDetails['area_id'] ?? null, $customerDetails['zone_id'] ?? null);
            if (isset($customerDetails['estimated_service_value'])) {
                $customerDetails['estimated_service_value'] = round((float) $customerDetails['estimated_service_value'], 2);
            }
            $customerDetails = array_filter($customerDetails, fn ($value) => $value !== null && $value !== '');
        }

        $providerDetails = [];
        if ($whatsAppProviderLead && $validated['lead_type'] === Lead::TYPE_PROVIDER) {
            $providerDetails = $request->validate([
                'district_id' => 'nullable|exists:districts,id',
                'full_address' => 'nullable|string|max:1000',
                'service_areas' => 'nullable|string|max:1000',
                'zone_ids' => 'nullable|array',
                'zone_ids.*' => 'uuid|exists:zones,id',
                'provider_service_category' => 'nullable|exists:categories,id',
                'provider_service_subcategory' => 'nullable|exists:categories,id',
                'provider_service_details' => 'nullable|string|max:1000',
                'area_id' => 'nullable|string|max:255',
            ]);
            $zoneIds = array_values(array_unique(array_filter((array) ($providerDetails['zone_ids'] ?? []))));
            $providerDetails['area_id'] = $this->resolveAreaId($providerDetails['area_id'] ?? null, $zoneIds[0] ?? null);
            $providerDetails['zone_ids'] = $zoneIds;
            $providerDetails['zone_id'] = $zoneIds[0] ?? null;
            $providerDetails = array_filter($providerDetails, fn ($value) => $value !== null && $value !== '' && $value !== []);
        }

        $invalidHistoryData = null;
        if ($validated['lead_type'] === Lead::TYPE_INVALID) {
            $invalidHistoryData = $this->applyFollowupOption(
                [
                    'invalid_reason_id' => $validated['invalid_reason_id'],
                    'invalid_remarks' => $validated['invalid_remarks'] ?? null,
                ],
                'invalid_reason',
                'invalid_reason_id',
                'invalid_reason_option_id',
                $validated['invalid_reason_option_id'] ?? null
            );
            unset($validated['invalid_reason_id'], $validated['invalid_reason_option_id'], $validated['invalid_remarks']);
        } else {
            unset($validated['invalid_reason_id'], $validated['invalid_reason_option_id'], $validated['invalid_remarks']);
        }

        $futureCustomerHistoryData = null;
        if ($validated['lead_type'] === Lead::TYPE_FUTURE_CUSTOMER) {
            $futureCustomerHistoryData = [
                'future_customer_reason_id' => $validated['future_customer_reason_id'],
                'future_customer_remarks' => $validated['future_customer_remarks'] ?? null,
            ];
            $optionId = $this->resolveFutureCustomerOptionId(
                (int) $validated['future_customer_reason_id'],
                $validated['future_customer_reason_option_id'] ?? null
            );
            if ($optionId) {
                $futureCustomerHistoryData['future_customer_reason_option_id'] = $optionId;
            }
            unset($validated['future_customer_reason_id'], $validated['future_customer_reason_option_id'], $validated['future_customer_remarks']);
        } else {
            unset($validated['future_customer_reason_id'], $validated['future_customer_reason_option_id'], $validated['future_customer_remarks']);
        }

        $futureProviderHistoryData = null;
        if ($validated['lead_type'] === Lead::TYPE_FUTURE_PROVIDER) {
            $futureProviderHistoryData = $this->applyFollowupOption(
                [
                    'future_provider_reason_id' => $validated['future_provider_reason_id'],
                    'future_provider_remarks' => $validated['future_provider_remarks'] ?? null,
                ],
                'future_provider_reason',
                'future_provider_reason_id',
                'future_provider_reason_option_id',
                $validated['future_provider_reason_option_id'] ?? null
            );
            unset($validated['future_provider_reason_id'], $validated['future_provider_reason_option_id'], $validated['future_provider_remarks']);
        } else {
            unset($validated['future_provider_reason_id'], $validated['future_provider_reason_option_id'], $validated['future_provider_remarks']);
        }

        if (in_array($validated['lead_type'], [Lead::TYPE_UNKNOWN, Lead::TYPE_CUSTOMER, Lead::TYPE_INVALID, Lead::TYPE_FUTURE_CUSTOMER], true)) {
            $createRemarks = match ($validated['lead_type']) {
                Lead::TYPE_INVALID => $invalidHistoryData['invalid_remarks'] ?? null,
                Lead::TYPE_FUTURE_CUSTOMER => $futureCustomerHistoryData['future_customer_remarks'] ?? null,
                default => null,
            };
            if (in_array($validated['lead_type'], [Lead::TYPE_INVALID, Lead::TYPE_FUTURE_CUSTOMER], true)
                && ($remarkError = \Modules\LeadManagement\Support\LeadProgressCatalog::remarkError($createRemarks, (int) config('leadmanagement.progress.min_remark_chars', 20)))) {
                return redirect()->back()->withInput()->withErrors([
                    $validated['lead_type'] === Lead::TYPE_INVALID ? 'invalid_remarks' : 'future_customer_remarks' => $remarkError,
                ]);
            }
        }

        $followupService = app(LeadFollowupService::class);
        if ($followupService->leadTypeRequiresMandatoryFollowup($validated['lead_type'])) {
            $validated['next_followup_at'] = $followupService->defaultNextFollowupAt();
        } elseif ($validated['lead_type'] === Lead::TYPE_FUTURE_CUSTOMER) {
            $validated['next_followup_at'] = $request->validate(['next_followup_at' => 'required|date|after:now'])['next_followup_at'];
        } else {
            $validated['next_followup_at'] = null;
        }

        unset($validated['initial_call_recording']);

        $name = isset($validated['name']) ? trim((string) $validated['name']) : '';
        $validated['name'] = $name !== '' ? $name : null;
        if (! in_array($validated['lead_type'], [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true)) {
            $validated['lead_temperature'] = null;
        }
        $validated['created_by'] = Auth::id();
        if ($request->hasFile('initial_call_recording')) {
            $recording = $request->file('initial_call_recording');
            $extension = $recording->getClientOriginalExtension() ?: 'webm';
            $storedName = file_uploader('lead-initial-calls/', $extension, $recording);
            if ($storedName === 'def.png') {
                return redirect()->back()->withInput()->withErrors(['initial_call_recording' => translate('Failed_to_upload_voice_recording')]);
            }
            $validated['initial_call_recording_path'] = $storedName;
            $validated['initial_call_recording_disk'] = getDisk();
            $validated['initial_call_recording_mime'] = $recording->getMimeType();
            $validated['initial_call_recording_original_name'] = $recording->getClientOriginalName();
        }
        $lead = Lead::create($validated);
        if ($request->hasFile('contact_proof')) {
            $proof = $request->file('contact_proof');
            $ext = strtolower($proof->getClientOriginalExtension() ?: 'bin');
            $name = now()->toDateString().'-'.\Illuminate\Support\Str::uuid().'.'.preg_replace('/[^a-z0-9]/', '', $ext);
            $disk = getDisk();
            \Illuminate\Support\Facades\Storage::disk($disk)->put(\App\Support\StoragePathPrefix::apply('lead-proofs/'.$name), file_get_contents($proof->getRealPath()));
            \Modules\LeadManagement\Entities\LeadContactProof::query()->create([
                'lead_id' => $lead->id,
                'channel' => $request->input('contact_proof_channel', 'other'),
                'account' => trim((string) $request->input('contact_proof_account', $lead->phone_number)),
                'disk' => $disk,
                'path' => $name,
                'mime' => $proof->getMimeType(),
                'original_name' => mb_substr($proof->getClientOriginalName(), 0, 200),
                'created_by' => Auth::id(),
            ]);
        }

        $autoHuntingStarted = false;
        if ($lead->lead_type === Lead::TYPE_CUSTOMER) {
            $customerPayload = array_merge([
                'customer_lead_status_id' => CustomerLeadStatus::defaultPendingStatusId(),
                'booking_status' => 'pending',
                'lead_temperature' => $lead->lead_temperature,
            ], $customerDetails);
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => Lead::TYPE_CUSTOMER,
                'data' => $customerPayload,
                'created_by' => Auth::id(),
            ]);
            try {
                $progressService = app(\Modules\LeadManagement\Services\LeadProgressService::class);
                $progress = $progressService->ensure($lead);
                if ($progress && $customerUrgency) {
                    $progress->urgency = $customerUrgency;
                    $progress->save();
                }
                $autoHuntingStarted = app(LeadHuntingBoardService::class)->autoStartHuntingIfEligible(
                    $lead->fresh(),
                    false,
                    $customerPayload
                );
                if ($progress) {
                    $progressService->autoAdvance($lead->fresh(), $progress->fresh());
                }
            } catch (\Throwable $e) {
                report($e);
            }
        } elseif ($lead->lead_type === Lead::TYPE_PROVIDER) {
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => Lead::TYPE_PROVIDER,
                'data' => array_merge([
                    'provider_lead_status_id' => ProviderLeadStatus::defaultPendingStatusId(),
                    'lead_temperature' => $lead->lead_temperature,
                ], $providerDetails),
                'created_by' => Auth::id(),
            ]);
        } elseif ($lead->lead_type === Lead::TYPE_INVALID && $invalidHistoryData !== null) {
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => Lead::TYPE_INVALID,
                'data' => $invalidHistoryData,
                'created_by' => Auth::id(),
            ]);
        } elseif ($lead->lead_type === Lead::TYPE_FUTURE_CUSTOMER && $futureCustomerHistoryData !== null) {
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => Lead::TYPE_FUTURE_CUSTOMER,
                'data' => $futureCustomerHistoryData,
                'created_by' => Auth::id(),
            ]);
        } elseif ($lead->lead_type === Lead::TYPE_FUTURE_PROVIDER && $futureProviderHistoryData !== null) {
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => Lead::TYPE_FUTURE_PROVIDER,
                'data' => $futureProviderHistoryData,
                'created_by' => Auth::id(),
            ]);
        }

        $addedByUser = Auth::user();
        $addedByName = $addedByUser
            ? (trim(($addedByUser->first_name ?? '') . ' ' . ($addedByUser->last_name ?? '')) ?: $addedByUser->email)
            : '—';
        $addedAt = $lead->created_at?->format('d F Y h:i a') ?? now()->format('d F Y h:i a');

        LeadChangeLog::create([
            'lead_id' => $lead->id,
            'changed_by' => Auth::id(),
            'changes' => [
                'lead_added' => [
                    'label' => 'Lead_Added',
                    'old' => '—',
                    'new' => translate('Added_by') . ' ' . $addedByName . ' ' . translate('on') . ' ' . $addedAt,
                ],
            ],
        ]);

        if (Lead::assigneeIsHuman($lead->handled_by ?? null)) {
            app(StaffActivityLogger::class)->logLeadAssigned(
                (string) $lead->handled_by,
                $lead->id,
                null,
                Auth::id() ? (string) Auth::id() : null,
                ['source' => 'lead_create']
            );
        }

        if ($whatsAppBooking) {
            $whatsAppBooking->lead_id = $lead->id;
            $whatsAppBooking->save();
            \Illuminate\Support\Facades\Cache::forget('whatsapp_bookings_page1_v3');
        }
        if ($whatsAppProviderLead) {
            app(WhatsAppLeadLifecycleService::class)->markProviderLeadHandled($whatsAppProviderLead, $lead, false);
        }

        if (function_exists('admin_inbox_notify_lead_created')) {
            admin_inbox_notify_lead_created($lead);
        }

        app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());

        if ($whatsAppBooking) {
            toastr()->success(translate('WhatsApp_booking_lead_created'));

            return redirect()->route('admin.lead.show', $lead->id);
        }
        if ($whatsAppProviderLead) {
            toastr()->success(translate('WhatsApp_provider_lead_created'));

            return redirect()->route('admin.lead.show', $lead->id);
        }

        toastr()->success(translate(
            $autoHuntingStarted
                ? 'Customer_lead_updated_and_hunting_started'
                : 'Lead created successfully'
        ));

        if ($lead->lead_type === Lead::TYPE_CUSTOMER) {
            return redirect()->route('admin.lead.show', $lead->id);
        }

        return redirect()->route('admin.lead.index');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);

        $rules = [
            'name' => 'sometimes|nullable|string|max:255',
            'phone_number' => 'sometimes|required|string|max:32',
            'source_id' => 'sometimes|nullable|exists:sources,id',
            'lead_type' => 'sometimes|required|in:unknown,customer,provider,invalid,future_customer,future_provider',
            'date_time_of_lead_received' => 'sometimes|nullable|date',
            'ad_source_id' => 'sometimes|nullable|exists:adsources,id',
            'handled_by' => 'sometimes|nullable|string|max:64',
            'remarks' => 'sometimes|nullable|string|max:1000',
            'initial_call_recording' => voice_recording_file_rules(),
            'next_followup_at' => [
                Rule::requiredIf(fn () => $this->leadRequiresMandatoryFollowup($lead)),
                'sometimes',
                'nullable',
                'date',
                'after:now',
            ],
        ];

        $validated = $request->validate($rules, [
            'next_followup_at.after' => translate('Reschedule_date_must_be_in_the_future'),
            'initial_call_recording.mimetypes' => translate('Please_upload_a_valid_audio_recording'),
            'late_followup_reason.required' => translate('Late_reschedule_reason_required'),
            'late_followup_reason.min' => translate('Late_reschedule_reason_required'),
        ]);

        $previousDue = $lead->next_followup_at;
        $movingOverdueDue = $previousDue
            && $previousDue->isPast()
            && array_key_exists('next_followup_at', $validated)
            && $this->followupTimesDiffer($previousDue, $validated['next_followup_at'] ?? null);
        if ($movingOverdueDue) {
            $lateReason = trim((string) $request->input('late_followup_reason', $request->input('remarks', '')));
            if (mb_strlen($lateReason) < 12) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['late_followup_reason' => translate('Late_reschedule_reason_required')]);
            }
            $request->merge(['late_followup_reason' => $lateReason]);
        }

        if ($request->hasFile('initial_call_recording')) {
            $recording = $request->file('initial_call_recording');
            $extension = $recording->getClientOriginalExtension() ?: 'webm';
            $storedName = file_uploader('lead-initial-calls/', $extension, $recording);

            if ($storedName === 'def.png') {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['initial_call_recording' => translate('Failed_to_upload_voice_recording')]);
            }

            $validated['initial_call_recording_path'] = $storedName;
            $validated['initial_call_recording_disk'] = getDisk();
            $validated['initial_call_recording_mime'] = $recording->getMimeType();
            $validated['initial_call_recording_original_name'] = $recording->getClientOriginalName();
            $validated['initial_call_recording_transcript'] = null;
            $validated['initial_call_recording_summary'] = null;
            $validated['initial_call_recording_transcribed_at'] = null;
            unset($validated['initial_call_recording']);
        }

        if (array_key_exists('name', $validated)) {
            $trimmedName = trim((string) ($validated['name'] ?? ''));
            $validated['name'] = $trimmedName !== '' ? $trimmedName : null;
        }

        if (empty($validated)) {
            $url = route('admin.lead.show', $lead->id);
            if ($request->boolean('in_modal')) {
                $url .= '?in_modal=1';
            }
            return redirect($url);
        }

        $appliedAssignGrace = false;
        if (array_key_exists('handled_by', $validated) && ! array_key_exists('next_followup_at', $validated)) {
            $graceLead = clone $lead;
            if (app(LeadFollowupService::class)->applyFirstHumanAssignFollowupGrace(
                $graceLead,
                $lead->handled_by,
                $validated['handled_by'] ?? null
            )) {
                $validated['next_followup_at'] = $graceLead->next_followup_at;
                $appliedAssignGrace = true;
            }
        }

        $followupService = app(LeadFollowupService::class);
        if (! $followupService->leadAllowsPendingFollowup($lead)) {
            unset($validated['next_followup_at'], $validated['next_followup_reason']);
        } else {
            $pendingLead = clone $lead;
            if (array_key_exists('lead_type', $validated)) {
                $pendingLead->lead_type = $validated['lead_type'];
            }
            $nextDue = array_key_exists('next_followup_at', $validated)
                ? ($validated['next_followup_at'] ?? null)
                : $lead->next_followup_at;
            if ($pendingLead->lead_type !== Lead::TYPE_FUTURE_CUSTOMER
                && $followupService->leadAllowsPendingFollowup($pendingLead)
                && empty($nextDue)) {
                return redirect()->back()->withInput()->withErrors([
                    'next_followup_at' => translate('Next_follow_up_date_is_required'),
                ]);
            }
        }

        $keys = array_keys($validated);
        $oldValues = $lead->only($keys);

        // Moving an overdue pending due (without take/reschedule UI) must keep the late mark.
        if (! $appliedAssignGrace && array_key_exists('next_followup_at', $validated)) {
            $this->recordLeadPendingDueMoveAsLateRescheduleIfMissed(
                $lead,
                $oldValues['next_followup_at'] ?? $lead->next_followup_at,
                $validated['next_followup_at'] ?? null
            );
        }

        $lead->update($validated);

        $changes = $this->buildLeadChangeDiff($oldValues, $validated);
        app(LeadChangeLogService::class)->record($lead->id, $changes);
        $followupService->clearPendingFollowupIfClosed($lead->fresh() ?? $lead);

        if (array_key_exists('handled_by', $validated)) {
            $oldHandler = $oldValues['handled_by'] ?? null;
            $newHandler = $validated['handled_by'] ?? null;
            if (Lead::assigneeIsHuman($newHandler) && (string) ($oldHandler ?? '') !== (string) $newHandler) {
                app(StaffActivityLogger::class)->logLeadAssigned(
                    (string) $newHandler,
                    $lead->id,
                    $oldHandler !== null ? (string) $oldHandler : null,
                    Auth::id() ? (string) Auth::id() : null,
                    ['source' => 'lead_update']
                );
            }
        }

        app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());

        toastr()->success(translate('Lead_updated_successfully'));

        $url = route('admin.lead.show', $lead->id);
        if ($request->boolean('in_modal')) {
            $url .= '?in_modal=1';
        }
        return redirect($url);
    }

    /**
     * Zone UUIDs stored on provider lead history (supports legacy single zone_id).
     *
     * @return array<int, string>
     */
    protected function providerLeadZoneIdsFromData(array $data): array
    {
        if (!empty($data['zone_ids']) && is_array($data['zone_ids'])) {
            return array_values(array_unique(array_filter(array_map('strval', $data['zone_ids']))));
        }
        if (!empty($data['zone_id'])) {
            return [(string) $data['zone_id']];
        }

        return [];
    }

    /**
     * Build change log array: field_key => ['label' => ..., 'old' => display, 'new' => display]
     */
    protected function buildLeadChangeDiff(array $oldValues, array $newValues): array
    {
        $diff = [];
        $fieldLabels = [
            'name' => 'Name',
            'phone_number' => 'Phone_Number',
            'source_id' => 'Source',
            'ad_source_id' => 'Ad_Source',
            'handled_by' => 'Handled_By',
            'lead_type' => 'Lead_Type',
            'date_time_of_lead_received' => 'Recieved_On',
            'next_followup_at' => 'Followup_On',
            'remarks' => 'Initial_Remarks',
        ];
        $dateFields = ['date_time_of_lead_received', 'next_followup_at'];

        foreach ($fieldLabels as $key => $labelKey) {
            $old = $oldValues[$key] ?? null;
            $new = $newValues[$key] ?? null;

            if (in_array($key, $dateFields, true)) {
                $oldNorm = $this->normalizeDateTimeForCompare($old);
                $newNorm = $this->normalizeDateTimeForCompare($new);
            } else {
                $oldNorm = ($old === null || $old === '') ? '' : (string) $old;
                $newNorm = ($new === null || $new === '') ? '' : (string) $new;
            }

            if ($oldNorm === $newNorm) {
                continue;
            }
            $entry = [
                'label' => $labelKey,
                'old' => $this->leadChangeDisplayValue($key, $old),
                'new' => $this->leadChangeDisplayValue($key, $new),
            ];
            if ($key === 'handled_by') {
                $entry['old_id'] = ($old === null || $old === '') ? null : (string) $old;
                $entry['new_id'] = ($new === null || $new === '') ? null : (string) $new;
            }
            $diff[$key] = $entry;
        }
        return $diff;
    }

    /**
     * Normalize datetime for comparison so model Carbon and request "Y-m-d\TH:i" match when same.
     */
    protected function normalizeDateTimeForCompare(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d H:i');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    protected function leadChangeDisplayValue(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if ($key === 'source_id') {
            $source = Source::find($value);
            return $source ? $source->name : (string) $value;
        }
        if ($key === 'ad_source_id') {
            $ad = AdSource::find($value);
            return $ad ? $ad->name : (string) $value;
        }
        if ($key === 'handled_by') {
            if ($value === null || $value === '' || $value === Lead::HANDLED_BY_AI) {
                return translate('Unassigned');
            }
            $user = User::find($value);
            if ($user) {
                $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
                return $name ?: $user->email;
            }
            return (string) $value;
        }
        if ($key === 'lead_type') {
            return Lead::leadTypes()[$value] ?? (string) $value;
        }
        if ($key === 'date_time_of_lead_received' || $key === 'next_followup_at') {
            try {
                return \Carbon\Carbon::parse($value)->format('d F Y h:i a');
            } catch (\Throwable $e) {
                return (string) $value;
            }
        }
        return (string) $value;
    }

    /**
     * Choose an existing follow-up answer, or save a newly typed answer into configuration.
     */
    protected function resolveFutureCustomerOptionId(int $reasonId, mixed $raw): ?int
    {
        $reason = LeadFutureCustomerReason::query()->find($reasonId);
        $options = LeadFutureCustomerReasonOption::query()
            ->where('lead_future_customer_reason_id', $reasonId)
            ->get();
        $needsAnswer = filled($reason?->followup_label)
            || $options->contains(fn ($option) => (bool) $option->is_active);
        $value = trim((string) ($raw ?? ''));

        if ($value === '') {
            if ($needsAnswer) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'future_customer_reason_option_id' => translate('Select_the_follow_up_for_this_reason'),
                ]);
            }

            return null;
        }

        if (ctype_digit($value)) {
            $byId = $options->first(fn ($option) => (int) $option->id === (int) $value);
            if ($byId) {
                if (! $byId->is_active) {
                    $byId->is_active = true;
                    $byId->save();
                }

                return (int) $byId->id;
            }
        }

        $needle = mb_strtolower($value);
        $byName = $options->first(fn ($option) => mb_strtolower(trim((string) $option->name)) === $needle);
        if ($byName) {
            if (! $byName->is_active) {
                $byName->is_active = true;
                $byName->save();
            }

            return (int) $byName->id;
        }

        $created = LeadFutureCustomerReasonOption::create([
            'lead_future_customer_reason_id' => $reasonId,
            'name' => $value,
            'is_active' => true,
        ]);

        return (int) $created->id;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyFollowupOption(array $data, string $reasonType, string $reasonKey, string $optionKey, mixed $rawOptionId): array
    {
        $reasonId = (int) ($data[$reasonKey] ?? 0);
        if ($reasonId <= 0) {
            unset($data[$optionKey]);

            return $data;
        }

        $activeIds = LeadReasonFollowupOption::query()
            ->where('reason_type', $reasonType)
            ->where('reason_id', $reasonId)
            ->where('is_active', true)
            ->pluck('id');

        $activeIds = $activeIds->map(fn ($id) => (int) $id)->all();
        if ($activeIds === []) {
            unset($data[$optionKey]);

            return $data;
        }

        $optionId = (int) $rawOptionId;
        if (! in_array($optionId, $activeIds, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $optionKey => translate('Select_the_follow_up_for_this_reason'),
            ]);
        }

        $data[$optionKey] = $optionId;

        return $data;
    }

    public function updateType(Request $request, int $id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);
        $changeLogService = app(LeadChangeLogService::class);

        $leadType = $request->input('lead_type');
        $typeHistoryChanges = [];
        $revertReasonForLog = null;

        if (!in_array($leadType, ['customer', 'provider', 'invalid', 'future_customer', 'future_provider', 'unknown'], true)) {
            abort(400, 'Invalid lead type');
        }

        if ($leadType === Lead::TYPE_UNKNOWN) {
            if ($lead->lead_type === Lead::TYPE_UNKNOWN) {
                toastr()->info(translate('Lead_is_already_unknown'));
                return $this->redirectToLeadShow($request, $lead->id);
            }
            // Fall through: clear current type so the lead can be reclassified.
            // Prior LeadTypeHistory rows are kept for audit.
        }

        if ($leadType === 'unknown') {
            $data = $request->validate([
                'revert_reason' => 'required|string|max:1000',
            ]);
            $revertedFrom = (string) $lead->lead_type;
            $revertReasonForLog = trim((string) $data['revert_reason']);
            $unknownPayload = [
                'revert_reason' => $revertReasonForLog,
                'reverted_from' => $revertedFrom,
            ];

            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => Lead::TYPE_UNKNOWN,
                'data' => $unknownPayload,
                'created_by' => Auth::id(),
            ]);
        } elseif ($leadType === 'invalid') {
            $data = $request->validate([
                'invalid_reason_id' => 'required|exists:lead_invalid_reasons,id',
                'invalid_reason_option_id' => 'nullable|integer',
                'invalid_remarks' => 'nullable|string|max:1000',
                'area_id' => 'nullable|string|max:255',
            ]);
            $closeErrors = app(\Modules\LeadManagement\Services\LeadProgressService::class)->closeErrors(
                $lead,
                'invalid',
                (int) $data['invalid_reason_id'],
                ! empty($data['invalid_reason_option_id']) ? (int) $data['invalid_reason_option_id'] : null,
                $data['invalid_remarks'] ?? null
            );
            if ($closeErrors !== []) {
                toastr()->error(implode(' ', $closeErrors));

                return $this->redirectToLeadShow($request, $lead->id);
            }
            $data = $this->applyFollowupOption(
                $data,
                'invalid_reason',
                'invalid_reason_id',
                'invalid_reason_option_id',
                $data['invalid_reason_option_id'] ?? null
            );
            $data['area_id'] = $this->resolveAreaId($data['area_id'] ?? null);

            $existingInvalidData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_INVALID);
            $invalidPayload = array_merge($existingInvalidData, $data);
            $typeHistoryChanges = $changeLogService->buildTypeHistoryDiff(Lead::TYPE_INVALID, $existingInvalidData, $invalidPayload);

            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => 'invalid',
                'data' => $invalidPayload,
                'created_by' => Auth::id(),
            ]);
        } elseif ($leadType === 'future_customer') {
            $data = $request->validate([
                'future_customer_reason_id' => 'required|exists:lead_future_customer_reasons,id',
                'future_customer_reason_option_id' => 'nullable|string|max:255',
                'future_customer_remarks' => 'nullable|string|max:1000',
                'next_followup_at' => 'nullable|date|after:now',
            ]);
            if (! empty($data['next_followup_at'])) {
                $lead->next_followup_at = $data['next_followup_at'];
            }
            $closeErrors = app(\Modules\LeadManagement\Services\LeadProgressService::class)->closeErrors($lead, 'future_customer', null, null, $data['future_customer_remarks'] ?? null);
            if ($closeErrors !== []) {
                toastr()->error(implode(' ', $closeErrors));

                return $this->redirectToLeadShow($request, $lead->id);
            }
            unset($data['next_followup_at']);
            $optionId = $this->resolveFutureCustomerOptionId(
                (int) $data['future_customer_reason_id'],
                $data['future_customer_reason_option_id'] ?? null
            );
            if ($optionId) {
                $data['future_customer_reason_option_id'] = $optionId;
            } else {
                unset($data['future_customer_reason_option_id']);
            }
            unset($data['area_id']);

            $existingFutureCustomerData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_FUTURE_CUSTOMER);
            $futureCustomerPayload = array_merge($existingFutureCustomerData, $data);
            $typeHistoryChanges = $changeLogService->buildTypeHistoryDiff(
                Lead::TYPE_FUTURE_CUSTOMER,
                $existingFutureCustomerData,
                $futureCustomerPayload
            );

            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => 'future_customer',
                'data' => $futureCustomerPayload,
                'created_by' => Auth::id(),
            ]);
        } elseif ($leadType === 'future_provider') {
            $data = $request->validate([
                'future_provider_reason_id' => 'required|exists:lead_future_provider_reasons,id',
                'future_provider_reason_option_id' => 'nullable|integer',
                'future_provider_remarks' => 'nullable|string|max:1000',
                'area_id' => 'nullable|string|max:255',
            ]);
            $data = $this->applyFollowupOption(
                $data,
                'future_provider_reason',
                'future_provider_reason_id',
                'future_provider_reason_option_id',
                $data['future_provider_reason_option_id'] ?? null
            );
            $data['area_id'] = $this->resolveAreaId($data['area_id'] ?? null);

            $existingFutureProviderData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_FUTURE_PROVIDER);
            $futureProviderPayload = array_merge($existingFutureProviderData, $data);
            $typeHistoryChanges = $changeLogService->buildTypeHistoryDiff(
                Lead::TYPE_FUTURE_PROVIDER,
                $existingFutureProviderData,
                $futureProviderPayload
            );

            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => 'future_provider',
                'data' => $futureProviderPayload,
                'created_by' => Auth::id(),
            ]);
        } elseif ($leadType === 'customer') {
            $request->merge([
                'zone_id' => $request->input('zone_id') ?: null,
                'service_category' => $request->input('service_category') ?: null,
                'service_subcategory' => $request->input('service_subcategory') ?: null,
                'service_name' => $request->input('service_name') ?: null,
                'lead_temperature' => $request->input('lead_temperature') ?: Lead::TEMPERATURE_WARM,
                'customer_lead_status_id' => $request->input('customer_lead_status_id') ?: null,
                'estimated_service_value' => $request->filled('estimated_service_value')
                    ? $request->input('estimated_service_value')
                    : null,
            ]);
            $data = $request->validate([
                'zone_id' => 'nullable|exists:zones,id',
                'service_category' => 'nullable|exists:categories,id',
                'service_subcategory' => 'nullable|exists:categories,id',
                'service_name' => 'nullable|exists:services,id',
                'variant_key' => 'nullable|string|max:255',
                'service_description' => 'nullable|string|max:1000',
                'estimated_service_at' => 'nullable|string|max:255',
                'estimated_service_value' => 'nullable|numeric|min:0|max:99999999',
                'lead_temperature' => 'required|in:'.implode(',', Lead::TEMPERATURES),
                'customer_lead_status_id' => 'nullable|exists:customer_lead_statuses,id',
                'cancellation_reason_id' => 'nullable|exists:lead_cancellation_reasons,id',
                'cancellation_remarks' => 'nullable|string|max:1000',
                'area_id' => 'nullable|string|max:255',
                'urgency' => 'nullable|in:'.implode(',', array_keys(\Modules\LeadManagement\Support\LeadProgressCatalog::URGENCY)),
            ]);

            $jobFill = app(\Modules\LeadManagement\Services\LeadCreateJobFillService::class);
            $jobFill->applyStoryToRemarks($lead);
            $lead->refresh();
            $filled = $jobFill->prefillCustomerDetails(
                $lead,
                $data,
                is_string($data['urgency'] ?? null) ? $data['urgency'] : null
            );
            $data = array_merge($data, $filled['details']);
            $data['service_description'] = $jobFill->cleanJobText($data['service_description'] ?? null);
            $customerUrgency = $filled['urgency'];
            unset($data['urgency']);

            $data['area_id'] = $this->resolveAreaId($data['area_id'] ?? null, $data['zone_id'] ?? null);
            $data['estimated_service_value'] = isset($data['estimated_service_value']) && is_numeric($data['estimated_service_value'])
                ? round((float) $data['estimated_service_value'], 2)
                : null;

            // A second Mark as Customer submit can arrive after the lead is already
            // a customer, without the edit flag. Update the current row instead of
            // inserting another history row with the same timestamp.
            $isUpdateCustomer = $lead->lead_type === Lead::TYPE_CUSTOMER;

            $prevCustomerHistory = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
            $existingCustomerData = ($prevCustomerHistory && is_array($prevCustomerHistory->data))
                ? $prevCustomerHistory->data
                : [];

            if ($isUpdateCustomer) {
                // Details form must not change status — keep current status/reason as-is.
                $data['customer_lead_status_id'] = $existingCustomerData['customer_lead_status_id']
                    ?? CustomerLeadStatus::defaultPendingStatusId();
                unset($data['cancellation_reason_id'], $data['cancellation_remarks'], $data['cancellation_reason_option_id']);
            } else {
                if (empty($data['customer_lead_status_id'])) {
                    $data['customer_lead_status_id'] = $existingCustomerData['customer_lead_status_id']
                        ?? CustomerLeadStatus::defaultPendingStatusId();
                }

                $resolvedCustomerStatus = !empty($data['customer_lead_status_id'])
                    ? CustomerLeadStatus::find($data['customer_lead_status_id'])
                    : null;
                if (CustomerLeadStatus::isBookedBaseType($resolvedCustomerStatus?->base_type)) {
                    toastr()->error('Create a booking for this lead to mark it booked.');

                    return $this->redirectToLeadShow($request, $lead->id);
                }
                $data = $this->mergeCancellationIntoTypeData(
                    $request,
                    $data,
                    $existingCustomerData,
                    $resolvedCustomerStatus?->base_type,
                    'cancellation_reason_id',
                    'cancellation_remarks',
                    'cancellation_reason_option_id',
                    'cancellation_reason'
                );
                if ($data === null) {
                    toastr()->error(translate('Customer_cancellation_reasons') . ' ' . translate('is_required'));
                    return $this->redirectToLeadShow($request, $lead->id);
                }
                if ($resolvedCustomerStatus?->base_type === 'cancel') {
                    app(\Modules\LeadManagement\Services\LeadProgressService::class)->applyCancelCapture($lead, $request->all());
                    $closeErrors = app(\Modules\LeadManagement\Services\LeadProgressService::class)->closeErrors(
                        $lead,
                        'cancel',
                        (int) $data['cancellation_reason_id'],
                        ! empty($data['cancellation_reason_option_id']) ? (int) $data['cancellation_reason_option_id'] : null,
                        $data['cancellation_remarks'] ?? null
                    );
                    if ($closeErrors !== []) {
                        toastr()->error(implode(' ', $closeErrors));

                        return $this->redirectToLeadShow($request, $lead->id);
                    }
                }
            }

            if ($isUpdateCustomer) {
                $customerHistory = $prevCustomerHistory;
                // Preserve existing history keys (cancellation reason/remarks, booking_id, etc.)
                // and only overwrite the edited fields, so unrelated data is not lost.
                $existing = $existingCustomerData;
                if (empty($data['estimated_service_at']) && !empty($existing['estimated_service_at'])) {
                    $data['estimated_service_at'] = $this->preserveUnparseableEstimatedServiceAt(
                        $existing['estimated_service_at']
                    ) ?? $data['estimated_service_at'];
                }
                $payload = array_merge($existing, $data);
                $payload['booking_status'] = $existing['booking_status'] ?? 'pending';

                // Drop cancellation details only when the lead is no longer in a cancel status.
                $newCustomerStatus = !empty($data['customer_lead_status_id'])
                    ? CustomerLeadStatus::find($data['customer_lead_status_id'])
                    : null;
                if (($newCustomerStatus?->base_type ?? null) !== 'cancel') {
                    unset($payload['cancellation_reason_id'], $payload['cancellation_remarks'], $payload['cancellation_reason_option_id']);
                }

                $changeLogService->record(
                    $lead->id,
                    $changeLogService->buildTypeHistoryDiff(Lead::TYPE_CUSTOMER, $existing, $payload)
                );

                if ($customerHistory) {
                    $customerHistory->update(['data' => $payload]);
                } else {
                    LeadTypeHistory::create([
                        'lead_id' => $lead->id,
                        'type' => 'customer',
                        'data' => $payload,
                        'created_by' => Auth::id(),
                    ]);
                }
                $lead->lead_temperature = $payload['lead_temperature'] ?? null;
                $lead->save();
                $freshLead = $lead->fresh();
                app(LeadFollowupService::class)->clearPendingFollowupIfClosed($freshLead);
                app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($freshLead);
                $this->saveCustomerUrgency($freshLead, $customerUrgency ?? null, $request->filled('urgency'));

                $autoHuntingStarted = false;
                try {
                    $huntingBoard = app(\Modules\LeadManagement\Services\LeadHuntingBoardService::class);
                    $statusBase = strtolower((string) ($newCustomerStatus?->base_type ?? 'pending'));
                    if (in_array($statusBase, ['booked', 'completed'], true)) {
                        $huntingBoard->unpublishIfPublished(
                            $freshLead,
                            \Modules\LeadManagement\Services\LeadHuntingBoardService::UNPUBLISH_FOUND_PROVIDER,
                            'Automatically unpublished when the lead was booked.'
                        );
                    } elseif (in_array($statusBase, ['cancel', 'cancelled', 'canceled'], true)) {
                        $huntingBoard->unpublishIfPublished(
                            $freshLead,
                            \Modules\LeadManagement\Services\LeadHuntingBoardService::UNPUBLISH_CANCELLED,
                            'Automatically unpublished when the lead was cancelled.'
                        );
                    } else {
                        $autoHuntingStarted = $huntingBoard->autoStartHuntingIfEligible(
                            $freshLead,
                            $request->boolean('skip_auto_hunting'),
                            $payload
                        );
                    }
                } catch (\Throwable $e) {
                    report($e);
                }

                toastr()->success(translate(
                    $autoHuntingStarted
                        ? 'Customer_lead_updated_and_hunting_started'
                        : 'Customer_lead_information_updated_successfully'
                ));
                $url = route('admin.lead.show', $lead->id);
                if ($request->boolean('in_modal')) {
                    $url .= '?in_modal=1';
                }
                return redirect($url);
            }

            // Reclassify (e.g. after revert to unknown): keep prior customer fields
            // such as booking_id / temporary provider, and overlay the submitted form.
            if (empty($data['estimated_service_at']) && !empty($existingCustomerData['estimated_service_at'])) {
                $data['estimated_service_at'] = $this->preserveUnparseableEstimatedServiceAt(
                    $existingCustomerData['estimated_service_at']
                ) ?? $data['estimated_service_at'];
            }
            $customerPayload = array_merge($existingCustomerData, $data);
            $customerPayload['booking_status'] = $existingCustomerData['booking_status'] ?? 'pending';
            $newCustomerStatus = !empty($data['customer_lead_status_id'])
                ? CustomerLeadStatus::find($data['customer_lead_status_id'])
                : null;
            if (($newCustomerStatus?->base_type ?? null) !== 'cancel') {
                unset($customerPayload['cancellation_reason_id'], $customerPayload['cancellation_remarks'], $customerPayload['cancellation_reason_option_id']);
            }
            $typeHistoryChanges = $changeLogService->buildTypeHistoryDiff(
                Lead::TYPE_CUSTOMER,
                $existingCustomerData,
                $customerPayload
            );

            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => 'customer',
                'data' => $customerPayload,
                'created_by' => Auth::id(),
            ]);
        } elseif ($leadType === 'provider') {
            $request->merge([
                'district_id' => $request->input('district_id') ?: null,
                'lead_temperature' => $request->input('lead_temperature') ?: Lead::TEMPERATURE_WARM,
                'provider_lead_status_id' => $request->input('provider_lead_status_id') ?: null,
                'provider_service_category' => $request->input('provider_service_category') ?: null,
                'provider_service_subcategory' => $request->input('provider_service_subcategory') ?: null,
            ]);
            $data = $request->validate([
                'district_id' => 'nullable|exists:districts,id',
                'full_address' => 'nullable|string|max:1000',
                'service_areas' => 'nullable|string|max:1000',
                'lead_temperature' => 'required|in:'.implode(',', Lead::TEMPERATURES),
                'provider_lead_status_id' => 'nullable|exists:provider_lead_statuses,id',
                'provider_cancellation_reason_id' => 'nullable|exists:provider_cancellation_reasons,id',
                'provider_cancellation_remarks' => 'nullable|string|max:1000',
                'zone_ids' => 'nullable|array',
                'zone_ids.*' => 'uuid|exists:zones,id',
                'provider_service_category' => 'nullable|exists:categories,id',
                'provider_service_subcategory' => 'nullable|exists:categories,id',
                'provider_service_details' => 'nullable|string|max:1000',
                'area_id' => 'nullable|string|max:255',
            ]);
            $zoneIds = array_values(array_unique(array_filter((array) ($data['zone_ids'] ?? []))));
            $data['area_id'] = $this->resolveAreaId($data['area_id'] ?? null, $zoneIds[0] ?? null);
            $data['zone_ids'] = $zoneIds;
            $data['zone_id'] = $zoneIds[0] ?? null;

            $isUpdateProvider = $lead->lead_type === Lead::TYPE_PROVIDER;

            $prevProviderHistory = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_PROVIDER);
            $existingProviderData = ($prevProviderHistory && is_array($prevProviderHistory->data))
                ? $prevProviderHistory->data
                : [];

            if ($isUpdateProvider) {
                $data['provider_lead_status_id'] = $existingProviderData['provider_lead_status_id']
                    ?? ProviderLeadStatus::defaultPendingStatusId();
                unset($data['provider_cancellation_reason_id'], $data['provider_cancellation_remarks'], $data['provider_cancellation_reason_option_id'], $data['provider_cancellation_service']);
            } else {
                if (empty($data['provider_lead_status_id'])) {
                    $data['provider_lead_status_id'] = $existingProviderData['provider_lead_status_id']
                        ?? ProviderLeadStatus::defaultPendingStatusId();
                }

                $resolvedProviderStatus = !empty($data['provider_lead_status_id'])
                    ? ProviderLeadStatus::find($data['provider_lead_status_id'])
                    : null;
                $data = $this->mergeCancellationIntoTypeData(
                    $request,
                    $data,
                    $existingProviderData,
                    $resolvedProviderStatus?->base_type,
                    'provider_cancellation_reason_id',
                    'provider_cancellation_remarks',
                    'provider_cancellation_reason_option_id',
                    'provider_cancellation_reason'
                );
                if ($data === null) {
                    toastr()->error(translate('Provider_cancellation_reasons') . ' ' . translate('is_required'));
                    return $this->redirectToLeadShow($request, $lead->id);
                }
            }

            if ($isUpdateProvider) {
                $providerHistory = $prevProviderHistory;
                // Preserve existing history keys (cancellation reason/remarks, etc.) and only
                // overwrite the edited fields, so unrelated data is not lost.
                $existing = $existingProviderData;
                $payload = array_merge($existing, $data);

                // Drop cancellation details only when the lead is no longer in a cancel status.
                $newProviderStatus = !empty($data['provider_lead_status_id'])
                    ? ProviderLeadStatus::find($data['provider_lead_status_id'])
                    : null;
                if (($newProviderStatus?->base_type ?? null) !== 'cancel') {
                    unset($payload['provider_cancellation_reason_id'], $payload['provider_cancellation_remarks'], $payload['provider_cancellation_reason_option_id'], $payload['provider_cancellation_service']);
                }

                $changeLogService->record(
                    $lead->id,
                    $changeLogService->buildTypeHistoryDiff(Lead::TYPE_PROVIDER, $existing, $payload)
                );

                if ($providerHistory) {
                    $providerHistory->update(['data' => $payload]);
                } else {
                    LeadTypeHistory::create([
                        'lead_id' => $lead->id,
                        'type' => 'provider',
                        'data' => $payload,
                        'created_by' => Auth::id(),
                    ]);
                }
                $lead->lead_temperature = $payload['lead_temperature'] ?? null;
                $lead->save();
                app(LeadFollowupService::class)->clearPendingFollowupIfClosed($lead->fresh());
                app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());

                toastr()->success(translate('Provider_lead_information_updated_successfully'));
                $url = route('admin.lead.show', $lead->id);
                if ($request->boolean('in_modal')) {
                    $url .= '?in_modal=1';
                }
                return redirect($url);
            }

            // Reclassify after revert: keep prior provider fields and overlay the form.
            $providerPayload = array_merge($existingProviderData, $data);
            $newProviderStatus = !empty($data['provider_lead_status_id'])
                ? ProviderLeadStatus::find($data['provider_lead_status_id'])
                : null;
            if (($newProviderStatus?->base_type ?? null) !== 'cancel') {
                unset($providerPayload['provider_cancellation_reason_id'], $providerPayload['provider_cancellation_remarks'], $providerPayload['provider_cancellation_reason_option_id'], $providerPayload['provider_cancellation_service']);
            }
            $typeHistoryChanges = $changeLogService->buildTypeHistoryDiff(
                Lead::TYPE_PROVIDER,
                $existingProviderData,
                $providerPayload
            );

            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => 'provider',
                'data' => $providerPayload,
                'created_by' => Auth::id(),
            ]);
        }

        $oldType = $lead->lead_type;
        $previousTemperature = $lead->lead_temperature;
        if (in_array($leadType, [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true)) {
            $lead->lead_temperature = $data['lead_temperature'] ?? null;
        } else {
            $lead->lead_temperature = null;
        }
        $wasNonResponsive = $lead->isNonResponsive();
        if ($wasNonResponsive) {
            $lead->non_responsive_at = null;
            $lead->non_responsive_by = null;
            $lead->non_responsive_remarks = null;
        }
        // Unknown / customer / provider need a pending follow-up; restore if missing
        // (e.g. reverting from invalid / future, or reopening non-responsive).
        if ($this->leadTypeRequiresMandatoryFollowup($leadType) && $lead->next_followup_at === null) {
            $lead->next_followup_at = app(LeadFollowupService::class)->defaultNextFollowupAt();
        }
        $lead->lead_type = $leadType;
        $lead->save();

        if ($oldType === Lead::TYPE_CUSTOMER && $leadType !== Lead::TYPE_CUSTOMER) {
            app(\Modules\LeadManagement\Services\LeadHuntingBoardService::class)
                ->clearHuntingIfLeavingCustomer($lead->fresh(), $leadType);
        }

        $autoHuntingStarted = false;
        if ($leadType === Lead::TYPE_CUSTOMER) {
            $this->saveCustomerUrgency($lead->fresh(), $customerUrgency ?? null, $request->filled('urgency'));
            try {
                $freshLead = $lead->fresh();
                $huntingBoard = app(\Modules\LeadManagement\Services\LeadHuntingBoardService::class);
                $statusBase = strtolower((string) ((isset($newCustomerStatus) ? $newCustomerStatus?->base_type : null) ?: 'pending'));
                if (in_array($statusBase, ['booked', 'completed'], true)) {
                    $huntingBoard->unpublishIfPublished(
                        $freshLead,
                        \Modules\LeadManagement\Services\LeadHuntingBoardService::UNPUBLISH_FOUND_PROVIDER,
                        'Automatically unpublished when the lead was booked.'
                    );
                } elseif (in_array($statusBase, ['cancel', 'cancelled', 'canceled'], true)) {
                    $huntingBoard->unpublishIfPublished(
                        $freshLead,
                        \Modules\LeadManagement\Services\LeadHuntingBoardService::UNPUBLISH_CANCELLED,
                        'Automatically unpublished when the lead was cancelled.'
                    );
                } else {
                    $autoHuntingStarted = $huntingBoard->autoStartHuntingIfEligible(
                        $freshLead,
                        $request->boolean('skip_auto_hunting'),
                        isset($customerPayload) && is_array($customerPayload) ? $customerPayload : null
                    );
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $changes = $typeHistoryChanges;
        if ($oldType !== $leadType) {
            $changes['lead_type'] = [
                'label' => 'Lead_Type',
                'old' => $this->leadChangeDisplayValue('lead_type', $oldType),
                'new' => $this->leadChangeDisplayValue('lead_type', $leadType),
            ];
            if ($revertReasonForLog !== null && $revertReasonForLog !== '') {
                // Keep reason on the same Lead Type row (not a separate history field).
                $changes['lead_type']['reason'] = $revertReasonForLog;
            }
        }
        if ($previousTemperature && $lead->lead_temperature === null) {
            $changes['lead_temperature'] = [
                'label' => 'Lead_Temperature',
                'old' => Lead::leadTemperatureLabel($previousTemperature),
                'new' => '—',
            ];
        }
        if ($wasNonResponsive) {
            $changes['non_responsive'] = [
                'label' => 'Non_Responsive',
                'old' => 'Closed as non-responsive',
                'new' => 'Reopened',
            ];
        }
        $changeLogService->record($lead->id, $changes);

        app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());
        app(LeadFollowupService::class)->clearPendingFollowupIfClosed($lead->fresh() ?? $lead);
        if (\Modules\LeadManagement\Services\LeadProgressService::ready()) {
            app(\Modules\LeadManagement\Services\LeadProgressService::class)->syncLifecycle($lead->fresh());
        }

        toastr()->success(translate(
            $autoHuntingStarted
                ? 'Lead_updated_and_hunting_started'
                : 'Lead_type_updated_successfully'
        ));

        $url = route('admin.lead.show', $lead->id);
        if ($request->boolean('in_modal')) {
            $url .= '?in_modal=1';
        }

        return redirect($url);
    }

    public function markNonResponsive(Request $request, int $id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);
        if (! $lead->supportsNonResponsiveClose()) {
            abort(400, 'Only unknown, customer, and provider leads can be marked non-responsive');
        }

        if (in_array($lead->lead_type, [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true) && ! $lead->isNonResponsive()) {
            $typeHistory = LeadTypeHistory::currentFor((int) $lead->id, (string) $lead->lead_type);
            if (! $this->isLeadOpenByTypeHistory($lead, $typeHistory)) {
                abort(400, 'Only open customer and provider leads can be marked non-responsive');
            }
        }

        $data = $request->validate([
            'non_responsive_remarks' => 'nullable|string|max:1000',
        ]);

        if (! $lead->isNonResponsive()) {
            $remarks = trim((string) ($data['non_responsive_remarks'] ?? ''));
            if ($lead->lead_type === Lead::TYPE_CUSTOMER) {
                $closeErrors = app(\Modules\LeadManagement\Services\LeadProgressService::class)->closeErrors($lead, 'non_responsive', null, null, $remarks);
                if ($closeErrors !== []) {
                    toastr()->error(implode(' ', $closeErrors));

                    return $this->redirectToLeadShow($request, $lead->id);
                }
            }
            $lead->non_responsive_at = now();
            $lead->non_responsive_by = Auth::id() ? (string) Auth::id() : null;
            $lead->non_responsive_remarks = $remarks !== '' ? $remarks : null;
            $lead->next_followup_at = null;
            $lead->next_followup_reason = null;
            $lead->save();

            if ($lead->lead_type === Lead::TYPE_CUSTOMER && $lead->isHuntingPublished()) {
                app(LeadHuntingBoardService::class)->unpublishIfPublished(
                    $lead->fresh(),
                    LeadHuntingBoardService::UNPUBLISH_CANCELLED,
                    'Closed as non-responsive.'
                );
            }

            app(LeadChangeLogService::class)->record($lead->id, [
                'non_responsive' => [
                    'label' => 'Non_Responsive',
                    'old' => 'Open',
                    'new' => $remarks !== '' ? 'Closed as non-responsive. '.$remarks : 'Closed as non-responsive',
                ],
            ]);

            app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());
            if (\Modules\LeadManagement\Services\LeadProgressService::ready()) {
                app(\Modules\LeadManagement\Services\LeadProgressService::class)->syncLifecycle($lead->fresh());
            }
        }

        toastr()->success(translate('Lead_marked_non_responsive'));

        return $this->redirectToLeadShow($request, $lead->id);
    }

    public function reopenNonResponsive(Request $request, int $id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);
        if (! $lead->supportsNonResponsiveClose() || ! $lead->isNonResponsive()) {
            abort(400, 'This lead is not closed as non-responsive');
        }

        $lead->non_responsive_at = null;
        $lead->non_responsive_by = null;
        $lead->non_responsive_remarks = null;
        $lead->next_followup_at = app(LeadFollowupService::class)->defaultNextFollowupAt();
        $lead->save();

        app(LeadChangeLogService::class)->record($lead->id, [
            'non_responsive' => [
                'label' => 'Non_Responsive',
                'old' => 'Closed as non-responsive',
                'new' => 'Reopened',
            ],
        ]);

        app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());

        toastr()->success(translate('Lead_reopened'));

        return $this->redirectToLeadShow($request, $lead->id);
    }

    public function show($id): View|\Illuminate\Http\Response
    {
        try {
            $view = $this->renderLeadShow($id);
            // Force render so Blade/provider-only view errors are catchable.
            $html = $view->render();
            if (request()->boolean('diag') && request()->user()) {
                return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
            }

            return response($html);
        } catch (\Throwable $e) {
            report($e);
            if (request()->boolean('diag') && request()->user()) {
                return response(
                    "LEAD_SHOW_ERROR\n".$e->getMessage()."\n".$e->getFile().':'.$e->getLine()."\n\n".$e->getTraceAsString(),
                    500,
                    ['Content-Type' => 'text/plain; charset=utf-8']
                );
            }
            throw $e;
        }
    }

    protected function renderLeadShow($id): View
    {
        $leadQuery = Lead::with([
            'source',
            'adSource',
            'followups.createdBy',
            'changeLogs.changedByUser',
            'comments.createdBy',
            'comments.pinnedByUser',
            'comments.attachments',
            'createdBy',
            'deletedByUser',
            'deletionLinkedProvider',
            'deletionLinkedLead',
            'deletionLinkedBooking',
            'customerLeadTags',
            'huntingInterests' => fn ($q) => $q->with(['provider:id,company_name,contact_person_name,contact_person_phone'])->latest(),
            'huntingStartedByUser:id,first_name,last_name,email',
            'outboundEnquiries' => fn ($q) => $q->with(['handledBy', 'createdBy', 'statusConfig', 'relatedLead', 'booking']),
        ])->withCount('outboundEnquiries');

        $lead = (clone $leadQuery)->find($id);
        if (! $lead && is_super_admin()) {
            $lead = (clone $leadQuery)->withTrashed()->find($id);
        }
        abort_unless($lead, 404);
        \Modules\WhatsAppModule\Support\LeadPhoneDisplay::warmup([$lead->phone_number]);
        try {
            app(\Modules\LeadManagement\Services\LeadCreateJobFillService::class)->repairPlaceholderDetails($lead);
            $lead->refresh();
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            app(\Modules\AdminModule\Services\StaffActivityTracker::class)->logLeadView(
                auth()->user(),
                $lead->id,
                $lead->phone_number,
                '/admin/lead/'.$lead->id
            );
        } catch (\Throwable) {
        }

        $activeFollowupOptions = fn ($q) => $q->where('is_active', true);
        $invalidReasons = LeadInvalidReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->orderBy('name')->get();
        $futureCustomerReasons = LeadFutureCustomerReason::with(['options' => $activeFollowupOptions])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $futureProviderReasons = LeadFutureProviderReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->orderBy('name')->get();
        $catalog = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
        $reasonRank = array_flip(array_keys($catalog::REASONS));
        $cancellationReasons = LeadCancellationReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->get()
            ->sortBy(fn ($reason) => $reasonRank[$reason->code] ?? 100)
            ->map(function ($reason) use ($catalog) {
                $optionRank = array_flip($catalog::REASONS[$reason->code]['options'] ?? []);
                $reason->setRelation('options', $reason->options->sortBy(fn ($option) => $optionRank[$option->name] ?? 100)->values());

                return $reason;
            })
            ->values();
        $holdReasonRank = array_flip(array_keys($catalog::HOLD_REASONS));
        $holdReasons = LeadHoldReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->get()
            ->sortBy(fn ($reason) => $holdReasonRank[$reason->code] ?? 100)
            ->map(function ($reason) use ($catalog) {
                $optionRank = array_flip($catalog::HOLD_REASONS[$reason->code]['options'] ?? []);
                $reason->setRelation('options', $reason->options->sortBy(fn ($option) => $optionRank[$option->name] ?? 100)->values());

                return $reason;
            })
            ->values();
        $providerHoldReasonRank = array_flip(array_keys($catalog::PROVIDER_HOLD_REASONS));
        $providerHoldReasons = ProviderHoldReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->get()
            ->sortBy(fn ($reason) => $providerHoldReasonRank[$reason->code] ?? 100)
            ->map(function ($reason) use ($catalog) {
                $optionRank = array_flip($catalog::PROVIDER_HOLD_REASONS[$reason->code]['options'] ?? []);
                $reason->setRelation('options', $reason->options->sortBy(fn ($option) => $optionRank[$option->name] ?? 100)->values());

                return $reason;
            })
            ->values();
        $customerLeadStatuses = CustomerLeadStatus::where('is_active', true)->orderBy('name')->get();
        $customerLeadAreas = CustomerLeadArea::where('is_active', true)->orderBy('name')->get();
        $customerLeadTags = CustomerLeadTag::where('is_active', true)->orderBy('name')->get();
        $providerLeadStatuses = ProviderLeadStatus::where('is_active', true)->orderBy('name')->get();
        $providerCancellationReasons = ProviderCancellationReason::with(['options' => $activeFollowupOptions])->where('is_active', true)->orderBy('name')->get();
        $districts = District::where('is_active', true)->orderBy('name')->get();
        // Polygons are multi-megabyte. The lead form only needs names for the dropdown.
        $zones = Zone::query()->ofStatus(1)->forAdminList()->orderBy('name')->get();
        $zoneTreeOptions = Zone::flatTreeOptionsForSelect($zones);

        $handledByName = translate('Unassigned');
        if (Lead::assigneeIsHuman($lead->handled_by)) {
            $user = User::find($lead->handled_by);
            if ($user) {
                $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
                $handledByName = $fullName ?: $user->email;
            }
        }

        $whatsappChatUrl = null;
        $whatsappWindowClosed = false;
        if (request()->user()?->can('whatsapp_chat_view')) {
            $threadPhone = $this->resolveWhatsAppThreadPhoneForLead($lead);
            if ($threadPhone) {
                $whatsappChatUrl = route('admin.whatsapp.conversations.index', [
                    'channel' => 'whatsapp',
                    'tab' => 'chats',
                    'phone' => $threadPhone,
                ]);
                try {
                    $lastIn = WhatsAppMessage::query()->withoutGlobalScope('social_inbox_channel')
                        ->where('phone', $threadPhone)
                        ->where('channel', 'whatsapp')
                        ->whereRaw("UPPER(COALESCE(direction, '')) = 'IN'")
                        ->orderByDesc('created_at')
                        ->value('created_at');
                    $whatsappWindowClosed = ! $lastIn || \Carbon\Carbon::parse($lastIn)->lte(now()->subHours(24));
                } catch (\Throwable) {
                    $whatsappWindowClosed = true;
                }
            }
        }

        $createdByDisplay = \Modules\LeadManagement\Support\LeadCreatedByDisplay::forLead($lead);
        $addedByName = $createdByDisplay['name'];
        $createdByName = $createdByDisplay['name'];
        $createdByInitials = $createdByDisplay['initials'];
        $createdByOriginLabel = $createdByDisplay['origin_label'];

        $typeHistory = LeadTypeHistory::currentFor((int) $lead->id, (string) $lead->lead_type);

        // Prefill mark-as forms after revert-to-unknown from the latest saved type details.
        $customerTypeEditData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_CUSTOMER);
        $customerSuggestedUrgency = null;
        $customerJobStory = '';
        try {
            $existingUrgency = null;
            if (class_exists(\Modules\LeadManagement\Entities\LeadProgress::class)) {
                $existingUrgency = \Modules\LeadManagement\Entities\LeadProgress::query()
                    ->where('lead_id', $lead->id)
                    ->value('urgency');
            }
            $prefilled = app(\Modules\LeadManagement\Services\LeadCreateJobFillService::class)
                ->prefillCustomerDetails($lead, $customerTypeEditData, is_string($existingUrgency) ? $existingUrgency : null);
            $customerTypeEditData = $prefilled['details'];
            $customerSuggestedUrgency = $prefilled['urgency'];
            $customerJobStory = $prefilled['story'];
        } catch (\Throwable $e) {
            report($e);
        }
        $providerTypeEditData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_PROVIDER);
        $invalidTypeEditData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_INVALID);
        $futureCustomerTypeEditData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_FUTURE_CUSTOMER);
        $futureProviderTypeEditData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_FUTURE_PROVIDER);

        $typeHistoryDisplay = $this->resolveTypeHistoryDisplay($typeHistory, $lead->lead_type, $lead->lead_temperature);
        $leadOpenStatus = $this->isLeadOpenByTypeHistory($lead, $typeHistory);

        // Support both query params: in_modal=1 (legacy) and inModal=1 (some redirects)
        $inModal = request()->boolean('in_modal') || request()->boolean('inModal');

        $leadBooking = null;
        if ($lead->lead_type === Lead::TYPE_CUSTOMER && $typeHistory && is_array($typeHistory->data ?? null)) {
            $bookingId = $typeHistory->data['booking_id'] ?? null;
            if ($bookingId) {
                $booking = Booking::find($bookingId, ['id', 'readable_id']);
                if ($booking) {
                    $leadBooking = [
                        'id' => $booking->id,
                        'readable_id' => $booking->readable_id,
                    ];
                }
            }
        }
        if (!$leadBooking && $lead->lead_type === Lead::TYPE_CUSTOMER) {
            $booking = Booking::where('lead_id', $lead->id)->orderByDesc('created_at')->first(['id', 'readable_id']);
            if ($booking) {
                $leadBooking = [
                    'id' => $booking->id,
                    'readable_id' => $booking->readable_id,
                ];
            }
        }

        $linkedWhatsAppBooking = null;
        if (in_array($lead->lead_type, [Lead::TYPE_CUSTOMER, Lead::TYPE_UNKNOWN], true)) {
            $linkedWhatsAppBooking = $this->resolveLinkedWhatsAppDraftForLead($lead);
            if ($linkedWhatsAppBooking) {
                $ctx = $inModal ? 'lead_modal' : 'lead';
                $sep = str_contains($linkedWhatsAppBooking['continue_url'], '?') ? '&' : '?';
                $linkedWhatsAppBooking['continue_url'] .= $sep.http_build_query([
                    'context' => $ctx,
                    'lead_id' => $lead->id,
                ]);
            }
        }

        $sources = Source::active()->orderBy('name')->get();
        $adSources = AdSource::active()->orderBy('name')->get();
        $employees = User::whereIn('user_type', ['super-admin', 'admin-employee'])
            ->ofStatus(1)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);

        $changeLogs = $lead->changeLogs;

        $providerChecklistItems = collect();
        $providerChecklistDoneMap = [];
        $providerChecklistProofMap = [];
        if ($lead->lead_type === Lead::TYPE_PROVIDER) {
            $providerChecklistItems = app(ProviderLeadChecklistService::class)->orderedActiveItems();
            $checklistRows = LeadProviderChecklist::where('lead_id', $lead->id)
                ->with('provider:id,company_name,contact_person_name')
                ->get()
                ->keyBy('provider_checklist_item_id');
            $providerChecklistDoneMap = $checklistRows
                ->map(fn ($row) => $row->is_done)
                ->all();
            $providerChecklistProofMap = $checklistRows
                ->filter(fn ($row) => $row->is_done && ! empty($row->provider_id))
                ->map(function ($row) {
                    $provider = $row->provider;
                    $name = trim((string) ($provider?->company_name ?: $provider?->contact_person_name ?: ''));

                    return [
                        'id' => (string) $row->provider_id,
                        'name' => $name !== '' ? $name : translate('Provider'),
                        'url' => route('admin.provider.details', [$row->provider_id, 'web_page' => 'overview']),
                    ];
                })
                ->all();
        }

        $outboundEnquiryStatuses = collect();
        if ($lead->lead_type === Lead::TYPE_FUTURE_CUSTOMER) {
            $outboundEnquiryStatuses = LeadOutboundEnquiryStatus::active()->orderBy('name')->get(['id', 'name', 'link_type']);
        }

        $ctwaService = app(LeadCtwaDisplayService::class);
        $leadCtwaDisplay = $ctwaService->resolveDisplay(
            $lead->adSource,
            $ctwaService->forLeadPhone($lead->phone_number)
        );

        $panelProviderMatch = null;
        $matchedChecklistProvider = null;
        if ($lead->lead_type === Lead::TYPE_PROVIDER) {
            try {
                $panelProviderMatch = app(ProviderLeadPanelMatchService::class)->matchForLead($lead);
                $matchedChecklistProvider = app(ProviderLeadChecklistService::class)->matchedProviderForLead($lead);
            } catch (\Throwable $e) {
                report($e);
                $panelProviderMatch = null;
                $matchedChecklistProvider = null;
            }
        }

        $followupService = app(LeadFollowupService::class);
        $leadAllowsPendingFollowup = $followupService->leadAllowsPendingFollowup($lead, (bool) $leadOpenStatus);
        $hasPendingFollowup = $followupService->leadHasPendingFollowup($lead, (bool) $leadOpenStatus);
        $hasScheduledFollowup = $followupService->leadHasScheduledFollowup($lead, (bool) $leadOpenStatus);
        $pendingFollowupIsOverdue = $hasPendingFollowup
            && $followupService->pendingFollowupIsOverdue($lead->next_followup_at);
        $followupNeedsAttention = $followupService->leadFollowupNeedsAttention(
            $lead->next_followup_at,
            (bool) $leadOpenStatus,
            (string) $lead->lead_type
        );
        $followupDelayMeta = $followupService->buildFollowupDelayMeta($lead, $lead->followups);

        $currentCustomerStatusId = ($typeHistory && is_array($typeHistory->data ?? null))
            ? ($typeHistory->data['customer_lead_status_id'] ?? '')
            : '';
        $currentCustomerStatus = $customerLeadStatuses->firstWhere('id', $currentCustomerStatusId);
        $isPendingCustomerStatus = ! $currentCustomerStatus || ($currentCustomerStatus->base_type ?? 'pending') === 'pending';

        $leadProgress = null;
        if (! $lead->trashed() && \Modules\LeadManagement\Services\LeadProgressService::ready()) {
            try {
                $leadProgress = app(\Modules\LeadManagement\Services\LeadProgressService::class)->panel($lead);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $recordAiReview = null;
        try {
            $recordAiReview = app(\Modules\LeadManagement\Services\RecordAiReviewService::class)->find('lead', $lead->id);
        } catch (\Throwable $e) {
            report($e);
        }

        $leadBookedRequirements = null;
        $leadBookingQuestions = null;
        if ($lead->lead_type === Lead::TYPE_CUSTOMER) {
            try {
                $progressService = app(\Modules\LeadManagement\Services\LeadProgressService::class);
                $leadBookingQuestions = $progressService->bookingQuestions($lead);
                $leadBookedRequirements = $leadBookingQuestions;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $workflowContext = app(\Modules\AdminModule\Services\WorkflowNextStepService::class)->forLead($lead, [
            'typeHistory' => $typeHistory,
            'leadBooking' => $leadBooking,
            'isPendingCustomerStatus' => $isPendingCustomerStatus,
        ]);

        $customerHistoryData = ($lead->lead_type === Lead::TYPE_CUSTOMER && $typeHistory && is_array($typeHistory->data ?? null))
            ? $typeHistory->data
            : [];

        $huntingBoard = app(\Modules\LeadManagement\Services\LeadHuntingBoardService::class);
        $huntingChecklist = $huntingBoard->huntReadyFlags($customerHistoryData);
        $huntingIsReady = $huntingBoard->isHuntReady($customerHistoryData);
        $huntingMatchingProviderCount = $huntingIsReady
            ? $huntingBoard->matchingProviderCount(
                $customerHistoryData['service_subcategory'] ?? null,
                $customerHistoryData['zone_id'] ?? null
            )
            : 0;
        $huntingInterests = $lead->huntingInterests ?? collect();
        $leadIndexBackUrl = $this->resolveLeadIndexBackUrl($lead->lead_type);
        $temporaryProvider = !empty($customerHistoryData['temporary_provider_id'])
            ? Provider::find($customerHistoryData['temporary_provider_id'])
            : null;
        $temporaryProviderAssignedAt = null;
        if (!empty($customerHistoryData['temporary_provider_assigned_at'])) {
            try {
                $temporaryProviderAssignedAt = \Carbon\Carbon::parse($customerHistoryData['temporary_provider_assigned_at']);
            } catch (\Throwable $e) {
                $temporaryProviderAssignedAt = null;
            }
        }

        try {
            $linkedPhoneInfo = app(\Modules\LeadManagement\Services\PartyPhoneDirectory::class)->displayForLead($lead);
        } catch (\Throwable $e) {
            report($e);
            $linkedPhoneInfo = [
                'other_phones' => [],
                'linked_as' => null,
                'owner_type' => null,
                'owner_id' => null,
                'owner_label' => null,
            ];
        }

        return view('leadmanagement::admin.leads.show', compact(
            'lead',
            'handledByName',
            'whatsappChatUrl',
            'whatsappWindowClosed',
            'addedByName',
            'createdByName',
            'createdByInitials',
            'createdByOriginLabel',
            'invalidReasons',
            'futureCustomerReasons',
            'futureProviderReasons',
            'cancellationReasons',
            'holdReasons',
            'providerHoldReasons',
            'customerLeadStatuses',
            'customerLeadAreas',
            'customerLeadTags',
            'providerLeadStatuses',
            'providerCancellationReasons',
            'districts',
            'zones',
            'zoneTreeOptions',
            'typeHistory',
            'typeHistoryDisplay',
            'customerTypeEditData',
            'customerSuggestedUrgency',
            'customerJobStory',
            'providerTypeEditData',
            'invalidTypeEditData',
            'futureCustomerTypeEditData',
            'futureProviderTypeEditData',
            'leadOpenStatus',
            'leadAllowsPendingFollowup',
            'inModal',
            'leadBooking',
            'linkedWhatsAppBooking',
            'sources',
            'providerChecklistItems',
            'providerChecklistDoneMap',
            'providerChecklistProofMap',
            'adSources',
            'employees',
            'changeLogs',
            'outboundEnquiryStatuses',
            'leadCtwaDisplay',
            'panelProviderMatch',
            'matchedChecklistProvider',
            'hasPendingFollowup',
            'hasScheduledFollowup',
            'pendingFollowupIsOverdue',
            'followupNeedsAttention',
            'followupDelayMeta',
            'customerHistoryData',
            'huntingChecklist',
            'huntingIsReady',
            'huntingMatchingProviderCount',
            'huntingInterests',
            'leadIndexBackUrl',
            'temporaryProvider',
            'temporaryProviderAssignedAt',
            'workflowContext',
            'leadProgress',
            'recordAiReview',
            'leadBookedRequirements',
            'leadBookingQuestions',
            'isPendingCustomerStatus',
            'linkedPhoneInfo',
        ));
    }

    public function updateProviderChecklist(Request $request, int $id, int $checklistItem): RedirectResponse|JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($lead->lead_type !== Lead::TYPE_PROVIDER) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Lead is not a provider'], 422);
            }
            return redirect()->route('admin.lead.show', $lead->id)->with('error', translate('Lead_is_not_a_provider'));
        }

        $item = ProviderChecklistItem::active()->findOrFail($checklistItem);
        $existing = LeadProviderChecklist::where('lead_id', $lead->id)->get()->keyBy('provider_checklist_item_id');
        $payload = app(ProviderLeadChecklistService::class)->orderedActiveItems()->map(function (ProviderChecklistItem $activeItem) use ($existing, $item, $checklistItem, $request) {
            $current = $existing->get($activeItem->id);
            $isTarget = (int) $activeItem->id === (int) $checklistItem;

            return [
                'provider_checklist_item_id' => (int) $activeItem->id,
                'is_done' => $isTarget ? $request->boolean('is_done') : (bool) ($current?->is_done),
                'provider_id' => $isTarget ? $request->input('provider_id') : ($current?->provider_id),
            ];
        })->all();

        $changes = app(ProviderLeadChecklistService::class)->apply($lead, $payload);
        if (! empty($changes)) {
            app(LeadChangeLogService::class)->record($lead->id, $changes);
        }

        $entry = LeadProviderChecklist::where('lead_id', $lead->id)
            ->where('provider_checklist_item_id', $item->id)
            ->first();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'is_done' => (bool) ($entry?->is_done)]);
        }
        return back()->with('success', translate('Checklist_updated_successfully'));
    }

    public function updateProviderChecklistBulk(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($lead->lead_type !== Lead::TYPE_PROVIDER) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Lead is not a provider'], 422);
            }
            return redirect()->route('admin.lead.show', $lead->id)->with('error', translate('Lead_is_not_a_provider'));
        }

        $validated = $request->validate([
            'items' => 'required|array',
            'items.*.provider_checklist_item_id' => 'required|exists:provider_checklist_items,id',
            'items.*.is_done' => 'required',
            'items.*.provider_id' => 'nullable|uuid|exists:providers,id',
        ]);

        $changes = app(ProviderLeadChecklistService::class)->apply($lead, $validated['items']);
        if (!empty($changes)) {
            app(LeadChangeLogService::class)->record($lead->id, $changes);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }
        return back()->with('success', translate('Checklist_updated_successfully'));
    }

    public function updateProviderStatus(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($lead->lead_type !== Lead::TYPE_PROVIDER) {
            return response()->json(['message' => translate('Lead_is_not_a_provider')], 422);
        }

        $changeLogService = app(LeadChangeLogService::class);
        $validated = $request->validate([
            'provider_lead_status_id' => 'nullable|exists:provider_lead_statuses,id',
            'provider_cancellation_reason_id' => 'nullable|exists:provider_cancellation_reasons,id',
            'provider_cancellation_reason_option_id' => 'nullable|integer',
            'provider_cancellation_remarks' => 'nullable|string|max:1000',
            'provider_hold_reason_id' => 'nullable|exists:provider_hold_reasons,id',
            'provider_hold_reason_option_id' => 'nullable|integer',
            'provider_hold_remarks' => 'nullable|string|max:1000',
            'hold_followup_at' => 'nullable|date',
            'hold_answers' => 'nullable',
        ]);
        $statusId = $validated['provider_lead_status_id'] ?? null;

        $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_PROVIDER);

        if (($statusId === null || $statusId === '') && !$history) {
            $statusId = ProviderLeadStatus::defaultPendingStatusId();
        }

        $statusModel = $statusId ? ProviderLeadStatus::find($statusId) : null;
        $baseType = $statusModel?->base_type ?? 'pending';

        if ($baseType === 'cancel') {
            $request->validate([
                'provider_cancellation_reason_id' => 'required|exists:provider_cancellation_reasons,id',
                'provider_cancellation_service' => 'nullable|string|max:255',
            ]);
            $cancelReason = ProviderCancellationReason::query()->find($request->input('provider_cancellation_reason_id'));
            if ($cancelReason && strcasecmp(trim((string) $cancelReason->name), 'Service not provided by us') === 0
                && trim((string) $request->input('provider_cancellation_service')) === '') {
                return response()->json(['message' => 'Enter which service they provide.'], 422);
            }
        }

        $holdService = app(\Modules\LeadManagement\Services\LeadHoldService::class);
        $isHold = ProviderLeadStatus::isHoldName($statusModel?->name);
        if ($isHold) {
            $request->validate([
                'provider_hold_reason_id' => 'required|exists:provider_hold_reasons,id',
            ]);
            $dataForOption = ['provider_hold_reason_id' => $request->input('provider_hold_reason_id')];
            $this->applyFollowupOption(
                $dataForOption,
                'provider_hold_reason',
                'provider_hold_reason_id',
                'provider_hold_reason_option_id',
                $request->input('provider_hold_reason_option_id')
            );
            $holdErrors = $holdService->providerErrors($request->all());
            if ($holdErrors !== []) {
                return response()->json(['message' => implode(' ', $holdErrors), 'hold_errors' => $holdErrors], 422);
            }
        }

        $data = $history && is_array($history->data) ? $history->data : [];
        $oldData = $data;
        $data['provider_lead_status_id'] = $statusId;
        if ($baseType === 'cancel') {
            $data['provider_cancellation_reason_id'] = $request->input('provider_cancellation_reason_id');
            $data['provider_cancellation_remarks'] = $request->input('provider_cancellation_remarks');
            $serviceText = trim((string) $request->input('provider_cancellation_service'));
            if ($serviceText !== '') {
                $data['provider_cancellation_service'] = mb_substr($serviceText, 0, 255);
            } else {
                unset($data['provider_cancellation_service']);
            }
            $data = $this->applyFollowupOption(
                $data,
                'provider_cancellation_reason',
                'provider_cancellation_reason_id',
                'provider_cancellation_reason_option_id',
                $request->input('provider_cancellation_reason_option_id')
            );
        } else {
            unset($data['provider_cancellation_reason_id'], $data['provider_cancellation_reason_option_id'], $data['provider_cancellation_remarks'], $data['provider_cancellation_service']);
        }

        if ($isHold) {
            $data = $holdService->clearProviderHold($data);
            $data = $holdService->applyProviderHold($lead, $data, $request->all());
            $data = $this->applyFollowupOption(
                $data,
                'provider_hold_reason',
                'provider_hold_reason_id',
                'provider_hold_reason_option_id',
                $request->input('provider_hold_reason_option_id')
            );
        } else {
            $data = $holdService->clearProviderHold($data);
        }

        $changeLogService->record(
            $lead->id,
            $changeLogService->buildTypeHistoryDiff(Lead::TYPE_PROVIDER, $oldData, $data)
        );

        if ($history) {
            $history->update(['data' => $data]);
        } else {
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => 'provider',
                'data' => $data,
                'created_by' => Auth::id(),
            ]);
        }

        $statusName = $statusModel?->name ?? '—';
        $statusColor = $statusModel && !empty($statusModel->color) ? $statusModel->color : '#0d6efd';
        if ($lead->isNonResponsive()) {
            $lead->non_responsive_at = null;
            $lead->non_responsive_by = null;
            $lead->non_responsive_remarks = null;
            if (! $isHold && ! in_array($baseType, ['completed', 'cancel'], true)) {
                $lead->next_followup_at = app(LeadFollowupService::class)->defaultNextFollowupAt();
            }
            $lead->save();
            $changeLogService->record($lead->id, [
                'non_responsive' => [
                    'label' => 'Non_Responsive',
                    'old' => 'Closed as non-responsive',
                    'new' => 'Cleared when status changed',
                ],
            ]);
        }
        app(LeadFollowupService::class)->clearPendingFollowupIfClosed($lead->fresh());
        app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());

        return response()->json(['success' => true, 'status_name' => $statusName, 'status_color' => $statusColor]);
    }

    public function updateTemperature(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if (! in_array($lead->lead_type, [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true)) {
            return response()->json(['message' => translate('Only_customer_and_provider_leads_have_a_temperature')], 422);
        }

        $validated = $request->validate([
            'lead_temperature' => 'required|in:'.implode(',', Lead::TEMPERATURES),
        ]);

        $history = LeadTypeHistory::currentFor((int) $lead->id, (string) $lead->lead_type);
        $oldData = $history && is_array($history->data) ? $history->data : [];
        $data = $oldData;
        $data['lead_temperature'] = $validated['lead_temperature'];

        $changeLogService = app(LeadChangeLogService::class);
        $changeLogService->record(
            $lead->id,
            $changeLogService->buildTypeHistoryDiff($lead->lead_type, $oldData, $data)
        );

        if ($history) {
            $history->update(['data' => $data]);
        } else {
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => $lead->lead_type,
                'data' => $data,
                'created_by' => Auth::id(),
            ]);
        }

        $lead->lead_temperature = $validated['lead_temperature'];
        $lead->save();

        return response()->json([
            'lead_temperature' => $lead->lead_temperature,
            'label' => Lead::leadTemperatureLabel($lead->lead_temperature),
        ]);
    }

    public function updateCustomerStatus(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return response()->json(['message' => translate('Lead_is_not_a_customer')], 422);
        }

        $changeLogService = app(LeadChangeLogService::class);
        $validated = $request->validate([
            'customer_lead_status_id' => 'nullable|exists:customer_lead_statuses,id',
            'cancellation_reason_id' => 'nullable|exists:lead_cancellation_reasons,id',
            'cancellation_reason_option_id' => 'nullable|integer',
            'cancellation_remarks' => 'nullable|string|max:1000',
            'hold_reason_id' => 'nullable|exists:lead_hold_reasons,id',
            'hold_reason_option_id' => 'nullable|integer',
            'hold_remarks' => 'nullable|string|max:1000',
            'hold_followup_at' => 'nullable|date',
            'hold_answers' => 'nullable',
        ]);
        $statusId = $validated['customer_lead_status_id'] ?? null;

        $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);

        if (($statusId === null || $statusId === '') && !$history) {
            $statusId = CustomerLeadStatus::defaultPendingStatusId();
        }

        $statusModel = $statusId ? CustomerLeadStatus::find($statusId) : null;
        $baseType = $statusModel?->base_type ?? 'pending';

        if (CustomerLeadStatus::isBookedBaseType($baseType)) {
            return response()->json([
                'message' => 'Create a booking for this lead to mark it booked.',
            ], 422);
        }

        if ($baseType === 'cancel') {
            $request->validate([
                'cancellation_reason_id' => 'required|exists:lead_cancellation_reasons,id',
            ]);
        }

        $holdService = app(\Modules\LeadManagement\Services\LeadHoldService::class);
        $isHold = CustomerLeadStatus::isHoldName($statusModel?->name);
        if ($isHold) {
            $request->validate([
                'hold_reason_id' => 'required|exists:lead_hold_reasons,id',
            ]);
            $dataForOption = ['hold_reason_id' => $request->input('hold_reason_id')];
            $this->applyFollowupOption(
                $dataForOption,
                'hold_reason',
                'hold_reason_id',
                'hold_reason_option_id',
                $request->input('hold_reason_option_id')
            );
            $holdErrors = $holdService->customerErrors($lead, $request->all());
            if ($holdErrors !== []) {
                return response()->json(['message' => implode(' ', $holdErrors), 'hold_errors' => $holdErrors], 422);
            }
        }

        $data = $history && is_array($history->data) ? $history->data : [];
        $oldData = $data;
        $data['customer_lead_status_id'] = $statusId;
        if ($baseType === 'cancel') {
            $data['cancellation_reason_id'] = $request->input('cancellation_reason_id');
            $data['cancellation_remarks'] = $request->input('cancellation_remarks');
            $data = $this->applyFollowupOption(
                $data,
                'cancellation_reason',
                'cancellation_reason_id',
                'cancellation_reason_option_id',
                $request->input('cancellation_reason_option_id')
            );
            $progressService = app(\Modules\LeadManagement\Services\LeadProgressService::class);
            $request->validate([
                'progress_quoted_price' => 'nullable|numeric|min:0|max:99999999',
                'progress_customer_budget' => 'nullable|numeric|min:0|max:99999999',
                'progress_budget_unknown' => 'nullable|boolean',
                'progress_discussion_mode' => 'nullable|string|max:32',
                'progress_quoted_by' => 'nullable|string|max:32',
                'progress_second_provider_checked' => 'nullable|boolean',
                'progress_fee_type' => 'nullable|string|max:24',
                'progress_fee_amount' => 'nullable|numeric|min:0|max:99999999',
                'progress_competitor_name' => 'nullable|string|max:120',
                'progress_cancel_detail' => 'nullable|string|max:255',
                'progress_customer_needed_at' => 'nullable|date',
                'progress_slot_offered_at' => 'nullable|date',
                'progress_cancel_answers' => 'nullable',
                'progress_provider_attempts' => 'nullable',
            ]);
            $progressService->applyCancelCapture($lead, $request->all());
            $closeErrors = $progressService->closeErrors(
                $lead,
                'cancel',
                (int) $data['cancellation_reason_id'],
                ! empty($data['cancellation_reason_option_id']) ? (int) $data['cancellation_reason_option_id'] : null,
                $data['cancellation_remarks'] ?? null
            );
            if ($closeErrors !== []) {
                return response()->json(['message' => implode(' ', $closeErrors), 'close_errors' => $closeErrors], 422);
            }
        } else {
            unset($data['cancellation_reason_id'], $data['cancellation_reason_option_id'], $data['cancellation_remarks']);
        }

        if ($isHold) {
            $data = $holdService->clearCustomerHold($data);
            $data = $holdService->applyCustomerHold($lead, $data, $request->all());
            $data = $this->applyFollowupOption(
                $data,
                'hold_reason',
                'hold_reason_id',
                'hold_reason_option_id',
                $request->input('hold_reason_option_id')
            );
        } else {
            $data = $holdService->clearCustomerHold($data);
        }

        $changeLogService->record(
            $lead->id,
            $changeLogService->buildTypeHistoryDiff(Lead::TYPE_CUSTOMER, $oldData, $data)
        );

        if ($history) {
            $history->update(['data' => $data]);
        } else {
            LeadTypeHistory::create([
                'lead_id' => $lead->id,
                'type' => 'customer',
                'data' => $data,
                'created_by' => Auth::id(),
            ]);
        }

        $statusName = $statusModel?->name ?? '—';
        $statusColor = $statusModel && !empty($statusModel->color) ? $statusModel->color : '#0d6efd';
        if ($lead->isNonResponsive()) {
            $lead->non_responsive_at = null;
            $lead->non_responsive_by = null;
            $lead->non_responsive_remarks = null;
            if (! $isHold && ! in_array($baseType, ['completed', 'cancel', 'booked'], true)) {
                $lead->next_followup_at = app(LeadFollowupService::class)->defaultNextFollowupAt();
            }
            $lead->save();
            $changeLogService->record($lead->id, [
                'non_responsive' => [
                    'label' => 'Non_Responsive',
                    'old' => 'Closed as non-responsive',
                    'new' => 'Cleared when status changed',
                ],
            ]);
        }

        app(LeadFollowupService::class)->clearPendingFollowupIfClosed($lead->fresh());
        app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead->fresh());

        try {
            if ($baseType === 'cancel') {
                app(LeadHuntingBoardService::class)->unpublishIfPublished(
                    $lead->fresh(),
                    LeadHuntingBoardService::UNPUBLISH_CANCELLED,
                    'Automatically unpublished when the lead was cancelled.'
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }

        if (\Modules\LeadManagement\Services\LeadProgressService::ready()) {
            app(\Modules\LeadManagement\Services\LeadProgressService::class)->syncLifecycle($lead->fresh());
        }

        return response()->json(['success' => true, 'status_name' => $statusName, 'status_color' => $statusColor]);
    }

    public function saveBookingQuestions(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return response()->json(['message' => translate('Lead_is_not_a_customer')], 422);
        }

        $request->merge([
            'zone_id' => $request->input('zone_id') ?: null,
            'service_category' => $request->input('service_category') ?: null,
            'service_subcategory' => $request->input('service_subcategory') ?: null,
            'area_id' => $request->input('area_id') ?: null,
            'estimated_service_at' => $request->input('estimated_service_at') ?: null,
            'service_description' => $request->input('service_description') ?: null,
            'progress_urgency' => $request->input('progress_urgency') ?: null,
            'progress_discussion_mode' => $request->input('progress_discussion_mode') ?: null,
        ]);
        $request->validate([
            'zone_id' => 'nullable|exists:zones,id',
            'service_category' => 'nullable|exists:categories,id',
            'service_subcategory' => 'nullable|exists:categories,id',
            'area_id' => 'nullable|string|max:255',
            'estimated_service_at' => 'nullable|string|max:255',
            'service_description' => 'nullable|string|max:1000',
            'progress_urgency' => 'nullable|in:'.implode(',', array_keys(\Modules\LeadManagement\Support\LeadProgressCatalog::URGENCY)),
            'progress_discussion_mode' => 'nullable|in:'.implode(',', array_keys(\Modules\LeadManagement\Support\LeadProgressCatalog::DISCUSSION_MODES)),
            'progress_quoted_price' => 'nullable|numeric|min:0|max:99999999',
            'progress_customer_budget' => 'nullable|numeric|min:0|max:99999999',
            'progress_budget_unknown' => 'nullable|boolean',
            'progress_price_agreed' => 'nullable|boolean',
            'progress_customer_price_note' => 'nullable|string|max:500',
            'progress_price_quoted' => 'nullable|boolean',
            'progress_no_quote' => 'nullable|boolean',
            'allow_incomplete' => 'nullable|boolean',
            'context' => 'nullable|string|max:32',
            'in_modal' => 'nullable|boolean',
            'indian_booking_phone' => 'nullable|string|max:32',
        ]);

        $progressService = app(\Modules\LeadManagement\Services\LeadProgressService::class);
        $changeLogService = app(LeadChangeLogService::class);
        $oldData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_CUSTOMER);
        try {
            $progressService->applyBookedDetails($lead, $request->all());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $newData = $this->latestTypeHistoryData($lead->id, Lead::TYPE_CUSTOMER);
        if ($oldData !== $newData) {
            $changeLogService->record(
                $lead->id,
                $changeLogService->buildTypeHistoryDiff(Lead::TYPE_CUSTOMER, $oldData, $newData)
            );
        }

        $lead = $lead->fresh() ?? $lead;
        $questions = $progressService->bookingQuestions($lead);
        if (! $questions['ready'] && ! $request->boolean('allow_incomplete')) {
            return response()->json([
                'message' => $progressService->bookingQuestionsMessage($questions) ?: 'Fill the missing booking details.',
                'booking_questions_missing' => true,
                'booking_questions' => $questions,
            ], 422);
        }

        $context = (string) $request->input('context', $request->boolean('in_modal') ? 'lead_modal' : 'lead');
        $createUrl = route('admin.booking.create-from-lead', [
            'lead' => $lead->id,
            'context' => $context === 'lead_modal' ? 'lead_modal' : 'lead',
            'workflow_confirmed' => 1,
            'questions_complete' => 1,
        ]);

        return response()->json([
            'success' => true,
            'booking_questions' => $questions,
            'create_url' => $createUrl,
        ]);
    }

    public function updateCustomerTags(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return response()->json(['message' => translate('Lead_is_not_a_customer')], 422);
        }

        $validated = $request->validate([
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'exists:customer_lead_tags,id',
        ]);
        $tagIds = $validated['tag_ids'] ?? [];
        $oldTagIds = $lead->customerLeadTags()->pluck('customer_lead_tags.id')->all();
        $changeLogService = app(LeadChangeLogService::class);
        $changeLogService->record(
            $lead->id,
            $changeLogService->buildCustomerTagsDiff($oldTagIds, $tagIds)
        );
        $lead->customerLeadTags()->sync($tagIds);

        $tags = $lead->customerLeadTags()
            ->orderBy('customer_lead_tags.name')
            ->get(['customer_lead_tags.id as id', 'customer_lead_tags.name as name', 'customer_lead_tags.color as color']);
        return response()->json([
            'success' => true,
            'tags' => $tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color ?? '#0d6efd'])->values()->all(),
        ]);
    }

    public function storeCustomerLeadTag(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'color' => 'nullable|string|max:20',
        ]);
        $tag = CustomerLeadTag::create([
            'name' => $validated['name'],
            'color' => $validated['color'] ?? '#0d6efd',
            'is_active' => true,
        ]);
        return response()->json([
            'success' => true,
            'tag' => ['id' => $tag->id, 'name' => $tag->name, 'color' => $tag->color ?? '#0d6efd'],
        ]);
    }

    protected function saveCustomerUrgency(Lead $lead, ?string $urgency, bool $overwrite = false): void
    {
        $urgency = trim((string) $urgency);

        try {
            $progressService = app(\Modules\LeadManagement\Services\LeadProgressService::class);
            $progress = $progressService->ensure($lead);
            if (! $progress) {
                return;
            }
            if ($urgency !== '' && isset(\Modules\LeadManagement\Support\LeadProgressCatalog::URGENCY[$urgency]) && ($overwrite || empty($progress->urgency))) {
                $progress->urgency = $urgency;
                $progress->save();
            }
            $progressService->autoAdvance($lead->fresh() ?? $lead, $progress->fresh() ?? $progress);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Resolve an Area input (an existing id or a new free-typed name from Select2 tags) into an area id.
     */
    protected function resolveAreaId($raw, ?string $zoneId = null): ?int
    {
        return CustomerLeadArea::resolveId($raw, $zoneId);
    }

    protected function redirectToLeadShow(Request $request, int $leadId)
    {
        $url = route('admin.lead.show', $leadId);
        if ($request->boolean('in_modal')) {
            $url .= '?in_modal=1';
        }

        return redirect($url);
    }

    /**
     * @return array<string, mixed>
     */
    protected function latestTypeHistoryData(int $leadId, string $type): array
    {
        $history = LeadTypeHistory::currentFor($leadId, $type);

        return ($history && is_array($history->data)) ? $history->data : [];
    }

    /**
     * Keep free-text service-time preferences when the datetime-local field is empty.
     */
    protected function preserveUnparseableEstimatedServiceAt(mixed $existing): mixed
    {
        if ($existing === null || $existing === '') {
            return null;
        }

        try {
            \Carbon\Carbon::parse($existing);

            return null;
        } catch (\Throwable) {
            return $existing;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>|null
     */
    protected function mergeCancellationIntoTypeData(
        Request $request,
        array $data,
        array $existing,
        ?string $baseType,
        string $reasonKey,
        string $remarksKey,
        ?string $optionKey = null,
        ?string $reasonType = null
    ): ?array {
        if ($baseType !== 'cancel') {
            unset($data[$reasonKey], $data[$remarksKey]);
            if ($optionKey) {
                unset($data[$optionKey]);
            }

            return $data;
        }

        $reasonId = $request->input($reasonKey) ?: ($existing[$reasonKey] ?? null);
        if (empty($reasonId)) {
            return null;
        }

        $data[$reasonKey] = $reasonId;
        $submittedRemarks = $request->input($remarksKey);
        if ($submittedRemarks !== null && $submittedRemarks !== '') {
            $data[$remarksKey] = $submittedRemarks;
        } elseif (array_key_exists($remarksKey, $existing)) {
            $data[$remarksKey] = $existing[$remarksKey];
        }

        if ($optionKey && $reasonType) {
            $rawOptionId = $request->exists($optionKey)
                ? $request->input($optionKey)
                : ($existing[$optionKey] ?? null);
            $data = $this->applyFollowupOption($data, $reasonType, $reasonKey, $optionKey, $rawOptionId);
        }

        return $data;
    }

    /**
     * @param  array<int, array{label: string, value: string}>  $rows
     */
    protected function appendReasonFollowupRow(array &$rows, mixed $reasonModel, mixed $optionId): void
    {
        if ($optionId === null || $optionId === '' || ! $reasonModel) {
            return;
        }

        $option = $reasonModel->options?->first(fn ($option) => (int) $option->id === (int) $optionId);
        $rows[] = [
            'label' => $reasonModel->followup_label ?: translate('Details'),
            'value' => $option?->name ?? '—',
        ];
    }

    /**
     * @param  array<int, array{label: string, value: string}>  $rows
     * @param  array<string, mixed>  $answers
     */
    protected function appendHoldAnswerRows(array &$rows, array $answers): void
    {
        $labels = [
            'said' => 'What they said',
            'waiting_on' => 'Waiting on',
            'who_deciding' => 'Who is deciding',
            'quoted_price' => 'Quote (₹)',
            'customer_budget' => 'Customer budget (₹)',
            'budget_unknown' => 'Budget not shared',
            'provider_name' => 'Provider',
            'provider_said' => 'What the provider said',
            'provider_reply_at' => 'Provider will respond',
            'blocker' => 'Blocking the job',
            'ready_at' => 'Job ready at',
            'payment_type' => 'Payment',
            'payment_amount' => 'Payment amount (₹)',
            'pay_at' => 'Customer will pay at',
            'away_until' => 'Customer back at',
            'busy_until' => 'Provider free at',
            'docs_needed' => 'Documents or checks',
            'callback_at' => 'Call time',
            'last_spoke_at' => 'Last spoke at',
        ];
        foreach ($labels as $key => $label) {
            $value = trim((string) ($answers[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            if ($key === 'budget_unknown') {
                $value = $value === '1' ? 'Yes' : $value;
            }
            if ($key === 'payment_type') {
                $value = \Modules\LeadManagement\Support\LeadProgressCatalog::HOLD_PAYMENT_TYPES[$value] ?? $value;
            }
            if (str_ends_with($key, '_at') || $key === 'away_until' || $key === 'busy_until') {
                $value = $this->formatEstimatedServiceAtForDisplay($value);
            }
            $rows[] = ['label' => $label, 'value' => $value];
        }
    }

    /**
     * Web bookings may store a free-text preference (e.g. "Flexible — any evening")
     * instead of a parseable datetime.
     */
    protected function formatEstimatedServiceAtForDisplay(mixed $est): string
    {
        if ($est === null || $est === '') {
            return '—';
        }

        if (!is_scalar($est)) {
            return '—';
        }

        $est = trim((string) $est);
        if ($est === '') {
            return '—';
        }

        try {
            return \Carbon\Carbon::parse($est)->format('d F Y h:i a');
        } catch (\Throwable) {
            return $est;
        }
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    protected function resolveTypeHistoryDisplay(?LeadTypeHistory $typeHistory, string $leadType, ?string $leadTemperature = null): array
    {
        if (!$typeHistory || !is_array($typeHistory->data)) {
            return [];
        }

        $data = $typeHistory->data;
        $rows = [];

        if ($leadType === 'invalid') {
            $reasonModel = isset($data['invalid_reason_id'])
                ? LeadInvalidReason::with('options')->find($data['invalid_reason_id'])
                : null;
            $invalidArea = isset($data['area_id']) ? CustomerLeadArea::find($data['area_id']) : null;
            $rows[] = ['label' => translate('Reason'), 'value' => $reasonModel?->name ?? '—'];
            $this->appendReasonFollowupRow($rows, $reasonModel, $data['invalid_reason_option_id'] ?? null);
            $rows[] = ['label' => translate('Area'), 'value' => $invalidArea?->name ?? '—'];
            $rows[] = ['label' => translate('Remarks'), 'value' => $data['invalid_remarks'] ?? '—'];
        } elseif ($leadType === 'future_customer') {
            $reasonModel = isset($data['future_customer_reason_id'])
                ? LeadFutureCustomerReason::with('options')->find($data['future_customer_reason_id'])
                : null;
            $rows[] = ['label' => translate('Reason'), 'value' => $reasonModel?->name ?? '—'];
            if (! empty($data['future_customer_reason_option_id'])) {
                $optionId = (int) $data['future_customer_reason_option_id'];
                $option = $reasonModel?->options->first(fn ($option) => (int) $option->id === $optionId);
                $rows[] = [
                    'label' => $reasonModel?->followup_label ?: translate('Details'),
                    'value' => $option?->name ?? '—',
                ];
            }
            if (! empty($data['area_id'])) {
                $futureArea = CustomerLeadArea::find($data['area_id']);
                $rows[] = ['label' => translate('Area'), 'value' => $futureArea?->name ?? '—'];
            }
            $rows[] = ['label' => translate('Remarks'), 'value' => $data['future_customer_remarks'] ?? '—'];
        } elseif ($leadType === 'future_provider') {
            $reasonModel = isset($data['future_provider_reason_id'])
                ? LeadFutureProviderReason::with('options')->find($data['future_provider_reason_id'])
                : null;
            $futureArea = isset($data['area_id']) ? CustomerLeadArea::find($data['area_id']) : null;
            $rows[] = ['label' => translate('Reason'), 'value' => $reasonModel?->name ?? '—'];
            $this->appendReasonFollowupRow($rows, $reasonModel, $data['future_provider_reason_option_id'] ?? null);
            $rows[] = ['label' => translate('Area'), 'value' => $futureArea?->name ?? '—'];
            $rows[] = ['label' => translate('Remarks'), 'value' => $data['future_provider_remarks'] ?? '—'];
        } elseif ($leadType === 'customer') {
            $zone = isset($data['zone_id']) ? Zone::withoutGlobalScopes()->find($data['zone_id']) : null;
            $category = isset($data['service_category']) ? Category::withoutGlobalScopes()->find($data['service_category']) : null;
            $subCategory = isset($data['service_subcategory']) ? Category::withoutGlobalScopes()->find($data['service_subcategory']) : null;
            $service = isset($data['service_name']) ? Service::withoutGlobalScopes()->find($data['service_name']) : null;
            $customerStatus = isset($data['customer_lead_status_id']) ? CustomerLeadStatus::find($data['customer_lead_status_id']) : null;

            $area = isset($data['area_id']) ? CustomerLeadArea::find($data['area_id']) : null;
            $rows[] = ['label' => translate('Lead_Temperature'), 'value' => Lead::leadTemperatureLabel($data['lead_temperature'] ?? $leadTemperature)];
            $rows[] = ['label' => translate('Zone'), 'value' => $zone?->name ?? ($data['zone_id'] ?? '—')];
            $rows[] = ['label' => translate('Area'), 'value' => $area?->name ?? '—'];
            $rows[] = ['label' => translate('Category'), 'value' => $category?->name ?? '—'];
            $rows[] = ['label' => translate('Sub_Category'), 'value' => $subCategory?->name ?? '—'];
            $rows[] = ['label' => translate('Service'), 'value' => $service?->name ?? '—'];
            $rows[] = ['label' => translate('Select_Service_Variant'), 'value' => $data['variant_key'] ?? '—'];
            $jobDetails = $data['service_description'] ?? null;
            if (app(\Modules\LeadManagement\Services\LeadCreateJobFillService::class)->isPlaceholderText($jobDetails) && trim((string) $jobDetails) !== '') {
                $jobDetails = null;
            }
            $rows[] = [
                'label' => translate('Service_Additional_Details_(Optional)'),
                'value' => $jobDetails ?: '—',
                'full' => true,
            ];
            $rows[] = ['label' => translate('Estimated_Date_Time_of_Service'), 'value' => $this->formatEstimatedServiceAtForDisplay($data['estimated_service_at'] ?? null)];
            $estValue = $data['estimated_service_value'] ?? null;
            $rows[] = [
                'label' => translate('Estimated_Service_Value') . ' (' . translate('optional') . ')',
                'value' => is_numeric($estValue) ? with_currency_symbol((float) $estValue) : '—',
            ];
            $rows[] = ['label' => translate('Customer_Lead_Status'), 'value' => $customerStatus?->name ?? '—'];
            if (!empty($data['hold_reason_id'])) {
                $holdReason = LeadHoldReason::with('options')->find($data['hold_reason_id']);
                $rows[] = ['label' => 'Why put on hold', 'value' => $holdReason?->name ?? '—'];
                $this->appendReasonFollowupRow($rows, $holdReason, $data['hold_reason_option_id'] ?? null);
                $this->appendHoldAnswerRows($rows, is_array($data['hold_answers'] ?? null) ? $data['hold_answers'] : []);
                if (!empty($data['hold_followup_at'])) {
                    $rows[] = ['label' => 'Follow up at', 'value' => $this->formatEstimatedServiceAtForDisplay($data['hold_followup_at'])];
                }
            }
            if (!empty($data['hold_remarks'])) {
                $rows[] = ['label' => 'Hold remarks', 'value' => $data['hold_remarks']];
            }
            if (!empty($data['cancellation_reason_id'])) {
                $cancelReason = LeadCancellationReason::with('options')->find($data['cancellation_reason_id']);
                $rows[] = ['label' => translate('Customer_cancellation_reasons'), 'value' => $cancelReason?->name ?? '—'];
                $this->appendReasonFollowupRow($rows, $cancelReason, $data['cancellation_reason_option_id'] ?? null);
                $answers = \Modules\LeadManagement\Entities\LeadProgress::query()
                    ->where('lead_id', $typeHistory->lead_id)
                    ->first()?->cancel_answers;
                $requestedService = trim((string) (is_array($answers) ? ($answers['requested_service'] ?? '') : ''));
                if ($requestedService !== '') {
                    $rows[] = ['label' => 'Which service they asked for', 'value' => $requestedService];
                }
            }
            if (!empty($data['cancellation_remarks'])) {
                $rows[] = ['label' => translate('Cancellation_Remarks'), 'value' => $data['cancellation_remarks']];
            }
            if (!empty($data['temporary_provider_id'])) {
                $tempProvider = Provider::find($data['temporary_provider_id']);
                $tempLabel = $tempProvider
                    ? trim(($tempProvider->company_name ?? '') . ($tempProvider->contact_person_name ? ' — ' . $tempProvider->contact_person_name : ''))
                    : (string) $data['temporary_provider_id'];
                if ($tempProvider) {
                    $tempLabel = '<a href="' . route('admin.provider.details', $tempProvider->id) . '">' . e($tempLabel ?: translate('Provider')) . '</a>';
                }
                $rows[] = ['label' => translate('Temporary_Provider'), 'value' => $tempLabel, 'raw' => true];
            }
            $headerStatusColor = $customerStatus && !empty($customerStatus->color) ? $customerStatus->color : '#0d6efd';
            return ['rows' => $rows, 'header_status' => $customerStatus?->name ?? '—', 'header_status_color' => $headerStatusColor];
        } elseif ($leadType === 'provider') {
            $district = isset($data['district_id']) ? District::find($data['district_id']) : null;
            $status = isset($data['provider_lead_status_id']) ? ProviderLeadStatus::find($data['provider_lead_status_id']) : null;
            $leadZoneIds = $this->providerLeadZoneIdsFromData($data);
            $zoneLabels = [];
            foreach ($leadZoneIds as $zid) {
                $zn = Zone::withoutGlobalScopes()->find($zid)?->name;
                if ($zn) {
                    $zoneLabels[] = $zn;
                }
            }
            $zoneDisplay = $zoneLabels !== [] ? implode(', ', $zoneLabels) : '—';
            $providerCategory = isset($data['provider_service_category']) ? Category::withoutGlobalScopes()->find($data['provider_service_category']) : null;
            $providerSubCategory = isset($data['provider_service_subcategory']) ? Category::withoutGlobalScopes()->find($data['provider_service_subcategory']) : null;

            $basic = [
                ['label' => translate('Lead_Temperature'), 'value' => Lead::leadTemperatureLabel($data['lead_temperature'] ?? $leadTemperature)],
                ['label' => translate('District'), 'value' => $district?->name ?? '—'],
                ['label' => translate('Full_Address'), 'value' => $data['full_address'] ?? '—'],
                ['label' => translate('Service_Areas'), 'value' => $data['service_areas'] ?? '—'],
            ];
            $providerArea = isset($data['area_id']) ? CustomerLeadArea::find($data['area_id']) : null;
            $service = [
                ['label' => translate('Zone'), 'value' => $zoneDisplay],
                ['label' => translate('Area'), 'value' => $providerArea?->name ?? '—'],
                ['label' => translate('Service_Category'), 'value' => $providerCategory?->name ?? (is_string($data['provider_service_category'] ?? null) ? ($data['provider_service_category'] ?? '—') : '—')],
                ['label' => translate('Sub_Category'), 'value' => $providerSubCategory?->name ?? '—'],
                ['label' => translate('Service_Details'), 'value' => $data['provider_service_details'] ?? '—'],
            ];
            if (!empty($data['provider_hold_reason_id'])) {
                $holdReason = ProviderHoldReason::with('options')->find($data['provider_hold_reason_id']);
                $service[] = ['label' => 'Why put on hold', 'value' => $holdReason?->name ?? '—'];
                $this->appendReasonFollowupRow($service, $holdReason, $data['provider_hold_reason_option_id'] ?? null);
                $this->appendHoldAnswerRows($service, is_array($data['hold_answers'] ?? null) ? $data['hold_answers'] : []);
                if (!empty($data['hold_followup_at'])) {
                    $service[] = ['label' => 'Follow up at', 'value' => $this->formatEstimatedServiceAtForDisplay($data['hold_followup_at'])];
                }
            }
            if (!empty($data['provider_hold_remarks'])) {
                $service[] = ['label' => 'Hold remarks', 'value' => $data['provider_hold_remarks']];
            }
            if (!empty($data['provider_cancellation_reason_id'])) {
                $cancelReason = ProviderCancellationReason::with('options')->find($data['provider_cancellation_reason_id']);
                $service[] = ['label' => translate('Provider_cancellation_reasons'), 'value' => $cancelReason?->name ?? '—'];
                $this->appendReasonFollowupRow($service, $cancelReason, $data['provider_cancellation_reason_option_id'] ?? null);
            }
            if (!empty($data['provider_cancellation_service'])) {
                $service[] = ['label' => 'Which service they provide', 'value' => $data['provider_cancellation_service']];
            }
            if (!empty($data['provider_cancellation_remarks'])) {
                $service[] = ['label' => translate('Cancellation_Remarks'), 'value' => $data['provider_cancellation_remarks']];
            }
            $headerStatusColor = $status && !empty($status->color) ? $status->color : '#0d6efd';
            return ['basic' => $basic, 'service' => $service, 'header_status' => $status?->name ?? '—', 'header_status_color' => $headerStatusColor];
        }

        return $rows;
    }

    /**
     * @param \Illuminate\Support\Collection<int, Lead> $leads
     * @return array<int, array{is_open: bool, label: string, badge_class: string}>
     */
    protected function buildLeadStatusMeta(\Illuminate\Support\Collection $leads): array
    {
        return app(LeadOpenStatusService::class)->buildLeadStatusMeta($leads);
    }

    /**
     * @param \Illuminate\Support\Collection<int, CustomerLeadStatus>|null $customerStatuses
     * @param \Illuminate\Support\Collection<int, ProviderLeadStatus>|null $providerStatuses
     */
    protected function isLeadOpenByTypeHistory(
        Lead $lead,
        ?LeadTypeHistory $typeHistory,
        ?\Illuminate\Support\Collection $customerStatuses = null,
        ?\Illuminate\Support\Collection $providerStatuses = null
    ): bool {
        return app(LeadOpenStatusService::class)->isLeadOpenByTypeHistory(
            $lead,
            $typeHistory,
            $customerStatuses,
            $providerStatuses
        );
    }

    protected function leadTypeRequiresMandatoryFollowup(string $leadType): bool
    {
        return app(LeadFollowupService::class)->leadTypeRequiresMandatoryFollowup($leadType);
    }

    protected function leadRequiresMandatoryFollowup(Lead $lead): bool
    {
        $typeHistory = LeadTypeHistory::currentFor((int) $lead->id, (string) $lead->lead_type);

        return $this->isLeadOpenByTypeHistory($lead, $typeHistory);
    }

    protected function redirectIfLeadCannotTakeFollowup(Request $request, Lead $lead): ?RedirectResponse
    {
        if (app(LeadFollowupService::class)->leadAllowsPendingFollowup($lead)) {
            return null;
        }

        toastr()->error(translate('Closed_leads_do_not_need_a_follow_up'));

        return $this->redirectAfterFollowup($request, $lead);
    }

    public function storeFollowup(Request $request, int $leadId): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $lead = Lead::findOrFail($leadId);
        if ($redirect = $this->redirectIfLeadCannotTakeFollowup($request, $lead)) {
            return $redirect;
        }
        $requiresNext = $this->leadRequiresMandatoryFollowup($lead);
        $followupMode = $request->input('followup_mode', 'add');
        $followupAction = $followupMode === 'take'
            ? (string) $request->input('followup_action', '')
            : LeadFollowup::STATUS_TAKEN;

        if ($followupMode === 'take' && ! in_array($followupAction, [LeadFollowup::STATUS_TAKEN, LeadFollowup::STATUS_RESCHEDULE], true)) {
            $message = translate('Select_taken_or_reschedule_first');
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['ok' => false, 'message' => $message], 422);
            }

            return back()->withErrors(['followup_action' => $message])->withInput();
        }

        if (! in_array($followupAction, LeadFollowup::FOLLOWUP_STATUSES, true)) {
            $followupAction = LeadFollowup::STATUS_TAKEN;
        }

        if ($followupAction === LeadFollowup::STATUS_RESCHEDULE) {
            return $this->storeRescheduledFollowup($request, $lead, $requiresNext);
        }

        $request->merge(['remarks' => trim((string) $request->input('remarks', ''))]);

        $remarksRules = $followupMode === 'take'
            ? ['required', 'string', 'min:12', 'max:1000']
            : ['nullable', 'string', 'max:1000'];

        $request->merge(['followup_at' => now()->format('Y-m-d H:i:s')]);

        $validated = $request->validate([
            'followup_at' => 'required|date',
            'remarks' => $remarksRules,
            'contact_channel' => [$followupMode === 'take' ? 'required' : 'nullable', 'in:' . implode(',', LeadFollowup::CONTACT_CHANNELS)],
            'recording' => voice_recording_file_rules(),
            'proof' => ['nullable', 'file', 'max:10240'],
            'urgency' => ['nullable', 'in:' . implode(',', LeadFollowup::URGENCIES)],
            'next_followup_at' => [
                Rule::requiredIf(fn () => $requiresNext),
                'nullable',
                'date',
                'after:now',
            ],
            'next_followup_reason' => [
                Rule::requiredIf(fn () => filled($request->input('next_followup_at'))),
                'nullable',
                'string',
                'max:1000',
            ],
        ], [
            'next_followup_at.required' => translate('Next_follow_up_date_is_required'),
            'next_followup_at.after' => translate('Reschedule_date_must_be_in_the_future'),
            'next_followup_reason.required' => translate('Next_follow_up_reason_is_required'),
            'recording.mimetypes' => translate('Please_upload_a_valid_audio_recording'),
            'remarks.required' => translate('Follow_up_remarks_required'),
            'remarks.min' => translate('Call_wrapup_remarks_hint'),
        ]);

        if ($followupMode === 'take') {
            $lock = app(\Modules\AdminModule\Services\FollowupLockService::class);
            $channel = (string) ($validated['contact_channel'] ?? '');
            $dueAt = $lead->next_followup_at ? \Carbon\Carbon::parse($lead->next_followup_at) : now();
            $hasCall = $lock->leadHasCallSince($lead, $dueAt);
            $hasProof = $request->hasFile('proof');
            if ($request->boolean('followup_lock')) {
                if ($error = $lock->takenContactError($channel, $hasCall, $hasProof)) {
                    if ($request->expectsJson() || $request->ajax()) {
                        return response()->json(['ok' => false, 'message' => $error], 422);
                    }

                    return back()->withErrors(['contact_channel' => $error])->withInput();
                }
            } elseif ($channel === LeadFollowup::CHANNEL_WHATSAPP && ! $hasProof) {
                $error = translate('WhatsApp_follow_up_needs_proof');
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['ok' => false, 'message' => $error], 422);
                }

                return back()->withErrors(['proof' => $error])->withInput();
            }
        }

        if (($validated['contact_channel'] ?? null) !== LeadFollowup::CHANNEL_CALL && $request->hasFile('recording')) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['recording' => translate('Voice_recording_is_only_allowed_for_call_follow_ups')]);
        }

        $recordingData = [];
        if (($validated['contact_channel'] ?? null) === LeadFollowup::CHANNEL_CALL && $request->hasFile('recording')) {
            $recording = $request->file('recording');
            $extension = $recording->getClientOriginalExtension() ?: 'webm';
            $storedName = file_uploader('lead-followups/', $extension, $recording);

            if ($storedName === 'def.png') {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['recording' => translate('Failed_to_upload_voice_recording')]);
            }

            $recordingData = [
                'recording_path' => $storedName,
                'recording_disk' => getDisk(),
                'recording_mime' => $recording->getMimeType(),
                'recording_original_name' => $recording->getClientOriginalName(),
            ];
        }

        if (($validated['contact_channel'] ?? null) === LeadFollowup::CHANNEL_WHATSAPP && $request->hasFile('proof')) {
            $proofData = app(\Modules\AdminModule\Services\FollowupLockService::class)->storeWhatsappProof($request->file('proof'), 'lead-followups/');
            if (is_string($proofData)) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['ok' => false, 'message' => $proofData], 422);
                }

                return back()->withErrors(['proof' => $proofData])->withInput();
            }
            $recordingData = $proofData;
        }

        $nextReason = isset($validated['next_followup_reason'])
            ? trim((string) $validated['next_followup_reason'])
            : null;
        $nextReason = $nextReason !== '' ? $nextReason : null;

        LeadFollowup::create(array_merge([
            'lead_id' => $lead->id,
            'followup_at' => $validated['followup_at'],
            'due_followup_at' => $lead->next_followup_at,
            'remarks' => $validated['remarks'] ?? null,
            'contact_channel' => $validated['contact_channel'] ?? null,
            'followup_status' => LeadFollowup::STATUS_TAKEN,
            'urgency' => $validated['urgency'] ?? LeadFollowup::URGENCY_MEDIUM,
            'next_followup_at' => $validated['next_followup_at'] ?? null,
            'next_followup_reason' => $nextReason,
            'created_by' => Auth::id(),
        ], $recordingData));

        $changeLogs = app(LeadChangeLogService::class);
        $dueAt = $lead->next_followup_at;
        $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $dueAt, $validated['followup_at']);
        $changeLogs->recordFollowupTaken(
            (int) $lead->id,
            $dueAt,
            $validated['followup_at'],
            $validated['remarks'] ?? null
        );

        app(LeadFollowupService::class)->syncPendingFollowupAfterAction(
            $lead,
            $validated['next_followup_at'] ?? null,
            $nextReason,
            $requiresNext
        );

        toastr()->success(translate('Follow_up_added_successfully'));

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => true, 'message' => translate('Follow_up_added_successfully')]);
        }

        return $this->redirectAfterFollowup($request, $lead);
    }

    protected function storeRescheduledFollowup(Request $request, Lead $lead, bool $requiresNext): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $lateReschedule = $lead->next_followup_at && $lead->next_followup_at->isPast();
        if (! filled($request->input('next_followup_reason')) && filled($lead->next_followup_reason)) {
            $request->merge(['next_followup_reason' => $lead->next_followup_reason]);
        }
        $validated = $request->validate([
            'remarks' => [$lateReschedule ? 'required' : 'nullable', 'string', 'max:1000', $lateReschedule ? 'min:12' : 'nullable'],
            'urgency' => ['nullable', 'in:' . implode(',', LeadFollowup::URGENCIES)],
            'next_followup_at' => [
                Rule::requiredIf(fn () => $requiresNext),
                'nullable',
                'date',
                'after:now',
            ],
            'next_followup_reason' => [
                Rule::requiredIf(fn () => filled($request->input('next_followup_at'))),
                'nullable',
                'string',
                'max:1000',
            ],
        ], [
            'next_followup_at.required' => translate('Next_follow_up_date_is_required'),
            'next_followup_at.after' => translate('Reschedule_date_must_be_in_the_future'),
            'next_followup_reason.required' => translate('Next_follow_up_reason_is_required'),
            'remarks.required' => translate('Late_reschedule_reason_required'),
            'remarks.min' => translate('Late_reschedule_reason_required'),
        ]);

        $nextReason = isset($validated['next_followup_reason'])
            ? trim((string) $validated['next_followup_reason'])
            : null;
        $nextReason = $nextReason !== '' ? $nextReason : trim((string) ($lead->next_followup_reason ?? ''));
        $nextReason = $nextReason !== '' ? $nextReason : null;

        LeadFollowup::create([
            'lead_id' => $lead->id,
            'followup_at' => null,
            'due_followup_at' => $lead->next_followup_at,
            'remarks' => $validated['remarks'] ?? null,
            'followup_status' => LeadFollowup::STATUS_RESCHEDULE,
            'urgency' => $validated['urgency'] ?? LeadFollowup::URGENCY_MEDIUM,
            'next_followup_at' => $validated['next_followup_at'] ?? null,
            'next_followup_reason' => $nextReason,
            'created_by' => Auth::id(),
        ]);

        $followupService = app(LeadFollowupService::class);
        $dueAt = $lead->next_followup_at;
        $nextAt = $validated['next_followup_at'] ?? null;
        if ($nextAt === null && $requiresNext) {
            $nextAt = $followupService->defaultNextFollowupAt();
        }

        $changeLogs = app(LeadChangeLogService::class);
        $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $dueAt, now());
        if ($nextAt !== null) {
            $changeLogs->recordFollowupRescheduled((int) $lead->id, $dueAt, $nextAt, $nextReason);
        }

        $followupService->syncPendingFollowupAfterAction($lead, $nextAt, $nextReason, $requiresNext);

        toastr()->success(translate('Follow_up_rescheduled_successfully'));

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => true, 'message' => translate('Follow_up_rescheduled_successfully')]);
        }

        return $this->redirectAfterFollowup($request, $lead);
    }

    public function editFollowup(Request $request, int $leadId, int $followupId): RedirectResponse
    {
        $lead = Lead::findOrFail($leadId);
        if ($redirect = $this->redirectIfLeadCannotTakeFollowup($request, $lead)) {
            return $redirect;
        }
        $followup = $lead->followups()->findOrFail($followupId);

        $validated = $request->validate([
            'date' => array_values(array_filter([
                'required',
                'date',
                $followup->isRescheduled() ? $this->leadFollowupFutureDateRule() : null,
            ])),
            'followup_at' => ['nullable', 'date', $this->leadFollowupTakenAtRule()],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'contact_channel' => ['nullable', 'in:'.implode(',', LeadFollowup::CONTACT_CHANNELS)],
            'urgency' => ['nullable', 'in:'.implode(',', LeadFollowup::URGENCIES)],
            'next_followup_at' => ['nullable', 'date', $this->leadFollowupFutureDateRule()],
            'next_followup_reason' => [
                Rule::requiredIf(fn () => filled($request->input('next_followup_at'))),
                'nullable',
                'string',
                'max:1000',
            ],
        ], [
            'next_followup_reason.required' => translate('Next_follow_up_reason_is_required'),
        ]);

        $nextReason = array_key_exists('next_followup_reason', $validated)
            ? trim((string) ($validated['next_followup_reason'] ?? ''))
            : null;
        $nextReason = $nextReason !== '' ? $nextReason : null;

        $previousDue = $followup->due_followup_at;
        $previousTaken = $followup->followup_at;
        $previousNext = $followup->next_followup_at;

        if (! $followup->isRescheduled() && ! empty($validated['followup_at'])) {
            $newTakenAt = \Carbon\Carbon::parse($validated['followup_at']);
            if ($error = $this->leadFollowupTakenAtCannotReduceLatenessError(
                $previousDue,
                $previousTaken,
                $newTakenAt
            )) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['followup_at' => $error]);
            }
        }

        $payload = [
            // Keep original due on history rows so late marks cannot be edited away.
            'due_followup_at' => $previousDue ?? $validated['date'],
            'remarks' => $validated['remarks'] ?? null,
            'urgency' => $validated['urgency'] ?? $followup->urgency ?? LeadFollowup::URGENCY_MEDIUM,
        ];

        if ($followup->isRescheduled()) {
            $payload['followup_at'] = null;
            $payload['contact_channel'] = null;
            $payload['next_followup_at'] = $validated['next_followup_at'] ?? $followup->next_followup_at;
            $payload['next_followup_reason'] = $nextReason ?? $followup->next_followup_reason;
        } else {
            $payload['followup_at'] = $validated['followup_at'] ?? $followup->followup_at;
            $payload['contact_channel'] = $validated['contact_channel'] ?? $followup->contact_channel;
            $payload['next_followup_at'] = $validated['next_followup_at'] ?? null;
            $payload['next_followup_reason'] = $payload['next_followup_at'] ? $nextReason : null;
        }

        $followup->update($payload);

        $changeLogs = app(LeadChangeLogService::class);
        if ($followup->isRescheduled()) {
            if ($this->followupTimesDiffer($previousNext, $payload['next_followup_at'] ?? null)) {
                $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $previousNext, now());
                $changeLogs->recordFollowupRescheduled(
                    (int) $lead->id,
                    $previousNext ?? $previousDue,
                    $payload['next_followup_at'] ?? null,
                    $payload['next_followup_reason'] ?? null
                );
            }
        } elseif ($this->followupTimesDiffer($previousTaken, $payload['followup_at'] ?? null)) {
            $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $previousDue, $payload['followup_at'] ?? null);
            $changeLogs->recordFollowupTaken(
                (int) $lead->id,
                $previousDue,
                $payload['followup_at'] ?? null,
                $payload['remarks'] ?? null
            );
        }

        app(LeadFollowupService::class)->syncPendingFollowupAfterAction(
            $lead,
            $payload['next_followup_at'] ?? null,
            $payload['next_followup_reason'] ?? null,
            false
        );

        toastr()->success(translate('Follow_up_updated_successfully'));

        return $this->redirectAfterFollowup($request, $lead);
    }

    public function destroyFollowup(Request $request, int $leadId, int $followupId): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $lead = Lead::findOrFail($leadId);
        $followup = $lead->followups()->findOrFail($followupId);
        $followup->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        toastr()->success(translate('Follow_up_deleted_successfully'));

        return $this->redirectAfterFollowup($request, $lead);
    }

    protected function followupTimesDiffer(mixed $left, mixed $right): bool
    {
        return $this->normalizeDateTimeForCompare($left) !== $this->normalizeDateTimeForCompare($right);
    }

    /**
     * When staff moves an overdue pending lead due forward on the lead form, keep a late-reschedule history row.
     */
    protected function recordLeadPendingDueMoveAsLateRescheduleIfMissed(
        Lead $lead,
        mixed $previousNext,
        mixed $newNext
    ): void {
        if ($previousNext === null || $previousNext === '' || $newNext === null || $newNext === '') {
            return;
        }

        if (! $this->followupTimesDiffer($previousNext, $newNext)) {
            return;
        }

        $oldDue = $previousNext instanceof \Carbon\Carbon
            ? $previousNext->copy()
            : \Carbon\Carbon::parse($previousNext);
        $actedAt = now();
        if (! $oldDue->lt($actedAt)) {
            return;
        }

        if (! app(LeadOpenStatusService::class)->isLeadOpen($lead)) {
            return;
        }

        $nextReason = trim((string) ($lead->next_followup_reason ?? ''));
        $nextReason = $nextReason !== '' ? $nextReason : null;
        $lateReason = trim((string) request()->input('late_followup_reason', ''));
        $lateReason = $lateReason !== '' ? $lateReason : null;

        LeadFollowup::create([
            'lead_id' => $lead->id,
            'followup_at' => null,
            'due_followup_at' => $oldDue,
            'remarks' => $lateReason,
            'followup_status' => LeadFollowup::STATUS_RESCHEDULE,
            'urgency' => LeadFollowup::URGENCY_MEDIUM,
            'next_followup_at' => $newNext,
            'next_followup_reason' => $nextReason,
            'created_by' => Auth::id(),
        ]);

        $changeLogs = app(LeadChangeLogService::class);
        $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $oldDue, $actedAt);
        $changeLogs->recordFollowupRescheduled((int) $lead->id, $oldDue, $newNext, $nextReason);
    }

    protected function leadFollowupTakenAtCannotReduceLatenessError(
        mixed $dueAt,
        mixed $previousTakenAt,
        \Carbon\Carbon $newTakenAt
    ): ?string {
        if ($dueAt === null || $dueAt === '' || $previousTakenAt === null || $previousTakenAt === '') {
            return null;
        }

        $due = $dueAt instanceof \Carbon\Carbon ? $dueAt : \Carbon\Carbon::parse($dueAt);
        $previousTaken = $previousTakenAt instanceof \Carbon\Carbon
            ? $previousTakenAt
            : \Carbon\Carbon::parse($previousTakenAt);

        if ($previousTaken->gt($due) && $newTakenAt->lt($previousTaken)) {
            return translate('Follow_up_taken_at_cannot_reduce_recorded_lateness')
                ?? 'This follow-up was already taken late. Taken on cannot be moved earlier than the recorded time.';
        }

        return null;
    }

    protected function leadFollowupFutureDateRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            try {
                if (\Carbon\Carbon::parse($value)->lt(now()->subMinutes(2))) {
                    $fail(translate('Reschedule_date_must_be_in_the_future'));
                }
            } catch (\Throwable) {
                $fail(translate('Reschedule_date_must_be_in_the_future'));
            }
        };
    }

    protected function leadFollowupTakenAtRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            try {
                if (\Carbon\Carbon::parse($value)->gt(now()->addMinute())) {
                    $fail(translate('Follow_up_taken_at_cannot_be_in_the_future'));
                }
            } catch (\Throwable) {
                $fail(translate('Follow_up_taken_at_cannot_be_in_the_future'));
            }
        };
    }

    protected function redirectAfterFollowup(Request $request, Lead $lead): RedirectResponse
    {
        $query = ['activity' => 'followup'];
        if ($request->boolean('in_modal')) {
            $query['in_modal'] = 1;
        }

        return redirect(route('admin.lead.show', $lead->id).'?'.http_build_query($query).'#lead-activity');
    }

    public function callLogWhatsAppTemplates(Request $request): JsonResponse
    {
        $result = app(CallWrapupWhatsAppService::class)->approvedTemplates($request->boolean('fresh'));

        return response()->json($result, $result['ok'] ? 200 : 502);
    }

    public function callLogWhatsAppDraft(Request $request, int $leadId): JsonResponse
    {
        $lead = Lead::findOrFail($leadId);
        $callStatus = strtolower(trim((string) $request->input('call_status', CallWrapupService::CALL_STATUS_CONNECTED)));
        $whatsapp = app(CallWrapupWhatsAppService::class);
        $ctx = $whatsapp->contextForLead($lead, LeadFollowup::CALLED_PARTY_CUSTOMER, $callStatus);

        $result = $whatsapp->draftFromRemarksForContext(
            [
                'customer_name' => (string) ($ctx['customer_name'] ?? ''),
                'outcome' => ManualCallLogWrapupService::outcomeForCallStatus($callStatus),
            ],
            (string) $request->input('remarks', ''),
            $request->filled('next_followup_at') ? (string) $request->input('next_followup_at') : null,
            $request->filled('next_followup_reason') ? (string) $request->input('next_followup_reason') : null,
            $request->boolean('for_template_summary'),
        );

        return response()->json([
            'ok' => true,
            'draft' => $result['draft'],
            'used_ai' => $result['used_ai'],
        ]);
    }

    public function storeCallLog(Request $request, int $leadId): RedirectResponse
    {
        $lead = Lead::findOrFail($leadId);

        $validator = $this->makeCallLogValidator($request);

        if ($validator->fails()) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withErrors($validator)
                ->withInput();
        }

        $validated = $validator->validated();
        $callMedium = ManualCallLogWrapupService::normalizeCallSource($validated['call_medium'] ?? null);
        $callDirection = (string) ($validated['call_direction'] ?? ManualCallLogWrapupService::DIRECTION_OUTBOUND);
        $callFormat = ManualCallLogWrapupService::normalizeCallFormat($validated['call_format'] ?? null);
        $callStatus = (string) ($validated['call_status'] ?? CallWrapupService::CALL_STATUS_CONNECTED);
        $durationSeconds = ManualCallLogWrapupService::parseDurationSeconds(
            $validated['call_duration_minutes'] ?? null,
            $validated['call_duration_seconds'] ?? null,
        );

        try {
            $calledFromNumber = ManualCallLogWrapupService::validateCalledFromNumber($validated['called_from_number'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput()
                ->withErrors(['called_from_number' => $e->getMessage()]);
        }

        if (ManualCallLogWrapupService::requiresRecording($callMedium, $callStatus, false) && ! $request->hasFile('recording')) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput()
                ->withErrors(['recording' => 'Voice recording is required for connected Direct calls.']);
        }

        try {
            $remarks = ManualCallLogWrapupService::resolveAndValidateRemarks($callStatus, $validated['remarks'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput()
                ->withErrors(['remarks' => $e->getMessage()]);
        }

        $conferenceParticipants = null;
        $includesCustomer = false;

        if ($callFormat === ManualCallLogWrapupService::FORMAT_CONFERENCE) {
            $rawJson = (string) ($validated['conference_participants_json'] ?? '');
            $decoded = json_decode($rawJson, true);
            if (! is_array($decoded)) {
                return $this->redirectAfterCallLog($request, $lead)
                    ->withInput()
                    ->withErrors(['conference_participants' => 'Add at least 2 participants for a conference call.']);
            }
            try {
                $conf = ManualCallLogWrapupService::resolveConferenceParticipants($decoded, [
                    'id' => (string) $lead->id,
                    'name' => $lead->name ?: 'Customer',
                    'phone' => $lead->phone_number,
                ]);
            } catch (\InvalidArgumentException $e) {
                return $this->redirectAfterCallLog($request, $lead)
                    ->withInput()
                    ->withErrors(['conference_participants' => $e->getMessage()]);
            }

            $conferenceParticipants = $conf['participants'];
            $includesCustomer = $conf['includes_customer'];
            $calledPartyType = $conf['primary_party_type'];
            $calledName = $conf['summary_name'];
            $calledNumber = $conf['summary_number'];
            $calledProviderId = $conf['primary_provider_id'];
        } else {
            $calledPartyType = (string) ($validated['called_party_type'] ?? LeadFollowup::CALLED_PARTY_CUSTOMER);
            $includesCustomer = $calledPartyType === LeadFollowup::CALLED_PARTY_CUSTOMER;
            [$calledName, $calledNumber, $calledProviderId] = $this->resolveCallLogCalledParty(
                $calledPartyType,
                $lead,
                $validated['called_provider_id'] ?? null,
                $validated['called_name'] ?? null,
                $validated['called_number'] ?? null,
            );
        }

        $leadIsOpen = app(LeadOpenStatusService::class)->isLeadOpen($lead);
        $noNewFollowup = $request->boolean('no_new_followup');
        $nextFollowupAt = null;
        $nextFollowupReason = null;

        $leadHasFutureFollowup = $lead->next_followup_at !== null
            && trim((string) $lead->next_followup_reason) !== ''
            && $lead->next_followup_at->gt(now());
        if ($leadIsOpen && $noNewFollowup && ! $leadHasFutureFollowup) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput()
                ->withErrors(['no_new_followup' => translate('Open_lead_close_before_skipping_followup')]);
        }

        if ($leadIsOpen && ! $noNewFollowup) {
            $submittedAt = trim((string) ($validated['next_followup_at'] ?? ''));
            $submittedReason = trim((string) ($validated['next_followup_reason'] ?? ''));
            $formSentFollowupFields = $request->has('next_followup_at') || $request->has('next_followup_reason');

            if ($formSentFollowupFields || ! $leadHasFutureFollowup) {
                if ($submittedAt === '') {
                    return $this->redirectAfterCallLog($request, $lead)
                        ->withInput()
                        ->withErrors(['next_followup_at' => translate('Set_the_next_follow_up')]);
                }
                try {
                    $parsedNextAt = \Carbon\Carbon::parse($submittedAt, 'Asia/Kolkata');
                } catch (\Throwable) {
                    return $this->redirectAfterCallLog($request, $lead)
                        ->withInput()
                        ->withErrors(['next_followup_at' => translate('Reschedule_date_must_be_in_the_future')]);
                }
                if ($parsedNextAt->lte(now('Asia/Kolkata'))) {
                    return $this->redirectAfterCallLog($request, $lead)
                        ->withInput()
                        ->withErrors(['next_followup_at' => translate('Reschedule_date_must_be_in_the_future')]);
                }
                if ($submittedReason === '') {
                    return $this->redirectAfterCallLog($request, $lead)
                        ->withInput()
                        ->withErrors(['next_followup_reason' => translate('Next_follow_up_reason_is_required')]);
                }
                $nextFollowupAt = $parsedNextAt;
                $nextFollowupReason = $submittedReason;
            }
        }

        $whatsapp = app(CallWrapupWhatsAppService::class);
        $whatsappPlan = null;
        if ($includesCustomer) {
            $waCtx = $whatsapp->contextForLead($lead, LeadFollowup::CALLED_PARTY_CUSTOMER, $callStatus);
            if (! empty($waCtx['applicable'])) {
                try {
                    $whatsappPlan = $whatsapp->preparePlanForContext($waCtx, $request->all());
                    $whatsapp->saveRecipientOtherPhoneFromPlan($whatsappPlan, auth()->id() ? (string) auth()->id() : null);
                } catch (\InvalidArgumentException $e) {
                    return $this->redirectAfterCallLog($request, $lead)
                        ->withInput()
                        ->withErrors(['whatsapp' => $e->getMessage()]);
                }
            }
        }

        $recordingData = $this->resolveCallLogRecordingUpload($request) ?? [];
        if ($recordingData === false) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput()
                ->withErrors(['recording' => translate('Failed_to_upload_voice_recording')]);
        }

        $dueAt = $lead->next_followup_at;

        $followupAttrs = ManualCallLogWrapupService::filterExistingWrapupColumns('lead_followups', array_merge([
            'lead_id' => $lead->id,
            'followup_at' => $validated['called_at'],
            'due_followup_at' => $dueAt,
            'remarks' => $remarks,
            'contact_channel' => LeadFollowup::CHANNEL_CALL,
            'call_medium' => $callMedium,
            'called_from_number' => $calledFromNumber,
            'call_direction' => $callDirection,
            'call_format' => $callFormat,
            'call_duration_seconds' => $durationSeconds,
            'call_status' => $callStatus,
            'called_party_type' => $calledPartyType,
            'called_name' => $calledName,
            'called_number' => $calledNumber,
            'called_provider_id' => $calledProviderId,
            'conference_participants' => $conferenceParticipants,
            'followup_status' => LeadFollowup::STATUS_TAKEN,
            'urgency' => LeadFollowup::URGENCY_MEDIUM,
            'next_followup_at' => $nextFollowupAt,
            'next_followup_reason' => $nextFollowupReason,
            'created_by' => Auth::id(),
        ], $recordingData));

        $followup = LeadFollowup::create($followupAttrs);

        app(LeadFollowupService::class)->syncPendingFollowupAfterAction(
            $lead,
            $nextFollowupAt,
            $nextFollowupReason,
            false
        );

        $changeLogs = app(LeadChangeLogService::class);
        $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $dueAt, $validated['called_at']);
        $changeLogs->recordFollowupTaken((int) $lead->id, $dueAt, $validated['called_at'], $remarks);

        $whatsappWarning = null;
        $whatsappStatus = null;
        $actor = Auth::user();
        if (is_array($whatsappPlan) && $actor instanceof User) {
            $waResult = $whatsapp->executePlanForTarget($actor, $whatsappPlan, [
                'source' => 'manual_call_log_whatsapp',
                'lead_id' => (int) $lead->id,
                'lead_followup_id' => (int) $followup->id,
            ]);
            app(ManualCallLogWrapupService::class)->persistWhatsAppOutcome($followup, $waResult);
            $whatsappStatus = $waResult['status'];
            $whatsappWarning = $waResult['warning'];
        }

        if ($whatsappWarning) {
            toastr()->warning($whatsappWarning);
        } elseif ($whatsappStatus === CallWrapupWhatsAppService::STATUS_SENT) {
            toastr()->success('Call log saved and WhatsApp update sent.');
        } else {
            toastr()->success(translate('Call_log_added_successfully'));
        }

        return $this->redirectAfterCallLog($request, $lead);
    }

    public function updateCallLog(Request $request, int $leadId, int $followupId): RedirectResponse
    {
        $lead = Lead::findOrFail($leadId);
        $followup = $this->findCallLogFollowup($leadId, $followupId);

        $validator = $this->makeCallLogValidator($request);
        if ($validator->fails()) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withErrors($validator)
                ->withInput(array_merge($request->all(), [
                    'call_log_form' => 1,
                    'call_log_mode' => 'edit',
                    'call_log_followup_id' => $followupId,
                ]));
        }

        $validated = $validator->validated();
        $callMedium = ManualCallLogWrapupService::normalizeCallSource($validated['call_medium'] ?? $followup->call_medium);
        $callDirection = (string) ($validated['call_direction'] ?? $followup->call_direction ?? ManualCallLogWrapupService::DIRECTION_OUTBOUND);
        $callFormat = ManualCallLogWrapupService::normalizeCallFormat($validated['call_format'] ?? $followup->call_format, $followup->call_medium);
        $callStatus = (string) ($validated['call_status'] ?? $followup->call_status ?? CallWrapupService::CALL_STATUS_CONNECTED);
        $durationSeconds = ManualCallLogWrapupService::parseDurationSeconds(
            $validated['call_duration_minutes'] ?? null,
            $validated['call_duration_seconds'] ?? null,
        );

        $editInput = array_merge($request->all(), [
            'call_log_form' => 1,
            'call_log_mode' => 'edit',
            'call_log_followup_id' => $followupId,
        ]);

        try {
            $calledFromNumber = ManualCallLogWrapupService::validateCalledFromNumber(
                $validated['called_from_number'] ?? $followup->called_from_number
            );
        } catch (\InvalidArgumentException $e) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput($editInput)
                ->withErrors(['called_from_number' => $e->getMessage()]);
        }

        if (
            ManualCallLogWrapupService::requiresRecording($callMedium, $callStatus, $followup->hasRecording())
            && ! $request->hasFile('recording')
        ) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput($editInput)
                ->withErrors(['recording' => 'Voice recording is required for connected Direct calls.']);
        }

        try {
            $remarks = ManualCallLogWrapupService::resolveAndValidateRemarks($callStatus, $validated['remarks'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput($editInput)
                ->withErrors(['remarks' => $e->getMessage()]);
        }

        $conferenceParticipants = null;
        if ($callFormat === ManualCallLogWrapupService::FORMAT_CONFERENCE) {
            $rawJson = (string) ($validated['conference_participants_json'] ?? '');
            $decoded = json_decode($rawJson, true);
            if (! is_array($decoded)) {
                return $this->redirectAfterCallLog($request, $lead)
                    ->withInput($editInput)
                    ->withErrors(['conference_participants' => 'Add at least 2 participants for a conference call.']);
            }
            try {
                $conf = ManualCallLogWrapupService::resolveConferenceParticipants($decoded, [
                    'id' => (string) $lead->id,
                    'name' => $lead->name ?: 'Customer',
                    'phone' => $lead->phone_number,
                ]);
            } catch (\InvalidArgumentException $e) {
                return $this->redirectAfterCallLog($request, $lead)
                    ->withInput($editInput)
                    ->withErrors(['conference_participants' => $e->getMessage()]);
            }

            $conferenceParticipants = $conf['participants'];
            $calledPartyType = $conf['primary_party_type'];
            $calledName = $conf['summary_name'];
            $calledNumber = $conf['summary_number'];
            $calledProviderId = $conf['primary_provider_id'];
        } else {
            $calledPartyType = (string) ($validated['called_party_type'] ?? LeadFollowup::CALLED_PARTY_CUSTOMER);
            [$calledName, $calledNumber, $calledProviderId] = $this->resolveCallLogCalledParty(
                $calledPartyType,
                $lead,
                $validated['called_provider_id'] ?? null,
                $validated['called_name'] ?? null,
                $validated['called_number'] ?? null,
            );
        }

        $previousTaken = $followup->followup_at;
        $previousDue = $followup->due_followup_at;

        $recordingData = $this->resolveCallLogRecordingUpload($request, $followup);
        if ($recordingData === false) {
            return $this->redirectAfterCallLog($request, $lead)
                ->withInput($editInput)
                ->withErrors(['recording' => translate('Failed_to_upload_voice_recording')]);
        }

        $updateAttrs = ManualCallLogWrapupService::filterExistingWrapupColumns('lead_followups', array_merge([
            'followup_at' => $validated['called_at'],
            'remarks' => $remarks,
            'call_medium' => $callMedium,
            'called_from_number' => $calledFromNumber,
            'call_direction' => $callDirection,
            'call_format' => $callFormat,
            'call_duration_seconds' => $durationSeconds,
            'call_status' => $callStatus,
            'called_party_type' => $calledPartyType,
            'called_name' => $calledName,
            'called_number' => $calledNumber,
            'called_provider_id' => $calledProviderId,
            'conference_participants' => $conferenceParticipants,
        ], $recordingData ?? []));

        $followup->update($updateAttrs);

        if ($this->followupTimesDiffer($previousTaken, $validated['called_at'])) {
            $changeLogs = app(LeadChangeLogService::class);
            $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $previousDue, $validated['called_at']);
            $changeLogs->recordFollowupTaken(
                (int) $lead->id,
                $previousDue,
                $validated['called_at'],
                $remarks
            );
        }

        toastr()->success(translate('Call_log_updated_successfully'));

        return $this->redirectAfterCallLog($request, $lead);
    }

    public function destroyCallLog(Request $request, int $leadId, int $followupId): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $lead = Lead::findOrFail($leadId);
        $followup = $this->findCallLogFollowup($leadId, $followupId);
        $followup->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        toastr()->success(translate('Call_log_deleted_successfully'));

        return $this->redirectAfterCallLog($request, $lead);
    }

    protected function findCallLogFollowup(int $leadId, int $followupId): LeadFollowup
    {
        return LeadFollowup::query()
            ->where('lead_id', $leadId)
            ->whereKey($followupId)
            ->where('contact_channel', LeadFollowup::CHANNEL_CALL)
            ->firstOrFail();
    }

    protected function makeCallLogValidator(Request $request): \Illuminate\Contracts\Validation\Validator
    {
        $isConference = ManualCallLogWrapupService::normalizeCallFormat($request->input('call_format')) === ManualCallLogWrapupService::FORMAT_CONFERENCE;

        return Validator::make($request->all(), [
            'call_medium' => ['required', 'in:'.implode(',', ManualCallLogWrapupService::callMediumKeys())],
            'called_from_number' => ['required', 'string', 'max:32'],
            'call_direction' => ['required', 'in:'.implode(',', ManualCallLogWrapupService::callDirectionKeys())],
            'call_format' => ['required', 'in:'.implode(',', ManualCallLogWrapupService::callFormatKeys())],
            'call_status' => ['nullable', 'in:'.implode(',', ManualCallLogWrapupService::callStatusKeys())],
            'call_duration_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'call_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:59'],
            'called_party_type' => [
                Rule::requiredIf(fn () => ! $isConference),
                'nullable',
                'in:'.implode(',', LeadFollowup::CALLED_PARTY_TYPES),
            ],
            'called_provider_id' => [
                Rule::requiredIf(fn () => ! $isConference && $request->input('called_party_type') === LeadFollowup::CALLED_PARTY_PROVIDER),
                'nullable',
                'uuid',
                'exists:providers,id',
            ],
            'called_name' => [
                Rule::requiredIf(fn () => ! $isConference && $request->input('called_party_type') === LeadFollowup::CALLED_PARTY_OTHER),
                'nullable',
                'string',
                'max:255',
            ],
            'called_number' => [
                Rule::requiredIf(fn () => ! $isConference && $request->input('called_party_type') === LeadFollowup::CALLED_PARTY_OTHER),
                'nullable',
                'string',
                'max:32',
            ],
            'conference_participants_json' => [
                Rule::requiredIf(fn () => $isConference),
                'nullable',
                'string',
                'max:10000',
            ],
            'called_at' => 'required|date',
            'remarks' => 'nullable|string|max:1000',
            'next_followup_at' => 'nullable|date',
            'next_followup_reason' => 'nullable|string|max:1000',
            'no_new_followup' => 'nullable|in:0,1',
            'recording' => voice_recording_file_rules(),
        ], [
            'called_from_number.required' => 'Enter the phone number you called from.',
            'called_provider_id.required' => translate('Please_select_a_provider'),
            'called_name.required' => translate('Called_name_is_required'),
            'called_number.required' => translate('Called_number_is_required'),
            'conference_participants_json.required' => 'Add at least 2 participants for a conference call.',
            'recording.mimetypes' => translate('Please_upload_a_valid_audio_recording'),
        ]);
    }

    /**
     * @return array<string, mixed>|false|null false when upload failed, null when no new file
     */
    protected function resolveCallLogRecordingUpload(Request $request, ?LeadFollowup $existingFollowup = null): array|false|null
    {
        if (! $request->hasFile('recording')) {
            return null;
        }

        $recording = $request->file('recording');
        $extension = $recording->getClientOriginalExtension() ?: 'webm';
        $storedName = file_uploader('lead-followups/', $extension, $recording);

        if ($storedName === 'def.png') {
            return false;
        }

        return [
            'recording_path' => $storedName,
            'recording_disk' => getDisk(),
            'recording_mime' => $recording->getMimeType(),
            'recording_original_name' => $recording->getClientOriginalName(),
        ];
    }

    protected function redirectAfterCallLog(Request $request, Lead $lead): RedirectResponse
    {
        $query = ['activity' => 'call'];
        if ($request->boolean('in_modal')) {
            $query['in_modal'] = 1;
        }

        return redirect(route('admin.lead.show', $lead->id).'?'.http_build_query($query).'#lead-activity');
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    protected function resolveCallLogCalledParty(
        string $partyType,
        Lead $lead,
        ?string $providerId,
        ?string $otherName,
        ?string $otherNumber,
    ): array {
        if ($partyType === LeadFollowup::CALLED_PARTY_CUSTOMER) {
            return [
                trim((string) ($lead->name ?? '')) ?: null,
                trim((string) ($lead->phone_number ?? '')) ?: null,
                null,
            ];
        }

        if ($partyType === LeadFollowup::CALLED_PARTY_PROVIDER) {
            $provider = Provider::query()->find($providerId);
            if (! $provider) {
                return [null, null, null];
            }

            $name = trim((string) ($provider->company_name ?? ''));
            if ($name === '') {
                $name = trim((string) ($provider->contact_person_name ?? ''));
            }

            $phone = trim((string) ($provider->contact_person_phone ?? $provider->company_phone ?? ''));

            return [
                $name !== '' ? $name : null,
                $phone !== '' ? $phone : null,
                (string) $provider->id,
            ];
        }

        return [
            trim((string) ($otherName ?? '')) ?: null,
            trim((string) ($otherNumber ?? '')) ?: null,
            null,
        ];
    }

    public function transcribeInitialCallRecording(Request $request, int $leadId): JsonResponse
    {
        @set_time_limit(300);

        $lead = Lead::findOrFail($leadId);

        if (! $lead->hasInitialCallRecording()) {
            return response()->json([
                'success' => false,
                'message' => translate('No_initial_call_recording_for_transcription'),
            ], 422);
        }

        try {
            $result = app(LeadInitialCallRecordingTranscriptionService::class)
                ->transcribeAndSummarize($lead, $request->boolean('force'));

            return response()->json([
                'success' => true,
                'message' => $result['from_cache']
                    ? translate('Transcript_loaded_from_saved_copy')
                    : translate('Recording_transcribed_successfully'),
                'transcript' => $result['transcript'],
                'summary' => $result['summary'],
                'transcribed_at' => $result['transcribed_at'],
                'from_cache' => $result['from_cache'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Lead initial call recording transcription failed', [
                'lead_id' => $lead->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: translate('Failed_to_transcribe_recording'),
            ], 500);
        }
    }

    public function transcribeFollowupRecording(Request $request, int $leadId, int $followupId): JsonResponse
    {
        @set_time_limit(300);

        $lead = Lead::findOrFail($leadId);
        $followup = LeadFollowup::query()
            ->where('lead_id', $lead->id)
            ->whereKey($followupId)
            ->firstOrFail();

        if (! $followup->hasRecording()) {
            return response()->json([
                'success' => false,
                'message' => translate('No_recording_available_for_this_follow_up'),
            ], 422);
        }

        try {
            $result = app(LeadFollowupRecordingTranscriptionService::class)
                ->transcribeAndSummarize($followup, $request->boolean('force'));

            return response()->json([
                'success' => true,
                'message' => $result['from_cache']
                    ? translate('Transcript_loaded_from_saved_copy')
                    : translate('Recording_transcribed_successfully'),
                'transcript' => $result['transcript'],
                'summary' => $result['summary'],
                'transcribed_at' => $result['transcribed_at'],
                'from_cache' => $result['from_cache'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Lead follow-up recording transcription failed', [
                'lead_id' => $lead->id,
                'followup_id' => $followup->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: translate('Failed_to_transcribe_recording'),
            ], 500);
        }
    }

    /**
     * Active WhatsApp booking row (AI draft / submitted to team) for this lead: match {@see WhatsAppBooking::lead_id}
     * or phone (last 10 digits). Any {@see WhatsAppBooking::booking_id} format is accepted (allocator PK… or fallback PK-…).
     */
    protected function resolveLinkedWhatsAppDraftForLead(Lead $lead): ?array
    {
        $waTable = (new WhatsAppBooking)->getTable();
        if (!Schema::hasTable($waTable)) {
            return null;
        }

        $base = WhatsAppBooking::query()
            ->whereIn('status', [
                WhatsAppBooking::STATUS_DRAFT,
                WhatsAppBooking::STATUS_TENTATIVE_PENDING_HUMAN,
            ]);

        if (Schema::hasColumn($waTable, 'system_booking_id')) {
            $base->where(function ($q) {
                $q->whereNull('system_booking_id')->orWhere('system_booking_id', '');
            });
        }

        $wa = null;

        if (Schema::hasColumn($waTable, 'lead_id')) {
            $wa = (clone $base)
                ->where('lead_id', $lead->id)
                ->orderByDesc('updated_at')
                ->first(['booking_id', 'status']);
        }

        $last10 = $this->digitsLast10($lead->phone_number ?? null);
        if (!$wa && $last10) {
            $keys = $this->phoneLookupKeys($last10);
            $phoneQuery = clone $base;
            \Modules\WhatsAppModule\Support\WhatsAppThreadPhoneKeys::constrainQueryToLast10($phoneQuery, 'phone', $last10, $keys);
            if (Schema::hasColumn($waTable, 'lead_id')) {
                $phoneQuery->where(function ($sub) use ($lead) {
                    $sub->whereNull('lead_id')->orWhere('lead_id', $lead->id);
                });
            }
            $wa = $phoneQuery->orderByDesc('updated_at')->first(['booking_id', 'status']);
        }

        $bid = $wa ? trim((string) $wa->booking_id) : '';
        if ($bid === '') {
            return null;
        }

        $statusRaw = strtoupper(trim((string) ($wa->status ?? '')));
        $statusLabel = match ($statusRaw) {
            WhatsAppBooking::STATUS_DRAFT => translate('WhatsApp_booking_status_label_draft'),
            WhatsAppBooking::STATUS_TENTATIVE_PENDING_HUMAN => translate('WhatsApp_booking_status_label_pending_team'),
            default => $statusRaw !== '' ? $statusRaw : translate('Unknown'),
        };

        return [
            'booking_id' => $bid,
            'status' => $statusRaw,
            'status_label' => $statusLabel,
            'continue_url' => route('admin.booking.create-from-whatsapp-booking', ['booking_id' => $bid]),
        ];
    }

    /**
     * Last 10 digits of a phone string, or null if too short.
     */
    protected function digitsLast10(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 10) {
            return null;
        }

        return substr($digits, -10);
    }

    /**
     * WhatsApp messages table `phone` key for this lead (may include country code), or null.
     */
    protected function resolveWhatsAppThreadPhoneForLead(Lead $lead): ?string
    {
        $last10 = $this->digitsLast10($lead->phone_number ?? null);
        if (!$last10) {
            return null;
        }

        $keys = $this->phoneLookupKeys($last10);
        $userQuery = WhatsAppUser::query();
        \Modules\WhatsAppModule\Support\WhatsAppThreadPhoneKeys::constrainQueryToLast10($userQuery, 'phone', $last10, $keys);
        $candidates = $userQuery
            ->orderByDesc('updated_at')
            ->pluck('phone');

        foreach ($candidates as $p) {
            if ($p !== '' && WhatsAppMessage::where('phone', $p)->exists()) {
                return $p;
            }
        }

        $messageQuery = WhatsAppMessage::query();
        \Modules\WhatsAppModule\Support\WhatsAppThreadPhoneKeys::constrainQueryToLast10($messageQuery, 'phone', $last10, $keys);

        return $messageQuery
            ->orderByDesc('created_at')
            ->value('phone');
    }

    /**
     * Exact phone values stored in this app (10 digits, 0…, 91…, +91…).
     * Equality can use the phone index. A leading-wildcard LIKE cannot.
     *
     * @return list<string>
     */
    protected function phoneLookupKeys(string $last10): array
    {
        return \Modules\LeadManagement\Services\PartyPhoneDirectory::storedPhoneKeys($last10);
    }

    public function searchProvidersForLead(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $selected = $request->query('selected');

        if ($selected) {
            $provider = Provider::query()->find($selected);
            if ($provider) {
                $name = trim((string) ($provider->company_name ?? ''));
                $contact = trim((string) ($provider->contact_person_name ?? ''));
                $phone = trim((string) ($provider->contact_person_phone ?? $provider->company_phone ?? ''));

                return response()->json(['results' => [[
                    'id' => $provider->id,
                    'text' => $this->formatProviderSelectLabel($provider),
                    'name' => $name !== '' ? $name : ($contact !== '' ? $contact : null),
                    'phone' => $phone !== '' ? $phone : null,
                ]]]);
            }

            return response()->json(['results' => []]);
        }

        $query = Provider::query()->ofStatus(1)->ofApproval(1);

        if ($q !== '') {
            $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($terms as $term) {
                $like = '%'.$term.'%';
                $query->where(function ($builder) use ($like) {
                    $builder->where('company_name', 'like', $like)
                        ->orWhere('contact_person_name', 'like', $like)
                        ->orWhere('contact_person_phone', 'like', $like)
                        ->orWhere('company_phone', 'like', $like);
                });
            }
        }

        $results = $query->orderBy('company_name')->limit(30)->get()->map(function (Provider $provider) {
            $name = trim((string) ($provider->company_name ?? ''));
            $contact = trim((string) ($provider->contact_person_name ?? ''));
            $phone = trim((string) ($provider->contact_person_phone ?? $provider->company_phone ?? ''));

            return [
                'id' => $provider->id,
                'text' => $this->formatProviderSelectLabel($provider),
                'name' => $name !== '' ? $name : ($contact !== '' ? $contact : null),
                'phone' => $phone !== '' ? $phone : null,
            ];
        })->values();

        return response()->json(['results' => $results]);
    }

    public function updateTemporaryProvider(Request $request, int $id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);
        if ($lead->lead_type !== Lead::TYPE_CUSTOMER) {
            toastr()->error(translate('Lead_must_be_a_customer_lead'));
            return redirect()->route('admin.lead.show', $lead->id);
        }

        $validated = $request->validate([
            'temporary_provider_id' => 'nullable|uuid|exists:providers,id',
        ]);

        $customerHistory = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);

        if (!$customerHistory || !is_array($customerHistory->data)) {
            toastr()->error(translate('Add_customer_lead_information_before_assigning_a_provider'));
            $url = route('admin.lead.show', $lead->id);
            if ($request->boolean('in_modal')) {
                $url .= '?in_modal=1';
            }
            return redirect($url);
        }

        $existing = $customerHistory->data;
        $newProviderId = $validated['temporary_provider_id'] ?? null;
        $payload = $existing;
        $payload['temporary_provider_id'] = $newProviderId;
        $payload['temporary_provider_assigned_at'] = $newProviderId ? now()->toIso8601String() : null;

        app(LeadChangeLogService::class)->record(
            $lead->id,
            app(LeadChangeLogService::class)->buildTypeHistoryDiff(Lead::TYPE_CUSTOMER, $existing, $payload)
        );

        $customerHistory->update(['data' => $payload]);
        app(\Modules\LeadManagement\Services\LeadProgressService::class)->onTemporaryProvider($lead, $newProviderId);

        toastr()->success(translate('Temporary_provider_updated_successfully'));

        $url = route('admin.lead.show', $lead->id);
        if ($request->boolean('in_modal')) {
            $url .= '?in_modal=1';
        }

        return redirect($url);
    }

    protected function formatProviderSelectLabel(Provider $provider): string
    {
        $name = trim((string) ($provider->company_name ?? ''));
        $contact = trim((string) ($provider->contact_person_name ?? ''));
        $phone = trim((string) ($provider->contact_person_phone ?? $provider->company_phone ?? ''));

        $label = $name !== '' ? $name : ('Provider #'.substr((string) $provider->id, 0, 8));
        if ($contact !== '') {
            $label .= ' — '.$contact;
        }
        if ($phone !== '') {
            $label .= ' ('.$phone.')';
        }

        return $label;
    }

    public function searchLeadsForLink(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $selected = $request->query('selected');
        $excludeId = (int) $request->query('exclude_id', 0);

        if ($selected) {
            $lead = Lead::query()->withTrashed()->find($selected);
            if ($lead && (int) $lead->id !== $excludeId) {
                return response()->json(['results' => [[
                    'id' => $lead->id,
                    'text' => $this->formatLeadSelectLabel($lead),
                ]]]);
            }

            return response()->json(['results' => []]);
        }

        $idTerm = ltrim($q, '#');
        $isId = $idTerm !== '' && ctype_digit($idTerm);

        $query = Lead::query()->orderByDesc('id');
        if ($excludeId > 0) {
            $query->where('id', '!=', $excludeId);
        }

        if ($q !== '') {
            $query->where(function ($builder) use ($q, $idTerm, $isId) {
                $builder->where('name', 'like', '%'.$q.'%')
                    ->orWhere('phone_number', 'like', '%'.$q.'%');
                if ($isId) {
                    $builder->orWhere('id', (int) $idTerm);
                }
            });
        }

        $results = $query->limit(20)->get(['id', 'name', 'phone_number', 'lead_type'])
            ->map(fn (Lead $lead) => [
                'id' => $lead->id,
                'text' => $this->formatLeadSelectLabel($lead),
            ])->values();

        return response()->json(['results' => $results]);
    }

    public function searchBookingsForLink(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $selected = $request->query('selected');

        if ($selected) {
            $booking = Booking::query()->withTrashed()->with('customer:id,first_name,last_name,phone')->find($selected);
            if ($booking) {
                return response()->json(['results' => [[
                    'id' => $booking->id,
                    'text' => $this->formatBookingSelectLabel($booking),
                ]]]);
            }

            return response()->json(['results' => []]);
        }

        $idTerm = ltrim($q, '#');
        $isId = $idTerm !== '' && ctype_digit($idTerm);

        $query = Booking::query()
            ->with('customer:id,first_name,last_name,phone')
            ->orderByDesc('created_at');

        if ($q !== '') {
            $query->where(function ($builder) use ($q, $idTerm, $isId) {
                $builder->where('readable_id', 'like', '%'.$q.'%')
                    ->orWhere('id', 'like', '%'.$q.'%')
                    ->orWhereHas('customer', function ($customer) use ($q) {
                        $customer->where('first_name', 'like', '%'.$q.'%')
                            ->orWhere('last_name', 'like', '%'.$q.'%')
                            ->orWhere('phone', 'like', '%'.$q.'%');
                    })
                    ->orWhereHas('provider', function ($provider) use ($q) {
                        $provider->where('company_name', 'like', '%'.$q.'%')
                            ->orWhere('contact_person_name', 'like', '%'.$q.'%');
                    });
                if ($isId) {
                    $builder->orWhere('id', $idTerm);
                }
            });
        }

        $results = $query->limit(20)->get(['id', 'readable_id', 'booking_status', 'customer_id'])
            ->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'text' => $this->formatBookingSelectLabel($booking),
            ])->values();

        return response()->json(['results' => $results]);
    }

    protected function formatLeadSelectLabel(Lead $lead): string
    {
        $typeLabel = Lead::leadTypes()[$lead->lead_type] ?? $lead->lead_type;

        return sprintf(
            '#%s — %s (%s) — %s',
            $lead->id,
            $lead->name ?: '—',
            \Modules\WhatsAppModule\Support\LeadPhoneDisplay::format($lead->phone_number) ?: '—',
            $typeLabel
        );
    }

    protected function formatBookingSelectLabel(Booking $booking): string
    {
        $customer = $booking->customer;
        $customerName = $customer
            ? trim(($customer->first_name ?? '').' '.($customer->last_name ?? ''))
            : '—';
        $phone = $customer?->phone ?? '—';

        return sprintf(
            '%s — %s (%s) — %s',
            $booking->readable_id ?: $booking->id,
            $customerName !== '' ? $customerName : '—',
            $phone,
            ucfirst((string) $booking->booking_status)
        );
    }

    public function destroy(Request $request, int $id): RedirectResponse|\Illuminate\Http\Response
    {
        $lead = Lead::findOrFail($id);

        $validated = $request->validate([
            'deletion_reason_type' => ['required', 'string', Rule::in(array_keys(Lead::deletionReasonTypes()))],
            'deletion_linked_provider_id' => [
                'nullable',
                'uuid',
                Rule::requiredIf(fn () => $request->input('deletion_reason_type') === Lead::DELETION_REASON_ALREADY_PROVIDER),
                'exists:providers,id',
            ],
            'deletion_linked_lead_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn () => $request->input('deletion_reason_type') === Lead::DELETION_REASON_DUPLICATE_LEAD),
                Rule::exists('leads', 'id')->where(fn ($query) => $query->where('id', '!=', $lead->id)),
            ],
            'deletion_linked_booking_id' => [
                'nullable',
                'uuid',
                Rule::requiredIf(fn () => $request->input('deletion_reason_type') === Lead::DELETION_REASON_RELATED_BOOKING),
                'exists:bookings,id',
            ],
            'deletion_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'deletion_reason_type.required' => translate('Deletion_reason_type_is_required'),
            'deletion_linked_provider_id.required' => translate('Select_the_matching_provider'),
            'deletion_linked_lead_id.required' => translate('Select_the_duplicate_lead'),
            'deletion_linked_booking_id.required' => translate('Select_the_related_booking'),
            'deletion_reason.required' => translate('Deletion_remarks_are_required'),
            'deletion_reason.min' => translate('Deletion_reason_is_too_short'),
        ]);

        $type = $validated['deletion_reason_type'];
        $notes = trim((string) ($validated['deletion_reason'] ?? ''));

        $providerId = $type === Lead::DELETION_REASON_ALREADY_PROVIDER
            ? ($validated['deletion_linked_provider_id'] ?? null)
            : null;
        $linkedLeadId = $type === Lead::DELETION_REASON_DUPLICATE_LEAD
            ? (int) ($validated['deletion_linked_lead_id'] ?? 0) ?: null
            : null;
        $bookingId = $type === Lead::DELETION_REASON_RELATED_BOOKING
            ? ($validated['deletion_linked_booking_id'] ?? null)
            : null;

        $lead->deleted_by = Auth::id();
        $lead->deletion_reason_type = $type;
        $lead->deletion_linked_provider_id = $providerId;
        $lead->deletion_linked_lead_id = $linkedLeadId;
        $lead->deletion_linked_booking_id = $bookingId;
        $lead->deletion_reason = $this->buildLeadDeletionReasonText(
            $type,
            $providerId,
            $linkedLeadId,
            $bookingId,
            $notes
        );
        $lead->save();
        $lead->delete();

        if ($request->boolean('in_modal')) {
            return response()->view('leadmanagement::admin.leads.partials._close-preview-modal', [
                'message' => translate('Lead_moved_to_deleted_leads'),
            ]);
        }

        toastr()->success(translate('Lead_moved_to_deleted_leads'));

        return redirect($this->resolveLeadIndexBackUrl($lead->lead_type));
    }

    protected function buildLeadDeletionReasonText(
        string $type,
        ?string $providerId,
        ?int $linkedLeadId,
        ?string $bookingId,
        string $notes
    ): string {
        $parts = [];

        if ($type === Lead::DELETION_REASON_ALREADY_PROVIDER && $providerId) {
            $provider = Provider::query()->find($providerId);
            $parts[] = translate('Already_a_provider').': '.($provider
                ? $this->formatProviderSelectLabel($provider)
                : $providerId);
        } elseif ($type === Lead::DELETION_REASON_DUPLICATE_LEAD && $linkedLeadId) {
            $linkedLead = Lead::query()->withTrashed()->find($linkedLeadId);
            $parts[] = translate('Duplicate_of_lead').': '.($linkedLead
                ? $this->formatLeadSelectLabel($linkedLead)
                : '#'.$linkedLeadId);
        } elseif ($type === Lead::DELETION_REASON_RELATED_BOOKING && $bookingId) {
            $booking = Booking::query()->withTrashed()->with('customer:id,first_name,last_name,phone')->find($bookingId);
            $parts[] = translate('Related_to_booking').': '.($booking
                ? $this->formatBookingSelectLabel($booking)
                : $bookingId);
        } elseif ($type === Lead::DELETION_REASON_OTHER) {
            $parts[] = $notes;
            $notes = '';
        }

        if ($notes !== '') {
            $parts[] = $notes;
        }

        return implode(' — ', array_filter($parts));
    }

    protected function rememberLeadIndexReturnUrl(array $queryParams, int $page = 1): void
    {
        if ($page > 1) {
            $queryParams['page'] = $page;
        } else {
            unset($queryParams['page']);
        }

        session(['lead_index_return_url' => $this->leadIndexUrlFromParams($queryParams)]);
    }

    protected function resolveLeadIndexBackUrl(?string $leadType = null): string
    {
        $fromRequest = $this->sanitizeLeadIndexReturnUrl(request()->input('lead_list'));
        if ($fromRequest) {
            session(['lead_index_return_url' => $fromRequest]);

            return $fromRequest;
        }

        $fromSession = $this->sanitizeLeadIndexReturnUrl(session('lead_index_return_url'));
        if ($fromSession) {
            return $fromSession;
        }

        return $this->leadIndexUrlFromParams(['tab' => $this->leadIndexTabForType($leadType)]);
    }

    protected function leadIndexTabForType(?string $leadType): string
    {
        $validTabs = ['all', 'unknown', 'customer', 'future_customer', 'future_provider', 'provider', 'invalid'];

        return in_array($leadType, $validTabs, true) ? $leadType : 'all';
    }

    protected function leadIndexUrlFromParams(array $queryParams): string
    {
        $absolute = route('admin.lead.index', $queryParams);
        $path = rtrim((string) parse_url($absolute, PHP_URL_PATH), '/') ?: '/admin/lead';
        $query = parse_url($absolute, PHP_URL_QUERY);

        return $path.($query ? '?'.$query : '');
    }

    protected function sanitizeLeadIndexReturnUrl(mixed $candidate): ?string
    {
        if (! is_string($candidate) || trim($candidate) === '') {
            return null;
        }

        $candidate = trim($candidate);
        $indexPath = rtrim((string) parse_url(route('admin.lead.index'), PHP_URL_PATH), '/') ?: '/admin/lead';

        $path = '';
        $query = '';

        if (str_starts_with($candidate, 'http://') || str_starts_with($candidate, 'https://')) {
            $parts = parse_url($candidate);
            $path = (string) ($parts['path'] ?? '');
            $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';
        } elseif (str_starts_with($candidate, '/')) {
            $qPos = strpos($candidate, '?');
            if ($qPos === false) {
                $path = $candidate;
            } else {
                $path = substr($candidate, 0, $qPos);
                $query = substr($candidate, $qPos);
            }
        } else {
            return null;
        }

        $path = rtrim($path, '/') ?: '/';
        if ($path !== $indexPath) {
            return null;
        }

        return $path.$query;
    }

    public function export(Request $request, LeadListExcelExport $export): View
    {
        $scope = $export->resolveScope($request->input('scope'));
        $request->merge(['scope' => $scope]);

        $step = (int) $request->input('step', 1);
        if (! in_array($step, [1, 2, 3], true)) {
            $step = 1;
        }

        $keys = $export->resolveKeys($scope, $request);
        if ($step === 3 && $keys === []) {
            $step = 2;
            toastr()->error(translate('Select_at_least_one_column'));
        }

        $sharedQuery = $export->sharedQuery($request);
        $total = 0;
        $previewRows = [];
        if ($step === 3) {
            $query = $export->present($export->query($request), $keys);
            $matched = (clone $query)->count();
            $limit = (int) $request->input('limit');
            $total = $limit > 0 ? min($matched, $limit) : $matched;
            $previewTake = min(LeadListExcelExport::PREVIEW_LIMIT, $total);
            if ($previewTake > 0) {
                $previewRows = $export->valueRows(
                    (clone $query)->limit($previewTake)->get(),
                    $keys,
                    $scope
                );
            }
        }

        return view('leadmanagement::admin.leads.export', [
            'step' => $step,
            'scope' => $scope,
            'scopes' => $export->scopes(),
            'groups' => $export->groups($scope),
            'columns' => $export->flatColumns($scope),
            'selectedKeys' => $keys,
            'customLabels' => $export->customLabels($scope, $request),
            'previewRows' => $previewRows,
            'total' => $total,
            'sharedQuery' => $sharedQuery,
            'showsFollowup' => $export->showsFollowup($scope),
            'showsTemperature' => $export->showsTemperature($scope),
            'filterOptions' => $step === 3 ? $export->filterOptions($scope) : [],
            'search' => (string) $request->input('search', ''),
            'leadStatus' => (string) $request->input('lead_status', 'all'),
            'dateFrom' => (string) $request->input('date_from', ''),
            'dateTo' => (string) $request->input('date_to', ''),
            'followupFrom' => (string) $request->input('followup_from', ''),
            'followupTo' => (string) $request->input('followup_to', ''),
            'sort' => (string) $request->input('sort', 'latest'),
            'limit' => $request->input('limit') ?: '',
            'selectedSourceIds' => array_map('strval', (array) $request->input('source_id', [])),
            'selectedAdSourceIds' => array_map('strval', (array) $request->input('ad_source_id', [])),
            'selectedHandledBy' => array_map('strval', (array) $request->input('handled_by', [])),
            'selectedTemperatures' => array_map('strval', (array) $request->input('lead_temperature', [])),
            'selectedCustomerStatusIds' => array_map('strval', (array) $request->input('customer_status_id', [])),
            'selectedCustomerZoneIds' => array_map('strval', (array) $request->input('customer_zone_id', [])),
            'selectedCustomerCategoryIds' => array_map('strval', (array) $request->input('customer_category_id', [])),
            'selectedCustomerSubCategoryIds' => array_map('strval', (array) $request->input('customer_sub_category_id', [])),
            'estimatedDateFrom' => (string) $request->input('estimated_date_from', ''),
            'estimatedDateTo' => (string) $request->input('estimated_date_to', ''),
            'customerHasBooking' => (string) $request->input('customer_has_booking', 'all'),
            'selectedProviderStatusIds' => array_map('strval', (array) $request->input('status_id', [])),
            'selectedDistrictIds' => array_map('strval', (array) $request->input('district_id', [])),
            'selectedZoneIds' => array_map('strval', (array) $request->input('zone_id', [])),
            'selectedCategoryIds' => array_map('strval', (array) $request->input('category_id', [])),
            'selectedFutureCustomerReasonIds' => array_map('strval', (array) $request->input('future_customer_reason_id', [])),
            'selectedFutureProviderReasonIds' => array_map('strval', (array) $request->input('future_provider_reason_id', [])),
            'selectedInvalidReasonIds' => array_map('strval', (array) $request->input('invalid_reason_id', [])),
            'outboundEnquiryFilter' => (string) $request->input('outbound_enquiry_filter', 'all'),
            'outboundEnquiryCount' => $request->input('outbound_enquiry_count'),
            'backUrl' => route('admin.lead.index', ['tab' => $scope]),
        ]);
    }

    public function exportDownload(Request $request, LeadListExcelExport $export): StreamedResponse|RedirectResponse
    {
        if (env('APP_ENV') === 'demo') {
            toastr()->info('This function is disable for demo mode');

            return back();
        }

        $scope = $export->resolveScope($request->input('scope'));
        $request->merge(['scope' => $scope]);
        $keys = $export->resolveKeys($scope, $request);
        if ($keys === []) {
            toastr()->error(translate('Select_at_least_one_column'));

            return back();
        }

        $query = $export->present($export->query($request), $keys);
        $limit = (int) $request->input('limit');
        $matched = (clone $query)->count();
        $total = $limit > 0 ? min($matched, $limit) : $matched;
        if ($total === 0) {
            toastr()->error(translate('No_results_found'));

            return back();
        }

        $format = $request->input('format') === 'csv' ? 'csv' : 'xlsx';
        $fileName = 'leads-'.$scope.'-'.now()->format('Y-m-d-His').'.'.$format;

        return (new FastExcel($export->streamLabeledRows(
            $query,
            $keys,
            $scope,
            $limit,
            $export->labelsFor($scope, $request, $keys)
        )))->download($fileName);
    }
}
