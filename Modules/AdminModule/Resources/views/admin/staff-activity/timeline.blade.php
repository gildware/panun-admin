@extends('adminmodule::layouts.new-master')

@section('title', trim($timeline['user']->first_name.' '.$timeline['user']->last_name).' · Daily Timeline')

@section('content')
@include('adminmodule::admin.staff-activity._styles')

@php
    $emp = $timeline['user'];
    $empName = trim($emp->first_name.' '.$emp->last_name) ?: $emp->email;
    $shift = $timeline['shift'];
    $kpis = $timeline['kpis'];
    $defaultDetail = $timeline['default_detail'];
    $reviewUrlTemplate = route('admin.staff-activity.away.review', ['period' => '__PERIOD__']);
    $isOwnTimeline = $isOwnTimeline ?? false;
    $pendingAwayGaps = $pendingAwayGaps ?? [];
    $awayCategories = $awayCategories ?? \Modules\AdminModule\Entities\StaffPresencePeriod::AWAY_REASON_CATEGORIES;
@endphp

<div class="main-content">
    <div class="container-fluid sa-scope sa-timeline-compact py-2">
        {{-- Unified Compact Timeline Card --}}
        <div class="sa-mock">
            <div class="sa-mock-bar">
                <div class="sa-mock-title">
                    @if($canManageAll)
                        <a href="{{ route('admin.staff-activity.index', ['date' => $timeline['date']]) }}" class="sa-btn-outline">&larr; Shift Board</a>
                    @endif
                    <span>{{ $empName }}</span>
                    <span class="sa-mock-meta">
                        {{ implode(' · ', array_filter([$timeline['date_label'], $shift['work_location'], $shift['department']])) }}
                    </span>
                    <span class="sa-mock-badge">Shift: {{ !empty($shift['is_scheduled']) ? ($shift['human_window_label'] ?? $shift['window_label']) : $shift['window_label'] }}</span>
                    @php
                        $activeDevices = $timeline['active_devices'] ?? [];
                        $liveDevCount = (int) ($activeDevices['active_count'] ?? 0);
                        $liveDevTone = match (true) {
                            !empty($activeDevices['is_mobile_only']) => 'sa-p-bad',
                            $liveDevCount >= 2 => 'sa-p-info',
                            $liveDevCount === 1 => 'sa-p-ok',
                            default => 'sa-p-slate',
                        };
                    @endphp
                    @if($canManageAll && $timeline['is_today'])
                        <span class="sa-pill {{ $liveDevTone }}" title="{{ $activeDevices['tooltip'] ?? 'No active device' }}">
                            @if($liveDevCount > 0)
                                {{ $liveDevCount }} Live · {{ $activeDevices['summary_label'] ?? '' }}
                            @else
                                0 Active Devices
                            @endif
                        </span>
                        @if(!empty($activeDevices['has_spoof']))
                            <span class="sa-pill sa-p-bad">Phone Desktop-Site Mode</span>
                        @endif
                    @endif
                </div>
                <div class="sa-tools">
                    @if($isOwnTimeline && count($pendingAwayGaps) > 0)
                        <a href="#sa-pending-gaps-section" class="sa-gap-jump" id="sa-gap-jump-btn">
                            <i class="sa-dot sa-d-bad"></i>
                            <span>Fill Pending Gaps (<span id="sa-gap-jump-count">{{ count($pendingAwayGaps) }}</span>)</span>
                        </a>
                    @endif
                    @if($canManageAll && $staffList->count() > 1)
                        <select id="sa-emp-switcher" class="sa-input js-select" aria-label="Switch employee">
                            @foreach($staffList as $member)
                                <option value="{{ route('admin.staff-activity.timeline', ['user' => $member->id, 'date' => $timeline['date']]) }}" @selected((string) $member->id === (string) $emp->id)>
                                    {{ trim($member->first_name.' '.$member->last_name) ?: $member->email }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                    <form method="GET" action="{{ route('admin.staff-activity.timeline', ['user' => $emp->id]) }}" class="d-flex align-items-center mb-0">
                        <input type="date" name="date" value="{{ $timeline['date'] }}" max="{{ now(\Modules\AdminModule\Services\EmployeeShiftService::TIMEZONE)->toDateString() }}" class="sa-input" onchange="this.form.submit()">
                    </form>
                    <a href="{{ route('admin.staff-activity.shifts') }}" class="sa-btn-outline">Shift Roster</a>
                    @if(auth()->user() && auth()->user()->user_type === 'super-admin')
                        <a href="{{ route('admin.staff-activity.settings') }}" class="sa-btn-outline">Activity Settings</a>
                    @endif
                </div>
            </div>

            <div class="sa-mock-body">
                {{-- KPI Strip --}}
                @php
                    $engagement = $timeline['engagement'] ?? [];
                    $engagementSlots = $canManageAll ? ($timeline['engagement_slots'] ?? []) : [];
                    $detectedPatterns = $canManageAll ? ($engagement['patterns'] ?? []) : [];
                @endphp
                <div class="sa-kpi-strip{{ $canManageAll ? ' is-4col' : '' }}">
                    <div class="sa-kpi">
                        <small>Shift Compliance</small>
                        <strong class="{{ $kpis['compliance_tone'] }}">{{ $kpis['compliance_pct'] }}</strong>
                    </div>
                    @if($canManageAll)
                        <div class="sa-kpi">
                            <small>Work Engagement</small>
                            <strong class="{{ $kpis['engagement_tone'] ?? 'slate' }}">{{ $kpis['engagement_pct'] ?? '—' }}</strong>
                            <span class="sa-kpi-sub">{{ $kpis['work_actions'] ?? 0 }} actions{{ isset($kpis['actions_per_hour']) && $kpis['actions_per_hour'] !== null ? ' · '.$kpis['actions_per_hour'].'/hr' : '' }}</span>
                        </div>
                        <div class="sa-kpi">
                            <small>Laptop vs. Phone</small>
                            <strong class="{{ $kpis['device_tone'] ?? 'slate' }}">
                                {{ $kpis['desktop_time'] ?? '0m' }} / {{ $kpis['mobile_time'] ?? '0m' }}
                            </strong>
                            <span class="sa-kpi-sub">
                                Laptop · Phone{{ $timeline['is_today'] ? ' · '.($kpis['active_devices_count'] ?? 0).' live' : '' }}
                            </span>
                        </div>
                    @endif
                    <div class="sa-kpi">
                        <small>First Login</small>
                        <strong class="{{ $kpis['first_login_tone'] }}">{{ $kpis['first_login'] }}</strong>
                    </div>
                    <div class="sa-kpi">
                        <small>On-Shift Active</small>
                        <strong class="ok">{{ $kpis['on_shift_active'] }}</strong>
                        @if($canManageAll && ($engagement['ghost_online_seconds'] ?? 0) > 0)
                            <span class="sa-kpi-sub" style="color:var(--sa-bad);font-weight:700">{{ $kpis['ghost_online'] }} ghost</span>
                        @endif
                    </div>
                    <div class="sa-kpi">
                        <small>Away / Offline</small>
                        <strong class="{{ $kpis['away_tone'] }}">{{ $kpis['away_offline'] }}</strong>
                        @if(($kpis['on_shift_break_seconds'] ?? 0) > 0)
                            <span class="sa-kpi-sub" style="color:{{ !empty($kpis['is_break_over_budget']) ? 'var(--sa-bad)' : 'var(--sa-muted)' }};font-weight:{{ !empty($kpis['is_break_over_budget']) ? '700' : '500' }}">
                                Break: {{ $kpis['on_shift_break'] }}{{ (!empty($kpis['is_break_over_budget']) && !empty($kpis['break_over_label'])) ? ' (+'.$kpis['break_over_label'].' over)' : '' }}
                            </span>
                        @endif
                    </div>
                    <div class="sa-kpi{{ !empty($timeline['extra_work_sessions']) ? ' is-extra' : '' }}" title="Time worked outside scheduled shift hours">
                        <small>Worked Extra</small>
                        <strong class="extra">{{ $kpis['off_shift_work'] }}</strong>
                    </div>
                    <div class="sa-kpi">
                        <small>Calls Checked Live</small>
                        <strong class="{{ $kpis['calls_tone'] }}">{{ $kpis['calls_checked_live'] }}</strong>
                    </div>
                </div>

                @if($canManageAll && $timeline['is_today'] && !empty($activeDevices['devices']))
                    <div class="sa-devices-strip">
                        <b>Logged-in Now ({{ count($activeDevices['devices']) }}):</b>
                        @foreach($activeDevices['devices'] as $dev)
                            <span class="sa-pill {{ ($dev['device_type'] ?? '') === 'mobile' ? 'sa-p-warn' : 'sa-p-slate' }}">
                                {{ ($dev['device_type'] ?? '') === 'mobile' ? 'Phone' : 'Laptop' }} · {{ $dev['device_label'] }}
                                ({{ ucfirst(str_replace('_', ' ', (string) ($dev['presence_status'] ?? 'online'))) }})
                            </span>
                        @endforeach
                    </div>
                @endif

                {{-- Detected Fake-Active / Low-Engagement Patterns --}}
                @if(!empty($detectedPatterns))
                    <div class="sa-pattern-strip">
                        <div class="sa-pattern-head">
                            <b>Detected Engagement Patterns ({{ count($detectedPatterns) }})</b>
                            <span class="sa-pattern-stats">
                                Ghost Online: <b>{{ $kpis['ghost_online'] ?? '0m' }}</b>
                                · Tab Flips: <b>{{ $engagement['tab_switches'] ?? 0 }}</b>
                                · Keystrokes: <b>{{ $engagement['keystrokes'] ?? 0 }}</b>
                                · Clicks: <b>{{ $engagement['meaningful_clicks'] ?? 0 }}</b>
                            </span>
                        </div>
                        <div class="sa-pattern-list">
                            @foreach($detectedPatterns as $pat)
                                <div class="sa-pattern-item">
                                    <span class="sa-pill sa-p-{{ $pat['tone'] }}">{{ $pat['label'] }}</span>
                                    <span>{{ $pat['detail'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Interactive Gantt Bar + Call Pins (exact HTML match) --}}
                @php
                    $axisMeta = $timeline['axis'] ?? [
                        'start_ts' => 0,
                        'end_ts' => 0,
                        'start_sec' => 8 * 3600,
                        'end_sec' => 22 * 3600,
                        'total_seconds' => 14 * 3600,
                        'start_label' => '8:00 AM',
                        'end_label' => '10:00 PM',
                    ];
                @endphp
                <div class="sa-gantt-wrap" id="sa-gantt-wrap">
                    <div class="sa-zoom-bar" id="sa-zoom-bar">
                        <div class="sa-zoom-controls">
                            <div class="sa-zoom-stepper" role="group" aria-label="Timeline zoom controls">
                                <button type="button" class="sa-zoom-btn" id="sa-zoom-out" title="Zoom out (-)" aria-label="Zoom out" disabled>&minus;</button>
                                <button type="button" class="sa-zoom-level" id="sa-zoom-level" title="Click to reset zoom (0)">1&times;</button>
                                <button type="button" class="sa-zoom-btn" id="sa-zoom-in" title="Zoom in (+)" aria-label="Zoom in">+</button>
                            </div>
                            <div class="sa-zoom-presets" id="sa-zoom-presets">
                                <button type="button" class="sa-zoom-pill" data-zoom="2">2&times;</button>
                                <button type="button" class="sa-zoom-pill" data-zoom="4">4&times;</button>
                                <button type="button" class="sa-zoom-pill" data-zoom="8">8&times;</button>
                                <button type="button" class="sa-zoom-pill" data-zoom="16">16&times;</button>
                                <button type="button" class="sa-zoom-pill" data-zoom="32">32&times;</button>
                                @if($timeline['shift_bracket'])
                                    <button type="button" class="sa-zoom-pill is-accent" id="sa-zoom-fit-shift" title="Zoom to scheduled shift window">Fit Shift</button>
                                @endif
                                <button type="button" class="sa-zoom-pill" id="sa-zoom-reset" style="display:none">Reset</button>
                            </div>
                        </div>
                        <div class="sa-zoom-meta">
                            <span class="sa-zoom-hint" id="sa-zoom-hint">Drag on timeline to zoom &middot; Ctrl/&#8984; + scroll</span>
                            <button type="button" class="sa-zoom-pill is-sync" id="sa-zoom-sync-feed" style="display:none" aria-pressed="false" title="Filter activity feed below to the visible timeline window">Filter Feed</button>
                            <span class="sa-zoom-range" id="sa-zoom-range">{{ $axisMeta['start_label'] }} &ndash; {{ $axisMeta['end_label'] }}</span>
                        </div>
                    </div>

                    <div class="sa-track-head">
                        <div class="sa-track-head-info">
                            <div class="sa-track-head-title">
                                <span>Presence &amp; Shift Timeline</span>
                                <span class="sa-track-badge">Continuous</span>
                            </div>
                            <div class="sa-track-head-desc">Tracks online/active status, verified calls, idle time, background tabs, breaks, and shift gaps across the day.</div>
                        </div>
                        <div class="sa-track-legend">
                            <span><i class="sa-sw" style="background:#10b981"></i>Active</span>
                            <span><i class="sa-sw" style="background:#0d9488"></i>On Call</span>
                            <span><i class="sa-sw" style="background:#f59e0b"></i>Idle</span>
                            <span><i class="sa-sw" style="background:#64748b"></i>Background</span>
                            <span><i class="sa-sw" style="background:#06b6d4"></i>Break</span>
                            <span><i class="sa-sw" style="background:#dc2626"></i>On-Shift Offline</span>
                            <span><i class="sa-sw seg-overtime"></i>Worked Extra</span>
                            @if(!empty($axisMeta['now_ts']))
                                <span><i class="sa-sw sa-sw-now"></i>Current Time</span>
                            @endif
                        </div>
                    </div>

                    <div class="sa-gantt-viewport"
                         id="sa-gantt-viewport"
                         tabindex="0"
                         aria-label="Zoomable employee daily timeline"
                         data-axis-start-sec="{{ $axisMeta['start_sec'] }}"
                         data-axis-end-sec="{{ $axisMeta['end_sec'] }}"
                         data-axis-start-ts="{{ $axisMeta['start_ts'] }}"
                         data-axis-end-ts="{{ $axisMeta['end_ts'] }}"
                         data-shift-left="{{ $timeline['shift_bracket']['left_pct'] ?? '' }}"
                         data-shift-width="{{ $timeline['shift_bracket']['width_pct'] ?? '' }}">
                        <div class="sa-gantt-scroll-pad" id="sa-gantt-scroll-pad">
                            <div class="sa-gantt-track-outer" id="sa-gantt-canvas">
                                <div class="sa-gantt-gridlines" id="sa-gantt-gridlines" aria-hidden="true"></div>
                                @php
                                    $renderBrackets = !empty($timeline['shift_brackets'])
                                        ? $timeline['shift_brackets']
                                        : ($timeline['shift_bracket'] ? [$timeline['shift_bracket']] : []);
                                @endphp
                                @if(!empty($renderBrackets))
                                    <div class="sa-shift-zones" aria-hidden="true">
                                        @foreach($renderBrackets as $brk)
                                            <div class="sa-shift-zone" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%"></div>
                                        @endforeach
                                    </div>
                                @endif
                                @if(!empty($axisMeta['now_ts']))
                                    <div class="sa-gantt-now" id="sa-gantt-now" style="left:{{ $axisMeta['now_pct'] }}%" data-now-ts="{{ $axisMeta['now_ts'] }}" role="img" aria-label="Current time {{ $axisMeta['now_label'] }}">
                                        <span>Now {{ $axisMeta['now_label'] }}</span>
                                    </div>
                                @endif
                                <div class="sa-zoom-select-box" id="sa-zoom-select-box" aria-hidden="true"><span></span></div>
                                <div class="sa-gantt-crosshair" id="sa-gantt-crosshair" aria-hidden="true"><span></span></div>

                                @foreach($renderBrackets as $brk)
                                    <div class="sa-shift-bracket" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%">
                                        <span>{{ $brk['label'] }}</span>
                                    </div>
                                @endforeach

                                <div class="sa-gantt-bar">
                                    @foreach($timeline['segments'] as $seg)
                                        <div class="sa-seg {{ $seg['css'] }}"
                                             style="width:{{ $seg['width_pct'] }}%"
                                             data-width-pct="{{ $seg['width_pct'] }}"
                                             data-start-ts="{{ $seg['start_ts'] ?? '' }}"
                                             data-end-ts="{{ $seg['end_ts'] ?? '' }}"
                                             data-label-default="{{ $seg['short_text'] }}"
                                             data-label-short="{{ $seg['zoom_label_short'] ?? $seg['short_text'] }}"
                                             data-label-full="{{ $seg['zoom_label_full'] ?? $seg['short_text'] }}"
                                             data-info="{{ $seg['info_html'] }}"
                                             data-period-id="{{ $seg['period_id'] ?? '' }}"
                                             data-review="{{ !empty($canReviewUser) && (!empty($seg['can_review']) || !empty($seg['is_away_gap'])) && $seg['period_id'] ? '1' : '0' }}"
                                             data-call-url=""
                                             data-lead-url="">{{ $seg['short_text'] }}</div>
                                    @endforeach
                                </div>

                                @if(!empty($engagementSlots))
                                    <div class="sa-track-head is-sticky">
                                        <div class="sa-track-head-info">
                                            <div class="sa-track-head-title">
                                                <span>Work Engagement Track</span>
                                                <span class="sa-track-badge">15-min slots</span>
                                            </div>
                                            <div class="sa-track-head-desc">Grades real work output vs. browsing, light activity, or fake-active (&ldquo;Ghost Online&rdquo;) windows. Numbers = work actions; ! = ghost.</div>
                                        </div>
                                        <div class="sa-track-legend">
                                            <span><i class="sa-sw" style="background:#059669"></i>Verified Work</span>
                                            <span><i class="sa-sw" style="background:#0284c7"></i>Browsing</span>
                                            <span><i class="sa-sw" style="background:#fcd34d"></i>Light</span>
                                            <span><i class="sa-sw" style="background:#dc2626"></i>Ghost Online</span>
                                            @if(!empty($renderBrackets))
                                                <span><i class="sa-sw sa-sw-shift"></i>Shift Window</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div @class(['sa-eng-track-outer', 'has-shifts' => !empty($renderBrackets)])>
                                        @foreach($renderBrackets as $brk)
                                            <div class="sa-shift-bracket" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%">
                                                <span>{{ $brk['label'] }}</span>
                                            </div>
                                        @endforeach
                                        <div class="sa-eng-bar-wrap">
                                            <div class="sa-eng-bar">
                                                @foreach($renderBrackets as $brk)
                                                    <div class="sa-shift-bar-hl" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%" aria-hidden="true"></div>
                                                @endforeach
                                                @foreach($engagementSlots as $slot)
                                                    <div class="sa-eng-slot {{ $slot['css'] }}"
                                                         style="width:{{ $slot['width_pct'] }}%"
                                                         data-width-pct="{{ $slot['width_pct'] }}"
                                                         data-start-ts="{{ $slot['start_ts'] ?? '' }}"
                                                         data-end-ts="{{ $slot['end_ts'] ?? '' }}"
                                                         data-short-label="{{ $slot['short_text'] }}"
                                                         data-zoom-label="{{ $slot['zoom_label'] ?? $slot['short_text'] }}"
                                                         data-info="{{ $slot['info_html'] }}"
                                                         data-period-id=""
                                                         data-review="0"
                                                         data-call-url=""
                                                         data-lead-url="">{{ $slot['short_text'] }}</div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                @if(!empty($timeline['call_pins']))
                                    <div class="sa-track-head is-sticky">
                                        <div class="sa-track-head-info">
                                            <div class="sa-track-head-title">
                                                <span>Answered Call Pins</span>
                                                <span class="sa-track-badge">{{ count($timeline['call_pins']) }} {{ count($timeline['call_pins']) === 1 ? 'call' : 'calls' }}</span>
                                            </div>
                                            <div class="sa-track-head-desc">Shows whether the lead or booking was opened live in the panel during each answered call.</div>
                                        </div>
                                        <div class="sa-track-legend">
                                            <span><i class="sa-dot sa-d-ok"></i>Checked Live (C)</span>
                                            <span><i class="sa-dot sa-d-warn"></i>Late/Unviewed (?)</span>
                                            <span><i class="sa-dot sa-d-bad"></i>Offline Call (!)</span>
                                        </div>
                                    </div>
                                @endif

                                <div @class(['sa-call-pins', 'is-empty' => empty($timeline['call_pins'])])>
                                    @foreach($timeline['call_pins'] as $pin)
                                        <div class="sa-pin pin-{{ $pin['tone'] }}"
                                             style="left:{{ $pin['left_pct'] }}%"
                                             data-left-pct="{{ $pin['left_pct'] }}"
                                             data-ts="{{ $pin['ts'] ?? '' }}"
                                             title="{{ $pin['title'] }}"
                                             data-info="{{ $pin['info_html'] }}"
                                             data-period-id=""
                                             data-review="0"
                                             data-call-url="{{ $pin['call_url'] }}"
                                             data-lead-url="{{ $pin['lead_url'] ?? '' }}">{{ $pin['char'] }}</div>
                                    @endforeach
                                </div>

                                @if(!empty($renderBrackets))
                                    <div class="sa-axis-shift-strip" aria-hidden="true">
                                        @foreach($renderBrackets as $brk)
                                            <div class="sa-axis-shift-seg" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%"></div>
                                        @endforeach
                                    </div>
                                @endif

                                <div class="sa-gantt-axis is-fallback" id="sa-gantt-axis">
                                    @foreach($timeline['axis_ticks'] as $tick)
                                        <span>{{ $tick }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    @if(!empty($timeline['extra_work_sessions']))
                        <div class="sa-extra-strip" id="sa-extra-strip">
                            <span class="sa-extra-title"><i class="sa-sw seg-overtime"></i>Worked Extra · {{ $kpis['off_shift_work'] }}</span>
                            @foreach($timeline['extra_work_sessions'] as $extraSession)
                                <span class="sa-extra-chip" title="{{ $extraSession['context'] }}">
                                    {{ $extraSession['time_range_label'] }} <b>{{ $extraSession['duration_label'] }}</b>
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <div class="sa-detail-banner" id="sa-timeline-detail">
                        <div id="sa-timeline-detail-text">
                            @if($defaultDetail && ! empty($defaultDetail['info_html']))
                                {!! $defaultDetail['info_html'] !!}
                            @else
                                Click any colored segment or call pin above to inspect details.
                            @endif
                        </div>
                        <div class="sa-detail-actions" id="sa-timeline-detail-actions">
                            <a href="#" id="sa-detail-call-link" class="sa-btn-xs" style="display:none">Open Call</a>
                            <a href="#" id="sa-detail-lead-link" class="sa-btn-xs" style="display:none">Open Lead</a>
                            @if(!empty($canReviewUser))
                                <input type="text" id="sa-review-note" class="sa-review-note-input" placeholder="Review note (optional)" maxlength="255" style="display:none">
                                <button type="button" class="sa-btn-xs ok" id="sa-btn-approve" style="display:none">Approve</button>
                                <button type="button" class="sa-btn-xs bad" id="sa-btn-flag" style="display:none">Flag</button>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Inline Unexplained Away Gaps Section (so staff who snoozed the modal can fill gaps anytime) --}}
                @if($isOwnTimeline && count($pendingAwayGaps) > 0)
                    <div class="sa-gaps-panel is-collapsed" id="sa-pending-gaps-section">
                        <div class="sa-gaps-head">
                            <div>
                                <div class="sa-gaps-title">
                                    <b>Unexplained Away Gaps</b>
                                    <span class="sa-pill sa-p-bad" id="sa-gaps-count-badge">{{ count($pendingAwayGaps) }} pending</span>
                                </div>
                                <span class="sa-gaps-sub">Snoozed the popup? Explain your away gaps anytime right here.</span>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <button type="button" class="sa-btn-outline" id="sa-gaps-toggle-btn" aria-expanded="false" aria-controls="sa-inline-gaps-body">Show ({{ count($pendingAwayGaps) }})</button>
                                @if(count($pendingAwayGaps) > 1)
                                    <button type="button" class="sa-btn-primary" id="sa-gaps-save-filled-btn" style="display:none">Save All Filled</button>
                                @endif
                            </div>
                        </div>
                        <div class="sa-gaps-body" id="sa-inline-gaps-body" style="display:none">
                            <div class="pk-away-err" id="sa-inline-gaps-err" style="padding:0 0 10px;background:transparent"></div>
                            <div class="sa-gaps-grid" id="sa-inline-gaps-grid">
                                @foreach($pendingAwayGaps as $gap)
                                    <div class="pk-away-gap-item"
                                         data-period-id="{{ $gap['id'] }}"
                                         data-mode=""
                                         data-call-verified=""
                                         data-gap-start="{{ $gap['gap_start_input'] ?? '' }}"
                                         data-gap-min="{{ $gap['gap_duration_minutes'] ?? '' }}"
                                         data-gap-sec="{{ $gap['gap_duration_seconds'] ?? '' }}">
                                        <div class="pk-away-gap-box">
                                            <div>
                                                <span class="pk-away-gap-type">{{ $gap['label'] ?? 'Away Gap' }}</span>
                                                <span class="pk-away-gap-time">
                                                    {{ $gap['window_label'] ?? '' }}
                                                    @if(! empty($gap['covered_call_label']))
                                                        <span class="pk-dur-sub">{{ $gap['covered_call_label'] }} call deducted</span>
                                                    @endif
                                                </span>
                                            </div>
                                            <span class="pk-dur">{{ $gap['duration_label'] ?? '' }}</span>
                                        </div>
                                        <div class="pk-away-gap-body">
                                            <span class="pk-step-lbl">What were you doing?</span>
                                            <div class="pk-mode-row">
                                                <button type="button" class="pk-mode-btn" data-mode="working">I was working</button>
                                                <button type="button" class="pk-mode-btn" data-mode="break">I was on break</button>
                                            </div>
                                            <div class="pk-related-wrap">
                                                <label class="pk-field-lbl">Reason <span class="pk-req">*</span></label>
                                                <div class="pk-dd" data-selected-cat="">
                                                    <div class="pk-dd-field">
                                                        <input type="text" class="pk-dd-input" placeholder="Search reason..." autocomplete="off">
                                                        <button type="button" class="pk-dd-caret" tabindex="-1" aria-label="Toggle options">&#9662;</button>
                                                    </div>
                                                    <div class="pk-dd-menu"></div>
                                                </div>
                                                <div class="pk-call-verify"></div>
                                                <label class="pk-field-lbl">Brief details <span class="pk-req">*</span></label>
                                                <textarea rows="2" class="pk-away-input pk-gap-note" placeholder="Briefly explain what happened (required, min 5 chars)..." maxlength="500"></textarea>
                                                <div class="pk-away-gap-foot">
                                                    <span class="pk-gap-err"></span>
                                                    <button type="button" class="pk-away-save-one">Save</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Structured Activity Log with Highlighted Offline Gaps, Breaks, Idle & Anomalies --}}
                @php
                    $feedCollection = collect($timeline['feed']);
                    $feedTotalCount = $feedCollection->count();
                    $logFeed = $feedCollection
                        ->reverse()
                        ->sortByDesc(fn ($it) => [
                            (int) ($it['start_ts'] ?? $it['ts'] ?? 0),
                            (int) ($it['end_ts'] ?? $it['start_ts'] ?? $it['ts'] ?? 0),
                        ])
                        ->values();

                    $formatQuickDur = static function (int $sec): string {
                        if ($sec <= 0) {
                            return '';
                        }
                        if ($sec < 60) {
                            return $sec.'s';
                        }
                        $mins = (int) round($sec / 60);
                        if ($mins < 60) {
                            return $mins.'m';
                        }
                        $h = intdiv($mins, 60);
                        $m = $mins % 60;

                        return $m > 0 ? ($h.'h '.$m.'m') : ($h.'h');
                    };

                    $hlStats = [];
                    foreach (['offline', 'break', 'idle', 'anomaly', 'extra'] as $hk) {
                        $matched = $feedCollection->filter(fn ($it) => ($it['highlight_kind'] ?? null) === $hk);
                        $hlStats[$hk] = [
                            'count' => $matched->count(),
                            'dur' => $formatQuickDur((int) $matched->sum(fn ($it) => (int) ($it['duration_seconds'] ?? 0))),
                        ];
                    }

                    $actionTypeCounts = $feedCollection->countBy(fn ($it) => $it['action_type'] ?? 'other');
                    $actionTypeOptions = [
                        'work_action' => 'Work Action',
                        'record_view' => 'Record View',
                        'call' => 'Call',
                        'away_gap' => 'Offline / Break / Idle',
                        'auth' => 'Auth',
                        'extra_work' => 'Worked Extra',
                    ];
                    if ($canManageAll) {
                        $actionTypeOptions['anomaly'] = 'Anomaly';
                    }

                    $statusOptions = $feedCollection
                        ->pluck('right_text')
                        ->filter(fn ($v) => is_string($v) && trim($v) !== '')
                        ->unique()
                        ->values()
                        ->all();
                @endphp
                <div class="sa-events-card">
                    <div class="sa-events-toolbar" id="sa-feed-filters">
                        <div class="sa-events-heading">
                            <b>Activity Log</b>
                            <span class="sa-events-count" id="sa-events-visible-count">
                                @if($feedTotalCount > 0)
                                    Showing {{ $feedTotalCount }} of {{ $feedTotalCount }}
                                @else
                                    0 events
                                @endif
                            </span>
                        </div>
                        @if($feedTotalCount > 0)
                            <div class="sa-events-filters">
                                <input type="search"
                                       id="sa-filter-search"
                                       class="sa-input sa-events-filter-input"
                                       placeholder="Search activity..."
                                       aria-label="Search activity">
                                <select id="sa-filter-shift" class="sa-input sa-events-filter-select js-select" aria-label="Filter by shift">
                                    <option value="">All Shifts</option>
                                    <option value="on_shift">On-Shift</option>
                                    <option value="off_shift">Off-Shift</option>
                                </select>
                                <select id="sa-filter-action-type" class="sa-input sa-events-filter-select js-select" aria-label="Filter by category">
                                    <option value="">All Categories</option>
                                    @foreach($actionTypeOptions as $atKey => $atLabel)
                                        @php $atCount = (int) ($actionTypeCounts[$atKey] ?? 0); @endphp
                                        <option value="{{ $atKey }}">{{ $atLabel }} ({{ $atCount }})</option>
                                    @endforeach
                                </select>
                                @if($canManageAll)
                                    <select id="sa-filter-device" class="sa-input sa-events-filter-select js-select" aria-label="Filter by device">
                                        <option value="">All Devices</option>
                                        <option value="desktop">Laptop</option>
                                        <option value="mobile">Phone</option>
                                        <option value="unknown">Unknown</option>
                                    </select>
                                @endif
                                @if(!empty($statusOptions))
                                    <select id="sa-filter-status" class="sa-input sa-events-filter-select js-select" aria-label="Filter by status">
                                        <option value="">All Statuses</option>
                                        @foreach($statusOptions as $stLabel)
                                            <option value="{{ strtolower($stLabel) }}">{{ $stLabel }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button type="button" class="sa-btn-outline" id="sa-log-sort" data-order="desc" title="Toggle chronological order">Newest first &darr;</button>
                                <button type="button" class="sa-btn-outline" id="sa-filter-reset" style="display:none">Reset</button>
                            </div>
                        @endif
                    </div>

                    @if($feedTotalCount > 0)
                        <div class="sa-log-highlights" id="sa-log-highlights" role="toolbar" aria-label="Quick activity highlights">
                            <button type="button" class="sa-hl-chip active" data-hl-filter="all">
                                All <span class="sa-hl-meta">{{ $feedTotalCount }}</span>
                            </button>
                            <button type="button" class="sa-hl-chip tone-offline{{ $hlStats['offline']['count'] === 0 ? ' is-empty' : '' }}" data-hl-filter="hl:offline">
                                <span class="sa-hl-dot"></span>
                                Offline Gaps
                                <span class="sa-hl-meta">{{ $hlStats['offline']['count'] }}@if($hlStats['offline']['dur'] !== '') &middot; {{ $hlStats['offline']['dur'] }}@endif</span>
                            </button>
                            <button type="button" class="sa-hl-chip tone-break{{ $hlStats['break']['count'] === 0 ? ' is-empty' : '' }}" data-hl-filter="hl:break">
                                <span class="sa-hl-dot"></span>
                                Breaks
                                <span class="sa-hl-meta">{{ $hlStats['break']['count'] }}@if($hlStats['break']['dur'] !== '') &middot; {{ $hlStats['break']['dur'] }}@endif</span>
                            </button>
                            <button type="button" class="sa-hl-chip tone-idle{{ $hlStats['idle']['count'] === 0 ? ' is-empty' : '' }}" data-hl-filter="hl:idle">
                                <span class="sa-hl-dot"></span>
                                Idle
                                <span class="sa-hl-meta">{{ $hlStats['idle']['count'] }}@if($hlStats['idle']['dur'] !== '') &middot; {{ $hlStats['idle']['dur'] }}@endif</span>
                            </button>
                            @if($hlStats['extra']['count'] > 0)
                                <button type="button" class="sa-hl-chip tone-extra" data-hl-filter="hl:extra">
                                    <span class="sa-hl-dot"></span>
                                    Worked Extra
                                    <span class="sa-hl-meta">{{ $hlStats['extra']['count'] }}@if($hlStats['extra']['dur'] !== '') &middot; {{ $hlStats['extra']['dur'] }}@endif</span>
                                </button>
                            @endif
                            @if($canManageAll && $hlStats['anomaly']['count'] > 0)
                                <button type="button" class="sa-hl-chip tone-anomaly" data-hl-filter="hl:anomaly">
                                    <span class="sa-hl-dot"></span>
                                    Anomalies
                                    <span class="sa-hl-meta">{{ $hlStats['anomaly']['count'] }}@if($hlStats['anomaly']['dur'] !== '') &middot; {{ $hlStats['anomaly']['dur'] }}@endif</span>
                                </button>
                            @endif

                            @if(((int) ($actionTypeCounts['call'] ?? 0) + (int) ($actionTypeCounts['record_view'] ?? 0) + (int) ($actionTypeCounts['work_action'] ?? 0)) > 0)
                                <span class="sa-hl-sep" aria-hidden="true"></span>
                                @if((int) ($actionTypeCounts['call'] ?? 0) > 0)
                                    <button type="button" class="sa-hl-chip" data-hl-filter="type:call">
                                        Calls <span class="sa-hl-meta">{{ (int) $actionTypeCounts['call'] }}</span>
                                    </button>
                                @endif
                                @if((int) ($actionTypeCounts['record_view'] ?? 0) > 0)
                                    <button type="button" class="sa-hl-chip" data-hl-filter="type:record_view">
                                        Record Views <span class="sa-hl-meta">{{ (int) $actionTypeCounts['record_view'] }}</span>
                                    </button>
                                @endif
                                @if((int) ($actionTypeCounts['work_action'] ?? 0) > 0)
                                    <button type="button" class="sa-hl-chip" data-hl-filter="type:work_action">
                                        Work Actions <span class="sa-hl-meta">{{ (int) $actionTypeCounts['work_action'] }}</span>
                                    </button>
                                @endif
                            @endif
                        </div>
                    @endif

                    <div class="sa-log-wrap" id="sa-activity-feed">
                        @if($feedTotalCount > 0)
                            <div class="sa-log-head" id="sa-log-head" aria-hidden="true">
                                <div>Time Window</div>
                                <div>Category</div>
                                <div>Activity &amp; Context</div>
                                <div class="sa-log-head-right">Status</div>
                            </div>
                            <ul class="sa-log-list" id="sa-log-list">
                                @foreach($logFeed as $item)
                                    @php
                                        $isAnomalyRow = in_array('anomaly', $item['tags'] ?? [], true);
                                        $highlightKind = $item['highlight_kind'] ?? ($isAnomalyRow ? 'anomaly' : null);
                                        $shiftKey = in_array('off_shift', $item['tags'] ?? [], true) ? 'off_shift' : 'on_shift';
                                        $shiftLabel = $item['shift_label'] ?? ($shiftKey === 'off_shift' ? 'Off-Shift' : 'On-Shift');
                                        $actionTypeKey = $item['action_type'] ?? 'other';
                                        $actionTypeLabel = $item['action_type_label'] ?? ($item['type_label'] ?? $item['badge_text']);
                                        $actionTypeTone = $item['action_type_tone'] ?? ($item['type_tone'] ?? $item['badge_tone']);
                                        $subTypeLabel = $item['type_label'] ?? null;

                                        // Use vivid, explicit category badge labels for highlighted gaps/breaks/idle
                                        if ($highlightKind === 'offline') {
                                            $primaryCatLabel = $subTypeLabel === 'Late Login' ? 'Late Login' : 'Offline Gap';
                                            $primaryCatTone = 'bad';
                                            $showSubType = false;
                                        } elseif ($highlightKind === 'break') {
                                            $primaryCatLabel = $subTypeLabel ?: 'Break';
                                            $primaryCatTone = $actionTypeTone === 'warn' ? 'warn' : 'info';
                                            $showSubType = false;
                                        } elseif ($highlightKind === 'extra') {
                                            $primaryCatLabel = 'Worked Extra';
                                            $primaryCatTone = 'extra';
                                            $showSubType = false;
                                        } elseif ($highlightKind === 'idle') {
                                            $primaryCatLabel = 'Idle';
                                            $primaryCatTone = 'warn';
                                            $showSubType = false;
                                        } else {
                                            $primaryCatLabel = $actionTypeLabel;
                                            $primaryCatTone = $actionTypeTone;
                                            $showSubType = $subTypeLabel
                                                && strcasecmp($subTypeLabel, $primaryCatLabel) !== 0
                                                && ! in_array($subTypeLabel, ['View', 'Action'], true);
                                        }

                                        $deviceKey = ! empty($item['device']) ? strtolower((string) $item['device']) : 'unknown';
                                        $statusKey = strtolower(trim((string) ($item['right_text'] ?? '')));
                                        $hasRange = ! empty($item['has_range']) && ! empty($item['end_time']);
                                        $startTs = (int) ($item['start_ts'] ?? $item['ts'] ?? 0);
                                        $endTs = (int) ($item['end_ts'] ?? $startTs);
                                        $subEvents = is_array($item['sub_events'] ?? null) ? array_reverse($item['sub_events']) : [];
                                        $hlClass = $highlightKind ? (' is-hl-'.$highlightKind) : '';
                                    @endphp
                                    <li class="sa-log-row sa-feed-row{{ $hlClass }}{{ $isAnomalyRow ? ' sa-event-row-alert' : '' }}"
                                        data-tags="{{ implode(' ', $item['tags']) }}"
                                        data-highlight="{{ $highlightKind ?? '' }}"
                                        data-shift="{{ $shiftKey }}"
                                        data-action-type="{{ $actionTypeKey }}"
                                        data-device="{{ $deviceKey }}"
                                        data-status="{{ $statusKey }}"
                                        data-ts="{{ $startTs }}"
                                        data-start-ts="{{ $startTs }}"
                                        data-end-ts="{{ $endTs }}"
                                        @if($item['period_id']) data-feed-period="{{ $item['period_id'] }}" @endif>
                                        <div class="sa-log-time">
                                            @if($hasRange)
                                                <div class="sa-log-range">
                                                    <span class="sa-log-start">{{ $item['time'] }}</span>
                                                    <span class="sa-log-sep" aria-hidden="true">&ndash;</span>
                                                    <span class="sa-log-end{{ !empty($item['is_ongoing']) ? ' is-now' : '' }}">{{ $item['end_time'] }}</span>
                                                </div>
                                            @else
                                                <div class="sa-log-point">{{ $item['time'] }}</div>
                                            @endif
                                            @if(!empty($item['duration_label']) || !empty($item['duration_sub']))
                                                <div class="sa-log-dur-meta">
                                                    @if(!empty($item['duration_label']))
                                                        <span class="sa-log-dur">{{ $item['duration_label'] }}</span>
                                                    @endif
                                                    @if(!empty($item['duration_sub']))
                                                        <span class="sa-log-dur-sub">{{ $item['duration_sub'] }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>

                                        <div class="sa-log-cat">
                                            <div class="sa-log-cat-row">
                                                <span class="sa-pill sa-p-{{ $primaryCatTone }}"><span class="sa-dot"></span>{{ $primaryCatLabel }}</span>
                                                @if($showSubType)
                                                    <span class="sa-log-subtype">{{ $subTypeLabel }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="sa-log-main">
                                            <div class="sa-log-details">{!! $item['details_html'] ?? $item['html'] !!}</div>
                                            <div class="sa-log-tags">
                                                <span class="sa-log-tag-pill{{ !empty($item['is_extra_work']) ? ' is-extra' : ($shiftKey === 'off_shift' ? ' is-offshift' : '') }}">{{ $shiftLabel }}</span>
                                                @if($canManageAll && !empty($item['device_label']))
                                                    <span class="sa-log-tag-pill{{ ($item['device'] ?? '') === 'mobile' ? ' is-mobile' : '' }}">{{ $item['device_label'] }}</span>
                                                @endif
                                            </div>
                                            @if(count($subEvents) > 1)
                                                <details class="sa-log-subviews">
                                                    <summary>{{ count($subEvents) }} view intervals ({{ $item['time_range_label'] ?? '' }})</summary>
                                                    <ul class="sa-log-sublist">
                                                        @foreach($subEvents as $sub)
                                                            <li>
                                                                <span class="sa-log-sub-time">{{ $sub['time_range_label'] }}</span>
                                                                <span class="sa-log-sub-dur">{{ $sub['duration_label'] }}</span>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            @endif
                                        </div>

                                        <div class="sa-log-aside">
                                            <span class="sa-pill sa-p-{{ $item['right_tone'] }} sa-feed-status-pill">{{ $item['right_text'] }}</span>
                                            @if(!empty($canReviewUser) && !empty($item['can_review']) && !empty($item['period_id']))
                                                <div class="sa-tbl-actions">
                                                    <button type="button" class="sa-btn-xs ok sa-inline-review" data-period="{{ $item['period_id'] }}" data-decision="approved">Approve</button>
                                                    <button type="button" class="sa-btn-xs bad sa-inline-review" data-period="{{ $item['period_id'] }}" data-decision="flagged">Flag</button>
                                                </div>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="sa-feed-empty" id="sa-feed-filter-empty" style="display:none">
                                No activity matches the active filters or zoomed time window.
                            </div>
                        @else
                            <div class="sa-feed-empty">No panel activity, calls, or away gaps recorded for this date.</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('script')
<script>
(function () {
    'use strict';

    var reviewUrlTemplate = @json($reviewUrlTemplate);
    var csrf = $('meta[name="csrf-token"]').attr('content');
    var activePeriodId = @json(($defaultDetail && !empty($defaultDetail['period_id']) && (!empty($defaultDetail['can_review']) || !empty($defaultDetail['is_away_gap'])) && !empty($canReviewUser)) ? $defaultDetail['period_id'] : '');

    var switcher = document.getElementById('sa-emp-switcher');
    if (switcher) {
        var navigateSwitcher = function () {
            if (switcher.value) window.location.href = switcher.value;
        };
        switcher.addEventListener('change', navigateSwitcher);
        if (window.jQuery) jQuery(switcher).on('change', navigateSwitcher);
    }

    function updateInspectorButtons(periodId, canReview, callUrl, leadUrl) {
        activePeriodId = canReview ? (periodId || '') : '';
        var btnApp = document.getElementById('sa-btn-approve');
        var btnFlg = document.getElementById('sa-btn-flag');
        var noteInp = document.getElementById('sa-review-note');
        var callLink = document.getElementById('sa-detail-call-link');
        var leadLink = document.getElementById('sa-detail-lead-link');

        if (noteInp) {
            noteInp.style.display = (canReview && periodId) ? 'inline-block' : 'none';
            noteInp.value = '';
        }
        if (btnApp) btnApp.style.display = (canReview && periodId) ? 'inline-block' : 'none';
        if (btnFlg) btnFlg.style.display = (canReview && periodId) ? 'inline-block' : 'none';

        if (callLink) {
            callLink.style.display = callUrl ? 'inline-block' : 'none';
            if (callUrl) callLink.href = callUrl;
        }
        if (leadLink) {
            leadLink.style.display = leadUrl ? 'inline-block' : 'none';
            if (leadUrl) leadLink.href = leadUrl;
        }
    }

    updateInspectorButtons(activePeriodId, !!activePeriodId, '', '');

    var lastSelectedTimelineEl = null;

    document.querySelectorAll('.sa-seg[data-info], .sa-eng-slot[data-info], .sa-pin[data-info]').forEach(function (el) {
        el.addEventListener('click', function () {
            lastSelectedTimelineEl = el;
            document.querySelectorAll('.sa-pin').forEach(function (p) { p.classList.remove('active'); });
            document.querySelectorAll('.sa-seg, .sa-eng-slot').forEach(function (s) { s.classList.remove('is-selected'); });
            if (el.classList.contains('sa-pin')) el.classList.add('active');
            if (el.classList.contains('sa-seg') || el.classList.contains('sa-eng-slot')) el.classList.add('is-selected');

            var box = document.getElementById('sa-timeline-detail-text');
            if (box) box.innerHTML = el.getAttribute('data-info') || '';

            updateInspectorButtons(
                el.getAttribute('data-period-id') || '',
                el.getAttribute('data-review') === '1',
                el.getAttribute('data-call-url') || '',
                el.getAttribute('data-lead-url') || ''
            );
        });
    });

    function submitReview(periodId, decision, reviewNote) {
        if (!periodId) return;
        var url = reviewUrlTemplate.replace('__PERIOD__', encodeURIComponent(periodId));
        var payload = { decision: decision };
        if (reviewNote && String(reviewNote).trim() !== '') {
            payload.review_note = String(reviewNote).trim();
        }
        $.ajax({
            url: url,
            type: 'POST',
            dataType: 'json',
            data: payload,
            headers: { 'X-CSRF-TOKEN': csrf },
            success: function (res) {
                var label = (res && res.data && res.data.review_label) ? res.data.review_label : (decision === 'approved' ? 'Approved' : 'Flagged');
                var box = document.getElementById('sa-timeline-detail-text');
                if (box && activePeriodId === periodId) {
                    box.innerHTML = box.innerHTML.replace(/Pending Review|Approved|Flagged/g, label);
                }
                document.querySelectorAll('.sa-seg[data-period-id="' + periodId + '"]').forEach(function (seg) {
                    var info = seg.getAttribute('data-info') || '';
                    seg.setAttribute('data-info', info.replace(/Pending Review|Approved|Flagged/g, label));
                });
                document.querySelectorAll('.sa-feed-row[data-feed-period="' + periodId + '"]').forEach(function (row) {
                    row.setAttribute('data-status', String(label || '').toLowerCase());
                    var pill = row.querySelector('.sa-feed-status-pill');
                    if (pill) {
                        pill.textContent = label;
                        pill.className = 'sa-pill sa-feed-status-pill ' + (decision === 'approved' ? 'sa-p-ok' : 'sa-p-bad');
                    }
                });
                var noteEl = document.getElementById('sa-review-note');
                if (noteEl && activePeriodId === periodId) {
                    noteEl.value = '';
                }
                if (window.toastr) {
                    toastr.success(res.message || 'Updated.');
                }
            }
        });
    }

    var btnApprove = document.getElementById('sa-btn-approve');
    var btnFlag = document.getElementById('sa-btn-flag');
    if (btnApprove) btnApprove.addEventListener('click', function () {
        var noteVal = (document.getElementById('sa-review-note') || {}).value || '';
        submitReview(activePeriodId, 'approved', noteVal);
    });
    if (btnFlag) btnFlag.addEventListener('click', function () {
        var noteVal = (document.getElementById('sa-review-note') || {}).value || '';
        submitReview(activePeriodId, 'flagged', noteVal);
    });

    document.querySelectorAll('.sa-inline-review').forEach(function (btn) {
        btn.addEventListener('click', function () {
            submitReview(btn.getAttribute('data-period'), btn.getAttribute('data-decision'));
        });
    });

    // Activity Log filters, highlight quick-chips, chronological sort & zoom window sync
    var feedWindowStartTs = null;
    var feedWindowEndTs = null;
    var activeHlFilter = 'all';
    var logListEl = document.getElementById('sa-log-list');
    var logHeadEl = document.getElementById('sa-log-head');
    var logSortBtn = document.getElementById('sa-log-sort');
    var hlChips = Array.prototype.slice.call(document.querySelectorAll('#sa-log-highlights .sa-hl-chip'));
    var filterSearchEl = document.getElementById('sa-filter-search');
    var filterShiftEl = document.getElementById('sa-filter-shift');
    var filterActionTypeEl = document.getElementById('sa-filter-action-type');
    var filterDeviceEl = document.getElementById('sa-filter-device');
    var filterStatusEl = document.getElementById('sa-filter-status');
    var filterResetBtn = document.getElementById('sa-filter-reset');

    function syncHighlightChipActive() {
        hlChips.forEach(function (chip) {
            chip.classList.toggle('active', (chip.getAttribute('data-hl-filter') || 'all') === activeHlFilter);
        });
    }

    function applyFeedFilters() {
        var rows = document.querySelectorAll('#sa-activity-feed .sa-feed-row');
        var q = filterSearchEl ? filterSearchEl.value.trim().toLowerCase() : '';
        var shiftVal = filterShiftEl ? filterShiftEl.value : '';
        var actionTypeVal = filterActionTypeEl ? filterActionTypeEl.value : '';
        var deviceVal = filterDeviceEl ? filterDeviceEl.value : '';
        var statusVal = filterStatusEl ? filterStatusEl.value : '';
        var hasActiveFilter = !!(q || shiftVal || actionTypeVal || deviceVal || statusVal || activeHlFilter !== 'all');

        if (filterResetBtn) {
            filterResetBtn.style.display = hasActiveFilter ? 'inline-flex' : 'none';
        }

        var visibleCount = 0;
        rows.forEach(function (row) {
            var matchesShift = !shiftVal || (row.getAttribute('data-shift') || '') === shiftVal;
            var matchesActionType = !actionTypeVal || (row.getAttribute('data-action-type') || '') === actionTypeVal;
            var matchesDevice = !deviceVal || (row.getAttribute('data-device') || '') === deviceVal;
            var matchesStatus = !statusVal || (row.getAttribute('data-status') || '') === statusVal;
            var matchesSearch = !q || (row.textContent || '').toLowerCase().indexOf(q) !== -1;
            var matchesHighlight = true;
            if (activeHlFilter && activeHlFilter !== 'all') {
                if (activeHlFilter.indexOf('hl:') === 0) {
                    matchesHighlight = (row.getAttribute('data-highlight') || '') === activeHlFilter.slice(3);
                } else if (activeHlFilter.indexOf('type:') === 0) {
                    matchesHighlight = (row.getAttribute('data-action-type') || '') === activeHlFilter.slice(5);
                }
            }
            var matchesWindow = true;
            if (feedWindowStartTs !== null && feedWindowEndTs !== null) {
                var rowStartTs = parseInt(row.getAttribute('data-start-ts') || row.getAttribute('data-ts') || '', 10);
                var rowEndTs = parseInt(row.getAttribute('data-end-ts') || String(rowStartTs), 10);
                if (!isNaN(rowStartTs)) {
                    if (isNaN(rowEndTs) || rowEndTs < rowStartTs) rowEndTs = rowStartTs;
                    matchesWindow = rowEndTs >= feedWindowStartTs && rowStartTs <= feedWindowEndTs;
                }
            }
            var show = matchesShift && matchesActionType && matchesDevice && matchesStatus && matchesSearch && matchesHighlight && matchesWindow;
            row.classList.toggle('is-hidden', !show);
            if (show) visibleCount++;
        });
        if (logListEl) {
            logListEl.style.display = visibleCount === 0 ? 'none' : '';
        }
        if (logHeadEl) {
            logHeadEl.style.display = visibleCount === 0 ? 'none' : '';
        }
        var emptyEl = document.getElementById('sa-feed-filter-empty');
        if (emptyEl) {
            emptyEl.style.display = (rows.length > 0 && visibleCount === 0) ? 'block' : 'none';
        }
        var countEl = document.getElementById('sa-events-visible-count');
        if (countEl) {
            countEl.textContent = 'Showing ' + visibleCount + ' of ' + rows.length;
        }
    }

    hlChips.forEach(function (chip) {
        chip.addEventListener('click', function () {
            var val = chip.getAttribute('data-hl-filter') || 'all';
            activeHlFilter = (val !== 'all' && activeHlFilter === val) ? 'all' : val;
            if (filterActionTypeEl && activeHlFilter !== 'all') {
                filterActionTypeEl.value = '';
                syncFilterSelectUi(filterActionTypeEl);
            }
            syncHighlightChipActive();
            applyFeedFilters();
        });
    });

    if (logSortBtn && logListEl) {
        logSortBtn.addEventListener('click', function () {
            var nextOrder = logSortBtn.getAttribute('data-order') === 'asc' ? 'desc' : 'asc';
            logSortBtn.setAttribute('data-order', nextOrder);
            logSortBtn.innerHTML = nextOrder === 'asc' ? 'Oldest first &uarr;' : 'Newest first &darr;';
            var items = Array.prototype.slice.call(logListEl.querySelectorAll('.sa-feed-row'));
            items.sort(function (a, b) {
                var aStart = parseInt(a.getAttribute('data-start-ts') || a.getAttribute('data-ts') || '0', 10);
                var bStart = parseInt(b.getAttribute('data-start-ts') || b.getAttribute('data-ts') || '0', 10);
                var aEnd = parseInt(a.getAttribute('data-end-ts') || String(aStart), 10);
                var bEnd = parseInt(b.getAttribute('data-end-ts') || String(bStart), 10);
                var diff = (aStart - bStart) || (aEnd - bEnd);
                return nextOrder === 'asc' ? diff : -diff;
            });
            items.forEach(function (it) {
                var subList = it.querySelector('.sa-log-sublist');
                if (subList) {
                    Array.prototype.slice.call(subList.children).reverse().forEach(function (sub) { subList.appendChild(sub); });
                }
                logListEl.appendChild(it);
            });
        });
    }

    function syncFilterSelectUi(sel) {
        if (sel && window.jQuery && jQuery(sel).hasClass('select2-hidden-accessible')) {
            jQuery(sel).trigger('change.select2');
        }
    }

    function bindFilterSelect(sel, handler) {
        if (!sel) return;
        sel.addEventListener('change', handler);
        if (window.jQuery) jQuery(sel).on('change.saFeedFilter', handler);
    }

    if (filterSearchEl) filterSearchEl.addEventListener('input', applyFeedFilters);
    bindFilterSelect(filterActionTypeEl, function () {
        if (filterActionTypeEl.value) {
            activeHlFilter = 'all';
            syncHighlightChipActive();
        }
        applyFeedFilters();
    });
    [filterShiftEl, filterDeviceEl, filterStatusEl].forEach(function (sel) {
        bindFilterSelect(sel, applyFeedFilters);
    });
    if (filterResetBtn) {
        filterResetBtn.addEventListener('click', function () {
            activeHlFilter = 'all';
            syncHighlightChipActive();
            if (filterSearchEl) filterSearchEl.value = '';
            if (filterShiftEl) filterShiftEl.value = '';
            if (filterActionTypeEl) filterActionTypeEl.value = '';
            if (filterDeviceEl) filterDeviceEl.value = '';
            if (filterStatusEl) filterStatusEl.value = '';
            [filterShiftEl, filterActionTypeEl, filterDeviceEl, filterStatusEl].forEach(syncFilterSelectUi);
            applyFeedFilters();
        });
    }

    // Interactive Timeline Zoom, Pan, Box-Select, Crosshair & Dynamic Axis
    (function initTimelineZoom() {
        var wrap = document.getElementById('sa-gantt-wrap');
        var viewport = document.getElementById('sa-gantt-viewport');
        var scrollPad = document.getElementById('sa-gantt-scroll-pad');
        var canvas = document.getElementById('sa-gantt-canvas');
        var axisEl = document.getElementById('sa-gantt-axis');
        var gridEl = document.getElementById('sa-gantt-gridlines');
        var crosshairEl = document.getElementById('sa-gantt-crosshair');
        var crosshairLbl = crosshairEl ? crosshairEl.querySelector('span') : null;
        var selectBoxEl = document.getElementById('sa-zoom-select-box');
        var selectBoxLbl = selectBoxEl ? selectBoxEl.querySelector('span') : null;

        if (!viewport || !scrollPad || !canvas || !axisEl) return;

        var btnOut = document.getElementById('sa-zoom-out');
        var btnIn = document.getElementById('sa-zoom-in');
        var btnLevel = document.getElementById('sa-zoom-level');
        var btnReset = document.getElementById('sa-zoom-reset');
        var btnFitShift = document.getElementById('sa-zoom-fit-shift');
        var btnSyncFeed = document.getElementById('sa-zoom-sync-feed');
        var rangeEl = document.getElementById('sa-zoom-range');
        var hintEl = document.getElementById('sa-zoom-hint');
        var presetBtns = Array.prototype.slice.call(document.querySelectorAll('#sa-zoom-presets .sa-zoom-pill[data-zoom]'));
        var segEls = Array.prototype.slice.call(canvas.querySelectorAll('.sa-seg'));
        var engSlotEls = Array.prototype.slice.call(canvas.querySelectorAll('.sa-eng-slot'));

        var PAD = 12;
        var MIN_ZOOM = 1;
        var MAX_ZOOM = 64;
        var STEP_LEVELS = [1, 1.5, 2, 3, 4, 6, 8, 12, 16, 24, 32, 48, 64];
        var axisStartSec = parseInt(viewport.getAttribute('data-axis-start-sec') || String(8 * 3600), 10);
        var axisEndSec = parseInt(viewport.getAttribute('data-axis-end-sec') || String(22 * 3600), 10);
        var axisStartTs = parseInt(viewport.getAttribute('data-axis-start-ts') || '0', 10);
        var axisEndTs = parseInt(viewport.getAttribute('data-axis-end-ts') || '0', 10);
        var totalAxisSec = Math.max(60, axisEndSec - axisStartSec);
        var shiftLeftPct = parseFloat(viewport.getAttribute('data-shift-left') || '');
        var shiftWidthPct = parseFloat(viewport.getAttribute('data-shift-width') || '');

        var zoom = 1;
        var syncFeed = false;
        var suppressNextClick = false;
        var hoverInsideWrap = false;
        var lastAxisCanvasW = 0;

        function clamp(val, min, max) {
            return Math.max(min, Math.min(max, val));
        }

        function pad2(n) {
            return n < 10 ? '0' + n : String(n);
        }

        function formatAxisSec(sec, includeSeconds) {
            var s = clamp(Math.round(sec), 0, 86399);
            var h = Math.floor(s / 3600);
            var m = Math.floor((s % 3600) / 60);
            var rem = s % 60;
            var h12 = h % 12 || 12;
            var ampm = h >= 12 ? ' PM' : ' AM';
            if (includeSeconds) {
                return h12 + ':' + pad2(m) + ':' + pad2(rem) + ampm;
            }
            return h12 + ':' + pad2(m) + ampm;
        }

        function formatZoomLabel(z) {
            if (Math.abs(z - Math.round(z)) < 0.05) {
                return Math.round(z) + '×';
            }
            return z.toFixed(1) + '×';
        }

        function getBaseWidth() {
            return Math.max(120, viewport.clientWidth - PAD * 2);
        }

        function getCanvasWidth() {
            return getBaseWidth() * zoom;
        }

        function getVisibleFractionRange() {
            var cw = getCanvasWidth();
            var vpW = viewport.clientWidth;
            if (zoom <= 1.001 || cw <= 0) {
                return { start: 0, end: 1 };
            }
            var fStart = clamp((viewport.scrollLeft - PAD) / cw, 0, 1);
            var fEnd = clamp((viewport.scrollLeft + vpW - PAD) / cw, 0, 1);
            return { start: fStart, end: fEnd };
        }

        function updateVisibleRangeUI() {
            var range = getVisibleFractionRange();
            var sSec = axisStartSec + range.start * totalAxisSec;
            var eSec = axisStartSec + range.end * totalAxisSec;
            if (rangeEl) {
                rangeEl.textContent = formatAxisSec(sSec, false) + ' – ' + formatAxisSec(eSec, false);
                rangeEl.classList.toggle('is-zoomed', zoom > 1.001);
            }
            if (syncFeed && zoom > 1.001 && axisEndTs > axisStartTs) {
                var tsSpan = axisEndTs - axisStartTs;
                feedWindowStartTs = Math.floor(axisStartTs + range.start * tsSpan) - 60;
                feedWindowEndTs = Math.ceil(axisStartTs + range.end * tsSpan) + 60;
                applyFeedFilters();
            } else if (feedWindowStartTs !== null || feedWindowEndTs !== null) {
                feedWindowStartTs = null;
                feedWindowEndTs = null;
                applyFeedFilters();
            }
        }

        function renderAxisAndGrid(cw) {
            if (Math.abs(cw - lastAxisCanvasW) < 2 && !axisEl.classList.contains('is-fallback')) {
                return;
            }
            lastAxisCanvasW = cw;
            axisEl.classList.remove('is-fallback');

            var hoursSpan = totalAxisSec / 3600;
            var pxPerHour = cw / Math.max(0.1, hoursSpan);
            var candidateSteps = [1, 2, 5, 10, 15, 30, 60, 120, 180, 240];
            var stepMin = candidateSteps[candidateSteps.length - 1];
            for (var i = 0; i < candidateSteps.length; i++) {
                var minTickPx = candidateSteps[i] >= 60 ? 64 : 84;
                if ((candidateSteps[i] / 60) * pxPerHour >= minTickPx) {
                    stepMin = candidateSteps[i];
                    break;
                }
            }
            var stepSec = stepMin * 60;

            var ticks = [];
            ticks.push({ sec: axisStartSec, cls: 'is-start' });
            var firstInterior = Math.ceil(axisStartSec / stepSec) * stepSec;
            if (firstInterior <= axisStartSec) firstInterior += stepSec;

            var minEdgePx = stepMin >= 60 ? 64 : 84;
            for (var t = firstInterior; t < axisEndSec; t += stepSec) {
                var frac = (t - axisStartSec) / totalAxisSec;
                var pxPos = frac * cw;
                if (pxPos >= minEdgePx && (cw - pxPos) >= minEdgePx) {
                    ticks.push({ sec: t, cls: '' });
                }
            }
            ticks.push({ sec: axisEndSec, cls: 'is-end' });

            var axisHtml = '';
            var gridHtml = '';
            for (var j = 0; j < ticks.length; j++) {
                var tk = ticks[j];
                var pct = ((tk.sec - axisStartSec) / totalAxisSec) * 100;
                var pctStr = pct.toFixed(4) + '%';
                axisHtml += '<span class="sa-axis-tick' + (tk.cls ? ' ' + tk.cls : '') + '" style="left:' + pctStr + '">' + formatAxisSec(tk.sec, false).replace(':00 ', ' ') + '</span>';
                if (tk.cls === '') {
                    gridHtml += '<i style="left:' + pctStr + '"></i>';
                }
            }
            axisEl.innerHTML = axisHtml;
            if (gridEl) gridEl.innerHTML = gridHtml;
        }

        function updateDynamicLabels(cw) {
            segEls.forEach(function (seg) {
                var wp = parseFloat(seg.getAttribute('data-width-pct') || '0');
                var px = (wp / 100) * cw;
                var fullLbl = seg.getAttribute('data-label-full') || '';
                var shortLbl = seg.getAttribute('data-label-short') || '';
                var defLbl = seg.getAttribute('data-label-default') || '';
                var txt = '';
                if (zoom <= 1.001) {
                    txt = defLbl;
                } else if (px >= 94 && fullLbl) {
                    txt = fullLbl;
                } else if (px >= 28 && shortLbl) {
                    txt = shortLbl;
                }
                if (seg.textContent !== txt) {
                    seg.textContent = txt;
                }
            });

            engSlotEls.forEach(function (slot) {
                var wp = parseFloat(slot.getAttribute('data-width-pct') || '0');
                var px = (wp / 100) * cw;
                var zoomLbl = slot.getAttribute('data-zoom-label') || '';
                var shortLbl = slot.getAttribute('data-short-label') || '';
                var txt = '';
                if (zoom > 1.001 && px >= 48 && zoomLbl) {
                    txt = zoomLbl;
                } else if (px >= 11 && shortLbl) {
                    txt = shortLbl;
                }
                if (slot.textContent !== txt) {
                    slot.textContent = txt;
                }
            });
        }

        function updateToolbarUI() {
            var isZoomed = zoom > 1.001;
            viewport.classList.toggle('is-zoomed', isZoomed);
            if (btnOut) btnOut.disabled = !isZoomed;
            if (btnIn) btnIn.disabled = zoom >= MAX_ZOOM - 0.01;
            if (btnLevel) btnLevel.textContent = formatZoomLabel(zoom);
            if (btnReset) btnReset.style.display = isZoomed ? 'inline-flex' : 'none';
            if (btnSyncFeed) {
                btnSyncFeed.style.display = isZoomed ? 'inline-flex' : 'none';
                btnSyncFeed.classList.toggle('active', syncFeed && isZoomed);
                btnSyncFeed.setAttribute('aria-pressed', (syncFeed && isZoomed) ? 'true' : 'false');
            }
            if (hintEl) {
                hintEl.textContent = isZoomed
                    ? 'Drag to pan · Shift + drag to zoom'
                    : 'Drag on timeline to zoom · Ctrl/⌘ + scroll';
            }
            presetBtns.forEach(function (btn) {
                var target = parseFloat(btn.getAttribute('data-zoom') || '1');
                btn.classList.toggle('active', Math.abs(zoom - target) < 0.06);
            });
        }

        function getSelectedElementFraction() {
            if (!lastSelectedTimelineEl || !canvas.contains(lastSelectedTimelineEl)) return null;
            if (lastSelectedTimelineEl.classList.contains('sa-pin')) {
                var lp = parseFloat(lastSelectedTimelineEl.getAttribute('data-left-pct') || '');
                return isNaN(lp) ? null : clamp(lp / 100, 0, 1);
            }
            var sTs = parseInt(lastSelectedTimelineEl.getAttribute('data-start-ts') || '', 10);
            var eTs = parseInt(lastSelectedTimelineEl.getAttribute('data-end-ts') || '', 10);
            if (!isNaN(sTs) && !isNaN(eTs) && axisEndTs > axisStartTs) {
                var mid = (sTs + eTs) / 2;
                return clamp((mid - axisStartTs) / (axisEndTs - axisStartTs), 0, 1);
            }
            return null;
        }

        var nowEl = document.getElementById('sa-gantt-now');
        var nowLbl = nowEl ? nowEl.querySelector('span') : null;
        var serverNowTs = nowEl ? parseInt(nowEl.getAttribute('data-now-ts') || '0', 10) : 0;
        var loadedAtMs = Date.now();

        function updateNowLine() {
            if (!nowEl || !serverNowTs || axisEndTs <= axisStartTs) return;
            var nowTs = serverNowTs + Math.floor((Date.now() - loadedAtMs) / 1000);
            var span = axisEndTs - axisStartTs;
            if (nowTs < axisStartTs || nowTs > axisEndTs) {
                nowEl.style.display = 'none';
                axisEl.querySelectorAll('.sa-axis-tick').forEach(function (tick) { tick.style.visibility = ''; });
                return;
            }
            var frac = (nowTs - axisStartTs) / span;
            var label = formatAxisSec(axisStartSec + (nowTs - axisStartTs), false);
            nowEl.style.display = '';
            nowEl.style.left = (frac * 100).toFixed(4) + '%';
            nowEl.setAttribute('aria-label', 'Current time ' + label);
            if (nowLbl) nowLbl.textContent = 'Now ' + label;
            var cw = getCanvasWidth();
            var px = frac * cw;
            nowEl.classList.toggle('is-near-left', px < 48);
            nowEl.classList.toggle('is-near-right', (cw - px) < 48);
            if (nowLbl) {
                var lblRect = nowLbl.getBoundingClientRect();
                axisEl.querySelectorAll('.sa-axis-tick').forEach(function (tick) {
                    var tickRect = tick.getBoundingClientRect();
                    var overlaps = tickRect.right + 4 > lblRect.left && tickRect.left - 4 < lblRect.right;
                    tick.style.visibility = overlaps ? 'hidden' : '';
                });
            }
        }
        if (nowEl) setInterval(updateNowLine, 15000);

        function applyZoom(newZoom, anchorFrac, anchorViewX) {
            var oldZoom = zoom;
            var baseW = getBaseWidth();
            var vpW = viewport.clientWidth;
            viewport.style.setProperty('--sa-vp-inner-w', baseW + 'px');

            var clampedZoom = clamp(newZoom, MIN_ZOOM, MAX_ZOOM);
            if (clampedZoom < 1.02) clampedZoom = 1;

            var oldCanvasW = baseW * oldZoom;
            if (anchorViewX === undefined || anchorViewX === null) {
                anchorViewX = vpW / 2;
            }
            if (anchorFrac === undefined || anchorFrac === null) {
                if (oldZoom <= 1.001) {
                    var selFrac = getSelectedElementFraction();
                    anchorFrac = selFrac !== null ? selFrac : 0.5;
                } else {
                    anchorFrac = clamp((viewport.scrollLeft + anchorViewX - PAD) / Math.max(1, oldCanvasW), 0, 1);
                }
            }

            zoom = clampedZoom;
            var newCanvasW = baseW * zoom;
            if (zoom <= 1.001) {
                scrollPad.style.width = '100%';
                viewport.scrollLeft = 0;
            } else {
                var padW = Math.round(newCanvasW + PAD * 2);
                scrollPad.style.width = padW + 'px';
                var targetScroll = PAD + anchorFrac * newCanvasW - anchorViewX;
                viewport.scrollLeft = clamp(Math.round(targetScroll), 0, Math.max(0, padW - vpW));
            }

            renderAxisAndGrid(newCanvasW);
            updateDynamicLabels(newCanvasW);
            updateToolbarUI();
            updateVisibleRangeUI();
            updateNowLine();
        }

        function zoomToFractionRange(fStart, fEnd) {
            var a = clamp(Math.min(fStart, fEnd), 0, 1);
            var b = clamp(Math.max(fStart, fEnd), 0, 1);
            var span = Math.max(1 / MAX_ZOOM, b - a);
            var targetZ = clamp(1 / span, MIN_ZOOM, MAX_ZOOM);
            var mid = (a + b) / 2;
            applyZoom(targetZ, mid, viewport.clientWidth / 2);
        }

        function stepZoom(direction) {
            if (direction > 0) {
                for (var i = 0; i < STEP_LEVELS.length; i++) {
                    if (STEP_LEVELS[i] > zoom + 0.05) {
                        applyZoom(STEP_LEVELS[i]);
                        return;
                    }
                }
                applyZoom(MAX_ZOOM);
            } else {
                for (var j = STEP_LEVELS.length - 1; j >= 0; j--) {
                    if (STEP_LEVELS[j] < zoom - 0.05) {
                        applyZoom(STEP_LEVELS[j]);
                        return;
                    }
                }
                applyZoom(1);
            }
        }

        // Toolbar handlers
        if (btnIn) btnIn.addEventListener('click', function () { stepZoom(1); });
        if (btnOut) btnOut.addEventListener('click', function () { stepZoom(-1); });
        if (btnLevel) btnLevel.addEventListener('click', function () {
            if (zoom > 1.001) applyZoom(1);
        });
        if (btnReset) btnReset.addEventListener('click', function () { applyZoom(1); });
        presetBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = parseFloat(btn.getAttribute('data-zoom') || '1');
                applyZoom(target);
            });
        });
        if (btnFitShift && !isNaN(shiftLeftPct) && !isNaN(shiftWidthPct) && shiftWidthPct > 0) {
            btnFitShift.addEventListener('click', function () {
                var padFrac = 0.015;
                zoomToFractionRange(
                    Math.max(0, (shiftLeftPct / 100) - padFrac),
                    Math.min(1, ((shiftLeftPct + shiftWidthPct) / 100) + padFrac)
                );
            });
        }
        if (btnSyncFeed) {
            btnSyncFeed.addEventListener('click', function () {
                syncFeed = !syncFeed;
                updateToolbarUI();
                updateVisibleRangeUI();
            });
        }

        // Scroll sync (update visible time range & synced feed)
        var scrollRaf = null;
        viewport.addEventListener('scroll', function () {
            if (scrollRaf) return;
            scrollRaf = window.requestAnimationFrame(function () {
                scrollRaf = null;
                updateVisibleRangeUI();
            });
        });

        // Ctrl/Cmd + Wheel or Trackpad Pinch-to-Zoom anchored at cursor
        viewport.addEventListener('wheel', function (e) {
            if (!e.ctrlKey && !e.metaKey) return;
            e.preventDefault();
            var vpRect = viewport.getBoundingClientRect();
            var viewX = clamp(e.clientX - vpRect.left, 0, vpRect.width);
            var cw = getCanvasWidth();
            var anchorFrac = clamp((viewport.scrollLeft + viewX - PAD) / Math.max(1, cw), 0, 1);
            var factor = clamp(Math.exp(-e.deltaY * 0.008), 0.72, 1.4);
            applyZoom(zoom * factor, anchorFrac, viewX);
        }, { passive: false });

        // Double-click to zoom in at clicked timestamp (or reset at max zoom)
        canvas.addEventListener('dblclick', function (e) {
            var vpRect = viewport.getBoundingClientRect();
            var viewX = clamp(e.clientX - vpRect.left, 0, vpRect.width);
            var cw = getCanvasWidth();
            var anchorFrac = clamp((viewport.scrollLeft + viewX - PAD) / Math.max(1, cw), 0, 1);
            if (zoom >= MAX_ZOOM - 0.1) {
                applyZoom(1);
            } else {
                applyZoom(Math.min(MAX_ZOOM, zoom * 2.5), anchorFrac, viewX);
            }
        });

        // Drag to pan (when zoomed) or drag to box-select time range (at 1x or Shift+drag)
        var dragState = null;

        canvas.addEventListener('mousedown', function (e) {
            if (e.button !== 0) return;
            var mode = (zoom <= 1.001 || e.shiftKey) ? 'select' : 'pan';
            var canvasRect = canvas.getBoundingClientRect();
            dragState = {
                mode: mode,
                startClientX: e.clientX,
                startScrollLeft: viewport.scrollLeft,
                startCanvasX: clamp(e.clientX - canvasRect.left, 0, canvasRect.width),
                canvasWidth: canvasRect.width,
                moved: false
            };
        });

        window.addEventListener('mousemove', function (e) {
            if (!dragState) return;
            var dx = e.clientX - dragState.startClientX;
            if (!dragState.moved && Math.abs(dx) < 5) return;

            if (!dragState.moved) {
                dragState.moved = true;
                suppressNextClick = true;
                viewport.classList.add(dragState.mode === 'pan' ? 'is-panning' : 'is-selecting');
                if (crosshairEl) crosshairEl.style.display = 'none';
            }

            if (dragState.mode === 'pan') {
                viewport.scrollLeft = dragState.startScrollLeft - dx;
            } else if (selectBoxEl) {
                var canvasRect = canvas.getBoundingClientRect();
                var curX = clamp(e.clientX - canvasRect.left, 0, canvasRect.width);
                var leftPx = Math.min(dragState.startCanvasX, curX);
                var widthPx = Math.abs(curX - dragState.startCanvasX);
                selectBoxEl.style.display = 'block';
                selectBoxEl.style.left = leftPx + 'px';
                selectBoxEl.style.width = widthPx + 'px';
                if (selectBoxLbl && canvasRect.width > 0) {
                    var sSec = axisStartSec + (leftPx / canvasRect.width) * totalAxisSec;
                    var eSec = axisStartSec + ((leftPx + widthPx) / canvasRect.width) * totalAxisSec;
                    selectBoxLbl.textContent = formatAxisSec(sSec, false) + ' – ' + formatAxisSec(eSec, false);
                }
            }
        });

        window.addEventListener('mouseup', function (e) {
            if (!dragState) return;
            var st = dragState;
            dragState = null;

            viewport.classList.remove('is-panning', 'is-selecting');
            if (selectBoxEl) selectBoxEl.style.display = 'none';

            if (st.moved) {
                if (st.mode === 'select') {
                    var canvasRect = canvas.getBoundingClientRect();
                    var curX = clamp(e.clientX - canvasRect.left, 0, canvasRect.width);
                    var widthPx = Math.abs(curX - st.startCanvasX);
                    if (widthPx >= 12 && canvasRect.width > 0) {
                        var f1 = Math.min(st.startCanvasX, curX) / canvasRect.width;
                        var f2 = Math.max(st.startCanvasX, curX) / canvasRect.width;
                        zoomToFractionRange(f1, f2);
                    }
                }
                setTimeout(function () { suppressNextClick = false; }, 40);
            }
        });

        viewport.addEventListener('click', function (e) {
            if (suppressNextClick) {
                suppressNextClick = false;
                e.stopPropagation();
                e.preventDefault();
            }
        }, true);

        // Live hover crosshair + timestamp pill
        canvas.addEventListener('mousemove', function (e) {
            if (dragState && dragState.moved) return;
            if (!crosshairEl || !crosshairLbl) return;
            var rect = canvas.getBoundingClientRect();
            if (rect.width <= 0) return;
            var x = clamp(e.clientX - rect.left, 0, rect.width);
            var frac = x / rect.width;
            var sec = axisStartSec + frac * totalAxisSec;
            crosshairEl.style.display = 'block';
            crosshairEl.style.left = (frac * 100).toFixed(4) + '%';
            crosshairLbl.textContent = formatAxisSec(sec, zoom >= 16);

            var vpRect = viewport.getBoundingClientRect();
            var screenOffset = e.clientX - vpRect.left;
            crosshairEl.classList.toggle('is-near-left', screenOffset < 48);
            crosshairEl.classList.toggle('is-near-right', (vpRect.width - screenOffset) < 48);
        });

        canvas.addEventListener('mouseleave', function () {
            if (crosshairEl) crosshairEl.style.display = 'none';
        });

        // Keyboard shortcuts (+ / - / 0) when hovering or focused on timeline
        if (wrap) {
            wrap.addEventListener('mouseenter', function () { hoverInsideWrap = true; });
            wrap.addEventListener('mouseleave', function () { hoverInsideWrap = false; });
        }
        document.addEventListener('keydown', function (e) {
            var active = document.activeElement;
            var isFocusedInWrap = wrap && active && wrap.contains(active);
            if (!hoverInsideWrap && !isFocusedInWrap) return;
            if (active && /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName)) return;
            if (e.ctrlKey || e.metaKey || e.altKey) return;

            if (e.key === '+' || e.key === '=') {
                e.preventDefault();
                stepZoom(1);
            } else if (e.key === '-' || e.key === '_') {
                e.preventDefault();
                stepZoom(-1);
            } else if (e.key === '0' && zoom > 1.001) {
                e.preventDefault();
                applyZoom(1);
            }
        });

        // Keep layout crisp on window/container resize
        function handleResize() {
            var baseW = getBaseWidth();
            viewport.style.setProperty('--sa-vp-inner-w', baseW + 'px');
            var cw = baseW * zoom;
            if (zoom > 1.001) {
                scrollPad.style.width = Math.round(cw + PAD * 2) + 'px';
            } else {
                scrollPad.style.width = '100%';
            }
            renderAxisAndGrid(cw);
            updateDynamicLabels(cw);
            updateVisibleRangeUI();
        }

        if (window.ResizeObserver) {
            var ro = new ResizeObserver(function () { handleResize(); });
            ro.observe(viewport);
        } else {
            window.addEventListener('resize', handleResize);
        }

        // Initial render at 1x
        applyZoom(1);
    })();

    // Inline Pending Away Gaps section (same Working/Break + searchable dropdown + 2-line note UX)
    var inlineSection = document.getElementById('sa-pending-gaps-section');
    var inlineGrid = document.getElementById('sa-inline-gaps-grid');
    if (inlineSection && inlineGrid) {
        var INLINE_CATEGORIES = @json($awayCategories);
        var INLINE_MODE_GROUPS = @json(\Modules\AdminModule\Entities\StaffPresencePeriod::AWAY_REASON_GROUPS);
        var INLINE_SUBMIT_URL = @json(route('admin.staff-presence.away-reason'));
        var inlineErr = document.getElementById('sa-inline-gaps-err');
        var countBadge = document.getElementById('sa-gaps-count-badge');
        var jumpBtn = document.getElementById('sa-gap-jump-btn');
        var jumpCount = document.getElementById('sa-gap-jump-count');
        var toggleBtn = document.getElementById('sa-gaps-toggle-btn');
        var saveFilledBtn = document.getElementById('sa-gaps-save-filled-btn');

        function escInline(str) {
            return String(str || '')
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function closeInlineDd(ddEl) {
            if (!ddEl) return;
            if (ddEl._closeTimer) {
                clearTimeout(ddEl._closeTimer);
                ddEl._closeTimer = null;
            }
            ddEl.classList.remove('is-open', 'open-up');
            var pRow = ddEl.closest('.pk-away-gap-item');
            if (pRow) pRow.classList.remove('has-open-dd');
        }

        function closeAllInlineDds(exceptDd) {
            inlineGrid.querySelectorAll('.pk-dd.is-open').forEach(function (other) {
                if (other !== exceptDd) closeInlineDd(other);
            });
        }

        function renderInlineOpts(ddEl, mode, query) {
            var menu = ddEl.querySelector('.pk-dd-menu');
            if (!menu) return;
            var keys = INLINE_MODE_GROUPS[mode] || [];
            var selectedCat = ddEl.getAttribute('data-selected-cat') || '';
            var q = String(query || '').trim().toLowerCase();
            var htmlOut = '';
            var count = 0;

            keys.forEach(function (k) {
                var label = INLINE_CATEGORIES[k];
                if (!label) return;
                if (q && label.toLowerCase().indexOf(q) === -1) return;
                var selCls = selectedCat === k ? ' is-sel' : '';
                htmlOut += '<button type="button" class="pk-dd-opt' + selCls + '" data-cat="' + escInline(k) + '" data-label="' + escInline(label) + '"><span>' + escInline(label) + '</span>' + (selectedCat === k ? '<span>&#10003;</span>' : '') + '</button>';
                count++;
            });

            menu.innerHTML = count ? htmlOut : '<div class="pk-dd-empty">No matching reason</div>';
            menu.querySelectorAll('.pk-dd-opt').forEach(function (opt) {
                opt.addEventListener('mousedown', function (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    var cat = opt.getAttribute('data-cat');
                    var lbl = opt.getAttribute('data-label');
                    ddEl.setAttribute('data-selected-cat', cat);
                    var inp = ddEl.querySelector('.pk-dd-input');
                    if (inp) {
                        inp.value = lbl;
                        inp.classList.remove('is-invalid');
                    }
                    closeInlineDd(ddEl);
                    var parentRow = ddEl.closest('.pk-away-gap-item');
                    var rErr = parentRow ? parentRow.querySelector('.pk-gap-err') : null;
                    if (rErr) { rErr.style.display = 'none'; rErr.textContent = ''; }
                    if (parentRow && window.pkHandleGapReasonChanged) {
                        window.pkHandleGapReasonChanged(parentRow, cat, {
                            onAutoRemoved: function (removedRow, remainingServerGaps) {
                                removedRow.remove();
                                refreshInlineGapCounts(remainingServerGaps);
                            }
                        });
                    }
                });
            });
        }

        function openInlineDd(ddEl, row, mode, query) {
            if (!ddEl || !mode) return;
            if (ddEl._closeTimer) {
                clearTimeout(ddEl._closeTimer);
                ddEl._closeTimer = null;
            }
            closeAllInlineDds(ddEl);
            renderInlineOpts(ddEl, mode, query);

            var rect = ddEl.getBoundingClientRect();
            var spaceBelow = window.innerHeight - rect.bottom;
            var spaceAbove = rect.top;
            if (spaceBelow < 170 && spaceAbove > spaceBelow) {
                ddEl.classList.add('open-up');
            } else {
                ddEl.classList.remove('open-up');
            }

            if (row) row.classList.add('has-open-dd');
            ddEl.classList.add('is-open');
        }

        function markFeedRowsExplained(savedItems) {
            savedItems.forEach(function (item) {
                document.querySelectorAll('.sa-feed-row[data-feed-period="' + item.period_id + '"]').forEach(function (row) {
                    row.setAttribute('data-status', 'pending review');
                    var pill = row.querySelector('.sa-feed-status-pill');
                    if (pill) {
                        pill.textContent = 'Pending Review';
                        pill.className = 'sa-pill sa-p-warn sa-feed-status-pill';
                    }
                });
            });
        }

        var inlineBody = document.getElementById('sa-inline-gaps-body');

        function setInlineGapsOpen(open) {
            if (!inlineBody) return;
            var remaining = inlineGrid.querySelectorAll('.pk-away-gap-item').length;
            inlineBody.style.display = open ? 'block' : 'none';
            inlineSection.classList.toggle('is-collapsed', !open);
            if (toggleBtn) {
                toggleBtn.textContent = open ? 'Hide' : 'Show (' + remaining + ')';
                toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            if (saveFilledBtn) {
                saveFilledBtn.style.display = (open && remaining > 1) ? 'inline-flex' : 'none';
            }
        }

        function refreshInlineGapCounts(remainingServerGaps) {
            var remaining = inlineGrid.querySelectorAll('.pk-away-gap-item').length;
            if (window.pkSyncPendingAwayGaps && Array.isArray(remainingServerGaps)) {
                window.pkSyncPendingAwayGaps(remainingServerGaps);
            }
            if (remaining === 0) {
                inlineSection.classList.remove('is-collapsed');
                inlineSection.classList.add('is-done');
                if (inlineBody) inlineBody.style.display = 'block';
                inlineGrid.innerHTML = '<div class="sa-gaps-done-msg">All away gaps for this date have been explained.</div>';
                if (countBadge) {
                    countBadge.textContent = 'All explained';
                    countBadge.className = 'sa-pill sa-p-ok';
                }
                if (jumpBtn) jumpBtn.style.display = 'none';
                if (saveFilledBtn) saveFilledBtn.style.display = 'none';
                if (toggleBtn) toggleBtn.style.display = 'none';
            } else {
                var isOpen = inlineBody && inlineBody.style.display !== 'none';
                if (countBadge) countBadge.textContent = remaining + ' pending';
                if (jumpCount) jumpCount.textContent = String(remaining);
                if (toggleBtn && !isOpen) toggleBtn.textContent = 'Show (' + remaining + ')';
                if (saveFilledBtn) saveFilledBtn.style.display = (isOpen && remaining > 1) ? 'inline-flex' : 'none';
            }
        }

        inlineGrid.querySelectorAll('.pk-away-gap-item').forEach(function (row) {
            var ddEl = row.querySelector('.pk-dd');
            var inp = ddEl ? ddEl.querySelector('.pk-dd-input') : null;
            var caret = ddEl ? ddEl.querySelector('.pk-dd-caret') : null;

            if (inp && ddEl) {
                function handleInlineOpen() {
                    var mode = row.getAttribute('data-mode') || '';
                    if (!mode) return;
                    var selectedLabel = INLINE_CATEGORIES[ddEl.getAttribute('data-selected-cat') || ''] || '';
                    var filterText = (inp.value.trim() === selectedLabel) ? '' : inp.value;
                    openInlineDd(ddEl, row, mode, filterText);
                }

                inp.addEventListener('focus', handleInlineOpen);
                inp.addEventListener('click', handleInlineOpen);
                inp.addEventListener('input', function () {
                    var mode = row.getAttribute('data-mode') || '';
                    if (!mode) return;
                    ddEl.setAttribute('data-selected-cat', '');
                    openInlineDd(ddEl, row, mode, inp.value);
                });
                inp.addEventListener('keydown', function (ev) {
                    var opts = Array.prototype.slice.call(ddEl.querySelectorAll('.pk-dd-opt'));
                    if (ev.key === 'Escape') { closeInlineDd(ddEl); return; }
                    if (!opts.length) return;
                    var curIdx = opts.findIndex(function (o) { return o.classList.contains('is-hi'); });
                    if (ev.key === 'ArrowDown') {
                        ev.preventDefault();
                        if (!ddEl.classList.contains('is-open')) handleInlineOpen();
                        opts.forEach(function (o) { o.classList.remove('is-hi'); });
                        opts[(curIdx + 1) % opts.length].classList.add('is-hi');
                    } else if (ev.key === 'ArrowUp') {
                        ev.preventDefault();
                        opts.forEach(function (o) { o.classList.remove('is-hi'); });
                        opts[(curIdx <= 0 ? opts.length - 1 : curIdx - 1)].classList.add('is-hi');
                    } else if (ev.key === 'Enter' && ddEl.classList.contains('is-open')) {
                        ev.preventDefault();
                        var pick = opts[curIdx >= 0 ? curIdx : 0];
                        if (pick) pick.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
                    }
                });
                inp.addEventListener('blur', function () {
                    ddEl._closeTimer = setTimeout(function () {
                        closeInlineDd(ddEl);
                        var selCat = ddEl.getAttribute('data-selected-cat') || '';
                        if (selCat && INLINE_CATEGORIES[selCat]) inp.value = INLINE_CATEGORIES[selCat];
                    }, 160);
                });
            }

            if (caret && ddEl) {
                caret.addEventListener('mousedown', function (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    var mode = row.getAttribute('data-mode') || '';
                    if (!mode) return;
                    if (ddEl.classList.contains('is-open')) {
                        closeInlineDd(ddEl);
                    } else {
                        openInlineDd(ddEl, row, mode, '');
                        if (inp) inp.focus();
                    }
                });
            }

            row.querySelectorAll('.pk-mode-btn').forEach(function (modeBtn) {
                modeBtn.addEventListener('click', function () {
                    var mode = modeBtn.getAttribute('data-mode');
                    row.setAttribute('data-mode', mode);
                    row.querySelectorAll('.pk-mode-btn').forEach(function (b) {
                        b.classList.remove('is-sel-working', 'is-sel-break');
                    });
                    modeBtn.classList.add(mode === 'working' ? 'is-sel-working' : 'is-sel-break');

                    var wrap = row.querySelector('.pk-related-wrap');
                    var rErr = row.querySelector('.pk-gap-err');
                    if (rErr) { rErr.style.display = 'none'; rErr.textContent = ''; }
                    if (inlineErr) { inlineErr.style.display = 'none'; inlineErr.textContent = ''; }
                    if (wrap) wrap.classList.add('is-visible');
                    if (window.pkHandleGapReasonChanged) window.pkHandleGapReasonChanged(row, '');
                    if (ddEl) {
                        ddEl.setAttribute('data-selected-cat', '');
                        if (inp) {
                            inp.value = '';
                            inp.placeholder = mode === 'working' ? 'Search work reason...' : 'Search break reason...';
                        }
                        openInlineDd(ddEl, row, mode, '');
                        if (inp) inp.focus();
                    }
                });
            });

            var noteField = row.querySelector('.pk-gap-note');
            if (noteField) {
                noteField.addEventListener('input', function () {
                    noteField.classList.remove('is-invalid');
                    var rErr = row.querySelector('.pk-gap-err');
                    if (rErr) { rErr.style.display = 'none'; rErr.textContent = ''; }
                });
            }

            var saveOneBtn = row.querySelector('.pk-away-save-one');
            if (saveOneBtn) {
                saveOneBtn.addEventListener('click', function () {
                    var periodId = row.getAttribute('data-period-id');
                    var mode = row.getAttribute('data-mode') || '';
                    var cat = ddEl ? (ddEl.getAttribute('data-selected-cat') || '') : '';
                    var noteEl = row.querySelector('.pk-gap-note');
                    var note = noteEl ? noteEl.value.trim() : '';
                    var rErr = row.querySelector('.pk-gap-err');

                    if (rErr) { rErr.style.display = 'none'; rErr.textContent = ''; }
                    if (inp) inp.classList.remove('is-invalid');
                    if (noteEl) noteEl.classList.remove('is-invalid');

                    if (!mode) {
                        if (rErr) { rErr.textContent = 'Choose "I was working" or "I was on break" first.'; rErr.style.display = 'block'; }
                        return;
                    }
                    if (!cat) {
                        if (inp) { inp.classList.add('is-invalid'); inp.focus(); }
                        if (rErr) { rErr.textContent = 'Select a reason from the dropdown.'; rErr.style.display = 'block'; }
                        return;
                    }
                    if (cat === 'phone_call' && row.getAttribute('data-call-verified') === 'checking') {
                        if (rErr) { rErr.textContent = 'Checking call records, please wait a moment...'; rErr.style.display = 'block'; }
                        return;
                    }
                    if (note.length < 5) {
                        if (noteEl) { noteEl.classList.add('is-invalid'); noteEl.focus(); }
                        if (rErr) { rErr.textContent = 'Enter brief details (at least 5 characters).'; rErr.style.display = 'block'; }
                        return;
                    }
                    if (cat === 'other') {
                        var prefix = mode === 'working' ? '[Working] ' : '[Break] ';
                        if (note.indexOf(prefix) !== 0) note = prefix + note;
                    }

                    saveOneBtn.disabled = true;
                    saveOneBtn.textContent = 'Saving...';
                    var payload = [{ period_id: periodId, reason_category: cat, reason_note: note }];
                    var formData = new FormData();
                    formData.append('items[0][period_id]', periodId);
                    formData.append('items[0][reason_category]', cat);
                    formData.append('items[0][reason_note]', note);
                    var proofInp = row.querySelector('.pk-call-proof-input');
                    if (cat === 'phone_call' && proofInp && proofInp.files && proofInp.files[0]) {
                        formData.append('items[0][call_proof]', proofInp.files[0]);
                    }
                    $.ajax({
                        url: INLINE_SUBMIT_URL,
                        type: 'POST',
                        dataType: 'json',
                        data: formData,
                        processData: false,
                        contentType: false,
                        headers: { 'X-CSRF-TOKEN': csrf },
                        success: function (res) {
                            row.remove();
                            markFeedRowsExplained(payload);
                            refreshInlineGapCounts(res && res.data ? res.data.pending_away_gaps : null);
                            if (window.toastr) toastr.success('Gap reason saved.');
                        },
                        error: function (xhr) {
                            saveOneBtn.disabled = false;
                            saveOneBtn.textContent = 'Save';
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save. Try again.';
                            if (rErr) { rErr.textContent = msg; rErr.style.display = 'block'; }
                        }
                    });
                });
            }
        });

        if (toggleBtn && inlineBody) {
            toggleBtn.addEventListener('click', function () {
                setInlineGapsOpen(inlineBody.style.display === 'none');
            });
        }

        if (jumpBtn) {
            jumpBtn.addEventListener('click', function () {
                setInlineGapsOpen(true);
            });
        }

        if (window.location.hash === '#sa-pending-gaps-section') {
            setInlineGapsOpen(true);
        }

        if (saveFilledBtn) {
            saveFilledBtn.addEventListener('click', function () {
                if (inlineErr) { inlineErr.style.display = 'none'; inlineErr.textContent = ''; }
                var items = [];
                var rowsToRemove = [];
                var hasError = false;

                inlineGrid.querySelectorAll('.pk-away-gap-item').forEach(function (row) {
                    var mode = row.getAttribute('data-mode') || '';
                    var ddEl = row.querySelector('.pk-dd');
                    var ddInp = row.querySelector('.pk-dd-input');
                    var cat = ddEl ? (ddEl.getAttribute('data-selected-cat') || '') : '';
                    var noteEl = row.querySelector('.pk-gap-note');
                    var note = noteEl ? noteEl.value.trim() : '';
                    var rErr = row.querySelector('.pk-gap-err');
                    if (rErr) { rErr.style.display = 'none'; rErr.textContent = ''; }
                    if (ddInp) ddInp.classList.remove('is-invalid');
                    if (noteEl) noteEl.classList.remove('is-invalid');

                    if (!mode && !cat) return; // skip untouched gaps
                    if (!cat) {
                        hasError = true;
                        if (ddInp) ddInp.classList.add('is-invalid');
                        if (rErr) { rErr.textContent = 'Select a reason from the dropdown.'; rErr.style.display = 'block'; }
                        return;
                    }
                    if (cat === 'phone_call' && row.getAttribute('data-call-verified') === 'checking') {
                        hasError = true;
                        if (rErr) { rErr.textContent = 'Checking call records, please wait a moment...'; rErr.style.display = 'block'; }
                        return;
                    }
                    if (note.length < 5) {
                        hasError = true;
                        if (noteEl) noteEl.classList.add('is-invalid');
                        if (rErr) { rErr.textContent = 'Enter brief details (at least 5 characters).'; rErr.style.display = 'block'; }
                        return;
                    }
                    if (cat === 'other') {
                        var prefix = mode === 'working' ? '[Working] ' : '[Break] ';
                        if (note.indexOf(prefix) !== 0) note = prefix + note;
                    }
                    var proofInp = row.querySelector('.pk-call-proof-input');
                    var proofFile = (cat === 'phone_call' && proofInp && proofInp.files && proofInp.files[0]) ? proofInp.files[0] : null;
                    items.push({ period_id: row.getAttribute('data-period-id'), reason_category: cat, reason_note: note, call_proof: proofFile });
                    rowsToRemove.push(row);
                });

                if (hasError) return;
                if (!items.length) {
                    if (inlineErr) {
                        inlineErr.textContent = 'Select "I was working" or "I was on break" and pick a reason on at least one gap first.';
                        inlineErr.style.display = 'block';
                    }
                    return;
                }

                var formData = new FormData();
                items.forEach(function (it, idx) {
                    formData.append('items[' + idx + '][period_id]', it.period_id);
                    formData.append('items[' + idx + '][reason_category]', it.reason_category);
                    formData.append('items[' + idx + '][reason_note]', it.reason_note);
                    if (it.call_proof) {
                        formData.append('items[' + idx + '][call_proof]', it.call_proof);
                    }
                });

                saveFilledBtn.disabled = true;
                saveFilledBtn.textContent = 'Saving...';
                $.ajax({
                    url: INLINE_SUBMIT_URL,
                    type: 'POST',
                    dataType: 'json',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: { 'X-CSRF-TOKEN': csrf },
                    success: function (res) {
                        saveFilledBtn.disabled = false;
                        saveFilledBtn.textContent = 'Save All Filled';
                        rowsToRemove.forEach(function (r) { r.remove(); });
                        markFeedRowsExplained(items);
                        refreshInlineGapCounts(res && res.data ? res.data.pending_away_gaps : null);
                        if (window.toastr) toastr.success(items.length + ' away gap(s) saved.');
                    },
                    error: function (xhr) {
                        saveFilledBtn.disabled = false;
                        saveFilledBtn.textContent = 'Save All Filled';
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save gaps. Try again.';
                        if (inlineErr) { inlineErr.textContent = msg; inlineErr.style.display = 'block'; }
                    }
                });
            });
        }
    }
})();
</script>
@endpush
