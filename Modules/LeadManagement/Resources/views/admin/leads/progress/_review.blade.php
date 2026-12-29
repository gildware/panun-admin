<div class="small">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <span>Recorded: <strong>{{ $review->recorded_reason }}</strong></span>
        <span>AI found: <strong class="{{ $review->mismatch ? 'text-danger' : 'text-success' }}">{{ \Modules\LeadManagement\Services\LeadAiInsightService::causeLabel($review->cause) }}</strong></span>
        <span class="badge bg-light text-dark border">{{ ucfirst($review->confidence) }} confidence</span>
    </div>
    <div>{{ $review->explanation }}</div>
    @if($review->could_have_saved)
        <div class="mt-1"><strong>Could have saved it:</strong> {{ $review->could_have_saved }}</div>
    @endif
    @if($review->flags)
        <div class="d-flex flex-wrap gap-1 mt-1">
            @foreach($review->flags as $flag)
                <span class="badge bg-warning text-dark text-wrap text-start">{{ $flag }}</span>
            @endforeach
        </div>
    @endif
    @if($review->evidence)
        <ul class="mb-0 mt-1 ps-3 text-muted">
            @foreach($review->evidence as $e)
                <li>{{ $e['title'] ?? '' }}: “{{ $e['quote'] ?? '' }}”
                    @if(!empty($e['url']))<a href="{{ $e['url'] }}" target="_blank" rel="noopener">Open</a>@endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
