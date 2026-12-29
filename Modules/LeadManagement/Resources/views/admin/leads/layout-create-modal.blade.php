<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('site_direction', 'ltr') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', translate('Add_New_Lead'))</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/bootstrap.min.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/material-icons.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/plugins/select2/select2.min.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/toastr.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/style.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/dev.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/dev-tahir.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/common/css/common.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/ai-improvise.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/ai-improvise.css')) ?: time() }}"/>
    @include('adminmodule::layouts.partials._admin-ui-controls-assets')
    <style>
        html, body {
            background: var(--bs-white, #fff);
            margin: 0;
            min-height: 0;
        }
        .lead-create-embed {
            padding: 10px 16px 12px;
        }
        .lead-create-embed > div > .row {
            margin: 0;
        }
        .lead-create-embed > div > .row > .col-12 {
            padding: 0;
        }
        .lcc-hint p {
            margin: 0 0 8px !important;
            font-size: 12px;
        }
        .lead-create-embed .lcc-actions {
            position: sticky;
            bottom: 0;
            z-index: 5;
            margin: 0 -16px -12px;
            padding: 8px 16px 10px;
            background: var(--bs-white, #fff);
            border-top: 1px solid var(--border-color, #e7ecf4);
        }
        .select2-dropdown {
            font-size: 13px;
        }
    </style>
    @stack('css_or_js')
</head>
<body data-lead-create-embed>
    <script>
        localStorage.theme && document.body.setAttribute('data-bs-theme', localStorage.theme);
    </script>
    @yield('content')
    @include('adminmodule::layouts.partials._admin-ui-dialog')
    <script src="{{ asset('assets/admin-module/js/jquery-3.6.0.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/plugins/select2/select2.min.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/custom.js') }}"></script>
    @include('adminmodule::layouts.partials._admin-ui-controls-scripts')
    <script src="{{ asset('assets/admin-module/js/toastr.js') }}"></script>
    <script src="{{ asset('assets/admin-module/js/sweet_alert.js') }}"></script>
    <script src="{{ asset('assets/common/js/common.js') }}"></script>
    <script src="{{ asset('assets/common/js/form-submit-once.js') }}?v={{ @filemtime(public_path('assets/common/js/form-submit-once.js')) }}"></script>
    <script src="{{ asset('assets/admin-module/js/ai-improvise.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/ai-improvise.js')) ?: time() }}"@if(Route::has('admin.ai.improvise-text')) data-ai-improvise-url="{{ route('admin.ai.improvise-text') }}"@endif></script>
    <script>
        (function ($) {
            var grid = document.querySelector('#lead-add-form .lcc-grid');
            if (grid) {
                var anchor = grid.firstElementChild;
                ['name', 'phone_number', 'lead_type', 'lead_temperature', 'source_id', 'ad_source_id', 'handled_by', 'date_time_of_lead_received', 'next_followup_at']
                    .forEach(function (name) {
                        var field = grid.querySelector('[name="' + name + '"]');
                        var wrap = field && field.closest('.col-lg-6 > div');
                        if (!wrap) return;
                        var next = wrap.nextElementSibling;
                        grid.insertBefore(wrap, anchor);
                        if (name === 'lead_temperature' && next && next.classList.contains('text-danger')) {
                            wrap.appendChild(next);
                        }
                    });
                Array.prototype.slice.call(grid.children).forEach(function (child) {
                    if (child.classList.contains('col-lg-6')) child.remove();
                });
            }

            $(function () {
                if (typeof window.initAdminPageSelect2 === 'function') {
                    window.initAdminPageSelect2(document.getElementById('lead-add-form') || document, { includeRemaining: true });
                } else {
                    $('#lead-add-form select.js-select').not('.js-select-manual').each(function () {
                        var $el = $(this);
                        if (!$el.hasClass('select2-hidden-accessible')) {
                            $el.select2({ width: '100%', minimumResultsForSearch: 0 });
                        }
                    });
                }
            });

            function closeEmbed() {
                if (window.parent !== window) {
                    window.parent.postMessage({ type: 'lead-create-close' }, window.location.origin);
                }
            }
            document.addEventListener('click', function (event) {
                if (event.target.closest('[data-lead-create-close]')) closeEmbed();
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !document.querySelector('.select2-container--open')) closeEmbed();
            }, true);
        })(jQuery);
    </script>
    @stack('script')
    {!! Toastr::message() !!}
    @if ($errors->any())
        <script>
            @foreach($errors->all() as $error)
                toastr.error(@json($error), @json(translate('error')));
            @endforeach
        </script>
    @endif
</body>
</html>
