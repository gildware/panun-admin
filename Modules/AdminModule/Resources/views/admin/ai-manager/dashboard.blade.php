@extends('adminmodule::layouts.new-master')

@section('title', 'AI Manager dashboard')

@push('css_or_js')
<style>
    .aim-dash { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 10px; margin-bottom: 16px; }
    .aim-stat { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px; }
    .aim-stat b { display: block; font-size: 22px; }
    .aim-stat span { color: #64748b; font-size: 12px; }
    .aim-panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 14px; margin-bottom: 12px; }
    .aim-panel h2 { font-size: 15px; margin: 0 0 8px; }
    .aim-bars { display: flex; align-items: flex-end; gap: 4px; height: 90px; }
    .aim-bar { flex: 1; background: #c7d2fe; border-radius: 3px 3px 0 0; min-height: 2px; }
    .aim-table { width: 100%; font-size: 13px; }
    .aim-table td, .aim-table th { padding: 4px 6px; border-bottom: 1px solid #f1f5f9; text-align: left; }
</style>
@endpush

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="mb-0">AI Manager dashboard</h2>
            <p class="text-muted mb-0" style="font-size:12px;">Open findings, resolution time, and dismiss reasons for tuning.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.ai-manager.my-issues') }}" class="btn btn-outline-secondary">My Issues</a>
            @if(auth()->user()?->user_type === 'super-admin')
                <a href="{{ route('admin.ai-manager.settings') }}" class="btn btn-primary">Settings</a>
            @endif
        </div>
    </div>

    <div class="aim-dash">
        <div class="aim-stat"><b>{{ $dash['open'] }}</b><span>Open findings</span></div>
        <div class="aim-stat"><b>{{ $dash['mean_hours'] }}h</b><span>Mean time to resolve</span></div>
        <div class="aim-stat"><b>{{ $dash['auto_resolved'] }}</b><span>Auto-resolved</span></div>
        <div class="aim-stat"><b>{{ $dash['dismissed'] }}</b><span>Dismissed</span></div>
        <div class="aim-stat"><b>{{ $dash['tokens_today'] }}</b><span>Tokens today / {{ $dash['token_budget'] }}</span></div>
    </div>

    <div class="aim-panel">
        <h2>Last 14 days</h2>
        @php $max = max(1, collect($dash['trend'])->max(fn ($row) => max($row['opened'], $row['closed']))); @endphp
        <div class="aim-bars">
            @foreach($dash['trend'] as $row)
                <div class="aim-bar" title="{{ $row['day'] }} opened {{ $row['opened'] }}, closed {{ $row['closed'] }}" style="height: {{ (int) round(($row['opened'] / $max) * 100) }}%"></div>
            @endforeach
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="aim-panel">
                <h2>Open by rule</h2>
                <table class="aim-table">
                    @foreach($dash['by_rule'] as $row)
                        <tr><td>{{ $row->rule_key }}</td><td>{{ $row->total }}</td></tr>
                    @endforeach
                </table>
            </div>
            <div class="aim-panel">
                <h2>Open by employee</h2>
                <table class="aim-table">
                    @foreach($dash['by_employee'] as $row)
                        <tr><td>{{ $row['name'] }}</td><td>{{ $row['total'] }}</td></tr>
                    @endforeach
                </table>
            </div>
        </div>
        <div class="col-md-6">
            <div class="aim-panel">
                <h2>Open by severity</h2>
                <table class="aim-table">
                    @foreach($dash['by_severity'] as $severity => $total)
                        <tr><td>{{ $severity }}</td><td>{{ $total }}</td></tr>
                    @endforeach
                </table>
            </div>
            <div class="aim-panel">
                <h2>Top recurring gaps, 30 days</h2>
                <table class="aim-table">
                    @foreach($dash['gaps'] as $row)
                        <tr><td>{{ $row->rule_key }}</td><td>{{ $row->total }}</td></tr>
                    @endforeach
                </table>
            </div>
            <div class="aim-panel">
                <h2>Recent audit runs</h2>
                <table class="aim-table">
                    @forelse($dash['runs'] as $run)
                        <tr>
                            <td>{{ $run->rule_key }}</td>
                            <td>{{ $run->found }} found</td>
                            <td>{{ $run->duration_ms }} ms</td>
                            <td>{{ $run->error ?: 'ok' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No runs yet.</td></tr>
                    @endforelse
                </table>
            </div>
            <div class="aim-panel">
                <h2>Dismiss-reason tuning</h2>
                <table class="aim-table">
                    @forelse($dash['tuning'] as $row)
                        <tr><td>{{ $row->rule_key }}</td><td>{{ $row->dismiss_reason }}</td><td>{{ $row->total }}</td></tr>
                    @empty
                        <tr><td colspan="3">No dismiss reasons yet.</td></tr>
                    @endforelse
                </table>
                <p class="text-muted mb-0" style="font-size:12px;">If the same reason keeps coming back, raise the time limit or turn the rule off in settings.</p>
            </div>
        </div>
    </div>
</div>
@endsection
