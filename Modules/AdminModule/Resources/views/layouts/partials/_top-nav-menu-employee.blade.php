@if(admin_workspace() === 'operations')
    @include('adminmodule::layouts.partials.top-nav.group-employee-dashboard')
    @include('adminmodule::layouts.partials.top-nav.group-employee-leads')
    @include('adminmodule::layouts.partials.top-nav.group-calls')
    @include('adminmodule::layouts.partials.top-nav.group-hunting-board')
    @include('adminmodule::layouts.partials.top-nav.group-employee-bookings')
    @include('adminmodule::layouts.partials.top-nav.group-payments')
    @include('adminmodule::layouts.partials.top-nav.group-open-work')
    @include('adminmodule::layouts.partials.top-nav.group-employee-task-board')
    @include('adminmodule::layouts.partials.top-nav.group-employee-progress-report')
    @include('adminmodule::layouts.partials.top-nav.group-employee-customers')
    @include('adminmodule::layouts.partials.top-nav.group-employee-providers')
    @include('adminmodule::layouts.partials.top-nav.group-employee-catalog')
@endif

@if(admin_workspace() === 'hr')
    @include('adminmodule::layouts.partials.top-nav.group-hr-dashboard')
    @include('adminmodule::layouts.partials.top-nav.group-people-workspace')
    @include('adminmodule::layouts.partials.top-nav.group-people-approvals')
    @include('adminmodule::layouts.partials.top-nav.group-people-hr')
    @include('adminmodule::layouts.partials.top-nav.group-people-staff')
    @include('adminmodule::layouts.partials.top-nav.group-daily-ai-report')
@endif

@if(admin_workspace() === 'training')
    @include('adminmodule::layouts.partials.top-nav.group-training-dashboard')
    @include('adminmodule::layouts.partials.top-nav.group-training-programs')
    @include('adminmodule::layouts.partials.top-nav.group-employee-process-guides')
    @include('adminmodule::layouts.partials.top-nav.group-daily-ai-report')
@endif

@if(admin_workspace() === 'marketing')
    @include('adminmodule::layouts.partials.top-nav.group-marketing-home')
    @include('adminmodule::layouts.partials.top-nav.group-daily-ai-report')
@endif

@if(admin_workspace() === 'settings')
    @include('adminmodule::layouts.partials.top-nav.group-settings-home')
    @include('adminmodule::layouts.partials.top-nav.group-daily-ai-report')
@endif

@if(admin_workspace() === 'accounts')
    @include('adminmodule::layouts.partials.top-nav.group-accounts-pay')
    @include('adminmodule::layouts.partials.top-nav.group-employee-finance')
    @include('adminmodule::layouts.partials.top-nav.group-daily-ai-report')
@endif
