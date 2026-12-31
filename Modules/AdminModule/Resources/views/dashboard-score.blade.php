@extends('adminmodule::layouts.new-master')

@section('title', translate('Score'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/employee-dashboard.css') }}?v=2026122626">
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/employee-progress-premium.css') }}?v=2026101512">
    @include('adminmodule::partials._dashboard-work-widget-styles')
@endpush

@section('content')
    @can('dashboard')
    <div class="main-content emp-dash {{ ($isEmployeeScore ?? false) ? 'emp-dash--employee' : 'emp-dash--admin' }}">
        <div class="container-fluid">
            @if(! ($isEmployeeScore ?? false))
                <div class="emp-dash-topbar">
                    @include('adminmodule::partials._admin-dashboard-switcher', ['active' => 'score'])
                    @include('adminmodule::partials._admin-dashboard-employee-filter', [
                        'dashboardEmployees' => $dashboardEmployees ?? [],
                        'defaultDashboardScope' => $defaultDashboardScope ?? '__all__',
                    ])
                </div>
            @endif

            @if($isEmployeeScore ?? false)
                @php
                    $monthly = $employeeData['monthly'] ?? [];
                    $todayDone = $employeeData['today_done'] ?? [];
                @endphp
                <div id="section-progress">
                    @include('adminmodule::partials._employee-progress', [
                        'todayDone' => $todayDone,
                        'monthly' => $monthly,
                        'qualityStatsDaily' => $employeeData['quality_stats_daily'] ?? [],
                        'qualityStatsMonthly' => $employeeData['quality_stats_monthly'] ?? ($monthly['quality_stats'] ?? []),
                        'leaderboard' => $employeeData['leaderboard'] ?? [],
                        'teamRankRowsDaily' => $employeeData['team_rank_rows_daily'] ?? ($employeeData['team_rank_rows'] ?? []),
                        'teamRankRowsMonthly' => $employeeData['team_rank_rows_monthly'] ?? ($employeeData['team_rank_rows'] ?? []),
                        'rankMarksChart' => $employeeData['rank_marks_chart'] ?? [],
                        'progressScopeId' => 'self',
                        'highlightEmployeeId' => $employeeData['highlight_employee_id'] ?? (string) ($employeeData['user']->id ?? ''),
                        'progressLayout' => 'employee',
                    ])
                </div>
            @else
                @include('adminmodule::partials._admin-team-progress-deferred')
            @endif
        </div>
    </div>
    @include('adminmodule::partials._employee-progress-info-assets')
    @else
        <div class="main-content">
            <div class="container-fluid">
                <div class="card">
                    <div class="card-body dashboard-empty d-center">
                        <div class="text-center">
                            <img src="{{ asset('/assets/empty-dashboard.png') }}" alt="">
                            <h3 class="p-2 mt-3">{{ translate('Welcome to') }} {{ business_config('business_name', 'business_information')?->live_values }}</h3>
                            <p>{{ translate('Get started by using the left menu to manage your tasks and tools.') }}</p>
                            <h6>{{ translate('Happy working') }}!</h6>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endsection

@can('dashboard')
@push('script')
    @if($isEmployeeScore ?? false)
        <script src="{{ asset('assets/admin-module/plugins/apex/apexcharts.min.js') }}"></script>
        <script src="{{ asset('assets/admin-module/js/employee-dashboard-charts.js') }}?v=20261231score1"></script>
        <script>
            'use strict';

            document.addEventListener('click', function (event) {
                var btn = event.target.closest('.progress-tab, .tab-btn, .tab-btn-light');
                if (! btn) {
                    return;
                }

                var group = btn.closest('[data-tabs]');
                if (! group) {
                    return;
                }

                var container = group.closest('.card, .progress-card, .progress-shell');
                if (! container) {
                    return;
                }

                var tab = btn.getAttribute('data-tab');
                group.querySelectorAll('.progress-tab, .tab-btn, .tab-btn-light').forEach(function (b) {
                    b.classList.toggle('active', b === btn);
                });
                container.querySelectorAll('[data-panel]').forEach(function (panel) {
                    panel.classList.toggle('active', panel.getAttribute('data-panel') === tab);
                });
                if (tab === 'ranking-monthly' && window.PanunDashboardCharts && window.PanunDashboardCharts.refreshVisible) {
                    window.PanunDashboardCharts.refreshVisible(container);
                }
            });

            if (window.PanunDashboardCharts && window.PanunDashboardCharts.init) {
                window.PanunDashboardCharts.init();
            }
            if (window.PanunDashboardCharts && window.PanunDashboardCharts.reloadVisibleScopeChart) {
                var chart = document.querySelector('.js-rank-marks-chart');
                var scopeValue = chart ? (chart.getAttribute('data-employee-scope') || '') : '';
                window.PanunDashboardCharts.reloadVisibleScopeChart(scopeValue, true);
            } else if (window.PanunDashboardCharts && window.PanunDashboardCharts.refreshVisible) {
                window.PanunDashboardCharts.refreshVisible(document);
            }
        </script>
    @else
        @include('adminmodule::partials._admin-team-progress-scripts')
    @endif
@endpush
@endcan
