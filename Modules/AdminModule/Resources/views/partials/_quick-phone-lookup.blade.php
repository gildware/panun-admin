@php
    $qplLookupUrl = route('admin.dashboard.phone-lookup');
    $qplSuggestUrl = route('admin.dashboard.phone-suggest');
    $qplPartialNav = admin_uses_partial_nav() ? '1' : '0';
    $qplElementId = $qplId ?? 'dashboard-quick-phone-lookup';
    $qplModalMode = !empty($qplInModal);
@endphp

<section class="qpl-shell{{ $qplModalMode ? ' qpl-shell--modal' : '' }} js-quick-phone-lookup"
         id="{{ $qplElementId }}"
         data-lookup-url="{{ $qplLookupUrl }}"
         data-suggest-url="{{ $qplSuggestUrl }}"
         data-partial-nav="{{ $qplPartialNav }}"
         data-in-modal="{{ $qplModalMode ? '1' : '0' }}"
         data-copied-label="{{ translate('Copied') }}"
         data-copy-label="{{ translate('Copy') }}">
    <div class="qpl-bar">
        <div class="qpl-bar__main">
            @unless($qplModalMode)
            <div class="qpl-bar__brand">
                <span class="qpl-bar__icon" aria-hidden="true">
                    <span class="material-symbols-outlined">phone_in_talk</span>
                </span>
                <span>{{ translate('Quick_Number_Search') }}</span>
            </div>
            @endunless

            <form class="qpl-form js-qpl-form" autocomplete="off" novalidate>
                <div class="qpl-input-wrap">
                    <span class="material-symbols-outlined qpl-input-icon" aria-hidden="true">search</span>
                    <input type="text"
                           inputmode="tel"
                           name="phone"
                           class="qpl-input js-qpl-input"
                           placeholder="{{ translate('Enter_or_paste_caller_phone_number') }}"
                           aria-label="{{ translate('Quick_Number_Search') }}"
                           aria-autocomplete="list"
                           aria-expanded="false">
                    <button type="button"
                            class="qpl-clear-btn js-qpl-clear d-none"
                            title="{{ translate('Clear') }}"
                            aria-label="{{ translate('Clear') }}">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                    <div class="qpl-suggest js-qpl-suggest d-none" role="listbox" aria-label="Quick pick suggestions"></div>
                </div>
                <button type="submit" class="qpl-submit-btn js-qpl-submit">
                    <span class="material-symbols-outlined">person_search</span>
                    <span>{{ translate('Lookup') }}</span>
                </button>
            </form>
        </div>

        <div class="qpl-recents js-qpl-recents d-none" aria-label="{{ translate('Recent_searches') }}"></div>
    </div>

    <div class="qpl-status-line qpl-status-line--loading js-qpl-loading d-none" role="status">
        <div class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></div>
        <span>{{ translate('Fetching_caller_details') }}...</span>
    </div>

    <div class="qpl-status-line qpl-status-line--error js-qpl-error d-none" role="alert">
        <span class="material-symbols-outlined" style="font-size:16px;">error</span>
        <span class="js-qpl-error-text"></span>
    </div>

    <div class="qpl-result js-qpl-result d-none"></div>
</section>
