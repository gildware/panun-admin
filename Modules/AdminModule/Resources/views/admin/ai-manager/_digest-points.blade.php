@php
    $payload = $payload ?? [];
    $kind = $kind ?? 'employee';
    $compact = ! empty($compact);
    $showFix = ! empty($showFix);
    $counts = $payload['counts'] ?? [];
    $items = $payload['items'] ?? [];
    $employees = $payload['employees'] ?? [];
    $callSkips = is_array($payload['call_wrapup_skips'] ?? null) ? $payload['call_wrapup_skips'] : [];
    $hasSkipAlert = $kind !== 'employee' && ! empty($callSkips['has_alert']);
    $skipEmployees = is_array($callSkips['high_skip_employees'] ?? null) ? $callSkips['high_skip_employees'] : [];
    $flaggedSkips = is_array($callSkips['flagged_calls'] ?? null) ? $callSkips['flagged_calls'] : [];
    $visibleFlaggedSkips = $compact ? array_slice($flaggedSkips, 0, 3) : $flaggedSkips;
    $waSkips = is_array($payload['call_whatsapp_skips'] ?? null) ? $payload['call_whatsapp_skips'] : [];
    $hasWaSkipAlert = $kind !== 'employee' && ! empty($waSkips['has_alert']);
    $waSkipEmployees = is_array($waSkips['high_skip_employees'] ?? null) ? $waSkips['high_skip_employees'] : [];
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
    $openLabel = function (array $item): string {
        $rule = (string) ($item['rule_key'] ?? '');
        return match (true) {
            str_starts_with($rule, 'lead.') => 'Open lead',
            str_starts_with($rule, 'booking.') => 'Open booking',
            str_starts_with($rule, 'whatsapp.') => 'Open chat',
            str_starts_with($rule, 'call.') => 'Open call',
            str_starts_with($rule, 'provider.') => 'Open provider',
            str_starts_with($rule, 'customer.') => 'Open customer',
            str_starts_with($rule, 'task.') => 'Open task',
            str_starts_with($rule, 'intake.') => 'Open request',
            default => 'Open record',
        };
    };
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
            @if(!empty($callSkips['flagged_24h']))
                <li class="ai-digest-stat ai-digest-stat--high">
                    <b>{{ (int) $callSkips['flagged_24h'] }}</b>
                    <span>Flagged skips 24h</span>
                </li>
            @elseif($hasSkipAlert && !empty($callSkips['total_24h']))
                <li class="ai-digest-stat ai-digest-stat--medium">
                    <b>{{ (int) $callSkips['total_24h'] }}</b>
                    <span>Not-relevant 24h</span>
                </li>
            @endif
            @if($hasWaSkipAlert && !empty($waSkips['skipped_24h']))
                <li class="ai-digest-stat ai-digest-stat--medium">
                    <b>{{ (int) $waSkips['skipped_24h'] }}</b>
                    <span>WA skipped 24h</span>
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

    @if($hasSkipAlert)
        <p class="ai-digest-heading">Calls marked "Not relevant" (audit)</p>
        @if($skipEmployees !== [])
            <ul class="ai-digest-people">
                @foreach($skipEmployees as $skipEmp)
                    <li>
                        <strong>{{ $skipEmp['name'] ?? 'Employee' }}</strong>
                        <span>{{ (int) ($skipEmp['skips_24h'] ?? 0) }} in 24h</span>
                        <span>{{ (int) ($skipEmp['skips_7d'] ?? 0) }}/{{ (int) ($skipEmp['wrapped_7d'] ?? 0) }} ({{ (int) ($skipEmp['skip_rate_7d'] ?? 0) }}%) in 7d</span>
                        @if((int) ($skipEmp['flagged_24h'] ?? 0) > 0)
                            <span class="ai-digest-count ai-digest-count--high">{{ (int) $skipEmp['flagged_24h'] }} flagged</span>
                        @endif
                        @if($showFix && !empty($skipEmp['calls_url']))
                            <a href="{{ $skipEmp['calls_url'] }}" class="ai-btn ai-btn--ghost ai-digest-issue__fix">Calls</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if($visibleFlaggedSkips !== [])
            <ul class="ai-digest-issues">
                @foreach($visibleFlaggedSkips as $flagged)
                    <li class="ai-digest-issue ai-digest-issue--high">
                        <span class="ai-digest-issue__bullet" aria-hidden="true"></span>
                        <div class="ai-digest-issue__main">
                            <div class="ai-digest-issue__top">
                                <span class="ai-sev ai-sev--high">Review</span>
                                <strong>{{ $flagged['employee'] ?? 'Employee' }} · {{ $flagged['phone'] ?? '—' }}</strong>
                            </div>
                            <p>
                                {{ $flagged['why_flagged'] ?? 'Flagged skip' }}
                                @if(!empty($flagged['reason']))
                                    — "{{ $flagged['reason'] }}"
                                @endif
                            </p>
                        </div>
                        @if($showFix && !empty($flagged['url']))
                            <a href="{{ $flagged['url'] }}" class="ai-btn ai-btn--primary ai-digest-issue__fix">Review</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

    @if($hasWaSkipAlert && $waSkipEmployees !== [])
        <p class="ai-digest-heading">Post-call WhatsApp skipped (audit)</p>
        <ul class="ai-digest-people">
            @foreach($waSkipEmployees as $waEmp)
                <li>
                    <strong>{{ $waEmp['name'] ?? 'Employee' }}</strong>
                    <span>{{ (int) ($waEmp['skipped_24h'] ?? 0) }} in 24h</span>
                    <span class="ai-digest-count ai-digest-count--high">{{ (int) ($waEmp['skipped_7d'] ?? 0) }}/{{ (int) ($waEmp['eligible_7d'] ?? 0) }} ({{ (int) ($waEmp['skip_rate_7d'] ?? 0) }}%) in 7d</span>
                    @if($showFix && !empty($waEmp['calls_url']))
                        <a href="{{ $waEmp['calls_url'] }}" class="ai-btn ai-btn--ghost ai-digest-issue__fix">Calls</a>
                    @endif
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
                        <a href="{{ $item['fix_url'] }}" class="ai-btn ai-btn--primary ai-digest-issue__fix">
                            <span class="material-icons" aria-hidden="true">open_in_new</span>
                            {{ $openLabel($item) }}
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($hiddenCount > 0)
            <p class="ai-digest-more">+ {{ $hiddenCount }} more {{ $hiddenCount === 1 ? 'issue' : 'issues' }}</p>
        @endif
    @endif
</div>
