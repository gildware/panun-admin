@extends('adminmodule::layouts.new-master')

@section('title', 'Lead progress')

@push('css_or_js')
<style>
    .lp-board { --lp-line: #e5e7eb; --lp-ink: #18181a; --lp-muted: #6b7280; --lp-brand: #25274d; }
    .lp-board .page-title { font-size: 1.05rem; margin: 0; line-height: 1.2; text-transform: none; }
    .lp-board__head { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem .75rem; margin-bottom: .5rem; }
    .lp-board__head .lp-progress-nav { margin: 0 0 0 auto; gap: .3rem; max-width: 100%; }
    .lp-board__head .lp-progress-nav .btn { height: 1.85rem; padding: 0 .65rem; font-size: .75rem; line-height: 1; display: inline-flex; align-items: center; }
    .lp-board__steps { display: flex; flex-wrap: nowrap; gap: .3rem; overflow-x: auto; margin-bottom: .45rem; padding-bottom: .1rem; scrollbar-width: thin; }
    .lp-board__step { flex: 0 0 auto; display: inline-flex; align-items: center; gap: .35rem; height: 1.85rem; padding: 0 .55rem; border: 1px solid var(--lp-line); border-radius: 999px; background: #fff; color: var(--lp-ink); text-decoration: none; font-size: .75rem; font-weight: 650; line-height: 1; white-space: nowrap; }
    .lp-board__step:hover { border-color: #c5c9d4; color: var(--lp-ink); }
    .lp-board__step.is-active { background: var(--lp-brand); border-color: var(--lp-brand); color: #fff; }
    .lp-board__step-count { min-width: 1.15rem; height: 1.15rem; padding: 0 .3rem; border-radius: 999px; background: #f3f4f6; color: #374151; font-size: .68rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; }
    .lp-board__step.is-active .lp-board__step-count { background: rgba(255,255,255,.18); color: #fff; }
    .lp-board__filters { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; margin-bottom: .5rem; padding: .4rem .5rem; border: 1px solid var(--lp-line); border-radius: .5rem; background: #fff; }
    .lp-board__filters .lp-board__owner { flex: 1 1 12rem; min-width: 10rem; max-width: 18rem; }
    .lp-board__filters .form-select,
    .lp-board__filters .select2-container--default .select2-selection--single { height: 1.85rem !important; min-height: 1.85rem !important; }
    .lp-board__filters .select2-container { width: 100% !important; }
    .lp-board__filters .select2-container--default .select2-selection--single { border: 1px solid #d1d5db; border-radius: .375rem; }
    .lp-board__filters .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 1.85rem !important; font-size: .75rem; padding-left: .55rem; }
    .lp-board__filters .select2-container--default .select2-selection--single .select2-selection__arrow { height: 1.85rem !important; }
    .lp-board__overdue { display: inline-flex; align-items: center; gap: .3rem; margin: 0; font-size: .75rem; font-weight: 600; color: var(--lp-ink); text-transform: none; white-space: nowrap; }
    .lp-board__overdue .form-check-input { margin: 0; width: .9rem; height: .9rem; }
    .lp-board__filters .btn { height: 1.85rem; padding: 0 .7rem; font-size: .75rem; line-height: 1; display: inline-flex; align-items: center; }
    .lp-board__table { border: 1px solid var(--lp-line); border-radius: .5rem; overflow: hidden; background: #fff; }
    .lp-board__table .table { min-width: 980px; font-size: .75rem; margin: 0; }
    .lp-board__table th, .lp-board__table td { white-space: nowrap; padding: .38rem .55rem; line-height: 1.25; vertical-align: middle; }
    .lp-board__table thead th { font-size: .68rem; font-weight: 700; letter-spacing: .02em; color: var(--lp-muted); background: #f8f9fa; border-bottom: 1px solid var(--lp-line); }
    .lp-board__table tbody td { height: 2.15rem; border-color: #f3f4f6; }
    .lp-board__lead { display: inline-block; max-width: 16rem; overflow: hidden; text-overflow: ellipsis; font-weight: 650; }
    .lp-board__clip { display: inline-block; max-width: 14rem; overflow: hidden; text-overflow: ellipsis; vertical-align: middle; }
    .lp-board__step-cell { font-weight: 650; }
    .lp-board__muted { color: var(--lp-muted); font-weight: 500; }
    .lp-board__risk { display: inline-flex; align-items: center; height: 1.15rem; padding: 0 .4rem; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: .65rem; font-weight: 700; line-height: 1; }
    .lp-board__pager { padding: .4rem .55rem; border-top: 1px solid var(--lp-line); }
    .lp-board__pager .pagination { margin: 0; }
    @media (max-width: 1199.98px) {
        .lp-board__head .lp-progress-nav { margin-left: 0; }
    }
    @media (max-width: 767.98px) {
        .lp-board__filters .lp-board__owner { max-width: none; }
    }
</style>
@endpush

@section('content')
@php
    $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
    $queryBase = array_filter(['owner' => $owner ?: null, 'overdue' => $overdue ? 1 : null]);
    $openTotal = collect($C::openSteps())->keys()->sum(fn ($key) => (int) ($counts[$key] ?? 0));
@endphp
<div class="main-content lp-board">
    <div class="container-fluid">
        <div class="lp-board__head">
            <h2 class="page-title">Lead progress</h2>
            @include('leadmanagement::admin.leads.progress._nav')
        </div>

        <div class="lp-board__steps">
            <a href="{{ route('admin.lead.progress.board', $queryBase) }}" class="lp-board__step {{ $step === '' ? 'is-active' : '' }}">
                All <span class="lp-board__step-count">{{ $openTotal }}</span>
            </a>
            @foreach($C::openSteps() as $key => $label)
                <a href="{{ route('admin.lead.progress.board', array_filter(['step' => $step === $key ? null : $key, 'owner' => $owner ?: null, 'overdue' => $overdue ? 1 : null])) }}" class="lp-board__step {{ $step === $key ? 'is-active' : '' }}">
                    {{ $label }} <span class="lp-board__step-count">{{ $counts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </div>

        <form method="GET" class="lp-board__filters">
            @if($step !== '')
                <input type="hidden" name="step" value="{{ $step }}">
            @endif
            <div class="lp-board__owner">
                <select name="owner" class="form-select js-select" aria-label="Owner">
                    <option value="">All owners</option>
                    @foreach($owners as $id => $name)
                        <option value="{{ $id }}" @selected((string) $id === $owner)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <label class="lp-board__overdue">
                <input type="checkbox" class="form-check-input" name="overdue" value="1" @checked($overdue)>
                Overdue ({{ $overdueCount }})
            </label>
            <button class="btn btn--primary">Filter</button>
            <a href="{{ route('admin.lead.progress.board') }}" class="btn btn--secondary">Reset</a>
        </form>

        <div class="lp-board__table">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Lead</th>
                            <th>Step</th>
                            <th>Next step</th>
                            <th>Due</th>
                            <th>Owner</th>
                            <th>Waiting</th>
                            <th>Attention</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($rows as $p)
                        @php
                            $l = $p->lead;
                            $late = $l->next_followup_at?->isPast();
                            $risks = $service->risks($l, $p);
                            $next = $service->nextStepText($l, $p);
                            $duration = $C::duration($p->step_started_at ? max(0, now()->getTimestamp() - $p->step_started_at->getTimestamp()) : null);
                            $leadLabel = '#'.$l->id.' '.($l->name ?: $l->phone_number);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('admin.lead.show', $l->id) }}" class="lp-board__lead" title="{{ $p->ai_summary ? $leadLabel.' — '.$p->ai_summary : $leadLabel }}">{{ $leadLabel }}</a>
                            </td>
                            <td class="lp-board__step-cell">{{ $C::stepLabel($p->step) }} <span class="lp-board__muted">· {{ $duration }}</span></td>
                            <td><span class="lp-board__clip" title="{{ $next }}">{{ $next }}</span></td>
                            <td class="{{ $late ? 'text-danger fw-semibold' : '' }}">{{ $l->next_followup_at?->format('d M, h:i A') ?? '—' }}</td>
                            <td>{{ $names[(string) $l->handled_by] ?? 'Unassigned' }}</td>
                            <td>{{ $C::label($C::WAITING_ON, $p->waiting_on) }}</td>
                            <td>
                                @if($risks)
                                    <span class="lp-board__risk" title="{{ implode(' · ', $risks) }}">{{ $risks[0] }}{{ count($risks) > 1 ? ' +'.(count($risks) - 1) : '' }}</span>
                                @else
                                    <span class="lp-board__muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-3">No open customer leads match.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="lp-board__pager">{{ $rows->links() }}</div>
        </div>
    </div>
</div>
@endsection
