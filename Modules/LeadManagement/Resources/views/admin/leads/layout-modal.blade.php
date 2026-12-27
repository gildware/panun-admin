<!DOCTYPE html>
@php
    $site_direction = session()->get('site_direction', 'ltr');
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $site_direction }}">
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
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/lead-detail-redesign.css') }}?v={{ (@filemtime(public_path('assets/admin-module/css/lead-detail-redesign.css')) ?: time()) }}-modal">
    @stack('css_or_js')
</head>
<body class="bg-light">
    <div class="container-fluid py-3">
        @yield('content')
    </div>
    <script src="{{ asset('assets/admin-module/js/jquery-3.6.0.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/bootstrap-jquery-modal-bridge.js') }}"></script>
    <script src="{{ asset('assets/admin-module/plugins/select2/select2.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/toastr.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/copy-phone.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/copy-phone.js')) }}"></script>
    <script src="{{ asset('assets/admin-module/js/sweet_alert.js') }}"></script>
    <script src="{{ asset('assets/common/js/common.js') }}"></script>
    <script src="{{ asset('assets/common/js/form-submit-once.js') }}?v={{ @filemtime(public_path('assets/common/js/form-submit-once.js')) }}"></script>
    <script src="{{ asset('assets/admin-module/js/admin-ai-manager.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/admin-ai-manager.js')) ?: time() }}"></script>
    <script src="{{ asset('assets/admin-module/js/ai-improvise.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/ai-improvise.js')) ?: time() }}"@if(Route::has('admin.ai.improvise-text')) data-ai-improvise-url="{{ route('admin.ai.improvise-text') }}"@endif></script>
    @stack('script')
    <script>
        $(document).ready(function () {
            // Modal iframe should always open at the hero, not mid-page.
            window.scrollTo(0, 0);
            // Select2 walks every option. Do it after the iframe can paint,
            // and skip dropdowns that stay inside closed modals until opened.
            setTimeout(function () {
                $('.js-select').not('.js-select-manual').filter(function () {
                    return $(this).closest('.modal').length === 0;
                }).select2({ width: '100%' });
                window.scrollTo(0, 0);
            }, 0);
        });
    </script>
    @include('whatsappmodule::admin.booking-whatsapp-send-prompt')
</body>
</html>
