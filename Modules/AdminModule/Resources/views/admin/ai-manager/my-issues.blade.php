@extends('adminmodule::layouts.new-master')

@section('title', 'My Issues')

@push('css_or_js')
<style>
    .ai-issues-page { padding-bottom: 84px; }
    .ai-issues-page h2 { font-size: 1.25rem; margin: 0; }
    .ai-issues-page .ai-issues-lead { font-size: 12px; color: #64748b; margin: 2px 0 0; }
    .ai-issues-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; }
    .ai-issues-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .ai-issues-employee { min-width: 180px; max-width: 240px; min-height: 36px; font-size: 13px; }
    .ai-issues-areas { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
    .ai-issues-area { border: 1px solid #e5e7eb; background: #fff; color: #1f2937; border-radius: 999px; padding: 2px 9px; font-size: 12px; text-decoration: none; }
    .ai-issues-area:hover { border-color: #43466e; color: #1f2937; text-decoration: none; }
    .ai-issues-area.is-active { background: #43466e; border-color: #43466e; color: #fff; }
    .ai-issues-count { font-size: 12px; margin-bottom: 8px; }
    .ai-issue-card { margin-bottom: 8px; }
    .ai-issue-card .card-body { padding: 10px 12px; }
    .ai-issue-top { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; margin-bottom: 4px; }
    .ai-issue-top strong { font-size: 14px; }
    .ai-issue-meta { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 4px; }
    .ai-issue-chip { font-size: 11px; background: #f1f5f9; color: #334155; border-radius: 4px; padding: 1px 6px; }
    .ai-issue-problem { font-size: 13px; margin: 0 0 4px; }
    .ai-issue-fix { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 8px; }
    .ai-issue-fix ol { margin: 0; padding-left: 18px; font-size: 12px; color: #334155; }
    .ai-issue-fix li { margin: 0; }
    .ai-issues-filter-btn { display: inline-flex; align-items: center; gap: 6px; }
    .ai-issues-filter-count { min-width: 18px; height: 18px; border-radius: 9px; background: #43466e; color: #fff; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; padding: 0 5px; }
    .ai-issues-filters-offcanvas { width: min(100vw, 22rem); }
    .ai-issues-filters-offcanvas .offcanvas-body { display: flex; flex-direction: column; gap: 10px; padding: 12px; }
    .ai-issues-filters-offcanvas label { display: block; font-size: 12px; color: #64748b; margin-bottom: 3px; font-weight: 500; }
    .ai-issues-filters-offcanvas .form-control { min-height: 34px; font-size: 13px; }
    .ai-issues-filters-offcanvas .offcanvas-footer { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 12px; border-top: 1px solid #e5e7eb; }
</style>
@endpush

@section('content')
@php
    $areaLabels = [
        'lead' => 'Leads',
        'booking' => 'Bookings',
        'call' => 'Calls',
        'provider' => 'Providers',
        'whatsapp' => 'WhatsApp',
        'task' => 'Tasks',
        'customer' => 'Customers',
        'intake' => 'Intake',
    ];
    $entityLabels = [
        'lead' => 'Lead',
        'booking' => 'Booking',
        'booking_followup' => 'Booking',
        'call' => 'Call',
        'provider' => 'Provider',
        'whatsapp_booking' => 'WhatsApp',
        'whatsapp_user' => 'WhatsApp',
        'task_ticket' => 'Task',
        'customer' => 'Customer',
        'web_request' => 'Request',
    ];
    $severityLabels = [
        'critical' => 'Critical',
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
    ];
    $ageLabels = [
        'hour' => 'Last hour',
        'today' => 'Today',
        'day' => 'Last 24 hours',
        'week' => 'Last 7 days',
        'older_day' => 'Older than 24 hours',
        'older_week' => 'Older than 7 days',
    ];
    $sortLabels = [
        'severity' => 'Severity, then oldest',
        'oldest' => 'Oldest first',
        'newest' => 'Newest first',
        'recent' => 'Recently checked',
        'title' => 'Title A to Z',
        'rule' => 'Rule',
    ];
    $queryBase = array_filter([
        'status' => $filters['status'] !== 'open' ? $filters['status'] : null,
        'severity' => $filters['severity'] !== '' ? $filters['severity'] : null,
        'area' => $filters['area'] !== '' ? $filters['area'] : null,
        'rule' => $filters['rule'] !== '' ? $filters['rule'] : null,
        'owner' => $filters['owner'] !== '' ? $filters['owner'] : null,
        'age' => $filters['age'] !== '' ? $filters['age'] : null,
        'q' => $filters['q'] !== '' ? $filters['q'] : null,
        'sort' => $filters['sort'] !== 'severity' ? $filters['sort'] : null,
        'per_page' => $filters['per_page'] !== 25 ? $filters['per_page'] : null,
    ], fn ($value) => $value !== null && $value !== '');
    $listUrl = function (array $overrides = []) use ($queryBase) {
        $query = array_filter(array_merge($queryBase, $overrides), fn ($value) => $value !== null && $value !== '');
        return route('admin.ai-manager.my-issues', $query);
    };
    $ownerName = function ($finding) {
        if (! $finding->owner) {
            return 'Unassigned';
        }
        $name = trim(($finding->owner->first_name ?? '').' '.($finding->owner->last_name ?? ''));
        return $name !== '' ? $name : 'Assigned';
    };
@endphp

<div class="content container-fluid ai-issues-page">
    <div class="ai-issues-head">
        <div>
            <h2>My Issues</h2>
            <p class="ai-issues-lead">Each issue has a page to open and steps to fix it.</p>
            @if(!empty($latestDigest))
                <p class="ai-issues-lead">
                    <a href="{{ route('admin.ai-manager.digests.show', $latestDigest->id) }}">Open latest digest</a>
                    ·
                    <a href="{{ route('admin.ai-manager.digests') }}">All digests</a>
                </p>
            @endif
            @if($isSuper || is_team_lead())
                <p class="ai-issues-lead"><a href="{{ route('admin.ai-manager.dashboard') }}">Open dashboard</a></p>
            @endif
        </div>
        <div class="ai-issues-actions">
            <form method="GET" action="{{ route('admin.ai-manager.my-issues') }}" id="ai-issues-employee-form">
                @foreach($queryBase as $key => $value)
                    @if($key !== 'owner')
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <select id="ai-issues-employee" name="owner" class="form-control ai-issues-employee" aria-label="Employee" onchange="this.form.submit()">
                    <option value="">All employees</option>
                    <option value="unassigned" @selected($filters['owner'] === 'unassigned')>No owner</option>
                    @if($isSuper)
                        @foreach($employees as $employee)
                            @php $employeeName = trim(($employee->first_name ?? '').' '.($employee->last_name ?? '')); @endphp
                            <option value="{{ $employee->id }}" @selected($filters['owner'] === (string) $employee->id || ($filters['owner'] === 'mine' && (string) $employee->id === (string) auth()->id()))>{{ $employeeName !== '' ? $employeeName : $employee->id }}</option>
                        @endforeach
                    @else
                        <option value="mine" @selected($filters['owner'] === 'mine')>Assigned to me</option>
                    @endif
                </select>
            </form>
            <button type="button"
                    class="btn btn-outline-secondary ai-issues-filter-btn"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#aiIssuesFiltersOffcanvas"
                    aria-controls="aiIssuesFiltersOffcanvas">
                <span class="material-icons" style="font-size:18px;">filter_list</span>
                Filter
                @if($activeFilterCount > 0)
                    <span class="ai-issues-filter-count">{{ $activeFilterCount }}</span>
                @endif
            </button>
            <form method="POST" action="{{ route('admin.ai-manager.run', $queryBase) }}">
                @csrf
                <button type="submit" class="btn btn-primary">Check now</button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="ai-issues-areas">
        <a class="ai-issues-area {{ $filters['area'] === '' ? 'is-active' : '' }}" href="{{ $listUrl(['area' => null, 'status' => null]) }}">All areas <strong>{{ $summary['open'] }}</strong></a>
        @foreach($areas as $area)
            <a class="ai-issues-area {{ $filters['area'] === $area ? 'is-active' : '' }}" href="{{ $listUrl(['area' => $area, 'status' => null]) }}">{{ $areaLabels[$area] }} <strong>{{ $summary['areas'][$area] ?? 0 }}</strong></a>
        @endforeach
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 ai-issues-count">
        <div>
            <strong>{{ $findings->total() }}</strong>
            {{ $findings->total() === 1 ? 'issue' : 'issues' }}
            @if($activeFilterCount > 0)
                <span class="text-muted">· {{ $activeFilterCount }} {{ $activeFilterCount === 1 ? 'filter' : 'filters' }} on</span>
            @endif
        </div>
        @if($findings->total() > 0)
            <span class="text-muted">Showing {{ $findings->firstItem() }}–{{ $findings->lastItem() }} · {{ $sortLabels[$filters['sort']] }}</span>
        @endif
    </div>

    @forelse($findings as $finding)
        @php
            $findingService = app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class);
            $isOpen = $finding->isCurrentlyOpen();
            $canAct = auth()->user() && $findingService->canAct(auth()->user(), $finding) && $isOpen;
            $statusLabel = match ($finding->status) {
                'snoozed' => $isOpen ? 'Open' : 'Snoozed',
                'dismissed' => 'Dismissed',
                'resolved', 'auto_resolved' => 'Resolved',
                default => 'Open',
            };
        @endphp
        <div class="card ai-issue-card">
            <div class="card-body">
                <div class="ai-issue-top">
                    <div>
                        <span class="badge {{ in_array($finding->severity, ['high', 'critical'], true) ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $severityLabels[$finding->severity] ?? ucfirst($finding->severity) }}</span>
                        @if(! $isOpen)
                            <span class="badge {{ $finding->status === 'dismissed' ? 'bg-secondary' : 'bg-success' }}">{{ $statusLabel }}</span>
                        @endif
                        <strong class="ms-1">{{ $finding->title }}</strong>
                    </div>
                    <span class="text-muted" style="font-size:12px;">
                        @if(in_array($finding->status, ['resolved', 'auto_resolved'], true) && $finding->resolved_at)
                            Fixed {{ $finding->resolved_at->diffForHumans() }}
                        @elseif($finding->status === 'snoozed' && $finding->snoozed_until && ! $isOpen)
                            Snoozed until {{ $finding->snoozed_until->timezone(config('app.timezone'))->format('d M, g:i A') }}
                        @elseif($finding->status === 'dismissed')
                            Dismissed{{ $finding->dismiss_reason ? ': '.$finding->dismiss_reason : '' }}
                        @else
                            Open {{ $finding->first_detected_at?->diffForHumans() }}
                        @endif
                    </span>
                </div>
                <div class="ai-issue-meta">
                    <span class="ai-issue-chip">{{ $entityLabels[$finding->entity_type] ?? ucfirst($finding->entity_type) }} #{{ $finding->entity_id }}</span>
                    <span class="ai-issue-chip">{{ $ownerName($finding) }}</span>
                    @if($finding->last_detected_at)
                        <span class="ai-issue-chip">Checked {{ $finding->last_detected_at->diffForHumans() }}</span>
                    @endif
                </div>
                <p class="ai-issue-problem">{{ $finding->problem }}</p>
                <div class="ai-issue-fix">
                    <ol>
                        @foreach(($finding->fix_steps ?? []) as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ol>
                    <div class="ai-issue-actions">
                        <a class="btn btn-sm btn-primary ai-fix-link" href="{{ $findingService->fixUrl($finding) }}" data-ai-fix="{{ $findingService->focusKey($finding) }}">Fix</a>
                        @if($canAct)
                            <form method="POST" action="{{ route('admin.ai-manager.findings.snooze', $finding) }}" class="ai-inline-form">
                                @csrf
                                <input type="hidden" name="preset" value="hour">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Snooze 1h</button>
                            </form>
                            <form method="POST" action="{{ route('admin.ai-manager.findings.snooze', $finding) }}" class="ai-inline-form">
                                @csrf
                                <input type="hidden" name="preset" value="today">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Snooze today</button>
                            </form>
                            <form method="POST" action="{{ route('admin.ai-manager.findings.dismiss', $finding) }}" class="ai-inline-form ai-dismiss-form">
                                @csrf
                                <input type="hidden" name="reason" value="">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Dismiss</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="card-body text-center py-4">
                @if($activeFilterCount > 0)
                    <p class="mb-1 fw-semibold">No issues match these filters.</p>
                    <p class="text-muted mb-3">Clear the filters to see the full list.</p>
                    <a href="{{ route('admin.ai-manager.my-issues') }}" class="btn btn-outline-secondary">Clear filters</a>
                @else
                    <p class="mb-1 fw-semibold">Nothing open.</p>
                    <p class="text-muted mb-0">Click Check now to scan leads, bookings, calls, WhatsApp and providers.</p>
                @endif
            </div>
        </div>
    @endforelse

    @if($findings->hasPages())
        <div class="d-flex justify-content-end mt-2">
            {!! $findings->links() !!}
        </div>
    @endif
</div>

<div class="offcanvas offcanvas-end ai-issues-filters-offcanvas"
     tabindex="-1"
     id="aiIssuesFiltersOffcanvas"
     aria-labelledby="aiIssuesFiltersOffcanvasLabel">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title mb-0" id="aiIssuesFiltersOffcanvasLabel">Filter</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <form method="GET" action="{{ route('admin.ai-manager.my-issues') }}" id="ai-issues-filter-form" class="d-flex flex-column flex-grow-1" style="min-height:0;">
        <div class="offcanvas-body">
            <div>
                <label for="ai-issues-q">Search</label>
                <input id="ai-issues-q" type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Title, problem, or record ID" autocomplete="off">
            </div>
            <div>
                <label for="ai-issues-status">Status</label>
                <select id="ai-issues-status" name="status" class="form-control">
                    <option value="open" @selected($filters['status'] === 'open')>Open</option>
                    <option value="snoozed" @selected($filters['status'] === 'snoozed')>Snoozed</option>
                    <option value="dismissed" @selected($filters['status'] === 'dismissed')>Dismissed</option>
                    <option value="resolved" @selected($filters['status'] === 'resolved')>Resolved</option>
                    <option value="all" @selected($filters['status'] === 'all')>All</option>
                </select>
            </div>
            <div>
                <label for="ai-issues-severity">Severity</label>
                <select id="ai-issues-severity" name="severity" class="form-control">
                    <option value="">All severities</option>
                    <option value="urgent" @selected($filters['severity'] === 'urgent')>Urgent (critical + high)</option>
                    @foreach($severityLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['severity'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ai-issues-rule">Rule</label>
                <select id="ai-issues-rule" name="rule" class="form-control">
                    <option value="">All rules</option>
                    @foreach($rules as $key => $title)
                        <option value="{{ $key }}" @selected($filters['rule'] === $key)>{{ $title }}</option>
                    @endforeach
                </select>
            </div>
            @if($filters['owner'] !== '')
                <input type="hidden" name="owner" value="{{ $filters['owner'] }}">
            @endif
            <div>
                <label for="ai-issues-area">Area</label>
                <select id="ai-issues-area" name="area" class="form-control">
                    <option value="">All areas</option>
                    @foreach($areaLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['area'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ai-issues-age">Open since</label>
                <select id="ai-issues-age" name="age" class="form-control">
                    <option value="">Any time</option>
                    @foreach($ageLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['age'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ai-issues-sort">Sort by</label>
                <select id="ai-issues-sort" name="sort" class="form-control">
                    @foreach($sortLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ai-issues-per-page">Per page</label>
                <select id="ai-issues-per-page" name="per_page" class="form-control">
                    @foreach([10, 25, 50] as $size)
                        <option value="{{ $size }}" @selected($filters['per_page'] === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="offcanvas-footer">
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="btn btn-outline-secondary">Clear</a>
            <button type="submit" class="btn btn-primary">Apply</button>
        </div>
    </form>
</div>
@endsection

@push('script')
<script>
(function () {
    var form = document.getElementById('ai-issues-filter-form');
    if (!form) return;
    form.addEventListener('submit', function () {
        form.querySelectorAll('input, select').forEach(function (field) {
            var isDefault = (field.name === 'status' && field.value === 'open')
                || (field.name === 'sort' && field.value === 'severity')
                || (field.name === 'per_page' && field.value === '25');
            if (!field.value || isDefault) {
                field.disabled = true;
            }
        });
    });
})();
</script>
@endpush
