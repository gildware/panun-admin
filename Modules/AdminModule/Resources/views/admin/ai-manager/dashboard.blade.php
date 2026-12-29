@extends('adminmodule::layouts.new-master')

@section('title', 'AI Manager dashboard')

@section('content')
@php
    $ruleConfig = collect(config('ai_manager.rules', []));
    $ruleTitles = $ruleConfig
        ->mapWithKeys(fn (array $rule, string $key) => [$key => (string) ($rule['title'] ?? '')])
        ->all();
    $ruleSeverities = $ruleConfig
        ->mapWithKeys(fn (array $rule, string $key) => [$key => (string) ($rule['severity'] ?? 'low')])
        ->all();
    $ruleSeverity = function ($key) use ($ruleSeverities) {
        $severity = strtolower((string) ($ruleSeverities[(string) $key] ?? 'low'));

        return in_array($severity, ['critical', 'high', 'medium', 'low'], true) ? $severity : 'low';
    };
    $issuesUrl = function (array $query = []) {
        return route('admin.ai-manager.my-issues', array_filter($query, fn ($value) => $value !== null && $value !== ''));
    };
    $ruleTitle = function ($key) use ($ruleTitles) {
        $key = (string) $key;
        $title = $ruleTitles[$key] ?? '';
        if ($title !== '') {
            return $title;
        }

        return $key === '' ? 'Unknown rule' : ucfirst(str_replace(['.', '_'], [' ', ' '], $key));
    };
    $severityLabels = [
        'critical' => 'Critical',
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
    ];
    $bySeverity = [];
    foreach (array_keys($severityLabels) as $severity) {
        $total = (int) data_get($dash['by_severity'], $severity, 0);
        if ($total > 0) {
            $bySeverity[$severity] = $total;
        }
    }
    $trend = collect($dash['trend'] ?? []);
    $trendMax = max(1, (int) $trend->max(fn ($row) => max((int) $row['opened'], (int) $row['closed'])));
@endphp
<div class="content container-fluid ai-issues-page ai-issues-board ai-dash-page">
    <div class="ai-issues-head">
        <div class="ai-issues-head__copy">
            <div class="ai-issues-kicker">
                <span class="material-icons" aria-hidden="true">auto_awesome</span>
                AI Manager
            </div>
            <h2>Dashboard</h2>
            <p class="ai-issues-lead">Open issues, how fast they close, and which rules keep coming back.</p>
        </div>
        <div class="ai-issues-toolbar">
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="ai-btn ai-btn--ghost">
                <span class="material-icons" aria-hidden="true">report</span>
                My Issues
            </a>
            @if(auth()->user()?->user_type === 'super-admin')
                <a href="{{ route('admin.ai-manager.settings') }}" class="ai-btn ai-btn--primary">
                    <span class="material-icons" aria-hidden="true">tune</span>
                    Settings
                </a>
            @endif
        </div>
    </div>

    <div class="ai-dash-stats">
        <a class="ai-dash-stat ai-dash-stat--open" href="{{ $issuesUrl() }}">
            <b>{{ number_format((int) $dash['open']) }}</b>
            <span>Open issues</span>
        </a>
        <div class="ai-dash-stat ai-dash-stat--time">
            <b>{{ $dash['mean_hours'] }}h</b>
            <span>Average time to close</span>
        </div>
        <div class="ai-dash-stat ai-dash-stat--closed">
            <b>{{ number_format((int) $dash['auto_resolved']) }}</b>
            <span>Closed by the next check</span>
        </div>
        <div class="ai-dash-stat ai-dash-stat--dismissed">
            <b>{{ number_format((int) $dash['dismissed']) }}</b>
            <span>Dismissed</span>
        </div>
        <div class="ai-dash-stat ai-dash-stat--tokens">
            <b>{{ number_format((int) $dash['tokens_today']) }}</b>
            <span>AI tokens today of {{ number_format((int) $dash['token_budget']) }}</span>
        </div>
    </div>

    <section class="ai-dash-panel">
        <div class="ai-dash-panel__head">
            <h3>Last 14 days</h3>
            <div class="ai-dash-legend">
                <span><i class="ai-dash-legend__opened"></i> Opened</span>
                <span><i class="ai-dash-legend__closed"></i> Closed</span>
            </div>
        </div>
        <div class="ai-dash-trend">
            @foreach($trend as $row)
                @php
                    $opened = (int) $row['opened'];
                    $closed = (int) $row['closed'];
                    $dayLabel = \Illuminate\Support\Carbon::parse($row['day'])->format('d M');
                @endphp
                <div class="ai-dash-trend__col" title="{{ $dayLabel }}: {{ $opened }} opened, {{ $closed }} closed">
                    <div class="ai-dash-trend__bars">
                        <span class="ai-dash-trend__bar ai-dash-trend__bar--opened" style="height: {{ (int) round(($opened / $trendMax) * 100) }}%"></span>
                        <span class="ai-dash-trend__bar ai-dash-trend__bar--closed" style="height: {{ (int) round(($closed / $trendMax) * 100) }}%"></span>
                    </div>
                    <small>{{ $dayLabel }}</small>
                </div>
            @endforeach
        </div>
    </section>

    <div class="ai-dash-grid">
        <section class="ai-dash-panel">
            <h3>Open by rule</h3>
            @forelse($dash['by_rule'] as $row)
                @php $severity = $ruleSeverity($row->rule_key); @endphp
                <div class="ai-dash-row ai-dash-row--rule ai-dash-row--{{ $severity }}">
                    <span class="ai-dash-rule">
                        <i class="ai-dash-dot ai-dash-dot--{{ $severity }}" aria-hidden="true"></i>
                        {{ $ruleTitle($row->rule_key) }}
                    </span>
                    <strong>{{ number_format((int) $row->total) }}</strong>
                    <a class="ai-dash-view" href="{{ $issuesUrl(['rule' => $row->rule_key, 'status' => 'open']) }}" title="View all {{ $ruleTitle($row->rule_key) }} issues" aria-label="View all {{ $ruleTitle($row->rule_key) }} issues">
                        <span class="material-icons" aria-hidden="true">visibility</span>
                    </a>
                </div>
            @empty
                <p class="ai-dash-empty">No open issues.</p>
            @endforelse
        </section>

        <section class="ai-dash-panel">
            <h3>Open by severity</h3>
            @forelse($bySeverity as $severity => $total)
                <div class="ai-dash-row ai-dash-row--{{ $severity }}">
                    <span class="ai-sev ai-sev--{{ $severity }}">{{ $severityLabels[$severity] }}</span>
                    <strong>{{ number_format($total) }}</strong>
                    <a class="ai-dash-view" href="{{ $issuesUrl(['severity' => $severity, 'status' => 'open']) }}" title="View all {{ $severityLabels[$severity] }} issues" aria-label="View all {{ $severityLabels[$severity] }} issues">
                        <span class="material-icons" aria-hidden="true">visibility</span>
                    </a>
                </div>
            @empty
                <p class="ai-dash-empty">No open issues.</p>
            @endforelse
        </section>

        <section class="ai-dash-panel">
            <h3>Open by employee</h3>
            @forelse($dash['by_employee'] as $row)
                @php
                    $ownerQuery = !empty($row['owner_user_id']) ? ['owner' => $row['owner_user_id']] : ['owner' => 'unassigned'];
                @endphp
                <div class="ai-dash-row {{ empty($row['owner_user_id']) ? 'ai-dash-row--medium' : '' }}">
                    <span>{{ $row['name'] }}</span>
                    <strong>{{ number_format((int) $row['total']) }}</strong>
                    <a class="ai-dash-view" href="{{ $issuesUrl($ownerQuery + ['status' => 'open']) }}" title="View all {{ $row['name'] }} issues" aria-label="View all {{ $row['name'] }} issues">
                        <span class="material-icons" aria-hidden="true">visibility</span>
                    </a>
                </div>
            @empty
                <p class="ai-dash-empty">No open issues.</p>
            @endforelse
        </section>

        <section class="ai-dash-panel">
            <h3>Top recurring gaps, 30 days</h3>
            @forelse($dash['gaps'] as $row)
                @php $severity = $ruleSeverity($row->rule_key); @endphp
                <div class="ai-dash-row ai-dash-row--{{ $severity }}">
                    <span class="ai-dash-rule">
                        <i class="ai-dash-dot ai-dash-dot--{{ $severity }}" aria-hidden="true"></i>
                        {{ $ruleTitle($row->rule_key) }}
                    </span>
                    <strong>{{ number_format((int) $row->total) }}</strong>
                    <a class="ai-dash-view" href="{{ $issuesUrl(['rule' => $row->rule_key, 'status' => 'all']) }}" title="View all {{ $ruleTitle($row->rule_key) }} issues" aria-label="View all {{ $ruleTitle($row->rule_key) }} issues">
                        <span class="material-icons" aria-hidden="true">visibility</span>
                    </a>
                </div>
            @empty
                <p class="ai-dash-empty">No issues in the last 30 days.</p>
            @endforelse
        </section>
    </div>

    <section class="ai-dash-panel">
        <h3>Recent audit runs</h3>
        @forelse($dash['runs'] as $run)
            @php
                $ok = empty($run->error);
            @endphp
            <div class="ai-dash-run">
                <span class="ai-dash-run__rule">{{ $ruleTitle($run->rule_key) }}</span>
                <span>{{ number_format((int) $run->found) }} found</span>
                <span>{{ number_format((int) $run->duration_ms) }} ms</span>
                <span class="ai-dash-run__status {{ $ok ? 'is-ok' : 'is-error' }}">{{ $ok ? 'OK' : $run->error }}</span>
            </div>
        @empty
            <p class="ai-dash-empty">No runs yet.</p>
        @endforelse
    </section>

    <section class="ai-dash-panel">
        <h3>Dismiss-reason tuning</h3>
        @forelse($dash['tuning'] as $row)
            <div class="ai-dash-run ai-dash-run--tuning">
                <span class="ai-dash-run__rule">{{ $ruleTitle($row->rule_key) }}</span>
                <span>{{ $row->dismiss_reason }}</span>
                <strong>{{ number_format((int) $row->total) }}</strong>
            </div>
        @empty
            <p class="ai-dash-empty">No dismiss reasons yet.</p>
        @endforelse
        <p class="ai-dash-note">If the same reason keeps coming back, raise the time limit or turn the rule off in settings.</p>
    </section>
</div>
@endsection
