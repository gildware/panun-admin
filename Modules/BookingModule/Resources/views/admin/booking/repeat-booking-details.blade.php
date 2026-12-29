@extends((request()->boolean('in_modal') || request()->boolean('inModal')) ? 'bookingmodule::admin.booking.layout-modal' : 'adminmodule::layouts.master')

@section('title', translate('Booking_Details'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/admin-module/plugins/swiper/swiper-bundle.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/booking-detail-redesign.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/booking-detail-redesign.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/chatting-module/css/staff-chat-entity-badges.css') }}?v={{ @filemtime(public_path('assets/chatting-module/css/staff-chat-entity-badges.css')) ?: time() }}">
    @include('bookingmodule::admin.booking.partials._booking-status-colors-styles')
    @include('bookingmodule::admin.booking.partials._booking-comments-styles')
    @include('bookingmodule::admin.booking.partials._booking-followup-styles')
@endpush

@section('content')
    @php
        $bookingHasTax = (float)($booking->total_tax_amount ?? 0) > 0;
        extract(repeat_admin_detail_chrome_vars($booking, $customerAddress ?? null, ! empty($canStopRepeatSeries)));
        $canExtend = ! empty($canExtendRepeatSeries);
        $repeatChromeShowScheduleVisit = $canExtend;
        $repeatChromeShowAddVisit = $canExtend;
        $customerName = $repeatChromeCustomerName ?? null;
        $customerPhone = $repeatChromeCustomerPhone ?? null;
        $customer_name = $customerName;
        $customer_phone = $customerPhone;
        $openVisitId = (string) request()->query('visit', '');
        $repeatPaymentHistoryModalId = 'bookingPaymentHistoryModal-' . $booking->id;
        $seriesPayable = round((float) get_booking_total_amount($booking), 2);
        $seriesPaid = round((float) get_booking_total_paid($booking), 2);
        $seriesAddPaymentRemaining = round((float) get_booking_admin_add_payment_remaining_amount($booking), 2);
        $seriesAddPaymentStatus = strtolower(trim((string) ($booking->booking_status ?? '')));
        $seriesAddPaymentAllowedByStatus = in_array($seriesAddPaymentStatus, ['pending', 'accepted', 'ongoing'], true)
            || ($seriesAddPaymentStatus === 'on_hold' && booking_on_hold_is_after_visit_from_ongoing($booking))
            || ($seriesAddPaymentStatus === 'completed' && $seriesAddPaymentRemaining > 0.009);
        $showSeriesAddPayment = auth()->check()
            && auth()->user()->can('booking_can_manage_status')
            && $seriesAddPaymentAllowedByStatus
            && $seriesAddPaymentRemaining > 0.009
            && ! in_array($seriesAddPaymentStatus, ['canceled', 'cancelled', 'refunded'], true);
    @endphp
    <div class="main-content">
        <div class="container-fluid">
            <div class="page-title-wrap mb-3">
                <h2 class="page-title">{{ translate('Booking_Details') }} </h2>
            </div>
            <div class="row">
                <div class="col-12 booking-detail-v2 booking-detail-v2--{{ $repeatChromeStatusClass }}">
                    <div class="booking-detail-v2__wrap">
                        @include('adminmodule::admin.ai-manager._record-banner')
                        @include('leadmanagement::admin.partials._record-ai-review', [
                            'recordAiReview' => app(\Modules\LeadManagement\Services\RecordAiReviewService::class)->find('booking', $booking->id),
                            'aiReviewCanRun' => auth()->user()?->can('booking_view'),
                            'aiReviewRunUrl' => route('admin.booking.ai-review', $booking->id),
                            'aiReviewKind' => 'booking',
                            'aiReviewCardClass' => 'record-ai-review-card',
                        ])
                        @include('bookingmodule::admin.booking.partials._repeat-detail-compact-topbar')
                        @include('bookingmodule::admin.booking.partials._repeat-detail-compact-header')

                        @php
                            $maxBookingAmount = business_config('max_booking_amount', 'booking_setup')->live_values;
                        @endphp
                        @if (
                            $booking['payment_method'] == 'cash_after_service' &&
                                $booking->is_verified == '0' &&
                                $booking->total_booking_amount >= $maxBookingAmount)
                            @can('booking_can_approve_or_deny')
                                <span class="btn btn--primary verify-booking-request" data-id="{{ $booking->id }}"
                                    data-bs-toggle="modal" data-bs-target="#exampleModal--{{ $booking->id }}">
                                    <span class="material-icons">done</span>
                                    {{ translate('verify booking request') }}
                                </span>
                            @endcan

                            <div class="modal fade" id="exampleModal--{{ $booking->id }}" tabindex="-1"
                                aria-labelledby="exampleModalLabel--{{ $booking->id }}" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-body p-4 py-5">
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                aria-label="Close"></button>
                                            <div class="text-center mb-4 pb-3">
                                                <div class="text-center">
                                                    <img class="mb-4"
                                                        src="{{ asset('/assets/admin-module/img/booking-req-status.png') }}"
                                                        alt="">
                                                </div>
                                                <h3 class="mb-1 fw-medium">
                                                    {{ translate('Verify the booking request status?') }}</h3>
                                                <p class="fs-12 fw-medium text-muted">
                                                    {{ translate('Need verification for max booking amount') }}</p>
                                            </div>
                                            <form method="post"
                                                action="{{ route('admin.booking.verification-status', [$booking->id]) }}">
                                                @csrf
                                                <div class="c1-light-bg p-4 rounded">
                                                    <h5 class="mb-3">{{ translate('Request Status') }}</h5>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <div class="form-check-inline">
                                                            <input
                                                                class="form-check-input approve-request check-approve-status booking-verification-status"
                                                                checked type="radio" name="status" id="inlineRadio1"
                                                                value="approve">
                                                            <label class="form-check-label"
                                                                for="inlineRadio1">{{ translate('Approve the Request') }}</label>
                                                        </div>
                                                        <div class="form-check-inline">
                                                            <input class="form-check-input deny-request booking-verification-status" type="radio"
                                                                name="status" id="inlineRadio2" value="deny">
                                                            <label class="form-check-label"
                                                                for="inlineRadio2">{{ translate('Deny the Request') }}</label>
                                                        </div>
                                                    </div>
                                                    <div class="mt-4 cancellation-note" style="display: none;">
                                                        <textarea class="form-control h-69px" placeholder="{{ translate('Cancellation Note ...') }}" name="booking_deny_note"
                                                            id="add-your-note"></textarea>
                                                    </div>
                                                </div>
                                                <div class="d-flex justify-content-center mt-4">
                                                    <button type="submit"
                                                        class="btn btn--primary">{{ translate('submit') }}</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                        @if (
                            $booking['payment_method'] == 'cash_after_service' &&
                                $booking->is_verified == '2' &&
                                $booking->total_booking_amount >= $maxBookingAmount)
                            @can('booking_can_manage_status')
                                <span class="btn btn--primary change-booking-request" data-id="{{ $booking->id }}"
                                    data-bs-toggle="modal" data-bs-target="#exampleModals--{{ $booking->id }}">
                                    <span class="material-icons">done</span>{{ translate('Change Request Status') }}
                                </span>
                            @endcan

                            <div class="modal fade" id="exampleModals--{{ $booking->id }}" tabindex="-1"
                                aria-labelledby="exampleModalLabels--{{ $booking->id }}" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-body pt-5 p-md-5">
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                aria-label="Close"></button>
                                            <div class="text-center mb-4 pb-3">
                                                <img class="mb-4"
                                                    src="{{ asset('/assets/admin-module/img/booking-req-status.png') }}"
                                                    alt="">
                                                <h3 class="mb-1 fw-medium">
                                                    {{ translate('Verify the booking request status?') }}</h3>
                                                <p class="text-start fs-12 fw-medium text-muted">
                                                    {{ translate('Need verification for max booking amount') }}</p>
                                            </div>
                                            <form method="post"
                                                action="{{ route('admin.booking.verification-status', [$booking->id]) }}">
                                                @csrf

                                                <div class="c1-light-bg p-4 rounded">
                                                    <h5 class="mb-3">{{ translate('Request Status') }}</h5>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <div class="form-check-inline">
                                                            <input class="form-check-input approve-request" checked
                                                                type="radio" name="status" id="inlineRadio1"
                                                                value="approve">
                                                            <label class="form-check-label"
                                                                for="inlineRadio1">{{ translate('Approve the Request') }}</label>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="d-flex justify-content-center mt-4">
                                                    <button type="submit"
                                                        class="btn btn--primary">{{ translate('submit') }}</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

            <div class="d-flex flex-wrap justify-content-between align-items-center flex-xxl-nowrap gap-3 mb-4 booking-detail-nav-wrap">
                @include('bookingmodule::admin.booking.partials._repeat-booking-tabs', [
                    'booking' => $booking,
                    'webPage' => $webPage ?? 'details',
                    'sortedComments' => $sortedComments ?? collect(),
                ])

                @php
                    $max_booking_amount = business_config('max_booking_amount', 'booking_setup')->live_values ?? 0;
                @endphp

                @if (
                    $booking->is_verified == 2 &&
                        $booking->payment_method == 'cash_after_service' &&
                        $max_booking_amount <= $booking->total_booking_amount)
                    <div class="border border-danger-light bg-soft-danger rounded py-3 px-3 text-dark">
                        <span class="text-danger"># {{ translate('Note: ') }}</span>
                        <span>{{ $booking?->bookingDeniedNote?->value }}</span>
                    </div>
                @endif

                @if ($booking->is_paid == 0 && $booking->payment_method == 'offline_payment')
                    <div class="border border-danger-light bg-soft-danger rounded py-3 px-3 text-dark">
                        <span>
                            <span class="text-danger fw-semibold"> # {{ translate('Note: ') }} </span>
                            {{ translate('Please Check & Verify the payment information weather it is correct or not before confirm the booking. ') }}
                        </span>
                    </div>
                @endif

            </div>

            @include('bookingmodule::admin.booking.partials._booking-followup-alerts', [
                'booking' => $booking,
                'followupDetailMeta' => $followupDetailMeta ?? null,
            ])

            <div class="booking-overview-trio mb-3">
                <div class="booking-overview-trio__cell">
                    @include('bookingmodule::admin.booking.partials._booking-overview-party-customer', [
                        'booking' => $booking,
                        'customerName' => $customerName ?? null,
                        'customerPhone' => $customerPhone ?? null,
                        'customerAddress' => $customerAddress ?? null,
                        'followupDetailMeta' => $followupDetailMeta ?? null,
                        'nextFollowupCustomer' => $nextFollowupCustomer ?? null,
                    ])
                </div>
                <div class="booking-overview-trio__cell">
                    @include('bookingmodule::admin.booking.partials._booking-overview-party-provider', [
                        'booking' => $booking,
                        'followupDetailMeta' => $followupDetailMeta ?? null,
                        'nextFollowupProvider' => $nextFollowupProvider ?? null,
                        'bookingNotEditable' => $bookingNotEditable ?? false,
                    ])
                </div>
                <div class="booking-overview-trio__cell">
                    @include('bookingmodule::admin.booking.partials._repeat-payment-snapshot', [
                        'booking' => $booking,
                        'viewAllHref' => '',
                        'viewAllModalId' => $repeatPaymentHistoryModalId,
                    ])
                </div>
            </div>

            <div class="row gy-3">
                <div class="col-lg-8 order-1">
                    @if ($booking->totalCount == 0)
                    <div class="card mb-3">
                        <div class="card-body py-4">
                            <p class="mb-2 fw-semibold">{{ translate('Not_scheduled_yet') }}</p>
                            <p class="text-muted mb-0">{{ translate('Repeat_visits_schedule_or_log_help') }}</p>
                        </div>
                    </div>
                    @endif
                    @if(!is_null($booking->nextService))
                    <div class="card mb-3 repeat-next-card">
                        <div class="card-header shadow-none border-bottom">
                            <div
                                class="d-flex flex-column flex-sm-row justify-content-sm-between align-items-sm-center gap-3 flex-wrap">
                                <div class="d-flex align-items-center gap-2">
                                    <h3>
                                        {{ translate('Next Upcoming') }} # {{ $booking->nextService['readable_id'] }}
                                    </h3>
                                    <span class="badge badge-{{
                                        $booking->nextService['booking_status'] == 'ongoing' ? 'warning' :
                                        ($booking->nextService['booking_status'] == 'completed' ? 'success' :
                                        ($booking->nextService['booking_status'] == 'canceled' ? 'danger' : 'info'))
                                    }}">
                                        {{ ucwords($booking->nextService['booking_status']) }}
                                    </span>
                                </div>

                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    @php
                                        $nextVisitModalId = 'repeat-visit-modal-' . $booking->nextService['id'];
                                        $__nextCanReschedule = in_array($booking->nextService['booking_status'] ?? '', ['pending', 'accepted', 'ongoing', 'on_hold'], true);
                                    @endphp
                                    <button type="button" class="btn btn-demo-outline btn-sm text-capitalize fw-semibold js-repeat-visit-toggle"
                                            data-visit-id="{{ $booking->nextService['id'] }}"
                                            data-bs-toggle="modal" data-bs-target="#{{ $nextVisitModalId }}">
                                        {{ translate('view_details') }}
                                    </button>
                                    @if ($__nextCanReschedule)
                                        @can('booking_can_manage_status')
                                            <button type="button" class="btn btn-demo-outline btn-sm text-capitalize fw-semibold" data-bs-toggle="modal" data-bs-target="#reschedule-{{ $booking->nextService['id'] }}">
                                                {{ translate('Reschedule_visit') }}
                                            </button>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-6">
                                    <button type="button"
                                        class="btn btn--light border-dashed text-capitalize title-color d-flex flex-wrap gap-1">
                                        {{ translate('Scheduled At') }}:
                                        <span class="opacity-75">{{ date('d-M-Y h:ia', strtotime($booking->nextService['service_schedule'])) }}</span>
                                    </button>
                                    @include('bookingmodule::admin.booking.partials._repeat-visit-remarks', ['remarks' => $booking->nextService['visit_remarks'] ?? ''])
                                </div>
                                <div class="col-md-6">
                                    <div class="d-flex gap-30 justify-content-md-around mt-3 mt-md-0">
                                        <div>
                                            <p class="mb-2">
                                                <span>{{ translate('Booking_Amount') }}</span>
                                            </p>
                                            <h5 class="fz-14">{{ with_currency_symbol($booking->nextService['total_booking_amount']) }}
                                            </h5>
                                        </div>
                                        <div class="border--start ps-30">
                                            <p class="mb-2">
                                                <span>{{ translate('Payment_Status') }}</span>
                                            </p>
                                            <h5 class="fz-14">
                                                <span class="text-{{ $booking->nextService['is_paid'] ? 'success' : 'danger' }}"
                                                    id="payment_status__span">{{ $booking->nextService['is_paid'] ? translate('Paid') : translate('Unpaid') }}</span>
                                            </h5>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex gap-5">

                                </div>
                            </div>
                        </div>
                    </div>
                    @include('bookingmodule::admin.booking.partials._reschedule-repeat-visit-modal', [
                        'repeatId' => $booking->nextService['id'],
                        'schedule' => $booking->nextService['service_schedule'],
                    ])
                    @endif
                    @php
                        $canEditRepeatServices = in_array($booking['booking_status'], ['accepted', 'ongoing']) && ! is_null($booking->nextService) && ! $booking->nextService['is_paid'] && $booking->nextService['payment_method'] == 'cash_after_service';
                        $hasCanEditSeriesDates = ! empty($canEditSeriesDates);
                        $hasRepeatStoppedAt = ! empty($booking['repeatStoppedAt']);
                        $hasRepeatUntilStopped = ! empty($booking['repeatUntilStopped']);
                        $hasNoSeriesEnd = $hasRepeatUntilStopped || empty($booking['seriesEndDate']);
                        $hasWeekNames = $booking->bookingType == 'weekly' && ! empty($booking['weekNames']);
                        $hasMonthDays = $booking->bookingType == 'monthly' && ! empty($booking['monthDays']);
                        $hasVisitsPerPeriod = ($booking['visitsPerPeriod'] ?? 0) > 0;
                        $hasTotalCount = $booking->totalCount > 0;
                        $hasZeroCount = $booking->totalCount == 0;
                    @endphp
                    <section class="summary-panel booking-summary-panel repeat-series-box mb-3" id="repeat-series-box">
                        <div class="summary-panel__head">
                            <h2 class="summary-panel__title">
                                <span class="material-icons">event_repeat</span>
                                {{ translate('Series_details') }}
                            </h2>
                            <div class="summary-panel__head-actions">
                                @if($hasCanEditSeriesDates)
                                    @can('booking_edit')
                                        <button type="button" class="btn btn-demo-outline btn-sm"
                                            data-bs-toggle="modal" data-bs-target="#editRepeatSeriesDatesModal">
                                            {{ translate('Change_series_dates') }}
                                        </button>
                                    @endcan
                                @endif
                            </div>
                        </div>
                        <div class="repeat-series-facts">
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Total_Booking') }}</span>
                                <span class="repeat-series-facts__value">{{ $booking->totalCount }}</span>
                            </div>
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Booking_Type') }}</span>
                                <span class="repeat-series-facts__value">
                                    {{ ucwords($booking->bookingType) }}
                                    @if ($hasVisitsPerPeriod)
                                        — {{ (int) $booking['visitsPerPeriod'] }}
                                        {{ match ($booking->bookingType) {
                                            'daily' => translate('visits_per') . ' ' . translate('Repeat_period_day'),
                                            'weekly' => translate('visits_per') . ' ' . translate('Repeat_period_week'),
                                            'yearly' => translate('visits_per') . ' ' . translate('Repeat_period_year'),
                                            default => translate('visits_per') . ' ' . translate('Repeat_period_month'),
                                        } }}
                                    @endif
                                </span>
                            </div>
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Series_start_date') }}</span>
                                <span class="repeat-series-facts__value">{{ $booking['seriesStartDate'] ?? $booking->startDate }}</span>
                            </div>
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Series_end_date') }}</span>
                                <span class="repeat-series-facts__value">
                                    @if($hasRepeatStoppedAt)
                                        {{ translate('Stopped') }}
                                    @elseif($hasNoSeriesEnd)
                                        {{ translate('No_end_date') }}
                                    @else
                                        {{ $booking['seriesEndDate'] }}
                                    @endif
                                </span>
                            </div>
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Completed') }}</span>
                                <span class="repeat-series-facts__value">{{ $booking->completedCount }}</span>
                            </div>
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Canceled') }}</span>
                                <span class="repeat-series-facts__value">{{ $booking->canceledCount }}</span>
                            </div>
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Payment') }}</span>
                                <span class="repeat-series-facts__value">{{ ucwords(str_replace('_', ' ', $booking->payment_method)) }}</span>
                            </div>
                            <div class="repeat-series-facts__item">
                                <span class="repeat-series-facts__label">{{ translate('Total_Amount') }}</span>
                                <span class="repeat-series-facts__value">{{ with_currency_symbol($seriesPayable) }}</span>
                            </div>
                            @if($hasWeekNames)
                                <div class="repeat-series-facts__item">
                                    <span class="repeat-series-facts__label">{{ translate('Weekly Selected Days') }}</span>
                                    <span class="repeat-series-facts__value">{{ implode(', ', $booking->weekNames) }}</span>
                                </div>
                            @endif
                            @if($hasMonthDays)
                                <div class="repeat-series-facts__item">
                                    <span class="repeat-series-facts__label">{{ translate('Monthly_visit_days') }}</span>
                                    <span class="repeat-series-facts__value">{{ implode(', ', $booking['monthDays']) }}</span>
                                </div>
                            @endif
                            @if($hasTotalCount)
                                <div class="repeat-series-facts__item">
                                    <span class="repeat-series-facts__label">{{ translate('Arrival') }}</span>
                                    <span class="repeat-series-facts__value">{{ $booking->time }}</span>
                                </div>
                            @endif
                        </div>
                        @if ($hasZeroCount)
                            <p class="repeat-series-facts__note">{{ translate('Repeat_visits_schedule_or_log_help') }}</p>
                        @endif
                        @if($hasRepeatUntilStopped)
                            <p class="repeat-series-facts__note">{{ translate('Repeat_until_stopped_help') }}</p>
                        @endif
                    </section>
                </div>
                <div class="col-12 order-3">
                    <section class="summary-panel booking-summary-panel" id="booking-summary">
                        <div class="summary-panel__head">
                            <h2 class="summary-panel__title">
                                <span class="material-icons">receipt_long</span>
                                {{ translate('All_Booking_Summary') }}
                            </h2>
                            <div class="summary-panel__head-actions">
                                    @if ($canEditRepeatServices)
                                        @can('booking_edit')
                                            <button type="button" class="btn btn-demo-outline btn-sm" data-bs-toggle="modal"
                                                data-bs-target="#serviceUpdateModal--{{ $booking['id'] }}" data-toggle="tooltip"
                                                title="{{ translate('Repeat_series_edit_services_help') }}">
                                                <span class="material-symbols-outlined">edit</span>{{ translate('Edit Services') }}
                                            </button>
                                        @endcan
                                    @endif
                                    @can('booking_edit')
                                        <button type="button" class="btn btn-demo-outline btn-sm" data-bs-toggle="modal"
                                            data-bs-target="#repeatVisitingChargeModal">
                                            <span class="material-symbols-outlined">payments</span>{{ translate('Visiting_charges') }}
                                        </button>
                                    @endcan
                                    <a href="#repeat-service-log" class="btn btn-demo-outline btn-sm">{{translate('View_all_visits')}}</a>
                            </div>
                        </div>
                        <div class="summary-panel__body">
                            <div class="summary-panel__split">
                            <div class="summary-panel__services">
                            <div class="summary-table-wrap table-responsive">
                                <table class="table text-nowrap align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th class="ps-lg-3">{{ translate('Service') }}</th>
                                            <th>{{ translate('Price') }}</th>
                                            <th>{{ translate('Order_Qty') }}</th>
                                            <th>{{ translate('Discount') }}</th>
                                            <th class="text--end">{{ translate('Total') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php
                                            $subTotal = 0;
                                            $summaryDetails = !empty($booking->nextService['detail'])
                                                ? $booking->nextService['detail']
                                                : ($booking->detail ?? []);
                                            $visitLinesTotal = 0;
                                            foreach ($booking['repeats'] ?? [] as $repeatRow) {
                                                if (in_array($repeatRow['booking_status'] ?? '', ['canceled', 'cancelled', 'refunded'], true)) {
                                                    continue;
                                                }
                                                foreach ($repeatRow['detail'] ?? [] as $repeatLine) {
                                                    $visitLinesTotal += (float) ($repeatLine['total_cost'] ?? 0);
                                                }
                                            }
                                        @endphp
                                        @if (!empty($summaryDetails))
                                            @foreach ($summaryDetails as $detail)
                                                <tr>
                                                    <td class="text-wrap ps-lg-3">
                                                        @if (isset($detail['service']))
                                                            <div class="d-flex flex-column">
                                                                <a href="{{ route('admin.service.detail', [$detail['service']['id']]) }}"
                                                                   class="fw-bold">{{ Str::limit($detail['service']['name'], 30) }}</a>
                                                                <div class="text-capitalize">
                                                                    {{ Str::limit($detail['variant_key'] ?? '', 50) }}
                                                                </div>
                                                                @if ($detail['overall_coupon_discount_amount'] > 0)
                                                                    <small class="fz-10 text-capitalize">{{ translate('coupon_discount') }}:
                                                                        -{{ with_currency_symbol($detail['overall_coupon_discount_amount']) }}</small>
                                                                @endif
                                                            </div>
                                                        @else
                                                            <span class="badge badge-pill badge-danger">{{ translate('Service_unavailable') }}</span>
                                                        @endif
                                                    </td>
                                                    <td>{{ with_currency_symbol($detail['service_cost']) }}</td>
                                                    <td>
                                                        <span class="margin-left-20">{{ $detail['quantity'] }}</span>
                                                        @if($booking['repeatHistory'])
                                                        <p class="text-primary fs-12 fw-semibold" data-bs-toggle="modal" data-bs-target="#tableModal" >{{ translate('Updated') }}</p>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if ($detail['discount_amount'] > 0)
                                                            {{ with_currency_symbol($detail['discount_amount']) }}
                                                        @elseif($detail['campaign_discount_amount'] > 0)
                                                            {{ with_currency_symbol($detail['campaign_discount_amount']) }}
                                                        @else
                                                            {{ with_currency_symbol(0) }}
                                                        @endif
                                                    </td>
                                                    <td class="text--end">{{ with_currency_symbol($detail['total_cost']) }}
                                                    </td>
                                                </tr>
                                                @php
                                                    $subTotal += $detail['service_cost'] * $detail['quantity'];
                                                @endphp
                                            @endforeach
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            </div>
                            <div class="summary-panel__breakdown">
                            <div class="summary-breakdown-wrap">
                                        <table class="booking-summary-breakdown breakdown-table mb-0">
                                            <tbody>
                                                @if($booking['repeatHistory'])
                                                    <tr>
                                                        <td class="text-capitalize">{{ translate('Initial Sub Total') }} x {{ count($booking->repeat) }} {{translate('days')}}</td>
                                                        <td class="text--end pe--4">{{ with_currency_symbol($visitLinesTotal > 0 ? $visitLinesTotal : ($subTotal * $booking->totalCount)) }}</td>
                                                    </tr>
                                                    <tr>
                                                        <td class="text-capitalize">{{translate('Updated Sub Total')}}  <span class="text-primary fs-12 fw-semibold" data-bs-toggle="modal" data-bs-target="#tableModal">({{translate('view_History')}})</span></td>
                                                        <td class="text--end pe--4">
                                                            {{with_currency_symbol($booking->total_booking_amount + ($booking->total_discount_amount + $booking->total_coupon_discount_amount + $booking->total_campaign_discount_amount + $booking->total_referral_discount_amount) - ($booking->total_tax_amount + $booking->extra_fee))}}
                                                        </td>
                                                    </tr>
                                                @else
                                                    <tr>
                                                        <td class="text-capitalize">
                                                            @if ($booking->totalCount > 0)
                                                                {{ translate('Sub Total') }} x {{ (int) $booking->totalCount }} {{ translate('visits') }}
                                                            @else
                                                                {{ translate('Quoted_per_visit') }}
                                                            @endif
                                                        </td>
                                                        <td class="text--end pe--4">{{ with_currency_symbol($visitLinesTotal > 0 ? $visitLinesTotal : ((int) $booking->totalCount > 0 ? $subTotal * $booking->totalCount : $subTotal)) }}</td>
                                                    </tr>
                                                @endif
                                                @if (($booking->total_discount_amount ?? 0) > 0)
                                                <tr>
                                                    <td class="text-capitalize">{{ translate('Discount') }}</td>
                                                    <td class="text--end pe--4">
                                                        {{ with_currency_symbol($booking->total_discount_amount) }}</td>
                                                </tr>
                                                @endif
                                                @if (($booking->total_coupon_discount_amount ?? 0) > 0)
                                                <tr>
                                                    <td class="text-capitalize">{{ translate('coupon_discount') }}</td>
                                                    <td class="text--end pe--4">
                                                        {{ with_currency_symbol($booking->total_coupon_discount_amount) }}
                                                    </td>
                                                </tr>
                                                @endif
                                                @if (($booking->total_campaign_discount_amount ?? 0) > 0)
                                                <tr>
                                                    <td class="text-capitalize">{{ translate('campaign_discount') }}</td>
                                                    <td class="text--end pe--4">
                                                        {{ with_currency_symbol($booking->total_campaign_discount_amount) }}
                                                    </td>
                                                </tr>
                                                @endif
                                                @if($booking->total_referral_discount_amount > 0)
                                                    <tr>
                                                        <td class="text-capitalize">{{ translate('Referral Discount') }}</td>
                                                        <td class="text--end pe--4">
                                                            {{ with_currency_symbol($booking->total_referral_discount_amount) }}
                                                        </td>
                                                    </tr>
                                                @endif
                                                @if($bookingHasTax)
                                                <tr>
                                                    <td>{{ company_default_tax_label() }}</td>
                                                    <td class="text--end pe--4">
                                                        {{ with_currency_symbol($booking->total_tax_amount) }}</td>
                                                </tr>
                                                @endif
                                                @if ($booking->extra_fee > 0)
                                                    @if(is_array($booking->additional_charges_breakdown) && count($booking->additional_charges_breakdown))
                                                        @foreach($booking->additional_charges_breakdown as $acRow)
                                                            @if (($acRow['amount'] ?? 0) > 0)
                                                            <tr>
                                                                <td class="text-capitalize">{{ $acRow['name'] ?? translate('Additional_charges') }}</td>
                                                                <td class="text--end pe--4">{{ with_currency_symbol($acRow['amount'] ?? 0) }}</td>
                                                            </tr>
                                                            @endif
                                                        @endforeach
                                                    @else
                                                        <tr>
                                                            <td class="text-capitalize">{{ translate('Additional_charges') }}</td>
                                                            <td class="text--end pe--4">{{ with_currency_symbol($booking->extra_fee) }}</td>
                                                        </tr>
                                                    @endif
                                                @endif

                                                <tr>
                                                    <td><strong>{{ translate('Grand_Total') }}</strong></td>
                                                    <td class="text--end pe--4">
                                                        <strong>{{ with_currency_symbol($seriesPayable) }}</strong>
                                                    </td>
                                                </tr>
                                                @php
                                                    $canceledAmount = collect($booking->repeats ?? [])
                                                        ->whereIn('booking_status', ['canceled', 'cancelled'])
                                                        ->sum('total_booking_amount');
                                                @endphp
                                                <tr>
                                                    <td>{{ translate('Paid') }}</td>
                                                    <td class="text--end pe--4">
                                                        {{ with_currency_symbol($seriesPaid) }}
                                                    </td>
                                                </tr>

                                                @if ($canceledAmount > 0)
                                                <tr>
                                                    <td>{{ translate('Canceled_Amount') }}</td>
                                                    <td class="text--end pe--4">
                                                        {{ with_currency_symbol($canceledAmount) }}</td>
                                                </tr>
                                                @endif

                                                @if ($seriesAddPaymentRemaining > 0 && ! in_array($booking['booking_status'], ['canceled', 'cancelled', 'refunded'], true))
                                                    <tr>
                                                        <td>{{ translate('Due_Amount') }}</td>
                                                        <td class="text--end pe--4">
                                                            {{ with_currency_symbol($seriesAddPaymentRemaining) }}</td>
                                                    </tr>
                                                @endif

                                                @if ($booking->payment_method != 'cash_after_service' && $booking->additional_charge < 0)
                                                    <tr>
                                                        <td>{{ translate('Refund') }}</td>
                                                        <td class="text--end pe--4">
                                                            {{ with_currency_symbol(abs($booking->additional_charge)) }}
                                                        </td>
                                                    </tr>
                                                @endif
                                            </tbody>
                                        </table>
                            </div>
                            </div>
                            </div>
                        </div>
                    </section>
                </div>
                <div class="col-lg-4 order-2">
                    <div class="card">
                        <div class="card-body">
                            <h3 class="c1">{{ translate('Booking Setup') }}</h3>
                            <hr>
                             @can('booking_can_manage_status')
                                <div class="mt-3">
                                        @php
                                            $__repeatStatusNext = booking_admin_allowed_next_statuses_for_booking($booking);
                                            $maxBookingAmountRepeat = business_config('max_booking_amount', 'booking_setup')->live_values ?? 0;
                                            $__repeatStatusCashBlock = $booking['payment_method'] == 'cash_after_service' && $booking->is_verified == '2' && $booking->total_booking_amount >= $maxBookingAmountRepeat;
                                        @endphp
                                        <select class="js-select" id="booking_status" data-current="{{ $booking->booking_status }}" data-can-complete="{{ booking_can_be_completed($booking) ? '1' : '0' }}">
                                            <option value="0" disabled selected>{{ translate('Booking_Status') }}: {{ ucwords(str_replace('_', ' ', $booking->booking_status)) }}</option>
                                            @foreach ($__repeatStatusNext as $__selSt)
                                                @php
                                                    $__repeatOptDisabled = $__repeatStatusCashBlock && in_array($__selSt, ['pending', 'ongoing', 'completed'], true);
                                                    if ($__selSt === 'ongoing' && ! booking_can_mark_ongoing_by_service_schedule($booking)) {
                                                        $__repeatOptDisabled = true;
                                                    }
                                                    if ($__selSt === 'completed' && ! booking_can_be_completed($booking)) {
                                                        $__repeatOptDisabled = true;
                                                    }
                                                    $__repeatOptLabel = match ($__selSt) {
                                                        'accepted' => translate('Accept_Booking'),
                                                        'pending' => translate('Mark_as_Pending'),
                                                        'ongoing' => translate('Mark_as_Ongoing'),
                                                        'on_hold' => ($booking->booking_status ?? '') === 'ongoing' ? translate('Hold_after_visit') : translate('Put_on_hold'),
                                                        'completed' => translate('Complete_Booking'),
                                                        'canceled', 'cancelled' => translate('Cancel_Booking'),
                                                        default => ucwords(str_replace('_', ' ', $__selSt)),
                                                    };
                                                @endphp
                                                <option value="{{ $__selSt }}" @if($__repeatOptDisabled) disabled @endif>{{ $__repeatOptLabel }}</option>
                                            @endforeach
                                        </select>
                                </div>
                             @endcan

                            <div class="py-3 d-flex flex-column gap-3 mb-2">
                                @php
                                    $serviceAtProviderPlace = (int) ((business_config('service_at_provider_place', 'provider_config'))->live_values ?? 0);
                                @endphp
                                <div class="c1-light-bg radius-10">
                                    <div class="border-bottom d-flex align-items-center justify-content-between gap-2 py-3 px-4 mb-2">
                                        <h4 class="d-flex align-items-center gap-2">
                                            <span class="material-icons title-color">map</span>
                                            {{ translate('Service_location') }}
                                        </h4>
                                        <div class="d-flex align-items-center gap-2">
                                            @can('booking_edit')
                                                <div class="cursor-pointer" data-bs-toggle="modal"
                                                     data-bs-target="#serviceAddressModal--{{ $booking['id'] }}"
                                                     title="{{ translate('Edit_Details') }}">
                                                    <span class="material-symbols-outlined">edit_square</span>
                                                </div>
                                            @endcan
                                            @if($serviceAtProviderPlace == 1)
                                                @can('booking_edit')
                                                    <div class="cursor-pointer" data-bs-toggle="modal"
                                                         data-bs-target="#serviceLocationModal--{{ $booking['id'] }}"
                                                         title="{{ translate('Service_location') }}">
                                                        <span class="material-symbols-outlined">map</span>
                                                    </div>
                                                @endcan
                                            @endif
                                        </div>
                                    </div>

                                    <div class="py-3 px-4">
                                        @if($booking->service_location == 'provider')
                                            <div class="bg-warning p-3 rounded">
                                                <h5>{{ translate('Customer has to go to the Provider Location to receive the service') }}</h5>
                                            </div>
                                            <div class="mt-3">
                                                @if($booking->provider_id != null)
                                                    @if($booking->provider)
                                                        <h5 class="mb-1">{{ translate('Service Location') }}:</h5>
                                                        <div class="d-flex justify-content-between">
                                                            <p>{{ Str::limit($booking?->provider?->company_address ?? translate('not_available'), 100) }}</p>
                                                            <span class="material-icons">map</span>
                                                        </div>
                                                    @else
                                                        <p>{{ translate('Provider Unavailable') }}</p>
                                                    @endif
                                                @else
                                                    <h5 class="mb-1">{{ translate('Service Location') }}:</h5>
                                                    <p>{{ translate('The Service Location will be available after this booking accepts or assign to a provider') }}</p>
                                                @endif
                                            </div>
                                        @else
                                            <div class="bg-warning p-3 rounded">
                                                <h5>{{ translate('Provider has to go to the Customer Location to provide the service') }}</h5>
                                            </div>
                                            <div class="mt-3">
                                                <h5 class="mb-1">{{ translate('Service Location') }}:</h5>
                                                <div class="d-flex justify-content-between">
                                                    <p>{{ Str::limit($booking?->service_address?->address ?? translate('not_available'), 100) }}</p>
                                                    <span class="material-icons">map</span>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    @php
                        $revenueSettlement = get_booking_received_and_settlement($booking);
                        $bookingTotalForPayment = round((float) get_booking_payable_total_for_partial_dues($booking), 2);
                        $__bfsScaledLive = null;
                        if (trim((string) ($booking->settlement_outcome ?? '')) === \Modules\BookingModule\Services\BookingFinancialSettlementService::OUTCOME_SCALED_TO_PAYMENTS) {
                            $__bfsScaledLive = app(\Modules\BookingModule\Services\BookingFinancialSettlementService::class)->buildPreview($booking);
                        }
                        $__headerHasDisputedSnapshot = ! empty($booking->reopen_disputed_snapshot) && is_array($booking->reopen_disputed_snapshot);
                        $__disputedSnap = $__headerHasDisputedSnapshot ? (array) $booking->reopen_disputed_snapshot : [];
                        $__dsFinalAdmin = $__headerHasDisputedSnapshot ? round((float) ($__disputedSnap['final_admin_commission'] ?? 0), 2) : 0.0;
                        $__dsFinalProvider = $__headerHasDisputedSnapshot ? round((float) ($__disputedSnap['final_provider_earning'] ?? 0), 2) : 0.0;
                        $__dsCompanyAfter = $__headerHasDisputedSnapshot ? round((float) ($__disputedSnap['company_cash_after_refund'] ?? 0), 2) : 0.0;
                        $__dsProviderAfter = $__headerHasDisputedSnapshot ? round((float) ($__disputedSnap['provider_cash_after_refund'] ?? 0), 2) : 0.0;
                        $__dsCustomerPaid = $__headerHasDisputedSnapshot ? round((float) ($__disputedSnap['customer_paid_total'] ?? 0), 2) : 0.0;
                        $__dsCompanyPaysProvider = $__headerHasDisputedSnapshot ? round((float) ($__disputedSnap['company_pays_provider_total'] ?? ($__disputedSnap['company_owes_provider'] ?? 0)), 2) : 0.0;
                        $__dsProviderPaysCompany = $__headerHasDisputedSnapshot ? round((float) ($__disputedSnap['provider_total_remittance_to_company'] ?? ($__disputedSnap['provider_owes_company'] ?? 0)), 2) : 0.0;
                    @endphp
                    <div class="mt-3">
                        @include('bookingmodule::admin.booking.partials._booking-overview-revenue-settlement', [
                            'booking' => $booking,
                            'revenueSettlement' => $revenueSettlement,
                        ])
                    </div>
                </div>
            </div>

            <section id="repeat-service-log" class="repeat-detail-section mt-4">
                <div class="summary-panel booking-summary-panel mb-0">
                    <div class="summary-panel__head">
                        <h2 class="summary-panel__title">
                            <span class="material-icons">event_repeat</span>
                            {{ translate('service_log') }}
                        </h2>
                    </div>
                    <div class="summary-panel__body p-3">
                        @include('bookingmodule::admin.booking.partials._repeat-visits-board')
                    </div>
                </div>
            </section>

            @include('bookingmodule::admin.booking.partials._booking-activity-panel', [
                'booking' => $booking,
                'sortedComments' => $sortedComments ?? collect(),
                'commentParser' => $commentParser ?? null,
                'activityFollowups' => $activityFollowups ?? collect(),
                'followupDelayMeta' => $followupDelayMeta ?? [],
                'followupScheduleMinAt' => $followupScheduleMinAt ?? now()->format('Y-m-d\TH:i'),
                'requiresMandatoryNextFollowup' => $requiresMandatoryNextFollowup ?? $booking->requiresMandatoryNextFollowup(),
                'customerName' => $customerName ?? null,
                'customerPhone' => $customerPhone ?? null,
            ])
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('bookingmodule::admin.booking.partials.details._service-address-modal')
    @include('bookingmodule::admin.booking.partials._repeat-payment-history-modal', [
        'booking' => $booking,
        'repeatPaymentHistoryModalId' => $repeatPaymentHistoryModalId,
    ])
    @include('bookingmodule::admin.booking.partials._repeat-delete-payment-modal', [
        'booking' => $booking,
    ])
    @if(! empty($showSeriesAddPayment))
        @include('bookingmodule::admin.booking.partials._repeat-series-add-payment-modal', [
            'booking' => $booking,
            'seriesAddPaymentRemaining' => $seriesAddPaymentRemaining,
            'seriesAddPaymentStatus' => $seriesAddPaymentStatus,
        ])
    @endif
    @include('bookingmodule::admin.booking.partials._wallet-refund-revert-modal', ['booking' => $booking])
    @include('bookingmodule::admin.booking.partials._transfer-refund-revert-modal', ['booking' => $booking])

    @if(!empty($canEditSeriesDates))
        @can('booking_edit')
            <div class="modal fade" id="editRepeatSeriesDatesModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('admin.booking.repeat_series_dates', $booking->id) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title">{{ translate('Change_series_dates') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted">{{ translate('Change_series_dates_help') }}</p>
                                <div class="mb-3">
                                    <label class="form-label" for="series-start-date">{{ translate('Series_start_date') }}</label>
                                    <input type="date" name="series_start_date" id="series-start-date" class="form-control"
                                           value="{{ $booking['seriesStartDateInput'] ?? '' }}" required>
                                </div>
                                <div class="mb-0">
                                    <label class="form-label" for="series-end-date">{{ translate('Series_end_date') }}</label>
                                    <input type="date" name="series_end_date" id="series-end-date" class="form-control"
                                           value="{{ $booking['seriesEndDateInput'] ?? '' }}">
                                    <p class="form-text mb-0">{{ translate('Repeat_until_stopped_help') }}</p>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endcan
    @endif

    @if(!empty($canStopRepeatSeries))
        @can('booking_can_manage_status')
            <div class="modal fade" id="stopRepeatSeriesModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('admin.booking.stop_repeat', $booking->id) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title">{{ translate('Stop_series_and_complete') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                            </div>
                            <div class="modal-body">
                                <p class="mb-0">{{ translate('Stop_repeat_series_confirm') }}</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                <button type="submit" class="btn btn--danger">{{ translate('Stop_series_and_complete') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endcan
    @endif

    @include('bookingmodule::admin.booking.partials._add-repeat-visit-modal')
    @can('booking_edit')
        @php
            $visitingChargeMeta = is_array($booking->repeat_cadence_meta ?? null)
                ? ($booking->repeat_cadence_meta['visiting_charge'] ?? [])
                : [];
            $visitingChargeMode = ($visitingChargeMeta['mode'] ?? '') === 'once' ? 'once' : 'each';
            if (isset($visitingChargeMeta['amount'])) {
                $visitingChargeAmount = (float) $visitingChargeMeta['amount'];
            } else {
                $firstVisitFee = collect($booking->repeat ?? [])->sortBy('service_schedule')->first();
                $visitingChargeAmount = (float) ($firstVisitFee->extra_fee ?? 0);
            }
        @endphp
        <div class="modal fade" id="repeatVisitingChargeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.booking.repeat_visiting_charge', $booking->id) }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">{{ translate('Visiting_charges') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted">{{ translate('Visiting_charge_help') }}</p>
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="mode" id="visiting-charge-each" value="each" @checked($visitingChargeMode === 'each')>
                                    <label class="form-check-label" for="visiting-charge-each">{{ translate('Visiting_charge_each_visit') }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="mode" id="visiting-charge-once" value="once" @checked($visitingChargeMode === 'once')>
                                    <label class="form-check-label" for="visiting-charge-once">{{ translate('Visiting_charge_once') }}</label>
                                </div>
                            </div>
                            <div class="mb-0">
                                <label class="form-label" for="visiting-charge-amount">{{ translate('Amount') }}</label>
                                <input type="number" class="form-control" name="amount" id="visiting-charge-amount" min="0" step="0.01" value="{{ number_format($visitingChargeAmount, 2, '.', '') }}" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                            <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan

    @include('bookingmodule::admin.booking.partials._booking-status-reason-modal')

    @include('bookingmodule::admin.booking.partials.details._repeat-details-service-location-modal')

    @include('bookingmodule::admin.booking.partials.details._update-customer-address-modal')


    <div class="modal fade" id="providerModal" tabindex="-1" aria-labelledby="providerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content modal-content-data" id="modal-data-info">
                <div class="p-5 text-center text-muted" data-provider-modal-placeholder="1">
                    <div class="spinner-border spinner-border-sm text-secondary" role="status" aria-hidden="true"></div>
                    <div class="mt-2 fs-12">{{ translate('Loading') }}...</div>
                </div>
            </div>
        </div>
    </div>

    @include('providermanagement::admin.partials.provider-performance-feedback-modal')
    @include('providermanagement::admin.partials.customer-performance-feedback-modal')
    @if(!is_null($booking->nextService))
    <div class="modal fade" id="serviceUpdateModal--{{ $booking['id'] }}" tabindex="-1"
        aria-labelledby="serviceUpdateModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header px-4 pt-4 border-0 pb-1">
                    <h3 class="text-capitalize">{{ translate('update_booking') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4">
                    <p class="text-muted">{{ translate('Repeat_series_edit_services_help') }}</p>
                    <div class="d-flex align-items-end justify-content-between gap-3 flex-wrap mb-4">
                        <div>
                            <h5 class="mb-2">
                                {{ translate('Booking') }} # {{ $booking['readable_id'] }}
                            </h5>
                            <h3 class="c1 fw-bold mb-2">{{ translate('Sub-Booking') }} # {{ $booking->nextService['readable_id']}}
                            </h3>
                        </div>
                        <h5 class="d-flex gap-1 flex-wrap align-items-center justify-content-end fw-normal mb-2">
                            <div>{{ translate('Schedule_Date') }} :</div>
                            <div id="service_schedule__span">
                                <div class="fw-semibold">{{ date('d-M-Y h:ia', strtotime($booking->created_at)) }}</div>
                            </div>
                        </h5>
                    </div>

                    <div class="bg-F8F8F8 p-3 mb-3">
                        <h4 class="mb-3"> {{ translate('Service') }} : {{ translate('AC_Repairing') }}
                        </h4>
                        <div class="d-flex flex-wrap gap-3">
                            <h4> {{ translate('Category') }} : {{ $booking->category->name }}</h4>
                            <h4> {{ translate('SubCategory') }} : {{ $booking->subCategory->name }}</h4>
                        </div>
                    </div>

{{--                    <div class="mb-30">--}}
{{--                        <span class="c1 fw-semibold"> # {{ translate('Note') }}:</span>--}}
{{--                        <span class="title-color">--}}
{{--                            {{ translate('Please provide extra layer in the packaging') }}</span>--}}
{{--                    </div>--}}

                    <form action="{{ route('admin.booking.service.update_repeat_booking_service') }}" method="POST"
                        id="booking-edit-table" class="mb-30">
                        <div class="table-responsive">
                            <table class="table text-nowrap align-middle mb-0" id="service-edit-table">
                                @csrf
                                @method('put')
                                <thead>
                                    <tr>
                                        <th class="ps-lg-3 fw-bold">{{ translate('Service') }}</th>
                                        <th class="fw-bold text--end">{{ translate('Price') }}</th>
                                        <th class="fw-bold text-center">{{ translate('Qty') }}</th>
                                        <th class="fw-bold text--end">{{ translate('Discount') }}</th>
                                        <th class="fw-bold text--end">{{ translate('Total') }}</th>
                                    </tr>
                                </thead>

                                <tbody id="service-edit-tbody">
                                    @php
                                        $sub_total = 0;
                                    @endphp
                                    @foreach ($booking?->nextService['detail'] as $key => $detail)
                                        <tr id="service-row--{{ $detail['variant_key'] }}">
                                            <td class="text-wrap ps-lg-3">
                                                @if (isset($detail['service']))
                                                    <div class="d-flex flex-column">
                                                        <a href="{{ route('admin.service.detail', [$detail['service']['id']]) }}"
                                                            class="fw-bold">{{ Str::limit($detail['service']['name'], 30) }}</a>
                                                        <div>{{ Str::limit($detail ? $detail['variant_key'] : '', 50) }}
                                                        </div>
                                                    </div>
                                                @else
                                                    <span
                                                        class="badge badge-pill badge-danger">{{ translate('Service_unavailable') }}</span>
                                                @endif
                                            </td>
                                            <td class="text--end" id="service-cost-{{ $detail['variant_key'] }}" style="min-width: 8rem;">
                                                <input type="number" min="0.01" step="0.01" name="service_cost[]"
                                                    class="form-control text-end"
                                                    value="{{ $detail['service_cost'] }}" required>
                                            </td>
                                            <td>
                                                <input type="number" min="1" name="qty[]"
                                                    class="form-control qty-width dark-color-bo m-auto"
                                                    id="qty-{{ $detail['variant_key'] }}"
                                                    value="{{ $detail['quantity'] }}"
                                                    oninput="this.value = this.value.replace(/[^0-9]/g, '');">
                                            </td>
                                            <td class="text--end" id="discount-amount-{{ $detail['variant_key'] }}">
                                                {{ currency_symbol() . ' ' . $detail['discount_amount'] }}</td>
                                            <td class="text--end" id="total-cost-{{ $detail['variant_key'] }}">
                                                {{ currency_symbol() . ' ' . $detail['total_cost'] }}
                                            </td>
                                            <input type="hidden" name="service_ids[]"
                                                value="{{ $detail['service']['id'] }}">
                                            <input type="hidden" name="variant_keys[]"
                                                value="{{ $detail['variant_key'] }}">
                                        </tr>
                                        @php
                                            $sub_total += $detail['service_cost'] * $detail['quantity'];
                                        @endphp
                                    @endforeach
                                    <input type="hidden" name="zone_id" value="{{ $booking->zone_id }}">
                                    <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                                    <input type="hidden" name="booking_repeat_id" value="{{ $booking?->nextService['id'] }}">
                                </tbody>
                            </table>
                        </div>

                        <div class="bg-F8F8F8 p-3 mb-30">
                            <div class="form-check d-flex align-items-center gap-1">
                                <input class="form-check-input check-28" type="checkbox" name="next_all_booking_change" value="1">
                                <label class="form-check-label lh-lg" for="">
                                    {{ translate('Check the box') }}
                                    <br>
                                    {{ translate(' If want to Update it for all upcoming bookings') }}

                                </label>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer d-flex justify-content-end gap-3 border-0 pt-0 pb-4">
                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal"
                        aria-label="Close">{{ translate('Cancel') }}</button>
                    <button type="submit" class="btn btn--primary"
                        form="booking-edit-table">{{ translate('update_cart') }}</button>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- Modal -->
    @if($booking['repeatHistory'])
    <div class="modal fade" id="tableModal" tabindex="-1" aria-labelledby="tableModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h3 class="modal-title" id="tableModalLabel">{{ translate('edit_history_log') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body flex-grow-1 overflow-y-auto scrollbar-thin py-0">
                    <div class="table-responsive border rounded">
                        <table class="table align-middle fs-12">
                            <thead>
                                <tr>
                                    <th scope="col" class="text-end">{{ translate('SL') }}</th>
                                    <th scope="col">{{translate('booking_ID')}}</th>
                                    <th scope="col">{{ translate('date_&_Time') }}</th>
                                    <th scope="col" class="text-center">{{ translate('total_Quantity') }}</th>
                                    <th scope="col" class="text-center">{{ translate('remark') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($booking['repeatHistory'] as $repeat)
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="table-collapse-btn bg-soft-dark border-0 img-circle" style="--size: 40px"
                                            data-bs-toggle="collapse" data-bs-target="#collapseExample-{{$repeat['id']}}" aria-expanded="false" aria-controls="collapseExample">
                                                <span class="material-symbols-outlined user-select-none">keyboard_arrow_down</span>
                                            </button>
                                            {{$loop->iteration}}
                                        </div>
                                    </td>
                                    <td>#{{$repeat['readable_id']}}</td>
                                    <td>
                                        <div>{{ date('d-M-Y h:ia', strtotime($booking['created_at'])) }}</div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-1 justify-content-center">
                                            {{$repeat['old_quantity']}} <span class="material-symbols-outlined fs-12">arrow_forward</span> {{$repeat['new_quantity']}}
                                        </div>
                                    </td>
                                    @if($repeat['is_multiple'])
                                        <td class="text-center">{{translate('Edited multiple booking')}}</td>
                                    @else
                                        <td class="text-center">{{translate('Edited only this single booking')}}</td>
                                    @endif
                                </tr>
                                <tr class="bg--secondary collapse" id="collapseExample-{{$repeat['id']}}">
                                    <td colspan="5">
                                        <div class="p-2 rounded bg-white d-flex flex-column gap-1">
                                            @if($repeat['log_details'])
                                                @foreach($repeat['log_details'] as $serviceLog)
                                                <div class="bg--secondary p-3 rounded d-flex align-items-center gap-2 justify-content-between">
                                                    <div>{{ $serviceLog->service_name }}</div>
                                                    <div>{{$serviceLog->quantity}} x {{ $serviceLog->service_cost }}</div>
                                                    <div>{{ with_currency_symbol($serviceLog->quantity*$serviceLog->service_cost) }}</div>
                                                </div>
                                                @endforeach
                                                <div class="d-flex gap-4 justify-content-end mt-1 px-2">
                                                    <div>{{translate('Sub Total')}}:</div>
                                                    <div class="fw-bold">{{ with_currency_symbol($serviceLog->quantity*$serviceLog->service_cost) }}</div>
                                                </div>
                                                <div class="d-flex gap-4 justify-content-end px-2">
                                                    <div>{{('Service Discount')}}:</div>
                                                    <div class="fw-bold">{{ with_currency_symbol($serviceLog->discount_amount) }}</div>
                                                </div>
                                                @if (($repeat['total_tax_amount'] ?? 0) > 0)
                                                <div class="d-flex gap-4 justify-content-end px-2">
                                                    <div>{{ translate('Service') }} {{ company_default_tax_label() }}:</div>
                                                    <div class="fw-bold">{{ with_currency_symbol($repeat['total_tax_amount']) }}</div>
                                                </div>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn--primary" data-bs-dismiss="modal" aria-label="Close">{{ translate('okay') }}</button>
                </div>
            </div>
        </div>
    </div>
    @endif

@endsection

@push('script')

    <script src="https://maps.googleapis.com/maps/api/js?key={{business_config('google_map', 'third_party')?->live_values['map_api_key_client']}}&libraries=places&v=3.45.8"></script>

    <script>
        "use strict";

        // Provider performance feedback must be submitted before proceeding with completion/cancellation/provider reassign.
        let pendingReassignProviderId = null;
        let pendingPostFeedbackAction = null; // 'reload' | 'reassign'

        const bookingContextId = @json($booking->id);
        const bookingCurrentProviderId = @json($booking->provider_id);
        @include('bookingmodule::admin.booking.partials._customer-feedback-page-script')

        function openProviderPerformanceFeedbackModal(evaluatedProviderId, actionType = 'completed') {
            $('#providerPerformanceContextBookingId').val(bookingContextId);
            $('#providerPerformanceProviderId').val(evaluatedProviderId);
            $('#providerPerformanceActionType').val(actionType === 'canceled' ? 'cancelled' : actionType);
            $('#providerPerformanceNotes').val('');
            $('#providerPerformanceFeedbackForm input[type="radio"]').prop('checked', false);
            $('#providerPerformanceFeedbackForm input[type="checkbox"]').prop('checked', false);

            // Prevent multiple Bootstrap modal backdrops from blocking clicks
            // (e.g. provider reassign modal still open when opening feedback).
            document.querySelectorAll('.modal.show').forEach((m) => {
                if (m?.id !== 'providerPerformanceFeedbackModal') {
                    bootstrap.Modal.getInstance(m)?.hide();
                }
            });
            $('.modal-backdrop').remove();

            const modalEl = document.getElementById('providerPerformanceFeedbackModal');
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
        }

        function reassignProviderAfterFeedback(providerId) {
            const bookingId = "{{ $booking->id }}";
            const route = '{{ url('admin/provider/reassign-provider') }}' + '/' + bookingId;
            const sortOption = document.querySelector('input[name="sort"]:checked')?.value ?? 'default';
            const searchTerm = $('.search-form-input').val() ?? '';

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            $.ajax({
                url: route,
                type: 'PUT',
                dataType: 'json',
                data: {
                    sort_by: sortOption,
                    booking_id: bookingId,
                    search: searchTerm,
                    provider_id: providerId
                },
                beforeSend: function () {
                    toastr.info('{{ translate('Processing request...') }}');
                },
                success: function (response) {
                    if (response?.view) {
                        $('.modal-content-data').html(response.view);
                    }
                    toastr.success('{{ translate('Successfully reassign provider') }}');
                    setTimeout(function () {
                        location.reload();
                    }, 600);
                },
                error: function () {
                    toastr.error('{{ translate('Failed to load') }}');
                }
            });
        }

        document.addEventListener('pk:provider-feedback-stored', function (e) {
            if (pendingPostFeedbackAction !== 'reassign') {
                pendingReassignProviderId = null;
                pendingPostFeedbackAction = null;
                return;
            }

            const providerId = pendingReassignProviderId;
            pendingReassignProviderId = null;
            pendingPostFeedbackAction = null;

            if (!providerId) {
                return;
            }

            e.preventDefault();
            if (typeof window.updateProvider === 'function') {
                window.updateProvider(providerId);
            } else {
                reassignProviderAfterFeedback(providerId);
            }
        });

        $('.table-collapse-btn').on("click", function() {
            const parentRow = $(this).closest('tr');

            const collapseTargetId = $(this).attr('data-bs-target');
            const collapseTarget = $(collapseTargetId);

            collapseTarget.on('shown.bs.collapse', function() {
                parentRow.addClass('bg--secondary');
            }).on('hidden.bs.collapse', function() {
                parentRow.removeClass('bg--secondary');
            });
        });

        $('.switcher_input').on('click', function() {
            let paymentStatus = $(this).is(':checked') === true ? 1 : 0;
            payment_status_change(paymentStatus)
        })

        $(document).on('click', '.reassign-provider', function() {
            let newProviderId = $(this).data('provider-reassign');
            if (!newProviderId) {
                toastr.error('{{ translate('Provider not found for feedback.') }}');
                return;
            }

            if (!bookingCurrentProviderId) {
                if (typeof window.updateProvider === 'function') {
                    window.updateProvider(newProviderId);
                } else {
                    reassignProviderAfterFeedback(newProviderId);
                }
                return;
            }

            pendingReassignProviderId = newProviderId;
            pendingPostFeedbackAction = 'reassign';
            openProviderPerformanceFeedbackModal(bookingCurrentProviderId, 'provider_changed');
        })

        $('.offline-payment').on('click', function() {
            let route = '{{ route('admin.booking.offline-payment.verify', ['booking_id' => $booking->id]) }}';
            route_alert_reload(route, '{{ translate('Want to verify the payment') }}', true);
        })

        @if ($booking->booking_status == 'pending')
            $(document).ready(function() {
                selectElementVisibility('serviceman_assign', false);
                selectElementVisibility('payment_status', false);
            });
        @endif

        $("#booking_status").change(function() {
            var $sel = $("#booking_status");
            var booking_status = $sel.val();
            var previous_status = $sel.data('current');
            if (booking_status && booking_status !== '0' && parseInt(booking_status, 10) !== 0) {
                if (typeof bookingAdminStatusNeedsReason === 'function' && bookingAdminStatusNeedsReason(booking_status, previous_status)) {
                    $sel.val(previous_status);
                    if ($sel.next('.select2-container').length) {
                        $sel.next('.select2-container').find('.select2-selection__rendered').text($sel.find('option:selected').text());
                    }
                    if (typeof bookingAdminOpenStatusReasonModal === 'function') {
                        bookingAdminOpenStatusReasonModal(booking_status, previous_status);
                    }
                    return;
                }
                var route = '{{ route('admin.booking.status_update', [$booking->id]) }}' + '?booking_status=' + booking_status;
                update_booking_details(route, '{{ translate('want_to_update_status') }}', 'booking_status', booking_status);
            } else {
                toastr.error('{{ translate('choose_proper_status') }}');
            }
        });

        $("#serviceman_assign").change(function() {
            var serviceman_id = $("#serviceman_assign option:selected").val();
            if (serviceman_id !== 'no_serviceman') {
                var route = '{{ route('admin.booking.serviceman_update', [$booking->id]) }}' + '?serviceman_id=' +
                    serviceman_id;

                update_booking_details(route, '{{ translate('want_to_assign_the_serviceman') }}?',
                    'serviceman_assign', serviceman_id);
            } else {
                toastr.error('{{ translate('choose_proper_serviceman') }}');
            }
        });

        function payment_status_change(payment_status) {
            var route = '{{ route('admin.booking.payment_update', [$booking->id]) }}' + '?payment_status=' +
                payment_status;
            update_booking_details(route, '{{ translate('want_to_update_status') }}', 'payment_status', payment_status);
        }

        function service_schedule_update() {
            var service_schedule = $("#service_schedule").val();
            var route = '{{ route('admin.booking.schedule_update', [$booking->id]) }}' + '?service_schedule=' +
                service_schedule;

            update_booking_details(route, '{{ translate('want_to_update_the_booking_schedule') }}', 'service_schedule',
                service_schedule);
        }

        function update_booking_details(route, message, componentId, updatedValue, title = "{{ translate('are_you_sure') }}?") {
            Swal.fire({
                title: title,
                text: message,
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'var(--bs-secondary)',
                confirmButtonColor: 'var(--bs-primary)',
                cancelButtonText: '{{ translate('Cancel') }}',
                confirmButtonText: '{{ translate('Yes') }}',
                reverseButtons: true
            }).then((result) => {
                if (result.value) {
                    var revertStatus = componentId === 'booking_status' ? $('#booking_status').data('current') : undefined;
                    var ajaxOpts = {
                        dataType: 'json',
                        beforeSend: function() {
                            toastr.info('{{ translate('Processing request...') }}');
                        },
                        success: function(data) {
                            if (componentId === 'booking_status') {
                                $('#booking_status').data('current', updatedValue);
                            }
                            update_component(componentId, updatedValue);
                            toastr.success(data.message, {
                                CloseButton: true,
                                ProgressBar: true
                            });

                            var finish = function () {
                                if (componentId === 'booking_status' && (updatedValue === 'completed' || updatedValue === 'canceled' || updatedValue === 'cancelled')) {
                                    if (bookingCurrentProviderId) {
                                        pendingPostFeedbackAction = 'reload';
                                        window.bookingNeedCustomerAdminFb = !!window.bookingCustomerId;
                                        openProviderPerformanceFeedbackModal(bookingCurrentProviderId, updatedValue);
                                        return;
                                    }
                                    if (window.bookingCustomerId && typeof window.openCustomerPerformanceFeedbackModal === 'function') {
                                        window.openCustomerPerformanceFeedbackModal(window.bookingCustomerId, updatedValue);
                                        return;
                                    }
                                }

                                if (componentId === 'booking_status' || componentId === 'payment_status' ||
                                    componentId === 'service_schedule' || componentId ===
                                    'serviceman_assign') {
                                    location.reload();
                                }
                            };

                            if (typeof window.waAdminAfterAjaxWithOptionalWhatsAppPrompt === 'function') {
                                window.waAdminAfterAjaxWithOptionalWhatsAppPrompt(data, finish);
                            } else {
                                finish();
                            }
                        },
                        error: function(xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : '{{ translate('Something went wrong. Please try again.') }}';
                            if (componentId === 'booking_status' && revertStatus !== undefined) {
                                $('#booking_status').val(revertStatus);
                                $('#booking_status').data('current', revertStatus);
                                if ($('#booking_status').next('.select2-container').length) {
                                    $('#booking_status').next('.select2-container').find('.select2-selection__rendered').text($('#booking_status option:selected').text());
                                }
                            }
                            toastr.error(msg, { CloseButton: true, ProgressBar: true });
                        },
                        complete: function() {},
                    };
                    if (componentId === 'booking_status') {
                        ajaxOpts.url = '{{ route('admin.booking.status_update', [$booking->id]) }}';
                        ajaxOpts.method = 'POST';
                        ajaxOpts.data = {
                            _token: $('meta[name="csrf-token"]').attr('content'),
                            booking_status: updatedValue
                        };
                        ajaxOpts.headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
                        $.ajax(ajaxOpts);
                    } else {
                        ajaxOpts.url = route;
                        ajaxOpts.method = 'GET';
                        ajaxOpts.data = {};
                        $.ajax(ajaxOpts);
                    }
                }
            })
        }

        function update_component(componentId, updatedValue) {

            if (componentId === 'booking_status') {
                $("#booking_status__span").html(updatedValue);

                selectElementVisibility('serviceman_assign', true);
                selectElementVisibility('payment_status', true);

            } else if (componentId === 'payment_status') {
                $("#payment_status__span").html(updatedValue);
                if (updatedValue === 'paid') {
                    $("#payment_status__span").addClass('text-success').removeClass('text-danger');
                } else if (updatedValue === 'unpaid') {
                    $("#payment_status__span").addClass('text-danger').removeClass('text-success');
                }

            }
        }

        function selectElementVisibility(componentId, visibility) {
            if (visibility === true) {
                $('#' + componentId).next(".select2-container").show();
            } else if (visibility === false) {
                $('#' + componentId).next(".select2-container").hide();
            } else {}
        }
    </script>

    <script>
        $(document).ready(function() {
            $('#category_selector__select').select2({
                dropdownParent: "#serviceUpdateModal--{{ $booking['id'] }}"
            });
            $('#sub_category_selector__select').select2({
                dropdownParent: "#serviceUpdateModal--{{ $booking['id'] }}"
            });
            $('#service_selector__select').select2({
                dropdownParent: "#serviceUpdateModal--{{ $booking['id'] }}"
            });
            $('#service_variation_selector__select').select2({
                dropdownParent: "#serviceUpdateModal--{{ $booking['id'] }}"
            });
        });

        $("#service_selector__select").on('change', function() {
            $("#service_variation_selector__select").html(
                '<option value="" selected disabled>{{ translate('Select Service Variant') }}</option>');

            const serviceId = this.value;
            const route = '{{ route('admin.booking.service.ajax-get-variant') }}' + '?service_id=' + serviceId +
                '&zone_id=' + "{{ $booking->zone_id }}";

            $.get({
                url: route,
                dataType: 'json',
                data: {},
                beforeSend: function() {
                    $('.preloader').show();
                },
                success: function(response) {
                    var selectString =
                        '<option value="" selected disabled>{{ translate('Select Service Variant') }}</option>';
                    response.content.forEach((item) => {
                        selectString +=
                            `<option value="${item.variant_key}">${item.variant}</option>`;
                    });
                    $("#service_variation_selector__select").html(selectString)
                },
                complete: function() {
                    $('.preloader').hide();
                },
                error: function() {
                    toastr.error('{{ translate('Failed to load') }}')
                }
            });
        })

        $("#serviceUpdateModal--{{ $booking['id'] }}").on('hidden.bs.modal', function() {
            $('#service_selector__select').prop('selectedIndex', 0);
            $("#service_variation_selector__select").html(
                '<option value="" selected disabled>{{ translate('Select Service Variant') }}</option>');
            $("#service_quantity").val('');
        });

        $("#add-service").on('click', function() {
            const service_id = $("[name='service_id']").val();
            const variant_key = $("[name='variant_key']").val();
            const quantity = parseInt($("[name='service_quantity']").val());
            const zone_id = '{{ $booking->zone_id }}';


            if (service_id === '' || service_id === null) {
                toastr.error('{{ translate('Select a service') }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
                return;
            } else if (variant_key === '' || variant_key === null) {
                toastr.error('{{ translate('Select a variation') }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
                return;
            } else if (quantity < 1) {
                toastr.error('{{ translate('Quantity must not be empty') }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
                return;
            }

            let variant_key_array = [];
            $('input[name="variant_keys[]"]').each(function() {
                variant_key_array.push($(this).val());
            });

            if (variant_key_array.includes(variant_key)) {
                const decimal_point = parseInt(
                    '{{ business_config('currency_decimal_point', 'business_information')->live_values ?? 2 }}'
                );

                const old_qty = parseInt($(`#qty-${variant_key}`).val());
                const updated_qty = old_qty + quantity;

                const old_total_cost = parseFloat($(`#total-cost-${variant_key}`).text());
                const updated_total_cost = ((old_total_cost * updated_qty) / old_qty).toFixed(decimal_point);

                const old_discount_amount = parseFloat($(`#discount-amount-${variant_key}`).text());
                const updated_discount_amount = ((old_discount_amount * updated_qty) / old_qty).toFixed(
                    decimal_point);


                $(`#qty-${variant_key}`).val(updated_qty);
                $(`#total-cost-${variant_key}`).text(updated_total_cost);
                $(`#discount-amount-${variant_key}`).text(updated_discount_amount);

                toastr.success('{{ translate('Added successfully') }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
                return;
            }

            let query_string = 'service_id=' + service_id + '&variant_key=' + variant_key + '&quantity=' +
                quantity + '&zone_id=' + zone_id;
            $.ajax({
                type: 'GET',
                url: "{{ route('admin.booking.service.ajax-get-service-info') }}" + '?' + query_string,
                data: {},
                processData: false,
                contentType: false,
                beforeSend: function() {
                    $('.preloader').show();
                },
                success: function(response) {
                    $("#service-edit-tbody").append(response.view);
                    toastr.success('{{ translate('Added successfully') }}', {
                        CloseButton: true,
                        ProgressBar: true
                    });
                },
                complete: function() {
                    $('.preloader').hide();
                },
            });
        })

        $(".remove-service-row").on('click', function() {
            let row = $(this).data('row');
            removeServiceRow(row)
        })

        function removeServiceRow(row) {
            const row_count = $('#service-edit-tbody tr').length;
            if (row_count <= 1) {
                toastr.error('{{ translate('Can not remove the only service') }}');
                return;
            }

            Swal.fire({
                title: "{{ translate('are_you_sure') }}?",
                text: '{{ translate('want to remove the service from the booking') }}',
                type: 'warning',
                showCloseButton: true,
                showCancelButton: true,
                cancelButtonColor: 'var(--bs-secondary)',
                confirmButtonColor: 'var(--bs-primary)',
                cancelButtonText: 'Cancel',
                confirmButtonText: 'Yes',
                reverseButtons: true
            }).then((result) => {
                if (result.value) {
                    $(`#${row}`).remove();
                }
            })
        }
    </script>


    <script>
        function readURL(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();

                reader.onload = function(e) {
                    $('#viewer').attr('src', e.target.result);
                }

                reader.readAsDataURL(input.files[0]);
            }
        }

        $("#customFileEg1").change(function() {
            readURL(this);
        });

        $(document).ready(function () {
            function initAutocomplete() {
                var myLatLng = {

                    lat: {{ $customerAddress->lat ?? 23.811842872190343 }},
                    lng: {{ $customerAddress->lon ?? 90.356331 }}
                };
                const map = new google.maps.Map(document.getElementById("location_map_canvas"), {
                    center: {
                        lat: {{ $customerAddress->lat ?? 23.811842872190343 }},
                        lng: {{ $customerAddress->lon ?? 90.356331 }}
                    },
                    zoom: 13,
                    mapTypeId: "roadmap",
                });

                var marker = new google.maps.Marker({
                    position: myLatLng,
                    map: map,
                });

                marker.setMap(map);
                var geocoder = geocoder = new google.maps.Geocoder();
                google.maps.event.addListener(map, 'click', function (mapsMouseEvent) {
                    var coordinates = JSON.stringify(mapsMouseEvent.latLng.toJSON(), null, 2);
                    var coordinates = JSON.parse(coordinates);
                    var latlng = new google.maps.LatLng(coordinates['lat'], coordinates['lng']);
                    marker.setPosition(latlng);
                    map.panTo(latlng);

                    document.getElementById('latitude').value = coordinates['lat'];
                    document.getElementById('longitude').value = coordinates['lng'];


                    geocoder.geocode({
                        'latLng': latlng
                    }, function (results, status) {
                        if (status == google.maps.GeocoderStatus.OK) {
                            if (results[1]) {
                                document.getElementById('address').innerHtml = results[1].formatted_address;
                            }
                        }
                    });
                });

                const input = document.getElementById("pac-input");
                const searchBox = new google.maps.places.SearchBox(input);
                map.controls[google.maps.ControlPosition.TOP_CENTER].push(input);
                map.addListener("bounds_changed", () => {
                    searchBox.setBounds(map.getBounds());
                });
                let markers = [];
                searchBox.addListener("places_changed", () => {
                    const places = searchBox.getPlaces();

                    if (places.length == 0) {
                        return;
                    }
                    markers.forEach((marker) => {
                        marker.setMap(null);
                    });
                    markers = [];
                    const bounds = new google.maps.LatLngBounds();
                    places.forEach((place) => {
                        if (!place.geometry || !place.geometry.location) {
                            console.log("Returned place contains no geometry");
                            return;
                        }
                        var mrkr = new google.maps.Marker({
                            map,
                            title: place.name,
                            position: place.geometry.location,
                        });
                        google.maps.event.addListener(mrkr, "click", function (event) {
                            document.getElementById('latitude').value = this.position.lat();
                            document.getElementById('longitude').value = this.position.lng();
                        });

                        markers.push(mrkr);

                        if (place.geometry.viewport) {
                            bounds.union(place.geometry.viewport);
                        } else {
                            bounds.extend(place.geometry.location);
                        }
                    });
                    map.fitBounds(bounds);
                });
            };
            initAutocomplete();
        });

        $('.__right-eye').on('click', function() {
            if ($(this).hasClass('active')) {
                $(this).removeClass('active')
                $(this).find('i').removeClass('tio-invisible')
                $(this).find('i').addClass('tio-hidden-outlined')
                $(this).siblings('input').attr('type', 'password')
            } else {
                $(this).addClass('active')
                $(this).siblings('input').attr('type', 'text')


                $(this).find('i').addClass('tio-invisible')
                $(this).find('i').removeClass('tio-hidden-outlined')
            }
        })
    </script>

    @include('bookingmodule::admin.booking.partials.details._provider-modal-lazy-load')

    <script>
        function updateProvider(providerId) {
            const bookingId = "{{ $booking->id }}";
            const route = '{{ url('admin/provider/reassign-provider') }}' + '/' + bookingId;
            const sortOption = document.querySelector('#providerModal input[name="sort"]:checked')?.value ?? 'default';
            const searchTerm = $('.search-form-input').val() ?? '';

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            $.ajax({
                url: route,
                type: 'PUT',
                dataType: 'json',
                data: {
                    sort_by: sortOption,
                    booking_id: bookingId,
                    search: searchTerm,
                    provider_id: providerId
                },
                beforeSend: function() {
                    toastr.info('{{ translate('Processing request...') }}');
                },
                success: function(response) {
                    $('.modal-content-data').html(response.view);
                    toastr.success('{{ translate('Successfully reassign provider') }}');
                    setTimeout(function() {
                        location.reload()
                    }, 600);
                },
                error: function() {
                    toastr.error('{{ translate('Failed to load') }}');
                }
            });
        }

        $('.customer-chat').on('click', function() {
            $(this).find('form').submit();
        });

        $('.provider-chat').on('click', function() {
            $(this).find('form').submit();
        });


        $(document).ready(function() {
            // Hide all cancellation notes initially
            $('.cancellation-note').hide();

            // When a radio button changes in the modal
            $('.booking-verification-status').change(function() {
                const $modal = $(this).closest('.modal');
                const $cancellationNote = $modal.find('.cancellation-note textarea');

                if ($(this).hasClass('deny-request') && $(this).is(':checked')) {
                    $modal.find('.cancellation-note').show();
                    $cancellationNote.prop('required', true);
                } else if ($(this).hasClass('approve-request') && $(this).is(':checked')) {
                    $modal.find('.cancellation-note').hide();
                    $cancellationNote.prop('required', false);
                }
            });
        });

        // for update service location from update customer address modal
        $(document).ready(function() {
            function addressMap() {
                let myLatLng = {
                    lat: {{ $booking->service_address?->lat ?? 23.811842872190343 }},
                    lng: {{ $booking->service_address?->lon ?? 90.356331 }}
                };
                const map = new google.maps.Map(document.getElementById("address_location_map_canvas"), {
                    center: myLatLng,
                    zoom: 13,
                    mapTypeId: "roadmap",
                });

                let marker = new google.maps.Marker({
                    position: myLatLng,
                    map: map,
                });

                marker.setMap(map);
                var geocoder = geocoder = new google.maps.Geocoder();
                google.maps.event.addListener(map, 'click', function(mapsMouseEvent) {
                    var coordinates = JSON.stringify(mapsMouseEvent.latLng.toJSON(), null, 2);
                    var coordinates = JSON.parse(coordinates);
                    var latlng = new google.maps.LatLng(coordinates['lat'], coordinates['lng']);
                    marker.setPosition(latlng);
                    map.panTo(latlng);

                    document.getElementById('address_latitude').value = coordinates['lat'];
                    document.getElementById('address_longitude').value = coordinates['lng'];


                    geocoder.geocode({
                        'latLng': latlng
                    }, function(results, status) {
                        if (status == google.maps.GeocoderStatus.OK) {
                            if (results[1]) {
                                document.getElementById('address_address').value = results[1].formatted_address;
                            }
                        }
                    });
                });

                const input = document.getElementById("address_pac-input");
                const searchBox = new google.maps.places.SearchBox(input);
                map.controls[google.maps.ControlPosition.TOP_CENTER].push(input);

                map.addListener("bounds_changed", () => {
                    searchBox.setBounds(map.getBounds());
                });
                let markers = [];

                searchBox.addListener("places_changed", () => {
                    const places = searchBox.getPlaces();

                    if (places.length == 0) {
                        return;
                    }

                    markers.forEach((marker) => {
                        marker.setMap(null);
                    });
                    markers = [];

                    const bounds = new google.maps.LatLngBounds();
                    places.forEach((place) => {
                        if (!place.geometry || !place.geometry.location) {
                            console.log("Returned place contains no geometry");
                            return;
                        }
                        var mrkr = new google.maps.Marker({
                            map,
                            title: place.name,
                            position: place.geometry.location,
                        });
                        google.maps.event.addListener(mrkr, "click", function(event) {
                            document.getElementById('address_latitude').value = this.position.lat();
                            document.getElementById('address_longitude').value = this.position.lng();
                        });

                        markers.push(mrkr);

                        if (place.geometry.viewport) {
                            bounds.union(place.geometry.viewport);
                        } else {
                            bounds.extend(place.geometry.location);
                        }
                    });
                    map.fitBounds(bounds);
                });
            };
            addressMap();
        });

        $(document).ready(function() {
            // Get booking ID dynamically
            var bookingId = "{{ $booking['id'] }}";

            function toggleServiceLocation() {
                if ($('#customer_location').is(':checked')) {
                    $('.customer-details').show();
                    $('.provider-details').hide();
                } else {
                    $('.customer-details').hide();
                    $('.provider-details').show();
                }
            }

            // Run toggle function on radio button change
            $('input[name="service_location"]').on('change', function() {
                toggleServiceLocation();
            });

            // Run toggle function when the modal is opened
            $('#serviceLocationModal--' + bookingId).on('shown.bs.modal', function () {
                toggleServiceLocation();
            });

            // When the address modal opens, hide the first modal
            $('#customerAddressModal--' + bookingId).on('show.bs.modal', function () {
                $('#serviceLocationModal--' + bookingId).modal('hide'); // Hide the first modal
            });

            // When the address modal closes, reopen the service location modal and update the address
            $('#customerAddressModal--' + bookingId).on('hidden.bs.modal', function () {
                $('#serviceLocationModal--' + bookingId).modal('show'); // Show the first modal again
            });
        });

        $(document).ready(function () {
            $("#customerAddressModalSubmit").on("submit", function (e) {
                e.preventDefault(); // Prevent form submission

                var bookingId = "{{ $booking['id'] }}";

                let customerAddressModal = $("#customerAddressModal--" + bookingId);
                let serviceLocationModal = $("#serviceLocationModal--" + bookingId);

                // Copy updated data from customerAddressModal inputs
                let contactPersonName = customerAddressModal.find("input[name='contact_person_name']").val();
                let contactPersonNumber = customerAddressModal.find("input[name='contact_person_number']").val();
                let addressLabel = customerAddressModal.find("select[name='address_label']").val();
                let address = customerAddressModal.find("input[name='address']").val();
                let latitude = customerAddressModal.find("input[name='latitude']").val();
                let longitude = customerAddressModal.find("input[name='longitude']").val();
                let city = customerAddressModal.find("input[name='city']").val();
                let street = customerAddressModal.find("input[name='street']").val();
                let zipCode = customerAddressModal.find("input[name='zip_code']").val();
                let country = customerAddressModal.find("input[name='country']").val();

                // Update the corresponding hidden inputs in serviceLocationModal
                serviceLocationModal.find("input[name='contact_person_name']").val(contactPersonName);
                serviceLocationModal.find("input[name='contact_person_number']").val(contactPersonNumber);
                serviceLocationModal.find("input[name='address_label']").val(addressLabel);
                serviceLocationModal.find("input[name='address']").val(address);
                serviceLocationModal.find("input[name='latitude']").val(latitude);
                serviceLocationModal.find("input[name='longitude']").val(longitude);
                serviceLocationModal.find("input[name='city']").val(city);
                serviceLocationModal.find("input[name='street']").val(street);
                serviceLocationModal.find("input[name='zip_code']").val(zipCode);
                serviceLocationModal.find("input[name='country']").val(country);

                $('.updated_customer_name').text(contactPersonName); // Update the customer name
                $('#updated_customer_phone').text(contactPersonNumber); // Update the customer
                $('#customer_service_location').removeClass('text-danger'); // Update the customer service location
                $('#customer_service_location').text(address); // Update the customer service location
                $('.customer-address-update-btn').removeAttr('disabled'); // Update the customer service location update button

                // Close the customerAddressModal
                customerAddressModal.modal("hide");

                // Open the serviceLocationModal to show updated data
                serviceLocationModal.modal("show");
            });
        });

        $(".customer-address-reset-btn").on("click", function (e) {
            e.preventDefault(); // prevent default behavior

            // Reset the form (visible inputs)
            $("#customerAddressModalSubmit")[0].reset();

            // Restore hidden inputs to original values from server
            $("input[name='contact_person_name']").val("{{ $booking->service_address->contact_person_name ?? '' }}");
            $("input[name='contact_person_number']").val("{{ $booking->service_address->contact_person_number ?? '' }}");
            $("input[name='address_label']").val("{{ $booking->service_address->label ?? '' }}");
            $("input[name='address']").val("{{ $booking->service_address->address ?? '' }}");
            $("input[name='latitude']").val("{{ $booking->service_address->latitude ?? '' }}");
            $("input[name='longitude']").val("{{ $booking->service_address->longitude ?? '' }}");
            $("input[name='city']").val("{{ $booking->service_address->city ?? '' }}");
            $("input[name='street']").val("{{ $booking->service_address->street ?? '' }}");
            $("input[name='zip_code']").val("{{ $booking->service_address->zip_code ?? '' }}");
            $("input[name='country']").val("{{ $booking->service_address->country ?? '' }}");

            // Update the UI
            let name = "{{ $customer_name }}";
            let phone = "{{ $customer_phone }}";
            let customerAddress = "{{ $booking?->service_address?->address }}";

            $('.updated_customer_name').text(name); // Update the customer name
            $('#updated_customer_phone').text(phone); // Update the customer phone

            if (customerAddress) {
                $('#customer_service_location').text(customerAddress);
                $('#customer_service_location').removeClass('text-danger');
                $('.customer-address-update-btn').removeAttr('disabled');
            } else {
                $('#customer_service_location').text("No address found");
                $('#customer_service_location').addClass('text-danger');
                $('.customer-address-update-btn').attr('disabled', true);
            }
        });
    </script>
    <script>
        $(document).ready(function() {
            $('#booking_status').select2({
                width: '100%',
                minimumResultsForSearch: 0
            });

            function repeatShowVisitTab(visitId) {
                var visitModalEl = document.getElementById('repeat-visit-modal-' + visitId);
                if (!visitModalEl) {
                    return;
                }
                var tabPane = visitModalEl.closest('.tab-pane');
                if (!tabPane || !tabPane.id || !window.bootstrap || !bootstrap.Tab) {
                    return;
                }
                var tabTrigger = document.querySelector('[data-bs-target="#' + tabPane.id + '"]');
                if (tabTrigger) {
                    bootstrap.Tab.getOrCreateInstance(tabTrigger).show();
                }
            }

            function repeatOpenVisitModal(visitId) {
                if (!visitId) {
                    return;
                }
                repeatShowVisitTab(visitId);
                var visitModalEl = document.getElementById('repeat-visit-modal-' + visitId);
                if (!visitModalEl || !window.bootstrap || !bootstrap.Modal) {
                    return;
                }
                bootstrap.Modal.getOrCreateInstance(visitModalEl).show();
            }

            var openVisitId = @json($openVisitId);
            if (openVisitId) {
                repeatOpenVisitModal(openVisitId);
            }

            var paymentModalId = @json($repeatPaymentHistoryModalId);
            if (window.location.hash === '#repeat-payments' && paymentModalId) {
                var paymentModalEl = document.getElementById(paymentModalId);
                if (paymentModalEl && window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(paymentModalEl).show();
                }
            }

        });
    </script>
    @include('bookingmodule::admin.booking.partials._repeat-visit-status-script')
    @if(! empty($showSeriesAddPayment))
        @include('bookingmodule::admin.booking.partials._repeat-series-add-payment-script')
    @endif
@endpush
