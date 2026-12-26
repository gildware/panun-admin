@php
    $aiBanner = $aiBanner ?? app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class)->bannerForRequest();
    $aiBannerFindings = $aiBanner['findings'] ?? collect();
    $aiBannerCount = $aiBannerFindings->count();
    $aiRecordLabel = match ($aiBanner['entity_type'] ?? '') {
        'lead' => 'lead',
        'booking' => 'booking',
        'customer' => 'customer',
        'provider' => 'provider',
        default => 'record',
    };
@endphp
@if($aiBanner && $aiBannerCount > 0)
    <div class="ai-record-banner" id="ai-manager-record-banner">
        <div class="ai-record-banner__head">
            <strong>AI Manager found {{ $aiBannerCount }} {{ $aiBannerCount === 1 ? 'issue' : 'issues' }} on this {{ $aiRecordLabel }}</strong>
            <span>Fix them on this page. They close automatically once the data is corrected.</span>
        </div>
        <ul class="ai-record-banner__list">
            @foreach($aiBannerFindings as $finding)
                @php
                    $findingService = app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class);
                    $fixUrl = $findingService->fixUrl($finding);
                    $focus = $findingService->focusKey($finding);
                    $canAct = auth()->user() && $findingService->canAct(auth()->user(), $finding);
                @endphp
                <li>
                    <span class="ai-record-banner__sev ai-record-banner__sev--{{ $finding->severity }}">{{ ucfirst($finding->severity) }}</span>
                    <div class="ai-record-banner__text">
                        <b>{{ $finding->title }}</b>
                        <small>{{ $finding->problem }}</small>
                    </div>
                    <div class="ai-record-banner__actions">
                        <a href="{{ $fixUrl }}" class="btn btn-sm btn-primary ai-fix-link" data-ai-fix="{{ $focus }}">Fix</a>
                        @if($canAct)
                            <form method="POST" action="{{ route('admin.ai-manager.findings.snooze', $finding) }}" class="ai-inline-form">
                                @csrf
                                <input type="hidden" name="preset" value="hour">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Snooze 1h</button>
                            </form>
                            <form method="POST" action="{{ route('admin.ai-manager.findings.dismiss', $finding) }}" class="ai-inline-form ai-dismiss-form">
                                @csrf
                                <input type="hidden" name="reason" value="">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Dismiss</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
@endif
