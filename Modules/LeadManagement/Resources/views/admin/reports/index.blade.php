@extends('adminmodule::layouts.new-master')

@section('title', translate('Lead_Reports'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-phone-display.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-phone-display.css')) ?: 1 }}"/>
    @if(in_array(($tab ?? 'inbound'), ['inbound', 'outbound'], true))
        <link rel="stylesheet" href="{{ asset('assets/admin-module/plugins/apex/apexcharts.css') }}">
        <style>
            .main-content .apexcharts-legend.apexcharts-align-left {
                flex-direction: column !important;
                flex-wrap: nowrap !important;
                justify-content: flex-start !important;
                align-items: flex-start !important;
                overflow-y: auto !important;
                overflow-x: hidden;
                align-content: flex-start;
                max-height: 100%;
            }
            .report-filter-offcanvas { display: flex; flex-direction: column; }
            .report-filter-offcanvas .report-filter-form-flex { flex: 1; display: flex; flex-direction: column; min-height: 0; }
            .report-filter-offcanvas .report-filter-body { flex: 1; min-height: 0; }
            .report-filter-offcanvas .report-filter-footer { flex-shrink: 0; }
            .report-filter-btn-margin { margin-top: 0; }
        </style>
    @endif
@endpush

@section('content')
    <div class="main-content">
        <div class="container-fluid">
            @php
                $activeTab = $tab ?? request()->input('tab', 'inbound');
                if (!in_array($activeTab, ['inbound', 'outbound'], true)) {
                    $activeTab = 'inbound';
                }
                $filtersAppliedCount = 0;
                if (request()->filled('date_from')) {
                    $filtersAppliedCount++;
                }
                if (request()->filled('date_to')) {
                    $filtersAppliedCount++;
                }
                if (!empty($selectedHandledByIds ?? [])) {
                    $filtersAppliedCount++;
                }
                if ($activeTab === 'inbound') {
                    if (!empty($selectedSourceIds ?? [])) {
                        $filtersAppliedCount++;
                    }
                    if (!empty($selectedAdSourceIds ?? [])) {
                        $filtersAppliedCount++;
                    }
                } elseif (!empty($selectedContactedThroughs ?? [])) {
                    $filtersAppliedCount++;
                }
                $reportFilterResetParams = ['tab' => $activeTab];
                if ($activeTab === 'inbound') {
                    $reportFilterResetParams['inbound_report'] = $inboundReport ?? 'general';
                }
            @endphp

            <div class="page-title-wrap mb-3 d-flex justify-content-between flex-wrap align-items-center gap-2">
                <h2 class="page-title mb-1">{{ translate('Lead_Reports') }}</h2>
                <button type="button"
                        class="btn btn-outline-primary d-inline-flex align-items-center gap-2 position-relative report-filter-btn report-filter-btn-margin"
                        data-bs-toggle="offcanvas"
                        data-bs-target="#reportFilterDrawer"
                        aria-controls="reportFilterDrawer">
                    <span class="material-icons">filter_list</span>
                    {{ translate('Filter') }}
                    @if($filtersAppliedCount > 0)
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="report-filter-count-badge">{{ $filtersAppliedCount }}</span>
                    @endif
                </button>
            </div>

            <ul class="nav nav--tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link {{ $activeTab === 'inbound' ? 'active' : '' }}"
                       href="{{ route('admin.lead.reports.index', array_merge($queryParams ?? [], ['tab' => 'inbound'])) }}">
                        {{ translate('Inbound') }}
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $activeTab === 'outbound' ? 'active' : '' }}"
                       href="{{ route('admin.lead.reports.index', array_merge($queryParams ?? [], ['tab' => 'outbound'])) }}">
                        {{ translate('Outbound') }}
                    </a>
                </li>
            </ul>

            <div class="offcanvas offcanvas-end report-filter-offcanvas" tabindex="-1" id="reportFilterDrawer" aria-labelledby="reportFilterDrawerLabel" data-select-placeholder="{{ translate('All') }}" style="width: 560px; max-width: 95vw;">
                <div class="offcanvas-header border-bottom">
                    <h5 class="offcanvas-title" id="reportFilterDrawerLabel">{{ translate('Search_Data') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
                </div>
                <form action="{{ route('admin.lead.reports.index') }}" method="GET" id="report-filter-form" class="report-filter-form-flex">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    @if($activeTab === 'inbound')
                        <input type="hidden" name="inbound_report" value="{{ $inboundReport ?? 'general' }}">
                        @if(($inboundReport ?? 'general') === 'customer')
                            <input type="hidden" name="customer_status_tab" value="{{ $customerStatusTab ?? 'overview' }}">
                        @endif
                    @endif
                    <div class="offcanvas-body pt-3 overflow-auto flex-grow-1 report-filter-body">
                        <div class="d-flex flex-column gap-3">
                            <div>
                                <label class="form-label">{{ translate('From_Date') }}</label>
                                <input type="date" name="date_from" class="form-control" value="{{ $dateFrom }}">
                            </div>
                            <div>
                                <label class="form-label">{{ translate('To_Date') }}</label>
                                <input type="date" name="date_to" class="form-control" value="{{ $dateTo }}">
                            </div>
                            @if($activeTab === 'outbound')
                                <div>
                                    <label class="form-label">{{ translate('Contacted_Through') }}</label>
                                    <select name="contacted_throughs[]" class="js-select form-select" multiple>
                                        <option value="call" {{ in_array('call', $selectedContactedThroughs ?? [], false) ? 'selected' : '' }}>
                                            {{ translate('Call') }}
                                        </option>
                                        <option value="message" {{ in_array('message', $selectedContactedThroughs ?? [], false) ? 'selected' : '' }}>
                                            {{ translate('Message') }}
                                        </option>
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label class="form-label">{{ translate('Handled_By') }}</label>
                                <select name="handled_by_ids[]" class="js-select form-select" multiple>
                                    @foreach($filterEmployees as $employee)
                                        @php
                                            $fullName = trim(($employee->first_name ?? '') . ' ' . ($employee->last_name ?? ''));
                                            $label = $fullName ?: $employee->email;
                                        @endphp
                                        <option value="{{ $employee->id }}" {{ in_array($employee->id, $selectedHandledByIds ?? [], false) ? 'selected' : '' }}>
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            @if($activeTab === 'inbound')
                                <div>
                                    <label class="form-label">{{ translate('Source') }}</label>
                                    <select name="source_ids[]" class="js-select form-select" multiple>
                                        @foreach($filterSources as $source)
                                            <option value="{{ $source->id }}" {{ in_array($source->id, $selectedSourceIds ?? [], false) ? 'selected' : '' }}>
                                                {{ $source->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">{{ translate('Ad_Source') }}</label>
                                    <select name="ad_source_ids[]" class="js-select form-select" multiple>
                                        @foreach($filterAdSources as $adSource)
                                            <option value="{{ $adSource->id }}" {{ in_array($adSource->id, $selectedAdSourceIds ?? [], false) ? 'selected' : '' }}>
                                                {{ $adSource->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                    </div>
                    <div class="report-filter-footer border-top bg-body p-3 flex-shrink-0">
                        <div class="d-flex gap-2">
                            <a href="{{ route('admin.lead.reports.index', $reportFilterResetParams) }}" class="btn btn--secondary flex-grow-1">{{ translate('Reset') }}</a>
                            <button type="submit" class="btn btn--primary flex-grow-1">{{ translate('Filter') }}</button>
                        </div>
                    </div>
                </form>
            </div>

            @if($activeTab === 'inbound')
                @php
                    $inboundReport = $inboundReport ?? 'general';
                    $inboundReportTabs = [
                        'general' => translate('General_Reports'),
                        'customer' => translate('Customer_Lead_Reports'),
                        'provider' => translate('Provider_Lead_Reports'),
                        'future_customer' => translate('Future_Customer_Lead_Reports'),
                        'invalid' => translate('Invalid_Lead_Reports'),
                    ];
                @endphp
                <ul class="nav nav--tabs mb-3">
                    @foreach($inboundReportTabs as $reportKey => $reportLabel)
                        <li class="nav-item">
                            <a class="nav-link {{ $inboundReport === $reportKey ? 'active' : '' }}"
                               href="{{ route('admin.lead.reports.index', array_merge($queryParams ?? ['tab' => 'inbound'], ['tab' => 'inbound', 'inbound_report' => $reportKey])) }}">
                                {{ $reportLabel }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if($activeTab === 'outbound')
                <div class="row gy-3 pt-2">
                    <div class="col-lg-3 col-sm-6">
                        <div class="card flex-row gap-4 p-30 flex-wrap align-items-center h-100">
                            <img width="35" class="avatar" src="{{ asset('assets/admin-module/img/icons/total_expense.png') }}" alt="">
                            <div>
                                <h2 class="fz-26">{{ $totalOutbound ?? 0 }}</h2>
                                <span class="fz-12">{{ translate('Total_Outbound_Enquiries_in_Range') }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-sm-6">
                        <div class="card flex-row gap-4 p-30 flex-wrap align-items-center h-100">
                            <img width="35" class="avatar" src="{{ asset('assets/admin-module/img/icons/total_expense.png') }}" alt="">
                            <div class="w-100">
                                <div class="fw-semibold mb-2">{{ translate('By_Channel') }}</div>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <tbody>
                                        @forelse(($outboundByChannel ?? []) as $row)
                                            <tr>
                                                <td>{{ $row['label'] }}</td>
                                                <td class="text-end">{{ $row['total'] }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="2" class="text-center text-muted py-2">{{ translate('Data_not_available') }}</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-sm-6">
                        <div class="card flex-row gap-4 p-30 flex-wrap align-items-center h-100">
                            <img width="35" class="avatar" src="{{ asset('assets/admin-module/img/icons/total_expense.png') }}" alt="">
                            <div class="w-100">
                                <div class="fw-semibold mb-2">{{ translate('By_User') }}</div>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <tbody>
                                        @forelse(($outboundByUser ?? []) as $row)
                                            <tr>
                                                <td>{{ $row['label'] }}</td>
                                                <td class="text-end">{{ $row['total'] }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="2" class="text-center text-muted py-2">{{ translate('Data_not_available') }}</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-sm-6">
                        <div class="card flex-row gap-4 p-30 flex-wrap align-items-center h-100">
                            <img width="35" class="avatar" src="{{ asset('assets/admin-module/img/icons/total_expense.png') }}" alt="">
                            <div class="w-100">
                                <div class="fw-semibold mb-2">{{ translate('By_Status') }}</div>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <tbody>
                                        @forelse(($outboundByStatus ?? []) as $row)
                                            <tr>
                                                <td>{{ $row['label'] }}</td>
                                                <td class="text-end">{{ $row['total'] }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="2" class="text-center text-muted py-2">{{ translate('Data_not_available') }}</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-body">
                        <h4 class="mb-3">{{ translate('Outbound_Reports') }}</h4>

                        <div class="row g-3">
                            <div class="col-lg-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="fw-semibold mb-2">{{ translate('Call_vs_Message') }}</div>
                                    <div id="outbound-channel-chart" style="min-height: 260px;"></div>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="fw-semibold mb-2">{{ translate('Status_wise') }}</div>
                                    <div id="outbound-status-chart" style="min-height: 260px;"></div>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="fw-semibold mb-2">{{ translate('Call_status_wise') }}</div>
                                    <div id="outbound-call-status-chart" style="min-height: 260px;"></div>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="fw-semibold mb-2">{{ translate('Message_status_wise') }}</div>
                                    <div id="outbound-message-status-chart" style="min-height: 260px;"></div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="border rounded p-3">
                                    <div class="fw-semibold mb-2">{{ translate('Users_wise_status') }}</div>
                                    <div id="outbound-user-status-chart" style="min-height: 340px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @else
            @php
                $inboundReport = $inboundReport ?? 'general';
            @endphp

            @if($inboundReport === 'customer' && !empty($customerLeadAnalytics))
                @include('leadmanagement::admin.reports.partials.customer-insights', [
                    'analytics' => $customerLeadAnalytics,
                    'customerStatusTab' => $customerStatusTab ?? 'overview',
                    'queryParams' => $queryParams ?? [],
                ])
            @endif

            @if($inboundReport === 'provider' && !empty($providerLeadAnalytics))
                @include('leadmanagement::admin.reports.partials.provider-insights', ['analytics' => $providerLeadAnalytics])
            @endif

            @if($inboundReport !== 'customer')
            <div class="row gy-3 pt-2">
                <div class="col-lg-4">
                    <div class="d-flex flex-column gap-3 h-100">
                        <div class="card flex-row gap-4 p-30 flex-wrap align-items-center">
                            <img width="35" class="avatar"
                                 src="{{ asset('assets/admin-module/img/icons/total_expense.png') }}" alt="">
                            <div>
                                <h2 class="fz-26">{{ $totalLeads ?? 0 }}</h2>
                                <span class="fz-12">{{ translate('Total_Leads_in_Range') }}</span>
                            </div>
                        </div>
                        <div class="card flex-row gap-4 p-30 flex-wrap align-items-center">
                            <img width="35" class="avatar"
                                 src="{{ asset('assets/admin-module/img/icons/commission_earning.png') }}" alt="">
                            <div>
                                <h2 class="fz-26">{{ $todayLeads ?? 0 }}</h2>
                                <span class="fz-12">{{ translate('Today_Leads') }}</span>
                            </div>
                        </div>
                        <div class="card flex-row gap-4 p-30 flex-wrap align-items-center">
                            <img width="35" class="avatar"
                                 src="{{ asset('assets/admin-module/img/icons/net_profit.png') }}" alt="">
                            <div>
                                <h2 class="fz-26">{{ $pendingFollowups ?? 0 }}</h2>
                                <span class="fz-12">{{ translate('Upcoming_or_Pending_Followups') }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card mb-3">
                        <div class="card-body ps-0">
                            <h4 class="ps-20">{{ translate('Lead_Volume_Over_Time') }}</h4>
                            <div id="lead-volume-chart"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row gy-3 pt-4">
                @if($inboundReport === 'general')
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-body ps-0">
                            <h4 class="ps-20">{{ translate('Lead_Type_Distribution') }}</h4>
                            <div id="lead-type-chart"></div>
                        </div>
                    </div>
                </div>
                @endif
                @if(in_array($inboundReport, ['general', 'customer', 'provider'], true))
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-body ps-0">
                            <h4 class="ps-20">{{ translate('Lead_Status_Open_vs_Closed') }}</h4>
                            <div id="lead-open-closed-chart"></div>
                        </div>
                    </div>
                </div>
                @endif
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-1">{{ translate('User_Wise_Leads') }}</h4>
                            <p class="text-muted fz-12 mb-3">{{ translate('User_Wise_Leads_help') }}</p>
                            <div id="lead-user-chart" style="min-height: 260px;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row gy-3 pt-4">
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-3">{{ translate('Source_Wise_Leads') }}</h4>
                            <div id="lead-source-chart" style="min-height: 260px;"></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-3">{{ translate('Ad_Source_Wise_Leads') }}</h4>
                            <div id="lead-ad-source-chart" style="min-height: 220px;"></div>
                            @php
                                $adSourceWiseVisible = collect($adSourceWise ?? [])->filter(function ($row) {
                                    $label = trim((string) ($row['label'] ?? ''));
                                    return ($row['total'] ?? 0) > 0
                                        && $label !== ''
                                        && $label !== '—'
                                        && $label !== 'No Ad Source';
                                })->values();
                            @endphp
                            @if($adSourceWiseVisible->isNotEmpty())
                                <div class="d-flex flex-column gap-2 mt-3 pt-3 border-top" style="max-height: 280px; overflow-y: auto;">
                                    @foreach($adSourceWiseVisible as $adRow)
                                        <div class="d-flex align-items-center gap-2">
                                            @if(!empty($adRow['image_url']))
                                                @if(!empty($adRow['view_ad_url']))
                                                    <a href="{{ $adRow['view_ad_url'] }}" target="_blank" rel="noopener" class="flex-shrink-0" title="{{ translate('View ad') }}">
                                                        <img src="{{ $adRow['image_url'] }}"
                                                             alt=""
                                                             class="rounded border"
                                                             style="width:40px;height:40px;object-fit:cover;display:block;"
                                                             loading="lazy"
                                                             onerror="this.style.display='none'">
                                                    </a>
                                                @else
                                                    <img src="{{ $adRow['image_url'] }}"
                                                         alt=""
                                                         class="rounded border flex-shrink-0"
                                                         style="width:40px;height:40px;object-fit:cover;display:block;"
                                                         loading="lazy"
                                                         onerror="this.style.display='none'">
                                                @endif
                                            @else
                                                <div class="rounded border flex-shrink-0 bg-light d-flex align-items-center justify-content-center text-muted"
                                                     style="width:40px;height:40px;font-size:0.65rem;">—</div>
                                            @endif
                                            <div class="min-w-0 flex-grow-1">
                                                <div class="small text-wrap" style="line-height:1.25;">{{ $adRow['label'] }}</div>
                                            </div>
                                            <span class="badge bg-primary flex-shrink-0">{{ (int) ($adRow['total'] ?? 0) }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            @if(in_array($inboundReport, ['general', 'customer', 'provider'], true))
            <div class="row gy-3 pt-4">
                @if(in_array($inboundReport, ['general', 'customer'], true))
                <div class="col-lg-{{ $inboundReport === 'general' ? '6' : '12' }}">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-3">{{ translate('Customer_Status_Summary') }}</h4>
                            <div id="customer-status-chart" style="min-height: 280px;"></div>
                        </div>
                    </div>
                </div>
                @endif
                @if(in_array($inboundReport, ['general', 'provider'], true))
                <div class="col-lg-{{ $inboundReport === 'general' ? '6' : '12' }}">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-3">{{ translate('Provider_Status_Summary') }}</h4>
                            <div id="provider-status-chart" style="min-height: 280px;"></div>
                        </div>
                    </div>
                </div>
                @endif
            </div>
            @endif

            @if(in_array($inboundReport, ['general', 'invalid', 'future_customer'], true))
            <div class="row gy-3 pt-4">
                @if(in_array($inboundReport, ['general', 'invalid'], true))
                <div class="col-lg-{{ in_array($inboundReport, ['general'], true) ? '6' : '12' }}">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-3">{{ translate('Invalid_Lead_Reasons') }}</h4>
                            @if($inboundReport === 'invalid')
                            <div id="invalid-reason-chart" style="min-height: 280px;" class="mb-3"></div>
                            @endif
                            <div class="table-responsive">
                                <table class="table align-middle">
                                    <thead>
                                    <tr>
                                        <th>{{ translate('Reason') }}</th>
                                        <th class="text-end">{{ translate('Leads') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @forelse($invalidReasonSummary as $row)
                                        <tr>
                                            <td>{{ $row['name'] }}</td>
                                            <td class="text-end">{{ $row['total'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="2" class="text-center py-3">{{ translate('Data_not_available') }}</td>
                                        </tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                @endif
                @if(in_array($inboundReport, ['general', 'future_customer'], true))
                <div class="col-lg-{{ in_array($inboundReport, ['general'], true) ? '6' : '12' }}">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-3">{{ translate('Future_Customer_Reasons') }}</h4>
                            @if($inboundReport === 'future_customer')
                            <div id="future-customer-reason-chart" style="min-height: 280px;" class="mb-3"></div>
                            @endif
                            <div class="table-responsive">
                                <table class="table align-middle">
                                    <thead>
                                    <tr>
                                        <th>{{ translate('Reason') }}</th>
                                        <th class="text-end">{{ translate('Leads') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @forelse($futureCustomerReasonSummary as $row)
                                        <tr>
                                            <td>{{ $row['name'] }}</td>
                                            <td class="text-end">{{ $row['total'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="2" class="text-center py-3">{{ translate('Data_not_available') }}</td>
                                        </tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                @endif
            </div>
            @endif

            <div class="card mt-4">
                <div class="card-body">
                    <h4 class="mb-3">
                        @switch($inboundReport)
                            @case('customer') {{ translate('Customer_Lead_Reports') }} @break
                            @case('provider') {{ translate('Provider_Lead_Reports') }} @break
                            @case('future_customer') {{ translate('Future_Customer_Lead_Reports') }} @break
                            @case('invalid') {{ translate('Invalid_Lead_Reports') }} @break
                            @default {{ translate('General_Reports') }}
                        @endswitch
                        — {{ translate('Leads') }}
                    </h4>
                    <div class="data-table-top d-flex flex-wrap gap-10 justify-content-between mb-3">
                        <div></div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="dropdown">
                                <button type="button"
                                        class="btn btn--secondary text-capitalize dropdown-toggle"
                                        data-bs-toggle="dropdown">
                                    <span class="material-icons">file_download</span> {{ translate('download') }}
                                </button>
                                <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
                                    <li>
                                        <a class="dropdown-item"
                                           href="{{ route('admin.lead.reports.download') . '?' . http_build_query($queryParams) }}">
                                            {{ translate('Excel') }}
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="text-nowrap">
                            <tr>
                                <th>{{ translate('ID') }}</th>
                                <th>{{ translate('Name') }}</th>
                                <th>{{ translate('Phone') }}</th>
                                @if($inboundReport === 'general')
                                <th>{{ translate('Lead_Type') }}</th>
                                @endif
                                <th>{{ translate('Source') }}</th>
                                <th>{{ translate('Ad_Source') }}</th>
                                <th>{{ translate('Recieved_On') }}</th>
                                <th>{{ translate('Followup_On') }}</th>
                                <th>{{ translate('Handled_By') }}</th>
                                <th>{{ translate('Created_By') }}</th>
                                <th>{{ translate('Remarks') }}</th>
                                @if(in_array($inboundReport, ['general', 'customer'], true))
                                <th>{{ translate('Customer_Status') }}</th>
                                @endif
                                @if(in_array($inboundReport, ['general', 'provider'], true))
                                <th>{{ translate('Provider_Status') }}</th>
                                @endif
                                @if(in_array($inboundReport, ['general', 'invalid'], true))
                                <th>{{ translate('Invalid_Reason') }}</th>
                                @endif
                                @if(in_array($inboundReport, ['general', 'future_customer'], true))
                                <th>{{ translate('Future_Customer_Reason') }}</th>
                                @endif
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($leads as $lead)
                                <tr>
                                    <td>{{ $lead->id }}</td>
                                    <td>{{ $lead->name ?? '—' }}</td>
                                    <td>@include('leadmanagement::admin.leads.partials._phone-display', ['phone' => $lead->phone_number])</td>
                                    @if($inboundReport === 'general')
                                    <td>
                                        @php
                                            $type = $lead->lead_type;
                                            $label = \Modules\LeadManagement\Entities\Lead::leadTypes()[$type] ?? $type;
                                        @endphp
                                        {{ $label }}
                                    </td>
                                    @endif
                                    <td>{{ $lead->source?->name ?? '—' }}</td>
                                    <td>{{ $lead->adSource?->name ?? '—' }}</td>
                                    <td>{{ $lead->date_time_of_lead_received?->format('d F Y h:i a') ?? '—' }}</td>
                                    <td>{{ $lead->next_followup_at?->format('d F Y h:i a') ?? '—' }}</td>
                                    <td>
                                        @php
                                            $handledBy = $lead->handled_by;
                                            $isHumanAssignee = \Modules\LeadManagement\Entities\Lead::assigneeIsHuman($handledBy);
                                        @endphp
                                        @if(!$isHumanAssignee)
                                            {{ translate('Unassigned') }}
                                        @elseif(isset($handledByNames[$handledBy]))
                                            {{ $handledByNames[$handledBy] }}
                                        @else
                                            {{ $handledBy }}
                                        @endif
                                    </td>
                                    <td>
                                        @if($lead->createdBy)
                                            @php
                                                $creator = $lead->createdBy;
                                                $fullName = trim(($creator->first_name ?? '') . ' ' . ($creator->last_name ?? ''));
                                            @endphp
                                            {{ $fullName ?: $creator->email }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>{{ $lead->remarks ?: '—' }}</td>
                                    @if(in_array($inboundReport, ['general', 'customer'], true))
                                    <td>{{ $customerStatusByLead[$lead->id] ?? '—' }}</td>
                                    @endif
                                    @if(in_array($inboundReport, ['general', 'provider'], true))
                                    <td>{{ $providerStatusByLead[$lead->id] ?? '—' }}</td>
                                    @endif
                                    @if(in_array($inboundReport, ['general', 'invalid'], true))
                                    <td>{{ $invalidReasonByLead[$lead->id] ?? '—' }}</td>
                                    @endif
                                    @if(in_array($inboundReport, ['general', 'future_customer'], true))
                                    <td>{{ $futureCustomerReasonByLead[$lead->id] ?? '—' }}</td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="20" class="text-center py-4">{{ translate('No_leads_found') }}</td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-end mt-3">
                        {{ $leads->links() }}
                    </div>
                </div>
            </div>
            @endif
            @endif
        </div>
    </div>

    @if(($tab ?? 'inbound') === 'inbound')
        @include('leadmanagement::admin.reports.partials._lead-chart-drilldown-modal')
    @endif
@endsection

@push('script')
    @if(in_array(($tab ?? 'inbound'), ['inbound', 'outbound'], true))
        <script src="{{ asset('assets/admin-module/plugins/apex/apexcharts.min.js') }}"></script>
        @include('adminmodule::admin.report.partials._report-chart-drilldown-utils')
    @endif
    <script>
        "use strict";

        $(document).ready(function () {
            $('.js-select').select2({
                width: '100%',
                placeholder: "{{ translate('All') }}",
                allowClear: true
            });
        });

        @if(($tab ?? 'inbound') === 'outbound')
        (function () {
            const channelLabels = {!! json_encode(array_column($outboundByChannel ?? [], 'label')) !!};
            const channelValues = {!! json_encode(array_column($outboundByChannel ?? [], 'total')) !!};

            const statusLabels = {!! json_encode($outboundStatusLabels ?? []) !!};
            const statusValues = {!! json_encode(array_column($outboundByStatus ?? [], 'total')) !!};

            const callStatusValues = {!! json_encode($outboundCallStatusCounts ?? []) !!};
            const messageStatusValues = {!! json_encode($outboundMessageStatusCounts ?? []) !!};

            const userCategories = {!! json_encode($outboundUserCategories ?? []) !!};
            const userStatusSeries = {!! json_encode($outboundUserStatusSeries ?? []) !!};

            // 1) Call vs Message
            (function () {
                const el = document.querySelector('#outbound-channel-chart');
                if (!el) return;
                const options = {
                    series: channelValues,
                    chart: { type: 'donut', height: 260 },
                    labels: channelLabels.map(function (l, i) { return (l || '—') + ' (' + (channelValues[i] ?? 0) + ')'; }),
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false }
                };
                new ApexCharts(el, options).render();
            })();

            // 2) Status wise
            (function () {
                const el = document.querySelector('#outbound-status-chart');
                if (!el) return;
                const labels = statusLabels.map(function (l, i) { return (l || '—') + ' (' + (statusValues[i] ?? 0) + ')'; });
                const options = {
                    series: statusValues,
                    chart: { type: 'pie', height: 260 },
                    labels: labels,
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false }
                };
                new ApexCharts(el, options).render();
            })();

            // 3) Calls status wise
            (function () {
                const el = document.querySelector('#outbound-call-status-chart');
                if (!el) return;
                const options = {
                    series: [{ name: "{{ translate('Calls') }}", data: callStatusValues }],
                    chart: { type: 'bar', height: 260, toolbar: { show: false } },
                    plotOptions: { bar: { horizontal: true, barHeight: '70%' } },
                    xaxis: { categories: statusLabels, labels: { style: { fontSize: '11px' } } },
                    yaxis: { labels: { style: { fontSize: '11px' } } },
                    colors: ['#4E73DF'],
                    dataLabels: { enabled: true }
                };
                new ApexCharts(el, options).render();
            })();

            // 4) Messages status wise
            (function () {
                const el = document.querySelector('#outbound-message-status-chart');
                if (!el) return;
                const options = {
                    series: [{ name: "{{ translate('Messages') }}", data: messageStatusValues }],
                    chart: { type: 'bar', height: 260, toolbar: { show: false } },
                    plotOptions: { bar: { horizontal: true, barHeight: '70%' } },
                    xaxis: { categories: statusLabels, labels: { style: { fontSize: '11px' } } },
                    yaxis: { labels: { style: { fontSize: '11px' } } },
                    colors: ['#1CC88A'],
                    dataLabels: { enabled: true }
                };
                new ApexCharts(el, options).render();
            })();

            // 5) Users wise status (stacked)
            (function () {
                const el = document.querySelector('#outbound-user-status-chart');
                if (!el) return;
                const options = {
                    series: userStatusSeries,
                    chart: { type: 'bar', height: 340, stacked: true, toolbar: { show: true } },
                    plotOptions: { bar: { horizontal: true, barHeight: '70%' } },
                    xaxis: { categories: userCategories, labels: { style: { fontSize: '11px' } } },
                    yaxis: { labels: { style: { fontSize: '11px' } } },
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                    tooltip: { shared: true, intersect: false }
                };
                new ApexCharts(el, options).render();
            })();
        })();
        @elseif(($tab ?? 'inbound') === 'inbound')
        (function () {
            const volumeOptions = {
                series: [
                    {
                        name: "{{ translate('Leads') }}",
                        data: {!! json_encode($leadsPerDay) !!}
                    }
                ],
                chart: {
                    height: 290,
                    type: 'line',
                    toolbar: {
                        show: true
                    }
                },
                colors: ['#6F8AED'],
                dataLabels: {
                    enabled: true,
                },
                stroke: {
                    curve: 'smooth',
                },
                grid: {
                    xaxis: { lines: { show: true } },
                    yaxis: { lines: { show: true } },
                    borderColor: '#CAD2FF',
                    strokeDashArray: 5,
                },
                markers: {
                    size: 1
                },
                xaxis: {
                    categories: {!! json_encode($timeline) !!}
                },
                legend: {
                    position: 'top',
                    horizontalAlign: 'center',
                },
            };
            const volumeChartEl = document.querySelector('#lead-volume-chart');
            if (volumeChartEl) {
                const chart = new ApexCharts(volumeChartEl, volumeOptions);
                chart.render();
            }

            const typeLabels = [];
            const typeValues = [];
            @foreach(\Modules\LeadManagement\Entities\Lead::leadTypes() as $value => $label)
                (function () {
                    const v = {{ (int) ($leadsByType[$value] ?? 0) }};
                    typeValues.push(v);
                    typeLabels.push("{{ translate($label) }} (" + v + ")");
                })();
            @endforeach

            const typeOptions = {
                series: typeValues,
                chart: {
                    type: 'donut',
                    height: 280
                },
                labels: typeLabels,
                legend: {
                    position: 'left',
                    horizontalAlign: 'left',
                    fontSize: '11px',
                }
            };
            const typeChartEl = document.querySelector('#lead-type-chart');
            if (typeChartEl) {
                const chart2 = new ApexCharts(typeChartEl, typeOptions);
                chart2.render();
            }

            // Open vs Closed leads (donut)
            (function () {
                const el = document.querySelector('#lead-open-closed-chart');
                if (!el) return;
                const values = {!! json_encode($inboundOpenClosedValues ?? [0, 0]) !!};
                const labelsRaw = {!! json_encode($inboundOpenClosedLabels ?? ['Open', 'Closed']) !!};
                const labels = labelsRaw.map(function (l, i) {
                    return (l || '—') + ' (' + (values[i] ?? 0) + ')';
                });
                const options = {
                    series: values,
                    chart: { type: 'donut', height: 280 },
                    labels: labels,
                    colors: ['#e74a3b', '#1cc88a'],
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                };
                new ApexCharts(el, options).render();
            })();

            // User wise leads (horizontal bar — categories on xaxis for horizontal layout)
            (function () {
                const leadsLabel = @json(translate('Leads'));
                const userLabels = {!! json_encode(array_column($userWise ?? [], 'label')) !!};
                const values = {!! json_encode(array_column($userWise ?? [], 'total')) !!};
                const el = document.querySelector('#lead-user-chart');
                if (!el) return;
                if (!userLabels.length) {
                    el.innerHTML = '<p class="text-muted fz-12 text-center py-4 mb-0">' + @json(translate('No_data_found')) + '</p>';
                    return;
                }
                const chartHeight = Math.max(260, userLabels.length * 44);
                const options = {
                    series: [{ name: "{{ translate('Leads') }}", data: values }],
                    chart: { type: 'bar', height: chartHeight, toolbar: { show: false } },
                    plotOptions: {
                        bar: {
                            horizontal: true,
                            barHeight: '65%',
                            dataLabels: { position: 'right' },
                        },
                    },
                    xaxis: {
                        categories: userLabels,
                        title: {
                            text: "{{ translate('Leads') }}",
                            style: { fontSize: '12px', fontWeight: 500 },
                        },
                        labels: { style: { fontSize: '11px' } },
                    },
                    yaxis: {
                        labels: {
                            style: { fontSize: '12px' },
                            maxWidth: 220,
                        },
                    },
                    colors: ['#6F8AED'],
                    dataLabels: {
                        enabled: true,
                        formatter: function (val) { return val; },
                        style: { fontSize: '11px' },
                    },
                    tooltip: {
                        y: {
                            formatter: function (val, opts) {
                                const name = userLabels[opts.dataPointIndex] || '—';
                                return name + ': ' + val + ' ' + leadsLabel;
                            },
                        },
                    },
                    legend: { show: false },
                };
                new ApexCharts(el, options).render();
            })();

            // Source wise leads (donut)
            (function () {
                const baseLabels = {!! json_encode(array_column($sourceWise, 'label')) !!};
                const values = {!! json_encode(array_column($sourceWise, 'total')) !!};
                const labels = baseLabels.map(function (name, index) {
                    const v = values[index] ?? 0;
                    return (name || '—') + ' (' + v + ')';
                });
                const el = document.querySelector('#lead-source-chart');
                if (!el) return;
                const options = {
                    series: values,
                    chart: { type: 'donut', height: 260 },
                    labels: labels,
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                };
                new ApexCharts(el, options).render();
            })();

            // Ad Source wise leads (donut) — CTWA creatives + CRM Ad Source; hide empty "No Ad Source" from chart
            (function () {
                const rawLabels = @json(array_column($adSourceWise ?? [], 'label'));
                const rawValues = @json(array_column($adSourceWise ?? [], 'total'));
                const baseLabels = [];
                const values = [];
                rawLabels.forEach(function (name, index) {
                    const label = (name || '').trim();
                    const v = rawValues[index] ?? 0;
                    if (!v || label === '' || label === '—' || label === 'No Ad Source') {
                        return;
                    }
                    baseLabels.push(label);
                    values.push(v);
                });
                const labels = baseLabels.map(function (name, index) {
                    const v = values[index] ?? 0;
                    return name + ' (' + v + ')';
                });
                const el = document.querySelector('#lead-ad-source-chart');
                if (!el) return;
                if (!values.length) {
                    el.innerHTML = '<div class="text-muted small py-5 text-center">No ad source data in this range</div>';
                    return;
                }
                const options = {
                    series: values,
                    chart: { type: 'donut', height: 260 },
                    labels: labels,
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                };
                new ApexCharts(el, options).render();
            })();

            // Customer status summary (pie)
            (function () {
                const baseLabels = {!! json_encode(array_column($customerStatusSummary, 'name')) !!};
                const values = {!! json_encode(array_column($customerStatusSummary, 'total')) !!};
                const labels = baseLabels.map(function (name, index) {
                    const v = values[index] ?? 0;
                    return (name || '—') + ' (' + v + ')';
                });
                const el = document.querySelector('#customer-status-chart');
                if (!el) return;
                const options = {
                    series: values,
                    chart: { type: 'pie', height: 280 },
                    labels: labels,
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                };
                new ApexCharts(el, options).render();
            })();

            // Provider status summary (pie)
            (function () {
                const baseLabels = {!! json_encode(array_column($providerStatusSummary, 'name')) !!};
                const values = {!! json_encode(array_column($providerStatusSummary, 'total')) !!};
                const labels = baseLabels.map(function (name, index) {
                    const v = values[index] ?? 0;
                    return (name || '—') + ' (' + v + ')';
                });
                const el = document.querySelector('#provider-status-chart');
                if (!el) return;
                const options = {
                    series: values,
                    chart: { type: 'pie', height: 280 },
                    labels: labels,
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                };
                new ApexCharts(el, options).render();
            })();

            // Invalid reason summary (donut)
            (function () {
                const el = document.querySelector('#invalid-reason-chart');
                if (!el) return;
                const baseLabels = {!! json_encode(array_column($invalidReasonSummary ?? [], 'name')) !!};
                const values = {!! json_encode(array_column($invalidReasonSummary ?? [], 'total')) !!};
                const labels = baseLabels.map(function (name, index) {
                    const v = values[index] ?? 0;
                    return (name || '—') + ' (' + v + ')';
                });
                new ApexCharts(el, {
                    series: values,
                    chart: { type: 'donut', height: 280 },
                    labels: labels,
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                }).render();
            })();

            // Future customer reason summary (donut)
            (function () {
                const el = document.querySelector('#future-customer-reason-chart');
                if (!el) return;
                const baseLabels = {!! json_encode(array_column($futureCustomerReasonSummary ?? [], 'name')) !!};
                const values = {!! json_encode(array_column($futureCustomerReasonSummary ?? [], 'total')) !!};
                const labels = baseLabels.map(function (name, index) {
                    const v = values[index] ?? 0;
                    return (name || '—') + ' (' + v + ')';
                });
                new ApexCharts(el, {
                    series: values,
                    chart: { type: 'donut', height: 280 },
                    labels: labels,
                    legend: { position: 'left', horizontalAlign: 'left', fontSize: '11px' },
                    dataLabels: { enabled: false },
                }).render();
            })();

            @include('leadmanagement::admin.reports.partials.customer-insights-charts', [
                'customerLeadAnalytics' => $customerLeadAnalytics ?? null,
                'customerStatusTab' => $customerStatusTab ?? 'overview',
            ])
            @include('leadmanagement::admin.reports.partials.provider-insights-charts')
        })();
        @endif

        (function ($) {
            function cleanupReportFilterBackdrop() {
                document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop')
                    .forEach(function (el) { el.remove(); });
                document.body.classList.remove('modal-open', 'offcanvas-backdrop');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            }

            function closeReportFilterDrawer() {
                var drawerEl = document.getElementById('reportFilterDrawer');
                if (!drawerEl) {
                    return;
                }
                $('#reportFilterDrawer .select2-hidden-accessible').each(function () {
                    var $el = $(this);
                    if ($el.data('select2')) {
                        $el.select2('close');
                    }
                });
                var bs = bootstrap.Offcanvas.getInstance(drawerEl);
                if (bs) {
                    bs.hide();
                } else {
                    cleanupReportFilterBackdrop();
                }
            }

            $(document).on('submit', '#report-filter-form', function () {
                closeReportFilterDrawer();
            });

            var reportFilterDrawerEl = document.getElementById('reportFilterDrawer');
            if (reportFilterDrawerEl) {
                reportFilterDrawerEl.addEventListener('shown.bs.offcanvas', function () {
                    if (typeof window.initAdminPageSelect2 === 'function') {
                        window.initAdminPageSelect2(this, { force: true, includeSingle: true });
                    }
                });
                reportFilterDrawerEl.addEventListener('hidden.bs.offcanvas', cleanupReportFilterBackdrop);
            }
        })(jQuery);
    </script>
@endpush

