@extends('adminmodule::layouts.new-master')

@section('title', 'Daily AI Report')

@section('content')
@php
    $digest = $digest ?? null;
    $reports = $reports ?? collect();
    $isTeam = true;
@endphp
<div class="content container-fluid ai-issues-page ai-issues-board ai-digest-page">
    <div class="ai-issues-head">
        <div class="ai-issues-head__copy">
            <div class="ai-issues-kicker">
                <span class="material-icons" aria-hidden="true">auto_awesome</span>
                AI Manager
            </div>
            <h2>Daily AI Report</h2>
            <p class="ai-issues-lead">
                Each employee's leads, bookings, calls, WhatsApp, time, breaks, and data quality.
            </p>
        </div>
        <div class="ai-issues-toolbar">
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="ai-btn ai-btn--ghost">
                <span class="material-icons" aria-hidden="true">report</span>
                My Issues
            </a>
        </div>
    </div>

    @if($digest)
        <article class="ai-issue-card ai-digest-card ai-digest-card--eod">
            <div class="ai-issue-top">
                <div class="ai-issue-title">
                    <strong>{{ $digest->digest_date?->format('d M Y') }}</strong>
                </div>
                <span class="ai-issue-age">Team report</span>
            </div>
            @include('adminmodule::admin.ai-manager._digest-body', [
                'digest' => $digest,
                'payload' => $digest->payload ?? [],
                'kind' => 'daily_work',
                'summary' => $digest->summary,
                'compact' => false,
                'showFix' => true,
            ])
        </article>

        @if($reports->count() > 1 || $reports->hasPages())
            <div class="ai-daily-report-history">
                <p class="ai-digest-heading">Previous reports</p>
                <div class="ai-daily-report-history__list">
                    @foreach($reports as $report)
                        <a href="{{ route('admin.ai-manager.daily-report.show', $report->id) }}"
                           class="ai-daily-report-history__item {{ (string) $report->id === (string) $digest->id ? 'is-active' : '' }}">
                            {{ $report->digest_date?->format('d M Y') }}
                        </a>
                    @endforeach
                </div>
                @if($reports->hasPages())
                    <div class="ai-issues-pager">{{ $reports->links() }}</div>
                @endif
            </div>
        @endif
    @else
        <div class="ai-issues-empty">
            <span class="material-icons" aria-hidden="true">assignment_turned_in</span>
            <p class="ai-issues-empty__title">No daily report yet.</p>
            <p class="ai-issues-empty__text">The Daily AI Report is written at 10:30 PM IST.</p>
        </div>
    @endif
</div>
@endsection
