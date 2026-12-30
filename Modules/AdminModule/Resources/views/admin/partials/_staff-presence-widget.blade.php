@php
    $presenceService = app(\Modules\AdminModule\Services\StaffPresenceService::class);
    $shiftBoard = $presenceService->listLiveShiftCommandCenter();
    $boardSummary = $shiftBoard['summary'];
    $boardRows = $shiftBoard['rows'];
@endphp
@include('adminmodule::admin.staff-activity._styles')

<div class="sa-scope" id="staff-presence-widget">
    <div class="sa-mock">
        <div class="sa-mock-bar">
            <div class="sa-mock-title">
                <span>Live Shift Board</span>
                <span class="sa-mock-badge" id="sa-board-asof">LIVE · {{ $shiftBoard['as_of_label'] }}</span>
            </div>
            <div class="sa-tools">
                <div style="display:flex;gap:6px;flex-wrap:wrap" id="staff-presence-summary">
                    <span class="sa-pill sa-p-bad"><strong data-board-summary="missing_on_shift">{{ $boardSummary['missing_on_shift'] }}</strong>&nbsp;Not Logged In</span>
                    <span class="sa-pill sa-p-ok"><strong data-board-summary="active_on_shift">{{ $boardSummary['active_on_shift'] }}</strong>&nbsp;Active On-Shift</span>
                    <span class="sa-pill sa-p-warn"><strong data-board-summary="idle_or_bg_on_shift">{{ $boardSummary['idle_or_bg_on_shift'] }}</strong>&nbsp;Idle / Bg</span>
                    <span class="sa-pill sa-p-ai"><strong data-board-summary="working_off_shift">{{ $boardSummary['working_off_shift'] }}</strong>&nbsp;Working Off-Shift</span>
                    <span class="sa-pill sa-p-warn" @if(($boardSummary['mobile_on_shift'] ?? 0) === 0) style="display:none" @endif data-board-summary-wrap="mobile_on_shift"><strong data-board-summary="mobile_on_shift">{{ $boardSummary['mobile_on_shift'] ?? 0 }}</strong>&nbsp;On Phone</span>
                    <a href="{{ route('admin.staff-activity.index') }}#pending-away-reviews"
                       class="sa-pill sa-p-warn"
                       style="text-decoration:none{{ ($boardSummary['pending_away_reviews'] ?? 0) > 0 ? '' : ';display:none' }}"
                       data-board-summary-wrap="pending_away_reviews">
                        <strong data-board-summary="pending_away_reviews">{{ $boardSummary['pending_away_reviews'] ?? 0 }}</strong>&nbsp;Away Pending
                    </a>
                </div>
                <a href="{{ route('admin.staff-activity.index') }}" class="sa-btn-outline">Full Board</a>
                <a href="{{ route('admin.staff-activity.shifts') }}" class="sa-btn-primary">Shift Roster</a>
                @if(auth()->user() && auth()->user()->user_type === 'super-admin')
                    <a href="{{ route('admin.staff-activity.settings') }}" class="sa-btn-outline">Activity Settings</a>
                @endif
                <button type="button"
                        class="sa-btn-outline"
                        id="staff-presence-history-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#staffPresenceHistoryModal">
                    {{ translate('View_History') }}
                </button>
            </div>
        </div>

        <div class="sa-roster-wrap">
            @if(! empty($boardRows))
                <table class="sa-roster">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Shift Today</th>
                            <th>Live Status</th>
                            <th>First Login</th>
                            <th>On-Shift Active / Away</th>
                            <th>Calls &amp; Lead Check</th>
                            <th style="text-align:right">Timeline</th>
                        </tr>
                    </thead>
                    <tbody id="staff-presence-tbody">
                        @foreach($boardRows as $row)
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
                            <tr data-staff-id="{{ $row['id'] }}" @class(['sa-row-alert' => $row['is_missing_on_shift']])>
                                <td>
                                    <a href="{{ $row['timeline_url'] }}" class="sa-emp">
                                        <span class="sa-ava" style="background:{{ $row['avatar_color'] }}">{{ $row['initials'] }}</span>
                                        <div>
                                            <b>{{ $row['name'] }}</b>
                                            <small>{{ $row['subtitle'] ?: $row['email'] }}</small>
                                        </div>
                                    </a>
                                </td>
                                <td style="white-space:nowrap;font-weight:500">{{ $row['shift_label'] }}</td>
                                <td>
                                    <span class="sa-pill {{ $statusPillClass }}">
                                        <span class="sa-dot {{ $statusDotClass }}"></span>
                                        {{ \Illuminate\Support\Str::limit($liveText, 34) }}
                                    </span>
                                    @php
                                        $wDevCount = (int) ($row['active_devices_count'] ?? 0);
                                        $wDevTone = match (true) {
                                            $row['is_mobile_only_now'] && $row['is_on_shift_now'] => 'sa-p-bad',
                                            $row['is_mobile_only_now'] => 'sa-p-warn',
                                            $wDevCount >= 2 => 'sa-p-info',
                                            default => 'sa-p-slate',
                                        };
                                    @endphp
                                    @if($wDevCount > 0)
                                        <div style="margin-top:3px">
                                            <span class="sa-pill {{ $wDevTone }}" style="font-size:10.5px;padding:1px 7px" title="{{ $row['active_devices_tooltip'] ?? '' }}">
                                                {{ $wDevCount }} {{ $wDevCount === 1 ? 'device' : 'devices' }} · {{ $row['active_devices_label'] }}
                                            </span>
                                            @if(!empty($row['has_desktop_mode_spoof']))
                                                <span class="sa-pill sa-p-bad" style="font-size:10.5px;padding:1px 7px">Desktop Mode</span>
                                            @endif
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
                                            <br><small style="color:{{ !empty($row['is_break_over_budget']) ? 'var(--sa-bad)' : 'var(--sa-info)' }};font-weight:600">{{ $row['on_shift_break_label'] }} break{{ !empty($row['is_break_over_budget']) && !empty($row['break_over_label']) ? ' (+'.$row['break_over_label'].' over)' : '' }}</small>
                                        @endif
                                        @if($row['off_shift_work_seconds'] >= 300)
                                            <br><small style="color:var(--sa-ai);font-weight:600">+{{ $row['off_shift_work_label'] }} off-shift</small>
                                        @endif
                                        @if(($row['desktop_seconds'] ?? 0) > 0 || ($row['mobile_seconds'] ?? 0) > 0)
                                            <br><small style="color:var(--sa-muted)">Laptop <b>{{ $row['desktop_label'] ?? '0m' }}</b> · <span style="color:{{ ($row['mobile_seconds'] ?? 0) > 0 && ($row['desktop_seconds'] ?? 0) === 0 ? 'var(--sa-bad)' : 'var(--sa-muted)' }}">Phone <b>{{ $row['mobile_label'] ?? '0m' }}</b></span></small>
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
                                        <span style="color:var(--sa-muted);font-size:12px">No calls yet</span>
                                    @endif
                                </td>
                                <td style="text-align:right">
                                    <a href="{{ $row['timeline_url'] }}" class="sa-btn-xs">View Timeline</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="sa-feed-empty">{{ translate('No_employees_found') }}</div>
            @endif
        </div>
    </div>
</div>

{{-- Keep existing History modal so existing dashboard JS stays 100% compatible --}}
<div class="modal fade" id="staffPresenceHistoryModal" tabindex="-1" aria-labelledby="staffPresenceHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2 staff-presence-history-header">
                <h5 class="modal-title fs-6 mb-0" id="staffPresenceHistoryModalLabel">{{ translate('Employee_Status_History') }}</h5>
                <div class="staff-presence-history-header__actions">
                    <label for="staff-presence-history-date" class="visually-hidden">{{ translate('Select_Date') }}</label>
                    <input type="date"
                           id="staff-presence-history-date"
                           class="form-control form-control-sm staff-presence-history-date"
                           max="{{ now(\Modules\AdminModule\Services\EmployeeShiftService::TIMEZONE)->toDateString() }}"
                           value="{{ now(\Modules\AdminModule\Services\EmployeeShiftService::TIMEZONE)->toDateString() }}">
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
            </div>
            <div class="modal-body pt-2">
                <div id="staff-presence-history-empty" class="text-center text-muted py-4 d-none">
                    {{ translate('No_presence_history_available') }}
                </div>
                <div id="staff-presence-history-loading" class="text-center text-muted py-4 d-none">
                    {{ translate('Loading') }}...
                </div>
                <div class="table-responsive overflow-auto d-none" id="staff-presence-history-table-wrap">
                    <table class="staff-presence-table staff-presence-table--history">
                        <thead>
                            <tr>
                                <th class="staff-presence-employee-col">{{ translate('Employee') }}</th>
                                <th>{{ translate('Last_Offline_Period_Today') }}</th>
                                <th>{{ translate('Total_Offline_Today') }}</th>
                                <th>{{ translate('Last_Away_Period_Today') }}</th>
                                <th>{{ translate('Total_Away_Today') }}</th>
                                <th>{{ translate('Last_Break_Period_Today') }}</th>
                                <th>{{ translate('Total_Break_Today') }}</th>
                                <th>{{ translate('Total_Online_Hours_Today') }}</th>
                            </tr>
                        </thead>
                        <tbody id="staff-presence-history-tbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
