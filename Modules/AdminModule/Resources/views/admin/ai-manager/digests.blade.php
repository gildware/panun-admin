@extends('adminmodule::layouts.new-master')

@section('title', 'AI Manager digests')

@section('content')
@php
    $kindLabels = [
        'employee' => 'Employee',
        'team_lead' => 'Team lead',
        'super_admin' => 'Super-admin',
        'daily_work' => 'End of day',
        'eod_self' => 'Your day',
    ];
@endphp
<div class="content container-fluid ai-issues-page ai-issues-board ai-digest-page">
    <div class="ai-issues-head">
        <div class="ai-issues-head__copy">
            <div class="ai-issues-kicker">
                <span class="material-icons" aria-hidden="true">auto_awesome</span>
                AI Manager
            </div>
            <h2>Digests</h2>
            <p class="ai-issues-lead">Morning digests list open issues. The 10:30 PM report shows each employee's work for the day.</p>
        </div>
        <div class="ai-issues-toolbar">
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="ai-btn ai-btn--ghost">
                <span class="material-icons" aria-hidden="true">report</span>
                My Issues
            </a>
        </div>
    </div>

    @forelse($digests as $digest)
        @php
            $owner = $digest->user ? trim(($digest->user->first_name ?? '').' '.($digest->user->last_name ?? '')) : '';
            $kindLabel = $kindLabels[$digest->kind] ?? ucfirst(str_replace('_', ' ', (string) $digest->kind));
            $isDailyWork = in_array($digest->kind, ['daily_work', 'eod_self'], true);
        @endphp
        <article class="ai-issue-card ai-digest-card">
            <div class="ai-issue-top">
                <div class="ai-issue-title">
                    <strong>{{ $digest->title }}</strong>
                </div>
                <span class="ai-issue-age">{{ $digest->digest_date?->format('d M Y') }}</span>
            </div>
            <div class="ai-issue-meta">
                <span class="ai-issue-chip">{{ $kindLabel }}</span>
                @if($isSuper && $owner !== '')
                    <span class="ai-issue-chip">{{ $owner }}</span>
                @endif
                @if($isDailyWork)
                    <span class="ai-issue-chip">{{ (int) (($digest->payload['team']['worked'] ?? 0) ?: (! empty($digest->payload['employee']['worked']) ? 1 : 0)) }} worked</span>
                @else
                    <span class="ai-issue-chip">{{ (int) ($digest->payload['open'] ?? 0) }} open</span>
                @endif
            </div>
            @include('adminmodule::admin.ai-manager._digest-body', [
                'digest' => $digest,
                'payload' => $digest->payload ?? [],
                'kind' => $digest->kind,
                'summary' => $digest->summary,
                'compact' => true,
                'showFix' => false,
            ])
            <div class="ai-digest-card__actions">
                <a href="{{ route('admin.ai-manager.digests.show', $digest->id) }}" class="ai-btn ai-btn--primary ai-digest-open">
                    <span class="material-icons" aria-hidden="true">open_in_new</span>
                    Open digest
                </a>
            </div>
        </article>
    @empty
        <div class="ai-issues-empty">
            <span class="material-icons" aria-hidden="true">inbox</span>
            <p class="ai-issues-empty__title">No digests yet.</p>
            <p class="ai-issues-empty__text">The morning digest is written at 9:30 AM IST. The end of day work report is written at 10:30 PM IST.</p>
        </div>
    @endforelse

    @if($digests->hasPages())
        <div class="ai-issues-pager">{{ $digests->links() }}</div>
    @endif
</div>
@endsection
