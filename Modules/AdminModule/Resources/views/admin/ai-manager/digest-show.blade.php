@extends('adminmodule::layouts.new-master')

@section('title', $digest->title)

@section('content')
@php
    $payload = $digest->payload ?? [];
    $kindLabels = [
        'employee' => 'Employee',
        'team_lead' => 'Team lead',
        'super_admin' => 'Super-admin',
    ];
    $kindLabel = $kindLabels[$digest->kind] ?? ucfirst(str_replace('_', ' ', (string) $digest->kind));
@endphp
<div class="content container-fluid ai-issues-page ai-issues-board ai-digest-page">
    <div class="ai-issues-head">
        <div class="ai-issues-head__copy">
            <div class="ai-issues-kicker">
                <span class="material-icons" aria-hidden="true">auto_awesome</span>
                AI Manager
            </div>
            <h2>{{ $digest->title }}</h2>
            <p class="ai-issues-lead">{{ $digest->digest_date?->format('d M Y') }} · {{ $kindLabel }}. This digest lists the open issues from that morning. Use Open to go to the record.</p>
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

    <article class="ai-issue-card ai-digest-card">
        @include('adminmodule::admin.ai-manager._digest-points', [
            'payload' => $payload,
            'kind' => $digest->kind,
            'compact' => false,
            'showFix' => true,
        ])
    </article>
</div>
@endsection
