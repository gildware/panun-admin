@extends('adminmodule::layouts.new-master')

@section('title', translate('Lead_Management'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-phone-display.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-phone-display.css')) ?: 1 }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/plugins/dataTables/jquery.dataTables.min.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/plugins/dataTables/select.dataTables.min.css') }}"/>
    <style>
        /* Align Leads page outer edges with top sub-navigation chrome */
        @media (min-width: 480px) {
            .lead-index-container {
                padding-inline: 0 !important;
            }
        }

        /* Single-row header: search, tabs, and action buttons share one exact height */
        .lead-index-page .lead-index-header-row {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.75rem;
        }
        @media (max-width: 767.98px) {
            .lead-index-page .lead-index-header-row {
                flex-wrap: wrap;
            }
        }
        .lead-index-page .lead-index-header-search {
            flex: 0 1 255px;
            min-width: 11rem;
        }
        .lead-index-page .lead-index-header-search .form-control {
            height: 2.25rem !important;
            min-height: 2.25rem !important;
            padding: 0 0.75rem !important;
            font-size: 0.8125rem;
            line-height: 1.25;
        }
        .lead-index-page .lead-index-tabs {
            flex: 0 1 auto;
            min-width: 0;
            margin: 0 !important;
            border: 0 !important;
            overflow-x: auto;
            scrollbar-width: none;
        }
        .lead-index-page .lead-index-tabs::-webkit-scrollbar {
            display: none;
        }
        .lead-index-page .lead-index-tabs .nav {
            flex-wrap: nowrap !important;
            align-items: center;
            gap: 0.25rem !important;
        }
        .lead-index-page .lead-index-tabs .nav-item {
            flex: 0 0 auto;
        }
        .lead-index-page .lead-index-tabs .nav--tabs__booking-tally .nav-link {
            height: 2.25rem;
            padding: 0 0.7rem !important;
            font-size: 0.8125rem;
            line-height: 1;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .lead-index-page .lead-index-tabs .nav--tabs__booking-tally .nav-link .count {
            height: 1.25rem;
            min-width: 1.25rem;
            padding: 0 0.35rem;
            font-size: 0.6875rem;
            line-height: 1;
        }
        .lead-index-page .lead-index-header-row .lead-index-toolbar.card {
            flex: 0 0 auto;
            min-width: 0;
            margin: 0 0 0 auto !important;
            background: transparent;
            border: 0;
            box-shadow: none;
        }
        .lead-index-page .lead-index-toolbar .card-body {
            padding: 0 !important;
        }
        .lead-index-toolbar__row {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 0.4rem;
        }
        .lead-index-toolbar__actions {
            display: flex;
            align-items: center;
            gap: 0.35rem;
            flex: 0 0 auto;
        }
        .lead-index-toolbar__actions .btn {
            flex-shrink: 0;
            height: 2.25rem !important;
            padding: 0 0.65rem !important;
            font-size: 0.8125rem;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.25rem !important;
        }
        .lead-index-toolbar__actions .btn .material-icons {
            font-size: 1rem;
            line-height: 1;
        }
        .lead-index-toolbar__actions .lead-filter-btn-margin {
            margin-right: 0.2rem;
        }
        /* Icon-only buttons unless there is plenty of room */
        @media (max-width: 1699.98px) {
            .lead-index-toolbar__actions .lead-btn-label { display: none; }
            .lead-index-toolbar__actions .btn {
                min-width: 2.25rem;
                padding: 0 0.55rem !important;
            }
        }

        /* Flush table card with uniform row height and aligned columns */
        .table-leads-card {
            overflow: hidden;
        }
        .table-leads-card .card-body {
            padding: 0;
        }
        .table-leads-card__pagination {
            padding: 0.65rem 0.75rem;
            border-top: 1px solid #e5e7eb;
        }
        .table-leads-fixed-layout {
            min-width: 1000px;
            font-size: 0.8125rem;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table-leads-fixed-layout .btn-lead-view {
            padding: 0.2rem 0.65rem;
            font-size: 0.75rem;
            line-height: 1.3;
        }
        .lead-temp-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.15rem;
            height: 1.35rem;
            padding: 0 0.45rem 0 0.3rem;
            border-radius: 999px;
            font-size: 0.6875rem;
            font-weight: 700;
            line-height: 1;
            vertical-align: middle;
        }
        .lead-temp-pill .material-icons {
            font-size: 0.85rem;
            width: 0.85rem;
            height: 0.85rem;
            line-height: 0.85rem;
        }
        .lead-temp-pill__text {
            padding-right: 0.1rem;
        }
        .lead-temp-pill .lead-temperature-select {
            appearance: none;
            -webkit-appearance: none;
            border: 0;
            background-color: transparent;
            color: inherit;
            font: inherit;
            font-weight: 700;
            line-height: 1;
            height: 1.35rem;
            margin: 0;
            padding: 0 0.8rem 0 0.05rem;
            width: auto;
            cursor: pointer;
            box-shadow: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12'%3E%3Cpath fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' d='M2.5 4.5 6 8l3.5-3.5'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0 center;
            background-size: 0.55rem;
        }
        .lead-temp-pill .lead-temperature-select:focus {
            outline: none;
        }
        .lead-temp-pill--hotter { background: #ffe4e6; color: #9f1239; }
        .lead-temp-pill--hot { background: #ffedd5; color: #c2410c; }
        .lead-temp-pill--warm { background: #fef3c7; color: #92400e; }
        .lead-temp-pill--cold { background: #e0f2fe; color: #0369a1; }
        .table.table-leads-fixed-layout th,
        .table.table-leads-fixed-layout td {
            white-space: nowrap;
            padding: 0.45rem 0.65rem;
            line-height: 1.25;
            vertical-align: middle;
        }
        .table.table-leads-fixed-layout th:first-child,
        .table.table-leads-fixed-layout td:first-child {
            padding-inline-start: 0.75rem;
        }
        .table.table-leads-fixed-layout thead th {
            padding-top: 0.55rem;
            padding-bottom: 0.55rem;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--bs-secondary-color, #6c757d);
            background-color: var(--bg-color, #f8f9fa);
            box-shadow: inset 0 -1px 0 #e5e7eb;
        }
        .table.table-leads-fixed-layout tbody td {
            height: 2.625rem;
        }
        .table-leads-fixed-layout .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 1.35rem;
            font-size: 0.6875rem;
            font-weight: 600;
            line-height: 1;
            padding: 0 0.55rem;
            vertical-align: middle;
        }
        .table-leads-fixed-layout .lead-phone-line {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.35rem;
            width: 100%;
            white-space: nowrap;
        }
        .table-leads-fixed-layout .lead-phone-line__number {
            display: inline-flex;
            align-items: center;
            min-width: 0;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .table-leads-fixed-layout .lead-phone-line .pk-copy-phone-btn {
            margin-inline-start: 0;
        }
        .table-leads-fixed-layout .lead-followup-cell {
            display: inline-flex;
            flex-direction: row;
            align-items: center;
            justify-content: flex-start;
            gap: 0.35rem;
            white-space: nowrap;
        }
        .table-leads-fixed-layout td.lead-followup-col,
        .table-leads-fixed-layout th.lead-followup-col {
            text-align: left;
        }
        .table-leads-fixed-layout .lead-followup-cell__date {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }
        .table-leads-fixed-layout .lead-followup-badge {
            font-size: 0.6875rem;
            font-weight: 600;
            line-height: 1;
            white-space: nowrap;
        }
        .lead-table-row { cursor: pointer; }
        .lead-table-row:hover { background-color: rgba(13, 110, 253, 0.06); }

        /* Sticky columns: ID, Name, Phone (left) and Action (right) */
        .table-leads-fixed-layout .lead-sticky-col {
            position: sticky;
            z-index: 2;
            background-color: #fff;
        }
        .table-leads-fixed-layout thead .lead-sticky-col {
            z-index: 3;
            background-color: var(--bg-color, #f8f9fa);
        }
        .table-leads-fixed-layout .lead-table-row:hover .lead-sticky-col {
            background-color: #e8f0fe;
        }

        /* Alternate row colours (sticky cells follow the row colour) */
        .table-leads-fixed-layout tbody tr.lead-table-row:nth-child(odd) > td {
            background-color: #ffffff;
            box-shadow: none;
        }
        .table-leads-fixed-layout tbody tr.lead-table-row:nth-child(even) > td {
            background-color: #f3f5f9;
            box-shadow: none;
        }
        .table-leads-fixed-layout tbody tr.lead-table-row:hover > td {
            background-color: #e8f0fe;
        }
        .table-leads-fixed-layout thead th.lead-sticky-col--phone {
            box-shadow: inset -1px 0 0 #e5e7eb, inset 0 -1px 0 #e5e7eb, 4px 0 6px -4px rgba(0, 0, 0, 0.15);
        }
        .table-leads-fixed-layout tbody tr.lead-table-row > td.lead-sticky-col--phone {
            box-shadow: inset -1px 0 0 #e5e7eb, 4px 0 6px -4px rgba(0, 0, 0, 0.15);
        }
        .table-leads-fixed-layout thead th.lead-sticky-col--action {
            box-shadow: inset 1px 0 0 #e5e7eb, inset 0 -1px 0 #e5e7eb, -4px 0 6px -4px rgba(0, 0, 0, 0.15);
        }
        .table-leads-fixed-layout tbody tr.lead-table-row > td.lead-sticky-col--action {
            box-shadow: inset 1px 0 0 #e5e7eb, -4px 0 6px -4px rgba(0, 0, 0, 0.15);
        }
        .table-leads-fixed-layout .lead-sticky-col--id {
            left: 0;
            width: 60px;
            min-width: 60px;
            max-width: 60px;
            font-variant-numeric: tabular-nums;
        }
        .table-leads-fixed-layout .lead-sticky-col--name {
            left: 60px;
            width: 156px;
            min-width: 156px;
            max-width: 156px;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .table-leads-fixed-layout .lead-sticky-col--phone {
            left: 216px;
            width: 210px;
            min-width: 210px;
            max-width: 210px;
        }
        .table-leads-fixed-layout .lead-sticky-col--action {
            right: 0;
        }
        .lead-view-modal-dialog {
            width: calc(100vw - 1.5rem);
            max-width: 1440px;
            height: calc(100vh - 1.5rem);
            margin: 0.75rem auto;
        }
        .lead-view-modal-dialog .modal-content {
            height: 100%;
            overflow: hidden;
            border: 0;
            border-radius: 0.75rem;
        }
        .lead-view-modal-dialog .modal-header {
            flex-shrink: 0;
        }
        .lead-view-modal-dialog .modal-body {
            position: relative;
            flex: 1 1 auto;
            min-height: 0;
            background: #f4f5f7;
        }
        .lead-view-modal-dialog iframe {
            display: block;
            width: 100%;
            height: 100%;
            border: 0;
            background: #fff;
        }
        .lead-view-modal__loading {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.86);
            z-index: 2;
        }
        .lead-filter-btn { overflow: visible; }
        .lead-filter-btn-margin { margin-right: 0.55rem; }
        .lead-filter-offcanvas { display: flex; flex-direction: column; }
        .lead-filter-offcanvas .lead-filter-form-flex { flex: 1; display: flex; flex-direction: column; min-height: 0; }
        .lead-filter-offcanvas .lead-filter-body { flex: 1; min-height: 0; }
        .lead-filter-offcanvas .lead-filter-footer { flex-shrink: 0; }
    </style>
@endpush

@section('content')
    <div class="main-content">
        <div class="container-fluid lead-index-container">
            <div class="row g-0">
                <div class="col-12 lead-index-page">
                    @php
                        $leadTabCounts = $leadTabCounts ?? [
                            'all' => 0,
                            'unknown' => 0,
                            'customer' => 0,
                            'future_customer' => 0,
                            'future_provider' => 0,
                            'provider' => 0,
                            'invalid' => 0,
                        ];
                        $sourceIds = $sourceIds ?? [];
                        $adSourceIds = $adSourceIds ?? [];
                        $handledByInput = $handledByInput ?? [];
                        $handledByInputStr = array_map('strval', $handledByInput);
                        $filterUnassignedSelected = in_array(\Modules\LeadManagement\Entities\Lead::FILTER_UNASSIGNED_VALUE, $handledByInputStr, true);
                        $handledByEmployeePickCount = count(array_filter($handledByInputStr, fn ($v) => $v !== \Modules\LeadManagement\Entities\Lead::FILTER_UNASSIGNED_VALUE));
                        $handledByFilterSelections = $handledByEmployeePickCount + ($filterUnassignedSelected ? 1 : 0);
                        $filterStatusIds = $filterStatusIds ?? [];
                        $filterDistrictIds = $filterDistrictIds ?? [];
                        $filterZoneIds = $filterZoneIds ?? [];
                        $filterCategoryIds = $filterCategoryIds ?? [];
                        $filterCustomerStatusIds = $filterCustomerStatusIds ?? [];
                        $filterCustomerZoneIds = $filterCustomerZoneIds ?? [];
                        $filterCustomerCategoryIds = $filterCustomerCategoryIds ?? [];
                        $filterCustomerSubCategoryIds = $filterCustomerSubCategoryIds ?? [];
                        $leadStatusFilter = $leadStatusFilter ?? 'all';
                        $estimatedDateFrom = $estimatedDateFrom ?? '';
                        $estimatedDateTo = $estimatedDateTo ?? '';
                        $followupFrom = $followupFrom ?? '';
                        $followupTo = $followupTo ?? '';
                        $outboundEnquiryFilter = $outboundEnquiryFilter ?? 'all';
                        $outboundEnquiryCount = $outboundEnquiryCount ?? '';
                        $filtersAppliedCount = count($sourceIds) + count($adSourceIds) + $handledByFilterSelections
                            + (!empty($dateFrom) && !empty($dateTo) ? 1 : 0);
                        if ($leadStatusFilter !== 'all') {
                            $filtersAppliedCount += 1;
                        }
                        if (in_array($tab, ['all', 'unknown', 'customer', 'provider'], true) && !empty($followupFrom) && !empty($followupTo)) {
                            $filtersAppliedCount += 1;
                        }
                        $leadTemperatures = $leadTemperatures ?? [];
                        if ($tab === 'provider') {
                            $filtersAppliedCount += count($filterStatusIds) + count($filterDistrictIds) + count($filterZoneIds) + count($filterCategoryIds) + count($leadTemperatures);
                        }
                        if ($tab === 'customer') {
                            $filtersAppliedCount += count($filterCustomerStatusIds) + count($filterCustomerZoneIds) + count($filterCustomerCategoryIds) + count($filterCustomerSubCategoryIds) + (!empty($estimatedDateFrom) && !empty($estimatedDateTo) ? 1 : 0) + count($leadTemperatures);
                            if (($customerHasBooking ?? 'all') !== 'all') {
                                $filtersAppliedCount += 1;
                            }
                        }
                        if ($tab === 'future_customer' && $outboundEnquiryFilter !== 'all') {
                            $filtersAppliedCount += 1;
                        }
                    @endphp

                    <div class="lead-index-header-row">
                    <div class="lead-index-toolbar__search lead-index-header-search">
                        <input type="text"
                               name="search"
                               id="lead-search-input"
                               class="form-control"
                               value="{{ $search ?? '' }}"
                               placeholder="{{ translate('Search_by_name_phone_or_lead_id') }}">
                    </div>
                    <div class="d-flex flex-nowrap justify-content-between align-items-center lead-index-tabs">
                        <ul class="nav nav--tabs nav--tabs__style2 nav--tabs__booking-tally flex-nowrap gap-2">
                            <li class="nav-item">
                                <a class="nav-link {{ $tab == 'all' ? 'active' : '' }}"
                                   data-lead-tab="all"
                                   href="{{ route('admin.lead.index', ['tab' => 'all']) }}">
                                    {{ translate('All_Leads') }}
                                    <span class="count js-lead-tab-count" data-tab="all">{{ $leadTabCounts['all'] }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab == 'unknown' ? 'active' : '' }}"
                                   data-lead-tab="unknown"
                                   href="{{ route('admin.lead.index', ['tab' => 'unknown']) }}">
                                    {{ translate('Unknown_Leads') }}
                                    <span class="count js-lead-tab-count" data-tab="unknown">{{ $leadTabCounts['unknown'] }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab == 'customer' ? 'active' : '' }}"
                                   data-lead-tab="customer"
                                   href="{{ route('admin.lead.index', ['tab' => 'customer']) }}">
                                    {{ translate('Customer_Lead') }}
                                    <span class="count js-lead-tab-count" data-tab="customer">{{ $leadTabCounts['customer'] }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab == 'future_customer' ? 'active' : '' }}"
                                   data-lead-tab="future_customer"
                                   href="{{ route('admin.lead.index', ['tab' => 'future_customer']) }}">
                                    {{ translate('Future_Customer_Lead') }}
                                    <span class="count js-lead-tab-count" data-tab="future_customer">{{ $leadTabCounts['future_customer'] }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab == 'future_provider' ? 'active' : '' }}"
                                   data-lead-tab="future_provider"
                                   href="{{ route('admin.lead.index', ['tab' => 'future_provider']) }}">
                                    {{ translate('Future_Provider_Lead') }}
                                    <span class="count js-lead-tab-count" data-tab="future_provider">{{ $leadTabCounts['future_provider'] }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab == 'provider' ? 'active' : '' }}"
                                   data-lead-tab="provider"
                                   href="{{ route('admin.lead.index', ['tab' => 'provider']) }}">
                                    {{ translate('Provider_Leads') }}
                                    <span class="count js-lead-tab-count" data-tab="provider">{{ $leadTabCounts['provider'] }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab == 'invalid' ? 'active' : '' }}"
                                   data-lead-tab="invalid"
                                   href="{{ route('admin.lead.index', ['tab' => 'invalid']) }}">
                                    {{ translate('Invalid_Leads') }}
                                    <span class="count js-lead-tab-count" data-tab="invalid">{{ $leadTabCounts['invalid'] }}</span>
                                </a>
                            </li>
                        </ul>
                    </div>

                    <div class="card mb-3 lead-index-toolbar">
                        <div class="card-body">
                            <div class="lead-index-toolbar__row">
                                <div class="lead-index-toolbar__actions">
                                    @can('lead_export')
                                        <a href="{{ route('admin.lead.export', array_filter([
                                                'step' => 1,
                                                'scope' => $tab,
                                                'search' => ($search ?? '') !== '' ? $search : null,
                                                'source_id' => $sourceIds ?: null,
                                                'ad_source_id' => $adSourceIds ?: null,
                                                'handled_by' => $handledByInput ?: null,
                                                'lead_status' => ($leadStatusFilter ?? 'all') !== 'all' ? $leadStatusFilter : null,
                                                'date_from' => $dateFrom ?: null,
                                                'date_to' => $dateTo ?: null,
                                                'followup_from' => $followupFrom ?: null,
                                                'followup_to' => $followupTo ?: null,
                                                'lead_temperature' => ($leadTemperatures ?? []) ?: null,
                                                'status_id' => ($filterStatusIds ?? []) ?: null,
                                                'district_id' => ($filterDistrictIds ?? []) ?: null,
                                                'zone_id' => ($filterZoneIds ?? []) ?: null,
                                                'category_id' => ($filterCategoryIds ?? []) ?: null,
                                                'customer_status_id' => ($filterCustomerStatusIds ?? []) ?: null,
                                                'customer_zone_id' => ($filterCustomerZoneIds ?? []) ?: null,
                                                'customer_category_id' => ($filterCustomerCategoryIds ?? []) ?: null,
                                                'customer_sub_category_id' => ($filterCustomerSubCategoryIds ?? []) ?: null,
                                                'estimated_date_from' => $estimatedDateFrom ?: null,
                                                'estimated_date_to' => $estimatedDateTo ?: null,
                                                'customer_has_booking' => ($customerHasBooking ?? 'all') !== 'all' ? $customerHasBooking : null,
                                                'outbound_enquiry_filter' => ($outboundEnquiryFilter ?? 'all') !== 'all' ? $outboundEnquiryFilter : null,
                                                'outbound_enquiry_count' => isset($outboundEnquiryCount) && $outboundEnquiryCount !== null && ($outboundEnquiryFilter ?? 'all') !== 'all' ? $outboundEnquiryCount : null,
                                            ], fn ($value) => $value !== null && $value !== '' && $value !== [])) }}"
                                           class="btn btn--secondary"
                                           title="{{ translate('Export') }}"
                                           data-turbo="false">
                                            <span class="material-icons">file_download</span>
                                            <span class="lead-btn-label">{{ translate('Export') }}</span>
                                        </a>
                                    @endcan
                                    <button type="button"
                                            class="btn btn-outline-primary d-inline-flex align-items-center gap-2 position-relative lead-filter-btn lead-filter-btn-margin"
                                            data-bs-toggle="offcanvas"
                                            data-bs-target="#leadFilterDrawer"
                                            title="{{ translate('Filter') }}"
                                            aria-controls="leadFilterDrawer">
                                        <span class="material-icons">filter_list</span>
                                        <span class="lead-btn-label">{{ translate('Filter') }}</span>
                                        @if($filtersAppliedCount > 0)
                                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger lead-filter-count" id="lead-filter-count-badge">{{ $filtersAppliedCount }}</span>
                                        @endif
                                    </button>
                                    @if(is_super_admin())
                                        <a href="{{ route('admin.lead.deleted') }}" class="btn btn--secondary" title="{{ translate('Deleted_leads') }}">
                                            <span class="material-icons">delete</span>
                                            <span class="lead-btn-label">{{ translate('Deleted_leads') }}</span>
                                        </a>
                                    @endif
                                    <button type="button" class="btn btn--primary" title="{{ translate('Add_New_Lead') }}" data-bs-toggle="modal" data-bs-target="#leadCreateModal">
                                        <span class="material-icons">add</span>
                                        <span class="lead-btn-label">{{ translate('Add_New_Lead') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>

                    <div class="offcanvas offcanvas-end lead-filter-offcanvas" tabindex="-1" id="leadFilterDrawer" aria-labelledby="leadFilterDrawerLabel" data-select-placeholder="{{ translate('All') }}" style="width: 560px; max-width: 95vw;">
                        <div class="offcanvas-header border-bottom">
                            <h5 class="offcanvas-title" id="leadFilterDrawerLabel">{{ translate('Filters') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
                        </div>
                        <form action="{{ route('admin.lead.index') }}" method="GET" id="lead-filter-form" class="lead-filter-form-flex" data-allow-duplicate-submit>
                            <input type="hidden" name="tab" value="{{ $tab }}">
                            <div class="offcanvas-body pt-3 overflow-auto flex-grow-1 lead-filter-body">
                                <div class="lead-filter-section mb-4">
                                    <h6 class="text-muted text-uppercase small fw-semibold mb-3 pb-2 border-bottom">{{ translate('Basic_Filter') }}</h6>
                                    <div class="d-flex flex-column gap-3">
                                        <div>
                                            <label class="form-label">{{ translate('Source') }}</label>
                                            <select name="source_id[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterSources as $source)
                                                    <option value="{{ $source->id }}" {{ in_array((string)$source->id, array_map('strval', $sourceIds)) ? 'selected' : '' }}>{{ $source->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Ad_Source') }}</label>
                                            <select name="ad_source_id[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterAdSources as $adSource)
                                                    <option value="{{ $adSource->id }}" {{ in_array((string)$adSource->id, array_map('strval', $adSourceIds)) ? 'selected' : '' }}>{{ $adSource->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Handled_By') }}</label>
                                            <select name="handled_by[]" class="form-select js-select-multi js-select" multiple>
                                                <option value="{{ \Modules\LeadManagement\Entities\Lead::FILTER_UNASSIGNED_VALUE }}" {{ $filterUnassignedSelected ? 'selected' : '' }}>{{ translate('AI_handled_or_Unassigned') }}</option>
                                                @foreach($filterEmployees as $employee)
                                                    @php $fullName = trim(($employee->first_name ?? '') . ' ' . ($employee->last_name ?? '')); $label = $fullName ?: $employee->email; @endphp
                                                    <option value="{{ $employee->id }}" {{ in_array((string) $employee->id, $handledByInputStr, true) ? 'selected' : '' }}>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Lead_Status') }}</label>
                                            <select name="lead_status" class="form-select js-select">
                                                <option value="all" {{ $leadStatusFilter === 'all' ? 'selected' : '' }}>{{ translate('All') }}</option>
                                                <option value="open" {{ $leadStatusFilter === 'open' ? 'selected' : '' }}>{{ translate('Open') }}</option>
                                                <option value="closed" {{ $leadStatusFilter === 'closed' ? 'selected' : '' }}>{{ translate('Closed') }}</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('From_Date') }}</label>
                                            <input type="date" name="date_from" class="form-control" value="{{ $dateFrom ?? '' }}">
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('To_Date') }}</label>
                                            <input type="date" name="date_to" class="form-control" value="{{ $dateTo ?? '' }}">
                                        </div>
                                        @if(in_array($tab, ['all', 'unknown', 'customer', 'provider'], true))
                                        <div>
                                            <label class="form-label">{{ translate('Followup_Date_Time') }} ({{ translate('From_Date') }})</label>
                                            <input type="datetime-local" name="followup_from" class="form-control" value="{{ $followupFrom }}">
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Followup_Date_Time') }} ({{ translate('To_Date') }})</label>
                                            <input type="datetime-local" name="followup_to" class="form-control" value="{{ $followupTo }}">
                                        </div>
                                        @endif
                                    </div>
                                </div>

                                @if($tab === 'provider')
                                <div class="lead-filter-section mb-4">
                                    <h6 class="text-muted text-uppercase small fw-semibold mb-3 pb-2 border-bottom">{{ translate('Provider_Related_Filter') }}</h6>
                                    <div class="d-flex flex-column gap-3">
                                        <div>
                                            <label class="form-label">{{ translate('Lead_Temperature') }}</label>
                                            <select name="lead_temperature[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach(\Modules\LeadManagement\Entities\Lead::leadTemperatures() as $value => $label)
                                                    <option value="{{ $value }}" {{ in_array($value, $leadTemperatures ?? [], true) ? 'selected' : '' }}>{{ translate($label) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Status') }}</label>
                                            <select name="status_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterProviderStatuses as $status)
                                                    <option value="{{ $status->id }}" {{ in_array((string)$status->id, array_map('strval', $filterStatusIds)) ? 'selected' : '' }}>{{ $status->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('District') }}</label>
                                            <select name="district_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterDistricts as $district)
                                                    <option value="{{ $district->id }}" {{ in_array((string)$district->id, array_map('strval', $filterDistrictIds)) ? 'selected' : '' }}>{{ $district->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Zone') }}</label>
                                            <select name="zone_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterZones as $zone)
                                                    <option value="{{ $zone->id }}" {{ in_array((string)$zone->id, array_map('strval', $filterZoneIds)) ? 'selected' : '' }}>{{ $zone->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Service_Category') }}</label>
                                            <select name="category_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterCategories as $cat)
                                                    <option value="{{ $cat->id }}" {{ in_array((string)$cat->id, array_map('strval', $filterCategoryIds)) ? 'selected' : '' }}>{{ $cat->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                @endif

                                @if($tab === 'customer')
                                <div class="lead-filter-section mb-4">
                                    <h6 class="text-muted text-uppercase small fw-semibold mb-3 pb-2 border-bottom">{{ translate('Customer_Related_Filter') }}</h6>
                                    <div class="d-flex flex-column gap-3">
                                        <div>
                                            <label class="form-label">{{ translate('Lead_Temperature') }}</label>
                                            <select name="lead_temperature[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach(\Modules\LeadManagement\Entities\Lead::leadTemperatures() as $value => $label)
                                                    <option value="{{ $value }}" {{ in_array($value, $leadTemperatures ?? [], true) ? 'selected' : '' }}>{{ translate($label) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Status') }}</label>
                                            <select name="customer_status_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterCustomerStatuses as $status)
                                                    <option value="{{ $status->id }}" {{ in_array((string)$status->id, array_map('strval', $filterCustomerStatusIds)) ? 'selected' : '' }}>{{ $status->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Zone') }}</label>
                                            <select name="customer_zone_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterZones as $zone)
                                                    <option value="{{ $zone->id }}" {{ in_array((string)$zone->id, array_map('strval', $filterCustomerZoneIds)) ? 'selected' : '' }}>{{ $zone->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Category') }}</label>
                                            <select name="customer_category_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterCategories as $cat)
                                                    <option value="{{ $cat->id }}" {{ in_array((string)$cat->id, array_map('strval', $filterCustomerCategoryIds)) ? 'selected' : '' }}>{{ $cat->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Sub_Category') }}</label>
                                            <select name="customer_sub_category_ids[]" class="form-select js-select-multi js-select" multiple>
                                                @foreach($filterSubCategories as $subCat)
                                                    <option value="{{ $subCat->id }}" {{ in_array((string)$subCat->id, array_map('strval', $filterCustomerSubCategoryIds)) ? 'selected' : '' }}>{{ $subCat->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Estimated_Date_Time_of_Service') }} ({{ translate('From_Date') }})</label>
                                            <input type="date" name="estimated_date_from" class="form-control" value="{{ $estimatedDateFrom }}">
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Estimated_Date_Time_of_Service') }} ({{ translate('To_Date') }})</label>
                                            <input type="date" name="estimated_date_to" class="form-control" value="{{ $estimatedDateTo }}">
                                        </div>
                                        <div>
                                            <label class="form-label">{{ translate('Booking_ID') }}</label>
                                            <select name="customer_has_booking" class="form-select js-select">
                                                <option value="all" {{ ($customerHasBooking ?? 'all') === 'all' ? 'selected' : '' }}>{{ translate('All') }}</option>
                                                <option value="yes" {{ ($customerHasBooking ?? 'all') === 'yes' ? 'selected' : '' }}>{{ translate('Customer_lead_has_booking') }}</option>
                                                <option value="no" {{ ($customerHasBooking ?? 'all') === 'no' ? 'selected' : '' }}>{{ translate('Customer_lead_without_booking') }}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                @endif

                                @if($tab === 'future_customer')
                                <div class="lead-filter-section mb-4">
                                    <h6 class="text-muted text-uppercase small fw-semibold mb-3 pb-2 border-bottom">{{ translate('Future_Customer_Related_Filter') }}</h6>
                                    <div class="d-flex flex-column gap-3">
                                        <div>
                                            <label class="form-label">{{ translate('Outbound_Enquiries') }}</label>
                                            <select name="outbound_enquiry_filter" id="outbound-enquiry-filter" class="form-select js-select">
                                                <option value="all" {{ $outboundEnquiryFilter === 'all' ? 'selected' : '' }}>{{ translate('All') }}</option>
                                                <option value="none" {{ $outboundEnquiryFilter === 'none' ? 'selected' : '' }}>{{ translate('No_enquiries') }}</option>
                                                <option value="exact" {{ $outboundEnquiryFilter === 'exact' ? 'selected' : '' }}>{{ translate('Exact_number') }}</option>
                                                <option value="min" {{ $outboundEnquiryFilter === 'min' ? 'selected' : '' }}>{{ translate('At_least') }}</option>
                                            </select>
                                        </div>
                                        <div id="outbound-enquiry-count-wrap" class="{{ in_array($outboundEnquiryFilter, ['exact', 'min'], true) ? '' : 'd-none' }}">
                                            <label class="form-label">{{ translate('Number_of_enquiries') }}</label>
                                            <input type="number"
                                                   name="outbound_enquiry_count"
                                                   id="outbound-enquiry-count"
                                                   class="form-control"
                                                   min="0"
                                                   value="{{ $outboundEnquiryCount !== '' ? $outboundEnquiryCount : ($outboundEnquiryFilter === 'min' ? 1 : 0) }}">
                                        </div>
                                    </div>
                                </div>
                                @endif
                            </div>
                            <div class="lead-filter-footer border-top bg-body p-3 flex-shrink-0">
                                <div class="d-flex gap-2">
                                    <a href="{{ route('admin.lead.index', ['tab' => $tab]) }}" class="btn btn--secondary flex-grow-1 js-lead-filter-reset">{{ translate('Reset') }}</a>
                                    <button type="submit" class="btn btn--primary flex-grow-1">{{ translate('Filter') }}</button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="lead-list-wrapper">
                            @include('leadmanagement::admin.leads.partials._table')
                        </div>
                    </div>

                    <div class="modal fade" id="leadViewModal" tabindex="-1" aria-labelledby="leadViewModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered lead-view-modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header py-2">
                                    <h5 class="modal-title" id="leadViewModalLabel">{{ translate('Lead_Details') }}</h5>
                                    <div class="d-flex align-items-center gap-2 ms-auto">
                                        <a href="#"
                                           id="lead-view-new-tab"
                                           class="btn btn-sm btn--primary d-inline-flex align-items-center gap-1"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           data-turbo="false">
                                            <span class="material-icons" style="font-size: 18px;">open_in_new</span>
                                            {{ translate('View_in_new_tab') }}
                                        </a>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                    </div>
                                </div>
                                <div class="modal-body p-0">
                                    <div class="lead-view-modal__loading d-none" id="lead-view-loading">
                                        <div class="spinner-border text-primary" role="status">
                                            <span class="visually-hidden">{{ translate('Loading') }}</span>
                                        </div>
                                    </div>
                                    <iframe id="lead-view-frame" title="{{ translate('Lead_Details') }}" src="about:blank"></iframe>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Lead Create Modal -->
                    @include('leadmanagement::admin.leads.partials._create-compact-styles')
                    <div class="modal fade lead-create-modal" id="leadCreateModal" tabindex="-1" aria-labelledby="leadCreateModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="leadCreateModalLabel">{{ translate('Add_New_Lead') }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <form action="{{ route('admin.lead.store') }}" method="post" id="lead-add-form-modal" class="lead-create-compact">
                                        @csrf
                                        <div class="lcc-grid">
                                                <div class="mb-30">
                                                    <label class="form-label">{{ translate('Name') }}</label>
                                                    <input type="text" class="form-control" name="name"
                                                           placeholder="{{ translate('Name') }}">
                                                </div>
                                                <div class="mb-30">
                                                    <label class="form-label">{{ translate('Phone_Number') }} *</label>
                                                    <input type="text" class="form-control js-lead-create-phone" name="phone_number"
                                                           placeholder="{{ translate('Phone_Number') }} *"
                                                           required>
                                                </div>
                                                <div class="mb-30">
                                                    <label class="form-label">{{ translate('Lead_Type') }} *</label>
                                                    <select class="form-select js-select" name="lead_type" id="lead-modal-create-type-select" required>
                                                        @foreach(\Modules\LeadManagement\Entities\Lead::leadTypes() as $value => $label)
                                                            <option value="{{ $value }}" {{ $value === \Modules\LeadManagement\Entities\Lead::TYPE_UNKNOWN ? 'selected' : '' }}>
                                                                {{ translate($label) }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                @include('leadmanagement::admin.leads.partials._lead-temperature-select', [
                                                    'id' => 'lead-modal-create-temperature',
                                                    'wrapId' => 'lead-modal-create-temperature-wrap',
                                                    'wrapClass' => 'd-none',
                                                    'required' => false,
                                                    'disabled' => true,
                                                ])
                                                <div class="mb-30">
                                                    <label class="form-label">{{ translate('Source') }}</label>
                                                    <select class="form-select js-select" name="source_id">
                                                        <option value="">{{ translate('Select_Source') }}</option>
                                                        @foreach($filterSources as $source)
                                                            <option value="{{ $source->id }}">
                                                                {{ $source->name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="mb-30">
                                                    <label class="form-label">{{ translate('Leads_Ad_Source') }}</label>
                                                    <select class="form-select js-select" name="ad_source_id">
                                                        <option value="">{{ translate('Select_Ad_Source') }}</option>
                                                        @foreach($filterAdSources as $adSource)
                                                            <option value="{{ $adSource->id }}">
                                                                {{ $adSource->name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="mb-30">
                                                    <label class="form-label">{{ translate('Handled_By') }}</label>
                                                    <select class="form-select js-select" name="handled_by">
                                                        <option value="">{{ translate('Select_employee') }}</option>
                                                        @foreach($filterEmployees as $employee)
                                                            @php
                                                                $fullName = trim(($employee->first_name ?? '') . ' ' . ($employee->last_name ?? ''));
                                                                $label = $fullName ?: $employee->email;
                                                            @endphp
                                                            <option value="{{ $employee->id }}" {{ auth()->id() === $employee->id ? 'selected' : '' }}>
                                                                {{ $label }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="mb-30">
                                                    <label class="form-label">{{ translate('Date_Time_Of_Lead_Received') }}</label>
                                                    <input type="datetime-local" class="form-control" name="date_time_of_lead_received"
                                                           value="{{ now()->format('Y-m-d\TH:i') }}">
                                                </div>
                                                <div class="mb-30" id="lead-modal-create-followup-wrap">
                                                    <label class="form-label">{{ translate('Next_Follow_up_Date') }}</label>
                                                    <input type="datetime-local" class="form-control" name="next_followup_at" id="lead-modal-create-next-followup-input"
                                                           value="{{ \Carbon\Carbon::tomorrow()->setTime(10, 0)->format('Y-m-d\TH:i') }}" readonly tabindex="-1">
                                                    <div class="text-muted small mt-1">{{ translate('Auto_scheduled_next_day_at_10_am') }}</div>
                                                </div>

                                            <div class="col-12 mb-30" id="lead-modal-create-general-remarks-wrap">
                                                <label class="form-label">{{ translate('Remarks') }}</label>
                                                <textarea class="form-control" name="remarks" id="lead-modal-create-remarks" rows="2" placeholder="What the customer needs, where, and when"></textarea>
                                            </div>

                                            <div class="col-12">
                                                @include('leadmanagement::admin.leads.partials._create-customer-details', [
                                                    'leadCreateDropdownParent' => '#leadCreateModal',
                                                ])
                                            </div>

                                            <div class="col-12 lcc-stack">
                                                <div class="lcc-reasons d-none" id="lead-modal-create-invalid-fields">
                                                    @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                        'selectId' => 'lead-modal-create-invalid-reason',
                                                        'selectClass' => 'form-select js-select',
                                                        'marginClass' => '',
                                                        'reasons' => $invalidReasons,
                                                        'reasonField' => 'invalid_reason_id',
                                                        'optionField' => 'invalid_reason_option_id',
                                                    ])
                                                    <div class="mb-0">
                                                        <label class="form-label">{{ translate('Remarks') }}</label>
                                                        <textarea name="invalid_remarks" class="form-control" rows="2" placeholder="{{ translate('Remarks') }}"></textarea>
                                                    </div>
                                                </div>

                                                <div class="lcc-reasons d-none" id="lead-modal-create-future-provider-fields">
                                                    @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                        'selectId' => 'lead-modal-create-future-provider-reason',
                                                        'selectClass' => 'form-select js-select',
                                                        'marginClass' => '',
                                                        'reasons' => $futureProviderReasons,
                                                        'reasonField' => 'future_provider_reason_id',
                                                        'optionField' => 'future_provider_reason_option_id',
                                                    ])
                                                    <div class="mb-0">
                                                        <label class="form-label">{{ translate('Remarks') }}</label>
                                                        <textarea name="future_provider_remarks" class="form-control" rows="2" placeholder="{{ translate('Remarks') }}"></textarea>
                                                    </div>
                                                </div>

                                                <div class="lcc-reasons d-none" id="lead-modal-create-future-fields">
                                                    @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                        'selectId' => 'lead-modal-create-future-reason',
                                                        'selectClass' => 'form-select js-select',
                                                        'marginClass' => '',
                                                        'allowCustomOption' => true,
                                                    ])
                                                    <div class="mb-0">
                                                        <label class="form-label">{{ translate('Remarks') }}</label>
                                                        <textarea name="future_customer_remarks" class="form-control" rows="2" placeholder="{{ translate('Remarks') }}"></textarea>
                                                    </div>
                                                </div>

                                                <div class="mb-30 d-none" data-lead-open-duplicates-alert></div>
                                                <div class="lcc-actions">
                                                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">
                                                        {{ translate('Cancel') }}
                                                    </button>
                                                    <button type="submit" class="btn btn--primary">
                                                        {{ translate('Submit') }}
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        "use strict";
        (function ($) {
            let leadSearchTimeout = null;

            function cleanupLeadFilterBackdrop() {
                document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop')
                    .forEach(function (el) {
                        el.remove();
                    });
                document.body.classList.remove('modal-open', 'offcanvas-backdrop');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            }

            function closeLeadFilterDrawer() {
                var drawerEl = document.getElementById('leadFilterDrawer');
                if (!drawerEl) {
                    return;
                }

                $('#leadFilterDrawer .select2-hidden-accessible').each(function () {
                    var $el = $(this);
                    if ($el.data('select2')) {
                        $el.select2('close');
                    }
                });

                var bs = bootstrap.Offcanvas.getInstance(drawerEl);
                if (bs) {
                    bs.hide();
                } else {
                    cleanupLeadFilterBackdrop();
                }
            }

            function currentLeadListLocation(page) {
                const $form = $('#lead-filter-form');
                const url = new URL($form.attr('action') || window.location.href, window.location.origin);
                const searchVal = ($('#lead-search-input').val() || '').trim();
                const params = new URLSearchParams($form.serialize());
                params.delete('ajax');
                if (searchVal) {
                    params.set('search', searchVal);
                } else {
                    params.delete('search');
                }
                ['lead_status', 'customer_has_booking', 'outbound_enquiry_filter'].forEach(function (key) {
                    if (params.get(key) === 'all') {
                        params.delete(key);
                    }
                });
                Array.from(params.keys()).forEach(function (key) {
                    if (params.get(key) === '') {
                        params.delete(key);
                    }
                });
                if (page && String(page) !== '1') {
                    params.set('page', String(page));
                } else {
                    params.delete('page');
                }
                url.search = params.toString();
                return url.pathname + url.search;
            }

            const LEAD_TAB_FILTERS_KEY = 'admin_lead_tab_filters';
            const LEAD_TABS = ['all', 'unknown', 'customer', 'future_customer', 'future_provider', 'provider', 'invalid'];

            function currentLeadTab() {
                return ($('#lead-filter-form input[name="tab"]').val()
                    || new URLSearchParams(window.location.search).get('tab')
                    || 'all');
            }

            function isBareLeadTabUrl(locationUrl) {
                try {
                    const url = new URL(locationUrl, window.location.origin);
                    const params = new URLSearchParams(url.search);
                    let hasExtra = false;
                    params.forEach(function (value, key) {
                        if (key === 'tab' || key === 'ajax') {
                            return;
                        }
                        if (value === '' || value === 'all') {
                            return;
                        }
                        if (key === 'page' && value === '1') {
                            return;
                        }
                        hasExtra = true;
                    });
                    return !hasExtra;
                } catch (e) {
                    return true;
                }
            }

            function readLeadTabFilters() {
                try {
                    const parsed = JSON.parse(sessionStorage.getItem(LEAD_TAB_FILTERS_KEY) || '{}');
                    return parsed && typeof parsed === 'object' ? parsed : {};
                } catch (e) {
                    return {};
                }
            }

            function getLeadTabFilter(tab) {
                const stored = readLeadTabFilters()[tab];
                return typeof stored === 'string' && stored !== '' ? stored : '';
            }

            function saveLeadTabFilter(tab, locationUrl) {
                if (LEAD_TABS.indexOf(tab) === -1 || !locationUrl) {
                    return;
                }
                const all = readLeadTabFilters();
                all[tab] = locationUrl;
                try {
                    sessionStorage.setItem(LEAD_TAB_FILTERS_KEY, JSON.stringify(all));
                } catch (e) {}
            }

            function stampLeadTabLinks() {
                $('.lead-index-tabs a.nav-link[data-lead-tab]').each(function () {
                    const tab = this.getAttribute('data-lead-tab');
                    if (!this.getAttribute('data-tab-base-href')) {
                        this.setAttribute('data-tab-base-href', this.getAttribute('href'));
                    }
                    const baseHref = this.getAttribute('data-tab-base-href');
                    const stored = getLeadTabFilter(tab);
                    this.setAttribute('href', stored || baseHref);
                });
            }

            function persistLeadListLocation(page, options) {
                options = options || {};
                const locationUrl = currentLeadListLocation(page);
                if (window.history && window.history.replaceState) {
                    window.history.replaceState(window.history.state, '', locationUrl);
                }
                try {
                    sessionStorage.setItem('admin_lead_index_return_url', locationUrl);
                } catch (e) {}
                if (options.rememberTab !== false) {
                    saveLeadTabFilter(currentLeadTab(), locationUrl);
                }
                stampLeadTabLinks();
                return locationUrl;
            }

            function restoreSavedLeadTabFilters() {
                // Do not auto-hijack a bare /admin/lead landing (main nav / refresh)
                // back onto the last search. Tab clicks already reapply each tab's
                // saved filters via stampLeadTabLinks + the click handler below.
                return false;
            }

            function withLeadListReturn(url) {
                if (!url) {
                    return url;
                }
                const dest = new URL(url, window.location.origin);
                dest.searchParams.set('lead_list', window.location.pathname + window.location.search);
                return dest.pathname + dest.search;
            }

            function stampLeadReturnUrls() {
                const returnUrl = window.location.pathname + window.location.search;
                $('#lead-list-wrapper .lead-table-row').each(function () {
                    const $row = $(this);
                    let base = $row.attr('data-lead-url-base');
                    if (!base) {
                        const current = $row.attr('data-lead-url') || '';
                        try {
                            const parsed = new URL(current, window.location.origin);
                            parsed.searchParams.delete('lead_list');
                            base = parsed.pathname + (parsed.search || '');
                        } catch (e) {
                            base = current;
                        }
                        $row.attr('data-lead-url-base', base);
                    }
                    const dest = new URL(base, window.location.origin);
                    dest.searchParams.set('lead_list', returnUrl);
                    const stamped = dest.pathname + dest.search;
                    $row.attr('data-lead-url', stamped);
                    $row.find('a.btn-lead-view')
                        .attr('href', stamped)
                        .attr('data-turbo', 'false')
                        .removeAttr('target');
                });
                $('#lead-list-wrapper .pagination a').attr('data-turbo', 'false');
            }

            function reloadLeads(page) {
                const $form = $('#lead-filter-form');
                const url = $form.attr('action');
                const searchVal = ($('#lead-search-input').val() || '').trim();
                let data = $form.serialize() + '&ajax=1&search=' + encodeURIComponent(searchVal);
                if (page && String(page) !== '1') {
                    data += '&page=' + encodeURIComponent(page);
                }

                $.get(url, data, function (response) {
                    if (response.html) {
                        $('#lead-list-wrapper').html(response.html);
                    }
                    if (typeof response.total !== 'undefined') {
                        $('#lead-total-count').text(response.total);
                    }
                    if (response.lead_tab_counts && typeof response.lead_tab_counts === 'object') {
                        Object.keys(response.lead_tab_counts).forEach(function (key) {
                            $('.js-lead-tab-count[data-tab="' + key + '"]').text(response.lead_tab_counts[key]);
                        });
                    }
                    var count = typeof response.filters_applied_count !== 'undefined' ? response.filters_applied_count : 0;
                    var $badge = $('#lead-filter-count-badge');
                    var $btn = $('button[data-bs-target="#leadFilterDrawer"]');
                    if (count > 0) {
                        if ($badge.length) {
                            $badge.text(count);
                        } else if ($btn.length) {
                            $btn.append('<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger lead-filter-count" id="lead-filter-count-badge">' + count + '</span>');
                        }
                    } else {
                        $badge.remove();
                    }
                    persistLeadListLocation(page || 1);
                    stampLeadReturnUrls();
                });
            }

            $(document).off('.leadIndexNav');
            $(document).on('submit.leadIndexNav', '#lead-filter-form', function (e) {
                e.preventDefault();
                closeLeadFilterDrawer();
                reloadLeads(1);
            });

            $(document).on('keyup.leadIndexNav', '#lead-search-input', function () {
                if (leadSearchTimeout) {
                    clearTimeout(leadSearchTimeout);
                }

                leadSearchTimeout = setTimeout(function () {
                    reloadLeads(1);
                }, 400);
            });

            $(document).on('mousedown.leadIndexNav', '#lead-list-wrapper .lead-table-row, #lead-list-wrapper a.btn-lead-view', function () {
                persistLeadListLocation(new URLSearchParams(window.location.search).get('page') || 1, {
                    rememberTab: !isBareLeadTabUrl(window.location.pathname + window.location.search)
                });
                stampLeadReturnUrls();
            });

            function leadPreviewUrls(url) {
                const modalDest = new URL(url, window.location.origin);
                modalDest.searchParams.delete('lead_list');
                modalDest.searchParams.set('in_modal', '1');

                const tabDest = new URL(withLeadListReturn(url), window.location.origin);
                tabDest.searchParams.delete('in_modal');
                tabDest.searchParams.delete('inModal');

                return {
                    modal: modalDest.href,
                    tab: tabDest.href
                };
            }

            function openLeadPreview(url) {
                if (!url) {
                    return;
                }
                const urls = leadPreviewUrls(url);
                const frame = document.getElementById('lead-view-frame');
                const modalEl = document.getElementById('leadViewModal');
                if (!frame || !modalEl || typeof bootstrap === 'undefined') {
                    window.location.href = urls.tab;
                    return;
                }
                $('#lead-view-new-tab').attr('href', urls.tab);
                $('#lead-view-loading').removeClass('d-none');
                if (frame._leadPreviewTimer) {
                    clearInterval(frame._leadPreviewTimer);
                    frame._leadPreviewTimer = null;
                }
                if (frame.getAttribute('src') !== urls.modal) {
                    frame.src = urls.modal;
                    let tries = 0;
                    frame._leadPreviewTimer = setInterval(function () {
                        tries += 1;
                        let ready = false;
                        try {
                            const doc = frame.contentDocument;
                            ready = !!(doc && doc.querySelector && doc.querySelector('.lead-detail-v2'));
                        } catch (e) {}
                        if (ready || tries > 80) {
                            clearInterval(frame._leadPreviewTimer);
                            frame._leadPreviewTimer = null;
                            if (ready) {
                                $('#lead-view-loading').addClass('d-none');
                            }
                        }
                    }, 150);
                } else {
                    $('#lead-view-loading').addClass('d-none');
                }
                bootstrap.Modal.getOrCreateInstance(modalEl, { focus: false }).show();
            }

            $('#lead-view-frame').off('load.leadIndexNav').on('load.leadIndexNav', function () {
                const src = this.getAttribute('src') || '';
                if (src && src !== 'about:blank') {
                    if (this._leadPreviewTimer) {
                        clearInterval(this._leadPreviewTimer);
                        this._leadPreviewTimer = null;
                    }
                    $('#lead-view-loading').addClass('d-none');
                    try {
                        if (this.contentWindow) {
                            this.contentWindow.scrollTo(0, 0);
                        }
                    } catch (e) {}
                }
            });

            $('#leadViewModal').off('hidden.bs.modal.leadIndexNav').on('hidden.bs.modal.leadIndexNav', function () {
                const frame = document.getElementById('lead-view-frame');
                if (frame) {
                    if (frame._leadPreviewTimer) {
                        clearInterval(frame._leadPreviewTimer);
                        frame._leadPreviewTimer = null;
                    }
                    frame.src = 'about:blank';
                }
                $('#lead-view-loading').addClass('d-none');
            });

            window.addEventListener('message', function (event) {
                if (event.origin !== window.location.origin) {
                    return;
                }
                if (!event.data || event.data.type !== 'lead-deleted-close-modal') {
                    return;
                }
                const modalEl = document.getElementById('leadViewModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    const instance = bootstrap.Modal.getInstance(modalEl) || bootstrap.Modal.getOrCreateInstance(modalEl);
                    instance.hide();
                }
                const page = new URLSearchParams(window.location.search).get('page') || 1;
                reloadLeads(page);
                if (event.data.message && window.toastr) {
                    toastr.success(event.data.message);
                }
            });

            $(document).on('click.leadIndexNav', '#lead-list-wrapper a.btn-lead-view', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.which === 2) {
                    return;
                }
                e.preventDefault();
                openLeadPreview($(this).attr('href') || $(this).attr('data-lead-url'));
            });

            $(document).on('click.leadIndexNav', '.lead-table-row', function (e) {
                if ($(e.target).closest('a, button, input, select, textarea, label').length) {
                    return;
                }
                openLeadPreview($(this).attr('data-lead-url') || $(this).data('lead-url'));
            });

            if (typeof window.__leadIndexNavOnClick === 'function') {
                window.removeEventListener('click', window.__leadIndexNavOnClick, true);
            }
            window.__leadIndexNavOnClick = function (e) {
                const resetLink = e.target.closest && e.target.closest('#lead-filter-form .js-lead-filter-reset');
                if (resetLink) {
                    const dest = new URL(resetLink.getAttribute('href') || resetLink.href, window.location.origin);
                    saveLeadTabFilter(currentLeadTab(), dest.pathname + dest.search);
                    stampLeadTabLinks();
                    return;
                }

                const tabLink = e.target.closest && e.target.closest('.lead-index-tabs a.nav-link[data-lead-tab]');
                if (tabLink) {
                    const tab = tabLink.getAttribute('data-lead-tab');
                    const baseHref = tabLink.getAttribute('data-tab-base-href') || tabLink.getAttribute('href');
                    if (!baseHref) {
                        return;
                    }
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    persistLeadListLocation(new URLSearchParams(window.location.search).get('page') || 1);
                    const dest = new URL(baseHref, window.location.origin);
                    const stored = getLeadTabFilter(tab);
                    const targetUrl = new URL(stored || (dest.pathname + dest.search), window.location.origin);
                    if (targetUrl.pathname + targetUrl.search === window.location.pathname + window.location.search) {
                        return;
                    }
                    if (typeof window.adminPartialNavLoad === 'function') {
                        window.adminPartialNavLoad(targetUrl.href, { advance: true });
                    } else {
                        window.location.href = targetUrl.pathname + targetUrl.search;
                    }
                    return;
                }

                const paginationLink = e.target.closest && e.target.closest('#lead-list-wrapper .pagination a');
                if (!paginationLink) {
                    return;
                }
                const href = paginationLink.getAttribute('href');
                if (!href || href === '#') {
                    return;
                }
                e.preventDefault();
                e.stopImmediatePropagation();
                let page = '1';
                try {
                    page = new URL(href, window.location.origin).searchParams.get('page') || '1';
                } catch (err) {}
                reloadLeads(page);
            };
            window.addEventListener('click', window.__leadIndexNavOnClick, true);

            if (!restoreSavedLeadTabFilters()) {
                persistLeadListLocation(new URLSearchParams(window.location.search).get('page') || 1, {
                    rememberTab: !isBareLeadTabUrl(window.location.pathname + window.location.search)
                });
                stampLeadReturnUrls();
                stampLeadTabLinks();
            }

            const TYPE_INVALID_MODAL = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_INVALID }}';
            const TYPE_CUSTOMER_MODAL = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER }}';
            const TYPE_PROVIDER_MODAL = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER }}';
            const TYPE_FUTURE_MODAL = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER }}';
            const TYPE_FUTURE_PROVIDER_MODAL = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_PROVIDER }}';

            function syncModalReasonFollowup($select, active) {
                if (!$select.length) return;
                $select.prop('required', active);
                const optionSelect = document.getElementById($select.attr('data-option-select'));
                if (!active) {
                    if (optionSelect) {
                        optionSelect.required = false;
                        optionSelect.disabled = true;
                    }
                    return;
                }
                if (window.applyFutureCustomerReasonFollowup) {
                    window.applyFutureCustomerReasonFollowup($select.get(0));
                }
            }

            function leadModalCreateApplyTypeUi() {
                const $typeSelect = $('#lead-modal-create-type-select');
                if (!$typeSelect.length) {
                    return;
                }
                const t = $typeSelect.val();
                const isInvalid = t === TYPE_INVALID_MODAL;
                const isFuture = t === TYPE_FUTURE_MODAL;
                const isFutureProvider = t === TYPE_FUTURE_PROVIDER_MODAL;
                const needsTemperature = t === TYPE_CUSTOMER_MODAL || t === TYPE_PROVIDER_MODAL;
                const hidesFollowup = isInvalid || isFuture || isFutureProvider;

                $('#lead-modal-create-temperature-wrap').toggleClass('d-none', !needsTemperature);
                $('#lead-modal-create-temperature').prop('disabled', !needsTemperature).prop('required', needsTemperature);

                $('#lead-modal-create-followup-wrap').toggleClass('d-none', hidesFollowup);
                $('#lead-modal-create-invalid-fields').toggleClass('d-none', !isInvalid);
                $('#lead-modal-create-future-fields').toggleClass('d-none', !isFuture);
                $('#lead-modal-create-future-provider-fields').toggleClass('d-none', !isFutureProvider);
                $('#lead-modal-create-general-remarks-wrap').toggleClass('d-none', hidesFollowup);

                $('#lead-modal-create-next-followup-input').prop('disabled', hidesFollowup);
                $('#lead-modal-create-remarks').prop('disabled', hidesFollowup);

                const $invalidReason = $('#lead-modal-create-invalid-reason');
                const $futureReason = $('#lead-modal-create-future-reason');
                const $futureProviderReason = $('#lead-modal-create-future-provider-reason');
                syncModalReasonFollowup($invalidReason, isInvalid);
                syncModalReasonFollowup($futureReason, isFuture);
                syncModalReasonFollowup($futureProviderReason, isFutureProvider);

            }

            $(document).on('change select2:select', '#lead-modal-create-type-select', leadModalCreateApplyTypeUi);
            $('#leadCreateModal').on('shown.bs.modal', leadModalCreateApplyTypeUi);
            leadModalCreateApplyTypeUi();

            var leadFilterDrawerEl = document.getElementById('leadFilterDrawer');
            if (leadFilterDrawerEl) {
                leadFilterDrawerEl.addEventListener('shown.bs.offcanvas', function () {
                    if (typeof window.initAdminPageSelect2 === 'function') {
                        window.initAdminPageSelect2(this, { force: true, includeSingle: false });
                    }
                });
                leadFilterDrawerEl.addEventListener('hidden.bs.offcanvas', cleanupLeadFilterBackdrop);
            }

            function toggleOutboundEnquiryCountField() {
                const filter = $('#outbound-enquiry-filter').val();
                const $wrap = $('#outbound-enquiry-count-wrap');
                const $count = $('#outbound-enquiry-count');
                if (filter === 'exact' || filter === 'min') {
                    $wrap.removeClass('d-none');
                    $count.prop('required', true);
                    if (!$count.val() && filter === 'min') {
                        $count.val(1);
                    }
                } else {
                    $wrap.addClass('d-none');
                    $count.prop('required', false);
                }
            }

            $(document).on('change', '#outbound-enquiry-filter', toggleOutboundEnquiryCountField);
            toggleOutboundEnquiryCountField();
        })(jQuery);
    </script>
    @include('leadmanagement::admin.leads.partials._lead_open_phone_check_script')
    @include('zonemanagement::admin.partials._zone-select2-assets')
    @include('leadmanagement::admin.leads.partials._create-customer-details-script')
@endpush
