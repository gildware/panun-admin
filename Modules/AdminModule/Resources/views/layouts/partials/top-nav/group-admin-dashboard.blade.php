@php
    $workActive = request()->is('admin/dashboard') && ! request()->is('admin/dashboard/*');
    $operationsActive = request()->is('admin/dashboard/operations');
    $scoreActive = request()->is('admin/dashboard/score');
    $shiftRosterActive = request()->is('admin/staff-activity/shifts*');
    $shiftBoardActive = request()->is('admin/staff-activity*') && ! $shiftRosterActive;
    $groupActive = $workActive || $operationsActive || $scoreActive || $shiftBoardActive || $shiftRosterActive;
@endphp
<div class="top-nav-item">
    <button type="button" class="top-nav-trigger {{ $groupActive ? 'is-active' : '' }}">
        @include('adminmodule::layouts.partials.top-nav._employee-nav-icon', ['icon' => 'dashboard'])
        @include('adminmodule::layouts.partials.top-nav._employee-nav-label', [
            'label' => translate('dashboard'),
        ])
        <span class="material-icons expand-more-icon">expand_more</span>
    </button>
    <div class="top-nav-dropdown top-nav-dropdown--menu">
        @include('adminmodule::layouts.partials.top-nav._link', [
            'href' => route('admin.dashboard'),
            'label' => translate('Work'),
            'active' => $workActive,
        ])
        @include('adminmodule::layouts.partials.top-nav._link', [
            'href' => route('admin.dashboard.operations'),
            'label' => translate('Operations'),
            'active' => $operationsActive,
        ])
        @include('adminmodule::layouts.partials.top-nav._link', [
            'href' => route('admin.dashboard.score'),
            'label' => translate('Score'),
            'active' => $scoreActive,
        ])
        @include('adminmodule::layouts.partials.top-nav._link', [
            'href' => route('admin.staff-activity.index'),
            'label' => 'Live Shift Board',
            'active' => $shiftBoardActive,
        ])
        @include('adminmodule::layouts.partials.top-nav._link', [
            'href' => route('admin.staff-activity.shifts'),
            'label' => 'Shift Roster',
            'active' => $shiftRosterActive,
        ])
    </div>
</div>
