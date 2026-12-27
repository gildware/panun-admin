@php
    $aiTarget = (string) ($target ?? '');
    $aiContext = (string) ($context ?? \Modules\AdminModule\Services\AdminAiTextImproviseService::CONTEXT_GENERAL);
    $aiLabel = (string) ($aiButtonLabel ?? translate('Improvise_with_AI'));
    $aiInside = array_key_exists('inside', get_defined_vars()) ? (bool) $inside : true;
    $aiBtnClass = trim((string) ($buttonClass ?? ''));
    $aiControlClass = trim(($aiInside ? 'ai-improvise-control--inside ' : '').(string) ($controlClass ?? ''));
    $aiUrl = Route::has('admin.ai.improvise-text') ? route('admin.ai.improvise-text') : '';
@endphp
@if($aiTarget !== '' && $aiUrl !== '')
    <span class="ai-improvise-control {{ $aiControlClass }}" data-ai-improvise-control>
        <button type="button"
                class="ai-improvise-undo-btn d-none"
                data-ai-improvise-undo
                data-ai-improvise-target="{{ $aiTarget }}"
                title="{{ translate('Restore_original_text') }}">
            <span class="material-icons" aria-hidden="true">undo</span>
            <span>{{ translate('Undo') }}</span>
        </button>
        <button type="button"
                class="ai-improvise-btn {{ $aiBtnClass }}"
                data-ai-improvise-btn
                data-ai-improvise-target="{{ $aiTarget }}"
                data-ai-improvise-context="{{ $aiContext }}"
                data-ai-improvise-url="{{ $aiUrl }}"
                data-label-default="{{ $aiLabel }}"
                data-label-loading="{{ translate('Improving') }}..."
                title="{{ translate('Fix_spelling_grammar_and_formatting_with_AI') }}">
            <span class="material-icons ai-improvise-btn__icon" aria-hidden="true">auto_awesome</span>
            <span class="ai-improvise-btn__spinner spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
            <span class="ai-improvise-btn__label">{{ $aiLabel }}</span>
        </button>
    </span>
@endif
