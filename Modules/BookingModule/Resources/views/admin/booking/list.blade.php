@extends('adminmodule::layouts.master')

@section('title', translate('Booking_List'))

@push('css_or_js')
    @include('bookingmodule::admin.booking.partials._booking-followup-styles')
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/booking-list-compact.css') }}?v={{ filemtime(public_path('assets/admin-module/css/booking-list-compact.css')) }}">
    @include('bookingmodule::admin.booking.partials._booking-status-colors-styles')
@endpush

@section('content')
    @php
        $isCancelledByProviderList = request()->routeIs('admin.booking.list.cancelled_by_provider');
        $isCancelledByCustomerList = request()->routeIs('admin.booking.list.cancelled_by_customer');
        $isRepeatBookingList = !empty($isRepeatBookingList);
        $isStandardListMode = ! $isCancelledByProviderList && ! $isCancelledByCustomerList;
        $bookingListRouteName = $isRepeatBookingList ? 'admin.booking.repeat_list' : 'admin.booking.list';
        $bookingListFilterAction = $isCancelledByProviderList
            ? route('admin.booking.list.cancelled_by_provider')
            : ($isCancelledByCustomerList
                ? route('admin.booking.list.cancelled_by_customer')
                : route($bookingListRouteName));
    @endphp
    <div class="filter-aside filter-aside--booking-compact">
        <div class="filter-aside__header d-flex justify-content-between align-items-center">
            <h3 class="filter-aside__title mb-0">{{ translate('Filter_your_Booking') }}</h3>
            <button type="button" class="btn-close p-2 btn-close-white"></button>
        </div>
        <form action="{{ $bookingListFilterAction }}" method="GET"
            id="filter-form" class="filter-aside__form">
            <input type="hidden" name="service_type" value="{{ $queryParams['service_type'] ?? 'all' }}">
            @if(!empty($queryParams['booking_type']))
                <input type="hidden" name="booking_type" value="{{ $queryParams['booking_type'] }}">
            @endif
            @if(!empty($queryParams['provider_assigned']))
                <input type="hidden" name="provider_assigned" value="{{ $queryParams['provider_assigned'] }}">
            @endif
            @if(!empty($queryParams['search']))
                <input type="hidden" name="search" value="{{ $queryParams['search'] }}">
            @endif
            <div class="filter-aside__body d-flex flex-column">
                @if($isStandardListMode)
                    @php
                        $bookingFilterStatusOptions = [
                            'all' => translate('All Booking'),
                            'pending' => translate('Pending_Booking'),
                            'accepted' => translate('Accepted'),
                            'canceled' => translate('Cancelled'),
                            'ongoing' => translate('Ongoing'),
                            'completed' => translate('Completed'),
                            'reopened' => translate('Reopened'),
                            'resolved' => translate('Resolved'),
                            'disputed_cancelled' => translate('Disputed_and_Cancelled'),
                            'disputed_completed' => translate('Disputed_and_Completed'),
                            'on_hold' => translate('On_hold'),
                            'hold_after_visit' => translate('Hold_after_visit'),
                            'completed_awaiting_payment' => translate('Completed_awaiting_payment'),
                            'completed_no_or_little' => translate('Booking_tag_complete_no_service'),
                            'cancelled_after_visit' => translate('Booking_tag_cancel_after_visit'),
                            'loss_making_pending' => translate('Bfs_list_badge_loss_making'),
                            'loss_recovered' => translate('Bfs_list_badge_loss_recovered'),
                            'loss_settled' => translate('Settled'),
                        ];
                        $selectedBookingFilterStatus = $queryParams['booking_status'] ?? 'all';
                        if ($selectedBookingFilterStatus === 'loss_making') {
                            $selectedBookingFilterStatus = 'loss_making_pending';
                        }
                    @endphp
                    <div class="filter-aside__section">
                        <label class="filter-aside__section-label" for="filter-booking-status">{{ translate('Booking_Status') }}</label>
                        <div class="filter-aside__field">
                            <select class="booking-status-select theme-input-style w-100 js-select" name="booking_status" id="filter-booking-status">
                                @foreach ($bookingFilterStatusOptions as $statusKey => $statusLabel)
                                    <option value="{{ $statusKey }}" {{ $selectedBookingFilterStatus === $statusKey ? 'selected' : '' }}>
                                        {{ $statusLabel }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @endif
                <div class="filter-aside__section">
                    <label class="filter-aside__section-label">{{ translate('Booked_Date_Range') }}</label>
                    <div class="filter-aside__date-row">
                        <div class="filter-aside__field">
                            <label class="filter-aside__field-label" for="filter-booked-start-date">{{ translate('Start_Date') }}</label>
                            <input type="date" id="filter-booked-start-date" class="form-control filter-aside__date-input"
                                name="start_date" value="{{ $queryParams['start_date'] }}">
                        </div>
                        <div class="filter-aside__field">
                            <label class="filter-aside__field-label" for="filter-booked-end-date">{{ translate('End_Date') }}</label>
                            <input type="date" id="filter-booked-end-date" class="form-control filter-aside__date-input"
                                name="end_date" value="{{ $queryParams['end_date'] }}">
                        </div>
                    </div>
                </div>

                <div class="filter-aside__section">
                    <label class="filter-aside__section-label">{{ translate('Scheduled_Date_Range') }}</label>
                    <div class="filter-aside__date-row">
                        <div class="filter-aside__field">
                            <label class="filter-aside__field-label" for="filter-scheduled-start-date">{{ translate('Start_Date') }}</label>
                            <input type="date" id="filter-scheduled-start-date" class="form-control filter-aside__date-input"
                                name="schedule_start_date" value="{{ $queryParams['schedule_start_date'] }}">
                        </div>
                        <div class="filter-aside__field">
                            <label class="filter-aside__field-label" for="filter-scheduled-end-date">{{ translate('End_Date') }}</label>
                            <input type="date" id="filter-scheduled-end-date" class="form-control filter-aside__date-input"
                                name="schedule_end_date" value="{{ $queryParams['schedule_end_date'] }}">
                        </div>
                    </div>
                </div>

                <div class="filter-aside__section">
                    <label class="filter-aside__section-label">{{ translate('Select_Categories') }}</label>
                    <div class="filter-aside__field">
                        <select class="category-select theme-input-style w-100 js-select js-select-multi" name="category_ids[]" multiple="multiple"
                            id="category_selector__select">
                            <option value="all">{{ translate('Select All') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}"
                                    {{ in_array($category->id, $queryParams['category_ids'] ?? []) ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="filter-aside__section">
                    <label class="filter-aside__section-label">{{ translate('Select_Sub_Categories') }}</label>
                    <div class="filter-aside__field">
                        <select class="subcategory-select theme-input-style w-100 js-select js-select-multi" name="sub_category_ids[]"
                            multiple="multiple" id="sub_category_selector__select">
                            <option value="all">{{ translate('Select All') }}</option>
                            @foreach ($subCategories as $subCategory)
                                <option value="{{ $subCategory->id }}"
                                    {{ in_array($subCategory->id, $queryParams['sub_category_ids'] ?? []) ? 'selected' : '' }}>
                                    {{ $subCategory->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="filter-aside__section">
                    <label class="filter-aside__section-label">{{ translate('Select_Zones') }}</label>
                    <div class="filter-aside__field">
                        <select class="zone-select theme-input-style w-100 js-select js-select-multi" name="zone_ids[]" multiple="multiple"
                            id="zone_selector__select">
                            <option value="all">{{ translate('Select All') }}</option>
                            @foreach ($zones as $zone)
                                <option value="{{ $zone->id }}"
                                    {{ in_array($zone->id, $queryParams['zone_ids'] ?? []) ? 'selected' : '' }}>
                                    {{ $zone->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="filter-aside__section">
                    <label class="filter-aside__section-label">{{ translate('Select_Assignee') }}</label>
                    <div class="filter-aside__field">
                        <select class="assignee-select theme-input-style w-100 js-select js-select-multi" name="assignee_ids[]" multiple="multiple"
                            id="assignee_selector__select">
                            <option value="all">{{ translate('Select All') }}</option>
                            <option value="__unassigned__"
                                {{ in_array('__unassigned__', $queryParams['assignee_ids'] ?? [], true) ? 'selected' : '' }}>
                                {{ translate('Unassigned') }}
                            </option>
                            @foreach ($assigneeUsers ?? [] as $assigneeUser)
                                <option value="{{ $assigneeUser->id }}"
                                    {{ in_array($assigneeUser->id, $queryParams['assignee_ids'] ?? [], true) ? 'selected' : '' }}>
                                    {{ $assigneeUser->first_name }} {{ $assigneeUser->last_name }}
                                    ({{ $assigneeUser->user_type === 'super-admin' ? translate('Admin') : translate('Employee') }})
                                    — {{ $assigneeUser->email ?? $assigneeUser->phone }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="filter-aside__section">
                    <label class="filter-aside__section-label">{{ translate('Select_Source') }}</label>
                    <div class="filter-aside__field">
                        <select class="booking-source-select theme-input-style w-100 js-select js-select-multi" name="booking_sources[]" multiple="multiple"
                            id="booking_source_selector__select">
                            <option value="all">{{ translate('Select All') }}</option>
                            @foreach ($bookingSourceOptions ?? [] as $bookingSourceValue => $bookingSourceLabel)
                                <option value="{{ $bookingSourceValue }}"
                                    {{ in_array($bookingSourceValue, $queryParams['booking_sources'] ?? [], true) ? 'selected' : '' }}>
                                    {{ $bookingSourceLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
            <div class="filter-aside__bottom_btns">
                <button class="btn btn--secondary text-capitalize" id="reset-btn"
                    type="reset">{{ translate('Clear_all_Filter') }}</button>
                <button class="btn btn--primary text-capitalize" type="submit">{{ translate('Filter') }}</button>
            </div>
        </form>
    </div>

    <div class="main-content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="booking-list-header">
                        @if($isRepeatBookingList)
                            <h2 class="page-title booking-list-header__title">{{ translate('Repeat_bookings') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'reopened')
                            <h2 class="page-title booking-list-header__title">{{ translate('Reopened_bookings') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'on_hold')
                            <h2 class="page-title booking-list-header__title">{{ translate('On_hold_bookings') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'completed_awaiting_payment')
                            <h2 class="page-title booking-list-header__title">{{ translate('Completed_awaiting_payment_bookings') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'disputed_cancelled')
                            <h2 class="page-title booking-list-header__title">{{ translate('Disputed_and_Cancelled') }}</h2>
                        @elseif($isCancelledByProviderList)
                            <h2 class="page-title booking-list-header__title">{{ translate('Cancelled_by_provider') }}</h2>
                        @elseif($isCancelledByCustomerList)
                            <h2 class="page-title booking-list-header__title">{{ translate('Cancelled_by_customer') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'disputed_completed')
                            <h2 class="page-title booking-list-header__title">{{ translate('Disputed_and_Completed') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'loss_making_pending')
                            <h2 class="page-title booking-list-header__title">{{ translate('Bfs_list_badge_loss_making') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'loss_recovered')
                            <h2 class="page-title booking-list-header__title">{{ translate('Bfs_list_badge_loss_recovered') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'loss_settled')
                            <h2 class="page-title booking-list-header__title">{{ translate('Settled') }}</h2>
                        @elseif(($queryParams['booking_status'] ?? '') === 'all')
                            <h2 class="page-title booking-list-header__title">{{ translate('Booking_Requests') }}</h2>
                        @elseif($queryParams['booking_status'] ?? null)
                            <h2 class="page-title booking-list-header__title">{{ ucwords(str_replace('_', ' ', $queryParams['booking_status'])) }}</h2>
                        @else
                            <h2 class="page-title booking-list-header__title">{{ translate('Booking_Requests') }}</h2>
                        @endif

                        <form
                            action="{{ $bookingListFilterAction }}"
                            id="booking-list-search-form"
                            class="search-form search-form_style-two booking-list-search-form" method="GET">
                            @if(!empty($queryParams['booking_status']))
                                <input type="hidden" name="booking_status" value="{{ $queryParams['booking_status'] }}">
                            @endif
                            <input type="hidden" name="service_type" value="{{ $queryParams['service_type'] ?? 'all' }}">
                            @if(!empty($queryParams['booking_type']))
                                <input type="hidden" name="booking_type" value="{{ $queryParams['booking_type'] }}">
                            @endif
                            @if(!empty($queryParams['provider_assigned']))
                                <input type="hidden" name="provider_assigned" value="{{ $queryParams['provider_assigned'] }}">
                            @endif
                            @foreach (['start_date', 'end_date', 'schedule_start_date', 'schedule_end_date'] as $dateParam)
                                @if(!empty($queryParams[$dateParam]))
                                    <input type="hidden" name="{{ $dateParam }}" value="{{ $queryParams[$dateParam] }}">
                                @endif
                            @endforeach
                            @foreach (['category_ids', 'sub_category_ids', 'zone_ids', 'assignee_ids', 'booking_sources'] as $arrayParam)
                                @foreach ($queryParams[$arrayParam] ?? [] as $selectedId)
                                    <input type="hidden" name="{{ $arrayParam }}[]" value="{{ $selectedId }}">
                                @endforeach
                            @endforeach
                            <div class="input-group search-form__input_group">
                                <span class="search-form__icon">
                                    <span class="material-icons">search</span>
                                </span>
                                <input type="search" id="booking-list-search-input"
                                    class="theme-input-style search-form__input"
                                    value="{{ $queryParams['search'] ?? '' }}" name="search"
                                    placeholder="{{ translate('Search_admin_booking_list') }}"
                                    autocomplete="off">
                            </div>
                        </form>

                        <div class="booking-list-header__tools">
                            <button type="button" class="btn booking-list-header__btn filter-btn">
                                <span class="material-icons">filter_list</span>
                                {{ translate('Filter') }}
                                <span class="count">{{ $filterCounter ?? 0 }}</span>
                            </button>
                            @if(is_super_admin())
                                <a href="{{ route('admin.booking.deleted') }}" class="btn btn--secondary booking-list-header__btn">
                                    <span class="material-icons">delete</span>
                                    {{ translate('Deleted_bookings') }}
                                </a>
                            @endif
                            @if($isStandardListMode)
                                @can('booking_view')
                                    @if($isRepeatBookingList)
                                        <a href="{{ route('admin.booking.create-repeat') }}" class="btn btn--primary booking-list-header__btn">
                                            <span class="material-icons">add</span>
                                            {{ translate('Add_repeat_booking') }}
                                        </a>
                                    @else
                                        <a href="{{ route('admin.booking.create') }}" class="btn btn--primary booking-list-header__btn">
                                            <span class="material-icons">add</span>
                                            {{ translate('Add_New_Booking') }}
                                        </a>
                                    @endif
                                @endcan
                            @endif
                        </div>
                    </div>
                    @if($isCancelledByProviderList)
                        <p class="text-muted mb-3">{{ translate('Cancelled_by_provider_list_help') }}</p>
                    @endif
                    @if($isCancelledByCustomerList)
                        <p class="text-muted mb-3">{{ translate('Cancelled_by_customer_list_help') }}</p>
                    @endif
                    @php
                        $bookingListTabStatus = $queryParams['booking_status'] ?? 'all';
                        if ($bookingListTabStatus === '') {
                            $bookingListTabStatus = 'all';
                        }
                        $bookingStatusExtraTabs = [
                            'reopened',
                            'resolved',
                            'disputed_cancelled',
                            'disputed_completed',
                            'on_hold',
                            'hold_after_visit',
                            'completed_awaiting_payment',
                            'completed_no_or_little',
                            'cancelled_after_visit',
                            'loss_making_pending',
                            'loss_making',
                            'loss_recovered',
                            'loss_settled',
                        ];
                        $bookingStatusExtraTabActive = in_array($bookingListTabStatus, $bookingStatusExtraTabs, true);
                        $lossMakingTabActive = in_array($bookingListTabStatus, ['loss_making_pending', 'loss_making'], true);
                        $bookingListTabUrls = [];
                        foreach (['all', 'pending', 'accepted', 'canceled', 'ongoing', 'completed', 'reopened', 'resolved', 'disputed_cancelled', 'disputed_completed', 'on_hold', 'hold_after_visit', 'completed_awaiting_payment', 'completed_no_or_little', 'cancelled_after_visit', 'loss_making_pending', 'loss_recovered', 'loss_settled'] as $tabStatus) {
                            $bookingListTabUrls[$tabStatus] = route($bookingListRouteName, array_merge($queryParams, ['booking_status' => $tabStatus]));
                        }
                    @endphp

                    @if($isStandardListMode)
                    <div class="booking-list-compact-tabs booking-status-tabs-wrap {{ $bookingStatusExtraTabActive ? 'is-expanded' : '' }}" id="tabs-wrap">
                        <ul class="booking-list-tabs" id="booking-status-tabs">
                            <li>
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'all' ? 'active' : '' }}"
                                   data-status="all"
                                   href="{{ $bookingListTabUrls['all'] }}">
                                    {{ translate('All Booking') }}
                                    <span class="count">{{ $bookingTabCounts['all'] }}</span>
                                </a>
                            </li>
                            <li>
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'pending' ? 'active' : '' }}"
                                   data-status="pending"
                                   href="{{ $bookingListTabUrls['pending'] }}">
                                    {{ translate('Pending_Booking') }}
                                    <span class="count">{{ $bookingTabCounts['pending'] }}</span>
                                </a>
                            </li>
                            <li>
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'accepted' ? 'active' : '' }}"
                                   data-status="accepted"
                                   href="{{ $bookingListTabUrls['accepted'] }}">
                                    {{ translate('Accepted') }}
                                    <span class="count">{{ $bookingTabCounts['accepted'] }}</span>
                                </a>
                            </li>
                            <li>
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'canceled' ? 'active' : '' }}"
                                   data-status="canceled"
                                   href="{{ $bookingListTabUrls['canceled'] }}">
                                    {{ translate('Cancelled') }}
                                    <span class="count">{{ $bookingTabCounts['canceled'] }}</span>
                                </a>
                            </li>
                            <li>
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'ongoing' ? 'active' : '' }}"
                                   data-status="ongoing"
                                   href="{{ $bookingListTabUrls['ongoing'] }}">
                                    {{ translate('Ongoing') }}
                                    <span class="count">{{ $bookingTabCounts['ongoing'] }}</span>
                                </a>
                            </li>
                            <li>
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'completed' ? 'active' : '' }}"
                                   data-status="completed"
                                   href="{{ $bookingListTabUrls['completed'] }}">
                                    {{ translate('Completed') }}
                                    <span class="count">{{ $bookingTabCounts['completed'] }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'reopened' ? 'active' : '' }}"
                                   data-status="reopened"
                                   href="{{ $bookingListTabUrls['reopened'] }}">
                                    {{ translate('Reopened') }}
                                    <span class="count">{{ $bookingTabCounts['reopened'] }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'resolved' ? 'active' : '' }}"
                                   data-status="resolved"
                                   href="{{ $bookingListTabUrls['resolved'] }}">
                                    {{ translate('Resolved') }}
                                    <span class="count">{{ $bookingTabCounts['resolved'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'disputed_cancelled' ? 'active' : '' }}"
                                   data-status="disputed_cancelled"
                                   href="{{ $bookingListTabUrls['disputed_cancelled'] }}">
                                    {{ translate('Disputed_and_Cancelled') }}
                                    <span class="count">{{ $bookingTabCounts['disputed_cancelled'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'disputed_completed' ? 'active' : '' }}"
                                   data-status="disputed_completed"
                                   href="{{ $bookingListTabUrls['disputed_completed'] }}">
                                    {{ translate('Disputed_and_Completed') }}
                                    <span class="count">{{ $bookingTabCounts['disputed_completed'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'on_hold' ? 'active' : '' }}"
                                   data-status="on_hold"
                                   href="{{ $bookingListTabUrls['on_hold'] }}">
                                    {{ translate('On_hold') }}
                                    <span class="count">{{ $bookingTabCounts['on_hold'] }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'hold_after_visit' ? 'active' : '' }}"
                                   data-status="hold_after_visit"
                                   href="{{ $bookingListTabUrls['hold_after_visit'] }}">
                                    {{ translate('Hold_after_visit') }}
                                    <span class="count">{{ $bookingTabCounts['hold_after_visit'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'completed_awaiting_payment' ? 'active' : '' }}"
                                   data-status="completed_awaiting_payment"
                                   href="{{ $bookingListTabUrls['completed_awaiting_payment'] }}">
                                    {{ translate('Completed_awaiting_payment') }}
                                    <span class="count">{{ $bookingTabCounts['completed_awaiting_payment'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'completed_no_or_little' ? 'active' : '' }}"
                                   data-status="completed_no_or_little"
                                   href="{{ $bookingListTabUrls['completed_no_or_little'] }}">
                                    {{ translate('Booking_tag_complete_no_service') }}
                                    <span class="count">{{ $bookingTabCounts['completed_no_or_little'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'cancelled_after_visit' ? 'active' : '' }}"
                                   data-status="cancelled_after_visit"
                                   href="{{ $bookingListTabUrls['cancelled_after_visit'] }}">
                                    {{ translate('Booking_tag_cancel_after_visit') }}
                                    <span class="count">{{ $bookingTabCounts['cancelled_after_visit'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $lossMakingTabActive ? 'active' : '' }}"
                                   data-status="loss_making_pending"
                                   href="{{ $bookingListTabUrls['loss_making_pending'] }}">
                                    {{ translate('Bfs_list_badge_loss_making') }}
                                    <span class="count">{{ $bookingTabCounts['loss_making_pending'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'loss_recovered' ? 'active' : '' }}"
                                   data-status="loss_recovered"
                                   href="{{ $bookingListTabUrls['loss_recovered'] }}">
                                    {{ translate('Bfs_list_badge_loss_recovered') }}
                                    <span class="count">{{ $bookingTabCounts['loss_recovered'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="booking-status-tab-extra">
                                <a class="booking-list-tab {{ $bookingListTabStatus === 'loss_settled' ? 'active' : '' }}"
                                   data-status="loss_settled"
                                   href="{{ $bookingListTabUrls['loss_settled'] }}">
                                    {{ translate('Settled') }}
                                    <span class="count">{{ $bookingTabCounts['loss_settled'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li>
                                <button type="button"
                                        class="booking-list-tab booking-status-tabs-toggle"
                                        aria-expanded="{{ $bookingStatusExtraTabActive ? 'true' : 'false' }}"
                                        aria-controls="booking-status-tabs-extra">
                                    <span class="toggle-state-more {{ $bookingStatusExtraTabActive ? 'd-none' : '' }}">{{ translate('View more') }} ▼</span>
                                    <span class="toggle-state-less {{ $bookingStatusExtraTabActive ? '' : 'd-none' }}">{{ translate('Hide more') }} ▲</span>
                                </button>
                            </li>
                        </ul>
                    </div>
                    @endif

                    <div class="card booking-list-card">
                        <div class="card-body">
                            @php $bookingListReasonTab = $queryParams['booking_status'] ?? ''; @endphp
                            <div class="booking-compact-list">
                                @forelse ($bookings as $key => $booking)
                                    @include('bookingmodule::admin.booking.partials._booking-list-compact-card', [
                                        'booking' => $booking,
                                        'index' => $key + $bookings->firstItem(),
                                        'isCancelledByProviderList' => $isCancelledByProviderList,
                                        'isCancelledByCustomerList' => $isCancelledByCustomerList,
                                        'bookingListReasonTab' => $bookingListReasonTab,
                                        'queryParams' => $queryParams,
                                        'followupListMeta' => $followupListMeta ?? [],
                                    ])
                                @empty
                                    <div class="text-center py-5 text-muted">
                                        @if($isCancelledByProviderList)
                                            {{ translate('Cancelled_by_provider_list_empty') }}
                                        @elseif($isCancelledByCustomerList)
                                            {{ translate('Cancelled_by_customer_list_empty') }}
                                        @else
                                            {{ translate('no data available') }}
                                        @endif
                                    </div>
                                @endforelse
                            </div>
                            <div class="d-flex justify-content-end">
                                {!! $bookings->links() !!}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>

    @if(request('booking_status') === 'reopened')
        @include('bookingmodule::admin.booking.partials._reopen-resolve-modal', [
            'modalId' => 'reopenResolveModalGlobal',
            'formId' => 'reopenResolveFormGlobal',
            'formAction' => '#',
        ])
    @endif
@endsection

@push('css_or_js')
    <style>
        .booking-status-tabs-toggle {
            cursor: pointer;
            white-space: nowrap;
        }
    </style>
@endpush

@push('script')
    <script>
        (function($) {
            "use strict";

            $('#category_selector__select').on('change', function() {
                var selectedValues = $(this).val();
                if (selectedValues !== null && selectedValues.includes('all')) {
                    $(this).find('option').not(':disabled').prop('selected', 'selected');
                    $(this).find('option[value="all"]').prop('selected', false);
                }
            });

            $('#sub_category_selector__select').on('change', function() {
                var selectedValues = $(this).val();
                if (selectedValues !== null && selectedValues.includes('all')) {
                    $(this).find('option').not(':disabled').prop('selected', 'selected');
                    $(this).find('option[value="all"]').prop('selected', false);
                }
            });

            $('#zone_selector__select').on('change', function() {
                var selectedValues = $(this).val();
                if (selectedValues !== null && selectedValues.includes('all')) {
                    $(this).find('option').not(':disabled').prop('selected', 'selected');
                    $(this).find('option[value="all"]').prop('selected', false);
                }
            });

            $('#assignee_selector__select').on('change', function() {
                var selectedValues = $(this).val();
                if (selectedValues !== null && selectedValues.includes('all')) {
                    $(this).find('option').not(':disabled').prop('selected', 'selected');
                    $(this).find('option[value="all"]').prop('selected', false);
                }
            });

            $('#booking_source_selector__select').on('change', function() {
                var selectedValues = $(this).val();
                if (selectedValues !== null && selectedValues.includes('all')) {
                    $(this).find('option').not(':disabled').prop('selected', 'selected');
                    $(this).find('option[value="all"]').prop('selected', false);
                }
            });

            $('.category-select').select2({
                placeholder: "{{ translate('Select Category') }}"
            });
            $('.subcategory-select').select2({
                placeholder: "{{ translate('Select Subcategory') }}"
            });
            $('.zone-select').select2({
                placeholder: "{{ translate('Select Zone') }}"
            });
            $('.assignee-select').select2({
                placeholder: "{{ translate('Select_Assignee') }}"
            });
            $('.booking-source-select').select2({
                placeholder: "{{ translate('Select_Source') }}"
            });
            $('.booking-status-select').select2({
                placeholder: "{{ translate('Select_booking_status') }}",
                minimumResultsForSearch: 0
            });

        })(jQuery);
    </script>

    @if(request('booking_status') === 'reopened')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var modalEl = document.getElementById('reopenResolveModalGlobal');
            if (!modalEl) return;
            var hasOldRemarks = @json(strlen((string) (old('reopen_resolve_remarks') ?? '')) > 0);
            modalEl.addEventListener('show.bs.modal', function (e) {
                var btn = e.relatedTarget;
                var url = btn && btn.getAttribute('data-resolve-action');
                var form = modalEl.querySelector('#reopenResolveFormGlobal');
                if (form && url) {
                    form.setAttribute('action', url);
                }
                var ta = modalEl.querySelector('textarea[name="reopen_resolve_remarks"]');
                if (ta && !hasOldRemarks) {
                    ta.value = '';
                }
            });
        });
    </script>
    @endif

    <script>
        (function () {
            'use strict';

            var storageKey = 'adminBookingListExtraStatusTabsExpanded';

            function getBookingStatusTabsRoot(root) {
                if (root && root.querySelector) {
                    return root.querySelector('.booking-status-tabs-wrap') ? root : document;
                }
                return document;
            }

            function setExtraTabsExpanded(toggleBtn, tabsWrap, expanded) {
                if (tabsWrap) {
                    tabsWrap.classList.toggle('is-expanded', expanded);
                }

                var stateMore = toggleBtn.querySelector('.toggle-state-more');
                var stateLess = toggleBtn.querySelector('.toggle-state-less');
                if (stateMore) {
                    stateMore.classList.toggle('d-none', expanded);
                }
                if (stateLess) {
                    stateLess.classList.toggle('d-none', !expanded);
                }

                toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                try {
                    localStorage.setItem(storageKey, expanded ? '1' : '0');
                } catch (e) {}
            }

            function initBookingStatusTabsToggle(root) {
                root = getBookingStatusTabsRoot(root);
                var toggleBtn = root.querySelector('.booking-status-tabs-toggle');
                var tabsWrap = root.querySelector('.booking-status-tabs-wrap');
                if (!toggleBtn || !tabsWrap || toggleBtn.dataset.tabsToggleInit === '1') {
                    return;
                }

                toggleBtn.dataset.tabsToggleInit = '1';

                var initiallyExpanded = tabsWrap.classList.contains('is-expanded');
                if (!initiallyExpanded) {
                    try {
                        initiallyExpanded = localStorage.getItem(storageKey) === '1';
                    } catch (e) {}
                }

                setExtraTabsExpanded(toggleBtn, tabsWrap, initiallyExpanded);
            }

            function handleBookingStatusTabsToggleClick(event) {
                var toggleBtn = event.target.closest('.booking-status-tabs-toggle');
                if (!toggleBtn) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();

                var tabsWrap = toggleBtn.closest('.booking-status-tabs-wrap');
                if (!tabsWrap) {
                    return;
                }

                var isExpanded = toggleBtn.getAttribute('aria-expanded') === 'true';
                setExtraTabsExpanded(toggleBtn, tabsWrap, !isExpanded);
            }

            if (!window.__bookingStatusTabsToggleBound) {
                window.__bookingStatusTabsToggleBound = true;
                document.addEventListener('click', handleBookingStatusTabsToggleClick);
                document.addEventListener('admin:page-loaded', function (event) {
                    initBookingStatusTabsToggle(event.detail && event.detail.root ? event.detail.root : document);
                });
            }

            initBookingStatusTabsToggle(document);
        })();
    </script>

    <script>
        $(document).ready(function() {
            // $('#reset-btn').on('click', function() {
            //     $('#filter-form')[0].reset();
            //     $('.subcategory-select').val([]).trigger('change');
            //     $('.category-select').val([]).trigger('change');
            //     $('.zone-select').val([]).trigger('change');
            // });

            $('#reset-btn').on('click', function() {
                @if($isCancelledByProviderList)
                window.location.href = '{{ route('admin.booking.list.cancelled_by_provider', ['service_type' => 'all']) }}';
                @elseif($isCancelledByCustomerList)
                window.location.href = '{{ route('admin.booking.list.cancelled_by_customer', ['service_type' => 'all']) }}';
                @elseif($isRepeatBookingList)
                window.location.href = '{{ route('admin.booking.repeat_list', ['booking_status' => 'all', 'service_type' => 'all']) }}';
                @else
                window.location.href = '{{ route('admin.booking.list', ['booking_status' => 'all', 'service_type' => 'all']) }}';
                @endif
            });
        });
    </script>

    <script>
        (function () {
            'use strict';

            function isBookingCardInteractiveTarget(target) {
                return !!target.closest('a, button, input, select, textarea, label, .dropdown-menu, [data-bs-toggle]');
            }

            function handleBookingCompactCardClick(event) {
                var card = event.target.closest('.booking-compact-card.bc-card-navigable[data-href]');
                if (!card || isBookingCardInteractiveTarget(event.target)) {
                    return;
                }

                var href = card.getAttribute('data-href');
                if (href) {
                    window.location.href = href;
                }
            }

            if (!window.__bookingCompactCardNavBound) {
                window.__bookingCompactCardNavBound = true;
                document.addEventListener('click', handleBookingCompactCardClick);
            }
        })();
    </script>

    <script>
        (function () {
            var form = document.getElementById('booking-list-search-form');
            var input = document.getElementById('booking-list-search-input');
            if (!form || !input) {
                return;
            }

            var debounceTimer = null;
            var lastSubmitted = (input.value || '').trim();

            function submitSearch() {
                var next = (input.value || '').trim();
                if (next === lastSubmitted) {
                    return;
                }
                lastSubmitted = next;
                form.submit();
            }

            input.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(submitSearch, 400);
            });

            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(debounceTimer);
                    submitSearch();
                }
            });

            if (input.value) {
                input.focus();
                var len = input.value.length;
                try {
                    input.setSelectionRange(len, len);
                } catch (err) {}
            }
        })();
    </script>
@endpush
