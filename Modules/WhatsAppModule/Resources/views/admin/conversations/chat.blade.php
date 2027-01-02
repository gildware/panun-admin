@extends('adminmodule::layouts.master')

@section('title', translate('social_inbox_page_title') . ' - ' . translate('Chat'))

@push('css_or_js')
    @include('whatsappmodule::admin.partials.social-inbox-page-surface-css')
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-template-picker.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-template-picker.css')) ?: 1 }}"/>
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-phone-display.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-phone-display.css')) ?: 1 }}"/>
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-template-vars-autofill.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-template-vars-autofill.css')) ?: 1 }}"/>
    <style>
        .wa-msg-bubble {
            max-width: 85%;
        }
        .wa-msg-react-strip,
        .wa-msg-bottom-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 2px;
            width: fit-content;
            max-width: 85%;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.14s ease, visibility 0.14s ease;
            pointer-events: none;
        }
        .wa-msg-react-strip--out,
        .wa-msg-bottom-strip--out {
            align-self: flex-end;
            justify-content: flex-end;
        }
        .wa-msg-react-strip--out {
            margin-bottom: 6px;
        }
        .wa-msg-bottom-strip--out {
            margin-top: 6px;
        }
        .wa-msg-react-strip--in,
        .wa-msg-bottom-strip--in {
            align-self: flex-start;
            justify-content: flex-start;
        }
        .wa-msg-react-strip--in {
            margin-bottom: 6px;
        }
        .wa-msg-bottom-strip--in {
            margin-top: 6px;
        }
        .wa-msg-row:hover .wa-msg-react-strip,
        .wa-msg-row:hover .wa-msg-bottom-strip,
        .wa-msg-row:focus-within .wa-msg-react-strip,
        .wa-msg-row:focus-within .wa-msg-bottom-strip {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }
        @media (hover: none) {
            .wa-msg-react-strip,
            .wa-msg-bottom-strip {
                opacity: 1;
                visibility: visible;
                pointer-events: auto;
            }
        }
        .wa-msg-action-icon {
            line-height: 1;
            min-width: 30px;
            min-height: 30px;
            padding: 2px !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 6px;
            text-decoration: none !important;
            color: #5c636a;
        }
        .wa-msg-action-icon .material-icons {
            font-size: 18px;
        }
        .wa-msg-action-icon:hover {
            background: rgba(0, 0, 0, 0.07);
            color: #343a40;
        }
        .wa-msg-action-icon.wa-send-reaction {
            font-size: 1rem;
            min-width: 28px;
            min-height: 28px;
        }
        .wa-send-reaction {
            text-decoration: none !important;
        }
        .wa-reply-quote-snippet {
            border: 1px solid rgba(202, 138, 4, 0.55);
            background: rgba(255, 251, 235, 0.95);
            border-left-width: 3px;
            border-left-color: #ca8a04;
            color: #1c1917;
        }
        .wa-msg-bubble.bg-primary .wa-reply-quote-snippet {
            border-color: rgba(250, 204, 21, 0.85);
            background: rgba(254, 252, 232, 0.96);
            color: #1c1917;
        }
        .wa-msg-row--out .wa-reply-quote-snippet--out-hover {
            display: none !important;
        }
        .wa-msg-row--out:hover .wa-reply-quote-snippet--out-hover,
        .wa-msg-row--out:focus-within .wa-reply-quote-snippet--out-hover {
            display: block !important;
        }
        .wa-conv-tpl-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
        }
        .wa-reply-preview-jump {
            cursor: pointer;
            display: block;
            width: 100%;
            border: 0;
            background: transparent;
            font: inherit;
            color: inherit;
            text-align: start;
        }
        .wa-reply-preview-jump:hover {
            filter: brightness(0.97);
        }
        .wa-msg-bubble.wa-msg-jump-flash {
            animation: wa-msg-jump-highlight 1.25s ease;
        }
        @keyframes wa-msg-jump-highlight {
            0%, 100% { box-shadow: none; }
            20%, 80% { box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.75); }
        }
        .wa-msg-staff-note {
            max-width: 85%;
            font-size: 0.75rem;
            line-height: 1.4;
            color: var(--bs-secondary-color, #6c757d);
            border-left: 3px solid rgba(108, 117, 125, 0.45);
            padding-left: 0.6rem;
            margin-top: 0.35rem;
        }
        .wa-msg-row--out .wa-msg-staff-note {
            align-self: flex-end;
        }
        .wa-msg-row--in .wa-msg-staff-note {
            align-self: flex-start;
        }
        .wa-msg-staff-note__label {
            font-size: 0.65rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            opacity: 0.85;
            margin-bottom: 0.15rem;
        }
        .wa-tpl-suggest {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 100%;
            margin-bottom: 4px;
            max-height: 240px;
            overflow-y: auto;
            z-index: 25;
            box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.12);
            border-radius: 10px;
            background: #fff;
            border: 1px solid var(--bs-border-color, #dee2e6);
        }
        .wa-tpl-suggest-item {
            padding: 0.45rem 0.75rem;
            cursor: pointer;
            border-bottom: 1px solid var(--bs-border-color-translucent, rgba(0, 0, 0, 0.06));
            text-align: left;
            width: 100%;
            display: block;
            background: transparent;
            border-left: 0;
            border-right: 0;
            border-top: 0;
        }
        .wa-tpl-suggest-item:last-child { border-bottom: 0; }
        .wa-tpl-suggest-item:hover,
        .wa-tpl-suggest-item.wa-tpl-suggest-item--active {
            background: var(--bs-primary-bg-subtle, #e7f1ff);
        }
        .wa-tpl-suggest-title { font-weight: 600; font-size: 0.8rem; line-height: 1.2; }
        .wa-tpl-suggest-preview {
            font-size: 0.72rem;
            color: var(--bs-secondary, #6c757d);
            margin-top: 0.15rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        /* Match conversations index split: message scroll area fixed at 800px */
        .wa-chat-standalone-messages {
            --wa-chat-msg-h: max(320px, min(800px, calc(100dvh - 16rem)));
            min-height: var(--wa-chat-msg-h);
            max-height: var(--wa-chat-msg-h);
            overflow-x: hidden;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            display: flex;
            flex-direction: column;
        }
        .wa-chat-standalone-messages > .wa-chat-messages-inner {
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            min-height: 100%;
            width: 100%;
            box-sizing: border-box;
        }
        /* WABA template picker when session is closed — custom polished composer + Select2 searchable list + modal full preview */
        .wa-waba-tpl-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 0.75rem 0.9rem;
            margin-bottom: 0.5rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
        }
        .wa-waba-tpl-label {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            text-transform: uppercase;
            color: #0f3d5e;
        }
        .wa-waba-tpl-hint {
            font-size: 0.74rem;
            color: #64748b;
        }
        .wa-waba-tpl-send-btn {
            height: 44px;
            padding-inline: 1.15rem;
            border-radius: 10px !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            font-weight: 600;
            white-space: nowrap;
        }
        #wa-waba-template-panel .select2-container {
            min-width: 0;
            width: 100% !important;
            max-width: 100% !important;
        }
        #wa-waba-template-panel .select2-container--open {
            z-index: 2005;
        }
        #wa-waba-template-panel .select2-container--default .select2-selection--single {
            height: 44px !important;
            border-radius: 10px !important;
            border: 1.5px solid #cbd5e1 !important;
            background-color: #ffffff !important;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
            display: flex;
            align-items: center;
        }
        #wa-waba-template-panel .select2-container--default .select2-selection--single:hover {
            border-color: #94a3b8 !important;
        }
        #wa-waba-template-panel .select2-container--default.select2-container--open .select2-selection--single,
        #wa-waba-template-panel .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: #0f3d5e !important;
            box-shadow: 0 0 0 3px rgba(15, 61, 94, 0.12) !important;
        }
        #wa-waba-template-panel .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 40px !important;
            padding-left: 0.85rem !important;
            padding-right: 2.75rem !important;
            color: #0f172a !important;
            font-size: 0.88rem;
            width: 100%;
        }
        #wa-waba-template-panel .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #64748b !important;
            font-weight: 500;
        }
        #wa-waba-template-panel .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 42px !important;
            width: 32px !important;
            right: 4px !important;
        }
        #wa-waba-template-panel .select2-container--default .select2-selection--single .select2-selection__clear {
            height: 42px;
            line-height: 40px;
            font-size: 1.15rem;
            color: #64748b;
            margin-right: 0.35rem;
        }
        .wa-session-tpl-sel-name {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-weight: 700;
            color: #0f3d5e;
            font-size: 0.85rem;
        }
        .wa-session-tpl-sel-lang {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            font-size: 0.74rem;
            font-weight: 600;
            color: #475569;
            background: rgba(15, 61, 94, 0.08);
            padding: 0.1rem 0.45rem;
            border-radius: 999px;
            margin-left: 0.35rem;
        }
        body > .select2-container .select2-dropdown.select2-wa-session-tpl-dd {
            z-index: 2010 !important;
            width: var(--wa-tpl-dd-w, min(54rem, calc(100vw - 1.5rem))) !important;
            max-width: min(56rem, calc(100vw - 1.5rem)) !important;
            box-sizing: border-box;
            border: 1px solid #cbd5e1 !important;
            border-radius: 12px !important;
            box-shadow: 0 14px 36px rgba(15, 23, 42, 0.18) !important;
            overflow: hidden;
            background: #ffffff;
        }
        .select2-wa-session-tpl-dd .select2-search--dropdown {
            padding: 0.65rem 0.75rem;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .select2-wa-session-tpl-dd .select2-search__field {
            width: 100% !important;
            min-height: 2.4rem;
            border-radius: 8px !important;
            border: 1.5px solid #cbd5e1 !important;
            background: #ffffff !important;
            font-size: 0.875rem;
            padding-inline: 0.75rem !important;
        }
        .select2-wa-session-tpl-dd .select2-search__field:focus {
            outline: none;
            border-color: #0f3d5e !important;
            box-shadow: 0 0 0 3px rgba(15, 61, 94, 0.1);
        }
        .select2-wa-session-tpl-dd .select2-results > .select2-results__options {
            max-height: min(26rem, 56vh) !important;
            overflow-y: auto !important;
            -webkit-overflow-scrolling: touch;
        }
        .select2-wa-session-tpl-dd .select2-results__option {
            padding: 0.65rem 0.85rem;
            padding-inline-end: 2.1rem;
            white-space: normal;
            background-color: #ffffff;
            border-bottom: 1px solid #f1f5f9;
            transition: background-color 0.12s ease;
        }
        .select2-wa-session-tpl-dd .select2-results__option:last-child {
            border-bottom: none;
        }
        .select2-wa-session-tpl-dd .wa-session-tpl-title {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-size: 0.83rem;
            font-weight: 700;
            color: #0f3d5e;
            letter-spacing: 0.01em;
            word-break: break-word;
        }
        .select2-wa-session-tpl-dd .wa-session-tpl-meta {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            font-size: 0.7rem;
            font-weight: 600;
            color: #475569;
            background: rgba(15, 61, 94, 0.08);
            padding: 0.12rem 0.5rem;
            border-radius: 999px;
            white-space: nowrap;
        }
        .select2-wa-session-tpl-dd .wa-session-tpl-preview {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 0.82rem;
            font-weight: 400;
            color: #475569;
            line-height: 1.45;
            margin-top: 0.3rem;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
        }
        .select2-wa-session-tpl-dd .wa-session-tpl-fullview-btn {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            font-size: 0.72rem;
            font-weight: 600;
            color: #0f3d5e;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 0.18rem 0.55rem;
            line-height: 1.3;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            white-space: nowrap;
            flex-shrink: 0;
            transition: background-color 0.12s ease, border-color 0.12s ease;
        }
        .select2-wa-session-tpl-dd .wa-session-tpl-fullview-btn:hover {
            background: #e2e8f0;
            border-color: #94a3b8;
        }
        .select2-wa-session-tpl-dd .select2-results__option--highlighted {
            background-color: var(--bs-primary) !important;
            color: var(--bs-primary-color, #fff) !important;
        }
        .select2-wa-session-tpl-dd .select2-results__option--highlighted .wa-session-tpl-title {
            color: #ffffff !important;
        }
        .select2-wa-session-tpl-dd .select2-results__option--highlighted .wa-session-tpl-meta {
            color: #e2e8f0 !important;
            background: rgba(255, 255, 255, 0.16);
        }
        .select2-wa-session-tpl-dd .select2-results__option--highlighted .wa-session-tpl-preview {
            color: #dbeafe !important;
        }
        .select2-wa-session-tpl-dd .select2-results__option--highlighted .wa-session-tpl-fullview-btn {
            color: #ffffff !important;
            background: rgba(255, 255, 255, 0.15);
            border-color: rgba(255, 255, 255, 0.35);
        }
        .select2-wa-session-tpl-dd .select2-results__option--highlighted .wa-session-tpl-fullview-btn:hover {
            background: rgba(255, 255, 255, 0.26);
        }
        .select2-wa-session-tpl-dd .select2-results__option--highlighted .text-muted {
            color: inherit !important;
            opacity: 0.92;
        }
        .wa-selected-tpl-preview-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #0f3d5e;
            border-radius: 8px;
            padding: 0.55rem 0.75rem;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
        }
        .wa-selected-tpl-preview-text {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            font-size: 0.81rem;
            color: #334155;
            line-height: 1.45;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
        }
        .wa-tpl-modal-canvas {
            background: #efeae2;
            border-radius: 12px;
            padding: 1rem 1.1rem;
        }
        .wa-tpl-modal-bubble {
            background: #ffffff;
            border-radius: 0 12px 12px 12px;
            padding: 0.95rem 1.1rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 0.9rem;
            line-height: 1.55;
            color: #1e293b;
            white-space: pre-line;
            word-break: break-word;
        }
        .wa-tpl-var-chip {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-size: 0.82em;
            font-weight: 600;
            color: #0369a1;
            background: #e0f2fe;
            padding: 0.04rem 0.35rem;
            border-radius: 4px;
        }
    </style>
@endpush

@section('content')
    @php
        $waInboxCh = $waInboxCh ?? request()->route('channel') ?? 'whatsapp';
        $socialInboxChannel = $socialInboxChannel ?? $waInboxCh;
    @endphp
    <div class="main-content social-inbox-page social-inbox-page--{{ $socialInboxChannel }}">
        <div class="container-fluid">
            <div class="page-title-wrap mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h2 class="page-title d-flex gap-3 align-items-center">
                    <a href="{{ route('admin.whatsapp.conversations.index', ['channel' => request()->route('channel') ?? 'whatsapp', 'tab' => 'chats']) }}" class="btn btn-sm btn--secondary">
                        <span class="material-icons">arrow_back</span>
                    </a>
                    <span class="material-icons">chat</span>
                    {{ translate('Chat') }}: {{ $phone }}
                </h2>
                @if($bookingLink ?? null)
                    <a href="{{ $bookingLink }}" class="btn btn--primary" target="_blank">
                        <span class="material-icons">event_note</span>
                        {{ translate('View Booking') }}
                    </a>
                @endif
            </div>

            @php
                $waMeta = $chatMetaPayload ?? [];
                $curSt = $waMeta['chat_status'] ?? null;
            @endphp
            @if(!empty($waMeta['chat_statuses_all']))
                <div class="card card-body mb-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label small text-muted mb-1">{{ translate('whatsapp_chat_status') }}</label>
                            @can('whatsapp_chat_reply')
                                <form method="post" action="{{ route('admin.whatsapp.conversations.thread-status', ['channel' => $waInboxCh]) }}" class="d-flex flex-wrap gap-2 align-items-center">
                                    @csrf
                                    <input type="hidden" name="phone" value="{{ e($phone) }}">
                                    <select name="whatsapp_chat_status_id" class="form-select form-select-sm js-select" style="max-width: 14rem;">
                                        @php
                                            $applied = $waMeta['chat_status_applied_id'] ?? null;
                                            $selId = $applied !== null ? $applied : ($curSt['id'] ?? null);
                                        @endphp
                                        @foreach($waMeta['chat_statuses_all'] as $st)
                                            <option value="{{ $st['id'] }}" @selected((int) $selId === (int) $st['id'])>{{ $st['name'] }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-sm btn--primary">{{ translate('update') }}</button>
                                </form>
                            @else
                                <div>
                                    <span class="badge {{ ($curSt['bucket'] ?? 'open') === 'closed' ? 'bg-secondary' : 'bg-success' }}">{{ $curSt['name'] ?? '—' }}</span>
                                </div>
                            @endcan
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small text-muted mb-1">{{ translate('whatsapp_chat_tags_label') }}</label>
                            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                                <div class="d-flex flex-wrap gap-2 flex-grow-1 align-items-center">
                                    @php
                                        $waMetaChatTags = $waMeta['chat_tags'] ?? [];
                                    @endphp
                                    @forelse($waMetaChatTags as $tg)
                                        @php
                                            $tc = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($tg['color'] ?? '')) ? $tg['color'] : '#6c757d';
                                        @endphp
                                        <span class="badge fz-12 py-1 px-2" style="background: {{ e($tc) }}; color: #fff;">{{ e($tg['name'] ?? '') }}</span>
                                    @empty
                                        <span class="text-muted small">—</span>
                                    @endforelse
                                </div>
                                @can('whatsapp_chat_manage_tags')
                                    @if(!empty($waMeta['chat_tags_all']))
                                        <div class="flex-shrink-0 wa-manage-tags-wrap position-relative">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    data-bs-toggle="collapse"
                                                    data-bs-target="#wa-standalone-manage-tags"
                                                    aria-expanded="false"
                                                    aria-controls="wa-standalone-manage-tags">{{ translate('whatsapp_manage_tags') }}</button>
                                            <div class="collapse position-absolute end-0 mt-1 p-2 border rounded bg-white shadow-sm"
                                                 id="wa-standalone-manage-tags"
                                                 style="z-index: 40; min-width: 260px; max-height: 320px;">
                                                <form method="post" action="{{ route('admin.whatsapp.conversations.thread-tags', ['channel' => $waInboxCh]) }}">
                                                    @csrf
                                                    <input type="hidden" name="phone" value="{{ e($phone) }}">
                                                    <div class="form-label small mb-1">{{ translate('whatsapp_manage_tags') }}</div>
                                                    <div class="d-flex flex-column gap-1 border rounded p-2 bg-light" style="max-height: 220px; overflow-y: auto;">
                                                        @php
                                                            $have = collect($waMeta['chat_tags'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
                                                        @endphp
                                                        @foreach($waMeta['chat_tags_all'] as $opt)
                                                            @php
                                                                $oid = (int) ($opt['id'] ?? 0);
                                                            @endphp
                                                            <div class="form-check mb-0">
                                                                <input class="form-check-input"
                                                                       type="checkbox"
                                                                       name="tag_ids[]"
                                                                       id="wa-st-tag-{{ $oid }}"
                                                                       value="{{ $oid }}"
                                                                       @checked(in_array($oid, $have, true))>
                                                                <label class="form-check-label small" for="wa-st-tag-{{ $oid }}">{{ $opt['name'] }}</label>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    <div class="d-flex justify-content-end gap-2 mt-2">
                                                        <button type="button"
                                                                class="btn btn-sm btn-outline-secondary"
                                                                data-bs-toggle="collapse"
                                                                data-bs-target="#wa-standalone-manage-tags">{{ translate('Cancel') }}</button>
                                                        <button type="submit" class="btn btn-sm btn--primary">{{ translate('save') }}</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    @endif
                                @endcan
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            @if($conversationState ?? null)
                <div class="card card-body mb-3">
                    <strong>{{ translate('Status') }}:</strong>
                    {{ $conversationState->active_module ?? '—' }} · {{ $conversationState->current_step ?? '—' }}
                    @if($conversationState->after_hours ?? false)
                        <span class="badge bg-warning">{{ translate('After hours') }}</span>
                    @endif
                </div>
            @endif

            @php
                $waPreviewById = [];
                foreach ($messages as $_m) {
                    if (!empty($_m->wa_message_id)) {
                        $waPreviewById[$_m->wa_message_id] = \Illuminate\Support\Str::limit((string) ($_m->message_text ?? ''), 160);
                    }
                }
            @endphp
            <div class="row">
                <div class="col-lg-8">
                    <div class="card card-body">
                        <div class="chat-messages wa-chat-standalone-messages mb-3">
                            <div class="wa-chat-messages-inner">
                            @foreach($messages as $msg)
                                @php
                                    $isOut = strtoupper($msg->direction ?? '') === 'OUT';
                                    $st = strtolower((string) ($msg->status ?? ''));
                                    $waMid = trim((string) ($msg->wa_message_id ?? ''));
                                    $rx = is_array($msg->reactions ?? null) ? $msg->reactions : [];
                                    $replyPrev = !empty($msg->reply_to_wa_message_id) ? ($waPreviewById[$msg->reply_to_wa_message_id] ?? null) : null;
                                    $waCopyPlain = (string) ($msg->message_text ?? $msg->body ?? '');
                                    $waCopyB64 = $waCopyPlain !== '' ? base64_encode($waCopyPlain) : '';
                                    $waCanThread = auth()->check() && auth()->user()->can('whatsapp_chat_reply');
                                    $waShowReplyBtn = $waCanThread && $waMid !== '';
                                    $waShowCopyBtn = $waCopyPlain !== '';
                                    $waShowForwardBtn = $waCanThread && $waMid !== '' && $waCopyPlain !== '';
                                    $waShowReactBtns = $waCanThread && $waMid !== '' && !$isOut;
                                    $hasReactStrip = $waShowReactBtns;
                                    $hasBottomStrip = $waShowReplyBtn || $waShowCopyBtn || $waShowForwardBtn;
                                @endphp
                                <div class="mb-3 d-flex flex-column wa-msg-row {{ $isOut ? 'wa-msg-row--out align-items-end' : 'wa-msg-row--in align-items-start' }}"
                                     data-wa-message-id="{{ e($waMid) }}"
                                     data-msg-direction="{{ $isOut ? 'out' : 'in' }}">
                                    @if($hasReactStrip)
                                        <div class="wa-msg-react-strip {{ $isOut ? 'wa-msg-react-strip--out' : 'wa-msg-react-strip--in' }}">
                                            @foreach(['👍','❤️','😂','😮','😢','🙏'] as $em)
                                                <button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-chat-send-reaction"
                                                        data-wa-mid="{{ e($waMid) }}" data-emoji="{{ $em }}" title="{{ translate('WhatsApp_react') }}">{{ $em }}</button>
                                            @endforeach
                                        </div>
                                    @endif
                                    <div class="wa-msg-bubble rounded px-3 py-2 {{ $isOut ? 'bg-primary text-white' : 'bg-light' }}">
                                        @if(!empty($replyPrev))
                                            @php
                                                $qSnippet = 'wa-reply-quote-snippet fz-11 mb-2 mt-1 px-2 py-1 rounded-1 text-start' . ($isOut ? ' wa-reply-quote-snippet--out-hover' : '');
                                            @endphp
                                            @if(!empty($msg->reply_to_wa_message_id))
                                                <button type="button"
                                                        class="wa-reply-preview-jump {{ $qSnippet }}"
                                                        data-jump-wa-mid="{{ e($msg->reply_to_wa_message_id) }}"
                                                        title="{{ translate('WhatsApp_go_to_replied_message') }}">{{ e($replyPrev) }}</button>
                                            @else
                                                <div class="{{ $qSnippet }}">{{ e($replyPrev) }}</div>
                                            @endif
                                        @endif
                                        @php
                                            $mtShow = strtoupper((string) ($msg->message_type ?? 'TEXT'));
                                            $txtShow = (string) ($msg->message_text ?? $msg->body ?? '');
                                        @endphp
                                        @if($mtShow === 'TEMPLATE' && str_contains($txtShow, "\n\n"))
                                            @php
                                                $parts = explode("\n\n", $txtShow, 2);
                                                $tplTitle = trim((string) ($parts[0] ?? ''));
                                                $tplRest = trim((string) ($parts[1] ?? ''));
                                            @endphp
                                            <div class="fw-semibold small">{{ e($tplTitle) }}</div>
                                            @if($tplRest !== '')
                                                <div class="mt-2 small" style="white-space:pre-wrap;">{!! nl2br(e($tplRest)) !!}</div>
                                            @endif
                                        @else
                                            <div class="mt-1">{!! nl2br(e($txtShow)) !!}</div>
                                        @endif
                                        @if(!empty($rx['customer']) || !empty($rx['agent']))
                                            <div class="fz-11 mt-2 pt-1 wa-msg-reactions" style="opacity:0.92;border-top:1px solid {{ $isOut ? 'rgba(255,255,255,0.25)' : 'rgba(0,0,0,0.08)' }}">
                                                @if(!empty($rx['customer']))
                                                    <span class="me-2" title="Customer">👤 {{ $rx['customer'] }}</span>
                                                @endif
                                                @if(!empty($rx['agent']))
                                                    <span title="You">✓ {{ $rx['agent'] }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                    @php
                                        $staffMetaLine = ($msg->direction ?? 'IN')
                                            .' · '.($msg->message_type ?? 'TEXT')
                                            .' · '.\Modules\WhatsAppModule\Support\WhatsAppMessageTime::formatBlade($msg->created_at);
                                        if ($isOut && $st !== '') {
                                            $staffMetaLine .= ' · '.ucfirst($st);
                                        }
                                    @endphp
                                    <div class="wa-msg-staff-note text-start">
                                        <div class="wa-msg-staff-note__label">{{ translate('WhatsApp_chat_staff_note_heading') }}</div>
                                        <div class="text-break">{{ $staffMetaLine }}</div>
                                        @if($isOut && $waMid === '' && $st !== 'failed')
                                            <div class="mt-1 text-warning">{{ translate('WhatsApp_out_not_sent_to_user') }}</div>
                                        @endif
                                        @if($isOut && $st === 'failed' && !empty($msg->status_detail))
                                            <div class="mt-1 text-danger text-break">{{ e($msg->status_detail) }}</div>
                                        @endif
                                    </div>
                                    @if($hasBottomStrip)
                                        <div class="wa-msg-bottom-strip {{ $isOut ? 'wa-msg-bottom-strip--out' : 'wa-msg-bottom-strip--in' }}">
                                            @if($waShowReplyBtn)
                                                <button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-chat-action-reply"
                                                        data-wa-mid="{{ e($waMid) }}"
                                                        data-preview="{{ e(\Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) ($msg->message_text ?? '')), 140)) }}"
                                                        title="{{ translate('Reply') }}">
                                                    <span class="material-icons" aria-hidden="true">reply</span>
                                                </button>
                                            @endif
                                            @if($waShowCopyBtn)
                                                <button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-chat-action-copy"
                                                        data-copy-b64="{{ e($waCopyB64) }}"
                                                        title="{{ translate('WhatsApp_copy') }}">
                                                    <span class="material-icons" aria-hidden="true">content_copy</span>
                                                </button>
                                            @endif
                                            @if($waShowForwardBtn)
                                                <button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-chat-action-forward"
                                                        data-copy-b64="{{ e($waCopyB64) }}"
                                                        title="{{ translate('WhatsApp_forward') }}">
                                                    <span class="material-icons" aria-hidden="true">forward</span>
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                            @if($messages->isEmpty())
                                <p class="text-muted text-center py-4">{{ translate('No messages yet') }}</p>
                            @endif
                            </div>
                        </div>

                        @can('whatsapp_chat_reply')
                            <div class="border-top pt-3">
                                <div id="wa-session-window-banner" class="alert alert-warning py-2 px-3 mb-2 d-none small" role="status"></div>
                                <div id="wa-waba-template-panel" class="mb-2 d-none">
                                    @include('whatsappmodule::admin.conversations._waba_template_picker')
                                </div>
                                <div id="wa-reply-session-open-block-chat">
                                <div id="wa-conv-tpl-wrap-chat" class="mb-2 wa-conv-tpl-row d-none">
                                    <div id="wa-conv-tpl-chips-chat" class="d-flex flex-wrap align-items-center gap-1"></div>
                                </div>
                                <form action="{{ route('admin.whatsapp.conversations.reply', ['channel' => $waInboxCh]) }}" method="POST" id="wa-chat-standalone-reply-form" class="d-flex flex-column">
                                    @csrf
                                    <input type="hidden" name="phone" value="{{ $phone }}">
                                    <input type="hidden" name="reply_to_wa_message_id" id="wa-chat-reply-to-wa-id" value="">
                                    <div id="wa-chat-reply-quote-bar" class="mb-2 d-none small border-start border-3 border-primary ps-2 py-1 bg-light rounded-end">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <div class="min-w-0 flex-grow-1">
                                                <div class="text-muted fz-11">{{ translate('WhatsApp_replying_to') }}</div>
                                                <div id="wa-chat-reply-quote-text" class="text-break"></div>
                                            </div>
                                            <button type="button" class="btn-close btn-sm flex-shrink-0 mt-0" id="wa-chat-reply-quote-clear" aria-label="{{ translate('close') }}"></button>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2 align-items-end flex-wrap">
                                        <div class="flex-grow-1 position-relative" style="min-width: 200px;">
                                            <div id="wa-tpl-suggest-chat" class="wa-tpl-suggest d-none" role="listbox" aria-label="{{ translate('WhatsApp_quick_reply_suggestions') }}"></div>
                                            <textarea name="body" id="wa-chat-standalone-body" class="form-control" rows="2" required
                                                      autocomplete="off"
                                                      placeholder="{{ translate('Type your reply...') }}"></textarea>
                                        </div>
                                        <button type="button" id="wa-open-template-picker-btn" class="btn wa-tp-open-btn" title="Send an approved Meta template">
                                            <span class="material-icons" aria-hidden="true">article</span>
                                            <span class="d-none d-sm-inline">Template</span>
                                        </button>
                                        <button type="submit" class="btn btn--primary flex-shrink-0">
                                            <span class="material-icons">send</span>
                                            {{ translate('Send') }}
                                        </button>
                                    </div>
                                </form>
                                </div>
                            </div>
                        @endcan
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card card-body">
                        <h5 class="mb-3">{{ translate('Chat info') }}</h5>
                        <ul class="list-unstyled mb-0">
                            <li class="mb-2"><strong>{{ translate('Phone') }}:</strong> {{ $phone }}</li>
                            @if($conversationState ?? null)
                                <li class="mb-2"><strong>{{ translate('Module') }}:</strong> {{ $conversationState->active_module ?? '—' }}</li>
                                <li class="mb-2"><strong>{{ translate('Step') }}:</strong> {{ $conversationState->current_step ?? '—' }}</li>
                            @endif
                        </ul>
                        @can('whatsapp_chat_delete')
                            <form action="{{ route('admin.whatsapp.conversations.delete-history', ['channel' => $waInboxCh]) }}" method="POST" class="mt-3"
                                  data-confirm-message={{ json_encode(translate('delete_chat') . '? ' . translate('are_you_sure')) }}>
                                @csrf
                                <input type="hidden" name="phone" value="{{ $phone }}">
                                <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                    {{ translate('delete_chat') }}
                                </button>
                            </form>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
        @can('whatsapp_chat_reply')
            <div class="modal fade" id="wa-waba-template-preview-modal" tabindex="-1" aria-labelledby="wa-tpl-modal-name" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 560px;">
                    <div class="modal-content border-0 shadow-lg" style="border-radius: 14px; overflow: hidden;">
                        <div class="modal-header border-bottom bg-light py-3">
                            <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                                <h5 class="modal-title mb-0 text-break" id="wa-tpl-modal-name" style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.95rem; font-weight: 700; color: #0f3d5e;"></h5>
                                <span id="wa-tpl-modal-meta" style="font-size: 0.72rem; font-weight: 600; color: #475569; background: rgba(15, 61, 94, 0.08); padding: 0.14rem 0.55rem; border-radius: 999px;"></span>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"></button>
                        </div>
                        <div class="modal-body p-3">
                            <div class="wa-tpl-modal-canvas">
                                <div id="wa-tpl-modal-body-bubble" class="wa-tpl-modal-bubble"></div>
                            </div>
                            <div id="wa-tpl-modal-vars-bar" class="mt-3 small text-muted"></div>
                        </div>
                        <div class="modal-footer border-top bg-light py-2 d-flex justify-content-between align-items-center">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">{{ translate('close') }}</button>
                            <button type="button" class="btn btn-sm btn--primary d-inline-flex align-items-center gap-1" id="wa-tpl-modal-use-btn">
                                <span class="material-icons" style="font-size: 16px;">check_circle</span>
                                <span>Use this template</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal fade" id="wa-forward-modal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{{ translate('WhatsApp_forward_message') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label small text-muted mb-1" for="wa-forward-modal-search">{{ translate('Search here') }}</label>
                            <input type="search"
                                   class="form-control"
                                   id="wa-forward-modal-search"
                                   placeholder="{{ translate('WhatsApp_forward_search_placeholder') }}"
                                   autocomplete="off">
                            <div id="wa-forward-modal-list"
                                 class="list-group list-group-flush mt-2 border rounded"
                                 style="max-height: 360px; overflow-y: auto;"></div>
                        </div>
                        <div class="modal-footer flex-column align-items-stretch gap-2">
                            <div id="wa-forward-modal-selected-count" class="small text-muted text-center"></div>
                            <button type="button"
                                    class="btn btn-primary w-100"
                                    id="wa-forward-modal-send"
                                    disabled>{{ translate('WhatsApp_forward_send') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        @endcan
    </div>
@endsection

@php
    $waQuickTplPayloadChat = isset($conversationQuickTemplates)
        ? $conversationQuickTemplates->map(static fn ($t) => [
            'id' => $t->id,
            'title' => $t->title,
            'body' => $t->body,
        ])->values()->all()
        : [];
@endphp

@push('script')
    <script src="{{ asset('assets/whatsapp-module/js/wa-template-vars-autofill.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-template-vars-autofill.js')) ?: 1 }}"></script>
    <script src="{{ asset('assets/whatsapp-module/js/wa-template-picker.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-template-picker.js')) ?: 1 }}"></script>
    <script src="{{ asset('assets/whatsapp-module/js/wa-phone-display.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-phone-display.js')) ?: 1 }}"></script>
    <script>
        (function () {
            var cm = document.querySelector('.wa-chat-standalone-messages');
            if (!cm) return;
            requestAnimationFrame(function () {
                cm.scrollTop = cm.scrollHeight;
            });
        })();
        (function () {
            var waConvTemplates = @json($waQuickTplPayloadChat);
            var waAgentName = @json($waAgentDisplayNameForTemplates ?? '');
            var waCustomerName = @json($waCustomerNameForTemplates ?? '');
            var waTplSuggestMax = 10;
            var waTplChipMax = 5;
            var waTplSuggestSelected = -1;
            var waTplSuggestMatches = [];
            var wrap = document.getElementById('wa-conv-tpl-wrap-chat');
            var ta = document.getElementById('wa-chat-standalone-body');
            var reactionUrl = @json(route('admin.whatsapp.conversations.reaction', ['channel' => $waInboxCh]));
            var replyUrl = @json(route('admin.whatsapp.conversations.reply', ['channel' => $waInboxCh]));
            var activeChatsForForwardUrl = @json(route('admin.whatsapp.conversations.active-chats-forward', ['channel' => $waInboxCh]));
            var wabaTemplatesUrl = @json(route('admin.whatsapp.conversations.chat.waba-templates', ['channel' => $waInboxCh]));
            var sendTemplateUrl = @json(route('admin.whatsapp.conversations.chat.send-template', ['channel' => $waInboxCh]));
            var strSessionBanner = @json(translate('whatsapp_session_window_banner'));
            var strSessionTextareaPh = @json(translate('whatsapp_session_window_textarea_placeholder'));
            var strTplLoadFailed = @json(translate('whatsapp_waba_templates_load_failed'));
            var strTplSentOk = @json(translate('whatsapp_template_sent_ok'));
            var strTplSentFail = @json(translate('whatsapp_template_send_failed'));
            var strPlaceholderN = @json(translate('whatsapp_session_window_placeholder_n'));
            var strTplHeaderVars = @json(translate('whatsapp_template_section_header_vars'));
            var strTplBodyVars = @json(translate('whatsapp_template_section_body_vars'));
            var strTplMediaUrlLabel = @json(translate('whatsapp_template_header_media_url_label'));
            var strSelectTpl = @json(translate('whatsapp_session_window_select_template'));
            var waSessionWindowOpen = true;
            var waWabaTemplatesList = null;
            var waWabaTemplatesLoading = false;
            var waInitialMw = @json($messagingWindow ?? ['session_open' => true]);
            var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            var chatPhone = @json($phone);
            var strCopied = @json(translate('WhatsApp_copied'));
            var strForwardPrefix = @json(translate('WhatsApp_forward_prefix'));
            var strForwardSent = @json(translate('WhatsApp_forward_sent'));
            var strForwardSentMultiple = @json(translate('WhatsApp_forward_sent_multiple'));
            var strForwardSelectedCount = @json(translate('WhatsApp_forward_selected_count'));
            var strNoResults = @json(translate('No results'));
            var waForwardPayloadB64 = '';
            var waForwardChatsCache = [];
            var waForwardSelectedPhones = Object.create(null);

            function escapeHtml(s) {
                return String(s || '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function waTemplateSelectValue(t) {
                return (t.name || '') + '|' + (t.language || '');
            }

            function waParseTemplateRaw(raw) {
                raw = String(raw || '').trim();
                if (!raw || raw === strSelectTpl) {
                    return { name: '', lang: '' };
                }
                var tab = raw.indexOf('\t');
                if (tab !== -1) {
                    return { name: raw.slice(0, tab).trim(), lang: raw.slice(tab + 1).trim() };
                }
                var pipe = raw.indexOf('|');
                if (pipe !== -1) {
                    return { name: raw.slice(0, pipe).trim(), lang: raw.slice(pipe + 1).trim() };
                }
                var labeled = raw.match(/^(.*) \(([^)]+)\)$/);
                if (labeled) {
                    return { name: labeled[1].trim(), lang: labeled[2].trim() };
                }
                return { name: raw, lang: '' };
            }

            function waFindWabaTemplate(name, lang) {
                name = String(name || '').trim();
                lang = String(lang || '').trim();
                if (!name || !waWabaTemplatesList || !waWabaTemplatesList.length) {
                    return null;
                }
                var exact = null;
                var byName = [];
                waWabaTemplatesList.forEach(function (t) {
                    if ((t.name || '') !== name) {
                        return;
                    }
                    byName.push(t);
                    if ((t.language || '') === lang) {
                        exact = t;
                    }
                });
                if (exact) {
                    return exact;
                }
                if (!lang && byName.length === 1) {
                    return byName[0];
                }
                return null;
            }

            function waRememberActiveWabaTemplate(sel, tpl) {
                if (!sel) {
                    return;
                }
                if (!tpl) {
                    sel.removeAttribute('data-wa-active-tpl-name');
                    sel.removeAttribute('data-wa-active-tpl-lang');
                    return;
                }
                sel.setAttribute('data-wa-active-tpl-name', tpl.name || '');
                sel.setAttribute('data-wa-active-tpl-lang', tpl.language || '');
            }

            function waWabaTemplateSelectRawValue(sel) {
                if (!sel) {
                    return '';
                }
                var nativeVal = String(sel.value || '');
                if (typeof jQuery !== 'undefined' && jQuery.fn && jQuery.fn.select2 && jQuery(sel).data('select2')) {
                    var picked = jQuery(sel).val();
                    if (Array.isArray(picked)) {
                        picked = picked.length ? picked[0] : '';
                    }
                    var jqVal = picked == null ? '' : String(picked);
                    return jqVal || nativeVal;
                }
                return nativeVal;
            }

            function waTemplateParamCountFromDom(prefix) {
                var n = 0;
                while (document.getElementById(prefix + (n + 1))) {
                    n++;
                }
                return n;
            }

            function waSyntheticWabaTemplate(name, lang) {
                name = String(name || '').trim();
                if (!name || name === strSelectTpl) {
                    return null;
                }
                var host = document.getElementById('wa-waba-template-params');
                if (!host || !host.children.length) {
                    return null;
                }
                return {
                    name: name,
                    language: String(lang || '').trim() || 'en',
                    header_text_placeholder_count: waTemplateParamCountFromDom('wa-waba-hdr-param-'),
                    body_placeholder_count: waTemplateParamCountFromDom('wa-waba-body-param-'),
                    header_named_param_names: [],
                    body_named_param_names: [],
                };
            }

            function waResolveWabaTemplateForSend(sel) {
                if (window.WaInboxTemplatePicker) {
                    var picked = window.WaInboxTemplatePicker.getSelected();
                    if (picked) {
                        return picked;
                    }
                }
                var candidates = [];
                function pushCandidate(name, lang) {
                    name = String(name || '').trim();
                    lang = String(lang || '').trim();
                    if (!name || name === strSelectTpl) {
                        return;
                    }
                    candidates.push({ name: name, lang: lang });
                }
                var parsed = waParseTemplateRaw(waWabaTemplateSelectRawValue(sel));
                pushCandidate(parsed.name, parsed.lang);
                if (sel && sel.selectedIndex > 0) {
                    var opt = sel.options[sel.selectedIndex];
                    if (opt) {
                        pushCandidate(opt.getAttribute('data-wa-tpl-name'), opt.getAttribute('data-wa-tpl-language'));
                    }
                }
                var renderedParsed = { name: '', lang: '' };
                var rendered = document.querySelector('#wa-waba-template-panel .select2-selection__rendered');
                if (rendered) {
                    renderedParsed = waParseTemplateRaw(String(rendered.textContent || '').replace(/\s+/g, ' ').trim());
                    pushCandidate(renderedParsed.name, renderedParsed.lang);
                }
                if (sel && (!rendered || (renderedParsed.name && renderedParsed.lang))) {
                    pushCandidate(sel.getAttribute('data-wa-active-tpl-name'), sel.getAttribute('data-wa-active-tpl-lang'));
                }
                var i;
                for (i = 0; i < candidates.length; i++) {
                    var found = waFindWabaTemplate(candidates[i].name, candidates[i].lang);
                    if (found) {
                        return found;
                    }
                }
                var labeled = null;
                for (i = 0; i < candidates.length; i++) {
                    if (candidates[i].lang) {
                        labeled = candidates[i];
                    }
                }
                var pick = labeled || (candidates.length ? candidates[candidates.length - 1] : null);
                return pick ? waSyntheticWabaTemplate(pick.name, pick.lang) : null;
            }

            function waDestroyWabaTemplateSelect2() {
                var sel = document.getElementById('wa-waba-template-select');
                if (!sel || typeof jQuery === 'undefined' || !jQuery.fn || !jQuery.fn.select2) {
                    return;
                }
                var $s = jQuery(sel);
                if ($s.data('select2') && $s.hasClass('select2-hidden-accessible')) {
                    try {
                        $s.select2('destroy');
                    } catch (e) { /* ignore */ }
                }
            }

            function waRenderTemplateBubbleText(container, text) {
                container.textContent = '';
                var re = new RegExp('(\\u007B\\u007B[^\\u007D]+\\u007D\\u007D)', 'g');
                var parts = String(text || '').split(re);
                parts.forEach(function (part) {
                    if (!part) {
                        return;
                    }
                    if (part.indexOf('\u007B\u007B') === 0 && part.slice(-2) === '\u007D\u007D') {
                        var chip = document.createElement('span');
                        chip.className = 'wa-tpl-var-chip';
                        chip.textContent = part;
                        container.appendChild(chip);
                    } else {
                        container.appendChild(document.createTextNode(part));
                    }
                });
            }

            function waOpenWabaTemplatePreviewModal(tplValue, fallbackMeta) {
                var modalEl = document.getElementById('wa-waba-template-preview-modal');
                if (!modalEl) {
                    return;
                }
                var sel = document.getElementById('wa-waba-template-select');
                if (sel && typeof jQuery !== 'undefined' && jQuery.fn && jQuery.fn.select2 && jQuery(sel).data('select2')) {
                    try {
                        jQuery(sel).select2('close');
                    } catch (e) { /* ignore */ }
                }
                var parsed = waParseTemplateRaw(tplValue);
                var tpl = waFindWabaTemplate(parsed.name, parsed.lang);
                var name = (tpl && tpl.name) || (fallbackMeta && fallbackMeta.name) || parsed.name || '';
                var lang = (tpl && tpl.language) || (fallbackMeta && fallbackMeta.lang) || parsed.lang || '';
                var cat = (tpl && tpl.category) || (fallbackMeta && fallbackMeta.cat) || '';
                var fullText = (tpl && (tpl.preview || tpl.body_text)) || (fallbackMeta && fallbackMeta.previewFull) || '';
                fullText = String(fullText || '').trim();

                var nameEl = document.getElementById('wa-tpl-modal-name');
                var metaEl = document.getElementById('wa-tpl-modal-meta');
                var bubbleEl = document.getElementById('wa-tpl-modal-body-bubble');
                var varsEl = document.getElementById('wa-tpl-modal-vars-bar');
                var useBtn = document.getElementById('wa-tpl-modal-use-btn');

                if (nameEl) {
                    nameEl.textContent = name;
                }
                if (metaEl) {
                    var metaStr = [lang, cat].filter(Boolean).join(' · ');
                    metaEl.textContent = metaStr;
                    metaEl.classList.toggle('d-none', !metaStr);
                }
                if (bubbleEl) {
                    waRenderTemplateBubbleText(bubbleEl, fullText || '(No message preview available)');
                }
                if (varsEl) {
                    var varNames = [];
                    if (tpl) {
                        var htc = parseInt(tpl.header_text_placeholder_count, 10) || 0;
                        if (htc === 0 && tpl.header_named_param_names && tpl.header_named_param_names.length) {
                            htc = tpl.header_named_param_names.length;
                        }
                        for (var hi = 1; hi <= htc; hi++) {
                            var hv = (tpl.header_text_parameter_format === 'named' && tpl.header_named_param_names && tpl.header_named_param_names[hi - 1])
                                ? waMetaTplVarBraces(tpl.header_named_param_names[hi - 1])
                                : waMetaTplVarBraces(hi);
                            varNames.push(hv);
                        }
                        var bpc = parseInt(tpl.body_placeholder_count, 10) || 0;
                        if (bpc === 0 && tpl.body_named_param_names && tpl.body_named_param_names.length) {
                            bpc = tpl.body_named_param_names.length;
                        }
                        for (var bi = 1; bi <= bpc; bi++) {
                            var bv = (tpl.body_parameter_format === 'named' && tpl.body_named_param_names && tpl.body_named_param_names[bi - 1])
                                ? waMetaTplVarBraces(tpl.body_named_param_names[bi - 1])
                                : waMetaTplVarBraces(bi);
                            varNames.push(bv);
                        }
                        if (tpl.header_media_format) {
                            varNames.unshift('[' + tpl.header_media_format + ' header]');
                        }
                    }
                    if (varNames.length) {
                        varsEl.textContent = 'Variables (' + varNames.length + '): ' + varNames.join(', ');
                    } else {
                        varsEl.textContent = 'No variables required';
                    }
                }
                if (useBtn) {
                    useBtn.setAttribute('data-wa-tpl-value', tplValue || '');
                    useBtn.onclick = function () {
                        var val = useBtn.getAttribute('data-wa-tpl-value') || '';
                        if (sel && val) {
                            if (typeof jQuery !== 'undefined' && jQuery.fn && jQuery.fn.select2 && jQuery(sel).data('select2')) {
                                jQuery(sel).val(val).trigger('change');
                            } else {
                                sel.value = val;
                                waRebuildWabaTemplateFields();
                            }
                        }
                        if (window.bootstrap && bootstrap.Modal) {
                            var inst = bootstrap.Modal.getInstance(modalEl);
                            if (inst) {
                                inst.hide();
                            }
                        }
                    };
                }
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            }

            function waInitWabaTemplateSelect2() {
                var sel = document.getElementById('wa-waba-template-select');
                if (!sel || typeof jQuery === 'undefined' || !jQuery.fn || !jQuery.fn.select2) {
                    return;
                }
                waDestroyWabaTemplateSelect2();
                var $s = jQuery(sel);
                $s.select2({
                    width: '100%',
                    dropdownParent: jQuery('body'),
                    dropdownCssClass: 'select2-wa-session-tpl-dd',
                    placeholder: strSelectTpl,
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    matcher: function (params, data) {
                        if (jQuery.trim(params.term) === '') {
                            return data;
                        }
                        if (!data.id) {
                            return null;
                        }
                        var tokens = params.term.toLowerCase().trim().split(/\s+/).filter(Boolean);
                        var txt = String(data.text || '').toLowerCase();
                        var name = '';
                        var lang = '';
                        var cat = '';
                        var preview = '';
                        if (data.element) {
                            name = String(data.element.getAttribute('data-wa-tpl-name') || '').toLowerCase();
                            lang = String(data.element.getAttribute('data-wa-tpl-language') || '').toLowerCase();
                            cat = String(data.element.getAttribute('data-wa-tpl-category') || '').toLowerCase();
                            preview = String(data.element.getAttribute('data-wa-tpl-preview') || '').toLowerCase();
                        }
                        var haystack = [txt, name, lang, cat, preview].join(' ');
                        for (var i = 0; i < tokens.length; i++) {
                            if (haystack.indexOf(tokens[i]) === -1) {
                                return null;
                            }
                        }
                        return data;
                    },
                    templateResult: function (state) {
                        if (!state.id) {
                            return state.text;
                        }
                        var el = state.element;
                        var name = el ? String(el.getAttribute('data-wa-tpl-name') || '').trim() : '';
                        var lang = el ? String(el.getAttribute('data-wa-tpl-language') || '').trim() : '';
                        var cat = el ? String(el.getAttribute('data-wa-tpl-category') || '').trim() : '';
                        var preview = el ? String(el.getAttribute('data-wa-tpl-preview') || '').trim() : '';
                        var previewFull = el ? String(el.getAttribute('data-wa-tpl-preview-full') || preview).trim() : preview;
                        var line2 = [lang, cat].filter(function (x) { return x; }).join(' · ');
                        var $wrap = jQuery('<div class="wa-session-tpl-opt"></div>');
                        var $head = jQuery('<div class="d-flex align-items-center justify-content-between gap-2"></div>');
                        var $left = jQuery('<div class="d-flex flex-wrap align-items-center gap-2 min-w-0"></div>');
                        $left.append(jQuery('<span class="wa-session-tpl-title"></span>').text(name || state.text));
                        if (line2) {
                            $left.append(jQuery('<span class="wa-session-tpl-meta flex-shrink-0"></span>').text(line2));
                        }
                        $head.append($left);
                        if (previewFull) {
                            var $btn = jQuery('<button type="button" class="wa-session-tpl-fullview-btn"><span class="material-icons" style="font-size:14px;">visibility</span><span>Full view</span></button>');
                            $btn.on('mousedown mouseup', function (e) {
                                e.preventDefault();
                                e.stopPropagation();
                            });
                            $btn.on('click', function (e) {
                                e.preventDefault();
                                e.stopPropagation();
                                waOpenWabaTemplatePreviewModal(state.id, {
                                    name: name,
                                    lang: lang,
                                    cat: cat,
                                    previewFull: previewFull,
                                });
                            });
                            $head.append($btn);
                        }
                        $wrap.append($head);
                        if (preview) {
                            $wrap.append(jQuery('<div class="wa-session-tpl-preview"></div>').text(preview));
                        }
                        return $wrap;
                    },
                    templateSelection: function (state) {
                        if (!state.id) {
                            return state.text;
                        }
                        var el = state.element;
                        var name = el ? String(el.getAttribute('data-wa-tpl-name') || '').trim() : '';
                        var lang = el ? String(el.getAttribute('data-wa-tpl-language') || '').trim() : '';
                        if (name && lang) {
                            var $selWrap = jQuery('<span class="d-inline-flex align-items-center"></span>');
                            $selWrap.append(jQuery('<span class="wa-session-tpl-sel-name"></span>').text(name));
                            $selWrap.append(document.createTextNode(' '));
                            $selWrap.append(jQuery('<span class="wa-session-tpl-sel-lang"></span>').text('(' + lang + ')'));
                            return $selWrap;
                        }
                        return name || state.text;
                    },
                });
                $s.off('select2:open.waWabaTplDd')
                    .on('select2:open.waWabaTplDd', function () {
                        requestAnimationFrame(function () {
                            var $dd = jQuery('body > .select2-container--open .select2-dropdown.select2-wa-session-tpl-dd');
                            if ($dd.length) {
                                var panelEl = document.getElementById('wa-waba-template-panel');
                                var ddRect = $dd[0].getBoundingClientRect();
                                var panelW = panelEl ? panelEl.getBoundingClientRect().width : 0;
                                var maxW = Math.max(280, window.innerWidth - ddRect.left - 16);
                                var targetW = Math.min(Math.max(panelW, ddRect.width, 720), 900, maxW);
                                $dd[0].style.setProperty('--wa-tpl-dd-w', Math.round(targetW) + 'px');
                            }
                            var $search = $dd.find('.select2-search--dropdown .select2-search__field');
                            if ($search.length) {
                                $search.attr('placeholder', 'Search by template name or message...');
                                $search.trigger('focus');
                            }
                        });
                    });
            }

            function waMetaTplVarBraces(inner) {
                return '\u007B\u007B' + String(inner) + '\u007D\u007D';
            }

            function waRebuildWabaTemplateFields() {
                var sel = document.getElementById('wa-waba-template-select');
                var host = document.getElementById('wa-waba-template-params');
                if (!host) {
                    return;
                }
                host.innerHTML = '';
                var parsed = waParseTemplateRaw(waWabaTemplateSelectRawValue(sel));
                var tpl = waFindWabaTemplate(parsed.name, parsed.lang);
                if (!tpl && sel && sel.selectedIndex > 0) {
                    var opt = sel.options[sel.selectedIndex];
                    if (opt) {
                        tpl = waFindWabaTemplate(opt.getAttribute('data-wa-tpl-name') || '', opt.getAttribute('data-wa-tpl-language') || '');
                    }
                }
                waRememberActiveWabaTemplate(sel, tpl);
                if (!tpl) {
                    return;
                }
                var pv = (tpl.preview || tpl.body_text || '').trim();
                if (pv) {
                    var hintCol = document.createElement('div');
                    hintCol.className = 'col-12 mb-1';
                    var hintBox = document.createElement('div');
                    hintBox.className = 'wa-selected-tpl-preview-box';
                    var hintText = document.createElement('div');
                    hintText.className = 'wa-selected-tpl-preview-text';
                    hintText.textContent = pv.replace(/\s+/g, ' ').trim();
                    var hintBtn = document.createElement('button');
                    hintBtn.type = 'button';
                    hintBtn.className = 'btn btn-sm btn-outline-secondary py-0 px-2 d-inline-flex align-items-center gap-1 flex-shrink-0';
                    hintBtn.style.fontSize = '0.75rem';
                    hintBtn.innerHTML = '<span class="material-icons" style="font-size:14px;">visibility</span><span>Full view</span>';
                    hintBtn.addEventListener('click', function () {
                        waOpenWabaTemplatePreviewModal(waTemplateSelectValue(tpl), {
                            name: tpl.name || '',
                            lang: tpl.language || '',
                            cat: tpl.category || '',
                            previewFull: pv,
                        });
                    });
                    hintBox.appendChild(hintText);
                    hintBox.appendChild(hintBtn);
                    hintCol.appendChild(hintBox);
                    host.appendChild(hintCol);
                }
                var htc = parseInt(tpl.header_text_placeholder_count, 10) || 0;
                var bpc = parseInt(tpl.body_placeholder_count, 10) || 0;
                var hm = tpl.header_media_format || null;
                var i;
                if (htc > 0) {
                    var hsec = document.createElement('div');
                    hsec.className = 'col-12 fw-semibold small mt-1';
                    hsec.textContent = strTplHeaderVars;
                    host.appendChild(hsec);
                    for (i = 1; i <= htc; i++) {
                        var colH = document.createElement('div');
                        colH.className = 'col-12 col-md-6';
                        var labH = document.createElement('label');
                        labH.className = 'form-label small mb-0';
                        labH.setAttribute('for', 'wa-waba-hdr-param-' + i);
                        var hBraced = (tpl.header_text_parameter_format === 'named' && tpl.header_named_param_names && tpl.header_named_param_names[i - 1])
                            ? waMetaTplVarBraces(tpl.header_named_param_names[i - 1])
                            : waMetaTplVarBraces(i);
                        labH.textContent = hBraced;
                        var inpH = document.createElement('input');
                        inpH.type = 'text';
                        inpH.className = 'form-control form-control-sm';
                        inpH.id = 'wa-waba-hdr-param-' + i;
                        inpH.autocomplete = 'off';
                        inpH.placeholder = hBraced;
                        colH.appendChild(labH);
                        colH.appendChild(inpH);
                        host.appendChild(colH);
                    }
                }
                if (hm && htc === 0) {
                    var colM = document.createElement('div');
                    colM.className = 'col-12';
                    var labM = document.createElement('label');
                    labM.className = 'form-label small mb-0';
                    labM.setAttribute('for', 'wa-waba-header-media-url');
                    labM.textContent = strTplMediaUrlLabel + ' (' + hm + ')';
                    var inpM = document.createElement('input');
                    inpM.type = 'url';
                    inpM.className = 'form-control form-control-sm';
                    inpM.id = 'wa-waba-header-media-url';
                    inpM.placeholder = 'https://';
                    inpM.autocomplete = 'off';
                    colM.appendChild(labM);
                    colM.appendChild(inpM);
                    host.appendChild(colM);
                }
                if (bpc > 0) {
                    var bsec = document.createElement('div');
                    bsec.className = 'col-12 fw-semibold small mt-2';
                    bsec.textContent = strTplBodyVars;
                    host.appendChild(bsec);
                    for (i = 1; i <= bpc; i++) {
                        var colB = document.createElement('div');
                        colB.className = 'col-12 col-md-6';
                        var labB = document.createElement('label');
                        labB.className = 'form-label small mb-0';
                        labB.setAttribute('for', 'wa-waba-body-param-' + i);
                        var bBraced = (tpl.body_parameter_format === 'named' && tpl.body_named_param_names && tpl.body_named_param_names[i - 1])
                            ? waMetaTplVarBraces(tpl.body_named_param_names[i - 1])
                            : waMetaTplVarBraces(i);
                        labB.textContent = bBraced;
                        var inpB = document.createElement('input');
                        inpB.type = 'text';
                        inpB.className = 'form-control form-control-sm';
                        inpB.id = 'wa-waba-body-param-' + i;
                        inpB.autocomplete = 'off';
                        inpB.placeholder = bBraced;
                        colB.appendChild(labB);
                        colB.appendChild(inpB);
                        host.appendChild(colB);
                    }
                }
            }

            function waClearWabaTemplateComposer() {
                if (window.WaInboxTemplatePicker) {
                    window.WaInboxTemplatePicker.clear();
                    return;
                }
                var sel = document.getElementById('wa-waba-template-select');
                if (sel) {
                    waRememberActiveWabaTemplate(sel, null);
                    sel.value = '';
                }
                waRebuildWabaTemplateFields();
            }

            function waLoadWabaTemplatesIfNeeded() {
                var sel = document.getElementById('wa-waba-template-select');
                if (!sel || !wabaTemplatesUrl) {
                    return;
                }
                if (waWabaTemplatesList !== null) {
                    if (window.WaInboxTemplatePicker) {
                        window.WaInboxTemplatePicker.setTemplates(waWabaTemplatesList);
                    }
                    return;
                }
                if (waWabaTemplatesLoading) {
                    return;
                }
                waWabaTemplatesLoading = true;
                if (window.WaInboxTemplatePicker) {
                    window.WaInboxTemplatePicker.setLoading('Loading approved Meta templates…');
                }
                fetch(wabaTemplatesUrl, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then(function (r) {
                        return r.json();
                    })
                    .then(function (data) {
                        waWabaTemplatesLoading = false;
                        if (!data || !data.ok) {
                            waWabaTemplatesList = null;
                            if (typeof toastr !== 'undefined') {
                                toastr.error(strTplLoadFailed);
                            }
                            if (window.WaInboxTemplatePicker) {
                                window.WaInboxTemplatePicker.setError(strTplLoadFailed);
                            }
                            return;
                        }
                        waWabaTemplatesList = data.templates || [];
                        if (window.WaInboxTemplatePicker) {
                            window.WaInboxTemplatePicker.setTemplates(waWabaTemplatesList);
                        }
                    })
                    .catch(function () {
                        waWabaTemplatesLoading = false;
                        waWabaTemplatesList = null;
                        if (typeof toastr !== 'undefined') {
                            toastr.error(strTplLoadFailed);
                        }
                        if (window.WaInboxTemplatePicker) {
                            window.WaInboxTemplatePicker.setError(strTplLoadFailed);
                        }
                    });
            }

            function waApplyMessagingWindowStandalone(res) {
                var mw = res.messaging_window;
                var open = true;
                if (mw && Object.prototype.hasOwnProperty.call(mw, 'session_open')) {
                    open = !!mw.session_open;
                }
                waSessionWindowOpen = open;
                var banner = document.getElementById('wa-session-window-banner');
                var panel = document.getElementById('wa-waba-template-panel');
                var convWrap = document.getElementById('wa-conv-tpl-wrap-chat');
                var openBlock = document.getElementById('wa-reply-session-open-block-chat');
                var attLabel = document.querySelector('label[for="wa-attachment-input"]');
                var subBtn = document.querySelector('#wa-chat-standalone-reply-form button[type="submit"]');
                if (window.WaInboxTemplatePicker) {
                    window.WaInboxTemplatePicker.init({
                        onBackToText: function () {
                            if (!waSessionWindowOpen) return;
                            if (panel) panel.classList.add('d-none');
                            if (openBlock) openBlock.classList.remove('d-none');
                            if (convWrap) convWrap.classList.remove('d-none');
                        }
                    });
                    window.WaInboxTemplatePicker.setContext({
                        sessionOpen: open,
                        phone: String(chatPhone || '').trim(),
                        contactName: String(waCustomerName || '').trim()
                    });
                }
                if (open) {
                    var manualTplOpen = !!(window.WaInboxTemplatePicker && window.WaInboxTemplatePicker.isManualOpen());
                    if (banner) banner.classList.add('d-none');
                    if (panel) panel.classList.toggle('d-none', !manualTplOpen);
                    if (openBlock) openBlock.classList.toggle('d-none', manualTplOpen);
                    if (convWrap) convWrap.classList.toggle('d-none', manualTplOpen);
                    if (ta) {
                        ta.disabled = false;
                        ta.removeAttribute('placeholder');
                        ta.setAttribute('required', 'required');
                    }
                    if (attLabel) attLabel.classList.remove('opacity-50', 'pe-none');
                    if (subBtn) subBtn.disabled = false;
                    if (manualTplOpen) {
                        waLoadWabaTemplatesIfNeeded();
                    }
                } else {
                    if (window.WaInboxTemplatePicker) {
                        window.WaInboxTemplatePicker.setManualOpen(false);
                    }
                    if (banner) {
                        banner.textContent = strSessionBanner;
                        banner.classList.remove('d-none');
                    }
                    if (panel) panel.classList.remove('d-none');
                    if (openBlock) openBlock.classList.add('d-none');
                    if (convWrap) convWrap.classList.add('d-none');
                    if (ta) {
                        ta.disabled = true;
                        ta.value = '';
                        ta.removeAttribute('required');
                        ta.setAttribute('placeholder', strSessionTextareaPh);
                    }
                    if (attLabel) attLabel.classList.add('opacity-50', 'pe-none');
                    if (subBtn) subBtn.disabled = true;
                    waLoadWabaTemplatesIfNeeded();
                }
            }

            function waB64DecodeUtf8(b64) {
                try {
                    return decodeURIComponent(escape(atob(String(b64 || ''))));
                } catch (e) {
                    return '';
                }
            }

            function formatPhoneDisplay(phone) {
                if (window.WaPhoneDisplay && typeof window.WaPhoneDisplay.format === 'function') {
                    return window.WaPhoneDisplay.format(phone);
                }
                var digits = String(phone || '').replace(/\D+/g, '');
                if (!digits) {
                    return '—';
                }
                return digits;
            }

            function waForwardChatsFilter(items, q) {
                var needle = String(q || '').trim().toLowerCase();
                var dig = needle.replace(/\D+/g, '');
                if (!needle) {
                    return items || [];
                }
                return (items || []).filter(function (c) {
                    var line = String(c.display_line || '').toLowerCase();
                    var ph = String(c.phone || '');
                    var phLow = ph.toLowerCase();
                    var phDig = ph.replace(/\D+/g, '');
                    if (line.indexOf(needle) !== -1) {
                        return true;
                    }
                    if (phLow.indexOf(needle) !== -1) {
                        return true;
                    }
                    if (dig.length >= 3 && phDig.indexOf(dig) !== -1) {
                        return true;
                    }
                    return false;
                });
            }

            function waUpdateForwardSendButton() {
                var btn = document.getElementById('wa-forward-modal-send');
                var countEl = document.getElementById('wa-forward-modal-selected-count');
                var n = Object.keys(waForwardSelectedPhones).length;
                if (btn) {
                    btn.disabled = n === 0;
                }
                if (countEl) {
                    countEl.textContent = n ? strForwardSelectedCount.replace(':count', String(n)) : '';
                }
            }

            function waRenderForwardListChat(items) {
                var listEl = document.getElementById('wa-forward-modal-list');
                if (!listEl) {
                    return;
                }
                if (!items || !items.length) {
                    listEl.innerHTML = '<div class="list-group-item text-muted small">' + escapeHtml(strNoResults) + '</div>';
                    waUpdateForwardSendButton();
                    return;
                }
                var h = '';
                items.forEach(function (c) {
                    var phRaw = String(c.phone || '');
                    var ph = escapeHtml(phRaw);
                    var line = (c.display_line && String(c.display_line).trim()) ? String(c.display_line) : formatPhoneDisplay(c.phone);
                    var checked = waForwardSelectedPhones[phRaw] ? ' checked' : '';
                    h += '<label class="list-group-item list-group-item-action d-flex align-items-center gap-2 wa-forward-row py-2 mb-0 cursor-pointer">';
                    h += '<input type="checkbox" class="form-check-input flex-shrink-0 mt-0 wa-forward-cb-chat"' + checked + ' data-phone="' + ph + '">';
                    h += '<div class="flex-grow-1 min-w-0 text-start">';
                    h += '<div class="fw-medium text-truncate">' + escapeHtml(line) + '</div>';
                    h += '<div class="small text-muted text-truncate">' + ph + '</div>';
                    h += '</div></label>';
                });
                listEl.innerHTML = h;
                listEl.querySelectorAll('.wa-forward-cb-chat').forEach(function (cb) {
                    cb.addEventListener('change', function () {
                        var ph = cb.getAttribute('data-phone') || '';
                        if (cb.checked) {
                            waForwardSelectedPhones[ph] = true;
                        } else {
                            delete waForwardSelectedPhones[ph];
                        }
                        waUpdateForwardSendButton();
                    });
                });
                waUpdateForwardSendButton();
            }

            function waOpenForwardModalChat() {
                var modalEl = document.getElementById('wa-forward-modal');
                var listEl = document.getElementById('wa-forward-modal-list');
                var searchEl = document.getElementById('wa-forward-modal-search');
                if (!modalEl || !activeChatsForForwardUrl || !listEl) {
                    return;
                }
                if (searchEl) {
                    searchEl.value = '';
                }
                waForwardSelectedPhones = Object.create(null);
                waUpdateForwardSendButton();
                listEl.innerHTML = '<div class="list-group-item text-muted small">…</div>';
                var inst = window.bootstrap && bootstrap.Modal ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;
                if (inst) {
                    inst.show();
                }
                fetch(activeChatsForForwardUrl + '?exclude_phone=' + encodeURIComponent(chatPhone || ''), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then(function (r) {
                        return r.json();
                    })
                    .then(function (res) {
                        waForwardChatsCache = res.data || [];
                        waRenderForwardListChat(waForwardChatsFilter(waForwardChatsCache, searchEl ? searchEl.value : ''));
                    })
                    .catch(function () {
                        waForwardChatsCache = [];
                        listEl.innerHTML = '<div class="list-group-item text-danger small">Failed to load</div>';
                    });
            }

            function waForwardPostOne(destPhone, body) {
                var fd = new FormData();
                fd.append('_token', csrf);
                fd.append('phone', destPhone);
                fd.append('body', body);
                return fetch(replyUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: fd,
                }).then(function (r) {
                    return r.json().catch(function () {
                        return {};
                    });
                });
            }

            function waSendForwardToSelected() {
                var phones = Object.keys(waForwardSelectedPhones);
                if (!phones.length) {
                    return;
                }
                var raw = waB64DecodeUtf8(waForwardPayloadB64 || '');
                if (!raw) {
                    return;
                }
                var body = strForwardPrefix + '\n\n' + raw;
                var sendBtn = document.getElementById('wa-forward-modal-send');
                if (sendBtn) {
                    sendBtn.disabled = true;
                }
                var chain = Promise.resolve();
                var ok = 0;
                var lastWarning = '';
                phones.forEach(function (destPhone) {
                    chain = chain.then(function () {
                        return waForwardPostOne(destPhone, body).then(function (res) {
                            if (res.whatsapp_sent !== false) {
                                ok++;
                            } else {
                                lastWarning = String(res.whatsapp_error || '');
                            }
                        }).catch(function () {
                            lastWarning = 'Forward failed';
                        });
                    });
                });
                chain.then(function () {
                    var modalEl = document.getElementById('wa-forward-modal');
                    if (modalEl && window.bootstrap && bootstrap.Modal) {
                        var mi = bootstrap.Modal.getInstance(modalEl);
                        if (mi) {
                            mi.hide();
                        }
                    }
                    waForwardSelectedPhones = Object.create(null);
                    waUpdateForwardSendButton();
                    if (typeof toastr !== 'undefined') {
                        if (phones.length === 1) {
                            if (ok) {
                                toastr.success(strForwardSent);
                            } else {
                                toastr.warning(lastWarning || 'Forward may be saved locally only');
                            }
                        } else if (ok === phones.length) {
                            toastr.success(strForwardSentMultiple.replace(':count', String(ok)));
                        } else if (ok > 0) {
                            toastr.warning(strForwardSentMultiple.replace(':count', String(ok)) + ' (' + (phones.length - ok) + ' failed)');
                        } else {
                            toastr.error(lastWarning || 'Forward failed');
                        }
                    }
                });
            }

            function waFormatReactionsStrip(isOut, rx) {
                rx = rx || {};
                var rc = rx.customer ? String(rx.customer) : '';
                var ra = rx.agent ? String(rx.agent) : '';
                if (!rc && !ra) {
                    return '';
                }
                var bdr = isOut ? 'rgba(255,255,255,0.25)' : 'rgba(0,0,0,0.08)';
                var h = '<div class="fz-11 mt-2 pt-1 wa-msg-reactions" style="opacity:0.92;border-top:1px solid ' + bdr + '">';
                if (rc) {
                    h += '<span class="me-2" title="Customer">👤 ' + rc.replace(/</g, '&lt;') + '</span>';
                }
                if (ra) {
                    h += '<span title="You">✓ ' + ra.replace(/</g, '&lt;') + '</span>';
                }
                h += '</div>';
                return h;
            }

            function waScrollToMessageByWaId(panel, waMid) {
                if (!panel || !waMid) {
                    return;
                }
                var rows = panel.querySelectorAll('.wa-msg-row');
                var target = null;
                for (var i = 0; i < rows.length; i++) {
                    if (rows[i].getAttribute('data-wa-message-id') === waMid) {
                        target = rows[i];
                        break;
                    }
                }
                if (!target) {
                    if (typeof toastr !== 'undefined') {
                        toastr.info(@json(translate('WhatsApp_reply_original_not_loaded')));
                    }
                    return;
                }
                var bubble = target.querySelector('.wa-msg-bubble') || target;
                bubble.scrollIntoView({ behavior: 'smooth', block: 'center' });
                bubble.classList.add('wa-msg-jump-flash');
                setTimeout(function () {
                    bubble.classList.remove('wa-msg-jump-flash');
                }, 1300);
            }

            function waPatchReactionsOnRow(panel, waMid, rx) {
                if (!panel || !waMid) {
                    return;
                }
                var rows = panel.querySelectorAll('.wa-msg-row');
                var row = null;
                for (var i = 0; i < rows.length; i++) {
                    if (rows[i].getAttribute('data-wa-message-id') === waMid) {
                        row = rows[i];
                        break;
                    }
                }
                if (!row) {
                    return;
                }
                var bubble = row.querySelector('.wa-msg-bubble');
                if (!bubble) {
                    return;
                }
                var isOut = row.getAttribute('data-msg-direction') === 'out';
                var existing = bubble.querySelector('.wa-msg-reactions');
                var rc = rx && rx.customer ? String(rx.customer) : '';
                var ra = rx && rx.agent ? String(rx.agent) : '';
                if (!rc && !ra) {
                    if (existing) {
                        existing.remove();
                    }
                    return;
                }
                var html = waFormatReactionsStrip(isOut, rx);
                if (existing) {
                    existing.outerHTML = html;
                } else {
                    bubble.insertAdjacentHTML('beforeend', html);
                }
            }

            function waChatClearReply() {
                var hid = document.getElementById('wa-chat-reply-to-wa-id');
                var bar = document.getElementById('wa-chat-reply-quote-bar');
                var txt = document.getElementById('wa-chat-reply-quote-text');
                if (hid) hid.value = '';
                if (bar) bar.classList.add('d-none');
                if (txt) txt.textContent = '';
            }
            function waChatSetReply(waMid, previewPlain) {
                var hid = document.getElementById('wa-chat-reply-to-wa-id');
                var bar = document.getElementById('wa-chat-reply-quote-bar');
                var txt = document.getElementById('wa-chat-reply-quote-text');
                if (!hid || !waMid) return;
                hid.value = waMid;
                if (txt) txt.textContent = previewPlain || '';
                if (bar) bar.classList.remove('d-none');
                if (ta) ta.focus();
            }

            var clr = document.getElementById('wa-chat-reply-quote-clear');
            if (clr) clr.addEventListener('click', waChatClearReply);

            var chatScroll = document.querySelector('.chat-messages');
            if (chatScroll) {
                chatScroll.addEventListener('click', function (e) {
                    var jumpBtn = e.target.closest && e.target.closest('.wa-reply-preview-jump');
                    if (jumpBtn) {
                        e.preventDefault();
                        waScrollToMessageByWaId(chatScroll, jumpBtn.getAttribute('data-jump-wa-mid'));
                        return;
                    }
                    var copyB = e.target.closest && e.target.closest('.wa-chat-action-copy');
                    if (copyB) {
                        e.preventDefault();
                        var b64c = copyB.getAttribute('data-copy-b64') || '';
                        var t = waB64DecodeUtf8(b64c);
                        if (!t) {
                            return;
                        }
                        var done = function () {
                            if (typeof toastr !== 'undefined') {
                                toastr.success(strCopied);
                            }
                        };
                        if (navigator.clipboard && navigator.clipboard.writeText) {
                            navigator.clipboard.writeText(t).then(done).catch(function () {
                                try {
                                    var tx = document.createElement('textarea');
                                    tx.value = t;
                                    tx.style.position = 'fixed';
                                    tx.style.left = '-9999px';
                                    document.body.appendChild(tx);
                                    tx.select();
                                    document.execCommand('copy');
                                    document.body.removeChild(tx);
                                    done();
                                } catch (e2) {}
                            });
                        } else {
                            try {
                                var tx2 = document.createElement('textarea');
                                tx2.value = t;
                                tx2.style.position = 'fixed';
                                tx2.style.left = '-9999px';
                                document.body.appendChild(tx2);
                                tx2.select();
                                document.execCommand('copy');
                                document.body.removeChild(tx2);
                                done();
                            } catch (e3) {}
                        }
                        return;
                    }
                    var fwdB = e.target.closest && e.target.closest('.wa-chat-action-forward');
                    if (fwdB) {
                        e.preventDefault();
                        waForwardPayloadB64 = fwdB.getAttribute('data-copy-b64') || '';
                        waOpenForwardModalChat();
                        return;
                    }
                    var rb = e.target.closest && e.target.closest('.wa-chat-action-reply');
                    if (rb) {
                        e.preventDefault();
                        waChatSetReply(rb.getAttribute('data-wa-mid'), rb.getAttribute('data-preview') || '');
                        return;
                    }
                    var rx = e.target.closest && e.target.closest('.wa-chat-send-reaction');
                    if (rx) {
                        e.preventDefault();
                        var wm = rx.getAttribute('data-wa-mid');
                        var em = rx.getAttribute('data-emoji') || '';
                        if (!wm) return;
                        fetch(reactionUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                phone: chatPhone,
                                target_wa_message_id: wm,
                                emoji: em,
                            }),
                        })
                            .then(function (r) {
                                return r.json().catch(function () {
                                    return {};
                                });
                            })
                            .then(function (res) {
                                if (res && res.ok) {
                                    waPatchReactionsOnRow(chatScroll, wm, res.reactions || {});
                                } else if (typeof toastr !== 'undefined') {
                                    toastr.warning('Could not send reaction');
                                }
                            })
                            .catch(function () {
                                if (typeof toastr !== 'undefined') toastr.error('Reaction failed');
                            });
                    }
                });
            }

            function interpolate(text) {
                if (!text) return '';
                var agent = waAgentName || '';
                var cust = (waCustomerName || '').trim();
                var s = String(text);
                s = s.split('{agent_name}').join(agent).split('@{{agent_name}}').join(agent);
                s = s.split('{customer_name}').join(cust).split('@{{customer_name}}').join(cust);
                return s;
            }

            function waFilterQuickReplyTemplates(q) {
                var needle = String(q || '').trim().toLowerCase();
                if (!needle) return [];
                var out = [];
                waConvTemplates.forEach(function (t, i) {
                    var title = String(t.title || '').toLowerCase();
                    var body = String(t.body || '').toLowerCase();
                    if (title.indexOf(needle) !== -1 || body.indexOf(needle) !== -1) {
                        out.push(i);
                    }
                });
                return out.slice(0, waTplSuggestMax);
            }

            function waHideTplSuggestChat() {
                var el = document.getElementById('wa-tpl-suggest-chat');
                if (el) {
                    el.classList.add('d-none');
                    el.innerHTML = '';
                }
                waTplSuggestSelected = -1;
                waTplSuggestMatches = [];
            }

            function waCloseTplSuggestPanelOnlyChat() {
                var el = document.getElementById('wa-tpl-suggest-chat');
                if (el) {
                    el.classList.add('d-none');
                    el.innerHTML = '';
                }
                waTplSuggestSelected = -1;
                waTplSuggestMatches = [];
            }

            function waHighlightTplSuggestChat(newSel) {
                var box = document.getElementById('wa-tpl-suggest-chat');
                if (!box) return;
                var items = box.querySelectorAll('.wa-tpl-suggest-item');
                waTplSuggestSelected = newSel;
                items.forEach(function (node, i) {
                    node.classList.toggle('wa-tpl-suggest-item--active', i === newSel);
                });
            }

            function waApplyTemplateIndexChat(tplIdx) {
                if (!ta || waConvTemplates[tplIdx] == null) return;
                ta.value = interpolate(waConvTemplates[tplIdx].body || '');
                waHideTplSuggestChat();
                ta.focus();
            }

            function waSyncTplSuggestUIChat() {
                var suggestEl = document.getElementById('wa-tpl-suggest-chat');
                if (!suggestEl || !ta) return;
                var needle = String(ta.value || '').trim();
                if (needle === '') {
                    waHideTplSuggestChat();
                    return;
                }
                var idxs = waFilterQuickReplyTemplates(needle);
                if (idxs.length === 0) {
                    suggestEl.classList.add('d-none');
                    suggestEl.innerHTML = '';
                    waTplSuggestMatches = [];
                    waTplSuggestSelected = -1;
                    return;
                }
                waTplSuggestMatches = idxs;
                waTplSuggestSelected = 0;
                suggestEl.classList.remove('d-none');
                suggestEl.innerHTML = '';
                idxs.forEach(function (tplIdx, li) {
                    var t = waConvTemplates[tplIdx];
                    var preview = interpolate(t.body || '');
                    var previewShort = preview.length > 140 ? preview.slice(0, 140) + '\u2026' : preview;
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'wa-tpl-suggest-item' + (li === 0 ? ' wa-tpl-suggest-item--active' : '');
                    btn.setAttribute('role', 'option');
                    btn.setAttribute('data-wa-tpl-idx', String(tplIdx));
                    var titleEl = document.createElement('div');
                    titleEl.className = 'wa-tpl-suggest-title';
                    titleEl.textContent = t.title || ('#' + t.id);
                    var prevEl = document.createElement('div');
                    prevEl.className = 'wa-tpl-suggest-preview';
                    prevEl.textContent = previewShort;
                    btn.appendChild(titleEl);
                    btn.appendChild(prevEl);
                    suggestEl.appendChild(btn);
                });
            }

            function waInitChatQuickReplies() {
                if (!wrap) {
                    return;
                }
                var hostChips = document.getElementById('wa-conv-tpl-chips-chat');
                if (!hostChips) {
                    return;
                }
                hostChips.innerHTML = '';
                waHideTplSuggestChat();
                if (!waConvTemplates || !waConvTemplates.length) {
                    wrap.classList.add('d-none');
                    return;
                }
                wrap.classList.remove('d-none');
                waConvTemplates.slice(0, waTplChipMax).forEach(function (t, i) {
                    var chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = 'btn btn-sm btn-outline-secondary text-truncate';
                    chip.style.maxWidth = '12rem';
                    var prev = interpolate(t.body || '');
                    chip.title = (t.title || '') + (prev ? (' \u2014 ' + prev.slice(0, 100)) : '');
                    chip.textContent = t.title || ('#' + t.id);
                    chip.setAttribute('data-wa-tpl-index', String(i));
                    hostChips.appendChild(chip);
                });
            }

            if (wrap && !wrap.dataset.waChipDelegateBound) {
                wrap.dataset.waChipDelegateBound = '1';
                wrap.addEventListener('click', function (e) {
                    var chip = e.target.closest('[data-wa-tpl-index]');
                    if (!chip || !ta) {
                        return;
                    }
                    var idx = parseInt(chip.getAttribute('data-wa-tpl-index'), 10);
                    if (isNaN(idx) || !waConvTemplates[idx]) {
                        return;
                    }
                    waApplyTemplateIndexChat(idx);
                });
            }

            waApplyMessagingWindowStandalone({ messaging_window: waInitialMw, handler: { type: 'USER' } });

            var standaloneForm = document.getElementById('wa-chat-standalone-reply-form');
            if (standaloneForm) {
                standaloneForm.addEventListener('submit', function (e) {
                    if (!waSessionWindowOpen) {
                        e.preventDefault();
                        if (typeof toastr !== 'undefined') {
                            toastr.warning(@json(translate('whatsapp_session_window_closed_server')));
                        }
                        return false;
                    }
                });
            }

            (function waBindWabaTemplateComposerChat() {
                var waTplSel = document.getElementById('wa-waba-template-select');
                var waTplSend = document.getElementById('wa-waba-template-send-btn');
                var waOpenTplBtn = document.getElementById('wa-open-template-picker-btn');
                if (waOpenTplBtn) {
                    waOpenTplBtn.addEventListener('click', function () {
                        var panel = document.getElementById('wa-waba-template-panel');
                        var openBlock = document.getElementById('wa-reply-session-open-block-chat');
                        var convWrap = document.getElementById('wa-conv-tpl-wrap-chat');
                        if (window.WaInboxTemplatePicker) {
                            window.WaInboxTemplatePicker.setManualOpen(true);
                            window.WaInboxTemplatePicker.setContext({
                                sessionOpen: waSessionWindowOpen,
                                phone: String(chatPhone || '').trim(),
                                contactName: String(waCustomerName || '').trim()
                            });
                        }
                        if (panel) panel.classList.remove('d-none');
                        if (openBlock) openBlock.classList.add('d-none');
                        if (convWrap) convWrap.classList.add('d-none');
                        waLoadWabaTemplatesIfNeeded();
                    });
                }
                if (waTplSel) {
                    if (waTplSel._waTplChangeHandler) {
                        waTplSel.removeEventListener('change', waTplSel._waTplChangeHandler);
                    }
                    waTplSel._waTplChangeHandler = function () {
                        waRebuildWabaTemplateFields();
                    };
                    waTplSel.addEventListener('change', waTplSel._waTplChangeHandler);
                }
                if (waTplSend && sendTemplateUrl) {
                    if (waTplSend._waTplSendHandler) {
                        waTplSend.removeEventListener('click', waTplSend._waTplSendHandler);
                    }
                    waTplSend._waTplSendHandler = function () {
                        var sel = document.getElementById('wa-waba-template-select');
                        var tpl = waResolveWabaTemplateForSend(sel);
                        if (!tpl) {
                            if (typeof toastr !== 'undefined') toastr.warning(strSelectTpl);
                            return;
                        }
                        if (!chatPhone) {
                            if (typeof toastr !== 'undefined') toastr.warning(strSelectTpl);
                            return;
                        }
                        var tname = tpl.name || '';
                        var tlang = tpl.language || 'en';
                        var htc = parseInt(tpl.header_text_placeholder_count, 10) || 0;
                        var bpc = parseInt(tpl.body_placeholder_count, 10) || 0;
                        var headerTextParams = [];
                        var i;
                        for (i = 1; i <= htc; i++) {
                            var hi = document.getElementById('wa-waba-hdr-param-' + i);
                            headerTextParams.push(hi ? String(hi.value || '').trim() : '');
                        }
                        var bodyParams = [];
                        for (i = 1; i <= bpc; i++) {
                            var bi = document.getElementById('wa-waba-body-param-' + i);
                            bodyParams.push(bi ? String(bi.value || '').trim() : '');
                        }
                        var mediaEl = document.getElementById('wa-waba-header-media-url');
                        var headerImageUrl = mediaEl ? String(mediaEl.value || '').trim() : '';
                        waTplSend.disabled = true;
                        fetch(sendTemplateUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                phone: chatPhone,
                                template_name: tname,
                                language: tlang,
                                body_parameters: bodyParams,
                                header_text_parameters: headerTextParams,
                                header_image_url: headerImageUrl || null,
                            }),
                        })
                            .then(function (r) {
                                return r.json().then(function (j) {
                                    return { ok: r.ok, status: r.status, body: j };
                                });
                            })
                            .then(function (pack) {
                                waTplSend.disabled = false;
                                if (pack.ok && pack.body && pack.body.ok) {
                                    if (typeof toastr !== 'undefined') toastr.success(strTplSentOk);
                                    waClearWabaTemplateComposer();
                                    window.location.reload();
                                } else {
                                    var errMsg = (pack.body && pack.body.user_message) ? String(pack.body.user_message) : strTplSentFail;
                                    if (typeof toastr !== 'undefined') toastr.error(errMsg);
                                }
                            })
                            .catch(function () {
                                waTplSend.disabled = false;
                                if (typeof toastr !== 'undefined') toastr.error(strTplSentFail);
                            });
                    };
                    waTplSend.addEventListener('click', waTplSend._waTplSendHandler);
                }
            })();

            waInitChatQuickReplies();

            var suggestBox = document.getElementById('wa-tpl-suggest-chat');
            if (suggestBox) {
                suggestBox.addEventListener('click', function (e) {
                    var btn = e.target.closest('.wa-tpl-suggest-item');
                    if (!btn || !ta) return;
                    var idx = parseInt(btn.getAttribute('data-wa-tpl-idx'), 10);
                    if (!isNaN(idx)) waApplyTemplateIndexChat(idx);
                });
            }

            if (ta) {
                ta.addEventListener('input', waSyncTplSuggestUIChat);
                ta.addEventListener('focus', waSyncTplSuggestUIChat);
                ta.addEventListener('keydown', function (e) {
                    var box = document.getElementById('wa-tpl-suggest-chat');
                    if (!box || box.classList.contains('d-none') || waTplSuggestMatches.length === 0) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        var n = (waTplSuggestSelected + 1) % waTplSuggestMatches.length;
                        waHighlightTplSuggestChat(n);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        var n2 = (waTplSuggestSelected - 1 + waTplSuggestMatches.length) % waTplSuggestMatches.length;
                        waHighlightTplSuggestChat(n2);
                    } else if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        var cur = waTplSuggestMatches[waTplSuggestSelected];
                        if (cur != null) waApplyTemplateIndexChat(cur);
                    } else if (e.key === 'Escape') {
                        e.preventDefault();
                        waCloseTplSuggestPanelOnlyChat();
                    }
                });
            }

            document.addEventListener('click', function (e) {
                if (e.target.closest('#wa-tpl-suggest-chat') || e.target.closest('#wa-chat-standalone-body') || e.target.closest('#wa-conv-tpl-wrap-chat')) {
                    return;
                }
                waCloseTplSuggestPanelOnlyChat();
            });

            var waFwdSearchChat = document.getElementById('wa-forward-modal-search');
            if (waFwdSearchChat) {
                waFwdSearchChat.addEventListener('input', function () {
                    waRenderForwardListChat(waForwardChatsFilter(waForwardChatsCache, waFwdSearchChat.value));
                });
            }
            var waFwdSendBtnChat = document.getElementById('wa-forward-modal-send');
            if (waFwdSendBtnChat) {
                waFwdSendBtnChat.addEventListener('click', function () {
                    waSendForwardToSelected();
                });
            }

            try {
                if (typeof window.pkAdminRefreshWhatsAppUnread === 'function') {
                    window.pkAdminRefreshWhatsAppUnread({ skipSound: true });
                }
            } catch (e) {}
        })();
    </script>
@endpush
