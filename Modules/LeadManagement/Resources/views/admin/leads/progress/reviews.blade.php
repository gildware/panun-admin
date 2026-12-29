@extends('adminmodule::layouts.new-master')

@section('title', 'Lead review')

@section('content')
@php $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class; @endphp
<div class="main-content">
    <div class="container-fluid">
        <div class="page-title-wrap mb-3"><h2 class="page-title mb-0">Manager review</h2></div>
        @include('leadmanagement::admin.leads.progress._nav')

        <div class="card mb-3">
            <div class="card-body">
                <h5 class="mb-3">Booking confirmation amount waiver requests ({{ $waivers->count() }})</h5>
                @forelse($waivers as $w)
                    <div class="d-flex flex-wrap align-items-center gap-2 border-top py-2">
                        <div class="me-auto">
                            <a href="{{ route('admin.lead.show', $w->lead_id) }}" class="fw-semibold">#{{ $w->lead_id }} {{ $w->lead->name ?: $w->lead->phone_number }}</a>
                            <div class="small text-muted">{{ $names[(string) $w->waiver_requested_by] ?? 'Staff' }} · {{ $w->waiver_requested_at?->diffForHumans() }}</div>
                            <div>{{ $w->advance_note }}</div>
                        </div>
                        <form method="POST" action="{{ route('admin.lead.progress.waiver', $w->lead_id) }}" class="d-flex gap-2">
                            @csrf
                            <button name="decision" value="approve" class="btn btn-success btn-sm">Approve</button>
                            <button name="decision" value="reject" class="btn btn-outline-danger btn-sm">Reject</button>
                        </form>
                    </div>
                @empty
                    <div class="text-muted small">No pending waiver requests.</div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                    <h5 class="mb-0">Closed lead reviews</h5>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach(['flagged' => 'Needs review', 'clear' => 'Clear', 'reviewed' => 'Reviewed', 'all' => 'All'] as $k => $v)
                            <a href="{{ route('admin.lead.progress.reviews', ['status' => $k]) }}" class="btn btn-sm {{ $status === $k ? 'btn-dark' : 'btn-light' }}">{{ $v }} ({{ $k === 'all' ? $counts->sum() : ($counts[$k] ?? 0) }})</a>
                        @endforeach
                    </div>
                </div>
                @forelse($reviews as $review)
                    @php $rp = $progress->get($review->lead_id); @endphp
                    <div class="border rounded p-3 mb-2 {{ $review->mismatch ? 'border-danger' : '' }}">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                            <a href="{{ route('admin.lead.show', $review->lead_id) }}" class="fw-semibold">#{{ $review->lead_id }} {{ $review->lead->name ?: $review->lead->phone_number }}</a>
                            <span class="small text-muted">
                                {{ $C::label($C::OUTCOMES, $review->outcome) }}
                                @if($rp) at {{ $C::stepLabel($rp->closed_from_step) }} · {{ $rp->closed_at?->format('d M, h:i A') }}@endif
                                · {{ $names[(string) $review->lead->handled_by] ?? 'Unassigned' }}
                            </span>
                        </div>
                        @include('leadmanagement::admin.leads.progress._review', ['review' => $review])
                        @if($review->status === 'reviewed')
                            <div class="small text-muted mt-2">Reviewed by {{ $names[(string) $review->reviewed_by] ?? 'manager' }} on {{ $review->reviewed_at?->format('d M, h:i A') }}@if($review->review_note): {{ $review->review_note }}@endif</div>
                        @else
                            <form method="POST" action="{{ route('admin.lead.progress.reviews.resolve', $review->id) }}" class="d-flex gap-2 mt-2">
                                @csrf
                                <input name="review_note" class="form-control form-control-sm" maxlength="500" placeholder="Manager note (optional)">
                                <button class="btn btn--primary btn-sm text-nowrap">Mark reviewed</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="text-muted small">No reviews here yet. Closed leads are reviewed automatically shortly after closing.</div>
                @endforelse
                <div class="mt-3">{{ $reviews->links() }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
