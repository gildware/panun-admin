@php
    $aiReview = $recordAiReview ?? null;
    $progressSummary = is_array($leadProgress ?? null) ? (($leadProgress['progress']->ai_summary ?? null) ?: null) : null;
    $aiSummary = trim((string) ($aiReview->summary ?? $progressSummary ?? ''));
    $aiWhen = $aiReview?->reviewed_at ?? (is_array($leadProgress ?? null) ? ($leadProgress['progress']->ai_updated_at ?? null) : null);
    $aiPending = array_values(array_filter((array) (($aiReview->details ?? [])['pending'] ?? [])));
    $aiRisks = array_values(array_filter((array) (($aiReview->details ?? [])['risks'] ?? [])));
    $aiCanRun = ! empty($aiReviewCanRun);
    $aiRunUrl = $aiReviewRunUrl ?? '';
    $aiClosedReview = is_array($leadProgress ?? null) ? ($leadProgress['review'] ?? null) : null;
    $aiCardClass = $aiReviewCardClass ?? 'lead-ai-card';
@endphp
<section class="panel {{ $aiCardClass }}" id="record-ai-review">
    <div class="panel__head">
        <h2 class="panel__title"><span class="material-icons">rate_review</span> AI review</h2>
        @if($aiWhen)
            <span class="lead-ai-card__when">{{ $aiWhen->diffForHumans() }}</span>
        @endif
        @if($aiCanRun && $aiRunUrl !== '')
            <button type="button" class="ld-btn ld-btn-outline" data-record-ai-review="{{ $aiRunUrl }}">{{ $aiSummary !== '' || $aiClosedReview ? 'Run again' : 'Run now' }}</button>
        @endif
    </div>
    <div class="panel__body">
        <div class="record-ai-review__notice d-none" data-record-ai-review-notice role="status"></div>
        @if($aiSummary !== '')
            <div class="lead-ai-card__text">{{ $aiSummary }}</div>
        @else
            <div class="lp-sub">Run AI review to read every recording, call, chat, and note on this {{ $aiReviewKind ?? 'record' }} and write a summary here.</div>
        @endif
        @if($aiPending)
            <div class="mt-2">
                <div class="lp-sub">Still pending</div>
                <ul class="mb-0 ps-3">
                    @foreach($aiPending as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if($aiRisks)
            <div class="d-flex flex-wrap gap-1 mt-2">
                @foreach($aiRisks as $risk)
                    <span class="chip chip--warning">{{ $risk }}</span>
                @endforeach
            </div>
        @endif
        @if($aiClosedReview)
            <div class="mt-2">
                @include('leadmanagement::admin.leads.progress._review', ['review' => $aiClosedReview])
            </div>
        @endif
    </div>
</section>
@once
    @push('script')
    <script>
    (function () {
        if (window.__recordAiReviewBound) return;
        window.__recordAiReviewBound = true;
        var token = @json(csrf_token());
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-record-ai-review]');
            if (!btn || btn.disabled) return;
            var url = btn.getAttribute('data-record-ai-review');
            var card = btn.closest('#record-ai-review');
            var notice = card ? card.querySelector('[data-record-ai-review-notice]') : null;
            var original = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Reading recordings…';
            if (notice) {
                notice.classList.add('d-none');
                notice.textContent = '';
            }
            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
            }).then(function (res) {
                if (!res.ok || !res.j.success) {
                    btn.disabled = false;
                    btn.textContent = original;
                    var msg = (res.j && res.j.message) ? res.j.message : 'AI could not review this record right now.';
                    if (notice) {
                        notice.textContent = msg;
                        notice.classList.remove('d-none');
                    }
                    if (window.toastr) window.toastr.error(msg);
                    return;
                }
                window.location.reload();
            }).catch(function () {
                btn.disabled = false;
                btn.textContent = original;
                var msg = 'Network error. Try again.';
                if (notice) {
                    notice.textContent = msg;
                    notice.classList.remove('d-none');
                }
                if (window.toastr) window.toastr.error(msg);
            });
        });
    })();
    </script>
    @endpush
@endonce
