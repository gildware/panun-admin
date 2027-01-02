@php
    $digest = $digest ?? null;
    $kind = $kind ?? ($digest->kind ?? 'employee');
    $payload = $payload ?? ($digest->payload ?? []);
    $summary = $summary ?? ($digest->summary ?? '');
    $compact = ! empty($compact);
    $showFix = ! empty($showFix);
    $isDailyWork = in_array($kind, ['daily_work', 'eod_self'], true);
@endphp
@if($isDailyWork)
    @include('adminmodule::admin.ai-manager._daily-work-report', [
        'payload' => $payload,
        'kind' => $kind,
        'summary' => $summary,
        'compact' => $compact,
    ])
@else
    @include('adminmodule::admin.ai-manager._digest-points', [
        'payload' => $payload,
        'kind' => $kind,
        'compact' => $compact,
        'showFix' => $showFix,
    ])
@endif
