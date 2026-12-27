@if(auth()->check() && Route::has('admin.dashboard.phone-lookup'))
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/quick-phone-lookup.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/quick-phone-lookup.css')) ?: time() }}">
    <button type="button"
            class="qpl-fab js-qpl-fab-open"
            id="qpl-floating-btn"
            data-title-base="{{ translate('Quick_Number_Search') }}"
            title="{{ translate('Quick_Number_Search') }} (Alt+P)"
            aria-label="{{ translate('Quick_Number_Search') }}"
            aria-haspopup="dialog"
            aria-controls="qpl-floating-modal">
        <span class="qpl-fab__icon" aria-hidden="true">
            <span class="material-symbols-outlined">phone_in_talk</span>
        </span>
        <span class="qpl-fab__label">Quick Search</span>
        <span class="qpl-fab__kbd js-qpl-fab-kbd" aria-hidden="true">Alt+P</span>
    </button>

    <div class="qpl-modal-overlay js-qpl-modal"
         id="qpl-floating-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="qpl-floating-modal-title"
         hidden>
        <div class="qpl-modal-dialog" role="document">
            <div class="qpl-modal-head">
                <div class="qpl-modal-title" id="qpl-floating-modal-title">
                    <span class="material-symbols-outlined" aria-hidden="true">phone_in_talk</span>
                    <span>{{ translate('Quick_Number_Search') }}</span>
                    <span class="qpl-modal-hint">Paste any phone number to view profile, last call, messages, leads &amp; bookings</span>
                </div>
                <button type="button"
                        class="qpl-close-btn js-qpl-modal-close"
                        title="{{ translate('Close') }} (Esc)"
                        aria-label="{{ translate('Close') }}">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="qpl-modal-body">
                @include('adminmodule::partials._quick-phone-lookup', [
                    'qplId' => 'floating-quick-phone-lookup',
                    'qplInModal' => true,
                ])
            </div>
        </div>
    </div>
    <script src="{{ asset('assets/admin-module/js/quick-phone-lookup.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/quick-phone-lookup.js')) ?: time() }}"></script>
@endif
