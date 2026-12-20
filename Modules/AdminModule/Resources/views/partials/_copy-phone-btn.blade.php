@php $copyPhoneValue = trim((string) ($phone ?? '')); @endphp
@if($copyPhoneValue !== '')
<button type="button" class="pk-copy-phone-btn"
        data-copy-phone="{{ $copyPhoneValue }}"
        data-copied-label="{{ translate('Copied') }}"
        title="{{ translate('Copy') }}"
        aria-label="{{ translate('Copy') }} {{ $copyPhoneValue }}"><span class="material-icons" aria-hidden="true">content_copy</span></button>
@endif
