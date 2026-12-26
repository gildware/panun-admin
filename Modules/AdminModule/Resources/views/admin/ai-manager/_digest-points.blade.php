@php
    $payload = $payload ?? [];
    $kind = $kind ?? 'employee';
    $compact = ! empty($compact);
    $showFix = ! empty($showFix);
    $counts = $payload['counts'] ?? [];
    $items = $payload['items'] ?? [];
    $employees = $payload['employees'] ?? [];
    $open = (int) ($payload['open'] ?? 0);
    $limit = $compact ? 4 : count($items);
    $visibleItems = array_slice($items, 0, $limit);
    $hiddenCount = max(0, count($items) - count($visibleItems));
    $severityLabels = [
        'critical' => 'Critical',
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
    ];
@endphp

<div class="ai-digest {{ $compact ? 'ai-digest--compact' : '' }}">
    <ul class="ai-digest-stats">
        <li class="ai-digest-stat">
            <b>{{ $open }}</b>
            <span>Open</span>
        </li>
        @foreach(['critical', 'high', 'medium', 'low'] as $severity)
            @if(!empty($counts[$severity]))
                <li class="ai-digest-stat ai-digest-stat--{{ $severity }}">
                    <b>{{ (int) $counts[$severity] }}</b>
                    <span>{{ $severityLabels[$severity] }}</span>
                </li>
            @endif
        @endforeach
        @if($kind !== 'employee')
            @if(isset($payload['resolved_24h']))
                <li class="ai-digest-stat">
                    <b>{{ (int) $payload['resolved_24h'] }}</b>
                    <span>Closed 24h</span>
                </li>
            @endif
            @if(isset($payload['resolution_rate']))
                <li class="ai-digest-stat">
                    <b>{{ (int) $payload['resolution_rate'] }}%</b>
                    <span>Resolved</span>
                </li>
            @endif
            @if(isset($payload['open_over_24h']))
                <li class="ai-digest-stat">
                    <b>{{ (int) $payload['open_over_24h'] }}</b>
                    <span>Open 24h+</span>
                </li>
            @endif
            @if(!empty($payload['escalated_to_super']))
                <li class="ai-digest-stat ai-digest-stat--critical">
                    <b>{{ (int) $payload['escalated_to_super'] }}</b>
                    <span>Escalated</span>
                </li>
            @endif
        @endif
    </ul>

    @if($kind !== 'employee' && $employees !== [])
        <ul class="ai-digest-people">
            @foreach($employees as $employee)
                <li>
                    <strong>{{ $employee['name'] ?? 'Employee' }}</strong>
                    <span>{{ (int) ($employee['open'] ?? 0) }} open</span>
                    <span class="{{ (int) ($employee['critical'] ?? 0) > 0 ? 'ai-digest-count ai-digest-count--critical' : '' }}">{{ (int) ($employee['critical'] ?? 0) }} critical</span>
                    <span class="{{ (int) ($employee['high'] ?? 0) > 0 ? 'ai-digest-count ai-digest-count--high' : '' }}">{{ (int) ($employee['high'] ?? 0) }} high</span>
                </li>
            @endforeach
        </ul>
    @endif

    @if($visibleItems !== [])
        <p class="ai-digest-heading">Issues</p>
        <ul class="ai-digest-issues">
            @foreach($visibleItems as $item)
                @php
                    $severity = strtolower((string) ($item['severity'] ?? 'low'));
                    if (! isset($severityLabels[$severity])) {
                        $severity = 'low';
                    }
                @endphp
                <li class="ai-digest-issue ai-digest-issue--{{ $severity }}">
                    <span class="ai-digest-issue__bullet" aria-hidden="true"></span>
                    <div class="ai-digest-issue__main">
                        <div class="ai-digest-issue__top">
                            <span class="ai-sev ai-sev--{{ $severity }}">{{ $severityLabels[$severity] }}</span>
                            <strong>{{ $item['title'] ?? 'Issue' }}</strong>
                        </div>
                        @if(!empty($item['problem']))
                            <p>{{ $item['problem'] }}</p>
                        @endif
                    </div>
                    @if($showFix && !empty($item['fix_url']))
                        <a href="{{ $item['fix_url'] }}" class="btn btn-sm btn-primary ai-digest-issue__fix">Fix</a>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($hiddenCount > 0)
            <p class="ai-digest-more">+ {{ $hiddenCount }} more {{ $hiddenCount === 1 ? 'issue' : 'issues' }}</p>
        @endif
    @endif
</div>
