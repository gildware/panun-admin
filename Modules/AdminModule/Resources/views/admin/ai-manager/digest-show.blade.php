@extends('adminmodule::layouts.new-master')

@section('title', $digest->title)

@section('content')
@php
    $payload = $digest->payload ?? [];
    $kindLabels = [
        'employee' => 'Employee',
        'team_lead' => 'Team lead',
        'super_admin' => 'Super-admin',
        'daily_work' => 'End of day',
        'eod_self' => 'Your day',
    ];
    $kindLabel = $kindLabels[$digest->kind] ?? ucfirst(str_replace('_', ' ', (string) $digest->kind));
    $isDailyWork = in_array($digest->kind, ['daily_work', 'eod_self'], true);
@endphp
<div class="content container-fluid ai-issues-page ai-issues-board ai-digest-page">
    <div class="ai-issues-head">
        <div class="ai-issues-head__copy">
            <div class="ai-issues-kicker">
                <span class="material-icons" aria-hidden="true">auto_awesome</span>
                AI Manager
            </div>
            <h2>{{ $digest->title }}</h2>
            <p class="ai-issues-lead">
                {{ $digest->digest_date?->format('d M Y') }} · {{ $kindLabel }}.
                @if($isDailyWork)
                    Leads, bookings, calls, WhatsApp, time, breaks, and data quality for each employee.
                @else
                    This digest lists the open issues from that morning. Use Open to go to the record.
                @endif
            </p>
        </div>
        <div class="ai-issues-toolbar">
            <a href="{{ route('admin.ai-manager.digests') }}" class="ai-btn ai-btn--ghost">
                <span class="material-icons" aria-hidden="true">folder_open</span>
                All digests
            </a>
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="ai-btn ai-btn--primary">
                <span class="material-icons" aria-hidden="true">report</span>
                My Issues
            </a>
        </div>
    </div>

    <article class="ai-issue-card ai-digest-card {{ $isDailyWork ? 'ai-digest-card--eod' : '' }}">
        @include('adminmodule::admin.ai-manager._digest-body', [
            'digest' => $digest,
            'payload' => $payload,
            'kind' => $digest->kind,
            'summary' => $digest->summary,
            'compact' => false,
            'showFix' => true,
        ])
    </article>
</div>
@endsection
