@php
    $logoPlaceholder = admin_nav_placeholder('logo');
    $logo = admin_nav_image_src(
        getBusinessSettingsImageFullPath(key: 'business_logo', settingType: 'business_information', path: 'business/', defaultPath: 'assets/admin-module/img/placeholder.png'),
        'logo'
    );
    $profilePlaceholder = admin_nav_placeholder('profile');
    $profileImage = admin_nav_image_src(auth()->user()?->profile_image_full_path, 'profile');
    $profileName = trim((auth()->user()?->first_name ?? '') . ' ' . (auth()->user()?->last_name ?? ''));
    if ($profileName === '') {
        $profileName = auth()->user()?->email ?? translate('profile');
    }
    $headerPresenceService = app(\Modules\AdminModule\Services\StaffPresenceService::class);
    $currentHeaderPresenceTimer = $headerPresenceService->currentUserPresenceTimerData(auth()->user());
    $currentHeaderPresence = $currentHeaderPresenceTimer['presence_status'];
    $currentHeaderPresenceLabel = $currentHeaderPresenceTimer['presence_label'] ?? $headerPresenceService->contextualStatusLabel(auth()->user(), $currentHeaderPresence);
    $currentHeaderPresencePill = $headerPresenceService->contextualPillClass(auth()->user(), $currentHeaderPresence);
    $currentHeaderOffShift = ! empty($currentHeaderPresenceTimer['is_off_shift']);
    $currentHeaderPresenceElapsed = (int) ($currentHeaderPresenceTimer['period_elapsed_seconds'] ?? 0);
    $currentHeaderPresenceExpected = $currentHeaderPresenceTimer['expected_minutes'] ?? null;
    $currentHeaderPresenceOverdue = $currentHeaderPresenceExpected && $currentHeaderPresenceElapsed > ($currentHeaderPresenceExpected * 60);
    $currentHeaderPresenceExpectedLabel = $currentHeaderPresenceExpected
        ? ($currentHeaderPresenceExpected >= 60
            ? intdiv((int) $currentHeaderPresenceExpected, 60) . 'h' . (((int) $currentHeaderPresenceExpected % 60) > 0 ? ' ' . ((int) $currentHeaderPresenceExpected % 60) . 'm' : '')
            : (int) $currentHeaderPresenceExpected . 'm')
        : null;
    $currentHeaderPresenceTimerHtml = $headerPresenceService->formatTimerHtml($currentHeaderPresenceElapsed)
        . ($currentHeaderPresenceExpectedLabel ? ' <span class="staff-timer-part--sep">/</span> ' . e($currentHeaderPresenceExpectedLabel) : '');
    $currentHeaderTodayTotals = $currentHeaderPresenceTimer['today_totals'] ?? [];
@endphp

<div class="top-chrome top-utility-short">
    @if(is_impersonating())
        @php
            $impersonatorUser = impersonator();
        @endphp
        <div class="impersonation-banner bg-warning-subtle border-bottom border-warning px-3 py-2">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="material-symbols-outlined text-warning">visibility</span>
                    <span>
                        {{ translate('Viewing_dashboard_as') }}
                        <strong>{{ trim((auth()->user()?->first_name ?? '') . ' ' . (auth()->user()?->last_name ?? '')) }}</strong>
                        @if($impersonatorUser)
                            <span class="text-muted">({{ translate('Logged_in_as') }} {{ trim($impersonatorUser->first_name.' '.$impersonatorUser->last_name) }})</span>
                        @endif
                    </span>
                </div>
                <form action="{{ route('admin.impersonate.leave') }}" method="POST" class="m-0" data-turbo="false">
                    @csrf
                    <button type="submit" class="btn btn-sm btn--primary">
                        <span class="material-symbols-outlined align-middle" style="font-size:18px;">logout</span>
                        {{ translate('Exit_view_as') }}
                    </button>
                </form>
            </div>
        </div>
    @endif
    <div class="top-utility-bar">
        <div class="top-utility-brand-wrap">
            <button type="button"
                    id="top-nav-mobile-toggle"
                    class="top-nav-mobile-toggle"
                    aria-expanded="false"
                    aria-controls="top-nav-bar"
                    title="{{ translate('menu') }}"
                    aria-label="{{ translate('menu') }}">
                <span class="material-icons top-nav-mobile-toggle-icon top-nav-mobile-toggle-icon--open" aria-hidden="true">menu</span>
                <span class="material-icons top-nav-mobile-toggle-icon top-nav-mobile-toggle-icon--close" aria-hidden="true">close</span>
            </button>
            <a href="{{ route('admin.dashboard') }}" class="top-utility-brand">
                <img class="top-utility-brand-logo js-nav-img-fallback"
                     src="{{ $logo }}"
                     data-fallback="{{ $logoPlaceholder }}"
                     onerror="this.onerror=null;this.src=this.dataset.fallback||'{{ $logoPlaceholder }}'"
                     alt="{{ translate('image') }}">
                <span class="top-utility-brand-text d-none d-sm-inline">Panun Kaergar Admin</span>
            </a>
            <button type="button"
                    id="top-chrome-mode-toggle"
                    class="top-chrome-mode-toggle"
                    aria-pressed="true"
                    data-label-pin="{{ translate('Pin_header') }}"
                    data-label-unpin="{{ translate('Unpin_header') }}"
                    data-text-pin="{{ translate('Pin') }}"
                    data-text-unpin="{{ translate('Unpin') }}"
                    title="{{ translate('Unpin_header') }}"
                    aria-label="{{ translate('Unpin_header') }}">
                <span class="material-icons top-chrome-mode-icon" aria-hidden="true">push_pin</span>
                <span class="top-chrome-mode-label d-none d-md-inline">{{ translate('Unpin') }}</span>
            </button>
            @include('adminmodule::layouts.partials._workspace-switcher')
        </div>
        <div class="top-utility-scroll">
            <div class="dropdown top-utility-item top-utility-presence">
                <button type="button"
                        id="staff-header-status-pill"
                        class="staff-header-status-pill staff-header-status-pill--utility {{ $currentHeaderPresencePill }} {{ $currentHeaderPresenceOverdue ? 'staff-header-status-pill--overdue' : '' }} dropdown-toggle border-0 rounded align-items-center d-inline-flex gap-1"
                        data-bs-toggle="dropdown"
                        data-bs-offset="0,6"
                        data-bs-popper-config='{"strategy":"fixed"}'
                        data-presence-status="{{ $currentHeaderPresence }}"
                        data-off-shift="{{ $currentHeaderOffShift ? '1' : '0' }}"
                        data-presence-timer='@json($currentHeaderPresenceTimer)'
                        aria-expanded="false"
                        title="{{ translate('Your_Status') }}">
                    <span class="staff-status-dot"></span>
                    <span id="staff-header-presence-label">{{ $currentHeaderPresenceLabel }}</span>
                    <span class="staff-presence-timer-sep" aria-hidden="true">·</span>
                    <span id="staff-header-presence-timer" class="staff-presence-timer js-presence-live-timer">{!! $currentHeaderPresenceTimerHtml !!}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-start staff-presence-menu py-2">
                    <li class="px-3 pb-2 mb-1 border-bottom d-flex align-items-center justify-content-between gap-2">
                        <span class="small text-muted">{{ translate('Your_Status') }}</span>
                        <span class="staff-presence-menu-live js-presence-live-summary">{{ $currentHeaderPresenceLabel }} · {!! $currentHeaderPresenceTimerHtml !!}</span>
                    </li>
                    <li>
                        <button type="button" class="dropdown-item d-flex align-items-center gap-2 staff-presence-btn {{ $currentHeaderPresence === 'online' ? 'active' : '' }}" data-status="online">
                            <span class="rounded-circle bg-success" style="width:8px;height:8px;"></span>
                            {{ translate('Online') }}
                        </button>
                    </li>
                    <li>
                        <button type="button" class="dropdown-item d-flex align-items-center gap-2 staff-presence-btn {{ $currentHeaderPresence === 'on_break' ? 'active' : '' }}" data-status="on_break">
                            <span class="rounded-circle bg-info" style="width:8px;height:8px;"></span>
                            {{ translate('On_Break') }}
                        </button>
                    </li>
                    <li><hr class="dropdown-divider my-1"></li>
                    <li class="px-3 py-1">
                        <div class="staff-presence-breakdown" data-presence-breakdown>
                            <div class="staff-presence-breakdown__title">Today&rsquo;s Live Timers</div>
                            <div class="staff-presence-breakdown__row {{ $currentHeaderPresence === 'online' ? 'is-active' : '' }}" data-presence-row="online">
                                <span class="staff-presence-breakdown__label"><i class="staff-presence-breakdown__dot bg-success"></i>{{ translate('Online') }}</span>
                                <span class="staff-presence-breakdown__val" data-presence-total="online">{!! $headerPresenceService->formatTimerHtml((int) ($currentHeaderTodayTotals['online'] ?? 0)) !!}</span>
                            </div>
                            <div class="staff-presence-breakdown__row {{ $currentHeaderPresence === 'idle' ? 'is-active' : '' }}" data-presence-row="idle">
                                <span class="staff-presence-breakdown__label"><i class="staff-presence-breakdown__dot bg-warning"></i>Idle</span>
                                <span class="staff-presence-breakdown__val" data-presence-total="idle">{!! $headerPresenceService->formatTimerHtml((int) ($currentHeaderTodayTotals['idle'] ?? 0)) !!}</span>
                            </div>
                            <div class="staff-presence-breakdown__row {{ $currentHeaderPresence === 'on_break' ? 'is-active' : '' }}" data-presence-row="on_break">
                                <span class="staff-presence-breakdown__label"><i class="staff-presence-breakdown__dot bg-info"></i>{{ translate('On_Break') }}</span>
                                <span class="staff-presence-breakdown__val" data-presence-total="on_break">{!! $headerPresenceService->formatTimerHtml((int) ($currentHeaderTodayTotals['on_break'] ?? 0)) !!}</span>
                            </div>
                            <div class="staff-presence-breakdown__row {{ $currentHeaderPresence === 'offline' ? 'is-active' : '' }}" data-presence-row="offline">
                                <span class="staff-presence-breakdown__label"><i class="staff-presence-breakdown__dot bg-danger"></i>{{ translate('Offline') }}</span>
                                <span class="staff-presence-breakdown__val" data-presence-total="offline">{!! $headerPresenceService->formatTimerHtml((int) ($currentHeaderTodayTotals['offline'] ?? 0)) !!}</span>
                            </div>
                        </div>
                    </li>
                    @if(auth()->check())
                    @php
                        $presenceMenuUser = auth()->user();
                        $presenceCanManage = $presenceMenuUser->user_type === 'super-admin'
                            || is_team_lead()
                            || (\Illuminate\Support\Facades\Schema::hasTable('people_profiles') && app(\Modules\AdminModule\Services\PeopleWorkspace::class)->canReviewApprovals($presenceMenuUser));
                    @endphp
                    <li><hr class="dropdown-divider my-1"></li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2"
                           href="{{ route('admin.staff-activity.shifts') }}">
                            <span class="material-symbols-outlined" style="font-size:17px;">calendar_month</span>
                            Shift Roster
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2"
                           href="{{ route('admin.staff-activity.timeline', ['user' => (string) $presenceMenuUser->id]) }}">
                            <span class="material-symbols-outlined" style="font-size:17px;">timeline</span>
                            My Day Timeline
                        </a>
                    </li>
                    @if($presenceCanManage)
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2"
                           href="{{ route('admin.staff-activity.index') }}">
                            <span class="material-symbols-outlined" style="font-size:17px;">schedule</span>
                            Live Shift Board
                        </a>
                    </li>
                    @endif
                    @endif
                </ul>
            </div>

            @if(can_impersonate_employees())
            @include('adminmodule::layouts.partials._view-as-employee-dropdown')
            @endif

            <button type="button" id="modalOpener" class="top-utility-action-btn top-utility-search-btn" data-bs-toggle="modal" data-bs-target="#staticBackdrop" title="{{ translate('Search') }} (Ctrl+K)">
                <span class="material-symbols-outlined">search</span>
                <span class="top-utility-search-label">{{ translate('Search') }}</span>
                <span class="top-utility-search-kbd d-none d-md-inline">Ctrl+K</span>
            </button>

            @if(admin_workspace() === 'operations')
            <a href="{{ route('admin.chat.staff') }}"
               class="top-utility-action-btn top-utility-action-btn--inline-count position-relative top-utility-phone-overflow"
               @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif
               title="{{ translate('Staff_Conversation') }}"
               aria-label="{{ translate('Staff_Conversation') }}">
                <span class="material-symbols-outlined">chat</span>
                <span class="top-utility-btn-label d-none d-lg-inline"><span class="top-utility-label-full">{{ translate('Staff_Conversation') }}</span><span class="top-utility-label-short">{{ translate('Staff') }}</span></span>
                <span class="count" id="staff_message_count" style="display:{{ ($staffUnreadCount ?? 0) > 0 ? 'flex' : 'none' }};">{{ ($staffUnreadCount ?? 0) > 0 ? $staffUnreadCount : '' }}</span>
            </a>

            <a href="{{ route('admin.chat.support', ['filter' => 'all']) }}"
               class="top-utility-action-btn top-utility-action-btn--inline-count position-relative top-utility-phone-overflow"
               @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif
               title="{{ translate('Support_Messages') }}"
               aria-label="{{ translate('Support_Messages') }}">
                <span class="material-symbols-outlined">support_agent</span>
                <span class="top-utility-btn-label d-none d-lg-inline"><span class="top-utility-label-full">{{ translate('Support_Messages') }}</span><span class="top-utility-label-short">{{ translate('Support') }}</span></span>
                @include('adminmodule::layouts.partials._header-unread-badge', ['id' => 'support_message_count', 'count' => $supportUnreadCount ?? 0])
            </a>

            @can('whatsapp_chat_view')
                <a href="{{ route('admin.whatsapp.conversations.index', ['channel' => 'whatsapp', 'tab' => 'chats']) }}"
                   class="top-utility-action-btn top-utility-action-btn--inline-count position-relative top-utility-phone-overflow"
                   @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif
                   title="{{ translate('WhatsApp') }}"
                   aria-label="{{ translate('WhatsApp') }}">
                    <span class="wa-header-whatsapp-icon d-inline-flex align-items-center justify-content-center" style="color: #25D366;" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
                            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.881 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                        </svg>
                    </span>
                    <span class="top-utility-btn-label d-none d-lg-inline">{{ translate('WhatsApp') }}</span>
                    @include('adminmodule::layouts.partials._header-unread-badge', ['id' => 'whatsapp_unread_count', 'count' => $whatsappUnreadCount ?? 0, 'alwaysShowNumber' => true])
                </a>
            @endcan
            @endif

            @if(\Modules\AdminModule\Entities\UserNotification::typesForWorkspace(admin_workspace(), \Modules\AdminModule\Entities\UserNotification::CATEGORY_EXTERNAL) !== [])
            @include('adminmodule::layouts.partials._notification-dropdown', [
                'category' => \Modules\AdminModule\Entities\UserNotification::CATEGORY_EXTERNAL,
                'isTopChrome' => true,
                'itemClass' => 'top-utility-phone-overflow top-utility-external-item',
            ])
            @endif

            @include('adminmodule::layouts.partials._notification-dropdown', [
                'category' => \Modules\AdminModule\Entities\UserNotification::CATEGORY_INTERNAL,
                'isTopChrome' => true,
            ])

            <div class="top-utility-item top-utility-more">
                <button type="button"
                        id="top-utility-more-toggle"
                        class="top-utility-action-btn top-utility-more-btn"
                        aria-expanded="false"
                        aria-controls="top-utility-more-panel"
                        title="{{ translate('More') }}"
                        aria-label="{{ translate('More') }}">
                    <span class="material-symbols-outlined">more_horiz</span>
                    <span class="count" id="top-utility-more-count" style="display:none;"></span>
                </button>
                <div class="top-utility-more-panel" id="top-utility-more-panel" hidden>
                    <div class="top-utility-more-section">
                        <div class="top-utility-more-heading d-flex align-items-center justify-content-between gap-2">
                            <span>{{ translate('Your_Status') }}</span>
                            <span class="staff-presence-menu-live js-presence-live-summary">{{ $currentHeaderPresenceLabel }} · {!! $currentHeaderPresenceTimerHtml !!}</span>
                        </div>
                        <div class="top-utility-more-status">
                            <button type="button" class="staff-presence-btn {{ $currentHeaderPresence === 'online' ? 'active' : '' }}" data-status="online">{{ translate('Online') }}</button>
                            <button type="button" class="staff-presence-btn {{ $currentHeaderPresence === 'on_break' ? 'active' : '' }}" data-status="on_break">{{ translate('On_Break') }}</button>
                        </div>
                    </div>
                    @if(admin_workspace() === 'operations')
                    <div class="top-utility-more-section">
                        <div class="top-utility-more-heading">{{ translate('Messages') }}</div>
                        @can('whatsapp_chat_view')
                        <a href="{{ route('admin.whatsapp.conversations.index', ['channel' => 'whatsapp', 'tab' => 'chats']) }}"
                           class="top-utility-more-item"
                           @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
                            <span class="wa-header-whatsapp-icon" style="color:#25D366;" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.881 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                            </span>
                            <span class="top-utility-more-label">{{ translate('WhatsApp') }}</span>
                            <span class="count js-more-badge" data-source="whatsapp_unread_count"></span>
                        </a>
                        @endcan
                        <a href="{{ route('admin.chat.staff') }}"
                           class="top-utility-more-item"
                           @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
                            <span class="material-symbols-outlined">chat</span>
                            <span class="top-utility-more-label">{{ translate('Staff_Conversation') }}</span>
                            <span class="count js-more-badge" data-source="staff_message_count"></span>
                        </a>
                        <a href="{{ route('admin.chat.support', ['filter' => 'all']) }}"
                           class="top-utility-more-item"
                           @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
                            <span class="material-symbols-outlined">support_agent</span>
                            <span class="top-utility-more-label">{{ translate('Support_Messages') }}</span>
                            <span class="count js-more-badge" data-source="support_message_count"></span>
                        </a>
                    </div>
                    @endif
                    <div class="top-utility-more-section">
                        <div class="top-utility-more-heading">{{ translate('Admin') }}</div>
                        @if(can_impersonate_employees() && ($impersonatableEmployees ?? collect())->isNotEmpty())
                        <button type="button" class="top-utility-more-item" data-more-expand="top-utility-more-view-as" aria-expanded="false">
                            <span class="material-symbols-outlined">visibility</span>
                            <span class="top-utility-more-label">{{ translate('View_as') }}</span>
                        </button>
                        <div class="top-utility-more-view-as" id="top-utility-more-view-as" hidden>
                            <input type="search"
                                   class="form-control form-control-sm js-view-as-employee-search"
                                   placeholder="{{ translate('search_here') }}"
                                   autocomplete="off">
                            <div class="view-as-employee-list">
                                @foreach(($impersonatableEmployees ?? collect()) as $employee)
                                    @php
                                        $employeeName = trim($employee->first_name.' '.$employee->last_name);
                                        $employeeRole = $employee->roles->first()?->role_name ?? '';
                                        $searchText = strtolower($employeeName.' '.$employee->email.' '.$employeeRole);
                                    @endphp
                                    <a href="{{ route('admin.employee.impersonate', $employee->id) }}"
                                       class="top-utility-more-item js-view-as-employee-item"
                                       data-search="{{ $searchText }}"
                                       data-turbo="false">
                                        <span class="top-utility-more-label">{{ $employeeName }}</span>
                                    </a>
                                @endforeach
                                <div class="js-view-as-employee-empty px-2 py-2 small text-muted d-none">
                                    {{ translate('no_data_available') }}
                                </div>
                            </div>
                        </div>
                        @endif
                        @if(\Modules\AdminModule\Entities\UserNotification::typesForWorkspace(admin_workspace(), \Modules\AdminModule\Entities\UserNotification::CATEGORY_EXTERNAL) !== [])
                        <a href="{{ route('admin.notifications.index', ['category' => \Modules\AdminModule\Entities\UserNotification::CATEGORY_EXTERNAL]) }}"
                           class="top-utility-more-item"
                           @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif>
                            <span class="material-symbols-outlined">public</span>
                            <span class="top-utility-more-label">{{ translate('External_Notifications') }}</span>
                            <span class="count js-more-badge" data-source="notification_external_count"></span>
                        </a>
                        @endif
                        <button type="button" class="top-utility-more-item" data-more-click="#top-chrome-mode-toggle">
                            <span class="material-icons">push_pin</span>
                            <span class="top-utility-more-label" id="top-utility-more-pin-label">{{ translate('Unpin_header') }}</span>
                        </button>
                        <button type="button" class="top-utility-more-item" data-more-click="#top-chrome-visibility-toggle">
                            <span class="material-icons">menu_open</span>
                            <span class="top-utility-more-label">{{ translate('Hide_header') }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="dropdown top-utility-user-wrap">
                <button type="button"
                        class="top-utility-profile-btn dropdown-toggle border-0"
                        data-bs-toggle="dropdown"
                        data-bs-offset="0,6"
                        data-bs-popper-config='{"strategy":"fixed"}'
                        aria-expanded="false"
                        title="{{ $profileName }}">
                    <span class="top-utility-profile-avatar">
                        <img src="{{ $profileImage }}"
                             data-fallback="{{ $profilePlaceholder }}"
                             onerror="this.onerror=null;this.src=this.dataset.fallback||'{{ $profilePlaceholder }}'"
                             class="js-nav-img-fallback"
                             alt="{{ translate('profile_image') }}">
                        <span class="top-utility-profile-status" data-presence-status="{{ $currentHeaderPresence }}" aria-hidden="true"></span>
                    </span>
                    <span class="top-utility-profile-name d-none d-md-inline">{{ Str::limit($profileName, 20) }}</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <div class="dropdown-item-text media gap-3 align-items-center">
                        <div class="avatar">
                            <img class="avatar-img rounded-circle aspect-square object-fit-cover js-nav-img-fallback" width="50" height="50"
                                 src="{{ $profileImage }}"
                                 data-fallback="{{ $profilePlaceholder }}"
                                 onerror="this.onerror=null;this.src=this.dataset.fallback||'{{ $profilePlaceholder }}'"
                                 alt="{{ translate('profile-image') }}">
                        </div>
                        <div class="media-body">
                            <h5 class="card-title mb-0">{{ Str::limit(auth()->user()?->first_name, 20) }}</h5>
                            <span class="card-text">{{ Str::limit(auth()->user()?->email, 20) }}</span>
                        </div>
                    </div>
                    <div class="px-3 py-2 d-md-none">
                        <div class="small text-muted mb-2 d-flex align-items-center justify-content-between gap-2">
                            <span>{{ translate('Your_Status') }}</span>
                            <span class="staff-presence-menu-live js-presence-live-summary">{{ $currentHeaderPresenceLabel }} · {!! $currentHeaderPresenceTimerHtml !!}</span>
                        </div>
                        <div class="top-utility-more-status">
                            <button type="button" class="staff-presence-btn {{ $currentHeaderPresence === 'online' ? 'active' : '' }}" data-status="online">{{ translate('Online') }}</button>
                            <button type="button" class="staff-presence-btn {{ $currentHeaderPresence === 'on_break' ? 'active' : '' }}" data-status="on_break">{{ translate('On_Break') }}</button>
                        </div>
                    </div>
                    @if(auth()->check())
                    @php
                        $profileMenuUser = auth()->user();
                        $profileCanManage = $profileMenuUser->user_type === 'super-admin'
                            || is_team_lead()
                            || (\Illuminate\Support\Facades\Schema::hasTable('people_profiles') && app(\Modules\AdminModule\Services\PeopleWorkspace::class)->canReviewApprovals($profileMenuUser));
                    @endphp
                    <div class="dropdown-divider my-1"></div>
                    <a class="dropdown-item d-flex align-items-center gap-2"
                       href="{{ route('admin.staff-activity.shifts') }}">
                        <span class="material-symbols-outlined" style="font-size:18px;">calendar_month</span>
                        <span>Shift Roster</span>
                    </a>
                    <a class="dropdown-item d-flex align-items-center gap-2"
                       href="{{ route('admin.staff-activity.timeline', ['user' => (string) $profileMenuUser->id]) }}">
                        <span class="material-symbols-outlined" style="font-size:18px;">timeline</span>
                        <span>My Day Timeline</span>
                    </a>
                    @if($profileCanManage)
                    <a class="dropdown-item d-flex align-items-center gap-2"
                       href="{{ route('admin.staff-activity.index') }}">
                        <span class="material-symbols-outlined" style="font-size:18px;">schedule</span>
                        <span>Live Shift Board</span>
                    </a>
                    @endif
                    <div class="dropdown-divider my-1"></div>
                    @endif
                    <a class="dropdown-item admin-logout" data-turbo="false">
                        <span class="text-truncate cursor-pointer" title="{{ translate('Sign Out') }}">{{ translate('Sign_Out') }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <nav class="top-nav-bar" id="top-nav-bar">
        <div class="top-nav-shell">
            <div class="top-nav-scroll">
                @include('adminmodule::layouts.partials._top-nav-menu')
            </div>
        </div>
    </nav>

    @include('adminmodule::layouts.partials._top-group-subnav')
</div>
<script>if (typeof window.pkSyncUtilityLabelFit === 'function') { window.pkSyncUtilityLabelFit(); }</script>

@include('adminmodule::layouts.partials._search-modal')

@push('css_or_js')
    <style>
        .search-loader-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            backdrop-filter: blur(4px);
            background-color: rgba(255, 255, 255, 0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10;
        }
        .loader-spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #3498db;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .staff-presence-menu { min-width: 14.5rem; }
        .staff-presence-menu .dropdown-item.active { font-weight: 600; }
    </style>
@endpush
