@extends('adminmodule::layouts.new-master')

@section('title', $digest->title)

@section('content')
@php
    $payload = $digest->payload ?? [];
@endphp
<div class="content container-fluid ai-issues-page ai-digest-page">
    <div class="ai-issues-head">
        <div>
            <h2>{{ $digest->title }}</h2>
            <p class="ai-issues-lead">{{ $digest->digest_date?->format('d M Y') }} · {{ str_replace('_', ' ', $digest->kind) }}</p>
        </div>
        <div class="ai-issues-actions">
            <a href="{{ route('admin.ai-manager.digests') }}" class="btn btn-outline-secondary">All digests</a>
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="btn btn-primary">My Issues</a>
        </div>
    </div>

    <div class="card ai-issue-card ai-digest-card">
        <div class="card-body">
            @include('adminmodule::admin.ai-manager._digest-points', [
                'payload' => $payload,
                'kind' => $digest->kind,
                'compact' => false,
                'showFix' => true,
            ])
        </div>
    </div>
</div>
@endsection
