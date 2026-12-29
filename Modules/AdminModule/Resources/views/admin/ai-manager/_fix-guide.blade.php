@php
    $aiGuide = $aiGuide ?? app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class)->guideForRequest();
@endphp
@if($aiGuide)
    @php
        $guideFinding = $aiGuide['finding'];
        $guideDetail = $aiGuide['detail'] ?? [];
        $guideSteps = $guideDetail['steps'] ?? $guideFinding->fix_steps ?? [];
        $guideOpen = $guideFinding->isCurrentlyOpen();
    @endphp
    <div class="ai-fix-guide" id="ai-manager-fix-guide">
        <div class="ai-fix-guide__head">
            <div>
                <span class="ai-fix-guide__kicker">How to fix this issue</span>
                <strong>{{ $guideFinding->title }}</strong>
            </div>
            <div class="ai-fix-guide__actions">
                <button type="button" class="ai-fix-guide__toggle" data-ai-guide-toggle>Hide</button>
                <a class="ai-fix-guide__back" href="{{ route('admin.ai-manager.my-issues') }}">Back to My Issues</a>
            </div>
        </div>
        <div class="ai-fix-guide__who">
            @if(!empty($guideDetail['who']))
                <b>{{ $guideDetail['who'] }}</b>
            @endif
            @if(!empty($guideDetail['phone']))
                <a href="tel:{{ preg_replace('/\s+/', '', $guideDetail['phone']) }}">{{ $guideDetail['phone'] }}</a>
            @endif
            @if(!empty($guideDetail['record']))
                <span>{{ $guideDetail['record'] }}</span>
            @endif
        </div>
        <p class="ai-fix-guide__what">{{ $guideDetail['summary'] ?? $guideDetail['what'] ?? $guideFinding->problem }}</p>
        @if(! $guideOpen)
            <p class="ai-fix-guide__status">This issue is already closed.</p>
        @elseif(!empty($guideSteps))
            <ol class="ai-fix-guide__steps">
                @foreach($guideSteps as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        @endif
    </div>
@endif
