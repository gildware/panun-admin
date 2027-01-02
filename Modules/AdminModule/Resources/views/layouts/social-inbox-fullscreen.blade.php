<!DOCTYPE html>
@php
    $site_direction = session()->get('site_direction');
    $adminAssetVersion = max(
        (int) @filemtime(public_path('assets/admin-module/css/style.css')),
        (int) @filemtime(public_path('assets/admin-module/css/dev.css')),
        (int) @filemtime(public_path('assets/admin-module/js/custom.js')),
        (int) @filemtime(public_path('assets/admin-module/js/admin-image-fallback.js')),
    ) ?: time();
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $site_direction }}">

<head>
    @include('adminmodule::layouts.partials._document-head')

    <meta http-equiv="X-UA-Compatible" content="IE=edge"/>
    <meta http-equiv="content-type" content="text/html; charset=utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link href="{{ asset('assets/admin-module') }}/css/material-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/admin-module') }}/css/bootstrap.min.css"/>
    <link rel="stylesheet"
          href="{{ asset('assets/admin-module') }}/plugins/perfect-scrollbar/perfect-scrollbar.min.css"/>

    <link rel="stylesheet" href="{{ asset('assets/admin-module') }}/plugins/apex/apexcharts.css"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module') }}/plugins/select2/select2.min.css"/>

    <link rel="stylesheet" href="{{ asset('assets/admin-module') }}/css/toastr.css">

    <link rel="stylesheet" href="{{ asset('assets/admin-module') }}/css/style.css?v={{ $adminAssetVersion }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module') }}/css/dev.css?v={{ $adminAssetVersion }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/admin-ai-manager.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/admin-ai-manager.css')) ?: time() }}"/>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/ai-improvise.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/ai-improvise.css')) ?: time() }}"/>
    @include('adminmodule::layouts.partials._admin-ui-controls-assets')
    <link rel="stylesheet" href="{{ asset('assets/common') }}/css/common.css"/>
    <link rel="stylesheet" href="{{ asset('assets/common') }}/plugins/cropperjs/cropper.min.css"/>
    <link rel="stylesheet" href="{{ asset('assets/common') }}/css/image-crop-upload.css?v={{ @filemtime(public_path('assets/common/css/image-crop-upload.css')) ?: time() }}"/>
    <link rel="stylesheet" href="{{ asset('assets/provider-module') }}/css/view-guideline.css"/>

    <style>
        body.wa-social-inbox-fullscreen-body {
            overflow-x: hidden;
        }
        body.wa-social-inbox-fullscreen-body .main-area.wa-si-fs-main {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
    </style>

    @stack('css_or_js')
</head>

<body class="wa-social-inbox-fullscreen-body"
      data-admin-img-placeholder="{{ admin_nav_placeholder() }}"
      data-admin-profile-placeholder="{{ admin_nav_placeholder('profile') }}"
      data-admin-logo-placeholder="{{ admin_nav_placeholder('logo') }}"
      @if(auth()->check() && Route::has('admin.calls.wrap-up.pending'))
          data-call-wrapup-pending="{{ route('admin.calls.wrap-up.pending') }}"
          data-call-wrapup-url="{{ url('/admin/calls/wrap-up') }}"
      @endif
      @if(auth()->check() && Route::has('admin.followup-lock.pending'))
          data-followup-lock-pending="{{ route('admin.followup-lock.pending') }}"
      @endif
      @if(auth()->check() && Route::has('admin.callback-lock.pending'))
          data-callback-lock-pending="{{ route('admin.callback-lock.pending') }}"
      @endif>
<script>
    localStorage.theme && document.querySelector('body').setAttribute("data-bs-theme", localStorage.theme);
</script>

<div class="offcanvas-overlay"></div>

<div class="preloader"></div>

<main class="main-area wa-si-fs-main">
    @include('adminmodule::admin.ai-manager._fix-guide')
    @yield('content')

    @include('adminmodule::layouts.partials._status-modal')

    @include('adminmodule::layouts.partials._notification-detail-modal')
</main>

@include('adminmodule::layouts.partials._admin-ui-dialog')

<script src="{{ asset('assets/admin-module') }}/js/jquery-3.6.0.min.js"></script>
<script src="{{ asset('assets/admin-module') }}/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('assets/common') }}/plugins/cropperjs/cropper.min.js"></script>
<script src="{{ asset('assets/common') }}/js/image-crop-upload.js?v={{ @filemtime(public_path('assets/common/js/image-crop-upload.js')) ?: time() }}"></script>
<script src="{{ asset('assets/admin-module') }}/plugins/perfect-scrollbar/perfect-scrollbar.min.js"></script>
<script src="{{ asset('assets/admin-module') }}/js/main.js"></script>
<script src="{{ asset('assets/admin-module') }}/js/custom.js?v={{ $adminAssetVersion }}"></script>
@include('adminmodule::layouts.partials._admin-ui-controls-scripts')
<script src="{{ asset('assets/admin-module') }}/js/admin-image-fallback.js?v={{ $adminAssetVersion }}"></script>
<script src="{{ asset('assets/admin-module') }}/js/helper.js"></script>
<script src="{{ asset('assets/common') }}/js/common.js"></script>
<script src="{{ asset('assets/common/js/form-submit-once.js') }}?v={{ @filemtime(public_path('assets/common/js/form-submit-once.js')) }}"></script>

<script src="{{ asset('assets/admin-module') }}/plugins/select2/select2.min.js"></script>
<script src="{{ asset('assets/admin-module') }}/js/sweet_alert.js"></script>
<script src="{{ asset('assets/admin-module') }}/js/toastr.js"></script>
<script src="{{ asset('assets/admin-module') }}/js/dev.js"></script>
<script src="{{ asset('assets/admin-module') }}/js/keyword-highlight.js"></script>
<script src="{{ asset('assets/admin-module/js/ai-improvise.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/ai-improvise.js')) ?: time() }}"@if(Route::has('admin.ai.improvise-text')) data-ai-improvise-url="{{ route('admin.ai.improvise-text') }}"@endif></script>

<span class="system-default-country-code" data-value="in" data-initial-country="in"></span>
<link rel="stylesheet" href="{{ asset('assets/libs/intl-tel-input/css/intlTelInput.css') }}"/>
<script src="{{ asset('assets/libs/intl-tel-input/js/intlTelInput.js') }}"></script>
<script src="{{ asset('assets/libs/intl-tel-input/js/utils.js') }}"></script>
<script src="{{ asset('assets/libs/intl-tel-input/js/intlTelInout-validation.js') }}"></script>

<script src="{{ asset('assets/common/js/file-size-type-validation.js') }}"></script>
<script src="{{ asset('assets/provider-module/js/multiple-image-upload.js') }}"></script>

{!! Toastr::message() !!}

<audio id="audio-element">
    <source src="{{ asset('assets/provider-module') }}/sound/notification.mp3" type="audio/mpeg">
</audio>

<script>
    "use strict";
    $(document).ready(function () {
        if (typeof window.initAdminPageSelect2 === 'function') {
            window.initAdminPageSelect2(document, { includeRemaining: true });
        } else {
            $('.js-select').select2({ width: '100%', minimumResultsForSearch: 0 });
        }
    });

    @if ($errors->any())
        @foreach($errors->all() as $error)
        toastr.error(@json($error), @json(translate('error')), {
            CloseButton: true,
            ProgressBar: true
        });
        @endforeach
   @endif

    // Distinct staff-chat notification chime (Web Audio, different from the WhatsApp mp3).
    (function () {
        var staffAudioCtx = null;

        function ensureStaffAudioCtx() {
            if (!staffAudioCtx) {
                var Ctx = window.AudioContext || window.webkitAudioContext;
                if (Ctx) {
                    staffAudioCtx = new Ctx();
                }
            }
            if (staffAudioCtx && staffAudioCtx.state === 'suspended') {
                staffAudioCtx.resume();
            }
            return staffAudioCtx;
        }

        ['click', 'keydown', 'touchstart'].forEach(function (evt) {
            document.addEventListener(evt, ensureStaffAudioCtx, { once: true, passive: true });
        });

        window.pkPlayStaffNotificationSound = function () {
            var ctx = ensureStaffAudioCtx();
            if (!ctx) return;
            var now = ctx.currentTime;
            var tones = [
                { freq: 660, start: 0,    dur: 0.16 },
                { freq: 990, start: 0.13, dur: 0.24 }
            ];
            tones.forEach(function (t) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(t.freq, now + t.start);
                gain.gain.setValueAtTime(0.0001, now + t.start);
                gain.gain.exponentialRampToValueAtTime(0.28, now + t.start + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + t.start + t.dur);
                osc.connect(gain).connect(ctx.destination);
                osc.start(now + t.start);
                osc.stop(now + t.start + t.dur + 0.02);
            });
        };
    })();

    @include('adminmodule::layouts.partials._header-unread-badge-scripts')

    function handleAdminUpdatedDataResponse(response, opts) {
        opts = opts || {};
        var skipSound = !!opts.skipSound;
        let data = response && response.data ? response.data : null;
        if (!data) {
            return;
        }
        if (typeof data.ai_manager_open_count !== 'undefined') {
            if (window.aiAssistSetCount) {
                window.aiAssistSetCount(data.ai_manager_open_count);
            }
            if (window.pkUpdateMyIssuesBadge) {
                window.pkUpdateMyIssuesBadge(data.ai_manager_open_count);
            }
        }
        var msgEl = document.getElementById("message_count");
        if (msgEl) {
            msgEl.innerHTML = data.message;
        }

        var staffCountEl = document.getElementById("staff_message_count");
        var staffMsgCount = parseInt(data.staff_unread_messages, 10);
        if (isNaN(staffMsgCount)) staffMsgCount = 0;
        if (staffCountEl) {
            staffCountEl.innerHTML = staffMsgCount > 0 ? staffMsgCount : '';
            staffCountEl.style.display = staffMsgCount > 0 ? 'flex' : 'none';
        }
        var staffPrevKey = 'admin_staff_unread_messages';
        var staffPrevRaw = sessionStorage.getItem(staffPrevKey);
        if (!skipSound && staffPrevRaw !== null && staffPrevRaw !== '') {
            var staffPrev = parseInt(staffPrevRaw, 10) || 0;
            if (staffMsgCount > staffPrev && typeof window.pkPlayStaffNotificationSound === 'function') {
                window.pkPlayStaffNotificationSound();
            }
        }
        sessionStorage.setItem(staffPrevKey, String(staffMsgCount));

        var supportCountEl = document.getElementById("support_message_count");
        if (supportCountEl) {
            var supportMsgCount = parseInt(data.customer_provider_unread_messages, 10);
            if (isNaN(supportMsgCount)) supportMsgCount = 0;
            if (typeof window.pkUpdateHeaderUnreadBadge === 'function') {
                window.pkUpdateHeaderUnreadBadge(supportCountEl, supportMsgCount);
            }

            var supportPrevKey = 'admin_support_unread_messages';
            var supportPrevRaw = sessionStorage.getItem(supportPrevKey);
            if (!skipSound && supportPrevRaw !== null && supportPrevRaw !== '') {
                var supportPrev = parseInt(supportPrevRaw, 10) || 0;
                if (supportMsgCount > supportPrev && typeof window.pkPlayStaffNotificationSound === 'function') {
                    window.pkPlayStaffNotificationSound();
                }
            }
            sessionStorage.setItem(supportPrevKey, String(supportMsgCount));
        }

        var waCountEl = document.getElementById("whatsapp_unread_count");
        if (waCountEl) {
            var waUnread = parseInt(data.whatsapp_unread_chats, 10);
            if (isNaN(waUnread)) waUnread = 0;
            if (typeof window.pkUpdateWhatsAppHeaderBadge === 'function') {
                window.pkUpdateWhatsAppHeaderBadge(waCountEl, waUnread);
            } else if (typeof window.pkUpdateHeaderUnreadBadge === 'function') {
                window.pkUpdateHeaderUnreadBadge(waCountEl, waUnread);
            }

            var msgTotal = parseInt(data.whatsapp_unread_messages, 10);
            if (isNaN(msgTotal)) msgTotal = 0;
            var waPrevKey = 'admin_whatsapp_unread_messages';
            var waPrevRaw = sessionStorage.getItem(waPrevKey);
            var audio = document.getElementById("audio-element");
            if (!skipSound && waPrevRaw !== null && waPrevRaw !== '') {
                var waPrev = parseInt(waPrevRaw, 10) || 0;
                if (msgTotal > waPrev && audio) {
                    audio.play().catch(function () {});
                }
            }
            sessionStorage.setItem(waPrevKey, String(msgTotal));
        }

        if (typeof window.pkHandleAdminInboxNotifications === 'function') {
            window.pkHandleAdminInboxNotifications(data, opts);
        }
    }

    window.pkAdminRefreshWhatsAppUnread = function (opts) {
        $.get({
            url: '{{ route('admin.get_updated_data') }}',
            dataType: 'json',
            success: function (response) {
                handleAdminUpdatedDataResponse(response, opts || {});
            },
        });
    };

    $(function () {
        $.get({
            url: '{{ route('admin.get_updated_data') }}',
            dataType: 'json',
            success: function (response) {
                handleAdminUpdatedDataResponse(response, { skipSound: true });
            },
        });
    });

    (function () {
        var adminHeaderPollMs = 60000;
        setInterval(function () {
            $.get({
                url: '{{ route('admin.get_updated_data') }}',
                dataType: 'json',
                success: handleAdminUpdatedDataResponse,
            });
        }, adminHeaderPollMs);
    })();

    $(document).on('click', '.form-alert', function (){
        let id = $(this).data('id');
        let message = $(this).data('message');
        form_alert(id, message)
    });

    function form_alert(id, message) {
        Swal.fire({
            title: "{{translate('are_you_sure')}}?",
            text: message,
            type: 'warning',
            showCloseButton: true,
            showCancelButton: true,
            cancelButtonColor: 'var(--bs-secondary)',
            confirmButtonColor: 'var(--bs-primary)',
            cancelButtonText: 'Cancel',
            confirmButtonText: 'Yes',
            reverseButtons: true
        }).then((result) => {
            if (result.value) {
                $('#' + id).submit()
            }
        })
    }

    $(document).on('change', '.route-alert', function (event){
        event.preventDefault();
        let $this = $(this);
        let initialState = $this.prop('checked');

        let route = $(this).data('route');
        let message = $(this).data('message');

        route_alert(route, message, $this, initialState)
    });

    function route_alert(route, message, $this = false, initialState = false) {
        Swal.fire({
            title: "{{translate('are_you_sure')}}?",
            text: message,
            type: 'warning',
            showCancelButton: true,
            cancelButtonColor: 'var(--bs-secondary)',
            confirmButtonColor: 'var(--bs-primary)',
            cancelButtonText: 'Cancel',
            confirmButtonText: 'Yes',
            reverseButtons: true
        }).then((result) => {
            if (result.value) {
                $.get({
                    url: route,
                    dataType: 'json',
                    success: function (data) {
                        toastr.success(data.message, {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    },
                });
            }else{
                $this.prop('checked', !initialState);
            }
        })
    }

    $(document).on('click', '.route-alert-reload', function (){
        let route = $(this).data('route');
        let message = $(this).data('message');
        route_alert_reload(route, message, true);
    });

    function route_alert_reload(route, message, reload, status = null, id = null) {
        Swal.fire({
            title: "{{translate('are_you_sure')}}?",
            text: message,
            type: 'warning',
            showCancelButton: true,
            cancelButtonColor: 'var(--bs-secondary)',
            confirmButtonColor: 'var(--bs-primary)',
            cancelButtonText: 'Cancel',
            confirmButtonText: 'Yes',
            reverseButtons: true
        }).then((result) => {
            if (result.value) {
                $.get({
                    url: route,
                    dataType: 'json',
                    data: {},
                    beforeSend: function () {

                    },
                    success: function (data) {
                        if (reload) {
                            setTimeout(location.reload.bind(location), 1000);
                        }
                        toastr.success(data.message, {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    },
                    complete: function () {

                    },
                });
            }else {
                if (status === 1) $(`#${id}`).prop('checked', false);
                if (status === 0) $(`#${id}`).prop('checked', true);
            }
        })
    }

    function demo_mode() {
        toastr.info('This function is disable for demo mode', {
            CloseButton: true,
            ProgressBar: true
        });
    }

    $('.demo_check').on('click', function (event) {
        if ('{{env('APP_ENV')=='demo'}}') {
            event.preventDefault();
            demo_mode()
        }
    });
</script>

@include('adminmodule::layouts.partials._admin-notification-scripts')

@stack('script')

<script src="{{ asset('assets/admin-module/js/admin-ai-manager.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/admin-ai-manager.js')) ?: time() }}"></script>
@if(auth()->check() && Route::has('admin.calls.wrap-up.pending'))
    <div id="call-wrapup-modal-root"></div>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/call-wrapup.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/call-wrapup.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-template-vars-autofill.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-template-vars-autofill.css')) ?: time() }}">
    <script src="{{ asset('assets/whatsapp-module/js/wa-template-vars-autofill.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-template-vars-autofill.js')) ?: time() }}"></script>
    <script src="{{ asset('assets/admin-module/js/call-wrapup.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/call-wrapup.js')) ?: time() }}"></script>
@endif
@if(auth()->check())
    <script src="{{ asset('assets/admin-module/js/cannot-take-now-reasons.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/cannot-take-now-reasons.js')) ?: time() }}"></script>
@endif
@if(auth()->check() && Route::has('admin.followup-lock.pending'))
    <div id="followup-lock-modal-root"></div>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/call-wrapup.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/call-wrapup.css')) ?: time() }}">
    <script src="{{ asset('assets/admin-module/js/followup-lock.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/followup-lock.js')) ?: time() }}"></script>
@endif
@if(auth()->check() && Route::has('admin.callback-lock.pending'))
    <div id="callback-lock-modal-root"></div>
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/call-wrapup.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/call-wrapup.css')) ?: time() }}">
    <script src="{{ asset('assets/admin-module/js/callback-lock.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/callback-lock.js')) ?: time() }}"></script>
@endif
@include('adminmodule::layouts.partials._ai-assistant-widget')
@include('adminmodule::partials._quick-phone-lookup-fab')
</body>

</html>
