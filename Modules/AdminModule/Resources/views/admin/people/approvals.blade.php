@extends('adminmodule::layouts.new-master')

@section('title', 'Approval requests')

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/people-workspace.css') }}?v={{ filemtime(public_path('assets/admin-module/css/people-workspace.css')) }}">
    <style>
        #viewTimesheetDayModal .modal-dialog { max-width: 640px; }
        #viewTimesheetDayModal .people-ts-detail-list { display: grid; gap: 12px; }
        #viewTimesheetDayModal .people-ts-detail-card {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 14px 16px;
            background: #f8fafc;
        }
        #viewTimesheetDayModal .people-ts-detail-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }
        #viewTimesheetDayModal .people-ts-detail-head strong {
            display: block;
            font-size: 15px;
            font-weight: 700;
            color: #111827;
            line-height: 1.35;
        }
        #viewTimesheetDayModal .people-ts-detail-kind {
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: 999px;
            background: #e5e7eb;
            color: #4b5563;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
            white-space: nowrap;
        }
        #viewTimesheetDayModal .people-ts-detail-meta {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px 16px;
            margin: 0 0 12px;
        }
        #viewTimesheetDayModal .people-ts-detail-meta > div,
        #viewTimesheetDayModal .people-ts-detail-desc {
            min-width: 0;
        }
        #viewTimesheetDayModal .people-ts-detail-label {
            display: block;
            margin: 0 0 4px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #6b7280;
        }
        #viewTimesheetDayModal .people-ts-detail-value {
            display: block;
            margin: 0;
            font-size: 14px;
            font-weight: 650;
            color: #111827;
            word-break: break-word;
            white-space: pre-wrap;
        }
        #viewTimesheetDayModal .people-ts-tracking-box {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px 14px;
            margin-bottom: 14px;
            padding: 12px 14px;
            border: 1px solid #dbeafe;
            border-radius: 10px;
            background: #eff6ff;
            font-size: 13px;
            color: #1e3a8a;
        }
        #viewTimesheetDayModal .people-ts-tracking-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 14px;
            align-items: center;
        }
        .people-ts-track-cell {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 135px;
        }
        .people-ts-track-main {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            color: #111827;
        }
        .people-ts-track-sub {
            font-size: 11.5px;
            color: #6b7280;
        }
        .people-ts-track-pill {
            display: inline-flex;
            align-items: center;
            padding: 1px 7px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.5;
        }
        .people-ts-track-pill.is-good { background: #dcfce7; color: #166534; }
        .people-ts-track-pill.is-warn { background: #fef3c7; color: #92400e; }
        .people-ts-track-pill.is-bad { background: #fee2e2; color: #991b1b; }
        .people-ts-track-pill.is-muted { background: #fff; color: #64748b; border: 1px solid #cbd5e1; }
        @media (max-width: 640px) {
            #viewTimesheetDayModal .people-ts-detail-meta { grid-template-columns: 1fr; }
        }
    </style>
@endpush

@section('content')
<div class="main-content">
    <div class="container-fluid">
        <div class="people-ws">
            <div class="people-ws-main">
                @php
                    $approvalQuery = [];
                    if ($selectedEmployee !== '') {
                        $approvalQuery['employee'] = $selectedEmployee;
                    }
                    if ($timesheetPeriod === 'last') {
                        $approvalQuery['period'] = 'last';
                    }
                    $periodRanges = [
                        'current' => now()->startOfMonth(),
                        'last' => now()->subMonthNoOverflow()->startOfMonth(),
                    ];
                @endphp
                <div class="people-approval-bar">
                    <nav class="people-ws-tabs people-ws-tabs--counts" aria-label="Approval requests">
                        <a class="{{ $tab === 'leaves' ? 'is-on' : '' }}" href="{{ route('admin.people.approvals', array_merge(['tab' => 'leaves'], $approvalQuery)) }}">
                            Leaves
                            @if($pendingLeave)
                                <span class="people-ws-tab-count">{{ $pendingLeave > 99 ? '99+' : $pendingLeave }}</span>
                            @endif
                        </a>
                        <a class="{{ $tab === 'timesheet' ? 'is-on' : '' }}" href="{{ route('admin.people.approvals', array_merge(['tab' => 'timesheet'], $timesheetPeriod === 'last' ? ['period' => 'last'] : [])) }}">
                            Timesheet
                            @if($pendingTimesheets)
                                <span class="people-ws-tab-count">{{ $pendingTimesheets > 99 ? '99+' : $pendingTimesheets }}</span>
                            @endif
                        </a>
                        @if(! empty($canReviewAway))
                            <a href="{{ route('admin.staff-activity.index') }}#pending-away-reviews" title="Review staff away and break explanations on the Live Shift Board">
                                Away &amp; Breaks
                                @if(! empty($pendingAwayReviews))
                                    <span class="people-ws-tab-count">{{ $pendingAwayReviews > 99 ? '99+' : $pendingAwayReviews }}</span>
                                @endif
                            </a>
                        @endif
                    </nav>
                    <form class="people-approval-filters" method="get" action="{{ route('admin.people.approvals') }}">
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        @if($tab === 'timesheet')
                            <input type="hidden" name="view" value="{{ $employeeWise ? 'employees' : $viewEmployee }}">
                        @endif
                        @if($tab === 'timesheet' && ($employeeWise || $viewEmployee !== ''))
                            <a class="btn-pw people-ts-back" href="{{ route('admin.people.approvals', array_filter(['tab' => 'timesheet', 'period' => $timesheetPeriod === 'last' ? 'last' : null])) }}">
                                <span class="material-icons" aria-hidden="true">arrow_back</span>
                                Back to approval
                            </a>
                        @elseif($tab === 'timesheet')
                            <a class="btn-pw people-ts-view-all" href="{{ route('admin.people.approvals', array_filter(['tab' => 'timesheet', 'view' => 'employees', 'period' => $timesheetPeriod === 'last' ? 'last' : null])) }}">View all employee wise</a>
                        @endif
                        <div class="people-ts-period-field">
                            <label for="approval_period">Time period</label>
                            <select class="js-select" id="approval_period" name="period" onchange="this.form.submit()">
                                @foreach($periodRanges as $key => $start)
                                    <option value="{{ $key }}" @selected($timesheetPeriod === $key)>{{ $start->format('jS F Y') }} – {{ $start->copy()->endOfMonth()->format('jS F Y') }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="approval_employee">Employee</label>
                            <select class="js-select" id="approval_employee" name="employee" onchange="var view=this.form.querySelector('[name=view]'); if(view){ view.value=this.value; } this.form.submit();">
                                @if($tab !== 'timesheet')
                                    <option value="">All employees</option>
                                @elseif($viewEmployee === '')
                                    <option value="">Select employee</option>
                                @endif
                                @foreach($employees as $employee)
                                    <option value="{{ $employee->id }}" @selected($tab === 'timesheet' ? $viewEmployee === (string) $employee->id : $selectedEmployee === (string) $employee->id)>{{ $workspace->displayName($employee) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </form>
                </div>

                @if($tab === 'leaves')
                    <article class="people-ws-card people-ws-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Applied on</th>
                                    <th>Person</th>
                                    <th>Type</th>
                                    <th>Dates</th>
                                    <th>Duration</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($leaveRequests as $leave)
                                @php
                                    $balance = $balances->get($leave->user_id);
                                    $tracks = $workspace->leaveTracksBalance($leave->leave_type);
                                    $remaining = $balance ? $balance->remaining($leave->leave_type) : 0;
                                    $blocked = $leave->status === 'pending' && $tracks && $remaining < 0;
                                @endphp
                                <tr>
                                    <td>{{ $leave->created_at?->format('j M Y, g:i A') ?? '—' }}</td>
                                    <td>
                                        @if($leave->user)
                                            <a class="people-ws-person-link" href="{{ route('admin.employee.profile', $leave->user->id) }}" target="_blank" rel="noopener">{{ $workspace->displayName($leave->user) }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>{{ $workspace->leaveLabel($leave->leave_type) }}</td>
                                    <td>{{ $leave->starts_on->format('j M Y') }} – {{ $leave->ends_on->format('j M Y') }}</td>
                                    <td>{{ \Modules\AdminModule\Entities\PeopleLeavePolicy::formatDays((float) $leave->days) }} {{ (float) $leave->days === 1.0 ? 'day' : 'days' }}</td>
                                    <td title="{{ $leave->reason }}">
                                        {{ $leave->reason }}
                                        @if($leave->status === 'sent_back' && filled($leave->decision_note))
                                            <span class="people-decision-note">Rejected: {{ $leave->decision_note }}</span>
                                        @endif
                                    </td>
                                    <td>@include('adminmodule::admin.people._badge', ['status' => $leave->status])</td>
                                    <td>
                                        @if($leave->status === 'pending')
                                            @php
                                                $personName = $leave->user ? $workspace->displayName($leave->user) : 'this person';
                                                $leaveSummary = $personName.'’s '.$workspace->leaveLabel($leave->leave_type).' from '.$leave->starts_on->format('j M Y').' to '.$leave->ends_on->format('j M Y').' ('.$leave->days.' '.((float) $leave->days === 1.0 ? 'day' : 'days').')';
                                            @endphp
                                            <div class="people-ws-actions">
                                                <button
                                                    class="btn-pw good"
                                                    type="button"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#approveLeaveModal"
                                                    data-action="{{ route('admin.people.team.leave.decide', $leave) }}"
                                                    data-leave="{{ $leave->id }}"
                                                    data-employee="{{ $selectedEmployee }}"
                                                    data-summary="Approve {{ $leaveSummary }}?"
                                                    @disabled($blocked)
                                                    title="{{ $blocked ? 'Not enough leave left' : 'Approve' }}"
                                                >Approve</button>
                                                <button
                                                    class="btn-pw danger"
                                                    type="button"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#rejectLeaveModal"
                                                    data-action="{{ route('admin.people.team.leave.decide', $leave) }}"
                                                    data-leave="{{ $leave->id }}"
                                                    data-employee="{{ $selectedEmployee }}"
                                                    data-summary="Reject {{ $leaveSummary }}?"
                                                >Reject</button>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="people-ws-note">No leave requests in this month.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </article>
                    @php
                        $failedLeave = old('leave_id') ? $leaveRequests->firstWhere('id', old('leave_id')) : null;
                    @endphp
                    <div class="modal fade" id="approveLeaveModal" tabindex="-1" aria-labelledby="approveLeaveModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content people-ws-dept-modal">
                                <form id="approve-leave-form" method="post" action="">
                                    @csrf
                                    <input type="hidden" name="return_to" value="approvals-leaves">
                                    <input type="hidden" name="decision" value="approve">
                                    <input type="hidden" name="leave_id" id="approve-leave-id" value="">
                                    <input type="hidden" name="employee" id="approve-leave-employee" value="">
                                    <input type="hidden" name="period" value="{{ $timesheetPeriod }}">
                                    <div class="modal-header">
                                        <h2 class="modal-title" id="approveLeaveModalLabel">Approve leave</h2>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="people-ws-note" id="approve-leave-summary">Approve this leave?</p>
                                    </div>
                                    <div class="modal-footer">
                                        <button class="btn-pw" type="button" data-bs-dismiss="modal">Cancel</button>
                                        <button class="btn-pw good" type="submit">Approve</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="modal fade" id="rejectLeaveModal" tabindex="-1" aria-labelledby="rejectLeaveModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content people-ws-dept-modal">
                                <form id="reject-leave-form" method="post" action="{{ $failedLeave ? route('admin.people.team.leave.decide', $failedLeave) : '' }}">
                                    @csrf
                                    <input type="hidden" name="return_to" value="approvals-leaves">
                                    <input type="hidden" name="decision" value="sent_back">
                                    <input type="hidden" name="leave_id" id="reject-leave-id" value="{{ $failedLeave->id ?? '' }}">
                                    <input type="hidden" name="employee" id="reject-leave-employee" value="{{ $selectedEmployee }}">
                                    <input type="hidden" name="period" value="{{ $timesheetPeriod }}">
                                    <div class="modal-header">
                                        <h2 class="modal-title" id="rejectLeaveModalLabel">Reject leave</h2>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="people-ws-note" id="reject-leave-summary">{{ $failedLeave ? 'Reject '.($failedLeave->user ? $workspace->displayName($failedLeave->user) : 'this person').'’s '.$workspace->leaveLabel($failedLeave->leave_type).' leave?' : 'Reject this leave?' }}</p>
                                        @if($errors->has('decision_note'))
                                            <p class="people-ws-note">{{ $errors->first('decision_note') }}</p>
                                        @endif
                                        <div class="field">
                                            <label for="reject-leave-note">Reason</label>
                                            <textarea id="reject-leave-note" name="decision_note" maxlength="500" required placeholder="Why this leave is rejected">{{ old('decision_note') }}</textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button class="btn-pw" type="button" data-bs-dismiss="modal">Cancel</button>
                                        <button class="btn-pw danger" type="submit">Reject</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    @push('script')
                        <script>
                            (function () {
                                function bindDecisionModal(modalId, formId, summaryId, employeeId, leaveFieldId) {
                                    var modal = document.getElementById(modalId);
                                    if (!modal) return;
                                    modal.addEventListener('show.bs.modal', function (event) {
                                        var button = event.relatedTarget;
                                        var form = document.getElementById(formId);
                                        var summary = document.getElementById(summaryId);
                                        var employee = document.getElementById(employeeId);
                                        var leave = document.getElementById(leaveFieldId);
                                        if (!button || !form) return;
                                        form.action = button.getAttribute('data-action') || '';
                                        if (summary) summary.textContent = button.getAttribute('data-summary') || summary.textContent;
                                        if (employee) employee.value = button.getAttribute('data-employee') || '';
                                        if (leave) leave.value = button.getAttribute('data-leave') || '';
                                    });
                                }

                                bindDecisionModal('approveLeaveModal', 'approve-leave-form', 'approve-leave-summary', 'approve-leave-employee', 'approve-leave-id');
                                bindDecisionModal('rejectLeaveModal', 'reject-leave-form', 'reject-leave-summary', 'reject-leave-employee', 'reject-leave-id');

                                var rejectModal = document.getElementById('rejectLeaveModal');
                                var rejectNote = document.getElementById('reject-leave-note');
                                if (rejectModal && rejectNote) {
                                    rejectModal.addEventListener('hidden.bs.modal', function () {
                                        rejectNote.value = '';
                                    });
                                    @if($errors->has('decision_note'))
                                    if (window.bootstrap) {
                                        window.bootstrap.Modal.getOrCreateInstance(rejectModal).show();
                                    }
                                    @endif
                                }
                            })();
                        </script>
                    @endpush
                @endif

                @if($tab === 'timesheet')
                    @php
                        $failedSheet = old('timesheet_id') ? $submittedTimesheets->firstWhere('id', old('timesheet_id')) : null;
                    @endphp
                    @php
                        $hoursText = fn (float $hours) => \Modules\AdminModule\Services\PeopleWorkspace::hoursText($hours);
                        if (! $failedSheet && old('timesheet_id')) {
                            $reviewSources = $employeeWise ? $employeeReviews : ($timesheetReview ? [$timesheetReview] : []);
                            foreach ($reviewSources as $reviewSource) {
                                foreach ($reviewSource['days'] as $sumDay) {
                                    if ($sumDay['sheet'] && (string) $sumDay['sheet']->id === (string) old('timesheet_id')) {
                                        $failedSheet = $sumDay['sheet'];
                                        break 2;
                                    }
                                }
                            }
                        }
                    @endphp
                    @if($employeeWise)
                        <div class="people-ts-people">
                            @forelse($employeeReviews as $timesheetReview)
                                <h2 class="people-ts-person-name">{{ $timesheetReview['name'] }}</h2>
                                @include('adminmodule::admin.people._timesheet_month', ['timesheetReview' => $timesheetReview, 'employeeId' => $timesheetReview['id'], 'hoursText' => $hoursText])
                            @empty
                                <article class="people-ws-card"><p class="people-ws-note">No employees to show.</p></article>
                            @endforelse
                        </div>
                    @elseif($timesheetReview)
                        @include('adminmodule::admin.people._timesheet_month', ['timesheetReview' => $timesheetReview, 'employeeId' => $selectedEmployee, 'hoursText' => $hoursText])
                    @else
                        <article class="people-ws-card people-ws-scroll people-ts-queue">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Person</th>
                                        <th>Filled on</th>
                                        <th>Filled for</th>
                                        <th>Work detail</th>
                                        <th>Overtime</th>
                                        <th>Tracked activity</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @forelse($submittedTimesheetRows as $row)
                                    @php
                                        $sheet = $row['sheet'];
                                        $filledFor = $row['filled_for']->format('l, j F Y');
                                        $overtimeDetails = $row['overtimeDetails'] ?? [];
                                        $track = $row['tracking'] ?? null;
                                        $trackCompliance = is_array($track) ? ($track['compliance_pct'] ?? null) : null;
                                        $trackTone = $trackCompliance === null ? 'is-muted' : ($trackCompliance >= 85 ? 'is-good' : ($trackCompliance >= 65 ? 'is-warn' : 'is-bad'));
                                        $claimedWork = (float) ($row['claimed_work_hours'] ?? 0);
                                        $claimedOt = (float) ($row['claimed_overtime_hours'] ?? 0);
                                        $trackedActiveHours = is_array($track) ? round(((int) ($track['active_seconds'] ?? 0)) / 3600, 2) : 0.0;
                                        $trackedOffShiftHours = is_array($track) ? round(((int) ($track['off_shift_work_seconds'] ?? 0)) / 3600, 2) : 0.0;
                                        $hasWorkGap = $claimedWork >= 2.0 && ($trackedActiveHours < ($claimedWork * 0.5) || ($claimedWork - $trackedActiveHours) >= 2.5);
                                        $hasOtGap = $claimedOt >= 0.5 && $trackedOffShiftHours < ($claimedOt * 0.5);
                                        $timelineUrl = is_array($track) && ! empty($track['timeline_url'])
                                            ? $track['timeline_url']
                                            : route('admin.staff-activity.timeline', ['user' => $row['user_id'], 'date' => $row['filled_for']->toDateString()]);
                                    @endphp
                                    <tr>
                                        <td>{{ $row['person'] }}</td>
                                        <td>{{ $row['filled_on'] ? $row['filled_on']->format('l, j F Y') : '—' }}</td>
                                        <td>{{ $filledFor }}</td>
                                        <td>
                                            @if($row['details'] === [])
                                                —
                                            @else
                                                <div class="people-ts-chips">
                                                    @foreach($row['details'] as $detail)
                                                        <span class="people-ts-chip" title="{{ $detail }}">{{ $detail }}</span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            @if($overtimeDetails === [])
                                                —
                                            @else
                                                <div class="people-ts-chips">
                                                    @foreach($overtimeDetails as $detail)
                                                        <span class="people-ts-chip is-overtime" title="{{ $detail }}">{{ $detail }}</span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="people-ts-track-cell">
                                                @if(is_array($track) && ! empty($track['has_presence']))
                                                    <span class="people-ts-track-main">
                                                        <span>{{ $track['active_label'] }}</span>
                                                        @if($trackCompliance !== null)
                                                            <span class="people-ts-track-pill {{ $trackTone }}">{{ $trackCompliance }}%</span>
                                                        @endif
                                                        @if((int) ($track['ghost_minutes'] ?? 0) >= 30)
                                                            <span class="people-ts-track-pill is-bad" title="Low-signal / ghost online detected">Ghost {{ $track['ghost_minutes'] }}m</span>
                                                        @endif
                                                        @if($hasWorkGap)
                                                            <span class="people-ts-track-pill is-bad" title="Claimed {{ \Modules\AdminModule\Services\PeopleWorkspace::hoursText($claimedWork) }}h work vs {{ $track['active_label'] }} tracked">Claim/Live gap</span>
                                                        @endif
                                                        @if($hasOtGap)
                                                            <span class="people-ts-track-pill is-warn" title="Claimed {{ \Modules\AdminModule\Services\PeopleWorkspace::hoursText($claimedOt) }}h OT vs {{ $track['off_shift_work_label'] }} off-shift tracked">OT unverified</span>
                                                        @endif
                                                    </span>
                                                    <span class="people-ts-track-sub">
                                                        {{ ! empty($track['shift_label']) ? 'Shift '.$track['shift_label'] : '' }}{{ ! empty($track['first_login']) ? ' · In '.$track['first_login'] : '' }}
                                                    </span>
                                                @else
                                                    <span class="people-ts-track-main">
                                                        <span class="people-ts-track-pill is-muted">No presence</span>
                                                        @if($hasWorkGap)
                                                            <span class="people-ts-track-pill is-bad" title="Claimed {{ \Modules\AdminModule\Services\PeopleWorkspace::hoursText($claimedWork) }}h with no panel presence">Unverified</span>
                                                        @endif
                                                    </span>
                                                    @if(is_array($track) && ! empty($track['shift_label']))
                                                        <span class="people-ts-track-sub">Shift {{ $track['shift_label'] }}</span>
                                                    @endif
                                                @endif
                                            </div>
                                        </td>
                                        <td>@include('adminmodule::admin.people._badge', ['status' => $row['state']])</td>
                                        <td class="actions">
                                            <div class="people-ws-actions">
                                                @if(($row['rows'] ?? []) !== [])
                                                    <button
                                                        class="btn-pw people-ts-view-btn"
                                                        type="button"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#viewTimesheetDayModal"
                                                        data-title="{{ $row['person'] }} · {{ $filledFor }}"
                                                        data-rows="{{ json_encode($row['rows'], JSON_UNESCAPED_UNICODE) }}"
                                                        data-tracking="{{ json_encode($track, JSON_UNESCAPED_UNICODE) }}"
                                                        title="View timesheet details"
                                                        aria-label="View timesheet details"
                                                    ><span class="material-icons" aria-hidden="true">visibility</span></button>
                                                @endif
                                                <a
                                                    class="btn-pw people-ts-view-btn"
                                                    href="{{ $timelineUrl }}"
                                                    target="_blank"
                                                    rel="noopener"
                                                    title="Open Day Timeline"
                                                    aria-label="Open Day Timeline"
                                                ><span class="material-icons" aria-hidden="true">timeline</span></a>
                                                <a class="btn-pw" href="{{ route('admin.people.approvals', ['tab' => 'timesheet', 'employee' => $row['user_id'], 'view' => $row['user_id'], 'period' => $timesheetPeriod]) }}">View all</a>
                                                <button
                                                    class="btn-pw good"
                                                    type="button"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#approveTimesheetModal"
                                                    data-action="{{ route('admin.people.team.timesheet.decide', $sheet) }}"
                                                    data-employee="{{ $row['user_id'] }}"
                                                    data-timesheet="{{ $sheet->id }}"
                                                    data-date="{{ $row['filled_for']->toDateString() }}"
                                                    data-summary="Approve {{ $row['person'] }}’s timesheet for {{ $filledFor }}?"
                                                >Approve</button>
                                                <button
                                                    class="btn-pw danger"
                                                    type="button"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#rejectTimesheetModal"
                                                    data-action="{{ route('admin.people.team.timesheet.decide', $sheet) }}"
                                                    data-employee="{{ $row['user_id'] }}"
                                                    data-timesheet="{{ $sheet->id }}"
                                                    data-date="{{ $row['filled_for']->toDateString() }}"
                                                    data-summary="Reject {{ $row['person'] }}’s timesheet for {{ $filledFor }}? They will need to fill this day again."
                                                >Reject</button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="people-ws-note">No timesheets submitted for approval in this month.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </article>
                    @endif
                        <div class="modal fade" id="viewTimesheetDayModal" tabindex="-1" aria-labelledby="viewTimesheetDayModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                                <div class="modal-content people-ws-dept-modal">
                                    <div class="modal-header">
                                        <h2 class="modal-title" id="viewTimesheetDayModalLabel">Timesheet details</h2>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="people-ts-tracking-box" id="view-timesheet-day-tracking" hidden>
                                            <div class="people-ts-tracking-meta" id="view-timesheet-day-tracking-meta"></div>
                                            <a class="btn-pw" id="view-timesheet-day-timeline-link" href="#" target="_blank" rel="noopener">Open Day Timeline</a>
                                        </div>
                                        <p class="people-ws-note" id="view-timesheet-day-empty" hidden>No work entries for this day.</p>
                                        <div class="people-ts-detail-list" id="view-timesheet-day-rows"></div>
                                    </div>
                                    <div class="modal-footer">
                                        <button class="btn-pw" type="button" data-bs-dismiss="modal">Close</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal fade" id="approveTimesheetModal" tabindex="-1" aria-labelledby="approveTimesheetModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content people-ws-dept-modal">
                                    <form id="approve-timesheet-form" method="post" action="">
                                        @csrf
                                        <input type="hidden" name="return_to" value="approvals-timesheet">
                                        <input type="hidden" name="decision" value="approve">
                                        <input type="hidden" name="timesheet_id" id="approve-timesheet-id" value="">
                                        <input type="hidden" name="work_date" id="approve-timesheet-date" value="{{ old('work_date') }}">
                                        <input type="hidden" name="employee" id="approve-timesheet-employee" value="">
                                        <input type="hidden" name="period" value="{{ $timesheetPeriod }}">
                                        @if($employeeWise || $viewEmployee !== '')
                                            <input type="hidden" name="view" value="{{ $employeeWise ? 'employees' : $viewEmployee }}">
                                        @endif
                                        <div class="modal-header">
                                            <h2 class="modal-title" id="approveTimesheetModalLabel">Approve timesheet</h2>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p class="people-ws-note" id="approve-timesheet-summary">Approve this timesheet?</p>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="btn-pw" type="button" data-bs-dismiss="modal">Cancel</button>
                                            <button class="btn-pw good" type="submit">Approve</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="modal fade" id="rejectTimesheetModal" tabindex="-1" aria-labelledby="rejectTimesheetModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content people-ws-dept-modal">
                                    <form id="reject-timesheet-form" method="post" action="{{ $failedSheet ? route('admin.people.team.timesheet.decide', $failedSheet) : '' }}">
                                        @csrf
                                        <input type="hidden" name="return_to" value="approvals-timesheet">
                                        <input type="hidden" name="decision" value="sent_back">
                                        <input type="hidden" name="timesheet_id" id="reject-timesheet-id" value="{{ $failedSheet->id ?? '' }}">
                                        <input type="hidden" name="work_date" id="reject-timesheet-date" value="{{ old('work_date') }}">
                                        <input type="hidden" name="employee" id="reject-timesheet-employee" value="{{ $selectedEmployee }}">
                                        <input type="hidden" name="period" value="{{ $timesheetPeriod }}">
                                        @if($employeeWise || $viewEmployee !== '')
                                            <input type="hidden" name="view" value="{{ $employeeWise ? 'employees' : $viewEmployee }}">
                                        @endif
                                        <div class="modal-header">
                                            <h2 class="modal-title" id="rejectTimesheetModalLabel">Reject timesheet</h2>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p class="people-ws-note" id="reject-timesheet-summary">Reject this timesheet?</p>
                                            @if($errors->has('decision_note'))
                                                <p class="people-ws-note">{{ $errors->first('decision_note') }}</p>
                                            @endif
                                            <div class="field">
                                                <label for="reject-timesheet-note">Reason</label>
                                                <textarea id="reject-timesheet-note" name="decision_note" maxlength="500" required placeholder="Why this timesheet is rejected">{{ old('decision_note') }}</textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="btn-pw" type="button" data-bs-dismiss="modal">Cancel</button>
                                            <button class="btn-pw danger" type="submit">Reject</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        @push('script')
                            <script>
                                document.querySelectorAll('[data-show-chips]').forEach(function (button) {
                                    button.addEventListener('click', function () {
                                        var chips = button.parentElement;
                                        if (!chips) return;
                                        chips.querySelectorAll('[data-extra-chip]').forEach(function (chip) {
                                            chip.hidden = false;
                                        });
                                        button.remove();
                                    });
                                });

                                (function () {
                                    var modal = document.getElementById('viewTimesheetDayModal');
                                    if (!modal) return;
                                    var title = document.getElementById('viewTimesheetDayModalLabel');
                                    var list = document.getElementById('view-timesheet-day-rows');
                                    var empty = document.getElementById('view-timesheet-day-empty');
                                    var trackingBox = document.getElementById('view-timesheet-day-tracking');
                                    var trackingMeta = document.getElementById('view-timesheet-day-tracking-meta');
                                    var timelineLink = document.getElementById('view-timesheet-day-timeline-link');

                                    function text(value) {
                                        return value == null || String(value).trim() === '' ? '—' : String(value);
                                    }

                                    function kindLabel(kind) {
                                        if (kind === 'leave') return 'Leave';
                                        if (kind === 'overtime') return 'Overtime';
                                        if (kind === 'extra') return 'Additional hours';
                                        return 'Task';
                                    }

                                    modal.addEventListener('show.bs.modal', function (event) {
                                        var button = event.relatedTarget;
                                        if (button && !button.getAttribute('data-rows')) {
                                            button = button.closest('[data-rows]');
                                        }
                                        if (!button || !list) return;
                                        if (title) title.textContent = button.getAttribute('data-title') || 'Timesheet details';
                                        if (trackingBox && trackingMeta) {
                                            var track = null;
                                            try {
                                                track = JSON.parse(button.getAttribute('data-tracking') || 'null');
                                            } catch (error) {
                                                track = null;
                                            }
                                            if (track && typeof track === 'object') {
                                                var bits = [];
                                                if (track.shift_label) bits.push('Shift: ' + track.shift_label);
                                                if (track.has_presence) {
                                                    if (track.first_login) bits.push('First login: ' + track.first_login);
                                                    bits.push('Tracked active: ' + (track.active_label || '0m'));
                                                    if (track.off_shift_work_seconds > 0 && track.off_shift_work_label) {
                                                        bits.push('Off-shift: ' + track.off_shift_work_label);
                                                    }
                                                    if (track.compliance_pct != null) bits.push('Compliance: ' + track.compliance_pct + '%');
                                                    if (track.ghost_minutes >= 30) bits.push('Ghost online: ' + track.ghost_minutes + 'm');
                                                } else {
                                                    bits.push('No panel presence logged for this day');
                                                }
                                                trackingMeta.textContent = bits.join(' · ');
                                                if (timelineLink && track.timeline_url) {
                                                    timelineLink.href = track.timeline_url;
                                                    timelineLink.hidden = false;
                                                } else if (timelineLink) {
                                                    timelineLink.hidden = true;
                                                }
                                                trackingBox.hidden = false;
                                            } else {
                                                trackingBox.hidden = true;
                                            }
                                        }
                                        list.innerHTML = '';
                                        var rows = [];
                                        try {
                                            rows = JSON.parse(button.getAttribute('data-rows') || '[]');
                                        } catch (error) {
                                            rows = [];
                                        }
                                        if (!Array.isArray(rows) || rows.length < 1) {
                                            if (empty) empty.hidden = false;
                                            return;
                                        }
                                        if (empty) empty.hidden = true;
                                        rows.forEach(function (row) {
                                            var article = document.createElement('article');
                                            article.className = 'people-ts-detail-card';
                                            article.innerHTML =
                                                '<div class="people-ts-detail-head">' +
                                                    '<strong data-task></strong>' +
                                                    '<span class="people-ts-detail-kind" data-kind></span>' +
                                                '</div>' +
                                                '<div class="people-ts-detail-meta">' +
                                                    '<div><span class="people-ts-detail-label">From</span><span class="people-ts-detail-value" data-from></span></div>' +
                                                    '<div><span class="people-ts-detail-label">To</span><span class="people-ts-detail-value" data-to></span></div>' +
                                                    '<div><span class="people-ts-detail-label">Hours</span><span class="people-ts-detail-value" data-hours></span></div>' +
                                                '</div>' +
                                                '<div class="people-ts-detail-desc">' +
                                                    '<span class="people-ts-detail-label">Description</span>' +
                                                    '<span class="people-ts-detail-value" data-desc></span>' +
                                                '</div>';
                                            article.querySelector('[data-task]').textContent = text(row.task);
                                            article.querySelector('[data-kind]').textContent = kindLabel(row.kind);
                                            article.querySelector('[data-from]').textContent = text(row.from);
                                            article.querySelector('[data-to]').textContent = text(row.to);
                                            article.querySelector('[data-hours]').textContent = text(row.hours);
                                            article.querySelector('[data-desc]').textContent = text(row.description);
                                            list.appendChild(article);
                                        });
                                    });
                                })();

                                function bindTimesheetModal(modalId, formId, summaryId, employeeId, sheetFieldId, dateFieldId) {
                                    var modal = document.getElementById(modalId);
                                    if (!modal) return;
                                    modal.addEventListener('show.bs.modal', function (event) {
                                        var button = event.relatedTarget;
                                        var form = document.getElementById(formId);
                                        var summary = document.getElementById(summaryId);
                                        var employee = document.getElementById(employeeId);
                                        var sheet = document.getElementById(sheetFieldId);
                                        var workDate = dateFieldId ? document.getElementById(dateFieldId) : null;
                                        if (!button || !form) return;
                                        form.action = button.getAttribute('data-action') || '';
                                        if (summary) summary.textContent = button.getAttribute('data-summary') || summary.textContent;
                                        if (employee) employee.value = button.getAttribute('data-employee') || '';
                                        if (sheet) sheet.value = button.getAttribute('data-timesheet') || '';
                                        if (workDate) workDate.value = button.getAttribute('data-date') || '';
                                    });
                                }

                                bindTimesheetModal('approveTimesheetModal', 'approve-timesheet-form', 'approve-timesheet-summary', 'approve-timesheet-employee', 'approve-timesheet-id', 'approve-timesheet-date');
                                bindTimesheetModal('rejectTimesheetModal', 'reject-timesheet-form', 'reject-timesheet-summary', 'reject-timesheet-employee', 'reject-timesheet-id', 'reject-timesheet-date');

                                var rejectTimesheetModal = document.getElementById('rejectTimesheetModal');
                                var rejectTimesheetNote = document.getElementById('reject-timesheet-note');
                                if (rejectTimesheetModal && rejectTimesheetNote) {
                                    rejectTimesheetModal.addEventListener('hidden.bs.modal', function () {
                                        rejectTimesheetNote.value = '';
                                    });
                                    @if($errors->has('decision_note'))
                                    if (window.bootstrap) {
                                        window.bootstrap.Modal.getOrCreateInstance(rejectTimesheetModal).show();
                                    }
                                    @endif
                                }
                            </script>
                        @endpush
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
