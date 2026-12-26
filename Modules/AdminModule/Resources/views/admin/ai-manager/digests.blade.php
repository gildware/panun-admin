@extends('adminmodule::layouts.new-master')

@section('title', 'AI Manager digests')

@section('content')
<div class="content container-fluid ai-issues-page ai-digest-page">
    <div class="ai-issues-head">
        <div>
            <h2>Digests</h2>
            <p class="ai-issues-lead">Morning summaries of open AI Manager issues.</p>
        </div>
        <a href="{{ route('admin.ai-manager.my-issues') }}" class="btn btn-outline-secondary">My Issues</a>
    </div>

    @forelse($digests as $digest)
        @php
            $owner = $digest->user ? trim(($digest->user->first_name ?? '').' '.($digest->user->last_name ?? '')) : '';
        @endphp
        <div class="card ai-issue-card ai-digest-card">
            <div class="card-body">
                <div class="ai-issue-top">
                    <strong>{{ $digest->title }}</strong>
                    <span class="ai-issue-chip">{{ $digest->digest_date?->format('d M Y') }}</span>
                </div>
                <div class="ai-issue-meta">
                    <span class="ai-issue-chip">{{ str_replace('_', ' ', $digest->kind) }}</span>
                    @if($isSuper && $owner !== '')
                        <span class="ai-issue-chip">{{ $owner }}</span>
                    @endif
                    <span class="ai-issue-chip">{{ (int) ($digest->payload['open'] ?? 0) }} open</span>
                </div>
                @include('adminmodule::admin.ai-manager._digest-points', [
                    'payload' => $digest->payload ?? [],
                    'kind' => $digest->kind,
                    'compact' => true,
                    'showFix' => false,
                ])
                <a href="{{ route('admin.ai-manager.digests.show', $digest->id) }}" class="btn btn-sm btn-primary ai-digest-open">Open digest</a>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="card-body">No digests yet. The morning digest is written at 9:30 AM IST.</div>
        </div>
    @endforelse

    <div class="mt-3">{{ $digests->links() }}</div>
</div>
@endsection
