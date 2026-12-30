@php
    $dashboardEmployees = $dashboardEmployees ?? [];
    $defaultDashboardScope = $defaultDashboardScope ?? '__all__';
@endphp
@if($dashboardEmployees !== [])
    <div class="emp-dash-employee-filter">
        <label class="visually-hidden" for="dashboard-employee-select">{{ translate('Select_employee') }}</label>
        <select id="dashboard-employee-select"
                class="form-select form-select-sm js-dashboard-employee-select js-select"
                data-default-scope="{{ $defaultDashboardScope }}">
            <option value="__all__" selected>{{ translate('All') }}</option>
            @foreach($dashboardEmployees as $employee)
                <option value="{{ $employee['id'] }}">{{ $employee['name'] }}</option>
            @endforeach
        </select>
    </div>
@endif
