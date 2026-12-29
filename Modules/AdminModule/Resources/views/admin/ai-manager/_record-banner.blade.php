@php
    $aiBanner = $aiBanner ?? app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class)->bannerForRequest();
    $aiBannerFindings = $aiBanner['findings'] ?? collect();
    $aiBannerCount = $aiBannerFindings->count();
    $aiBannerDetails = $aiBannerCount > 0
        ? app(\Modules\AdminModule\Services\AiManager\AiManagerIssuePresenter::class)->forFindings($aiBannerFindings)
        : [];
    $aiRecordLabel = match ($aiBanner['entity_type'] ?? '') {
        'lead' => 'lead',
        'booking' => 'booking',
        'customer' => 'customer',
        'provider' => 'provider',
        default => 'record',
    };
@endphp
@if($aiBanner && $aiBannerCount > 0 && ! request()->filled('ai_issue'))
    <div class="ai-record-banner" id="ai-manager-record-banner">
        <div class="ai-record-banner__head">
            <div class="ai-record-banner__brand">
                <span class="ai-record-banner__icon" aria-hidden="true">
                    <span class="material-icons">auto_awesome</span>
                </span>
                <strong class="ai-record-banner__title">AI Manager</strong>
                <span class="ai-record-banner__count">{{ $aiBannerCount }} {{ $aiBannerCount === 1 ? 'issue' : 'issues' }}</span>
            </div>
            <span class="ai-record-banner__hint">Auto-closes once fixed on this {{ $aiRecordLabel }}</span>
        </div>
        <ul class="ai-record-banner__list">
            @foreach($aiBannerFindings as $finding)
                @php
                    $findingService = app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class);
                    $detail = $aiBannerDetails[$finding->id] ?? [];
                    $fixUrl = $detail['open_url'] ?? $findingService->fixUrl($finding);
                    $focus = $findingService->focusKey($finding);
                    $canAct = auth()->user() && $findingService->canAct(auth()->user(), $finding);
                @endphp
                <li class="ai-record-banner__item ai-record-banner__item--{{ $finding->severity }}">
                    <div class="ai-record-banner__main">
                        <span class="ai-record-banner__sev ai-record-banner__sev--{{ $finding->severity }}">{{ ucfirst($finding->severity) }}</span>
                        <div class="ai-record-banner__text">
                            <b>{{ $finding->title }}</b>
                            <small>{{ $detail['summary'] ?? $detail['what'] ?? $finding->problem }}</small>
                            @if(!empty($detail['steps']))
                                <ol class="ai-record-banner__steps">
                                    @foreach($detail['steps'] as $step)
                                        <li>{{ $step }}</li>
                                    @endforeach
                                </ol>
                            @endif
                        </div>
                    </div>
                    <div class="ai-record-banner__actions">
                        <a href="{{ $fixUrl }}" class="ai-banner-btn ai-banner-btn--fix ai-fix-link" data-ai-fix="{{ $focus }}">
                            <span class="material-icons">build</span>
                            <span>{{ $detail['open_label'] ?? 'Fix' }}</span>
                        </a>
                        @if($canAct)
                            <form method="POST" action="{{ route('admin.ai-manager.findings.snooze', $finding) }}" class="ai-inline-form">
                                @csrf
                                <input type="hidden" name="preset" value="hour">
                                <button type="submit" class="ai-banner-btn ai-banner-btn--ghost">Snooze 1h</button>
                            </form>
                            <form method="POST" action="{{ route('admin.ai-manager.findings.dismiss', $finding) }}" class="ai-inline-form ai-dismiss-form">
                                @csrf
                                <input type="hidden" name="reason" value="">
                                <button type="submit" class="ai-banner-btn ai-banner-btn--dismiss">Dismiss</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
@endif
