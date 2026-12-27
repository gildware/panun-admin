<div class="top-nav-item">
    <a href="{{ route('admin.people.index') }}"
       class="top-nav-trigger {{ request()->is('admin/people') || request()->is('admin/people/team*') ? 'active-menu' : '' }}"
       @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
        @include('adminmodule::layouts.partials.top-nav._employee-nav-icon', ['icon' => 'badge'])
        @include('adminmodule::layouts.partials.top-nav._employee-nav-label', [
            'label' => 'Workspace',
        ])
    </a>
</div>
@php
    $navUser = auth()->user();
    $canManageShifts = $navUser && (
        $navUser->user_type === 'super-admin'
        || is_team_lead()
        || (\Illuminate\Support\Facades\Schema::hasTable('people_profiles') && app(\Modules\AdminModule\Services\PeopleWorkspace::class)->canReviewApprovals($navUser))
    );
@endphp
@if($navUser)
<div class="top-nav-item">
    <a href="{{ route('admin.staff-activity.shifts') }}"
       class="top-nav-trigger {{ request()->is('admin/staff-activity/shifts*') ? 'active-menu' : '' }}"
       @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
        @include('adminmodule::layouts.partials.top-nav._employee-nav-icon', ['icon' => 'calendar_month'])
        @include('adminmodule::layouts.partials.top-nav._employee-nav-label', [
            'label' => 'Shift Roster',
        ])
    </a>
</div>
<div class="top-nav-item">
    <a href="{{ $canManageShifts ? route('admin.staff-activity.index') : route('admin.staff-activity.timeline', ['user' => (string) $navUser->id]) }}"
       class="top-nav-trigger {{ request()->is('admin/staff-activity*') && ! request()->is('admin/staff-activity/shifts*') ? 'active-menu' : '' }}"
       @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
        @include('adminmodule::layouts.partials.top-nav._employee-nav-icon', ['icon' => $canManageShifts ? 'schedule' : 'timeline'])
        @include('adminmodule::layouts.partials.top-nav._employee-nav-label', [
            'label' => $canManageShifts ? 'Shift & Activity' : 'My Timeline',
        ])
    </a>
</div>
@endif
