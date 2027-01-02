<!DOCTYPE html>
@php
    $site_direction = session()->get('site_direction', 'ltr');
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $site_direction }}" class="lead-detail-modal">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', translate('Lead_Details'))</title>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/bootstrap.min.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/material-icons.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/plugins/select2/select2.min.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/style.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/toastr.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/common/css/common.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/admin-ai-manager.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/admin-ai-manager.css')) ?: time() }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/ai-improvise.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/ai-improvise.css')) ?: time() }}"/>
    @include('adminmodule::layouts.partials._admin-ui-controls-assets')
    <link rel="stylesheet" href="{{ asset('assets/libs/intl-tel-input/css/intlTelInput.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-phone-display.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-phone-display.css')) ?: 1 }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/lead-detail-redesign.css') }}?v={{ (@filemtime(public_path('assets/admin-module/css/lead-detail-redesign.css')) ?: time()) }}-modal-h11">
    <style>
        /* Modal iframe has no admin top chrome; keep the sticky hero at the iframe top. */
        html.lead-detail-modal,
        html.lead-detail-modal body {
            --top-chrome-height: 0px;
        }
    </style>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/call-wrapup.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/call-wrapup.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-template-vars-autofill.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-template-vars-autofill.css')) ?: time() }}">
    @stack('css_or_js')
</head>
<body class="bg-light">
    <div class="container-fluid py-3">
        @include('adminmodule::admin.ai-manager._fix-guide')
        @yield('content')
    </div>
    @include('adminmodule::layouts.partials._admin-ui-dialog')
    <script src="{{ asset('assets/admin-module/js/jquery-3.6.0.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/bootstrap-jquery-modal-bridge.js') }}"></script>
    <script src="{{ asset('assets/admin-module/plugins/select2/select2.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/custom.js') }}"></script>
    @include('adminmodule::layouts.partials._admin-ui-controls-scripts')
    <script src="{{ asset('assets/admin-module/js/toastr.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/copy-phone.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/copy-phone.js')) }}"></script>
    <script src="{{ asset('assets/admin-module/js/sweet_alert.js') }}"></script>
    <script src="{{ asset('assets/common/js/common.js') }}"></script>
    <script src="{{ asset('assets/common/js/form-submit-once.js') }}?v={{ @filemtime(public_path('assets/common/js/form-submit-once.js')) }}"></script>
    <script src="{{ asset('assets/admin-module/js/admin-ai-manager.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/admin-ai-manager.js')) ?: time() }}"></script>
    <script src="{{ asset('assets/admin-module/js/ai-improvise.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/ai-improvise.js')) ?: time() }}"@if(Route::has('admin.ai.improvise-text')) data-ai-improvise-url="{{ route('admin.ai.improvise-text') }}"@endif></script>
    <script src="{{ asset('assets/whatsapp-module/js/wa-template-vars-autofill.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-template-vars-autofill.js')) ?: time() }}"></script>
    <script src="{{ asset('assets/admin-module/js/cannot-take-now-reasons.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/cannot-take-now-reasons.js')) ?: time() }}"></script>
    @stack('script')
    <script>
        $(document).ready(function () {
            // Modal iframe should always open at the hero, not mid-page.
            window.scrollTo(0, 0);
            // Select2 walks every option. Do it after the iframe can paint,
            // and skip dropdowns that stay inside closed modals until opened.
            setTimeout(function () {
                if (typeof window.initAdminPageSelect2 === 'function') {
                    window.initAdminPageSelect2(document, { includeRemaining: true });
                } else {
                    $('.js-select').not('.js-select-manual').filter(function () {
                        return $(this).closest('.modal').length === 0;
                    }).select2({ width: '100%', minimumResultsForSearch: 0 });
                }
                window.scrollTo(0, 0);
            }, 0);
        });
    </script>
    @include('whatsappmodule::admin.booking-whatsapp-send-prompt')
</body>
</html>
