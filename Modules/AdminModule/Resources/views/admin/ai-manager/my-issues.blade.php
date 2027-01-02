@extends('adminmodule::layouts.new-master')

@section('title', 'My Issues')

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
    $issueDetails = $issueDetails ?? [];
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

<div class="content container-fluid ai-issues-page ai-issues-board">
    <div class="ai-issues-head">
        <div class="ai-issues-head__copy">
            <div class="ai-issues-kicker">
                <span class="material-icons" aria-hidden="true">auto_awesome</span>
                AI Manager
            </div>
            <h2>My Issues</h2>
            <p class="ai-issues-lead">Each issue shows who it is about, what happened, and what to do next. A digest is the morning summary of those open issues.</p>
            <div class="ai-issues-links">
                @if(!empty($latestDigest))
                    <a class="ai-btn ai-btn--soft" href="{{ route('admin.ai-manager.digests.show', $latestDigest->id) }}" title="Open this morning's summary of open issues">
                        <span class="material-icons" aria-hidden="true">description</span>
                        Latest digest
                    </a>
                    <a class="ai-btn ai-btn--ghost" href="{{ route('admin.ai-manager.digests') }}" title="See every morning summary">
                        <span class="material-icons" aria-hidden="true">folder_open</span>
                        All digests
                    </a>
                @endif
                <a class="ai-btn ai-btn--ghost" href="{{ route('admin.ai-manager.daily-report') }}" title="Open the Daily AI Report">
                    <span class="material-icons" aria-hidden="true">assignment_turned_in</span>
                    Daily AI Report
                </a>
                @if($isSuper || is_team_lead())
                    <a class="ai-btn ai-btn--ghost" href="{{ route('admin.ai-manager.dashboard') }}" title="Open, close, and rule counts for the team">
                        <span class="material-icons" aria-hidden="true">insights</span>
                        Dashboard
                    </a>
                @endif
            </div>
        </div>
        <div class="ai-issues-toolbar">
            <form method="GET" action="{{ route('admin.ai-manager.my-issues') }}" id="ai-issues-employee-form">
                @foreach($queryBase as $key => $value)
                    @if($key !== 'owner')
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label class="ai-issues-employee-wrap">
                    <span class="material-icons" aria-hidden="true">person</span>
                    <select id="ai-issues-employee" name="owner" class="ai-issues-employee js-select js-select-manual" aria-label="Employee">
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
                </label>
            </form>
            <button type="button"
                    class="ai-btn ai-btn--ghost ai-issues-filter-btn"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#aiIssuesFiltersOffcanvas"
                    aria-controls="aiIssuesFiltersOffcanvas">
                <span class="material-icons" aria-hidden="true">tune</span>
                Filter
                @if($activeFilterCount > 0)
                    <span class="ai-issues-filter-count">{{ $activeFilterCount }}</span>
                @endif
            </button>
            <form method="POST" action="{{ route('admin.ai-manager.run', $queryBase) }}">
                @csrf
                <button type="submit" class="ai-btn ai-btn--primary">
                    <span class="material-icons" aria-hidden="true">sync</span>
                    Check now
                </button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="ai-issues-alert">{{ session('success') }}</div>
    @endif

    <div class="ai-issues-areas">
        <a class="ai-issues-area {{ $filters['area'] === '' ? 'is-active' : '' }}" href="{{ $listUrl(['area' => null, 'status' => null]) }}">All areas <strong>{{ $summary['open'] }}</strong></a>
        @foreach($areas as $area)
            <a class="ai-issues-area {{ $filters['area'] === $area ? 'is-active' : '' }}" href="{{ $listUrl(['area' => $area, 'status' => null]) }}">{{ $areaLabels[$area] }} <strong>{{ $summary['areas'][$area] ?? 0 }}</strong></a>
        @endforeach
    </div>

    <div class="ai-issues-count">
        <div>
            <strong>{{ $findings->total() }}</strong>
            {{ $findings->total() === 1 ? 'issue' : 'issues' }}
            @if($activeFilterCount > 0)
                <span class="ai-issues-count__muted">· {{ $activeFilterCount }} {{ $activeFilterCount === 1 ? 'filter' : 'filters' }} on</span>
            @endif
        </div>
        @if($findings->total() > 0)
            <span class="ai-issues-count__muted">Showing {{ $findings->firstItem() }}–{{ $findings->lastItem() }} · {{ $sortLabels[$filters['sort']] }}</span>
        @endif
    </div>

    @forelse($findings as $finding)
        @php
            $findingService = app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class);
            $isOpen = $finding->isCurrentlyOpen();
            $detail = $issueDetails[$finding->id] ?? [];
            $openUrl = $detail['open_url'] ?? $findingService->fixUrl($finding);
            $steps = $detail['steps'] ?? $finding->fix_steps ?? [];
            $statusLabel = match ($finding->status) {
                'snoozed' => $isOpen ? 'Open' : 'Snoozed',
                'dismissed' => 'Dismissed',
                'resolved', 'auto_resolved' => 'Resolved',
                default => 'Open',
            };
        @endphp
        <article class="ai-issue-card ai-issue-card--{{ $finding->severity }}">
            <div class="ai-issue-top">
                <div class="ai-issue-title">
                    <span class="ai-sev ai-sev--{{ $finding->severity }}">{{ $severityLabels[$finding->severity] ?? ucfirst($finding->severity) }}</span>
                    @if(! $isOpen)
                        <span class="ai-issue-status ai-issue-status--{{ $finding->status }}">{{ $statusLabel }}</span>
                    @endif
                    <strong>{{ $finding->title }}</strong>
                </div>
                <div class="ai-issue-top__end">
                    <span class="ai-issue-age">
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
                    <div class="ai-issue-actions">
                        <form method="POST" action="{{ route('admin.ai-manager.findings.recheck', $finding) }}" class="ai-inline-form">
                            @csrf
                            <button type="submit" class="ai-btn ai-btn--ghost ai-issue-refresh" title="Refresh only this issue">
                                <span class="material-icons" aria-hidden="true">refresh</span>
                                <span class="ai-issue-refresh__label">Refresh</span>
                            </button>
                        </form>
                        <a class="ai-btn ai-btn--primary ai-fix-link" href="{{ $openUrl }}" data-ai-fix="{{ $findingService->focusKey($finding) }}" title="Open this record and show how to fix it">
                            <span class="material-icons" aria-hidden="true">build</span>
                            Fix
                        </a>
                    </div>
                </div>
            </div>
            <div class="ai-issue-who">
                @if(!empty($detail['who']))
                    <strong>{{ $detail['who'] }}</strong>
                @endif
                @if(!empty($detail['phone']))
                    <a class="ai-issue-phone" href="tel:{{ preg_replace('/\s+/', '', $detail['phone']) }}">{{ $detail['phone'] }}</a>
                @endif
                <span>{{ $detail['record'] ?? (($entityLabels[$finding->entity_type] ?? ucfirst($finding->entity_type)).' #'.$finding->entity_id) }}</span>
            </div>
            <div class="ai-issue-sub">
                <span>{{ $ownerName($finding) }}</span>
                @if($finding->last_detected_at)
                    <span>Checked {{ $finding->last_detected_at->diffForHumans() }}</span>
                @endif
            </div>
            <div class="ai-issue-detail">
                <div class="ai-issue-block">
                    <span>What happened</span>
                    <p>{{ $detail['summary'] ?? $detail['what'] ?? $finding->problem }}</p>
                </div>
                @if(!empty($detail['why']))
                    <div class="ai-issue-block">
                        <span>Why it matters</span>
                        <p>{{ $detail['why'] }}</p>
                    </div>
                @endif
                @if(!empty($detail['quote']))
                    <blockquote class="ai-issue-quote">“{{ $detail['quote'] }}”</blockquote>
                @endif
                @if(!empty($detail['facts']))
                    <dl class="ai-issue-facts">
                        @foreach($detail['facts'] as $fact)
                            <div class="{{ mb_strlen((string) $fact['value']) > 42 ? 'is-wide' : '' }}">
                                <dt>{{ $fact['label'] }}</dt>
                                <dd>{{ $fact['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>
            @if(!empty($steps))
                <div class="ai-issue-fix">
                    <div class="ai-issue-steps">
                        <span>How to fix</span>
                        <ol>
                            @foreach($steps as $step)
                                <li>{{ $step }}</li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            @endif
        </article>
    @empty
        <div class="ai-issues-empty">
            @if($activeFilterCount > 0)
                <span class="material-icons" aria-hidden="true">filter_alt_off</span>
                <p class="ai-issues-empty__title">No issues match these filters.</p>
                <p class="ai-issues-empty__text">Clear the filters to see the full list.</p>
                <a href="{{ route('admin.ai-manager.my-issues') }}" class="ai-btn ai-btn--ghost">Clear filters</a>
            @else
                <span class="material-icons" aria-hidden="true">task_alt</span>
                <p class="ai-issues-empty__title">Nothing open.</p>
                <p class="ai-issues-empty__text">Click Check now to scan leads, bookings, calls, WhatsApp and providers.</p>
            @endif
        </div>
    @endforelse

    @if($findings->hasPages())
        <div class="ai-issues-pager">
            {!! $findings->links() !!}
        </div>
    @endif
</div>

<div class="offcanvas offcanvas-end ai-issues-filters-offcanvas"
     tabindex="-1"
     id="aiIssuesFiltersOffcanvas"
     aria-labelledby="aiIssuesFiltersOffcanvasLabel">
    <div class="offcanvas-header">
        <div>
            <h5 class="offcanvas-title mb-0" id="aiIssuesFiltersOffcanvasLabel">Filter issues</h5>
            <p class="ai-issues-filters-offcanvas__hint">Narrow the list, then apply.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <form method="GET" action="{{ route('admin.ai-manager.my-issues') }}" id="ai-issues-filter-form">
        <div class="offcanvas-body">
            <div class="ai-issues-field">
                <label for="ai-issues-q">Search</label>
                <input id="ai-issues-q" type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Name, phone, booking, or record ID" autocomplete="off">
            </div>
            <div class="ai-issues-field">
                <label for="ai-issues-status">Status</label>
                <select id="ai-issues-status" name="status" class="form-control js-select js-select-manual" data-dropdown-parent="#aiIssuesFiltersOffcanvas">
                    <option value="open" @selected($filters['status'] === 'open')>Open</option>
                    <option value="snoozed" @selected($filters['status'] === 'snoozed')>Snoozed</option>
                    <option value="dismissed" @selected($filters['status'] === 'dismissed')>Dismissed</option>
                    <option value="resolved" @selected($filters['status'] === 'resolved')>Resolved</option>
                    <option value="all" @selected($filters['status'] === 'all')>All</option>
                </select>
            </div>
            <div class="ai-issues-field">
                <label for="ai-issues-severity">Severity</label>
                <select id="ai-issues-severity" name="severity" class="form-control js-select js-select-manual" data-dropdown-parent="#aiIssuesFiltersOffcanvas">
                    <option value="">All severities</option>
                    <option value="urgent" @selected($filters['severity'] === 'urgent')>Urgent (critical + high)</option>
                    @foreach($severityLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['severity'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ai-issues-field">
                <label for="ai-issues-rule">Rule</label>
                <select id="ai-issues-rule" name="rule" class="form-control js-select js-select-manual" data-dropdown-parent="#aiIssuesFiltersOffcanvas">
                    <option value="">All rules</option>
                    @foreach($rules as $key => $title)
                        <option value="{{ $key }}" @selected($filters['rule'] === $key)>{{ $title }}</option>
                    @endforeach
                </select>
            </div>
            @if($filters['owner'] !== '')
                <input type="hidden" name="owner" value="{{ $filters['owner'] }}">
            @endif
            <div class="ai-issues-field">
                <label for="ai-issues-area">Area</label>
                <select id="ai-issues-area" name="area" class="form-control js-select js-select-manual" data-dropdown-parent="#aiIssuesFiltersOffcanvas">
                    <option value="">All areas</option>
                    @foreach($areaLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['area'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ai-issues-field">
                <label for="ai-issues-age">Open since</label>
                <select id="ai-issues-age" name="age" class="form-control js-select js-select-manual" data-dropdown-parent="#aiIssuesFiltersOffcanvas">
                    <option value="">Any time</option>
                    @foreach($ageLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['age'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ai-issues-field">
                <label for="ai-issues-sort">Sort by</label>
                <select id="ai-issues-sort" name="sort" class="form-control js-select js-select-manual" data-dropdown-parent="#aiIssuesFiltersOffcanvas">
                    @foreach($sortLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ai-issues-field">
                <label for="ai-issues-per-page">Per page</label>
                <select id="ai-issues-per-page" name="per_page" class="form-control js-select js-select-manual" data-dropdown-parent="#aiIssuesFiltersOffcanvas">
                    @foreach([10, 25, 50] as $size)
                        <option value="{{ $size }}" @selected($filters['per_page'] === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="offcanvas-footer">
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="ai-btn ai-btn--ghost">Clear</a>
            <button type="submit" class="ai-btn ai-btn--primary">Apply filters</button>
        </div>
    </form>
</div>
@endsection

@push('script')
<script>
(function () {
    function bootSearchableSelects(root) {
        if (!window.jQuery || !jQuery.fn.select2) return;
        jQuery(root || document).find('select.js-select').each(function () {
            var $el = jQuery(this);
            if ($el.data('select2') || $el.hasClass('select2-hidden-accessible')) {
                try { $el.select2('destroy'); } catch (e) {}
            }
            $el.removeClass('select2-hidden-accessible').removeAttr('data-select2-id aria-hidden tabindex');
            jQuery(this.parentNode).children('.select2-container').remove();
            var parent = $el.data('dropdownParent') || $el.data('dropdown-parent');
            $el.select2({
                width: '100%',
                dropdownParent: parent ? jQuery(parent) : jQuery(document.body),
                dropdownCssClass: 'ai-issues-select2-drop',
                minimumResultsForSearch: 0
            });
        });
    }

    function refreshOffcanvasSelects() {
        var panel = document.getElementById('aiIssuesFiltersOffcanvas');
        if (!panel) return;
        bootSearchableSelects(panel);
    }

    function startSelects() {
        bootSearchableSelects(document.querySelector('.ai-issues-toolbar'));
        refreshOffcanvasSelects();
        if (window.jQuery) {
            jQuery('#ai-issues-employee').off('change.aiIssues').on('change.aiIssues', function () {
                this.form.submit();
            });
        }
        var panel = document.getElementById('aiIssuesFiltersOffcanvas');
        if (panel && !panel.dataset.aiSelectBound) {
            panel.dataset.aiSelectBound = '1';
            panel.addEventListener('shown.bs.offcanvas', refreshOffcanvasSelects);
        }
    }

    if (document.readyState === 'complete') {
        startSelects();
    } else {
        window.addEventListener('load', startSelects);
    }

    var form = document.getElementById('ai-issues-filter-form');
    if (form) {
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
    }

    document.querySelectorAll('.ai-issue-refresh').forEach(function (button) {
        button.form?.addEventListener('submit', function () {
            var label = button.querySelector('.ai-issue-refresh__label');
            button.disabled = true;
            if (label) label.textContent = 'Refreshing...';
        });
    });
})();
</script>
@endpush
