@extends('adminmodule::layouts.master')

@section('title',translate('Overview'))

@push('css_or_js')
    <style>
        .overview-widgets-row .col-xl-4 {
            display: flex;
        }
        .overview-widget-card {
            border: 1px solid rgba(0, 0, 0, .06);
            border-radius: .75rem;
            padding: .75rem .85rem;
            background: #fff;
            height: 100%;
            width: 100%;
            position: relative;
            overflow: hidden;
            box-shadow: 0 6px 14px rgba(0, 0, 0, .03);
        }
        .overview-widget-card::before {
            content: "";
            position: absolute;
            inset: 0 0 auto 0;
            height: 3px;
            background: linear-gradient(90deg, #0069d9 0%, #36b37e 100%);
        }
        .overview-widget-card.widget-service::before {
            background: linear-gradient(90deg, #5f27cd 0%, #10ac84 100%);
        }
        .overview-widget-card.widget-revenue::before {
            background: linear-gradient(90deg, #f39c12 0%, #e74c3c 100%);
        }
        .overview-widget-title {
            font-size: .86rem;
            font-weight: 600;
            margin-bottom: .35rem;
            color: #5f6b7a;
        }
        .overview-stat-line {
            display: flex;
            justify-content: space-between;
            gap: .5rem;
            font-size: .8rem;
            margin-bottom: .25rem;
            color: #4f5d6a;
        }
        .overview-stat-line:last-child {
            margin-bottom: 0;
        }
        .overview-stat-line strong {
            color: #1f2d3d;
        }
        .overview-widget-divider {
            margin: .45rem 0;
            border-top: 1px dashed rgba(0,0,0,.08);
        }
        .booking-status-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .45rem;
            margin-top: .35rem;
        }
        .booking-status-chip {
            display: inline-flex;
            align-items: center;
            gap: .2rem;
            padding: .2rem .5rem;
            border-radius: 999px;
            font-size: .75rem;
            font-weight: 600;
            line-height: 1;
            width: 100%;
            justify-content: center;
        }
        .booking-status-chip.pending {
            background: rgba(243, 156, 18, .14);
            color: #c47d0e;
        }
        .booking-status-chip.accepted {
            background: rgba(11, 156, 49, .12);
            color: #0b9c31;
        }
        .booking-status-chip.ongoing {
            background: rgba(11, 121, 230, .12);
            color: #0b79e6;
        }
        .booking-status-chip.completed {
            background: rgba(85, 71, 216, .12);
            color: #5547d8;
        }
        .booking-status-chip.canceled {
            background: rgba(226, 81, 65, .12);
            color: #e25141;
            grid-column: 1 / -1;
        }
        .overview-section-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: .65rem;
            color: #2f3b49;
        }
        .overview-muted-label {
            font-size: .8rem;
            color: #7a7f85;
            text-transform: uppercase;
            letter-spacing: .03em;
            margin-bottom: .2rem;
        }
        .overview-value {
            margin-bottom: .55rem;
            word-break: break-word;
            color: #1f2d3d;
            font-size: .92rem;
        }
        .overview-info-card {
            border: 1px solid rgba(0, 0, 0, .06);
            border-radius: .75rem;
            padding: .85rem;
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            box-shadow: 0 4px 10px rgba(0,0,0,.02);
        }
        .overview-info-heading {
            margin-bottom: .55rem !important;
        }
        .overview-info-list {
            display: flex;
            flex-direction: column;
            gap: .35rem;
        }
        .overview-info-item {
            display: flex;
            align-items: flex-start;
            gap: .45rem;
            font-size: .86rem;
            color: #1f2d3d;
            line-height: 1.35;
        }
        .overview-info-item .material-symbols-outlined {
            font-size: 1rem;
            color: #64748b;
            margin-top: .05rem;
        }
        .overview-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            margin-top: .15rem;
            margin-bottom: .35rem;
        }
        .overview-page-title {
            font-size: 1.2rem;
            font-weight: 700;
            color: #2a3643;
        }
        .overview-info-card .avatar-img {
            width: 56px;
            height: 56px;
            object-fit: cover;
        }
        .overview-address-row + .overview-address-row {
            margin-top: .75rem;
            padding-top: .75rem;
            border-top: 1px dashed rgba(0,0,0,.08);
        }
        .customer-overview-info .customer-other-phones {
            margin-top: 0 !important;
        }
        .customer-overview-info .customer-other-phones > .text-muted.small.mb-1 {
            display: none;
        }
        .customer-overview-info .customer-other-phones .form-control {
            max-width: 180px;
        }
    </style>
@endpush

@section('content')
    @php
        $customerDisplayName = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''));
        $customerDisplayName = $customerDisplayName !== '' ? $customerDisplayName : ($customer->email ?? translate('Customer'));
        $overviewCanAddAddress = auth()->user()->can('customer_add');
        $overviewCanEditAddress = auth()->user()->can('customer_add') || auth()->user()->can('customer_update');
        $bookingStatusCounts = $bookingStatusCounts ?? [];
    @endphp

    <div class="main-content">
        <div class="container-fluid">
            <div class="page-title-wrap mb-3">
                @include('customermodule::admin.detail.partials.page-header', ['customer' => $customer])
            </div>

            @include('customermodule::admin.detail.partials.sub-nav', ['webPage' => $webPage ?? 'overview'])

            <div class="card">
                <div class="card-body p-30">
                    <div class="row g-3 mb-4 overview-widgets-row">
                        <div class="col-xl-4 col-md-6">
                            <div class="overview-widget-card">
                                <h4 class="overview-widget-title mb-0">
                                    {{ translate('Booking_Overview') }} ({{ (int) $customer->bookings_count }})
                                </h4>
                                <div class="booking-status-row">
                                    <span class="booking-status-chip pending">{{ translate('Pending') }} ({{ $bookingStatusCounts['pending'] ?? 0 }})</span>
                                    <span class="booking-status-chip accepted">{{ translate('Accepted') }} ({{ $bookingStatusCounts['accepted'] ?? 0 }})</span>
                                    <span class="booking-status-chip ongoing">{{ translate('Ongoing') }} ({{ $bookingStatusCounts['ongoing'] ?? 0 }})</span>
                                    <span class="booking-status-chip completed">{{ translate('Completed') }} ({{ $bookingStatusCounts['completed'] ?? 0 }})</span>
                                    <span class="booking-status-chip canceled">{{ translate('Canceled') }} ({{ $bookingStatusCounts['canceled'] ?? 0 }})</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-4 col-md-6">
                            <div class="overview-widget-card widget-service">
                                <h4 class="overview-widget-title mb-0">{{ translate('Total_Booking_Amount') }} ({{ with_currency_symbol($totalBookingAmount) }})</h4>
                                <div class="overview-widget-divider"></div>
                                <div class="overview-stat-line">
                                    <span>{{ translate('Total_Booking_Placed') }}</span>
                                    <strong>{{ (int) $customer->bookings_count }}</strong>
                                </div>
                                <div class="overview-stat-line">
                                    <span>{{ translate('Completed') }}</span>
                                    <strong>{{ (int) ($bookingStatusCounts['completed'] ?? 0) }}</strong>
                                </div>
                                <div class="overview-stat-line">
                                    <span>{{ translate('Canceled') }}</span>
                                    <strong>{{ (int) ($bookingStatusCounts['canceled'] ?? 0) }}</strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-4 col-md-12">
                            <div class="overview-widget-card widget-revenue">
                                <h4 class="overview-widget-title mb-0">{{ translate('Wallet') }} ({{ with_currency_symbol($customer['wallet_balance']) }})</h4>
                                <div class="overview-widget-divider"></div>
                                <div class="overview-stat-line">
                                    <span>{{ translate('Wallet Balance') }}</span>
                                    <strong>{{ with_currency_symbol($customer['wallet_balance']) }}</strong>
                                </div>
                                <div class="overview-stat-line">
                                    <span>{{ translate('Loyalty Point') }}</span>
                                    <strong>{{ $customer['loyalty_point'] }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="overview-section-header">
                        <h2 class="overview-page-title mb-0">{{ translate('Information_Details') }}</h2>
                        @can('customer_update')
                            <a href="{{ route('admin.customer.edit', [$customer->id]) }}" class="btn btn--primary btn-sm">
                                <span class="material-icons">border_color</span>
                                {{ translate('Edit') }}
                            </a>
                        @endcan
                    </div>

                    <div class="row g-3 customer-overview-info">
                        <div class="col-12">
                            <h4 class="overview-section-title">{{ translate('Personal_Details') }}</h4>
                        </div>
                        <div class="col-lg-6">
                            <div class="information-details-box overview-info-card h-100">
                                <h5 class="mb-2 overview-info-heading">{{ translate('Basic_Information') }}</h5>
                                <div class="d-flex align-items-start gap-3">
                                    <img class="avatar-img radius-5"
                                         src="{{ $customer->profile_image_full_path }}"
                                         alt="{{ translate('image') }}">
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="overview-info-list">
                                            <div class="overview-info-item">
                                                <span class="material-symbols-outlined">person</span>
                                                <span>{{ $customerDisplayName }}</span>
                                            </div>
                                            <div class="overview-info-item">
                                                <span class="material-symbols-outlined">call</span>
                                                <a href="tel:{{ $customer->phone }}">{{ $customer->phone ?: '-' }}</a>
                                            </div>
                                            <div class="overview-info-item">
                                                <span class="material-symbols-outlined">mail</span>
                                                @if(filled($customer->email))
                                                    <a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a>
                                                @else
                                                    <span>-</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="information-details-box overview-info-card h-100">
                                <h5 class="mb-2 overview-info-heading">{{ translate('Other_phones') ?: 'Other phones' }}</h5>
                                @include('customermodule::admin.detail.partials._other-phones', [
                                    'customer' => $customer,
                                    'customerOtherPhones' => $customerOtherPhones ?? [],
                                ])
                            </div>
                        </div>

                        <div class="col-12">
                            <h4 class="overview-section-title">{{ translate('Address_Information') }}</h4>
                        </div>
                        <div class="col-12">
                            <div class="information-details-box overview-info-card">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <h5 class="mb-0 overview-info-heading">{{ translate('Addresses') }}</h5>
                                    @if($overviewCanAddAddress)
                                        <button type="button" class="btn btn--primary btn-sm" id="customer-overview-open-add-address">
                                            <span class="material-icons fz-18">add</span>
                                            {{ translate('Add_Address') }}
                                        </button>
                                    @endif
                                </div>
                                @if($customer->addresses && $customer->addresses->count() > 0)
                                    @foreach($customer->addresses as $address)
                                        <div class="overview-address-row d-flex justify-content-between gap-2 align-items-start" data-customer-address-row="{{ $address->id }}">
                                            <div class="d-flex gap-2 flex-grow-1 min-w-0">
                                                <span class="material-symbols-outlined text-muted flex-shrink-0">home</span>
                                                <div class="min-w-0">
                                                    <div class="overview-muted-label mb-0" data-role="address-label">{{ $address->address_label ?: translate('Address') }}</div>
                                                    <div class="overview-value mb-0" data-role="address-text">{{ $address->address }}</div>
                                                    @if(filled($address->landmark))
                                                        <div class="text-muted small">{{ $address->landmark }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                            @if($overviewCanEditAddress)
                                                <button type="button" class="btn btn-outline-primary btn-sm flex-shrink-0 customer-overview-edit-address"
                                                        data-address-id="{{ $address->id }}">
                                                    {{ translate('Edit') }}
                                                </button>
                                            @endif
                                        </div>
                                    @endforeach
                                @else
                                    <p class="text-muted mb-0">{{ translate('no_data_found') }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($overviewCanAddAddress || $overviewCanEditAddress)
    <div class="modal fade" id="customerOverviewAddressModal" tabindex="-1" aria-labelledby="customerOverviewAddressModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header px-4">
                    <h5 class="modal-title" id="customerOverviewAddressModalLabel">{{ translate('Add_Customer_Address') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 pt-3">
                    <div id="customer-overview-address-alert" class="alert alert-danger d-none" role="alert"></div>
                    <form id="customer-overview-address-form">
                        @csrf
                        <input type="hidden" id="customer-overview-address-edit-id" value="">
                        <div class="mb-3">
                            <label class="form-label">{{ translate('Address') }}</label>
                            <textarea class="form-control" name="address" rows="2" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ translate('Address_Label') }}</label>
                            <input type="text" class="form-control" name="address_label" placeholder="{{ translate('Home/Office/Others') }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ translate('Landmark') }} ({{ translate('Optional') }})</label>
                            <input type="text" class="form-control" name="landmark">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">{{ translate('lat') }} ({{ translate('Optional') }})</label>
                                <input type="text" class="form-control" name="lat" placeholder="{{ translate('lat') }}">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">{{ translate('long') }} ({{ translate('Optional') }})</label>
                                <input type="text" class="form-control" name="lon" placeholder="{{ translate('long') }}">
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer border-0 pt-0 px-4 pb-4">
                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Close') }}</button>
                    <button type="button" class="btn btn--primary" id="customer-overview-save-address">{{ translate('Save_changes') }}</button>
                </div>
            </div>
        </div>
    </div>
    @endif
@endsection

@push('script')
    @if($overviewCanAddAddress || $overviewCanEditAddress)
    <script>
        "use strict";
        (function ($) {
            const customerId = @json($customer->id);
            const $modal = $('#customerOverviewAddressModal');
            const $form = $('#customer-overview-address-form');
            const $editId = $('#customer-overview-address-edit-id');
            const $title = $('#customerOverviewAddressModalLabel');
            const $alert = $('#customer-overview-address-alert');

            function overviewAddrShowError(msg) {
                if (Array.isArray(msg)) {
                    $alert.html(msg.map(function (m) { return $('<div/>').text(m).html(); }).join('<br>'));
                } else {
                    $alert.text(msg);
                }
                $alert.removeClass('d-none');
            }

            function overviewAddrHideError() {
                $alert.addClass('d-none').empty();
            }

            $modal.on('hidden.bs.modal', function () {
                if ($form[0]) {
                    $form[0].reset();
                }
                $editId.val('');
                $title.text(@json(translate('Add_Customer_Address')));
                overviewAddrHideError();
            });

            $('#customer-overview-open-add-address').on('click', function () {
                $editId.val('');
                $title.text(@json(translate('Add_Customer_Address')));
                if ($form[0]) {
                    $form[0].reset();
                }
                overviewAddrHideError();
                $modal.modal('show');
            });

            $(document).on('click', '.customer-overview-edit-address', function () {
                const addressId = $(this).data('address-id');
                if (!addressId) {
                    return;
                }
                let showUrl = @json(route('admin.customer.address-quick-show', ['id' => '__CID__', 'addressId' => '__AID__']));
                showUrl = showUrl.replace('__CID__', encodeURIComponent(customerId)).replace('__AID__', encodeURIComponent(addressId));
                overviewAddrHideError();
                $.get(showUrl, function (addr) {
                    $editId.val(addr.id);
                    $title.text(@json(translate('Edit_Address')));
                    $form.find('[name="address"]').val(addr.address || '');
                    $form.find('[name="address_label"]').val(addr.address_label || '');
                    $form.find('[name="landmark"]').val(addr.landmark || '');
                    $form.find('[name="lat"]').val(addr.lat || '');
                    $form.find('[name="lon"]').val(addr.lon || '');
                    $modal.modal('show');
                }).fail(function (xhr) {
                    overviewAddrShowError(xhr.status === 404 ? @json(translate('not_found')) : @json(translate('Something_went_wrong')));
                });
            });

            $('#customer-overview-save-address').on('click', function () {
                const editVal = $editId.val();
                let url;
                let data;
                if (editVal) {
                    url = @json(route('admin.customer.address-quick-update', ['id' => '__CID__', 'addressId' => '__AID__']));
                    url = url.replace('__CID__', encodeURIComponent(customerId)).replace('__AID__', encodeURIComponent(editVal));
                    data = $form.serialize() + '&_method=PUT';
                } else {
                    url = @json(route('admin.customer.address-quick-store', ['id' => '__CID__']));
                    url = url.replace('__CID__', encodeURIComponent(customerId));
                    data = $form.serialize();
                }
                overviewAddrHideError();
                $.ajax({
                    url: url,
                    method: 'POST',
                    data: data,
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    success: function () {
                        $modal.modal('hide');
                        window.location.reload();
                    },
                    error: function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                            var msgs = [];
                            Object.values(xhr.responseJSON.errors).forEach(function (errs) {
                                msgs = msgs.concat(errs);
                            });
                            overviewAddrShowError(msgs);
                        } else {
                            overviewAddrShowError(@json(translate('Something_went_wrong')));
                        }
                    }
                });
            });
        })(jQuery);
    </script>
    @endif
@endpush
