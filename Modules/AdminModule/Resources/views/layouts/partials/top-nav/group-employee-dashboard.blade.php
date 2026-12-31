@php
    $workActive = request()->is('admin/dashboard') && ! request()->is('admin/dashboard/*');
    $scoreActive = request()->is('admin/dashboard/score');
    $groupActive = $workActive || $scoreActive;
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
            'label' => translate('dashboard'),
            'active' => $workActive,
        ])
        @include('adminmodule::layouts.partials.top-nav._link', [
            'href' => route('admin.dashboard.score'),
            'label' => translate('Score'),
            'active' => $scoreActive,
        ])
    </div>
</div>
