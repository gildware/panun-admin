@extends('adminmodule::layouts.new-master')

@section('title', 'Lead insights')

@section('content')
@php
    $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
    $pct = fn ($n, $total) => $total ? round($n / $total * 100) : 0;
    $bar = fn ($n, $total) => '<div class="progress" style="height:6px"><div class="progress-bar" style="width:'.$pct($n, $total).'%"></div></div>';
@endphp
<div class="main-content">
    <div class="container-fluid">
        <div class="page-title-wrap mb-3"><h2 class="page-title mb-0">Lead insights</h2></div>
        @include('leadmanagement::admin.leads.progress._nav')

        <form method="GET" class="card card-body mb-3">
            <div class="row g-2 align-items-end">
                <div class="col-sm-4"><label class="form-label small mb-1">From</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
                <div class="col-sm-4"><label class="form-label small mb-1">To</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
                <div class="col-sm-4"><button class="btn btn--primary">Apply</button></div>
            </div>
        </form>

        <div class="row g-2 mb-3">
            @foreach([
                'Closed leads' => $closed->count(),
                'Booked' => $outcomes['booked'] ?? 0,
                'Lost' => $lost->count(),
                'AI reviewed' => $reviews->count(),
                'Reason mismatches' => $mismatches,
                'After provider discussion' => $postDiscussion ?? 0,
                'Before provider' => $preProvider ?? 0,
                'Off-platform closes' => $offPlatform ?? 0,
                'First-contact SLA missed' => $slaMissed ?? 0,
            ] as $label => $value)
                <div class="col"><div class="card h-100"><div class="card-body p-3"><div class="small text-muted">{{ $label }}</div><div class="fs-4 fw-bold">{{ $value }}</div></div></div></div>
            @endforeach
        </div>

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h5>Why leads were lost</h5>
                    @forelse($causes as $name => $c)
                        <div class="mb-3">
                            <div class="d-flex justify-content-between"><strong>{{ $name }}</strong><span>{{ $c['count'] }} · {{ $pct($c['count'], $lost->count()) }}%</span></div>
                            {!! $bar($c['count'], $lost->count()) !!}
                            @if($c['subs']->isNotEmpty())
                                <div class="small text-muted mt-1">{{ $c['subs']->map(fn ($n, $s) => "$s ($n)")->implode(', ') }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="text-muted small">No lost leads in this period.</div>
                    @endforelse
                </div></div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h5>Causes found by AI</h5>
                    @forelse($aiCauses as $cause => $n)
                        <div class="mb-2"><div class="d-flex justify-content-between"><span>{{ \Modules\LeadManagement\Services\LeadAiInsightService::causeLabel($cause) }}</span><span>{{ $n }}</span></div>{!! $bar($n, $aiCauses->sum()) !!}</div>
                    @empty
                        <div class="text-muted small">No AI reviews in this period.</div>
                    @endforelse
                    <h5 class="mt-4">Step where leads were lost</h5>
                    @forelse($lostSteps as $s => $n)
                        <div class="mb-2"><div class="d-flex justify-content-between"><span>{{ $C::stepLabel($s) }}</span><span>{{ $n }}</span></div>{!! $bar($n, $lost->count()) !!}</div>
                    @empty
                        <div class="text-muted small">No lost leads in this period.</div>
                    @endforelse
                </div></div>
            </div>

            <div class="col-lg-5">
                <div class="card h-100"><div class="card-body">
                    <h5>Average time in each step</h5>
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Step</th><th>Leads</th><th>Average</th></tr></thead>
                        <tbody>
                        @forelse($durations as $label => $d)
                            <tr><td>{{ $label }}</td><td>{{ $d['count'] }}</td><td>{{ $C::duration($d['avg']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">No completed steps yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div></div>
            </div>
            <div class="col-lg-7">
                <div class="card h-100"><div class="card-body">
                    <h5>Price gap</h5>
                    <div class="small text-muted mb-2">
                        Average quote above budget — booked: {{ $gapSummary['booked'] === null ? '—' : $gapSummary['booked'].'%' }},
                        lost: {{ $gapSummary['lost'] === null ? '—' : $gapSummary['lost'].'%' }}
                    </div>
                    @if(!empty($gapByCategory) && $gapByCategory->isNotEmpty())
                        <div class="small mb-2">
                            @foreach($gapByCategory->take(8) as $g)
                                <div class="d-flex justify-content-between"><span>{{ $g['label'] }}</span><span>{{ $g['median'] }}% · {{ $g['count'] }}</span></div>
                            @endforeach
                        </div>
                    @endif
                    <div class="small text-muted mb-2">Second provider checked on {{ $secondChecked ?? 0 }} lost leads. Ads/AI/Web booked {{ $sourceSplit['ads']['booked'] ?? 0 }} / lost {{ $sourceSplit['ads']['lost'] ?? 0 }}. Direct booked {{ $sourceSplit['direct']['booked'] ?? 0 }} / lost {{ $sourceSplit['direct']['lost'] ?? 0 }}.</div>
                    <div class="table-responsive" style="max-height: 320px;">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Lead</th><th>Quote</th><th>Budget</th><th>Gap</th><th>Outcome</th></tr></thead>
                            <tbody>
                            @forelse($priceGaps->take(50) as $g)
                                <tr>
                                    <td><a href="{{ route('admin.lead.show', $g['p']->lead_id) }}">#{{ $g['p']->lead_id }}</a></td>
                                    <td>₹{{ number_format((float) $g['p']->quoted_price) }}</td>
                                    <td>₹{{ number_format((float) $g['p']->customer_budget) }}</td>
                                    <td class="{{ $g['pct'] >= 30 ? 'text-danger' : '' }}">{{ round($g['pct']) }}%</td>
                                    <td>{{ $C::label($C::OUTCOMES, $g['p']->outcome) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted small">No leads with both quote and budget yet.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div></div>
            </div>

            <div class="col-12">
                <div class="card"><div class="card-body">
                    <h5>Staff follow-up</h5>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Staff</th><th>Open now</th><th>Overdue now</th><th>On time</th><th>Late</th><th>On-time rate</th><th>Booked</th><th>Lost</th><th>Reason mismatches</th><th>Off-platform</th><th>2nd provider</th><th>SLA missed</th></tr></thead>
                            <tbody>
                            @forelse($staff as $s)
                                <tr>
                                    <td>{{ $s['id'] !== '' ? ($names[$s['id']] ?? 'Staff') : 'Unassigned' }}</td>
                                    <td>{{ $s['open'] }}</td>
                                    <td class="{{ $s['overdue'] ? 'text-danger' : '' }}">{{ $s['overdue'] }}</td>
                                    <td>{{ $s['done'] }}</td>
                                    <td>{{ $s['late'] }}</td>
                                    <td>{{ $s['done'] + $s['late'] ? $pct($s['done'], $s['done'] + $s['late']).'%' : '—' }}</td>
                                    <td>{{ $s['booked'] }}</td>
                                    <td>{{ $s['lost'] }}</td>
                                    <td>{{ $s['mismatch'] }}</td>
                                    <td>{{ $s['closed'] ? round(($s['off_platform'] / $s['closed']) * 100).'%' : '—' }}</td>
                                    <td>{{ $s['closed'] ? round(($s['second'] / $s['closed']) * 100).'%' : '—' }}</td>
                                    <td>{{ $s['closed'] ? $s['sla_missed'] : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="12" class="text-muted small">No staff activity yet.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div></div>
            </div>

            <div class="col-12">
                <div class="card"><div class="card-body">
                    <h5>Provider performance</h5>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Provider</th><th>Asked</th><th>Available</th><th>Unavailable</th><th>Dropped out</th><th>Booked</th><th>Failed after discussion</th></tr></thead>
                            <tbody>
                            @forelse($providers as $pr)
                                <tr><td>{{ $pr['name'] }}</td><td>{{ $pr['tried'] }}</td><td>{{ $pr['available'] }}</td><td>{{ $pr['unavailable'] }}</td><td>{{ $pr['dropped'] }}</td><td>{{ $pr['booked'] }}</td><td class="{{ $pr['failed'] ? 'text-danger' : '' }}">{{ $pr['failed'] }}</td></tr>
                            @empty
                                <tr><td colspan="7" class="text-muted small">No provider attempts recorded in this period.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div></div>
            </div>
        </div>
    </div>
</div>
@endsection
