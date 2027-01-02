<div class="top-nav-item">
    <a href="{{ route('admin.ai-manager.daily-report') }}"
       class="top-nav-trigger {{ request()->is('admin/ai-manager/daily-report*') ? 'active-menu' : '' }}"
       @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
        @include('adminmodule::layouts.partials.top-nav._employee-nav-icon', ['icon' => 'assignment_turned_in'])
        @include('adminmodule::layouts.partials.top-nav._employee-nav-label', [
            'label' => 'Daily AI Report',
        ])
    </a>
</div>
