@php
    $payload = $payload ?? [];
    $kind = $kind ?? 'daily_work';
    $compact = ! empty($compact);
    $isSelf = $kind === 'eod_self';
    $employees = $isSelf
        ? [is_array($payload['employee'] ?? null) ? $payload['employee'] : []]
        : (is_array($payload['employees'] ?? null) ? $payload['employees'] : []);
    $workers = [];
    $idle = [];
    foreach ($employees as $employee) {
        if (! is_array($employee) || $employee === []) {
            continue;
        }
        if (! empty($employee['worked'])) {
            $workers[] = $employee;
        } else {
            $idle[] = $employee;
        }
    }
    $team = is_array($payload['team'] ?? null) ? $payload['team'] : [];
    $self = $isSelf ? ($employees[0] ?? []) : [];
    $selfQty = is_array($self['quantity'] ?? null) ? $self['quantity'] : [];
    $selfTime = is_array($self['time'] ?? null) ? $self['time'] : [];
    $selfQuality = is_array($self['quality'] ?? null) ? $self['quality'] : [];
    $uniqueIssues = function (array $titles): array {
        $counts = [];
        foreach ($titles as $title) {
            $title = trim((string) $title);
            if ($title === '') {
                continue;
            }
            $counts[$title] = ($counts[$title] ?? 0) + 1;
        }

        return $counts;
    };
    $qualityLabel = function (int $correct, int $incorrect, int $handled): string {
        if ($handled <= 0) {
            return '—';
        }

        return $correct.' ok · '.$incorrect.' issues';
    };
@endphp
<div class="ai-eod {{ $compact ? 'ai-eod--compact' : '' }} {{ $isSelf ? 'ai-eod--self' : '' }}">
    @if($isSelf)
        <div class="ai-eod-kpis">
            <div class="ai-eod-kpi"><b>{{ (int) ($selfQty['leads_handled'] ?? 0) }}</b><span>Leads</span></div>
            <div class="ai-eod-kpi"><b>{{ (int) ($selfQty['bookings_handled'] ?? 0) }}</b><span>Bookings</span></div>
            <div class="ai-eod-kpi"><b>{{ (int) ($selfQty['calls'] ?? 0) }}</b><span>Calls</span></div>
            <div class="ai-eod-kpi"><b>{{ (int) ($selfQty['whatsapp_replies'] ?? 0) }}</b><span>WhatsApp</span></div>
            <div class="ai-eod-kpi"><b>{{ $selfTime['worked_label'] ?? '0m' }}</b><span>Worked</span></div>
            <div class="ai-eod-kpi"><b>{{ $selfTime['break_label'] ?? '0m' }}</b><span>Breaks</span></div>
            <div class="ai-eod-kpi {{ ((int) ($selfQuality['incorrect_leads'] ?? 0) + (int) ($selfQuality['incorrect_bookings'] ?? 0)) > 0 ? 'is-warn' : '' }}">
                <b>{{ (int) ($selfQuality['incorrect_leads'] ?? 0) + (int) ($selfQuality['incorrect_bookings'] ?? 0) }}</b>
                <span>Data issues</span>
            </div>
            <div class="ai-eod-kpi {{ ((int) ($selfQuality['open_findings'] ?? 0)) > 0 ? 'is-alert' : '' }}">
                <b>{{ (int) ($selfQuality['open_findings'] ?? 0) }}</b>
                <span>Open issues</span>
            </div>
        </div>
        @if(! $compact)
            <div class="ai-eod-self-grid">
                <section>
                    <h3>Quantity</h3>
                    <dl>
                        <div><dt>Leads handled</dt><dd>{{ (int) ($selfQty['leads_handled'] ?? 0) }}</dd></div>
                        <div><dt>Lead follow-ups</dt><dd>{{ (int) ($selfQty['lead_followups_taken'] ?? 0) }}</dd></div>
                        <div><dt>Bookings handled</dt><dd>{{ (int) ($selfQty['bookings_handled'] ?? 0) }}</dd></div>
                        <div><dt>Booking follow-ups</dt><dd>{{ (int) ($selfQty['booking_followups_taken'] ?? 0) }}</dd></div>
                        <div><dt>Calls</dt><dd>{{ (int) ($selfQty['calls'] ?? 0) }} ({{ (int) ($selfQty['calls_answered'] ?? 0) }} answered)</dd></div>
                        <div><dt>WhatsApp replies</dt><dd>{{ (int) ($selfQty['whatsapp_replies'] ?? 0) }}</dd></div>
                    </dl>
                </section>
                <section>
                    <h3>Time</h3>
                    <dl>
                        <div><dt>Worked</dt><dd>{{ $selfTime['worked_label'] ?? '0m' }}</dd></div>
                        <div><dt>Breaks</dt><dd>{{ $selfTime['break_label'] ?? '0m' }}</dd></div>
                        <div><dt>Away</dt><dd>{{ $selfTime['away_label'] ?? '0m' }}</dd></div>
                        <div><dt>First login</dt><dd>{{ $selfTime['first_login'] ?? '—' }}</dd></div>
                    </dl>
                </section>
                <section>
                    <h3>Quality</h3>
                    <dl>
                        <div><dt>Leads</dt><dd>{{ $qualityLabel((int) ($selfQuality['correct_leads'] ?? 0), (int) ($selfQuality['incorrect_leads'] ?? 0), (int) ($selfQty['leads_handled'] ?? 0)) }}</dd></div>
                        <div><dt>Bookings</dt><dd>{{ $qualityLabel((int) ($selfQuality['correct_bookings'] ?? 0), (int) ($selfQuality['incorrect_bookings'] ?? 0), (int) ($selfQty['bookings_handled'] ?? 0)) }}</dd></div>
                        @if((int) ($selfQuality['lead_quality_scored'] ?? 0) > 0)
                            <div><dt>Lead data score</dt><dd>{{ (float) ($selfQuality['lead_quality_avg'] ?? 0) }} avg</dd></div>
                        @endif
                        <div><dt>Open issues</dt><dd>{{ (int) ($selfQuality['open_findings'] ?? 0) }} · {{ (int) ($selfQuality['critical_findings'] ?? 0) }} critical · {{ (int) ($selfQuality['high_findings'] ?? 0) }} high</dd></div>
                    </dl>
                </section>
            </div>
            @php $selfIssues = $uniqueIssues((array) ($selfQuality['finding_titles'] ?? [])); @endphp
            @if($selfIssues !== [])
                <ul class="ai-eod-issues">
                    @foreach($selfIssues as $title => $count)
                        <li>{{ $title }}@if($count > 1) × {{ $count }}@endif</li>
                    @endforeach
                </ul>
            @endif
        @endif
    @else
        <div class="ai-eod-kpis">
            <div class="ai-eod-kpi"><b>{{ (int) ($team['worked'] ?? count($workers)) }}</b><span>Worked</span></div>
            <div class="ai-eod-kpi"><b>{{ (int) ($team['leads_handled'] ?? 0) }}</b><span>Leads</span></div>
            <div class="ai-eod-kpi"><b>{{ (int) ($team['bookings_handled'] ?? 0) }}</b><span>Bookings</span></div>
            <div class="ai-eod-kpi"><b>{{ (int) ($team['calls'] ?? 0) }}</b><span>Calls</span></div>
            <div class="ai-eod-kpi"><b>{{ (int) ($team['whatsapp_replies'] ?? 0) }}</b><span>WhatsApp</span></div>
            <div class="ai-eod-kpi {{ ((int) ($team['open_findings'] ?? 0)) > 0 ? 'is-alert' : '' }}"><b>{{ (int) ($team['open_findings'] ?? 0) }}</b><span>Open issues</span></div>
        </div>

        @if($workers !== [])
            <div class="ai-eod-table-wrap">
                <table class="ai-eod-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Leads</th>
                            <th>Bookings</th>
                            <th>Calls</th>
                            <th>WhatsApp</th>
                            <th>Worked</th>
                            <th>Breaks</th>
                            <th>Lead quality</th>
                            <th>Booking quality</th>
                            <th>Issues</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workers as $employee)
                            @php
                                $qty = is_array($employee['quantity'] ?? null) ? $employee['quantity'] : [];
                                $time = is_array($employee['time'] ?? null) ? $employee['time'] : [];
                                $quality = is_array($employee['quality'] ?? null) ? $employee['quality'] : [];
                                $worked = ! empty($employee['worked']);
                                $leadHandled = (int) ($qty['leads_handled'] ?? 0);
                                $bookingHandled = (int) ($qty['bookings_handled'] ?? 0);
                                $issues = $uniqueIssues((array) ($quality['finding_titles'] ?? []));
                            @endphp
                            <tr class="{{ $worked ? '' : 'is-idle' }}">
                                <td>
                                    <strong>{{ $employee['name'] ?? 'Employee' }}</strong>
                                    <span>{{ $worked ? 'Worked' : 'No work' }}</span>
                                </td>
                                <td>{{ (int) ($qty['leads_handled'] ?? 0) }}</td>
                                <td>{{ (int) ($qty['bookings_handled'] ?? 0) }}</td>
                                <td>{{ (int) ($qty['calls'] ?? 0) }}</td>
                                <td>{{ (int) ($qty['whatsapp_replies'] ?? 0) }}</td>
                                <td>{{ $time['worked_label'] ?? '0m' }}</td>
                                <td>{{ $time['break_label'] ?? '0m' }}</td>
                                <td class="{{ ((int) ($quality['incorrect_leads'] ?? 0)) > 0 ? 'is-warn' : '' }}">{{ $qualityLabel((int) ($quality['correct_leads'] ?? 0), (int) ($quality['incorrect_leads'] ?? 0), $leadHandled) }}</td>
                                <td class="{{ ((int) ($quality['incorrect_bookings'] ?? 0)) > 0 ? 'is-warn' : '' }}">{{ $qualityLabel((int) ($quality['correct_bookings'] ?? 0), (int) ($quality['incorrect_bookings'] ?? 0), $bookingHandled) }}</td>
                                <td class="{{ ((int) ($quality['open_findings'] ?? 0)) > 0 ? 'is-alert' : '' }}">{{ (int) ($quality['open_findings'] ?? 0) }}</td>
                            </tr>
                            @if(! $compact && $worked)
                                <tr class="ai-eod-detail">
                                    <td colspan="10">
                                        <div class="ai-eod-detail__grid">
                                            <span>Follow-ups {{ (int) ($qty['lead_followups_taken'] ?? 0) }} lead · {{ (int) ($qty['booking_followups_taken'] ?? 0) }} booking</span>
                                            <span>Away {{ $time['away_label'] ?? '0m' }}@if(! empty($time['first_login'])) · First login {{ $time['first_login'] }}@endif</span>
                                            @if((int) ($quality['lead_quality_scored'] ?? 0) > 0)
                                                <span>Lead data score {{ (float) ($quality['lead_quality_avg'] ?? 0) }}</span>
                                            @endif
                                            <span>{{ (int) ($quality['critical_findings'] ?? 0) }} critical · {{ (int) ($quality['high_findings'] ?? 0) }} high</span>
                                        </div>
                                        @if($issues !== [])
                                            <ul class="ai-eod-issues">
                                                @foreach($issues as $title => $count)
                                                    <li>{{ $title }}@if($count > 1) × {{ $count }}@endif</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if($idle !== [])
            <p class="ai-eod-idle">{{ count($idle) }} {{ count($idle) === 1 ? 'employee' : 'employees' }} had no recorded work: {{ collect($idle)->pluck('name')->filter()->implode(', ') }}.</p>
        @endif
    @endif
</div>
