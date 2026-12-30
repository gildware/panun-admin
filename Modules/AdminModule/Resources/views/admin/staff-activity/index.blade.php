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
    var SELECTED_DATE = @json($selectedDate);
    var IS_TODAY = @json($selectedDate === now(\Modules\AdminModule\Services\EmployeeShiftService::TIMEZONE)->toDateString());
    var refreshBtn = document.getElementById('sa-full-board-refresh-btn');
    var tbody = document.getElementById('sa-full-board-tbody');
    var asOfEl = document.getElementById('sa-full-board-asof');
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
                : (row.presence_label || 'Offline')))))))));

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

    function refreshFullBoard(manual) {
        if (isRefreshing) return;
        isRefreshing = true;
        if (manual && refreshBtn) {
            refreshBtn.disabled = true;
            refreshBtn.textContent = 'Refreshing...';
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
            complete: function () {
                isRefreshing = false;
                if (refreshBtn) {
                    refreshBtn.disabled = false;
                    refreshBtn.innerHTML = '&#8635; Refresh';
                }
            }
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
})();
</script>
@endpush
