@extends('adminmodule::layouts.new-master')

@section('title', 'Live Shift Board & Staff Activity')

@section('content')
@include('adminmodule::admin.staff-activity._styles')

<div class="main-content">
    <div class="container-fluid sa-scope py-3">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <h2 class="h5 mb-0 fw-bold" style="color:var(--sa-dark)">Live Shift Command Center</h2>
                <div style="font-size:12.5px;color:var(--sa-muted)">Real-time shift login compliance, away reasons, on/off-shift tracking, and call-to-lead verification.</div>
            </div>
            <div class="sa-tools">
                <form method="GET" action="{{ route('admin.staff-activity.index') }}" class="d-flex align-items-center gap-2">
                    <input type="date" name="date" value="{{ $selectedDate }}" max="{{ now(\Modules\AdminModule\Services\EmployeeShiftService::TIMEZONE)->toDateString() }}" class="sa-input" onchange="this.form.submit()">
                </form>
                <button type="button" class="sa-btn-outline" id="sa-full-board-refresh-btn">&#8635; Refresh</button>
                <form method="POST" action="{{ route('admin.staff-activity.audit-calls') }}">
                    @csrf
                    <button type="submit" class="sa-btn-outline">Re-Audit Calls</button>
                </form>
                <a href="{{ route('admin.staff-activity.shifts') }}" class="sa-btn-primary">Shift Roster</a>
                @if(auth()->user() && auth()->user()->user_type === 'super-admin')
                    <a href="{{ route('admin.staff-activity.settings') }}" class="sa-btn-outline">Activity Settings</a>
                @endif
            </div>
        </div>

        {{-- Live Shift Board (exact HTML table) --}}
        <div class="sa-mock mb-4">
            <div class="sa-mock-bar">
                <div class="sa-mock-title">
                    <span>Live Shift Board</span>
                    <span class="sa-mock-badge" id="sa-full-board-asof">{{ $board['as_of_label'] }}</span>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <span class="sa-pill sa-p-bad"><strong data-full-board-summary="missing_on_shift">{{ $board['summary']['missing_on_shift'] }}</strong>&nbsp;Not Logged In</span>
                    <span class="sa-pill sa-p-ok"><strong data-full-board-summary="active_on_shift">{{ $board['summary']['active_on_shift'] }}</strong>&nbsp;Active On-Shift</span>
                    <span class="sa-pill sa-p-warn"><strong data-full-board-summary="idle_or_bg_on_shift">{{ $board['summary']['idle_or_bg_on_shift'] }}</strong>&nbsp;Idle / Bg</span>
                    <span class="sa-pill sa-p-info"><strong data-full-board-summary="on_break">{{ $board['summary']['on_break'] }}</strong>&nbsp;On Break</span>
                    <span class="sa-pill sa-p-ai"><strong data-full-board-summary="working_off_shift">{{ $board['summary']['working_off_shift'] }}</strong>&nbsp;Working Off-Shift</span>
                    <span class="sa-pill sa-p-warn" @if(($board['summary']['mobile_on_shift'] ?? 0) === 0) style="display:none" @endif data-full-board-wrap="mobile_on_shift"><strong data-full-board-summary="mobile_on_shift">{{ $board['summary']['mobile_on_shift'] ?? 0 }}</strong>&nbsp;On Phone (Shift)</span>
                    <span class="sa-pill sa-p-bad" @if(($board['summary']['low_engagement'] ?? 0) === 0) style="display:none" @endif data-full-board-wrap="low_engagement"><strong data-full-board-summary="low_engagement">{{ $board['summary']['low_engagement'] ?? 0 }}</strong>&nbsp;Low Engagement</span>
                </div>
            </div>
            <div class="sa-roster-wrap">
                <table class="sa-roster">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Shift Today</th>
                            <th>Live Status</th>
                            <th>Devices &amp; Split</th>
                            <th>First Login</th>
                            <th>On-Shift Active / Away</th>
                            <th>Work Engagement</th>
                            <th>Calls &amp; Lead Check</th>
                            <th style="text-align:right">Timeline</th>
                        </tr>
                    </thead>
                    <tbody id="sa-full-board-tbody">
                        @forelse($board['rows'] as $row)
                            @php
                                $statusPillClass = match (true) {
                                    $row['is_missing_on_shift'] => 'sa-p-bad',
                                    $row['is_working_off_shift'] => 'sa-p-ai',
                                    $row['presence_status'] === 'online' => 'sa-p-ok',
                                    in_array($row['presence_status'], ['idle', 'away'], true) => 'sa-p-warn',
                                    in_array($row['presence_status'], ['on_break', 'background'], true) => 'sa-p-info',
                                    default => 'sa-p-slate',
                                };
                                $statusDotClass = match (true) {
                                    $row['is_missing_on_shift'] => 'sa-d-bad',
                                    $row['is_working_off_shift'] => 'sa-d-ai',
                                    $row['presence_status'] === 'online' => 'sa-d-ok',
                                    in_array($row['presence_status'], ['idle', 'away'], true) => 'sa-d-warn',
                                    in_array($row['presence_status'], ['on_break', 'background'], true) => 'sa-d-info',
                                    default => 'sa-d-slate',
                                };
                                $liveText = match (true) {
                                    $row['is_missing_on_shift'] => 'Offline · Missing',
                                    ! empty($row['is_off_shift']) && $row['presence_status'] === 'online' => 'Working Off-Shift',
                                    ! empty($row['is_off_shift']) && $row['presence_status'] === 'idle' => 'Idle · Off-Shift',
                                    ! empty($row['is_off_shift']) && $row['presence_status'] === 'background' => 'Background · Off-Shift',
                                    ! empty($row['is_off_shift']) && $row['presence_status'] === 'offline' => 'Off Shift',
                                    $row['presence_status'] === 'online' => 'Active · '.($row['last_visited_page_label'] ?: 'Panel'),
                                    $row['presence_status'] === 'idle' => 'Idle'.($row['current_state_minutes'] > 0 ? ' · '.$row['current_state_minutes'].'m' : ''),
                                    $row['presence_status'] === 'background' => 'Background'.($row['current_state_minutes'] > 0 ? ' · '.$row['current_state_minutes'].'m' : ''),
                                    default => $row['presence_label'],
                                };
                            @endphp
                            <tr @class(['sa-row-alert' => $row['is_missing_on_shift']])>
                                <td>
                                    <a href="{{ $row['timeline_url'] }}" class="sa-emp">
                                        <span class="sa-ava" style="background:{{ $row['avatar_color'] }}">{{ $row['initials'] }}</span>
                                        <div>
                                            <b>{{ $row['name'] }}</b>
                                            <small>{{ $row['subtitle'] ?: $row['email'] }}</small>
                                        </div>
                                    </a>
                                </td>
                                <td style="white-space:nowrap;font-weight:500">
                                    {{ $row['shift_label'] }}
                                    @if(!empty($row['is_between_split_shifts']) && !empty($row['next_window_label']))
                                        <div style="font-size:11px;color:var(--sa-info);font-weight:600;margin-top:2px">Between shifts · Next {{ $row['next_window_label'] }}</div>
                                    @elseif(!empty($row['is_on_shift_now']) && !empty($row['is_split_shift']) && !empty($row['active_window_label']))
                                        <div style="font-size:11px;color:var(--sa-ok);font-weight:600;margin-top:2px">Active slot: {{ $row['active_window_label'] }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="sa-pill {{ $statusPillClass }}">
                                        <span class="sa-dot {{ $statusDotClass }}"></span>
                                        {{ \Illuminate\Support\Str::limit($liveText, 36) }}
                                    </span>
                                </td>
                                <td style="white-space:nowrap">
                                    @php
                                        $devCount = (int) ($row['active_devices_count'] ?? 0);
                                        $devPillTone = match (true) {
                                            $row['is_mobile_only_now'] && $row['is_on_shift_now'] => 'sa-p-bad',
                                            $row['is_mobile_only_now'] => 'sa-p-warn',
                                            $devCount >= 2 => 'sa-p-info',
                                            $devCount === 1 => 'sa-p-slate',
                                            default => 'sa-p-slate',
                                        };
                                    @endphp
                                    @if($devCount > 0)
                                        <span class="sa-pill {{ $devPillTone }}" title="{{ $row['active_devices_tooltip'] ?? '' }}">
                                            {{ $devCount }} {{ $devCount === 1 ? 'device' : 'devices' }} · {{ $row['active_devices_label'] }}
                                        </span>
                                        @if(!empty($row['has_desktop_mode_spoof']))
                                            <span class="sa-pill sa-p-bad" style="margin-left:3px" title="Phone browser requested Desktop Site mode">Desktop Mode</span>
                                        @endif
                                    @else
                                        <span style="color:var(--sa-muted);font-size:12px">0 active</span>
                                    @endif
                                    @if(($row['desktop_seconds'] ?? 0) > 0 || ($row['mobile_seconds'] ?? 0) > 0)
                                        <div style="font-size:11.5px;color:var(--sa-muted);margin-top:3px">
                                            <span>Laptop <b style="color:var(--sa-dark)">{{ $row['desktop_label'] ?? '0m' }}</b></span>
                                            ·
                                            <span style="color:{{ ($row['mobile_seconds'] ?? 0) > 0 && ($row['desktop_seconds'] ?? 0) === 0 ? 'var(--sa-bad)' : (($row['mobile_seconds'] ?? 0) >= 900 ? 'var(--sa-warn)' : 'var(--sa-muted)') }}">
                                                Phone <b>{{ $row['mobile_label'] ?? '0m' }}</b>
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if($row['first_login_label'])
                                        <span>{{ $row['first_login_label'] }}</span>
                                        @if($row['login_badge'])
                                            <span class="sa-pill sa-p-{{ $row['login_tone'] }}" style="margin-left:4px">{{ $row['login_badge'] }}</span>
                                        @endif
                                    @elseif($row['login_badge'])
                                        <b style="color:var(--sa-bad)">{{ $row['login_badge'] }}</b>
                                    @else
                                        <span style="color:var(--sa-muted)">—</span>
                                    @endif
                                    @if($row['alert_note'])
                                        <br><small style="color:var(--sa-muted);font-size:11.5px">{{ $row['alert_note'] }}</small>
                                    @endif
                                </td>
                                <td style="white-space:nowrap">
                                    @if($row['is_working_off_shift'] && $row['on_shift_active_seconds'] === 0)
                                        <span class="sa-pill sa-p-ai">{{ $row['off_shift_work_label'] }} off-shift work</span>
                                    @elseif($row['is_scheduled'])
                                        <span>{{ $row['on_shift_active_label'] }} active</span>
                                        @if($row['on_shift_away_seconds'] > 0)
                                            · <b style="color:{{ $row['on_shift_away_seconds'] >= 900 ? 'var(--sa-bad)' : 'var(--sa-warn)' }}">{{ $row['on_shift_away_label'] }} away</b>
                                        @endif
                                        @if(($row['on_shift_break_seconds'] ?? 0) > 0)
                                            <br>
                                            <small style="color:{{ !empty($row['is_break_over_budget']) ? 'var(--sa-bad)' : 'var(--sa-info)' }};font-weight:600">
                                                {{ $row['on_shift_break_label'] }} break
                                                @if(!empty($row['is_break_over_budget']) && !empty($row['break_over_label']))
                                                    (+{{ $row['break_over_label'] }} over {{ $row['max_break_minutes'] }}m limit)
                                                @endif
                                            </small>
                                        @endif
                                        @if(($row['on_shift_background_seconds'] ?? 0) >= 300)
                                            <br><small style="color:var(--sa-muted)">{{ $row['on_shift_background_label'] }} in background</small>
                                        @endif
                                        @if($row['off_shift_work_seconds'] >= 300)
                                            <br><small style="color:var(--sa-ai);font-weight:600">+{{ $row['off_shift_work_label'] }} off-shift</small>
                                        @endif
                                    @else
                                        @if($row['off_shift_work_seconds'] > 0)
                                            <span class="sa-pill sa-p-ai">{{ $row['off_shift_work_label'] }} off-shift work</span>
                                        @else
                                            <span style="color:var(--sa-muted)">—</span>
                                        @endif
                                    @endif
                                </td>
                                <td>
                                    @if(($row['engagement_score'] ?? null) !== null)
                                        <span class="sa-pill sa-p-{{ $row['engagement_tone'] ?? 'slate' }}">
                                            {{ $row['engagement_score'] }}% · {{ $row['work_actions'] ?? 0 }} {{ ($row['work_actions'] ?? 0) === 1 ? 'action' : 'actions' }}
                                        </span>
                                    @elseif(($row['work_actions'] ?? 0) > 0)
                                        <span class="sa-pill sa-p-ok">{{ $row['work_actions'] }} {{ $row['work_actions'] === 1 ? 'action' : 'actions' }}</span>
                                    @else
                                        <span style="color:var(--sa-muted);font-size:12px">—</span>
                                    @endif
                                    @if(!empty($row['has_engagement_anomaly']))
                                        <br>
                                        <span class="sa-pill sa-p-bad" style="margin-top:3px">
                                            {{ ($row['ghost_online_seconds'] ?? 0) > 0 ? $row['ghost_online_label'].' Ghost' : 'Anomaly' }}
                                            @if(!empty($row['primary_pattern']['label']))
                                                · {{ $row['primary_pattern']['label'] }}
                                            @endif
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    @if($row['offline_calls'] > 0 && $row['total_calls'] === $row['offline_calls'])
                                        <span class="sa-pill sa-p-bad">{{ $row['offline_calls'] }} Offline {{ $row['offline_calls'] === 1 ? 'Call' : 'Calls' }}</span>
                                    @elseif($row['total_calls'] > 0)
                                        @php
                                            $pct = (int) round(($row['checked_live_calls'] / $row['total_calls']) * 100);
                                            $callPill = $row['offline_calls'] > 0 ? 'sa-p-bad' : ($pct >= 75 ? 'sa-p-ok' : 'sa-p-warn');
                                        @endphp
                                        <span class="sa-pill {{ $callPill }}">{{ $row['checked_live_calls'] }} / {{ $row['total_calls'] }} Checked Live</span>
                                        @if($row['offline_calls'] > 0)
                                            <span class="sa-pill sa-p-bad" style="margin-left:3px">{{ $row['offline_calls'] }} Offline</span>
                                        @endif
                                    @else
                                        <span style="color:var(--sa-muted);font-size:12px">No calls</span>
                                    @endif
                                </td>
                                <td style="text-align:right">
                                    <a href="{{ $row['timeline_url'] }}" class="sa-btn-xs">Open Timeline</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="sa-feed-empty">No active staff found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @include('adminmodule::admin.staff-activity._board-timelines')

        {{-- Pending Break & Away Reviews Queue --}}
        <div class="sa-mock" id="pending-away-reviews">
            <div class="sa-mock-bar">
                <div class="sa-mock-title">
                    <span>Pending Break &amp; Away Reviews</span>
                    <span class="sa-mock-badge">{{ $pendingReviews->count() }} Pending</span>
                </div>
            </div>
            <div class="sa-roster-wrap">
                @if($pendingReviews->isNotEmpty())
                    <table class="sa-roster">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Date &amp; Window</th>
                                <th>Type</th>
                                <th>Submitted Reason</th>
                                <th style="text-align:right">Decision</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($pendingReviews as $gap)
                                @php
                                    $empName = $gap->user ? trim($gap->user->first_name.' '.$gap->user->last_name) : 'Staff';
                                    $sIst = $gap->started_at->copy()->timezone('Asia/Kolkata');
                                    $isOngoing = $gap->ended_at === null;
                                    $eIst = ($gap->ended_at ?? now())->copy()->timezone('Asia/Kolkata');
                                    $dur = app(\Modules\AdminModule\Services\StaffPresenceService::class)->formatDuration($gap->durationSeconds());
                                    $typePillClass = match (true) {
                                        $gap->status === 'on_break' => 'sa-p-info',
                                        in_array($gap->status, ['idle', 'away'], true) => 'sa-p-warn',
                                        default => 'sa-p-bad',
                                    };
                                    $typeLabel = match (true) {
                                        $gap->trigger_source === 'late_login' => 'Late Login',
                                        $gap->status === 'on_break' => 'On Break',
                                        $gap->status === 'away' => 'Busy',
                                        default => ucfirst($gap->status),
                                    };
                                    $isOverExpected = $gap->expected_minutes && $gap->durationSeconds() > ((int) $gap->expected_minutes * 60);
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.staff-activity.timeline', ['user' => $gap->user_id, 'date' => $sIst->toDateString()]) }}" style="font-weight:700;color:var(--sa-dark);text-decoration:none">
                                            {{ $empName }}
                                        </a>
                                    </td>
                                    <td style="white-space:nowrap">
                                        <b>{{ $sIst->format('d M') }}</b> · {{ $sIst->format('h:i A') }} – {{ $isOngoing ? 'Ongoing' : $eIst->format('h:i A') }}
                                        <span class="sa-pill {{ $isOverExpected ? 'sa-p-bad' : 'sa-p-warn' }}" style="margin-left:4px">{{ $dur }}</span>
                                        @if($gap->expected_minutes)
                                            <small style="color:var(--sa-muted);margin-left:4px">(exp {{ $gap->expected_minutes }}m)</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="sa-pill {{ $typePillClass }}">
                                            {{ $typeLabel }}
                                        </span>
                                    </td>
                                    <td>
                                        <b>{{ $gap->reasonLabel() ?: $typeLabel }}</b>
                                        @if($gap->reason_note)
                                            <div style="font-size:12px;color:var(--sa-muted)">{{ $gap->reason_note }}</div>
                                        @endif
                                        @php
                                            $matchedGapCalls = ($matchedCallsByPeriod ?? [])[(string) $gap->id] ?? [];
                                        @endphp
                                        @if($gap->hasCallProof() || $gap->reason_category === 'phone_call' || ! empty($matchedGapCalls))
                                            <div class="d-flex align-items-center gap-1 flex-wrap mt-1">
                                                @if($gap->hasCallProof())
                                                    <a href="{{ route('admin.staff-activity.away.proof', $gap->id) }}"
                                                       target="_blank"
                                                       rel="noopener"
                                                       class="sa-pill sa-p-info"
                                                       style="text-decoration:none;font-weight:700">
                                                        View Call Proof &#8599;
                                                    </a>
                                                @elseif($gap->reason_category === 'phone_call')
                                                    <span class="sa-pill sa-p-slate">No proof screenshot</span>
                                                @endif
                                                @foreach($matchedGapCalls as $mc)
                                                    @if(! empty($mc['url']))
                                                        <a href="{{ $mc['url'] }}" target="_blank" rel="noopener" class="sa-pill sa-p-warn" style="text-decoration:none">
                                                            {{ $mc['source_label'] }} · {{ $mc['target_label'] }} ({{ $mc['duration_label'] }}) &#8599;
                                                        </a>
                                                    @else
                                                        <span class="sa-pill sa-p-warn">
                                                            {{ $mc['source_label'] }} · {{ $mc['target_label'] }} ({{ $mc['duration_label'] }})
                                                        </span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <div class="d-inline-flex align-items-center gap-1 flex-wrap justify-content-end">
                                            <input type="text"
                                                   class="sa-review-note-input js-review-note-source"
                                                   data-gap-id="{{ $gap->id }}"
                                                   placeholder="Note (optional)"
                                                   maxlength="255">
                                            <form method="POST" action="{{ route('admin.staff-activity.away.review', $gap->id) }}" class="d-inline js-review-form" data-gap-id="{{ $gap->id }}">
                                                @csrf
                                                <input type="hidden" name="decision" value="approved">
                                                <input type="hidden" name="review_note" value="">
                                                <button type="submit" class="sa-btn-xs ok">Approve</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.staff-activity.away.review', $gap->id) }}" class="d-inline js-review-form" data-gap-id="{{ $gap->id }}">
                                                @csrf
                                                <input type="hidden" name="decision" value="flagged">
                                                <input type="hidden" name="review_note" value="">
                                                <button type="submit" class="sa-btn-xs bad">Flag</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="sa-feed-empty">All submitted away explanations have been reviewed.</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('script')
<script>
(function () {
    'use strict';

    // Issue #12: Copy optional review note into Approve/Flag form before submit
    document.querySelectorAll('.js-review-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            var gapId = form.getAttribute('data-gap-id');
            var src = document.querySelector('.js-review-note-source[data-gap-id="' + gapId + '"]');
            var hidden = form.querySelector('input[name="review_note"]');
            if (src && hidden) {
                hidden.value = src.value.trim();
            }
        });
    });

    // Issue #11: Live auto-refresh (30s) + manual Refresh button for Full Shift Board
    var LIST_URL = @json(route('admin.staff-presence.list'));
    var TIMELINES_URL = @json(route('admin.staff-activity.timelines'));
    var SELECTED_DATE = @json($selectedDate);
    var IS_TODAY = @json($selectedDate === now(\Modules\AdminModule\Services\EmployeeShiftService::TIMEZONE)->toDateString());
    var refreshBtn = document.getElementById('sa-full-board-refresh-btn');
    var tbody = document.getElementById('sa-full-board-tbody');
    var asOfEl = document.getElementById('sa-full-board-asof');
    var tracksRoot = document.getElementById('sa-board-tl-rows');
    var tracksNames = document.getElementById('sa-board-tl-names');
    var tracksRange = document.getElementById('sa-board-tl-range');
    var tracksAxis = document.getElementById('sa-board-tl-axis');
    var tracksViewport = document.getElementById('sa-board-tl-viewport');
    var tracksDetail = document.getElementById('sa-board-tl-detail');
    var tracksDetailBody = document.getElementById('sa-board-tl-detail-body');
    var tracksOpen = document.getElementById('sa-board-tl-open');
    var boardZoomApi = null;
    var isRefreshing = false;

    function esc(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function trunc(str, max) {
        var s = String(str || '');
        return s.length > max ? s.slice(0, max - 1) + '…' : s;
    }

    function renderFullBoard(board) {
        if (!board || !tbody) return;
        var summary = board.summary || {};
        ['missing_on_shift', 'active_on_shift', 'idle_or_bg_on_shift', 'on_break', 'working_off_shift', 'mobile_on_shift', 'low_engagement'].forEach(function (k) {
            var el = document.querySelector('[data-full-board-summary="' + k + '"]');
            if (el) el.textContent = summary[k] || 0;
        });
        ['mobile_on_shift', 'low_engagement'].forEach(function (k) {
            var wrap = document.querySelector('[data-full-board-wrap="' + k + '"]');
            if (wrap) wrap.style.display = (summary[k] || 0) > 0 ? '' : 'none';
        });
        if (asOfEl && board.as_of_label) {
            asOfEl.textContent = board.as_of_label;
        }

        var rows = Array.isArray(board.rows) ? board.rows : [];
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="sa-feed-empty">No active staff found.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(function (row) {
            var statusPillClass = row.is_missing_on_shift ? 'sa-p-bad'
                : (row.is_working_off_shift ? 'sa-p-ai'
                : (row.presence_status === 'online' ? 'sa-p-ok'
                : ((row.presence_status === 'idle' || row.presence_status === 'away') ? 'sa-p-warn'
                : ((row.presence_status === 'on_break' || row.presence_status === 'background') ? 'sa-p-info' : 'sa-p-slate'))));
            var statusDotClass = row.is_missing_on_shift ? 'sa-d-bad'
                : (row.is_working_off_shift ? 'sa-d-ai'
                : (row.presence_status === 'online' ? 'sa-d-ok'
                : ((row.presence_status === 'idle' || row.presence_status === 'away') ? 'sa-d-warn'
                : ((row.presence_status === 'on_break' || row.presence_status === 'background') ? 'sa-d-info' : 'sa-d-slate'))));
            var liveText = row.is_missing_on_shift ? 'Offline · Missing'
                : (row.is_off_shift && row.presence_status === 'online' ? 'Working Off-Shift'
                : (row.is_off_shift && row.presence_status === 'idle' ? 'Idle · Off-Shift'
                : (row.is_off_shift && row.presence_status === 'background' ? 'Background · Off-Shift'
                : (row.is_off_shift && row.presence_status === 'offline' ? 'Off Shift'
                : (row.presence_status === 'online' ? ('Active · ' + (row.last_visited_page_label || 'Panel'))
                : (row.presence_status === 'idle' ? ('Idle' + ((row.current_state_minutes || 0) > 0 ? ' · ' + row.current_state_minutes + 'm' : ''))
                : (row.presence_status === 'background' ? ('Background' + ((row.current_state_minutes || 0) > 0 ? ' · ' + row.current_state_minutes + 'm' : ''))
                : (row.presence_label || 'Offline'))))))));

            var devCount = parseInt(row.active_devices_count || 0, 10) || 0;
            var devTone = (row.is_mobile_only_now && row.is_on_shift_now) ? 'sa-p-bad'
                : (row.is_mobile_only_now ? 'sa-p-warn' : (devCount >= 2 ? 'sa-p-info' : 'sa-p-slate'));
            var devHtml = devCount > 0
                ? '<span class="sa-pill ' + devTone + '" title="' + esc(row.active_devices_tooltip || '') + '">' + devCount + ' ' + (devCount === 1 ? 'device' : 'devices') + ' · ' + esc(row.active_devices_label || '') + '</span>'
                  + (row.has_desktop_mode_spoof ? ' <span class="sa-pill sa-p-bad" style="margin-left:3px" title="Phone browser requested Desktop Site mode">Desktop Mode</span>' : '')
                : '<span style="color:var(--sa-muted);font-size:12px">0 active</span>';
            if ((row.desktop_seconds || 0) > 0 || (row.mobile_seconds || 0) > 0) {
                var mobColor = ((row.mobile_seconds || 0) > 0 && (row.desktop_seconds || 0) === 0) ? 'var(--sa-bad)'
                    : ((row.mobile_seconds || 0) >= 900 ? 'var(--sa-warn)' : 'var(--sa-muted)');
                devHtml += '<div style="font-size:11.5px;color:var(--sa-muted);margin-top:3px"><span>Laptop <b style="color:var(--sa-dark)">' + esc(row.desktop_label || '0m') + '</b></span> · <span style="color:' + mobColor + '">Phone <b>' + esc(row.mobile_label || '0m') + '</b></span></div>';
            }

            var loginHtml = '';
            if (row.first_login_label) {
                loginHtml = '<span>' + esc(row.first_login_label) + '</span>'
                    + (row.login_badge ? '<span class="sa-pill sa-p-' + esc(row.login_tone || 'slate') + '" style="margin-left:4px">' + esc(row.login_badge) + '</span>' : '');
            } else if (row.login_badge) {
                loginHtml = '<b style="color:var(--sa-bad)">' + esc(row.login_badge) + '</b>';
            } else {
                loginHtml = '<span style="color:var(--sa-muted)">—</span>';
            }
            if (row.alert_note) {
                loginHtml += '<br><small style="color:var(--sa-muted);font-size:11.5px">' + esc(row.alert_note) + '</small>';
            }

            var activeHtml = '';
            if (row.is_working_off_shift && (row.on_shift_active_seconds || 0) === 0) {
                activeHtml = '<span class="sa-pill sa-p-ai">' + esc(row.off_shift_work_label || '0m') + ' off-shift work</span>';
            } else if (row.is_scheduled) {
                activeHtml = '<span>' + esc(row.on_shift_active_label || '0m') + ' active</span>';
                if ((row.on_shift_away_seconds || 0) > 0) {
                    activeHtml += ' · <b style="color:' + (row.on_shift_away_seconds >= 900 ? 'var(--sa-bad)' : 'var(--sa-warn)') + '">' + esc(row.on_shift_away_label || '0m') + ' away</b>';
                }
                if ((row.on_shift_break_seconds || 0) > 0) {
                    var overPart = (row.is_break_over_budget && row.break_over_label)
                        ? ' (+' + esc(row.break_over_label) + ' over ' + esc(row.max_break_minutes) + 'm limit)'
                        : '';
                    activeHtml += '<br><small style="color:' + (row.is_break_over_budget ? 'var(--sa-bad)' : 'var(--sa-info)') + ';font-weight:600">' + esc(row.on_shift_break_label || '0m') + ' break' + overPart + '</small>';
                }
                if ((row.on_shift_background_seconds || 0) >= 300) {
                    activeHtml += '<br><small style="color:var(--sa-muted)">' + esc(row.on_shift_background_label || '0m') + ' in background</small>';
                }
                if ((row.off_shift_work_seconds || 0) >= 300) {
                    activeHtml += '<br><small style="color:var(--sa-ai);font-weight:600">+' + esc(row.off_shift_work_label || '0m') + ' off-shift</small>';
                }
            } else if ((row.off_shift_work_seconds || 0) > 0) {
                activeHtml = '<span class="sa-pill sa-p-ai">' + esc(row.off_shift_work_label || '0m') + ' off-shift work</span>';
            } else {
                activeHtml = '<span style="color:var(--sa-muted)">—</span>';
            }

            var engHtml = '';
            var workActions = parseInt(row.work_actions || 0, 10) || 0;
            if (row.engagement_score !== null && row.engagement_score !== undefined) {
                engHtml = '<span class="sa-pill sa-p-' + esc(row.engagement_tone || 'slate') + '">' + esc(row.engagement_score) + '% · ' + workActions + ' ' + (workActions === 1 ? 'action' : 'actions') + '</span>';
            } else if (workActions > 0) {
                engHtml = '<span class="sa-pill sa-p-ok">' + workActions + ' ' + (workActions === 1 ? 'action' : 'actions') + '</span>';
            } else {
                engHtml = '<span style="color:var(--sa-muted);font-size:12px">—</span>';
            }
            if (row.has_engagement_anomaly) {
                var patLabel = (row.primary_pattern && row.primary_pattern.label) ? (' · ' + esc(row.primary_pattern.label)) : '';
                engHtml += '<br><span class="sa-pill sa-p-bad" style="margin-top:3px">' + ((row.ghost_online_seconds || 0) > 0 ? esc(row.ghost_online_label) + ' Ghost' : 'Anomaly') + patLabel + '</span>';
            }

            var callsHtml = '';
            var totalCalls = parseInt(row.total_calls || 0, 10) || 0;
            var offlineCalls = parseInt(row.offline_calls || 0, 10) || 0;
            var checkedCalls = parseInt(row.checked_live_calls || 0, 10) || 0;
            if (offlineCalls > 0 && totalCalls === offlineCalls) {
                callsHtml = '<span class="sa-pill sa-p-bad">' + offlineCalls + ' Offline ' + (offlineCalls === 1 ? 'Call' : 'Calls') + '</span>';
            } else if (totalCalls > 0) {
                var pct = Math.round((checkedCalls / totalCalls) * 100);
                var callPill = offlineCalls > 0 ? 'sa-p-bad' : (pct >= 75 ? 'sa-p-ok' : 'sa-p-warn');
                callsHtml = '<span class="sa-pill ' + callPill + '">' + checkedCalls + ' / ' + totalCalls + ' Checked Live</span>';
                if (offlineCalls > 0) {
                    callsHtml += '<span class="sa-pill sa-p-bad" style="margin-left:3px">' + offlineCalls + ' Offline</span>';
                }
            } else {
                callsHtml = '<span style="color:var(--sa-muted);font-size:12px">No calls</span>';
            }

            var shiftCellHtml = esc(row.shift_label || '');
            if (row.is_between_split_shifts && row.next_window_label) {
                shiftCellHtml += '<div style="font-size:11px;color:var(--sa-info);font-weight:600;margin-top:2px">Between shifts · Next ' + esc(row.next_window_label) + '</div>';
            } else if (row.is_on_shift_now && row.is_split_shift && row.active_window_label) {
                shiftCellHtml += '<div style="font-size:11px;color:var(--sa-ok);font-weight:600;margin-top:2px">Active slot: ' + esc(row.active_window_label) + '</div>';
            }

            return '<tr' + (row.is_missing_on_shift ? ' class="sa-row-alert"' : '') + '>'
                + '<td><a href="' + esc(row.timeline_url || '#') + '" class="sa-emp"><span class="sa-ava" style="background:' + esc(row.avatar_color || '#43466e') + '">' + esc(row.initials || 'ST') + '</span><div><b>' + esc(row.name || '') + '</b><small>' + esc(row.subtitle || row.email || '') + '</small></div></a></td>'
                + '<td style="white-space:nowrap;font-weight:500">' + shiftCellHtml + '</td>'
                + '<td><span class="sa-pill ' + statusPillClass + '"><span class="sa-dot ' + statusDotClass + '"></span>' + esc(trunc(liveText, 36)) + '</span></td>'
                + '<td style="white-space:nowrap">' + devHtml + '</td>'
                + '<td>' + loginHtml + '</td>'
                + '<td style="white-space:nowrap">' + activeHtml + '</td>'
                + '<td>' + engHtml + '</td>'
                + '<td>' + callsHtml + '</td>'
                + '<td style="text-align:right"><a href="' + esc(row.timeline_url || '#') + '" class="sa-btn-xs">Open Timeline</a></td>'
                + '</tr>';
        }).join('');
    }

    function renderBoardTimelines(tracks) {
        if (!tracks || !tracksRoot) return;
        var axis = tracks.axis || {};
        var fit = tracks.fit_shift || {};
        if (tracksRange) {
            tracksRange.textContent = (axis.start_label || '8:00 AM') + ' – ' + (axis.end_label || '10:00 PM');
        }
        if (tracksViewport) {
            tracksViewport.setAttribute('data-axis-start-sec', axis.start_sec != null ? axis.start_sec : (8 * 3600));
            tracksViewport.setAttribute('data-axis-end-sec', axis.end_sec != null ? axis.end_sec : (22 * 3600));
            tracksViewport.setAttribute('data-axis-start-ts', axis.start_ts || 0);
            tracksViewport.setAttribute('data-axis-end-ts', axis.end_ts || 0);
            tracksViewport.setAttribute('data-shift-left', fit.left_pct != null ? fit.left_pct : '');
            tracksViewport.setAttribute('data-shift-width', fit.width_pct != null ? fit.width_pct : '');
        }
        var fitBtn = document.getElementById('sa-board-zoom-fit-shift');
        if (fitBtn) fitBtn.hidden = !(fit.width_pct > 0);
        if (tracksAxis) {
            var ticks = Array.isArray(tracks.axis_ticks) ? tracks.axis_ticks : [];
            tracksAxis.className = 'sa-gantt-axis is-fallback';
            tracksAxis.innerHTML = ticks.map(function (tick) { return '<span>' + esc(tick) + '</span>'; }).join('');
        }

        var rows = Array.isArray(tracks.rows) ? tracks.rows : [];
        if (!rows.length) {
            tracksRoot.innerHTML = '<div class="sa-feed-empty">No active staff found.</div>';
            if (tracksNames) tracksNames.innerHTML = '<div class="sa-feed-empty">No active staff found.</div><div class="sa-board-tl-names-axis" aria-hidden="true"></div>';
            if (boardZoomApi) boardZoomApi.afterRender();
            return;
        }

        if (tracksNames) {
            tracksNames.innerHTML = rows.map(function (row) {
                return '<a href="' + esc(row.timeline_url || '#') + '" class="sa-emp sa-board-tl-emp">'
                    + '<span class="sa-ava" style="background:' + esc(row.avatar_color || '#43466e') + '">' + esc(row.initials || 'ST') + '</span>'
                    + '<div><b>' + esc(row.name || '') + '</b><small>' + esc(row.shift_label || '') + '</small></div></a>';
            }).join('') + '<div class="sa-board-tl-names-axis" aria-hidden="true"></div>';
        }

        tracksRoot.innerHTML = rows.map(function (row) {
            var brackets = Array.isArray(row.shift_brackets) ? row.shift_brackets : [];
            var nowHtml = axis.now_pct != null
                ? '<div class="sa-board-tl-now" style="left:' + esc(axis.now_pct) + '%" title="Now ' + esc(axis.now_label || '') + '"></div>'
                : '';
            var shiftHtml = brackets.map(function (brk) {
                return '<div class="sa-board-tl-shift" style="left:' + esc(brk.left_pct) + '%;width:' + esc(brk.width_pct) + '%" title="' + esc(brk.label || '') + '"></div>';
            }).join('');
            var bracketHtml = brackets.map(function (brk) {
                return '<div class="sa-shift-bracket" style="left:' + esc(brk.left_pct) + '%;width:' + esc(brk.width_pct) + '%"><span>' + esc(brk.label || '') + '</span></div>';
            }).join('');
            var wrapShiftClass = brackets.length ? ' has-shifts' : '';
            var segs = Array.isArray(row.segments) ? row.segments : [];
            var slots = Array.isArray(row.engagement_slots) ? row.engagement_slots : [];
            var presenceHtml = segs.map(function (seg) {
                return '<div class="sa-seg ' + esc(seg.css || '') + '" style="width:' + esc(seg.width_pct) + '%"'
                    + ' data-width-pct="' + esc(seg.width_pct) + '"'
                    + ' data-label-default="' + esc(seg.short_text || '') + '"'
                    + ' data-label-short="' + esc(seg.zoom_label_short || seg.short_text || '') + '"'
                    + ' data-label-full="' + esc(seg.zoom_label_full || seg.short_text || '') + '"'
                    + ' data-info="' + esc(seg.info_html || '') + '">' + esc(seg.short_text || '') + '</div>';
            }).join('');
            var engHl = brackets.map(function (brk) {
                return '<div class="sa-shift-bar-hl" style="left:' + esc(brk.left_pct) + '%;width:' + esc(brk.width_pct) + '%" aria-hidden="true"></div>';
            }).join('');
            var engHtml = slots.map(function (slot) {
                return '<div class="sa-eng-slot ' + esc(slot.css || '') + '" style="width:' + esc(slot.width_pct) + '%"'
                    + ' data-width-pct="' + esc(slot.width_pct) + '"'
                    + ' data-short-label="' + esc(slot.short_text || '') + '"'
                    + ' data-zoom-label="' + esc(slot.zoom_label || slot.short_text || '') + '"'
                    + ' data-info="' + esc(slot.info_html || '') + '">' + esc(slot.short_text || '') + '</div>';
            }).join('');

            return '<div class="sa-board-tl-row">'
                + '<div class="sa-board-tl-tracks" data-timeline-url="' + esc(row.timeline_url || '') + '">'
                + nowHtml + shiftHtml
                + '<div class="sa-board-tl-presence-wrap' + wrapShiftClass + '">' + bracketHtml
                + '<div class="sa-gantt-bar sa-board-tl-presence">' + presenceHtml + '</div></div>'
                + '<div class="sa-board-tl-eng-wrap' + wrapShiftClass + '">' + bracketHtml
                + '<div class="sa-eng-bar sa-board-tl-eng">' + engHl + engHtml + '</div></div>'
                + '</div></div>';
        }).join('');
        if (boardZoomApi) boardZoomApi.afterRender();
    }

    function showBoardTrackDetail(el) {
        if (!el || !tracksDetail || !tracksDetailBody) return;
        var info = el.getAttribute('data-info') || '';
        tracksDetail.hidden = false;
        tracksDetailBody.innerHTML = info;
        var tracks = el.closest('.sa-board-tl-tracks');
        var url = tracks ? (tracks.getAttribute('data-timeline-url') || '') : '';
        if (tracksOpen) {
            if (url) {
                tracksOpen.hidden = false;
                tracksOpen.setAttribute('href', url);
            } else {
                tracksOpen.hidden = true;
            }
        }
        document.querySelectorAll('#sa-board-timelines .sa-seg.is-selected, #sa-board-timelines .sa-eng-slot.is-selected').forEach(function (node) {
            node.classList.remove('is-selected');
        });
        el.classList.add('is-selected');
    }

    function refreshFullBoard(manual) {
        if (isRefreshing) return;
        isRefreshing = true;
        if (manual && refreshBtn) {
            refreshBtn.disabled = true;
            refreshBtn.textContent = 'Refreshing...';
        }
        var pending = 2;
        function done() {
            pending -= 1;
            if (pending > 0) return;
            isRefreshing = false;
            if (refreshBtn) {
                refreshBtn.disabled = false;
                refreshBtn.innerHTML = '&#8635; Refresh';
            }
        }
        $.ajax({
            url: LIST_URL,
            type: 'GET',
            dataType: 'json',
            data: { date: SELECTED_DATE },
            success: function (res) {
                if (res && res.data && res.data.board) {
                    renderFullBoard(res.data.board);
                }
            },
            complete: done
        });
        $.ajax({
            url: TIMELINES_URL,
            type: 'GET',
            dataType: 'json',
            data: { date: SELECTED_DATE },
            success: function (res) {
                if (res && res.data) {
                    renderBoardTimelines(res.data);
                }
            },
            complete: done
        });
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', function () {
            refreshFullBoard(true);
        });
    }

    if (IS_TODAY) {
        setInterval(function () {
            if (!document.hidden) {
                refreshFullBoard(false);
            }
        }, 30000);
    }

    var boardTimelines = document.getElementById('sa-board-timelines');
    if (boardTimelines) {
        boardTimelines.addEventListener('mouseover', function (ev) {
            var el = ev.target.closest('.sa-seg, .sa-eng-slot');
            if (el && boardTimelines.contains(el)) showBoardTrackDetail(el);
        });
        boardTimelines.addEventListener('click', function (ev) {
            var el = ev.target.closest('.sa-seg, .sa-eng-slot');
            if (el && boardTimelines.contains(el)) {
                ev.preventDefault();
                showBoardTrackDetail(el);
            }
        });
    }

    boardZoomApi = initBoardTimelineZoom();
    if (boardZoomApi) boardZoomApi.afterRender();

    function initBoardTimelineZoom() {
        var wrap = document.getElementById('sa-board-timelines');
        var viewport = document.getElementById('sa-board-tl-viewport');
        var scrollPad = document.getElementById('sa-board-tl-scroll-pad');
        var canvas = document.getElementById('sa-board-tl-canvas');
        var axisEl = document.getElementById('sa-board-tl-axis');
        var gridEl = document.getElementById('sa-board-tl-gridlines');
        var crosshairEl = document.getElementById('sa-board-tl-crosshair');
        var crosshairLbl = crosshairEl ? crosshairEl.querySelector('span') : null;
        var selectBoxEl = document.getElementById('sa-board-zoom-select-box');
        var selectBoxLbl = selectBoxEl ? selectBoxEl.querySelector('span') : null;
        if (!viewport || !scrollPad || !canvas || !axisEl) return null;

        var btnOut = document.getElementById('sa-board-zoom-out');
        var btnIn = document.getElementById('sa-board-zoom-in');
        var btnLevel = document.getElementById('sa-board-zoom-level');
        var btnReset = document.getElementById('sa-board-zoom-reset');
        var btnFitShift = document.getElementById('sa-board-zoom-fit-shift');
        var rangeEl = document.getElementById('sa-board-zoom-range');
        var hintEl = document.getElementById('sa-board-zoom-hint');
        var presetBtns = Array.prototype.slice.call(document.querySelectorAll('#sa-board-zoom-presets .sa-zoom-pill[data-zoom]'));

        var PAD = 12;
        var MIN_ZOOM = 1;
        var MAX_ZOOM = 64;
        var STEP_LEVELS = [1, 1.5, 2, 3, 4, 6, 8, 12, 16, 24, 32, 48, 64];
        var zoom = 1;
        var suppressNextClick = false;
        var hoverInsideWrap = false;
        var lastAxisCanvasW = 0;
        var lastSelectedTimelineEl = null;

        function clamp(val, min, max) {
            return Math.max(min, Math.min(max, val));
        }
        function pad2(n) {
            return n < 10 ? '0' + n : String(n);
        }
        function axisStartSec() {
            return parseInt(viewport.getAttribute('data-axis-start-sec') || String(8 * 3600), 10);
        }
        function axisEndSec() {
            return parseInt(viewport.getAttribute('data-axis-end-sec') || String(22 * 3600), 10);
        }
        function totalAxisSec() {
            return Math.max(60, axisEndSec() - axisStartSec());
        }
        function formatAxisSec(sec, includeSeconds) {
            var s = clamp(Math.round(sec), 0, 86399);
            var h = Math.floor(s / 3600);
            var m = Math.floor((s % 3600) / 60);
            var rem = s % 60;
            var h12 = h % 12 || 12;
            var ampm = h >= 12 ? ' PM' : ' AM';
            if (includeSeconds) return h12 + ':' + pad2(m) + ':' + pad2(rem) + ampm;
            return h12 + ':' + pad2(m) + ampm;
        }
        function formatZoomLabel(z) {
            if (Math.abs(z - Math.round(z)) < 0.05) return Math.round(z) + '×';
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
            if (zoom <= 1.001 || cw <= 0) return { start: 0, end: 1 };
            return {
                start: clamp((viewport.scrollLeft - PAD) / cw, 0, 1),
                end: clamp((viewport.scrollLeft + vpW - PAD) / cw, 0, 1)
            };
        }
        function updateVisibleRangeUI() {
            var range = getVisibleFractionRange();
            var startSec = axisStartSec();
            var span = totalAxisSec();
            if (rangeEl) {
                rangeEl.textContent = formatAxisSec(startSec + range.start * span, false) + ' – ' + formatAxisSec(startSec + range.end * span, false);
                rangeEl.classList.toggle('is-zoomed', zoom > 1.001);
            }
        }
        function renderAxisAndGrid(cw) {
            if (Math.abs(cw - lastAxisCanvasW) < 2 && !axisEl.classList.contains('is-fallback')) return;
            lastAxisCanvasW = cw;
            axisEl.classList.remove('is-fallback');
            var startSec = axisStartSec();
            var endSec = axisEndSec();
            var span = totalAxisSec();
            var hoursSpan = span / 3600;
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
            var ticks = [{ sec: startSec, cls: 'is-start' }];
            var firstInterior = Math.ceil(startSec / stepSec) * stepSec;
            if (firstInterior <= startSec) firstInterior += stepSec;
            var minEdgePx = stepMin >= 60 ? 64 : 84;
            for (var t = firstInterior; t < endSec; t += stepSec) {
                var frac = (t - startSec) / span;
                var pxPos = frac * cw;
                if (pxPos >= minEdgePx && (cw - pxPos) >= minEdgePx) ticks.push({ sec: t, cls: '' });
            }
            ticks.push({ sec: endSec, cls: 'is-end' });
            var axisHtml = '';
            var gridHtml = '';
            for (var j = 0; j < ticks.length; j++) {
                var tk = ticks[j];
                var pctStr = (((tk.sec - startSec) / span) * 100).toFixed(4) + '%';
                axisHtml += '<span class="sa-axis-tick' + (tk.cls ? ' ' + tk.cls : '') + '" style="left:' + pctStr + '">' + formatAxisSec(tk.sec, false).replace(':00 ', ' ') + '</span>';
                if (tk.cls === '') gridHtml += '<i style="left:' + pctStr + '"></i>';
            }
            axisEl.innerHTML = axisHtml;
            if (gridEl) gridEl.innerHTML = gridHtml;
        }
        function updateDynamicLabels(cw) {
            Array.prototype.forEach.call(canvas.querySelectorAll('.sa-seg'), function (seg) {
                var wp = parseFloat(seg.getAttribute('data-width-pct') || '0');
                var px = (wp / 100) * cw;
                var fullLbl = seg.getAttribute('data-label-full') || '';
                var shortLbl = seg.getAttribute('data-label-short') || '';
                var defLbl = seg.getAttribute('data-label-default') || '';
                var txt = '';
                if (zoom <= 1.001) txt = defLbl;
                else if (px >= 94 && fullLbl) txt = fullLbl;
                else if (px >= 28 && shortLbl) txt = shortLbl;
                if (seg.textContent !== txt) seg.textContent = txt;
            });
            Array.prototype.forEach.call(canvas.querySelectorAll('.sa-eng-slot'), function (slot) {
                var wp = parseFloat(slot.getAttribute('data-width-pct') || '0');
                var px = (wp / 100) * cw;
                var zoomLbl = slot.getAttribute('data-zoom-label') || '';
                var shortLbl = slot.getAttribute('data-short-label') || '';
                var txt = '';
                if (zoom > 1.001 && px >= 48 && zoomLbl) txt = zoomLbl;
                else if (px >= 11 && shortLbl) txt = shortLbl;
                if (slot.textContent !== txt) slot.textContent = txt;
            });
        }
        function updateToolbarUI() {
            var isZoomed = zoom > 1.001;
            viewport.classList.toggle('is-zoomed', isZoomed);
            if (btnOut) btnOut.disabled = !isZoomed;
            if (btnIn) btnIn.disabled = zoom >= MAX_ZOOM - 0.01;
            if (btnLevel) btnLevel.textContent = formatZoomLabel(zoom);
            if (btnReset) btnReset.style.display = isZoomed ? 'inline-flex' : 'none';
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
            var tracks = lastSelectedTimelineEl.closest('.sa-board-tl-tracks');
            if (!tracks) return null;
            var trackRect = tracks.getBoundingClientRect();
            var elRect = lastSelectedTimelineEl.getBoundingClientRect();
            if (trackRect.width <= 0) return null;
            return clamp(((elRect.left + elRect.width / 2) - trackRect.left) / trackRect.width, 0, 1);
        }
        function applyZoom(newZoom, anchorFrac, anchorViewX) {
            var oldZoom = zoom;
            var baseW = getBaseWidth();
            var vpW = viewport.clientWidth;
            viewport.style.setProperty('--sa-vp-inner-w', baseW + 'px');
            var clampedZoom = clamp(newZoom, MIN_ZOOM, MAX_ZOOM);
            if (clampedZoom < 1.02) clampedZoom = 1;
            var oldCanvasW = baseW * oldZoom;
            if (anchorViewX === undefined || anchorViewX === null) anchorViewX = vpW / 2;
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
                viewport.scrollLeft = clamp(Math.round(PAD + anchorFrac * newCanvasW - anchorViewX), 0, Math.max(0, padW - vpW));
            }
            lastAxisCanvasW = 0;
            renderAxisAndGrid(newCanvasW);
            updateDynamicLabels(newCanvasW);
            updateToolbarUI();
            updateVisibleRangeUI();
        }
        function zoomToFractionRange(fStart, fEnd) {
            var a = clamp(Math.min(fStart, fEnd), 0, 1);
            var b = clamp(Math.max(fStart, fEnd), 0, 1);
            var span = Math.max(1 / MAX_ZOOM, b - a);
            applyZoom(clamp(1 / span, MIN_ZOOM, MAX_ZOOM), (a + b) / 2, viewport.clientWidth / 2);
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
        function afterRender() {
            lastAxisCanvasW = 0;
            var keepZoom = zoom;
            var keepScroll = viewport.scrollLeft;
            applyZoom(keepZoom);
            if (keepZoom > 1.001) viewport.scrollLeft = keepScroll;
        }

        if (btnIn) btnIn.addEventListener('click', function () { stepZoom(1); });
        if (btnOut) btnOut.addEventListener('click', function () { stepZoom(-1); });
        if (btnLevel) btnLevel.addEventListener('click', function () {
            if (zoom > 1.001) applyZoom(1);
        });
        if (btnReset) btnReset.addEventListener('click', function () { applyZoom(1); });
        presetBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                applyZoom(parseFloat(btn.getAttribute('data-zoom') || '1'));
            });
        });
        if (btnFitShift) {
            btnFitShift.addEventListener('click', function () {
                var shiftLeftPct = parseFloat(viewport.getAttribute('data-shift-left') || '');
                var shiftWidthPct = parseFloat(viewport.getAttribute('data-shift-width') || '');
                if (isNaN(shiftLeftPct) || isNaN(shiftWidthPct) || shiftWidthPct <= 0) return;
                var padFrac = 0.015;
                zoomToFractionRange(
                    Math.max(0, (shiftLeftPct / 100) - padFrac),
                    Math.min(1, ((shiftLeftPct + shiftWidthPct) / 100) + padFrac)
                );
            });
        }

        var scrollRaf = null;
        viewport.addEventListener('scroll', function () {
            if (scrollRaf) return;
            scrollRaf = window.requestAnimationFrame(function () {
                scrollRaf = null;
                updateVisibleRangeUI();
            });
        });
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
        canvas.addEventListener('dblclick', function (e) {
            var vpRect = viewport.getBoundingClientRect();
            var viewX = clamp(e.clientX - vpRect.left, 0, vpRect.width);
            var cw = getCanvasWidth();
            var anchorFrac = clamp((viewport.scrollLeft + viewX - PAD) / Math.max(1, cw), 0, 1);
            if (zoom >= MAX_ZOOM - 0.1) applyZoom(1);
            else applyZoom(Math.min(MAX_ZOOM, zoom * 2.5), anchorFrac, viewX);
        });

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
                    var startSec = axisStartSec();
                    var span = totalAxisSec();
                    var sSec = startSec + (leftPx / canvasRect.width) * span;
                    var eSec = startSec + ((leftPx + widthPx) / canvasRect.width) * span;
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
                        zoomToFractionRange(
                            Math.min(st.startCanvasX, curX) / canvasRect.width,
                            Math.max(st.startCanvasX, curX) / canvasRect.width
                        );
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
        canvas.addEventListener('mousemove', function (e) {
            if (dragState && dragState.moved) return;
            if (!crosshairEl || !crosshairLbl) return;
            var rect = canvas.getBoundingClientRect();
            if (rect.width <= 0) return;
            var x = clamp(e.clientX - rect.left, 0, rect.width);
            var frac = x / rect.width;
            crosshairEl.style.display = 'block';
            crosshairEl.style.left = (frac * 100).toFixed(4) + '%';
            crosshairLbl.textContent = formatAxisSec(axisStartSec() + frac * totalAxisSec(), zoom >= 16);
            var vpRect = viewport.getBoundingClientRect();
            var screenOffset = e.clientX - vpRect.left;
            crosshairEl.classList.toggle('is-near-left', screenOffset < 48);
            crosshairEl.classList.toggle('is-near-right', (vpRect.width - screenOffset) < 48);
        });
        canvas.addEventListener('mouseleave', function () {
            if (crosshairEl) crosshairEl.style.display = 'none';
        });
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
        function handleResize() {
            var baseW = getBaseWidth();
            viewport.style.setProperty('--sa-vp-inner-w', baseW + 'px');
            var cw = baseW * zoom;
            scrollPad.style.width = zoom > 1.001 ? Math.round(cw + PAD * 2) + 'px' : '100%';
            lastAxisCanvasW = 0;
            renderAxisAndGrid(cw);
            updateDynamicLabels(cw);
            updateVisibleRangeUI();
        }
        if (window.ResizeObserver) {
            new ResizeObserver(function () { handleResize(); }).observe(viewport);
        } else {
            window.addEventListener('resize', handleResize);
        }

        var boardTimelines = document.getElementById('sa-board-timelines');
        if (boardTimelines) {
            boardTimelines.addEventListener('click', function (ev) {
                var el = ev.target.closest('.sa-seg, .sa-eng-slot');
                if (el && boardTimelines.contains(el)) lastSelectedTimelineEl = el;
            });
        }

        applyZoom(1);
        return { afterRender: afterRender };
    }
})();
</script>
@endpush
