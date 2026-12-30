
@push('css_or_js')

    <style>
        /* Loader overlay */
        .search-loader-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            backdrop-filter: blur(4px); /* blur background */
            background-color: rgba(255, 255, 255, 0.6); /* semi-transparent */
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10;
        }

        /* Spinner */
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

        .header-right {
            width: 100%;
            min-width: 0;
        }
        .header-right > .nav {
            flex-wrap: nowrap;
            width: 100%;
            margin-bottom: 0;
        }
        .header-right > .nav > .nav-item,
        .header-right > .nav > li {
            flex-shrink: 0;
        }
        .staff-header-status-pill {
            font-size: inherit;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
            border: 1px solid transparent !important;
        }
        .staff-header-status-pill::after {
            margin-inline-start: 0.35rem;
        }
        .staff-header-status-pill .staff-status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
            background: currentColor;
            opacity: 0.95;
        }
        .staff-header-status-pill--online {
            background: #ecfdf5 !important;
            border-color: #86efac !important;
            color: #047857 !important;
        }
        .staff-header-status-pill--busy,
        .staff-header-status-pill--idle {
            background: #fffbeb !important;
            border-color: #fcd34d !important;
            color: #b45309 !important;
        }
        .staff-header-status-pill--break {
            background: #ecfeff !important;
            border-color: #67e8f9 !important;
            color: #0e7490 !important;
        }
        .staff-header-status-pill--background {
            background: #eef2ff !important;
            border-color: #c7d2fe !important;
            color: #4338ca !important;
        }
        .staff-header-status-pill--offline,
        .staff-header-status-pill--overdue {
            background: #fef2f2 !important;
            border-color: #fca5a5 !important;
            color: #b91c1c !important;
        }
        .staff-header-status-pill--offshift {
            background: #f5f3ff !important;
            border-color: #c4b5fd !important;
            color: #6d28d9 !important;
        }
        .staff-header-status-pill--offshift-away {
            background: #f8fafc !important;
            border-color: #cbd5e1 !important;
            color: #475569 !important;
        }
        .staff-presence-timer-sep {
            opacity: 0.45;
            font-weight: 600;
        }
        .staff-presence-timer {
            font-variant-numeric: tabular-nums;
            font-weight: 700;
            letter-spacing: 0.01em;
        }
        .staff-timer-part--h {
            color: #7e22ce;
        }
        .staff-timer-part--m {
            color: #0369a1;
        }
        .staff-timer-part--s {
            color: #c2410c;
        }
        .staff-timer-part--sep {
            opacity: 0.6;
        }
        .staff-presence-menu {
            min-width: 14rem;
        }
        .staff-presence-menu .dropdown-item.active {
            font-weight: 600;
        }
        .staff-presence-menu-live {
            font-size: 0.72rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: #334155;
        }
        .staff-presence-breakdown {
            display: flex;
            flex-direction: column;
            gap: 0.2rem;
        }
        .staff-presence-breakdown__title {
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 0.1rem;
        }
        .staff-presence-breakdown__row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            font-size: 0.75rem;
            color: #475569;
            padding: 0.12rem 0.35rem;
            border-radius: 0.3rem;
        }
        .staff-presence-breakdown__row.is-active {
            background: #f1f5f9;
            color: #0f172a;
            font-weight: 700;
        }
        .staff-presence-breakdown__label {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .staff-presence-breakdown__dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }
        .staff-presence-breakdown__val {
            font-variant-numeric: tabular-nums;
            font-weight: 600;
        }

    </style>

@endpush
<header class="header fixed-top">
    <div class="container-fluid">
        <div class="row align-items-center justify-content-between">
            <div class="col-auto">
                <div class="header-toogle-menu">
                    <button class="toggle-menu-button aside-toggle border-0 bg-transparent p-0 dark-color">
                        <span class="material-icons">menu</span>
                    </button>
                </div>
            </div>
            <div class="col min-w-0">
                <div class="header-right">
                    @php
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
                    <ul class="nav justify-content-end align-items-center gap-3 gap-md-4">
                        @if(!is_admin_employee())
                        <li class="nav-item max-sm-m-0">
                            <a href="{{ route('admin.dashboard.business-system') }}"
                               class="title-color bg--secondary border-0 rounded align-items-center py-2 px-2 px-md-3 d-inline-flex gap-1 text-decoration-none"
                               data-turbo="false"
                               title="{{ translate('Business_System') }}">
                                <span class="material-symbols-outlined" aria-hidden="true">lan</span>
                                <span class="d-none d-md-block">{{ translate('Business_System') }}</span>
                            </a>
                        </li>
                        <li class="nav-item max-sm-m-0">
                            <a href="{{ route('admin.process-guides.index') }}"
                               class="title-color bg--secondary border-0 rounded align-items-center py-2 px-2 px-md-3 d-inline-flex gap-1 text-decoration-none"
                               @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif
                               title="{{ translate('Process_Guides') }}">
                                <span class="material-symbols-outlined" aria-hidden="true">menu_book</span>
                                <span class="d-none d-md-block">{{ translate('Process_Guides') }}</span>
                            </a>
                        </li>
                        <li class="nav-item max-sm-m-0">
                            <a href="{{ route('admin.task-board.index') }}"
                               class="title-color bg--secondary border-0 rounded align-items-center py-2 px-2 px-md-3 d-inline-flex gap-1 text-decoration-none position-relative"
                               @if(admin_uses_partial_nav()) data-turbo-frame="admin-main" data-turbo-action="advance" @endif
                               title="{{ translate('Task_Board') }}">
                                <span class="material-symbols-outlined" aria-hidden="true">view_kanban</span>
                                <span class="d-none d-md-block">{{ translate('Task_Board') }}</span>
                                @php
                                    $taskBoardAssignedTotal = (int) (($taskBoardAssignedCounts['total'] ?? 0));
                                @endphp
                                @if($taskBoardAssignedTotal > 0)
                                    <span class="count d-flex">{{ $taskBoardAssignedTotal > 99 ? '99+' : $taskBoardAssignedTotal }}</span>
                                @endif
                            </a>
                        </li>
                        @endif
                        <li class="nav-item max-sm-m-0">
                            <div class="dropdown">
                                <button type="button"
                                        id="staff-header-status-pill"
                                        class="staff-header-status-pill dropdown-toggle border-0 rounded align-items-center py-2 px-2 px-md-3 d-inline-flex gap-1 {{ $currentHeaderPresencePill }} {{ $currentHeaderPresenceOverdue ? 'staff-header-status-pill--overdue' : '' }}"
                                        data-bs-toggle="dropdown"
                                        data-bs-offset="0,12"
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
                                <ul class="dropdown-menu dropdown-menu-end staff-presence-menu py-2">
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
                                </ul>
                            </div>
                        </li>
                        @if(is_super_admin())
                        <li class="nav-item max-sm-m-0">
                            <a href="{{ route('admin.settings.home-cache') }}" class="title-color bg--secondary border-0 rounded align-items-center py-2 px-2 px-md-3 d-inline-flex gap-1 text-decoration-none">
                                <span class="material-symbols-outlined" aria-hidden="true">cached</span>
                                <span class="d-none d-sm-inline">{{ translate('Reset_home_cache') }}</span>
                            </a>
                        </li>
                        @endif
                        <li class="nav-item max-sm-m-0">
                            <a href="{{ route('admin.business-ai.index') }}" class="btn btn--success border-0 rounded align-items-center py-2 px-2 px-md-3 d-inline-flex gap-1 text-decoration-none">
                                <span class="material-symbols-outlined" aria-hidden="true">psychology</span>
                                <span class="d-none d-md-block">{{ translate('Talk_With_AI') }}</span>
                            </a>
                        </li>
                        @can('booking_view')
                        <li class="nav-item max-sm-m-0 dropdown">
                            <a href="#" class="title-color bg--secondary border-0 rounded align-items-center py-2 px-2 px-md-3 d-inline-flex gap-1 text-decoration-none dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <span class="material-symbols-outlined" aria-hidden="true">add_circle</span>
                                <span class="d-none d-md-block">{{ translate('Add_New_Booking') }}</span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                    <a class="dropdown-item" href="{{ route('admin.booking.create') }}">{{ translate('One_time_booking') }}</a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="{{ route('admin.booking.create-repeat') }}">{{ translate('Repeat_booking') }}</a>
                                </li>
                            </ul>
                        </li>
                        @endcan
                        <li class="nav-item max-sm-m-0">
                            <button type="button" id="modalOpener" class="title-color bg--secondary border-0 rounded align-items-center py-2 px-2 px-md-3 d-flex gap-1" data-bs-toggle="modal" data-bs-target="#staticBackdrop">
                                <span class="material-symbols-outlined">search</span>
                                <span class="d-none d-md-block">{{translate('Search')}}</span>
                                <span class="bg-card text-muted border rounded-3 p-1 fs-12 fw-bold lh-1 ms-1 ctrlplusk d-none d-md-block">Ctrl+K</span>
                            </button>
                        </li>
                        <li class="nav-item max-sm-m-0">
                            <div class="messages pe--12">
                                <a href="{{ route('admin.chat.staff') }}"
                                   class="header-icon count-btn"
                                   data-bs-toggle="tooltip"
                                   data-bs-placement="bottom"
                                   title="{{ translate('Staff_Conversation') }}"
                                   aria-label="{{ translate('Staff_Conversation') }}">
                                    <span class="material-symbols-outlined">chat</span>
                                    <span class="count" id="staff_message_count" style="display:{{ ($staffUnreadCount ?? 0) > 0 ? 'flex' : 'none' }};">{{ ($staffUnreadCount ?? 0) > 0 ? $staffUnreadCount : '' }}</span>
                                </a>
                            </div>
                        </li>
                        <li class="nav-item max-sm-m-0">
                            <div class="messages pe--12">
                                <a href="{{ route('admin.chat.support', ['filter' => 'all']) }}"
                                   class="header-icon count-btn"
                                   data-bs-toggle="tooltip"
                                   data-bs-placement="bottom"
                                   title="{{ translate('Support_Messages') }}"
                                   aria-label="{{ translate('Support_Messages') }}">
                                    <span class="material-symbols-outlined">support_agent</span>
                                    @include('adminmodule::layouts.partials._header-unread-badge', ['id' => 'support_message_count', 'count' => $supportUnreadCount ?? 0])
                                </a>
                            </div>
                        </li>
                        @can('whatsapp_chat_view')
                        <li class="nav-item max-sm-m-0">
                            <div class="whatsapp-header-messages pe--12">
                                <a href="{{ route('admin.whatsapp.conversations.index', ['channel' => 'whatsapp', 'tab' => 'chats']) }}"
                                   class="header-icon count-btn wa-header-icon-link"
                                   data-bs-toggle="tooltip"
                                   data-bs-placement="bottom"
                                   title="{{ translate('WhatsApp') }}"
                                   aria-label="{{ translate('WhatsApp') }}">
                                    <span class="wa-header-whatsapp-icon d-inline-flex align-items-center justify-content-center" style="color: #25D366;" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="22" height="22" fill="currentColor">
                                            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.881 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                                        </svg>
                                    </span>
                                    @include('adminmodule::layouts.partials._header-unread-badge', ['id' => 'whatsapp_unread_count', 'count' => $whatsappUnreadCount ?? 0, 'alwaysShowNumber' => true])
                                </a>
                            </div>
                        </li>
                        @endcan
                        @if(\Modules\AdminModule\Entities\UserNotification::typesForWorkspace(admin_workspace(), \Modules\AdminModule\Entities\UserNotification::CATEGORY_EXTERNAL) !== [])
                        <li class="nav-item max-sm-m-0">
                            @include('adminmodule::layouts.partials._notification-dropdown', [
                                'category' => \Modules\AdminModule\Entities\UserNotification::CATEGORY_EXTERNAL,
                            ])
                        </li>
                        @endif
                        <li class="nav-item max-sm-m-0">
                            @include('adminmodule::layouts.partials._notification-dropdown', [
                                'category' => \Modules\AdminModule\Entities\UserNotification::CATEGORY_INTERNAL,
                            ])
                        </li>
                        <li class="nav-item max-sm-m-0">
                            <div class="user mt-n1">
                                <a href="#" class="header-icon user-icon" data-bs-toggle="dropdown">
                                    <img width="30" height="30"
                                         src="{{auth()->user()->profile_image_full_path}}"

                                         class="rounded-circle aspect-square object-fit-cover" alt="{{ translate('profile_image') }}">
                                </a>
                                <div class="dropdown-menu dropdown-menu-right">
                                    <div class="dropdown-item-text media gap-3 align-items-center">
                                        <div class="avatar">
                                            <img class="avatar-img rounded-circle aspect-square object-fit-cover" width="50" height="50"
                                                 src="{{auth()->user()->profile_image_full_path}}"
                                                 alt="{{ translate('profile-image') }}">
                                        </div>
                                        <div class="media-body ">
                                            <h5 class="card-title">{{ Str::limit(auth()->user()?->first_name, 20) }}</h5>
                                            <span class="card-text">{{ Str::limit(auth()->user()?->email, 20) }}</span>
                                        </div>
                                    </div>
                                    <a class="dropdown-item admin-logout">
                                        <span class="text-truncate cursor-pointer" title="{{translate('Sign Out')}}">{{translate('Sign_Out')}}</span>
                                    </a>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</header>

@include('adminmodule::layouts.partials._search-modal')
