@extends($layout ?? 'adminmodule::layouts.master')

@section('title', translate('social_inbox_page_title'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/admin-module/plugins/select2/select2.min.css') }}"/>
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-template-picker.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-template-picker.css')) ?: 1 }}"/>
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-phone-display.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-phone-display.css')) ?: 1 }}"/>
    <link rel="stylesheet" href="{{ asset('assets/whatsapp-module/css/wa-template-vars-autofill.css') }}?v={{ @filemtime(public_path('assets/whatsapp-module/css/wa-template-vars-autofill.css')) ?: 1 }}"/>
    <style>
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
            z-index: 10055;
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
            z-index: 10050 !important;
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
            padding-inline: 2.2rem 0.75rem !important;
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
        #wa-waba-template-panel .wa-waba-meta-select-shell {
            max-width: 100%;
            min-width: 0;
        }
        #wa-waba-template-panel .wa-waba-meta-select-shell .select2-container {
            width: 100% !important;
            max-width: 100% !important;
        }
    </style>
    <?php if (in_array(($tab ?? ''), ['chats', 'human_support', 'users'], true)): ?>
        <style>
            .wa-msg-selected > .wa-msg-bubble {
                outline: 3px solid var(--bs-warning, #ffc107);
                outline-offset: 3px;
                box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.06);
            }
            /* Split layout: list + chat share one viewport-based height; scroll inside panes (no dead gap under list). */
            .wa-min-h-0 {
                min-height: 0;
            }
            /*
             * dev.css sets main-area block-size:auto — cap viewport on chat split pages so
             * list + thread fill remaining space and only inner panes scroll.
             */
            body:has(.wa-whatsapp-chats-split-page) .main-area {
                block-size: 100dvh !important;
                max-block-size: 100dvh !important;
                overflow: hidden;
            }
            /* Chat workspace: hide sticky site footer so compose bar is never covered */
            body:has(.wa-whatsapp-chats-split-page) .main-area > footer.footer,
            body:has(.wa-whatsapp-chats-split-page) .main-area > turbo-frame.admin-main-frame > footer.footer {
                display: none !important;
            }
            body:has(.wa-whatsapp-chats-split-page) .main-area > turbo-frame.admin-main-frame {
                flex: 1 1 0%;
                min-height: 0;
                max-height: 100%;
                overflow: hidden;
                display: flex !important;
                flex-direction: column !important;
            }
            .wa-whatsapp-chats-split-page.main-content {
                flex: 1 1 auto;
                min-height: 0;
                max-height: none;
                overflow: hidden;
                padding-bottom: 0;
                display: flex;
                flex-direction: column;
            }
            .main-area > turbo-frame.admin-main-frame > .main-content.wa-whatsapp-chats-split-page {
                flex: 1 1 auto;
                min-height: 0;
                display: flex;
                flex-direction: column;
                overflow: hidden;
            }
            .main-area > turbo-frame.admin-main-frame > .main-content.wa-whatsapp-chats-split-page > .container-fluid {
                flex: 1 1 auto;
                min-height: 0;
                display: flex;
                flex-direction: column;
                overflow: hidden;
                padding-bottom: 0.75rem;
            }
            .wa-whatsapp-chats-split-page > .container-fluid {
                flex: 1 1 auto;
                min-height: 0;
                display: flex;
                flex-direction: column;
                overflow: hidden;
                padding-bottom: 0.75rem;
            }
            .wa-whatsapp-chats-split-page .wa-chat-main-panel.card,
            .wa-whatsapp-chats-split-page .wa-chat-main-panel #whatsapp-chat-panel:not(.d-none) {
                min-height: 0;
            }
            .wa-whatsapp-chats-split-page .wa-chat-main-panel .wa-chat-reply-footer {
                flex: 0 0 auto !important;
                flex-shrink: 0 !important;
                position: relative;
                z-index: 6;
                background: var(--bs-body-bg, #fff);
            }
            .wa-whatsapp-chats-split-page .wa-chat-main-panel #whatsapp-chat-messages {
                flex: 1 1 0% !important;
                height: 0 !important;
                min-height: 0 !important;
                overflow-x: hidden !important;
                overflow-y: auto !important;
            }
            .wa-whatsapp-chats-split-page .wa-chats-split-layout {
                --wa-chats-pane-bottom-gap: 0.75rem;
                flex: 1 1 0%;
                min-height: 0;
                margin-top: 0;
                margin-bottom: var(--wa-chats-pane-bottom-gap);
                overflow: hidden;
            }
            .wa-whatsapp-chats-split-page > .container-fluid > .offcanvas {
                position: fixed;
            }
            .wa-whatsapp-chats-split-page .wa-chats-split-layout > .wa-chats-split-col > .card {
                margin-bottom: 0;
            }
            @media (min-width: 768px) {
                /*
                 * Flex row fills viewport remainder; scroll only inside list + messages.
                 */
                .wa-whatsapp-chats-split-page .wa-chats-split-layout {
                    display: flex;
                    flex-direction: row;
                    flex-wrap: nowrap;
                    align-items: stretch;
                    height: auto;
                    min-height: 0;
                    max-height: none;
                    overflow: hidden;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout > .wa-chats-split-col {
                    display: flex;
                    flex-direction: column;
                    align-self: stretch;
                    min-width: 0;
                    min-height: 0;
                    max-height: 100%;
                    overflow: hidden;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout > .wa-chats-split-col > .card {
                    flex: 1 1 0%;
                    min-width: 0;
                    min-height: 0;
                    height: 100%;
                    max-height: 100%;
                    overflow: hidden;
                }
                /*
                 * height:0 + flex:1 is the standard pattern so flex children scroll instead of
                 * expanding the parent (min-height:auto would follow content size).
                 */
                .wa-whatsapp-chats-split-page .wa-active-chat-list-scroll {
                    flex: 1 1 0%;
                    height: 0;
                    min-height: 0;
                    overflow-x: hidden;
                    overflow-y: auto;
                    -webkit-overflow-scrolling: touch;
                }
                .wa-whatsapp-chats-split-page .wa-chat-main-panel #whatsapp-chat-panel {
                    flex: 1 1 0%;
                    height: 0;
                    min-height: 0;
                    overflow: hidden;
                }
                .wa-whatsapp-chats-split-page .wa-chat-main-panel #whatsapp-chat-messages {
                    flex: 1 1 0%;
                    height: 0;
                    min-height: 0;
                    overflow-x: hidden;
                    overflow-y: auto;
                    -webkit-overflow-scrolling: touch;
                    overscroll-behavior-y: contain;
                    touch-action: pan-y;
                    position: relative;
                }
            }
            .wa-active-chat-list-scroll {
                flex: 1 1 auto;
                min-height: 0;
                overflow-y: auto;
                -webkit-overflow-scrolling: touch;
            }
            .wa-chats-filter-select2 {
                min-height: 2.75rem;
            }
            #wa-chats-filters-offcanvas .select2-container {
                width: 100% !important;
            }
            .whatsapp-active-list-container .card-header {
                min-width: 0;
                padding-top: 0.4rem !important;
                padding-bottom: 0.4rem !important;
            }
            .wa-whatsapp-chats-split-page .wa-chat-main-panel > .card-header,
            .wa-whatsapp-chats-split-page .wa-conversation-header.wa-conversation-header--responsive {
                padding: 0.35rem 0.5rem !important;
                overflow: visible;
                flex-shrink: 0;
            }
            .wa-whatsapp-chats-split-page .wa-conversation-header .wa-header-title {
                font-size: 0.875rem;
            }
            .wa-whatsapp-chats-split-page .wa-conversation-header-row2 {
                border-top: 1px solid rgba(0, 0, 0, 0.06);
                padding-top: 0.3rem;
                margin-top: 0.15rem;
                overflow: visible;
            }
            .wa-whatsapp-chats-split-page .wa-conversation-header-row2 .wa-chat-tag-pill {
                font-size: 0.68rem;
                padding: 0.2rem 0.4rem;
            }
            .wa-whatsapp-chats-split-page .wa-conv-header-slot-row {
                border-top: 0;
                padding-top: 0;
                margin-top: 0;
            }
            @media (max-width: 767.98px) {
                .wa-whatsapp-chats-split-page #wa-conv-header-extended .wa-conv-header-slot-row {
                    border-top: 1px solid rgba(0, 0, 0, 0.06);
                    padding-top: 0.3rem;
                    margin-top: 0.15rem;
                }
            }
            .wa-conv-header-actions-slot {
                flex-shrink: 0;
            }
            .wa-conv-header-top-row .wa-conv-header-actions-slot .wa-conv-header-slot-row {
                flex-wrap: nowrap;
            }
            .wa-whatsapp-chats-split-page .wa-conv-header-slot-row .btn {
                padding: 0.2rem 0.45rem;
                font-size: 0.75rem;
                line-height: 1.3;
            }
            .wa-whatsapp-chats-split-page #wa-manage-tags-btn {
                padding: 0.2rem 0.45rem;
                font-size: 0.75rem;
                line-height: 1.3;
                white-space: nowrap;
            }
            .wa-whatsapp-chats-split-page .wa-conv-tags-label {
                font-size: 0.72rem;
            }
            .wa-whatsapp-chats-split-page .whatsapp-chat-item {
                padding: 0.55rem 0.65rem !important;
                transition: background-color 0.12s ease, box-shadow 0.12s ease;
            }
            .wa-whatsapp-chats-split-page .whatsapp-chat-item:hover:not(.is-selected):not(.bg-primary) {
                background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.06);
            }
            .wa-whatsapp-chats-split-page .whatsapp-chat-item.is-selected {
                background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.16) !important;
                box-shadow: inset 4px 0 0 var(--bs-primary);
            }
            .wa-whatsapp-chats-split-page .whatsapp-chat-item.is-selected.bg-primary {
                background-color: var(--bs-primary) !important;
                box-shadow: inset 4px 0 0 #fff;
            }
            .wa-whatsapp-chats-split-page .whatsapp-chat-item .mt-2 {
                margin-top: 0.35rem !important;
            }
            .wa-whatsapp-chats-split-page .whatsapp-chat-item .wa-chat-item-meta {
                margin-top: 0.35rem !important;
            }
            .wa-whatsapp-chats-split-page .wa-chat-reply-footer {
                padding: 0.45rem 0.65rem !important;
            }
            .wa-whatsapp-chats-split-page .wa-chat-reply-footer .form-control {
                min-height: 34px !important;
                padding-top: 6px !important;
                padding-bottom: 6px !important;
            }
            .wa-whatsapp-chats-split-page .wa-chat-reply-footer .btn[style*="width: 40px"] {
                width: 34px !important;
                height: 34px !important;
            }
            .wa-whatsapp-chats-split-page .wa-active-chat-count-filters .wa-chat-read-filter-btn {
                font-size: 0.68rem;
                padding: 0.15rem 0.45rem;
            }
            .whatsapp-active-list-container .wa-chat-list-filter-btn {
                white-space: nowrap;
            }
            .wa-active-chat-count-filters {
                display: flex;
                flex-wrap: nowrap;
                gap: 0.35rem;
            }
            .whatsapp-active-list-container .card-header.wa-active-chat-list-toolbar {
                width: 100%;
            }
            .whatsapp-active-list-container .wa-active-chat-list-toolbar-end {
                margin-left: auto;
            }
            .wa-active-chat-count-filters .wa-chat-read-filter-btn {
                font-size: 0.72rem;
                font-weight: 600;
                padding: 0.2rem 0.55rem;
                border-radius: 999px;
                line-height: 1.35;
            }
            .wa-active-chat-count-filters .wa-chat-read-filter-btn.active {
                box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.08);
            }
            #wa-active-chat-list-footer {
                border-top: 1px solid rgba(0, 0, 0, 0.06);
            }
            /* Phone (chats split): search opens from list/thread icons; hide the top search bar. */
            @media (max-width: 767.98px) {
                .wa-whatsapp-chats-split-page #wa-global-search-default-slot {
                    display: none !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    min-height: 0 !important;
                }
                .wa-mobile-search-offcanvas .wa-global-search-card {
                    border: 0 !important;
                    box-shadow: none !important;
                    padding-top: 0 !important;
                }
                .wa-mobile-search-offcanvas #wa-global-search-dropdown {
                    z-index: 1060;
                }
            }
            .wa-sys-pill {
                display: inline-flex;
                align-items: center;
                font-size: 0.65rem;
                font-weight: 600;
                line-height: 1.2;
                padding: 0.2rem 0.55rem;
                border-radius: 999px;
                border: 1px solid transparent;
                white-space: nowrap;
            }
            .wa-sys-pill--customer {
                background: #e7f1ff;
                color: #0b5ed7;
                border-color: #b6d4fe;
            }
            .wa-sys-pill--provider {
                background: #f3e8ff;
                color: #6f42c1;
                border-color: #e0c3fc;
            }
            .wa-sys-pill--none {
                background: #f1f3f5;
                color: #6c757d;
                border-color: #dee2e6;
            }
            .wa-sys-name-link {
                font-weight: 500;
                max-width: 9rem;
            }
            .wa-sys-pills:not(.wa-sys-pills--on-unread) .wa-sys-name-link {
                color: #0d6efd;
            }
            .wa-sys-pills:not(.wa-sys-pills--on-unread) .wa-sys-pill--provider ~ .wa-sys-name-link,
            .wa-sys-pills:not(.wa-sys-pills--on-unread) a.wa-sys-pill--provider + a.wa-sys-name-link {
                color: #6f42c1;
            }
            .wa-hand-pill {
                display: inline-flex;
                align-items: center;
                font-size: 0.65rem;
                font-weight: 600;
                line-height: 1.2;
                padding: 0.2rem 0.55rem;
                border-radius: 999px;
                border: 1px solid transparent;
                white-space: nowrap;
            }
            .wa-hand-pill--ai {
                background: #d1e7dd;
                color: #0f5132;
                border-color: #badbcc;
            }
            .wa-hand-pill--agent {
                background: #fff3cd;
                color: #664d03;
                border-color: #ffecb5;
            }
            .wa-sys-pills--on-unread .wa-sys-pill--customer {
                background: rgba(255, 255, 255, 0.22);
                color: #fff;
                border-color: rgba(255, 255, 255, 0.45);
            }
            .wa-sys-pills--on-unread .wa-sys-pill--provider {
                background: rgba(255, 255, 255, 0.18);
                color: #fff;
                border-color: rgba(255, 255, 255, 0.4);
            }
            .wa-sys-pills--on-unread .wa-sys-pill--none {
                background: rgba(255, 255, 255, 0.15);
                color: rgba(255, 255, 255, 0.92);
                border-color: rgba(255, 255, 255, 0.35);
            }
            .wa-sys-pills--on-unread .wa-sys-name-link {
                color: #fff !important;
                text-decoration: underline !important;
                text-underline-offset: 2px;
            }
            .wa-hand-pill--on-unread.wa-hand-pill--ai {
                background: rgba(255, 255, 255, 0.22);
                color: #fff;
                border-color: rgba(255, 255, 255, 0.45);
            }
            .wa-hand-pill--on-unread.wa-hand-pill--agent {
                background: rgba(255, 255, 255, 0.2);
                color: #fff;
                border-color: rgba(255, 255, 255, 0.4);
            }
            .wa-chat-preview {
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
                line-height: 1.35;
                word-break: break-word;
            }
            .wa-chat-item-row3-time {
                font-size: 0.7rem;
                white-space: nowrap;
            }
            .wa-chat-item-lead-counts {
                font-size: 0.68rem;
                line-height: 1.35;
                word-break: break-word;
            }
            .wa-conversation-header {
                border-bottom: 1px solid var(--bs-border-color, #dee2e6);
                overflow: visible;
            }
            .wa-conversation-header .wa-header-title {
                max-width: 100%;
            }
            .wa-conv-header-primary {
                display: flex;
                flex-wrap: nowrap;
                align-items: center;
                gap: 0.4rem;
                min-width: 0;
                overflow-x: auto;
                scrollbar-width: none;
            }
            .wa-conv-header-primary::-webkit-scrollbar {
                display: none;
            }
            .wa-conv-header-identity {
                min-width: 0;
            }
            .wa-conv-header-sys-pills {
                line-height: 1.2;
                flex-shrink: 0;
            }
            .wa-conv-header-primary #whatsapp-chat-handled-pill,
            .wa-conv-header-primary #whatsapp-chat-status-slot {
                flex-shrink: 0;
            }
            .wa-conv-header-primary .wa-header-title {
                flex-shrink: 0;
                white-space: nowrap;
            }
            .wa-conv-header-primary .wa-chat-status-ctl .btn {
                padding: 0.2rem 0.5rem;
                font-size: 0.72rem;
                line-height: 1.3;
            }
            .wa-conv-header-tags-mobile .wa-chat-tag-pill {
                font-size: 0.7rem;
            }
            @media (min-width: 992px) {
                .wa-conversation-header .wa-header-title {
                    max-width: min(100%, 560px);
                }
            }
            @media (min-width: 768px) {
                .wa-conversation-header--responsive .wa-conversation-header-row2 {
                    align-self: stretch;
                    width: 100%;
                }
                .wa-conversation-header--responsive #wa-conv-header-extended {
                    display: none !important;
                }
            }
            /*
             * Session-closed UI (banner + WABA template) must not grow the split row: messages shrink + scroll;
             * footer blocks scroll internally if needed.
             */
            /* flex-basis must be 0% (not auto) or the panel's min size follows message content and kills inner scroll. */
            .wa-chat-main-panel.card {
                overflow: hidden;
            }
            .wa-chat-main-panel #whatsapp-chat-panel:not(.d-none) {
                display: flex !important;
                flex-direction: column;
                flex: 1 1 0%;
                height: 0;
                min-height: 0;
                overflow-x: hidden;
                overflow-y: hidden;
            }
            @media (min-width: 768px) {
                .wa-whatsapp-chats-split-page .wa-chats-split-layout .wa-chat-main-panel #whatsapp-chat-panel {
                    overflow: hidden;
                }
            }
            /*
             * Scroll container: use block layout here — display:flex on the scrollport often breaks
             * overflow scrolling when a flex child has min-height:auto (content-sized).
             */
            .wa-chat-main-panel #whatsapp-chat-messages {
                flex: 1 1 0%;
                height: 0;
                min-height: 0;
                overflow-x: hidden;
                overflow-y: auto;
                -webkit-overflow-scrolling: touch;
                overscroll-behavior-y: contain;
                touch-action: pan-y;
                position: relative;
                display: block;
            }
            /* Stacked layout: row height is not capped like the md+ split row; bound the thread so it scrolls inside. */
            @media (max-width: 767.98px) {
                .wa-whatsapp-chats-split-page .wa-chats-split-layout {
                    flex: 1 1 auto;
                    min-height: 0;
                    display: flex;
                    flex-direction: column;
                }
                .wa-whatsapp-chats-split-page .wa-chat-main-panel #whatsapp-chat-messages {
                    max-height: none;
                }
                /*
                 * WhatsApp-like mobile: chat list fills the screen; opening a thread hides the list
                 * and shows the conversation full-width (not a narrow column beside the list).
                 */
                .wa-whatsapp-chats-split-page .wa-chats-split-layout > .wa-chat-column {
                    display: none !important;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout.wa-mobile-thread-open > .whatsapp-active-list-container {
                    display: none !important;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout.wa-mobile-thread-open > .wa-chat-column {
                    display: flex !important;
                    flex: 1 1 auto;
                    width: 100%;
                    max-width: 100%;
                    min-height: 0;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout.wa-mobile-thread-open > .wa-chat-column > .card {
                    flex: 1 1 auto;
                    min-height: 0;
                    height: 100%;
                    max-height: none;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout.wa-mobile-thread-open #whatsapp-chat-panel {
                    flex: 1 1 auto !important;
                    min-height: 0;
                    display: flex !important;
                    flex-direction: column;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout.wa-mobile-thread-open .wa-chat-main-panel #whatsapp-chat-messages {
                    max-height: none !important;
                    flex: 1 1 0% !important;
                    min-height: 12rem;
                }
                /* Override / assign-back: pinned above composer on mobile; header slot hidden. */
                .wa-conversation-header--responsive #whatsapp-chat-override-slot {
                    display: none !important;
                }
                .wa-chat-handoff-mobile-bar:not(.wa-handoff-mobile-visible) {
                    display: none !important;
                }
                .wa-chat-handoff-mobile-bar.wa-handoff-mobile-visible {
                    display: block !important;
                    flex-shrink: 0;
                }
                #whatsapp-chat-override-slot-mobile .btn {
                    width: 100%;
                }
                /* Mobile: tag pills under primary line; manage tags stays in row2 below actions. */
                .wa-conversation-header-row2 #whatsapp-chat-tags-row {
                    display: none !important;
                }
                .wa-conversation-header-row2 .wa-conv-tags-label {
                    display: none !important;
                }
                .wa-whatsapp-chats-split-page .wa-conversation-header-row2 {
                    justify-content: flex-end;
                    padding-top: 0.25rem;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout:not(.wa-mobile-thread-open) > .whatsapp-active-list-container {
                    display: flex;
                    flex-direction: column;
                    min-height: 0;
                }
                .wa-whatsapp-chats-split-page .wa-chats-split-layout:not(.wa-mobile-thread-open) > .whatsapp-active-list-container > .card {
                    flex: 1 1 auto;
                    min-height: 0;
                    max-height: none;
                    height: 100%;
                    overflow: hidden;
                }
                /*
                 * Same flex scrollport as md+ split: without height:0 + flex:1 the list grows with
                 * content and overflow-y:auto never engages (especially in fullscreen overflow:hidden).
                 */
                .wa-whatsapp-chats-split-page .wa-chats-split-layout:not(.wa-mobile-thread-open) .wa-active-chat-list-scroll {
                    flex: 1 1 0%;
                    height: 0;
                    min-height: 0;
                    overflow-x: hidden;
                    overflow-y: auto;
                    -webkit-overflow-scrolling: touch;
                    overscroll-behavior-y: contain;
                    touch-action: pan-y;
                }
                body.wa-social-inbox-fullscreen-body .wa-chats-split-layout:not(.wa-mobile-thread-open) {
                    flex: 1 1 auto;
                    min-height: 0;
                    display: flex;
                    flex-direction: column;
                }
                body.wa-social-inbox-fullscreen-body .wa-chats-split-layout:not(.wa-mobile-thread-open) > .whatsapp-active-list-container {
                    flex: 1 1 auto;
                    min-height: 0;
                }
                body.wa-social-inbox-fullscreen-body .wa-chats-split-layout:not(.wa-mobile-thread-open) > .whatsapp-active-list-container > .card {
                    min-height: 0;
                    max-height: none;
                    height: 100%;
                }
            }
            /* Short threads: spacer grows so newest messages sit toward the bottom; long threads: spacer collapses. */
            .wa-chat-main-panel #whatsapp-chat-messages > .wa-chat-messages-inner {
                display: flex;
                flex-direction: column;
                min-height: 100%;
                width: 100%;
                box-sizing: border-box;
                padding-bottom: 0.25rem;
            }
            .wa-chat-main-panel #whatsapp-chat-messages > .wa-chat-messages-inner::before {
                content: '';
                flex: 1 1 0;
                min-height: 0;
            }
            .wa-chat-main-panel #whatsapp-chat-panel > .card-header,
            .wa-chat-main-panel #whatsapp-chat-panel > .card-footer,
            .wa-chat-main-panel #wa-chat-handoff-mobile-bar {
                flex-shrink: 0;
            }
            .wa-chat-main-panel #whatsapp-chat-panel > .card-footer {
                flex: 0 0 auto;
                position: relative;
                z-index: 5;
            }
            .wa-chat-main-panel #wa-waba-template-panel {
                max-height: min(28rem, 55vh);
                overflow-y: auto;
                overflow-x: visible;
                position: relative;
                z-index: 2;
            }
            /* Empty state fills the same vertical space as the open chat panel (no extra min-height mismatch). */
            .wa-chat-main-panel #whatsapp-chat-placeholder {
                flex: 1 1 auto;
                min-height: 0;
            }
            .wa-chat-column {
                min-width: 0;
                flex: 1 1 0%;
            }
            @media (min-width: 768px) {
                .wa-chat-column {
                    min-width: 280px;
                }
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
            .wa-tpl-suggest-item:last-child {
                border-bottom: 0;
            }
            .wa-tpl-suggest-item:hover,
            .wa-tpl-suggest-item.wa-tpl-suggest-item--active {
                background: var(--bs-primary-bg-subtle, #e7f1ff);
            }
            .wa-tpl-suggest-title {
                font-weight: 600;
                font-size: 0.8rem;
                line-height: 1.2;
            }
            .wa-tpl-suggest-preview {
                font-size: 0.72rem;
                color: var(--bs-secondary, #6c757d);
                margin-top: 0.15rem;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .wa-msg-bubble {
                max-width: 94%;
            }
            /* Strips sit flush with the bubble edge (out = right, in = left), not the far row corner. */
            .wa-msg-react-strip,
            .wa-msg-bottom-strip {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 2px;
                width: fit-content;
                max-width: 94%;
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
            .wa-msg-bubble.wa-msg-jump-flash {
                animation: wa-msg-jump-highlight 1.25s ease;
            }
            @keyframes wa-msg-jump-highlight {
                0%, 100% { box-shadow: none; }
                20%, 80% { box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.75); }
            }
            .wa-msg-staff-note {
                max-width: 94%;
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
            /* Fullscreen inbox (new tab): fill viewport; list + conversation use remaining height */
            body.wa-social-inbox-fullscreen-body .wa-si-fs-main .wa-social-inbox-fs-page.main-content {
                flex: 1 1 auto;
                min-height: 0;
                display: flex;
                flex-direction: column;
            }
            .wa-social-inbox-fs-page.wa-whatsapp-chats-split-page.main-content {
                overflow-y: hidden;
                padding-bottom: 0;
            }
            @media (min-width: 768px) {
                .wa-social-inbox-fs-page.wa-whatsapp-chats-split-page .wa-chats-split-layout {
                    flex: 1 1 auto;
                    min-height: 0;
                    height: auto;
                    max-height: none;
                }
            }
            body.wa-social-inbox-fullscreen-body .wa-social-inbox-fs-page > .container-fluid {
                flex: 1 1 auto;
                min-height: 0;
                display: flex;
                flex-direction: column;
            }
            body.wa-social-inbox-fullscreen-body .wa-social-inbox-fs-page .wa-chats-split-layout {
                flex: 1 1 auto;
                min-height: 0;
            }
            /* Fullscreen: compact toolbar stays sticky on mobile. */
            body.wa-social-inbox-fullscreen-body .wa-fs-chrome-wrap .wa-inbox-toolbar-card {
                border-color: rgba(0, 0, 0, 0.08) !important;
            }
            @media (max-width: 767.98px) {
                body.wa-social-inbox-fullscreen-body .wa-fs-chrome-wrap {
                    flex-shrink: 0;
                    align-self: stretch;
                    position: sticky;
                    top: 0;
                    z-index: 1030;
                    background: var(--bs-body-bg, #fff);
                    box-shadow: 0 1px 0 rgba(0, 0, 0, 0.08);
                }
                body.wa-social-inbox-fullscreen-body .wa-social-inbox-fs-page.wa-whatsapp-chats-split-page .wa-fs-chrome-wrap #wa-global-search-default-slot {
                    display: none !important;
                    margin: 0 !important;
                }
            }
            @media (min-width: 768px) {
                body.wa-social-inbox-fullscreen-body .wa-fs-chrome-wrap {
                    display: contents;
                }
            }
            @media (max-width: 767.98px) {
                body.wa-social-inbox-fullscreen-body .wa-chats-split-layout.wa-mobile-thread-open {
                    flex: 1 1 auto;
                    min-height: 0;
                    display: flex;
                    flex-direction: column;
                }
                body.wa-social-inbox-fullscreen-body .wa-chats-split-layout.wa-mobile-thread-open > .wa-chat-column {
                    flex: 1 1 auto;
                    min-height: 0;
                }
                body.wa-social-inbox-fullscreen-body .wa-chats-split-layout.wa-mobile-thread-open > .wa-chat-column > .card {
                    min-height: 0;
                    flex: 1 1 auto;
                }
            }
        </style>
    <?php endif; ?>
        @include('whatsappmodule::admin.partials.social-inbox-page-surface-css')
@endpush

@section('content')
    @php
        $waFs = !empty($fullscreen);
        $waCh = request()->route('channel') ?? 'whatsapp';
        $waFsQuery = $waFs ? ['fullscreen' => 1] : [];
        $waExitQ = collect(request()->query())->except('fullscreen')->all();
        $waExitFullscreenUrl = route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh], $waExitQ));
        // UI only: clip Indian mobiles to 10 digits; keep full international numbers otherwise.
        $displayPhone = function ($phone) {
            return \Modules\WhatsAppModule\Support\WhatsAppPhoneDisplay::format($phone);
        };
        $waInboxCh = request()->route('channel') ?? 'whatsapp';
        $socialInboxChannel = $waInboxCh;
    @endphp
    @push('script')
        <script src="{{ asset('assets/whatsapp-module/js/wa-phone-display.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-phone-display.js')) ?: 1 }}"></script>
    @endpush
    <div class="main-content social-inbox-page social-inbox-page--{{ $socialInboxChannel }} {{ $waFs ? 'wa-social-inbox-fs-page' : '' }} {{ in_array(($tab ?? ''), ['chats', 'human_support'], true) ? 'wa-whatsapp-chats-split-page' : '' }}">
        <div class="container-fluid {{ $waFs ? 'py-2' : '' }}">
            @php
                $waSearchableTabs = ['chats', 'human_support', 'leads', 'bookings', 'users', 'quick_replies', 'chat_config'];
                $waShowSearch = in_array($tab ?? '', $waSearchableTabs, true);
                $waFacetCount = 0;
                $waPendingBookingsCount = \App\Support\AdminMenuCounts::pendingSocialBookings($waCh);
                $waPendingProviderLeadsCount = \App\Support\AdminMenuCounts::pendingSocialProviderLeads($waCh);
                if (in_array($tab ?? '', ['chats', 'human_support'], true)) {
                    $_hf = $handlerFilters ?? [];
                    $_st = $chatStatusIdsFilter ?? [];
                    $_bk = $chatStatusBucketsFilter ?? [];
                    $_ur = array_unique($unreadStateFilter ?? []);
                    $_sk = $systemKindsFilter ?? [];
                    $waFacetCount = (int) (count($_hf) > 0)
                        + (int) (count($_st) > 0)
                        + (int) (count($_bk) === 1)
                        + (int) (count($chatTagIdsFilter ?? []) > 0)
                        + (int) (count($_ur) === 1)
                        + (int) (count($_sk) > 0)
                        + (int) (request()->filled('last_inbound_from') || request()->filled('last_inbound_to'))
                        + (int) (request()->filled('chat_started_from') || request()->filled('chat_started_to'));
                }
            @endphp
            @if($waFs)
                <div class="wa-fs-chrome-wrap">
            @endif
            <div class="card card-body wa-inbox-toolbar-card">
                <div class="d-flex flex-wrap align-items-center wa-inbox-toolbar-row">
                    @unless($waFs)
                        <ul class="nav nav--tabs wa-inbox-tabs-compact mb-0 flex-shrink-0">
                            <li class="nav-item">
                                <a class="nav-link {{ ($tab ?? '') === 'chats' ? 'active' : '' }}"
                                   href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'chats'], $waFsQuery)) }}">
                                    {{ translate('Active Chats') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ ($tab ?? '') === 'human_support' ? 'active' : '' }}"
                                   href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'human_support'], $waFsQuery)) }}">
                                    {{ translate('Human support') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ ($tab ?? '') === 'leads' ? 'active' : '' }}"
                                   href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'leads'], $waFsQuery)) }}">
                                    {{ translate('Provider Leads') }}
                                    @if($waPendingProviderLeadsCount > 0)
                                        <span class="badge-count ms-1 align-middle">{{ $waPendingProviderLeadsCount }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ ($tab ?? '') === 'bookings' ? 'active' : '' }}"
                                   href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'bookings'], $waFsQuery)) }}">
                                    {{ translate('Bookings') }}
                                    @if($waPendingBookingsCount > 0)
                                        <span class="badge-count ms-1 align-middle">{{ $waPendingBookingsCount }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ ($tab ?? '') === 'users' ? 'active' : '' }}"
                                   href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'users'], $waFsQuery)) }}">
                                    {{ translate('WhatsApp Users') }}
                                </a>
                            </li>
                            @can('whatsapp_message_template_update')
                                <li class="nav-item">
                                    <a class="nav-link {{ ($tab ?? '') === 'quick_replies' ? 'active' : '' }}"
                                       href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'quick_replies'], $waFsQuery)) }}">
                                        {{ translate('WhatsApp_quick_replies_tab') }}
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ ($tab ?? '') === 'chat_config' ? 'active' : '' }}"
                                       href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'chat_config'], $waFsQuery)) }}">
                                        {{ translate('whatsapp_chat_configuration') }}
                                    </a>
                                </li>
                            @endcan
                        </ul>
                    @else
                        <ul class="nav nav-pills wa-si-fs-pills wa-inbox-tabs-compact mb-0 flex-shrink-0">
                            <li class="nav-item">
                                <a class="nav-link {{ ($tab ?? '') === 'chats' ? 'active' : '' }}"
                                   href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'chats'], $waFsQuery)) }}">
                                    {{ translate('Active Chats') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ ($tab ?? '') === 'human_support' ? 'active' : '' }}"
                                   href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => $waCh, 'tab' => 'human_support'], $waFsQuery)) }}">
                                    {{ translate('Human support') }}
                                </a>
                            </li>
                        </ul>
                    @endunless

                    <div class="wa-inbox-toolbar-end d-flex align-items-center flex-shrink-0 ms-auto">
                    @if($waShowSearch)
                        <div id="wa-global-search-default-slot" class="wa-inbox-toolbar-search min-w-0">
                            <div class="wa-global-search-card position-relative">
                                <input type="search"
                                       id="wa-global-search"
                                       class="form-control"
                                       placeholder="{{ translate('Search here') }}…"
                                       autocomplete="off"
                                       aria-label="{{ translate('Search here') }}"
                                       aria-autocomplete="list"
                                       aria-controls="wa-global-search-dropdown">
                                <div id="wa-global-search-dropdown"
                                     class="list-group position-absolute w-100 shadow-sm mt-1 rounded border bg-white"
                                     style="z-index: 25; max-height: 420px; overflow-y: auto; display: none;"
                                     role="listbox"></div>
                            </div>
                        </div>
                    @endif

                    <div class="wa-inbox-toolbar-actions d-flex align-items-center flex-shrink-0">
                        @unless($waFs)
                            @if(in_array(($tab ?? ''), ['chats', 'human_support'], true))
                                <a href="{{ request()->fullUrlWithQuery(['fullscreen' => '1']) }}"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                   title="{{ translate('whatsapp_fullscreen_chat') }}">
                                    <span class="material-icons">open_in_new</span>
                                    <span class="d-none d-lg-inline">{{ translate('whatsapp_fullscreen_chat') }}</span>
                                </a>
                            @endif
                        @else
                            <a href="{{ $waExitFullscreenUrl }}"
                               class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                               title="{{ translate('whatsapp_exit_fullscreen') }}">
                                <span class="material-icons">fullscreen_exit</span>
                                <span class="d-none d-lg-inline">{{ translate('whatsapp_exit_fullscreen') }}</span>
                            </a>
                        @endunless
                    </div>
                    </div>
                </div>
            </div>
            @if($waFs)
                </div>{{-- .wa-fs-chrome-wrap: compact toolbar stays visible on mobile fullscreen --}}
            @endif
            @if($waShowSearch)
                @if(in_array($tab ?? '', ['chats', 'human_support'], true))
                    <div class="offcanvas offcanvas-top wa-mobile-search-offcanvas border-bottom shadow-sm"
                         tabindex="-1"
                         id="wa-mobile-search-offcanvas"
                         aria-labelledby="wa-mobile-search-offcanvas-label"
                         style="height: auto; max-height: min(90dvh, 640px);">
                        <div class="offcanvas-header py-2 border-bottom">
                            <h5 class="offcanvas-title mb-0" id="wa-mobile-search-offcanvas-label">{{ translate('Search here') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
                        </div>
                        <div class="offcanvas-body pt-3" id="wa-mobile-search-offcanvas-body"></div>
                    </div>
                @endif
                @if(in_array($tab ?? '', ['chats', 'human_support'], true))
                    <input type="hidden" id="wa-initial-open-phone" value="{{ e(request()->query('phone', '')) }}">
                    <input type="hidden" id="wa-initial-focus-message-id" value="{{ e(request()->query('focus_message_id', '')) }}">

                    @php
                        $chatStatusesForFilter = $chatStatusesForFilter ?? collect();
                        $chatTagsForFilter = $chatTagsForFilter ?? collect();
                        $chatTagIdsFilter = $chatTagIdsFilter ?? [];
                        $chatStatusIdsFilter = $chatStatusIdsFilter ?? [];
                        $chatStatusBucketsFilter = $chatStatusBucketsFilter ?? [];
                        $handlerFilters = $handlerFilters ?? [];
                        $unreadStateFilter = $unreadStateFilter ?? [];
                        $systemKindsFilter = $systemKindsFilter ?? [];
                    @endphp

                    <div class="offcanvas offcanvas-end border-start shadow-sm"
                         tabindex="-1"
                         id="wa-chats-filters-offcanvas"
                         aria-labelledby="wa-chats-filters-offcanvas-label"
                         style="width: min(100vw, 440px); max-width: 100%;">
                        <div class="offcanvas-header border-bottom">
                            <h5 class="offcanvas-title mb-0" id="wa-chats-filters-offcanvas-label">{{ translate('Filters') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
                        </div>
                        <div class="offcanvas-body d-flex flex-column">
                            <form method="get" action="{{ route('admin.whatsapp.conversations.index', ['channel' => request()->route('channel') ?? 'whatsapp']) }}" class="d-flex flex-column flex-grow-1 gap-3">
                                <input type="hidden" name="tab" value="{{ $tab ?? 'chats' }}">
                                @if($waFs)
                                    <input type="hidden" name="fullscreen" value="1">
                                @endif

                                <div>
                                    <label class="form-label fw-semibold" for="wa-filter-assignee">{{ translate('Assignee') }}</label>
                                    <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_assignee_hint') }}</p>
                                    <select class="form-select wa-chats-filter-select2 js-select js-select-multi"
                                            id="wa-filter-assignee"
                                            name="handlers[]"
                                            multiple
                                            data-placeholder="{{ translate('All') }}"
                                            data-allow-clear="1">
                                        @foreach(($chatHandlers ?? []) as $h)
                                            @if(($h['key'] ?? '') === 'all')
                                                @continue
                                            @endif
                                            <option value="{{ e($h['key']) }}" {{ in_array((string) ($h['key'] ?? ''), $handlerFilters, true) ? 'selected' : '' }}>
                                                {{ $h['label'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="form-label fw-semibold" for="wa-filter-system">{{ translate('whatsapp_chat_filters_system_label') }}</label>
                                    <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_system_hint') }}</p>
                                    <select class="form-select wa-chats-filter-select2 js-select js-select-multi"
                                            id="wa-filter-system"
                                            name="system_kinds[]"
                                            multiple
                                            data-placeholder="{{ translate('All') }}"
                                            data-allow-clear="1">
                                        <option value="none" {{ in_array('none', $systemKindsFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_filter_system_none') }}</option>
                                        <option value="customer" {{ in_array('customer', $systemKindsFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_filter_system_customer') }}</option>
                                        <option value="provider" {{ in_array('provider', $systemKindsFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_filter_system_provider') }}</option>
                                        <option value="both" {{ in_array('both', $systemKindsFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_filter_system_both') }}</option>
                                    </select>
                                </div>

                                <div>
                                    <span class="form-label fw-semibold d-block">{{ translate('whatsapp_chat_filters_last_inbound') }}</span>
                                    <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_last_inbound_hint') }}</p>
                                    <div class="row g-2">
                                        <div class="col-12 col-sm-6">
                                            <label class="form-label small mb-0" for="wa-filter-last-in-from">{{ translate('whatsapp_date_from') }}</label>
                                            <input type="date"
                                                   class="form-control form-control-sm"
                                                   id="wa-filter-last-in-from"
                                                   name="last_inbound_from"
                                                   value="{{ e(request('last_inbound_from', '')) }}">
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <label class="form-label small mb-0" for="wa-filter-last-in-to">{{ translate('whatsapp_date_to') }}</label>
                                            <input type="date"
                                                   class="form-control form-control-sm"
                                                   id="wa-filter-last-in-to"
                                                   name="last_inbound_to"
                                                   value="{{ e(request('last_inbound_to', '')) }}">
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <span class="form-label fw-semibold d-block">{{ translate('whatsapp_chat_filters_chat_started') }}</span>
                                    <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_chat_started_hint') }}</p>
                                    <div class="row g-2">
                                        <div class="col-12 col-sm-6">
                                            <label class="form-label small mb-0" for="wa-filter-started-from">{{ translate('whatsapp_date_from') }}</label>
                                            <input type="date"
                                                   class="form-control form-control-sm"
                                                   id="wa-filter-started-from"
                                                   name="chat_started_from"
                                                   value="{{ e(request('chat_started_from', '')) }}">
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <label class="form-label small mb-0" for="wa-filter-started-to">{{ translate('whatsapp_date_to') }}</label>
                                            <input type="date"
                                                   class="form-control form-control-sm"
                                                   id="wa-filter-started-to"
                                                   name="chat_started_to"
                                                   value="{{ e(request('chat_started_to', '')) }}">
                                        </div>
                                    </div>
                                </div>

                                @if($chatStatusesForFilter->isNotEmpty())
                                    <div>
                                        <label class="form-label fw-semibold" for="wa-filter-status">{{ translate('whatsapp_chat_status') }}</label>
                                        <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_status_hint') }}</p>
                                        <select class="form-select wa-chats-filter-select2 js-select js-select-multi"
                                                id="wa-filter-status"
                                                name="chat_status_ids[]"
                                                multiple
                                                data-placeholder="{{ translate('All') }}"
                                                data-allow-clear="1">
                                            @foreach($chatStatusesForFilter as $st)
                                                <option value="{{ (int) $st->id }}"
                                                    {{ in_array((int) $st->id, $chatStatusIdsFilter, true) ? 'selected' : '' }}>
                                                    {{ e($st->name) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif

                                <div>
                                    <label class="form-label fw-semibold" for="wa-filter-bucket">{{ translate('whatsapp_chat_filters_bucket') }}</label>
                                    <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_bucket_hint') }}</p>
                                    <select class="form-select wa-chats-filter-select2 js-select js-select-multi"
                                            id="wa-filter-bucket"
                                            name="chat_status_buckets[]"
                                            multiple
                                            data-placeholder="{{ translate('All') }}"
                                            data-allow-clear="1">
                                        <option value="open" {{ in_array('open', $chatStatusBucketsFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_bucket_open') }}</option>
                                        <option value="closed" {{ in_array('closed', $chatStatusBucketsFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_bucket_closed') }}</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="form-label fw-semibold" for="wa-filter-unread">{{ translate('whatsapp_chat_filters_read_state') }}</label>
                                    <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_read_hint') }}</p>
                                    <select class="form-select wa-chats-filter-select2 js-select js-select-multi"
                                            id="wa-filter-unread"
                                            name="unread_state[]"
                                            multiple
                                            data-placeholder="{{ translate('All') }}"
                                            data-allow-clear="1">
                                        <option value="unread" {{ in_array('unread', $unreadStateFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_filter_has_unread') }}</option>
                                        <option value="read" {{ in_array('read', $unreadStateFilter, true) ? 'selected' : '' }}>{{ translate('whatsapp_filter_no_unread') }}</option>
                                    </select>
                                </div>

                                @if($chatTagsForFilter->isNotEmpty())
                                    <div class="flex-grow-1 d-flex flex-column min-h-0">
                                        <label class="form-label fw-semibold" for="wa-filter-tags">{{ translate('whatsapp_chat_tags_label') }}</label>
                                        <p class="small text-muted mb-2">{{ translate('whatsapp_chat_filters_tags_hint') }}</p>
                                        <select class="form-select wa-chats-filter-select2 js-select js-select-multi"
                                                id="wa-filter-tags"
                                                name="chat_tag_ids[]"
                                                multiple
                                                data-placeholder="{{ translate('All') }}"
                                                data-allow-clear="1">
                                            @foreach($chatTagsForFilter as $tg)
                                                @php $tid = (int) $tg->id; @endphp
                                                <option value="{{ $tid }}" {{ in_array($tid, $chatTagIdsFilter, true) ? 'selected' : '' }}>
                                                    {{ e($tg->name) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif

                                @if($chatStatusesForFilter->isEmpty() && $chatTagsForFilter->isEmpty())
                                    <p class="text-muted small mb-0">{{ translate('whatsapp_chat_filters_unconfigured') }}</p>
                                @endif

                                <div class="mt-auto d-flex flex-wrap gap-2 pt-2 border-top">
                                    <button type="submit" class="btn btn--primary">{{ translate('apply') }}</button>
                                    <a href="{{ route('admin.whatsapp.conversations.index', array_merge(['channel' => request()->route('channel') ?? 'whatsapp', 'tab' => $tab ?? 'chats'], $waFsQuery)) }}"
                                       class="btn btn-outline-secondary">{{ translate('Clear_all_Filter') }}</a>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif
            @endif

            {{-- Tab: Active Chats / Human support — left: scrollable list, right: open chat --}}
            <?php if (($tab ?? '') === 'chats' || ($tab ?? '') === 'human_support'): ?>
                <div class="row g-2 align-items-stretch wa-chats-split-layout">
                    <?php
                        $waListFilteredTotal = (int) ($chatCounts['filtered_total'] ?? $chatCounts['total'] ?? 0);
                        $waActiveUnreadFilter = '';
                        if (count($unreadStateFilter ?? []) === 1) {
                            $waActiveUnreadFilter = (string) $unreadStateFilter[0];
                        }
                        $waFilterAllLabel = str_replace(':count', (string) (int) ($chatCounts['total'] ?? 0), translate('whatsapp_active_chats_filter_all'));
                        $waFilterUnreadLabel = str_replace(':count', (string) (int) ($chatCounts['unread'] ?? 0), translate('whatsapp_active_chats_filter_unread'));
                    ?>
                    <div class="col-12 col-md-5 col-lg-4 col-xl-4 whatsapp-active-list-container wa-chats-split-col"
                         data-total="{{ $waListFilteredTotal }}"
                         data-unread="{{ (int) ($chatCounts['unread'] ?? 0) }}"
                         data-unread-filter="{{ e($waActiveUnreadFilter) }}"
                         data-loaded="{{ (int) ($chats ?? collect())->count() }}"
                         data-page="1"
                         data-has-more="{{ $waListFilteredTotal > ((int) ($chats ?? collect())->count()) ? '1' : '0' }}">
                        <div class="card h-100 d-flex flex-column wa-min-h-0">
                            <div class="card-header py-1 wa-active-chat-list-toolbar d-flex align-items-center justify-content-between gap-2 flex-nowrap min-w-0 w-100">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <strong class="flex-shrink-0 d-none d-sm-inline">{{ !empty($humanSupportTab ?? false) ? translate('Human support requests') : translate('Chats') }}</strong>
                                    <div id="wa-active-chat-counts" class="wa-active-chat-count-filters flex-shrink-0" role="group" aria-label="{{ translate('whatsapp_chat_filters_read_state') }}">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary wa-chat-read-filter-btn{{ $waActiveUnreadFilter === '' ? ' active' : '' }}"
                                                id="wa-active-chat-filter-all"
                                                data-unread-state="">
                                            {{ $waFilterAllLabel }}
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger wa-chat-read-filter-btn{{ $waActiveUnreadFilter === 'unread' ? ' active' : '' }}"
                                                id="wa-active-chat-filter-unread"
                                                data-unread-state="unread">
                                            {{ $waFilterUnreadLabel }}
                                        </button>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-shrink-0 wa-active-chat-list-toolbar-end">
                                    <button type="button"
                                            id="wa-mobile-list-search-open"
                                            class="btn btn-light border d-md-none d-inline-flex align-items-center justify-content-center rounded-circle p-2"
                                            data-bs-toggle="offcanvas"
                                            data-bs-target="#wa-mobile-search-offcanvas"
                                            aria-controls="wa-mobile-search-offcanvas"
                                            title="{{ translate('Search here') }}"
                                            aria-label="{{ translate('Search here') }}">
                                        <span class="material-icons" style="font-size: 20px; line-height: 1;">search</span>
                                    </button>
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm wa-chat-list-filter-btn d-inline-flex align-items-center gap-1 flex-shrink-0"
                                            data-bs-toggle="offcanvas"
                                            data-bs-target="#wa-chats-filters-offcanvas"
                                            aria-controls="wa-chats-filters-offcanvas">
                                        {{ translate('Filters') }}
                                        @if(($waFacetCount ?? 0) > 0)
                                            <span class="badge bg-primary rounded-pill">{{ $waFacetCount }}</span>
                                        @endif
                                    </button>
                                </div>
                            </div>
                            <div class="card-body p-0 wa-active-chat-list-scroll">
                                <?php $chatCollection = $chats ?? collect(); ?>
                                <div id="wa-active-chat-items">
                                <?php if ($chatCollection->isNotEmpty()): ?>
                                    @include('whatsappmodule::admin.conversations.partials.active-chat-items', [
                                        'chats' => $chatCollection,
                                        'displayPhone' => $displayPhone,
                                        'humanSupportTab' => $humanSupportTab ?? false,
                                        'selectedPhone' => request()->query('phone', ''),
                                    ])
                                <?php else: ?>
                                    <div class="p-4 text-center text-muted wa-no-chats-msg">{{ !empty($humanSupportTab ?? false) ? translate('No human support requests') : translate('No active chats') }}</div>
                                <?php endif; ?>
                                </div>
                                <div id="wa-active-chat-list-footer" class="px-3 py-2 text-center small text-muted{{ ($chatCollection->isEmpty() || $waListFilteredTotal <= $chatCollection->count()) ? ' d-none' : '' }}">
                                    <div id="wa-active-chat-remaining">
                                        @if($chatCollection->isNotEmpty() && $waListFilteredTotal > $chatCollection->count())
                                            {{ str_replace(':count', (string) max(0, $waListFilteredTotal - $chatCollection->count()), translate('whatsapp_active_chats_remaining')) }}
                                        @endif
                                    </div>
                                    <div id="wa-active-chat-loading" class="d-none">
                                        <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                                        {{ translate('Loading…') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-7 col-lg-8 col-xl-8 wa-chat-column wa-chats-split-col">
                        <div class="card h-100 d-flex flex-column wa-chat-main-panel wa-min-h-0">
                            <div id="whatsapp-chat-placeholder" class="card-body d-flex align-items-center justify-content-center flex-grow-1 text-muted wa-min-h-0">
                                <span>{{ translate('Select a chat') }}</span>
                            </div>
                            <div id="whatsapp-chat-panel" class="d-none flex-column flex-grow-1 w-100 wa-min-h-0">
                                <div class="card-header wa-conversation-header wa-conversation-header--responsive py-1 d-flex flex-column flex-md-row flex-md-wrap align-items-stretch align-items-md-center gap-1">
                                    <div class="d-flex flex-nowrap align-items-center gap-2 w-100 wa-conv-header-top-row min-w-0">
                                        <button type="button"
                                                id="wa-mobile-back-to-chats"
                                                class="btn btn-light border wa-mobile-back-chats-btn d-md-none flex-shrink-0 rounded-circle p-2"
                                                aria-label="{{ translate('back') }}"
                                                title="{{ translate('back') }}">
                                            <span class="material-icons" style="font-size: 22px; line-height: 1;">arrow_back</span>
                                        </button>
                                        <div class="wa-conv-header-primary flex-grow-1 min-w-0">
                                            <strong id="whatsapp-chat-phone-line" class="mb-0 wa-header-title"></strong>
                                            <span id="whatsapp-chat-system-pills" class="wa-conv-header-sys-pills d-inline-flex align-items-center gap-1"></span>
                                            <span id="whatsapp-chat-handled-pill" class="d-inline-flex align-items-center"></span>
                                            <span id="whatsapp-chat-status-slot" class="d-inline-flex align-items-center"></span>
                                        </div>
                                        <div id="wa-conv-header-actions-desktop-slot" class="wa-conv-header-actions-slot d-none d-md-flex align-items-center flex-shrink-0 ms-auto">
                                            <div id="wa-conv-header-actions-wrap" class="d-flex flex-wrap align-items-center justify-content-end gap-1 wa-conv-header-slot-row">
                                                <span id="whatsapp-chat-view-leads-slot" class="flex-shrink-0"></span>
                                                <span id="whatsapp-chat-override-slot"></span>
                                                <span id="whatsapp-chat-delete-slot"></span>
                                                <div id="whatsapp-chat-actions" class="d-flex flex-wrap align-items-center gap-1"></div>
                                            </div>
                                        </div>
                                        <button type="button"
                                                id="wa-mobile-chat-search-open"
                                                class="btn btn-light border d-none flex-shrink-0 rounded-circle p-2 wa-mobile-chat-search-open"
                                                data-bs-toggle="offcanvas"
                                                data-bs-target="#wa-mobile-search-offcanvas"
                                                aria-controls="wa-mobile-search-offcanvas"
                                                title="{{ translate('whatsapp_mobile_chat_search_open') }}"
                                                aria-label="{{ translate('whatsapp_mobile_chat_search_open') }}">
                                            <span class="material-icons" style="font-size: 20px; line-height: 1;">search</span>
                                        </button>
                                        <button type="button"
                                                id="wa-conv-header-more-btn"
                                                class="btn btn-light border d-md-none flex-shrink-0 rounded-circle p-2"
                                                data-bs-toggle="collapse"
                                                data-bs-target="#wa-conv-header-extended"
                                                aria-expanded="false"
                                                aria-controls="wa-conv-header-extended"
                                                title="{{ translate('whatsapp_mobile_thread_options') }}"
                                                aria-label="{{ translate('whatsapp_mobile_thread_options') }}">
                                            <span class="material-icons" style="font-size: 20px; line-height: 1;">tune</span>
                                        </button>
                                    </div>
                                    <div id="whatsapp-chat-ad-attribution" class="d-none fz-12 text-muted w-100 px-1"></div>
                                    <div id="whatsapp-chat-tags-row-mobile" class="wa-conv-header-tags-mobile d-md-none flex-wrap align-items-center gap-1 min-w-0 w-100 px-1 d-none"></div>
                                    <div id="wa-conv-header-extended" class="collapse wa-conv-header-extended d-md-none w-100">
                                        <div id="wa-conv-header-actions-mobile-slot" class="wa-conv-header-extended-inner"></div>
                                    </div>
                                    <div class="wa-conversation-header-row2 d-none align-items-center gap-1 w-100">
                                        <span class="small text-muted flex-shrink-0 wa-conv-tags-label">{{ translate('whatsapp_chat_tags_label') }}</span>
                                        <div id="whatsapp-chat-tags-row" class="d-flex flex-wrap align-items-center gap-1 flex-grow-1 min-w-0"></div>
                                        <div class="flex-shrink-0 position-relative wa-manage-tags-wrap ms-auto">
                                            <button type="button" id="wa-manage-tags-btn" class="btn btn-sm btn-outline-secondary{{ auth()->check() && auth()->user()->can('whatsapp_chat_manage_tags') ? '' : ' d-none' }}">{{ translate('whatsapp_manage_tags') }}</button>
                                            <div id="wa-manage-tags-panel" class="d-none border rounded bg-white shadow-sm p-2 position-absolute end-0 mt-1" style="z-index: 1055; min-width: 260px; max-height: 320px;">
                                                <div class="form-label small mb-1" id="wa-manage-tags-field-label">{{ translate('whatsapp_manage_tags') }}</div>
                                                <div id="wa-manage-tags-checkboxes" class="d-flex flex-column gap-1 border rounded p-2 bg-light" style="max-height: 220px; overflow-y: auto;" role="group" aria-labelledby="wa-manage-tags-field-label"></div>
                                                <div class="d-flex justify-content-end gap-1 mt-2">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="wa-manage-tags-cancel">{{ translate('Cancel') }}</button>
                                                    <button type="button" class="btn btn-sm btn--primary" id="wa-manage-tags-save">{{ translate('save') }}</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div id="whatsapp-chat-messages" class="card-body flex-grow-1 wa-min-h-0 p-0">
                                    <div class="wa-chat-messages-inner px-3 pt-2"></div>
                                </div>
                                <div id="wa-chat-handoff-mobile-bar" class="wa-chat-handoff-mobile-bar d-md-none border-top px-3 py-2 bg-body">
                                    <span id="whatsapp-chat-override-slot-mobile" class="d-grid"></span>
                                </div>
                                <?php if(auth()->check() && auth()->user()->can('whatsapp_chat_send_message')): ?>
                                    <div class="card-footer border-top wa-chat-reply-footer">
                                        <div id="wa-waba-template-panel" class="mb-2 d-none">
                                            @include('whatsappmodule::admin.conversations._waba_template_picker')
                                        </div>
                                        <div id="wa-reply-session-open-block">
                                        <div id="wa-conv-tpl-wrap" class="mb-2 px-1 wa-conv-tpl-row d-none">
                                            <div id="wa-conv-tpl-chips" class="d-flex flex-wrap align-items-center gap-1"></div>
                                        </div>
                                        <form id="whatsapp-reply-form" class="d-flex flex-column w-100">
                                            @csrf
                                            <input type="hidden" name="phone" id="whatsapp-reply-phone" value="">
                                            <input type="hidden" name="reply_to_wa_message_id" id="wa-reply-to-wa-id" value="">
                                            <div id="wa-reply-quote-bar" class="mb-2 d-none w-100 small border-start border-3 border-primary ps-2 py-1 bg-light rounded-end">
                                                <div class="d-flex justify-content-between align-items-start gap-2">
                                                    <div class="min-w-0 flex-grow-1">
                                                        <div class="text-muted fz-11">{{ translate('WhatsApp_replying_to') }}</div>
                                                        <div id="wa-reply-quote-text" class="text-break"></div>
                                                    </div>
                                                    <button type="button" class="btn-close btn-sm flex-shrink-0 mt-0" id="wa-reply-quote-clear" aria-label="{{ translate('close') }}"></button>
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center gap-2 w-100">
                                            <button type="button"
                                                    class="btn btn-link text-decoration-none p-0 d-flex align-items-center justify-content-center"
                                                    id="wa-emoji-toggle"
                                                    style="width: 40px; height: 40px;"
                                                    title="{{ translate('Insert emoji') }}">
                                                😊
                                            </button>

                                            <label class="btn btn-link text-decoration-none p-0 d-flex align-items-center justify-content-center mb-0"
                                                   for="wa-attachment-input"
                                                   style="width: 40px; height: 40px;"
                                                   title="{{ translate('Attach file') }}">
                                                📎
                                            </label>
                                            <button type="button"
                                                    class="btn wa-tp-open-btn"
                                                    id="wa-open-template-picker-btn"
                                                    title="Send an approved Meta template">
                                                <span class="material-icons" aria-hidden="true">article</span>
                                                <span class="d-none d-sm-inline">Template</span>
                                            </button>
                                            <input type="file" id="wa-attachment-input" name="attachments[]" class="d-none" accept="image/*,application/pdf,video/*,audio/*" multiple>

                                            <div class="flex-grow-1 position-relative">
                                                <div id="wa-attachment-preview" class="mb-1 d-none d-flex flex-wrap gap-2"></div>
                                                <div id="wa-tpl-suggest" class="wa-tpl-suggest d-none" role="listbox" aria-label="{{ translate('WhatsApp_quick_reply_suggestions') }}"></div>
                                                <textarea name="body"
                                                          id="wa-reply-body"
                                                          class="form-control rounded-pill ps-3 pe-3"
                                                          rows="1"
                                                          autocomplete="off"
                                                          style="resize:none; min-height: 40px; max-height: 120px; line-height: 1.4; padding-top: 8px; padding-bottom: 8px; overflow-y:auto;"
                                                          placeholder="{{ translate('Type a message') }}"></textarea>
                                                <div id="wa-emoji-panel"
                                                     class="border rounded bg-light d-none flex-wrap gap-1 p-2 position-absolute"
                                                     style="bottom: 120%; left: 0; max-width: 280px; font-size: 1.2rem; z-index: 5;">
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😀">😀</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😁">😁</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😂">😂</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="🤣">🤣</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😊">😊</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😍">😍</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😎">😎</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😢">😢</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😡">😡</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="👍">👍</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="🙏">🙏</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="👌">👌</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="🔥">🔥</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="🎉">🎉</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="❤️">❤️</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="💔">💔</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="🤔">🤔</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😮">😮</button>
                                                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 wa-emoji-btn" data-emoji="😴">😴</button>
                                                </div>
                                            </div>

                                            <button type="submit"
                                                    class="btn btn--primary d-flex align-items-center justify-content-center p-0"
                                                    style="width: 40px; height: 40px; border-radius: 50%;"
                                                    disabled>
                                                <svg width="22" height="22" viewBox="0 0 512.001 512.001" aria-hidden="true">
                                                    <path fill="currentColor"
                                                          d="M483.927,212.664L66.967,25.834C30.95,9.695-7.905,42.023,1.398,80.368l21.593,89.001
                                                             c3.063,12.622,11.283,23.562,22.554,30.014l83.685,47.915c6.723,3.85,6.738,13.546,0,17.405l-83.684,47.915
                                                             c-11.271,6.452-19.491,17.393-22.554,30.015l-21.594,89c-9.283,38.257,29.506,70.691,65.569,54.534l416.961-186.83
                                                             C521.383,282.554,521.333,229.424,483.927,212.664z M359.268,273.093l-147.519,66.1c-9.44,4.228-20.521,0.009-24.752-9.435
                                                             c-4.231-9.44-0.006-20.523,9.434-24.752l109.37-49.006l-109.37-49.006c-9.44-4.231-13.665-15.313-9.434-24.752
                                                             c4.229-9.44,15.309-13.666,24.752-9.435l147.519,66.101C373.996,245.505,374.007,266.49,359.268,273.093z"/>
                                                </svg>
                                            </button>
                                            </div>
                                        </form>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                @if(auth()->check() && auth()->user()->can('whatsapp_chat_reply'))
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
                @endif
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
                <div class="modal fade" id="wa-conversation-leads-modal" tabindex="-1" aria-labelledby="wa-conversation-leads-modal-label" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="wa-conversation-leads-modal-label">{{ translate('User leads') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"></button>
                            </div>
                            <div class="modal-body" id="wa-conversation-leads-body">
                                <div class="text-center py-4 text-muted">{{ translate('Loading…') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
                @push('script')
                <script src="{{ asset('assets/whatsapp-module/js/wa-template-vars-autofill.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-template-vars-autofill.js')) ?: 1 }}"></script>
                <script src="{{ asset('assets/whatsapp-module/js/wa-template-picker.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-template-picker.js')) ?: 1 }}"></script>
                <script src="{{ asset('assets/whatsapp-module/js/wa-phone-display.js') }}?v={{ @filemtime(public_path('assets/whatsapp-module/js/wa-phone-display.js')) ?: 1 }}"></script>
                <script>
(function() {
    if (typeof window.__waDestroyChatsInbox === 'function') {
        try {
            window.__waDestroyChatsInbox();
        } catch (e) {}
    }
    window.__waInboxGen = (window.__waInboxGen || 0) + 1;
    var waInboxGen = window.__waInboxGen;
    window.__waChatsInboxTimers = { poll: null, list: null };
    window.__waDestroyChatsInbox = function () {
        var t = window.__waChatsInboxTimers;
        if (t) {
            if (t.poll) {
                clearInterval(t.poll);
                t.poll = null;
            }
            if (t.list) {
                clearInterval(t.list);
                t.list = null;
            }
        }
        window.__waInboxGen = (window.__waInboxGen || 0) + 1;
    };
    function waInboxAlive() {
        return waInboxGen === window.__waInboxGen;
    }
    (function waPrimeOpenPhoneFromQuery() {
        var hidden = document.getElementById('wa-initial-open-phone');
        var fromInput = hidden && hidden.value ? String(hidden.value).trim() : '';
        var fromUrl = '';
        try {
            fromUrl = new URLSearchParams(window.location.search).get('phone') || '';
        } catch (e) {}
        var raw = (fromInput || fromUrl || '').trim();
        if (raw) {
            window.__waOpenPhone = raw;
        }
    })();
    (function initWaChatsFilterSelect2() {
        var oc = document.getElementById('wa-chats-filters-offcanvas');
        if (!oc || typeof jQuery === 'undefined' || !jQuery.fn.select2) {
            return;
        }
        function bindWaFilterSelect2() {
            jQuery('.wa-chats-filter-select2').each(function () {
                var $el = jQuery(this);
                if ($el.data('select2')) {
                    return;
                }
                var ph = $el.attr('data-placeholder') || '';
                var ac = $el.attr('data-allow-clear') === '1' || $el.attr('data-allow-clear') === 'true';
                $el.select2({
                    width: '100%',
                    dropdownParent: jQuery('#wa-chats-filters-offcanvas'),
                    placeholder: ph,
                    allowClear: ac
                });
            });
        }
        oc.addEventListener('shown.bs.offcanvas', bindWaFilterSelect2);
    })();
    var waConvTemplates = @json($waQuickTplPayload ?? []);
    var waAgentName = @json($waAgentDisplayNameForTemplates ?? '');
    var waCustomerName = '';
    var waTplSuggestMax = 10;
    var waTplChipMax = 5;
    var waTplSuggestSelected = -1;
    var waTplSuggestMatches = [];
    var messagesUrl = '{{ route("admin.whatsapp.conversations.chat.messages", ['channel' => $waInboxCh]) }}';
    var waUserDetailsForLeadsUrl = '{{ route("admin.whatsapp.users.details", ['channel' => $waInboxCh]) }}';
    var replyUrl = '{{ route("admin.whatsapp.conversations.reply", ['channel' => $waInboxCh]) }}';
    var reactionUrl = '{{ route("admin.whatsapp.conversations.reaction", ['channel' => $waInboxCh]) }}';
    var handoffUrl = '{{ route("admin.whatsapp.conversations.handoff", ['channel' => $waInboxCh]) }}';
    var createLeadFromChatUrl = @json(auth()->check() && auth()->user()->can('lead_add') ? route('admin.whatsapp.conversations.create-lead', ['channel' => $waInboxCh]) : '');
    var canCreateLeadFromChat = @json((bool) (auth()->check() && auth()->user()->can('lead_add')));
    var deleteHistoryUrl = @json(auth()->check() && auth()->user()->can('whatsapp_chat_delete') ? route('admin.whatsapp.conversations.delete-history', ['channel' => $waInboxCh]) : '');
    var canDeleteChatHistory = @json((bool) (auth()->check() && auth()->user()->can('whatsapp_chat_delete')));
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var currentAdminId = '{{ (string) auth()->id() }}';
    var currentPhone = null;
    var pollTimer = null;
    var currentHandler = null;
    var activeListTimer = null;
    var waLoadMessagesSeq = 0;
    var waQueryChatOpened = false;
    /** When set, loads a window around this message id and keeps it highlighted until another chat opens. */
    var stickyFocusMessageId = null;
    var waLastMessagesFingerprint = null;
    var waLastHandlerFingerprint = null;
    var waLastPollPhone = null;
    var strNoResults = {!! json_encode(translate('No results')) !!};
    var strWaCustomer = {!! json_encode(translate('whatsapp_system_customer')) !!};
    var strWaProvider = {!! json_encode(translate('whatsapp_system_provider')) !!};
    var strWaNone = {!! json_encode(translate('whatsapp_not_in_system')) !!};
    var strHandlerAiLabel = {!! json_encode(translate('AI')) !!};
    var strOverrideChat = {!! json_encode(translate('Override chat')) !!};
    var strViewLeads = {!! json_encode(translate('View leads')) !!};
    var strNewLead = {!! json_encode(translate('New_lead')) !!};
    var strCreateLeadFromChatConfirm = {!! json_encode(translate('Create_new_lead_from_this_chat_confirm')) !!};
    var strViewLeadLink = {!! json_encode(translate('View lead')) !!};
    var strConvLeadsEmpty = {!! json_encode(translate('No provider leads')) !!};
    var strLoadingEllipsis = {!! json_encode(translate('Loading…')) !!};
    var strAssignBackAi = {!! json_encode(translate('Assign back to AI')) !!};
    var strDeleteChatTitle = {!! json_encode(translate('delete_chat')) !!};
    var strReply = {!! json_encode(translate('Reply')) !!};
    var strReact = {!! json_encode(translate('WhatsApp_react')) !!};
    var strGoToReplied = {!! json_encode(translate('WhatsApp_go_to_replied_message')) !!};
    var strOutNotSent = {!! json_encode(translate('WhatsApp_out_not_sent_to_user')) !!};
    var strStaffHeading = {!! json_encode(translate('WhatsApp_chat_staff_note_heading')) !!};
    var strCopy = {!! json_encode(translate('WhatsApp_copy')) !!};
    var strForward = {!! json_encode(translate('WhatsApp_forward')) !!};
    var strCopied = {!! json_encode(translate('WhatsApp_copied')) !!};
    var strForwardPrefix = {!! json_encode(translate('WhatsApp_forward_prefix')) !!};
    var strForwardSent = {!! json_encode(translate('WhatsApp_forward_sent')) !!};
    var strForwardSentMultiple = {!! json_encode(translate('WhatsApp_forward_sent_multiple')) !!};
    var strForwardSelectedCount = {!! json_encode(translate('WhatsApp_forward_selected_count')) !!};
    var activeChatsForForwardUrl = @json(auth()->check() && auth()->user()->can('whatsapp_chat_reply') ? route('admin.whatsapp.conversations.active-chats-forward', ['channel' => $waInboxCh]) : '');
    var activeChatsListUrl = @json(route('admin.whatsapp.conversations.active-chats', ['channel' => $waInboxCh]));
    var waHumanSupportTab = @json(!empty($humanSupportTab ?? false));
    var waChatListPerPage = @json((int) config('whatsappmodule.active_chats_per_page', 20));
    var strWaActiveChatsFilterAll = {!! json_encode(translate('whatsapp_active_chats_filter_all')) !!};
    var strWaActiveChatsFilterUnread = {!! json_encode(translate('whatsapp_active_chats_filter_unread')) !!};
    var strWaActiveChatsRemaining = {!! json_encode(translate('whatsapp_active_chats_remaining')) !!};
    var wabaTemplatesUrl = @json(auth()->check() && auth()->user()->can('whatsapp_chat_view') ? route('admin.whatsapp.conversations.chat.waba-templates', ['channel' => $waInboxCh]) : '');
    var sendTemplateUrl = @json(auth()->check() && auth()->user()->can('whatsapp_chat_send_message') ? route('admin.whatsapp.conversations.chat.send-template', ['channel' => $waInboxCh]) : '');
    var strSessionTextareaPh = {!! json_encode(translate('whatsapp_session_window_textarea_placeholder')) !!};
    var strTplLoadFailed = {!! json_encode(translate('whatsapp_waba_templates_load_failed')) !!};
    var strTplSentOk = {!! json_encode(translate('whatsapp_template_sent_ok')) !!};
    var strTplSentFail = {!! json_encode(translate('whatsapp_template_send_failed')) !!};
    var strPlaceholderN = {!! json_encode(translate('whatsapp_session_window_placeholder_n')) !!};
    var strTplHeaderVars = {!! json_encode(translate('whatsapp_template_section_header_vars')) !!};
    var strTplBodyVars = {!! json_encode(translate('whatsapp_template_section_body_vars')) !!};
    var strTplMediaUrlLabel = {!! json_encode(translate('whatsapp_template_header_media_url_label')) !!};
    var strWaSessionTplSelectPlaceholder = {!! json_encode(translate('whatsapp_session_window_select_template')) !!};
    var strSearchHere = {!! json_encode(translate('Search here')) !!};
    var waSessionWindowOpen = true;
    var waWabaTemplatesList = null;
    var waWabaTemplatesLoading = false;
    var threadStatusUrl = @json(auth()->check() && auth()->user()->can('whatsapp_chat_reply') ? route('admin.whatsapp.conversations.thread-status', ['channel' => $waInboxCh]) : '');
    var threadTagsUrl = @json(auth()->check() && auth()->user()->can('whatsapp_chat_manage_tags') ? route('admin.whatsapp.conversations.thread-tags', ['channel' => $waInboxCh]) : '');
    var strChatStatus = {!! json_encode(translate('whatsapp_chat_status')) !!};
    var strManageTags = {!! json_encode(translate('whatsapp_manage_tags')) !!};
    var strSave = {!! json_encode(translate('save')) !!};
    var waForwardPayloadB64 = '';
    var waForwardChatsCache = [];
    var waForwardSelectedPhones = Object.create(null);
    var waMsgTimeZone = @json(config('whatsappmodule.message_timezone', 'Asia/Kolkata'));
    var waMsgTimeLocale = 'en-IN';
    function waFormatChatMessageTime(isoVal) {
        if (!isoVal) return '';
        var d = new Date(isoVal);
        if (isNaN(d.getTime())) return '';
        return d.toLocaleString(waMsgTimeLocale, {
            timeZone: waMsgTimeZone,
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        });
    }
    function waFormatChatMessageDateTimeNow() {
        var d = new Date();
        return d.toLocaleString(waMsgTimeLocale, {
            timeZone: waMsgTimeZone,
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        });
    }
    function waEscapeHtmlThenNl2br(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\n/g, '<br>');
    }
    /** File name for document links — do not use caption HTML here (caption uses &lt;br&gt; otherwise). */
    function waBasenameFromMediaUrl(url) {
        if (!url) return 'Document';
        try {
            var path = String(url).split('?')[0];
            var name = path.split('/').pop() || '';
            name = decodeURIComponent(name);
            if (name && name.length <= 180) return name;
        } catch (e) { /* ignore */ }
        return 'Document';
    }
    var canWaThreadActions = @json(auth()->check() && auth()->user()->can('whatsapp_chat_reply'));
    var canWaManageThreadTags = @json(auth()->check() && auth()->user()->can('whatsapp_chat_manage_tags'));
    var canWaSendMessage = @json(auth()->check() && auth()->user()->can('whatsapp_chat_send_message'));
    var canWaHandoff = @json(auth()->check() && auth()->user()->can('whatsapp_chat_assign'));

    function waCanSendOnThread(handler) {
        handler = handler || currentHandler || { type: 'AI' };
        if ((handler.type || '') !== 'USER') {
            return false;
        }
        if (canWaThreadActions) {
            return true;
        }
        return canWaHandoff && String(handler.id) === String(currentAdminId);
    }

    function waClearReplyTarget() {
        var hid = document.getElementById('wa-reply-to-wa-id');
        var bar = document.getElementById('wa-reply-quote-bar');
        var txt = document.getElementById('wa-reply-quote-text');
        if (hid) hid.value = '';
        if (bar) bar.classList.add('d-none');
        if (txt) txt.textContent = '';
    }
    function waSetReplyTarget(waMid, previewPlain) {
        var hid = document.getElementById('wa-reply-to-wa-id');
        var bar = document.getElementById('wa-reply-quote-bar');
        var txt = document.getElementById('wa-reply-quote-text');
        if (!hid || !waMid) return;
        hid.value = waMid;
        if (txt) txt.textContent = previewPlain || '';
        if (bar) bar.classList.remove('d-none');
        var ta = document.getElementById('wa-reply-body');
        if (ta) ta.focus();
    }

    function debounce(fn, wait) {
        var t = null;
        return function() {
            var ctx = this;
            var args = arguments;
            clearTimeout(t);
            t = setTimeout(function() { fn.apply(ctx, args); }, wait);
        };
    }

    function escapeHtml(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function waSyncThreadTags(phone, tagIds) {
        if (!threadTagsUrl || !phone) {
            return;
        }
        fetch(threadTagsUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ phone: phone, tag_ids: tagIds }),
        })
            .then(function (r) {
                return r.json();
            })
            .then(function (data) {
                if (!data.ok) {
                    return;
                }
                var panel = document.getElementById('wa-manage-tags-panel');
                if (panel) {
                    panel.classList.add('d-none');
                }
                waPatchListItemChatMeta(phone, data.chat_meta);
                if (currentPhone === phone) {
                    loadMessages(phone, false);
                }
            })
            .catch(function () {});
    }

    function waB64EncodeUtf8(str) {
        try {
            return btoa(unescape(encodeURIComponent(String(str || ''))));
        } catch (e) {
            return '';
        }
    }

    function waB64DecodeUtf8(b64) {
        try {
            return decodeURIComponent(escape(atob(String(b64 || ''))));
        } catch (e) {
            return '';
        }
    }

    /** Laravel JSON errors + custom { message } bodies; used by handoff Swal preConfirm. */
    function waFormatJsonErrorBody(body, response) {
        body = body || {};
        var parts = [];
        var errs = body.errors;
        if (errs && typeof errs === 'object') {
            Object.keys(errs).forEach(function (k) {
                var arr = errs[k];
                if (Array.isArray(arr)) {
                    arr.forEach(function (m) {
                        if (m) parts.push(String(m));
                    });
                } else if (arr) {
                    parts.push(String(arr));
                }
            });
        }
        if (parts.length) {
            return parts.join(' ');
        }
        if (body.message != null && String(body.message).trim() !== '') {
            return String(body.message);
        }
        if (body.error != null && String(body.error).trim() !== '') {
            return String(body.error);
        }
        if (response && response.status) {
            return 'HTTP ' + response.status + (response.statusText ? ': ' + response.statusText : '');
        }
        return 'Request failed';
    }

    function waRenderAdAttribution(attr) {
        var el = document.getElementById('whatsapp-chat-ad-attribution');
        if (!el) {
            return;
        }
        if (!attr || !attr.from_ad) {
            el.classList.add('d-none');
            el.innerHTML = '';
            return;
        }
        var platformLabel = (attr.platform_label && String(attr.platform_label).trim()) || '{{ translate('WhatsApp Ad') }}';
        var displayName = (attr.display_name && String(attr.display_name).trim())
            || (attr.headline && String(attr.headline).trim())
            || '';
        var body = (attr.body && String(attr.body).trim()) || '';
        var viewAdUrl = (attr.view_ad_url && String(attr.view_ad_url).trim())
            || (attr.source_url && String(attr.source_url).trim())
            || '';
        var imageUrl = (attr.image_url && String(attr.image_url).trim()) || '';
        // Never show bare deep-link hosts as the ad name.
        if (/^(api\.)?whatsapp\.com$/i.test(displayName) || /^https?:\/\//i.test(displayName)) {
            displayName = '';
        }
        var html = '<div class="d-flex align-items-start gap-2 min-w-0">';
        if (imageUrl) {
            html += '<img src="' + escapeHtml(imageUrl) + '" alt="" class="rounded flex-shrink-0 border" style="width:48px;height:48px;object-fit:cover;" loading="lazy" onerror="this.style.display=\'none\'">';
        }
        html += '<div class="min-w-0 flex-grow-1">';
        html += '<div class="d-flex flex-wrap align-items-center gap-1">';
        html += '<span class="badge bg-info text-dark">' + escapeHtml(platformLabel) + '</span>';
        if (displayName) {
            html += '<span class="fw-semibold" style="font-size:0.95rem" title="' + escapeHtml(displayName) + '">' + escapeHtml(displayName) + '</span>';
        }
        html += '</div>';
        if (body && body !== displayName) {
            html += '<div class="text-muted" style="font-size:0.85rem;max-width:22rem" title="' + escapeHtml(body) + '">' + escapeHtml(body.length > 120 ? body.slice(0, 120) + '…' : body) + '</div>';
        }
        if (viewAdUrl) {
            html += '<a href="' + escapeHtml(viewAdUrl) + '" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary mt-1 py-0 px-2">{{ translate('View ad') }}</a>';
        }
        html += '</div></div>';
        el.innerHTML = html;
        el.classList.remove('d-none');
    }

    function waRenderedSystemPills(link, compact) {
        var cust = link && link.customer;
        var prov = link && link.provider;
        compact = !!compact;
        var parts = [];
        if (cust && cust.url) {
            parts.push('<a href="' + escapeHtml(cust.url) + '" target="_blank" rel="noopener" class="wa-sys-pill wa-sys-pill--customer text-decoration-none">' + escapeHtml(strWaCustomer) + '</a>');
            if (!compact && cust.name) {
                parts.push('<a href="' + escapeHtml(cust.url) + '" target="_blank" rel="noopener" class="wa-sys-name-link small text-decoration-none text-truncate d-inline-block" style="max-width:9rem" title="' + escapeHtml(cust.name) + '">' + escapeHtml(cust.name) + '</a>');
            }
        }
        if (cust && cust.url && prov && prov.url) {
            parts.push('<span class="wa-sys-pill-sep text-muted px-0">|</span>');
        }
        if (prov && prov.url) {
            parts.push('<a href="' + escapeHtml(prov.url) + '" target="_blank" rel="noopener" class="wa-sys-pill wa-sys-pill--provider text-decoration-none">' + escapeHtml(strWaProvider) + '</a>');
            if (!compact && prov.name) {
                parts.push('<a href="' + escapeHtml(prov.url) + '" target="_blank" rel="noopener" class="wa-sys-name-link small text-decoration-none text-truncate d-inline-block" style="max-width:9rem" title="' + escapeHtml(prov.name) + '">' + escapeHtml(prov.name) + '</a>');
            }
        }
        if (!parts.length) {
            parts.push('<span class="wa-sys-pill wa-sys-pill--none">' + escapeHtml(strWaNone) + '</span>');
        }
        return '<span class="wa-sys-pills d-flex align-items-center gap-1 flex-wrap">' + parts.join('') + '</span>';
    }

    function waRenderedHandledPill(handler) {
        handler = handler || {};
        var isAi = (handler.type || '') === 'AI';
        var text = isAi ? strHandlerAiLabel : (handler.name || 'Agent');
        var cls = isAi ? 'wa-hand-pill wa-hand-pill--ai' : 'wa-hand-pill wa-hand-pill--agent';
        return '<span class="' + cls + '">' + escapeHtml(text) + '</span>';
    }

    function waChatItemMetaHtml(meta) {
        meta = meta || {};
        var st = meta.chat_status;
        var tags = meta.chat_tags || [];
        var h = '';
        if (st && st.name) {
            var b = (st.bucket || 'open') === 'closed' ? 'bg-secondary' : 'bg-success';
            h += '<span class="badge fz-11 ' + b + '">' + escapeHtml(st.name) + '</span>';
        }
        tags.forEach(function (t) {
            var c = /^#[0-9A-Fa-f]{6}$/.test(t.color || '') ? t.color : '#6c757d';
            h +=
                '<span class="badge fz-11 wa-chat-tag-pill" style="background:' +
                escapeHtml(c) +
                ';color:#fff">' +
                escapeHtml(t.name) +
                '</span>';
        });
        return h;
    }

    function waPatchListItemChatMeta(phone, meta) {
        if (!phone) return;
        var el = null;
        document.querySelectorAll('.whatsapp-chat-item').forEach(function (node) {
            if (node.getAttribute('data-phone') === phone) el = node;
        });
        if (!el) return;
        var h = waChatItemMetaHtml(meta);
        var host = el.querySelector('.wa-chat-item-meta');
        if (!h) {
            if (host) host.remove();
            return;
        }
        if (!host) {
            host = document.createElement('div');
            host.className = 'wa-chat-item-meta mt-2 d-flex flex-wrap align-items-center gap-1';
            el.appendChild(host);
        }
        host.innerHTML = h;
    }

    function waApplyChatHeaderMeta(phone, res) {
        var row2 = document.querySelector('.wa-conversation-header-row2');
        var tagsRow = document.getElementById('whatsapp-chat-tags-row');
        var manageBtn = document.getElementById('wa-manage-tags-btn');
        var panel = document.getElementById('wa-manage-tags-panel');
        var tagCheckboxHost = document.getElementById('wa-manage-tags-checkboxes');
        var stSlot = document.getElementById('whatsapp-chat-status-slot');
        var hasStatuses = !!(res.chat_statuses_all && res.chat_statuses_all.length);
        var hasTagsCatalog = !!(res.chat_tags_all && res.chat_tags_all.length);
        var cur = res.chat_status || {};
        var applied = res.chat_status_applied_id != null ? String(res.chat_status_applied_id) : (cur.id != null ? String(cur.id) : '');
        var bucket = (cur.bucket || 'open') === 'closed' ? 'closed' : 'open';
        var badgeCls = bucket === 'closed' ? 'btn-secondary' : 'btn-success';

        if (stSlot) {
            if (!hasStatuses) {
                stSlot.innerHTML = '';
            } else if (canWaThreadActions) {
                var sb = '<span class="wa-chat-status-ctl d-inline-flex align-items-center gap-1">';
                sb += '<button type="button" class="btn btn-sm ' + badgeCls + ' text-white wa-chat-status-badge" id="wa-chat-status-badge">' + escapeHtml(cur.name || '') + '</button>';
                sb += '<select id="wa-chat-status-select" class="form-select form-select-sm d-none js-select" style="max-width:12rem;" aria-label="' + escapeHtml(strChatStatus) + '">';
                res.chat_statuses_all.forEach(function (s) {
                    var sel = String(s.id) === applied ? ' selected' : '';
                    sb += '<option value="' + String(s.id) + '"' + sel + '>' + escapeHtml(s.name) + '</option>';
                });
                sb += '</select></span>';
                stSlot.innerHTML = sb;
                var badgeEl = document.getElementById('wa-chat-status-badge');
                var selEl = document.getElementById('wa-chat-status-select');
                if (badgeEl && selEl) {
                    badgeEl.onclick = function () {
                        badgeEl.classList.add('d-none');
                        selEl.classList.remove('d-none');
                        selEl.focus();
                    };
                    selEl.onblur = function () {
                        setTimeout(function () {
                            if (!selEl) return;
                            selEl.classList.add('d-none');
                            if (badgeEl) badgeEl.classList.remove('d-none');
                        }, 150);
                    };
                    selEl.onchange = function () {
                        var v = parseInt(selEl.value, 10);
                        if (!phone || isNaN(v)) return;
                        fetch(threadStatusUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': csrf,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ phone: phone, whatsapp_chat_status_id: v }),
                        })
                            .then(function (r) {
                                return r.json();
                            })
                            .then(function (data) {
                                if (!data.ok) return;
                                waPatchListItemChatMeta(phone, data.chat_meta);
                                loadMessages(phone, false);
                            });
                    };
                }
            } else if (cur.name) {
                stSlot.innerHTML =
                    '<span class="badge ' +
                    (bucket === 'closed' ? 'bg-secondary' : 'bg-success') +
                    '">' +
                    escapeHtml(cur.name) +
                    '</span>';
            } else {
                stSlot.innerHTML = '';
            }
        }
        var tagHtml = '';
        (res.chat_tags || []).forEach(function (t) {
            var c = /^#[0-9A-Fa-f]{6}$/.test(t.color || '') ? t.color : '#6c757d';
            tagHtml +=
                '<span class="badge fz-12 wa-chat-tag-pill" style="background:' +
                escapeHtml(c) +
                ';color:#fff">' +
                escapeHtml(t.name) +
                '</span>';
        });
        if (tagsRow) {
            tagsRow.innerHTML = tagHtml;
        }
        var tagsRowMobile = document.getElementById('whatsapp-chat-tags-row-mobile');
        if (tagsRowMobile) {
            tagsRowMobile.innerHTML = tagHtml;
            if (tagHtml) {
                tagsRowMobile.classList.remove('d-none');
                tagsRowMobile.classList.add('d-flex');
            } else {
                tagsRowMobile.classList.add('d-none');
                tagsRowMobile.classList.remove('d-flex');
            }
        }
        if (manageBtn) {
            if (canWaManageThreadTags && hasTagsCatalog) {
                manageBtn.classList.remove('d-none');
                manageBtn.textContent = strManageTags;
                manageBtn.onclick = function () {
                    if (!tagCheckboxHost || !panel) return;
                    tagCheckboxHost.innerHTML = '';
                    var selectedIds = {};
                    (res.chat_tags || []).forEach(function (t) {
                        selectedIds[String(t.id)] = true;
                    });
                    res.chat_tags_all.forEach(function (t) {
                        var idStr = String(t.id);
                        var row = document.createElement('div');
                        row.className = 'form-check mb-0';
                        var cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.className = 'form-check-input';
                        cb.setAttribute('data-wa-tag-id', idStr);
                        cb.id = 'wa-manage-tag-cb-' + idStr;
                        cb.checked = !!selectedIds[idStr];
                        var lab = document.createElement('label');
                        lab.className = 'form-check-label small';
                        lab.setAttribute('for', cb.id);
                        lab.textContent = t.name || '#' + idStr;
                        row.appendChild(cb);
                        row.appendChild(lab);
                        tagCheckboxHost.appendChild(row);
                    });
                    panel.classList.toggle('d-none');
                };
            } else {
                manageBtn.classList.add('d-none');
            }
        }
        var showTagsRow = hasTagsCatalog || tagHtml || (manageBtn && !manageBtn.classList.contains('d-none'));
        if (row2) {
            if (showTagsRow) {
                row2.classList.remove('d-none');
                row2.classList.add('d-flex');
            } else {
                row2.classList.add('d-none');
                row2.classList.remove('d-flex');
            }
        }
        var saveBtn = document.getElementById('wa-manage-tags-save');
        var cancelBtn = document.getElementById('wa-manage-tags-cancel');
        if (saveBtn) {
            saveBtn.textContent = strSave;
            saveBtn.onclick = function () {
                if (!tagCheckboxHost || !phone) return;
                var ids = [];
                tagCheckboxHost.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
                    if (!cb.checked) return;
                    var v = parseInt(cb.getAttribute('data-wa-tag-id'), 10);
                    if (!isNaN(v)) ids.push(v);
                });
                waSyncThreadTags(phone, ids);
            };
        }
        if (cancelBtn) {
            cancelBtn.onclick = function () {
                if (panel) panel.classList.add('d-none');
            };
        }
    }

    function bindActiveChatListClicks(scope) {
        var root = scope || document;
        root.querySelectorAll('.whatsapp-chat-item').forEach(function(el) {
            el.onclick = function() {
                if (typeof window.__waOpenChat === 'function') {
                    window.__waOpenChat(this.getAttribute('data-phone'));
                }
            };
        });
    }

    function waFormatCountLabel(template, count) {
        return String(template || '').replace(':count', String(count));
    }

    function waConversationCountsFromMeta(meta) {
        if (meta && meta.conversation_counts) {
            return meta.conversation_counts;
        }
        return {
            total: meta && meta.unread_count !== undefined && meta.read_count !== undefined
                ? ((meta.total || 0) + 0)
                : 0,
            unread: meta ? (meta.unread_count || 0) : 0,
            read: meta ? (meta.read_count || 0) : 0
        };
    }

    function waUpdateUnreadFilterButtons(activeState) {
        document.querySelectorAll('.wa-chat-read-filter-btn').forEach(function(btn) {
            var state = btn.getAttribute('data-unread-state') || '';
            var isActive = (activeState || '') === state;
            btn.classList.toggle('active', isActive);
        });
        var listContainer = document.querySelector('.whatsapp-active-list-container');
        if (listContainer) {
            listContainer.dataset.unreadFilter = activeState || '';
        }
    }

    function waSyncUnreadFilterSelect(activeState) {
        var sel = document.getElementById('wa-filter-unread');
        if (!sel || !window.jQuery) {
            return;
        }
        var $sel = window.jQuery(sel);
        $sel.val(activeState ? [activeState] : []).trigger('change');
    }

    function waChatItemIsUnread(el) {
        return !!(el && (el.classList.contains('bg-primary') || el.querySelector('.wa-unread-count-badge')));
    }

    function waRetainChatItemsForReadState(activeState) {
        var itemsEl = document.getElementById('wa-active-chat-items');
        if (!itemsEl || (activeState !== 'unread' && activeState !== 'read')) {
            return;
        }
        itemsEl.querySelectorAll('.whatsapp-chat-item').forEach(function (el) {
            var isUnread = waChatItemIsUnread(el);
            var keep = activeState === 'unread' ? isUnread : !isUnread;
            if (!keep) {
                el.remove();
            }
        });
    }

    function waApplyUnreadStateFilter(activeState) {
        var url = new URL(window.location.href);
        url.searchParams.delete('unread_state[]');
        url.searchParams.delete('unread_state');
        if (activeState === 'unread' || activeState === 'read') {
            url.searchParams.append('unread_state[]', activeState);
        }
        window.history.replaceState({}, '', url.toString());
        waUpdateUnreadFilterButtons(activeState || '');
        waSyncUnreadFilterSelect(activeState || '');
        waRetainChatItemsForReadState(activeState || '');
        waChatListCurrentPage = 0;
        var listContainer = document.querySelector('.whatsapp-active-list-container');
        if (listContainer) {
            listContainer.dataset.page = '0';
            listContainer.dataset.unreadFilterApplied = '';
        }
        return waFetchActiveChatsPage(1, waChatListPerPage, 'replace');
    }

    function waUpdateActiveChatCounts(listContainer, meta) {
        if (!listContainer || !meta) {
            return;
        }
        var conv = waConversationCountsFromMeta(meta);
        listContainer.dataset.total = String(meta.total || 0);
        listContainer.dataset.unread = String(conv.unread || 0);
        listContainer.dataset.loaded = String(meta.loaded || 0);
        listContainer.dataset.hasMore = meta.has_more ? '1' : '0';
        var allBtn = document.getElementById('wa-active-chat-filter-all');
        var unreadBtn = document.getElementById('wa-active-chat-filter-unread');
        if (allBtn) {
            allBtn.textContent = waFormatCountLabel(strWaActiveChatsFilterAll, conv.total || 0);
        }
        if (unreadBtn) {
            unreadBtn.textContent = waFormatCountLabel(strWaActiveChatsFilterUnread, conv.unread || 0);
        }
    }

    function waUpdateActiveChatRemainingFooter(meta) {
        var footer = document.getElementById('wa-active-chat-list-footer');
        var remainingEl = document.getElementById('wa-active-chat-remaining');
        var loadingEl = document.getElementById('wa-active-chat-loading');
        if (!footer || !remainingEl) {
            return;
        }
        if (loadingEl) {
            loadingEl.classList.add('d-none');
        }
        var remaining = meta && typeof meta.remaining === 'number' ? meta.remaining : 0;
        if (remaining > 0) {
            footer.classList.remove('d-none');
            remainingEl.textContent = waFormatCountLabel(strWaActiveChatsRemaining, remaining);
        } else {
            remainingEl.textContent = '';
            footer.classList.add('d-none');
        }
    }

    function waBuildActiveChatsListQuery(page, perPage) {
        var url = new URL(activeChatsListUrl, window.location.origin);
        var cur = new URL(window.location.href);
        cur.searchParams.forEach(function(val, key) {
            if (key === 'page' || key === 'tab' || key === 'fullscreen') {
                return;
            }
            url.searchParams.append(key, val);
        });
        url.searchParams.set('page', String(page || 1));
        url.searchParams.set('per_page', String(perPage || waChatListPerPage));
        url.searchParams.delete('unread_state[]');
        url.searchParams.delete('unread_state');
        var listContainer = document.querySelector('.whatsapp-active-list-container');
        var unreadFilter = listContainer ? (listContainer.dataset.unreadFilter || '') : '';
        if (unreadFilter === 'unread' || unreadFilter === 'read') {
            url.searchParams.append('unread_state[]', unreadFilter);
        }
        if (currentPhone) {
            url.searchParams.set('phone', currentPhone);
        }
        if (waHumanSupportTab) {
            url.searchParams.set('human_support', '1');
        }
        return url.toString();
    }

    var waChatListLoading = false;
    var waChatListCurrentPage = 1;
    var waChatListRequestSeq = 0;

    function waFetchActiveChatsPage(page, perPage, mode) {
        if (!activeChatsListUrl) {
            return Promise.resolve(null);
        }
        if (mode !== 'replace' && waChatListLoading) {
            return Promise.resolve(null);
        }
        var seq = ++waChatListRequestSeq;
        waChatListLoading = true;
        var footer = document.getElementById('wa-active-chat-list-footer');
        var loadingEl = document.getElementById('wa-active-chat-loading');
        var remainingEl = document.getElementById('wa-active-chat-remaining');
        if (mode === 'append' && footer && loadingEl) {
            footer.classList.remove('d-none');
            loadingEl.classList.remove('d-none');
            if (remainingEl) {
                remainingEl.textContent = '';
            }
        }
        return fetch(waBuildActiveChatsListQuery(page, perPage), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (seq !== waChatListRequestSeq) {
                    return null;
                }
                waChatListLoading = false;
                if (!waInboxAlive()) {
                    return null;
                }
                if (!data || data.error) {
                    waUpdateActiveChatRemainingFooter({ remaining: 0 });
                    return null;
                }
                var listContainer = document.querySelector('.whatsapp-active-list-container');
                var itemsEl = document.getElementById('wa-active-chat-items');
                if (!listContainer || !itemsEl) {
                    return data;
                }
                if (mode === 'replace') {
                    if (data.html) {
                        itemsEl.innerHTML = data.html;
                    } else if ((data.total || 0) === 0) {
                        itemsEl.innerHTML = '<div class="p-4 text-center text-muted wa-no-chats-msg">' + (waHumanSupportTab ? 'No human support requests' : 'No active chats') + '</div>';
                    }
                    bindActiveChatListClicks(listContainer);
                    waChatListCurrentPage = Math.max(1, Math.ceil((data.loaded || 0) / waChatListPerPage));
                    listContainer.dataset.page = String(waChatListCurrentPage);
                    listContainer.dataset.unreadFilterApplied = listContainer.dataset.unreadFilter || '';
                    waMarkSelectedChatInList(currentPhone);
                } else if (mode === 'append' && data.html) {
                    var wrap = document.createElement('div');
                    wrap.innerHTML = data.html;
                    var appended = [];
                    wrap.querySelectorAll('.whatsapp-chat-item').forEach(function(node) {
                        var ph = node.getAttribute('data-phone') || '';
                        if (ph && waFindChatListItem(ph)) {
                            return;
                        }
                        itemsEl.appendChild(node);
                        appended.push(node);
                    });
                    if (appended.length) {
                        bindActiveChatListClicks(itemsEl);
                    }
                    waChatListCurrentPage = data.page || page;
                    listContainer.dataset.page = String(waChatListCurrentPage);
                    waMarkSelectedChatInList(currentPhone);
                }
                waUpdateActiveChatCounts(listContainer, data);
                waUpdateActiveChatRemainingFooter(data);
                return data;
            })
            .catch(function() {
                if (seq !== waChatListRequestSeq) {
                    return null;
                }
                waChatListLoading = false;
                waUpdateActiveChatRemainingFooter({ remaining: 0 });
                return null;
            });
    }

    function waLoadMoreActiveChatsIfNeeded() {
        var listContainer = document.querySelector('.whatsapp-active-list-container');
        var scrollEl = waActiveListScrollParent(listContainer);
        if (!listContainer || !scrollEl || listContainer.dataset.hasMore !== '1' || waChatListLoading) {
            return;
        }
        if (scrollEl.scrollTop + scrollEl.clientHeight < scrollEl.scrollHeight - 80) {
            return;
        }
        var nextPage = waChatListCurrentPage + 1;
        waFetchActiveChatsPage(nextPage, waChatListPerPage, 'append');
    }

    function waInitActiveChatLazyLoad() {
        var listContainer = document.querySelector('.whatsapp-active-list-container');
        if (!listContainer || !activeChatsListUrl) {
            return;
        }
        waChatListCurrentPage = parseInt(listContainer.dataset.page || '1', 10) || 1;
        waUpdateUnreadFilterButtons(listContainer.dataset.unreadFilter || '');
        listContainer.dataset.unreadFilterApplied = listContainer.dataset.unreadFilter || '';
        document.querySelectorAll('.wa-chat-read-filter-btn').forEach(function(btn) {
            if (btn.dataset.waUnreadFilterBound === '1') {
                return;
            }
            btn.dataset.waUnreadFilterBound = '1';
            btn.addEventListener('click', function() {
                var next = btn.getAttribute('data-unread-state') || '';
                var current = listContainer.dataset.unreadFilter || '';
                var applied = listContainer.dataset.unreadFilterApplied || '';
                if (next === current && applied === current) {
                    return;
                }
                waApplyUnreadStateFilter(next);
            });
        });
        var scrollEl = waActiveListScrollParent(listContainer);
        if (scrollEl) {
            scrollEl.addEventListener('scroll', function() {
                waLoadMoreActiveChatsIfNeeded();
            }, { passive: true });
            waLoadMoreActiveChatsIfNeeded();
        }
    }

    function formatPhoneDisplay(phone) {
        if (window.WaPhoneDisplay && typeof window.WaPhoneDisplay.format === 'function') {
            return window.WaPhoneDisplay.format(phone);
        }
        var digits = String(phone || '').replace(/\D+/g, '');
        if (!digits) return '—';
        return digits;
    }

    function waNormalizeWaDigits(p) {
        return String(p || '').replace(/\D+/g, '');
    }
    function waChatPhonesMatch(a, b) {
        var da = waNormalizeWaDigits(a);
        var db = waNormalizeWaDigits(b);
        if (!da || !db) {
            return String(a || '') === String(b || '');
        }
        if (da === db) {
            return true;
        }
        if (da.length >= 10 && db.length >= 10) {
            return da.slice(-10) === db.slice(-10);
        }
        var shorter = da.length <= db.length ? da : db;
        var longer = da.length <= db.length ? db : da;
        return shorter.length >= 10 && longer.endsWith(shorter);
    }
    if (!window.__waHistoryPhoneGuard) {
        window.__waHistoryPhoneGuard = true;
        var waOrigReplaceState = history.replaceState.bind(history);
        history.replaceState = function (state, title, url) {
            if (url != null && String(url) !== '' && window.__waOpenPhone) {
                try {
                    var next = new URL(String(url), window.location.origin);
                    if (next.pathname.indexOf('/social-inbox/') !== -1) {
                        var nextPhone = next.searchParams.get('phone') || '';
                        if (nextPhone && !waChatPhonesMatch(nextPhone, window.__waOpenPhone)) {
                            return;
                        }
                    }
                } catch (e) {}
            }
            return waOrigReplaceState(state, title, url);
        };
    }
    function waFindChatListItem(phone) {
        var found = null;
        document.querySelectorAll('#wa-active-chat-items .whatsapp-chat-item').forEach(function (el) {
            if (waChatPhonesMatch(el.getAttribute('data-phone'), phone)) {
                if (!found) {
                    found = el;
                }
            }
        });
        return found;
    }
    function waMarkSelectedChatInList(phone, options) {
        if (!waInboxAlive()) {
            return null;
        }
        if (phone && window.__waOpenPhone && !waChatPhonesMatch(phone, window.__waOpenPhone)) {
            return null;
        }
        options = options || {};
        var selected = null;
        document.querySelectorAll('#wa-active-chat-items .whatsapp-chat-item').forEach(function (el) {
            var match = !!(phone && waChatPhonesMatch(el.getAttribute('data-phone'), phone));
            el.classList.toggle('is-selected', match);
            if (match) {
                el.setAttribute('aria-current', 'true');
                if (!selected) {
                    selected = el;
                }
            } else {
                el.removeAttribute('aria-current');
            }
        });
        if (selected && options.scroll) {
            try {
                selected.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            } catch (e) {}
        }
        return selected;
    }
    function waSyncOpenChatInUrl(phone) {
        if (!waInboxAlive()) {
            return;
        }
        try {
            var url = new URL(window.location.href);
            if (phone) {
                url.searchParams.set('phone', phone);
            } else {
                url.searchParams.delete('phone');
            }
            if (!url.searchParams.get('tab')) {
                url.searchParams.set('tab', 'chats');
            }
            window.history.replaceState({}, '', url.pathname + url.search + url.hash);
        } catch (e) {}
    }
    function waEnsureOpenChatListItem(phone) {
        if (!phone) {
            return null;
        }
        var existing = waFindChatListItem(phone);
        if (existing) {
            return existing;
        }
        var itemsEl = document.getElementById('wa-active-chat-items');
        if (!itemsEl) {
            return null;
        }
        var empty = itemsEl.querySelector('.wa-no-chats-msg');
        if (empty) {
            empty.remove();
        }
        var line = formatPhoneDisplay(phone);
        var el = document.createElement('div');
        el.className = 'whatsapp-chat-item border-bottom p-3 cursor-pointer is-selected';
        el.setAttribute('data-phone', phone);
        el.setAttribute('data-wa-display-line', line);
        el.setAttribute('title', phone);
        el.setAttribute('role', 'button');
        el.setAttribute('aria-current', 'true');
        el.innerHTML = '<div class="d-flex justify-content-between align-items-center gap-2">' +
            '<strong class="text-truncate min-w-0"></strong></div>' +
            '<div class="d-flex justify-content-between align-items-start gap-2 mt-2">' +
            '<div class="wa-chat-preview fz-12 flex-grow-1 min-w-0 text-muted"></div></div>';
        var titleEl = el.querySelector('strong');
        if (titleEl) {
            if (window.WaPhoneDisplay && typeof window.WaPhoneDisplay.setChatTitle === 'function') {
                window.WaPhoneDisplay.setChatTitle(titleEl, phone, line);
            } else {
                titleEl.textContent = line;
            }
            titleEl.setAttribute('title', phone);
        }
        itemsEl.insertBefore(el, itemsEl.firstChild);
        bindActiveChatListClicks(itemsEl);
        return el;
    }
    function waResolvePhoneToListKey(wantPhone) {
        var found = waFindChatListItem(wantPhone);
        return found ? (found.getAttribute('data-phone') || wantPhone) : wantPhone;
    }

    function waMobileExitChat() {
        var layout = document.querySelector('.wa-chats-split-layout');
        if (layout) {
            layout.classList.remove('wa-mobile-thread-open');
        }
        var phEl = document.getElementById('whatsapp-chat-placeholder');
        var chatPanel = document.getElementById('whatsapp-chat-panel');
        if (phEl) {
            phEl.classList.remove('d-none');
        }
        if (chatPanel) {
            chatPanel.classList.add('d-none');
            chatPanel.classList.remove('d-flex');
        }
        currentPhone = null;
        window.__waOpenPhone = null;
        waMarkSelectedChatInList(null);
        waSyncOpenChatInUrl('');
        waLastMessagesFingerprint = null;
        waLastHandlerFingerprint = null;
        waLastPollPhone = null;
        if (typeof waRenderAdAttribution === 'function') {
            waRenderAdAttribution(null);
        }
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
        if (activeListTimer) {
            clearInterval(activeListTimer);
            activeListTimer = null;
        }
        var exitTimers = window.__waChatsInboxTimers;
        if (exitTimers) {
            if (exitTimers.poll) {
                clearInterval(exitTimers.poll);
                exitTimers.poll = null;
            }
            if (exitTimers.list) {
                clearInterval(exitTimers.list);
                exitTimers.list = null;
            }
        }
        waClearReplyTarget();
        var emPan = document.getElementById('wa-emoji-panel');
        if (emPan) {
            emPan.classList.add('d-none');
        }
        if (typeof waCloseTplSuggestPanelOnly === 'function') {
            waCloseTplSuggestPanelOnly();
        }
        var hc = document.getElementById('wa-conv-header-extended');
        if (hc) {
            hc.classList.remove('show');
            if (typeof bootstrap !== 'undefined' && bootstrap.Collapse) {
                var cInst = bootstrap.Collapse.getInstance(hc);
                if (cInst) {
                    cInst.hide();
                }
            }
        }
        var sysPillsEl = document.getElementById('whatsapp-chat-system-pills');
        if (sysPillsEl) {
            sysPillsEl.innerHTML = '';
        }
        waSetMobileThreadPageState(false);
    }

    function waIsWaMobileLayout() {
        return typeof window.matchMedia === 'function' && window.matchMedia('(max-width: 767.98px)').matches;
    }

    function waHandoffActionSlot() {
        if (waIsWaMobileLayout()) {
            return document.getElementById('whatsapp-chat-override-slot-mobile');
        }
        return document.getElementById('whatsapp-chat-override-slot');
    }

    function waSyncHandoffMobileBarVisible(show) {
        var bar = document.getElementById('wa-chat-handoff-mobile-bar');
        if (!bar) {
            return;
        }
        if (show && waIsWaMobileLayout()) {
            bar.classList.add('wa-handoff-mobile-visible');
        } else {
            bar.classList.remove('wa-handoff-mobile-visible');
        }
    }

    function waSyncGlobalSearchPlacement() {
        var card = document.querySelector('.wa-global-search-card');
        var defaultSlot = document.getElementById('wa-global-search-default-slot');
        var offBody = document.getElementById('wa-mobile-search-offcanvas-body');
        if (!card || !defaultSlot) {
            return;
        }
        var splitPage = document.querySelector('.wa-whatsapp-chats-split-page');
        if (splitPage && waIsWaMobileLayout() && offBody) {
            offBody.appendChild(card);
        } else {
            defaultSlot.appendChild(card);
        }
    }

    function waSyncConvHeaderActionsPlacement() {
        var wrap = document.getElementById('wa-conv-header-actions-wrap');
        var desktopSlot = document.getElementById('wa-conv-header-actions-desktop-slot');
        var mobileSlot = document.getElementById('wa-conv-header-actions-mobile-slot');
        if (!wrap || !desktopSlot || !mobileSlot) {
            return;
        }
        if (waIsWaMobileLayout()) {
            mobileSlot.appendChild(wrap);
        } else {
            desktopSlot.appendChild(wrap);
        }
    }

    function waHideMobileSearchOffcanvas() {
        var el = document.getElementById('wa-mobile-search-offcanvas');
        if (!el || typeof bootstrap === 'undefined' || !bootstrap.Offcanvas) {
            return;
        }
        var oc = bootstrap.Offcanvas.getInstance(el);
        if (oc) {
            oc.hide();
        }
    }

    function waSetMobileThreadPageState(on) {
        var root = document.querySelector('.wa-whatsapp-chats-split-page');
        if (!root) {
            return;
        }
        var searchBtn = document.getElementById('wa-mobile-chat-search-open');
        if (on && waIsWaMobileLayout()) {
            root.classList.add('wa-mobile-thread-open-page');
            if (searchBtn) {
                searchBtn.classList.remove('d-none');
                searchBtn.classList.add('d-inline-flex');
            }
        } else {
            root.classList.remove('wa-mobile-thread-open-page');
            if (searchBtn) {
                searchBtn.classList.add('d-none');
                searchBtn.classList.remove('d-inline-flex');
            }
            waHideMobileSearchOffcanvas();
        }
        waSyncGlobalSearchPlacement();
        waSyncConvHeaderActionsPlacement();
    }

    function openChat(phone, options) {
        options = options || {};
        if (!phone) return;
        var rawFocus = options.focusMessageId;
        var parsedFocus = rawFocus != null && String(rawFocus).trim() !== ''
            ? parseInt(String(rawFocus), 10)
            : NaN;
        stickyFocusMessageId = !isNaN(parsedFocus) ? parsedFocus : null;
        waClearReplyTarget();

        // Always store full DB phone for POST; header is display-only.
        var replyPhoneEl = document.getElementById('whatsapp-reply-phone');
        if (replyPhoneEl) replyPhoneEl.value = phone;
        var headerLine = document.getElementById('whatsapp-chat-phone-line');
        var listItem = waFindChatListItem(phone);
        var displayLine = listItem ? (listItem.getAttribute('data-wa-display-line') || '') : '';
        if (headerLine) {
            var headerText = displayLine || formatPhoneDisplay(phone);
            if (window.WaPhoneDisplay && typeof window.WaPhoneDisplay.setChatTitle === 'function') {
                window.WaPhoneDisplay.setChatTitle(headerLine, phone, headerText);
            } else {
                headerLine.textContent = headerText;
            }
            headerLine.setAttribute('title', phone);
        }
        var phEl = document.getElementById('whatsapp-chat-placeholder');
        var chatPanel = document.getElementById('whatsapp-chat-panel');
        if (!phEl || !chatPanel) {
            return;
        }
        phEl.classList.add('d-none');
        chatPanel.classList.remove('d-none');
        chatPanel.classList.add('d-flex');
        var splitLayout = document.querySelector('.wa-chats-split-layout');
        if (splitLayout) {
            splitLayout.classList.add('wa-mobile-thread-open');
        }
        waSetMobileThreadPageState(true);
        document.querySelectorAll('.whatsapp-chat-item').forEach(function(el) {
            var isCurrent = waChatPhonesMatch(el.getAttribute('data-phone'), phone);
            if (!isCurrent) {
                el.classList.remove('bg-light');
            }
            if (isCurrent) {
                el.classList.remove('bg-primary', 'text-white');
                el.querySelectorAll('.text-white, .text-white-50').forEach(function(node) {
                    node.classList.remove('text-white', 'text-white-50');
                });
                var unreadBadge = el.querySelector('.wa-unread-count-badge');
                if (unreadBadge && unreadBadge.parentNode) {
                    unreadBadge.parentNode.removeChild(unreadBadge);
                }
                var listContainer = document.querySelector('.whatsapp-active-list-container');
                if (listContainer && (listContainer.dataset.unreadFilter || '') === 'unread') {
                    el.remove();
                }
            }
        });
        if (currentPhone !== phone) {
            waWabaTemplatesList = null;
            waWabaTemplatesLoading = false;
            waLastMessagesFingerprint = null;
            waLastHandlerFingerprint = null;
            waLastPollPhone = null;
        }
        currentPhone = phone;
        window.__waOpenPhone = phone;
        var initialOpen = document.getElementById('wa-initial-open-phone');
        if (initialOpen) {
            initialOpen.value = phone;
        }
        waEnsureOpenChatListItem(phone);
        waMarkSelectedChatInList(phone, { scroll: true });
        waSyncOpenChatInUrl(phone);
        waCustomerName = '';
        startPolling();
        loadMessages(phone, false);
        waInitConvTemplatePicker();
    }
    window.__waOpenChat = openChat;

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
                toastr.info({!! json_encode(translate('WhatsApp_reply_original_not_loaded')) !!});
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

    function waRenderForwardList(items) {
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
            h += '<input type="checkbox" class="form-check-input flex-shrink-0 mt-0 wa-forward-cb"' + checked + ' data-phone="' + ph + '">';
            h += '<div class="flex-grow-1 min-w-0 text-start">';
            h += '<div class="fw-medium text-truncate">' + escapeHtml(line) + '</div>';
            h += '<div class="small text-muted text-truncate">' + ph + '</div>';
            h += '</div></label>';
        });
        listEl.innerHTML = h;
        listEl.querySelectorAll('.wa-forward-cb').forEach(function (cb) {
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

    function waOpenForwardModal() {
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
        fetch(activeChatsForForwardUrl + '?exclude_phone=' + encodeURIComponent(currentPhone || ''), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(function (r) {
                return r.json();
            })
            .then(function (res) {
                waForwardChatsCache = res.data || [];
                waRenderForwardList(waForwardChatsFilter(waForwardChatsCache, searchEl ? searchEl.value : ''));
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

    function waApplyMessagingWindow(res) {
        var mw = res.messaging_window;
        var open = true;
        if (mw && Object.prototype.hasOwnProperty.call(mw, 'session_open')) {
            open = !!mw.session_open;
        }
        waSessionWindowOpen = open;

        var panel = document.getElementById('wa-waba-template-panel');
        var convWrap = document.getElementById('wa-conv-tpl-wrap');
        var openBlock = document.getElementById('wa-reply-session-open-block');
        var ta = document.getElementById('wa-reply-body');
        var attLabel = document.querySelector('label[for="wa-attachment-input"]');
        var emojiBtn = document.getElementById('wa-emoji-toggle');
        var handler = res.handler || currentHandler || { type: 'AI' };
        var showComposer = waCanSendOnThread(handler);
        var sysLink = res.system_link || null;
        var isProviderThread = !!(sysLink && sysLink.provider && !sysLink.customer);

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
                phone: String(currentPhone || '').trim(),
                contactName: String(res.customer_name || waCustomerName || '').trim(),
                isProvider: isProviderThread
            });
        }

        if (!showComposer) {
            if (panel) panel.classList.add('d-none');
            if (openBlock) openBlock.classList.add('d-none');
            return;
        }

        if (open) {
            var manualTplOpen = !!(window.WaInboxTemplatePicker && window.WaInboxTemplatePicker.isManualOpen());
            if (panel) panel.classList.toggle('d-none', !manualTplOpen);
            if (openBlock) openBlock.classList.toggle('d-none', manualTplOpen);
            if (convWrap) convWrap.classList.toggle('d-none', manualTplOpen);
            if (ta) {
                ta.disabled = false;
                ta.removeAttribute('placeholder');
            }
            if (attLabel) {
                attLabel.classList.remove('opacity-50', 'pe-none');
            }
            if (attachmentInputEl) attachmentInputEl.disabled = false;
            if (emojiBtn) emojiBtn.disabled = false;
            updateSendDisabled();
            if (manualTplOpen) {
                waLoadWabaTemplatesIfNeeded();
            }
            return;
        }

        if (window.WaInboxTemplatePicker) {
            window.WaInboxTemplatePicker.setManualOpen(false);
        }
        if (panel) panel.classList.remove('d-none');
        if (openBlock) openBlock.classList.add('d-none');
        if (convWrap) convWrap.classList.add('d-none');
        if (ta) {
            ta.disabled = true;
            ta.value = '';
            ta.setAttribute('placeholder', strSessionTextareaPh);
        }
        if (attLabel) {
            attLabel.classList.add('opacity-50', 'pe-none');
        }
        if (attachmentInputEl) attachmentInputEl.disabled = true;
        if (emojiBtn) emojiBtn.disabled = true;
        var emojiPanelMw = document.getElementById('wa-emoji-panel');
        if (emojiPanelMw) emojiPanelMw.classList.add('d-none');
        waHideTplSuggest();
        updateSendDisabled();
        waLoadWabaTemplatesIfNeeded();
    }

    function waTemplateSelectValue(t) {
        return (t.name || '') + '|' + (t.language || '');
    }

    function waParseTemplateRaw(raw) {
        raw = String(raw || '').trim();
        if (!raw || raw === strWaSessionTplSelectPlaceholder) {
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

    function waTemplateParamCountFromDom(prefix) {
        var n = 0;
        while (document.getElementById(prefix + (n + 1))) {
            n++;
        }
        return n;
    }

    function waSyntheticWabaTemplate(name, lang) {
        name = String(name || '').trim();
        if (!name || name === strWaSessionTplSelectPlaceholder) {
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
            if (!name || name === strWaSessionTplSelectPlaceholder) {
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

    function waSyncWabaTemplateSelect2Layout($nativeSelect) {
        if (typeof jQuery === 'undefined' || !$nativeSelect || !$nativeSelect.length) {
            return;
        }
        var $c = $nativeSelect.next('.select2-container');
        if ($c.length) {
            $c.css({ width: '100%', maxWidth: '100%', minWidth: 0 });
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

    function waBindWabaTemplateSelect2Chrome($s) {
        if (!$s || !$s.length) {
            return;
        }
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
                    var $searchWrap = $dd.find('.select2-search--dropdown');
                    var $search = $searchWrap.find('.select2-search__field');
                    if ($search.length) {
                        $search.attr('placeholder', 'Search by template name or message...');
                        if (!$searchWrap.hasClass('select2-search-has-icon')) {
                            $searchWrap.addClass('select2-search-has-icon')
                                .append('<span class="material-icons select2-search__icon text-muted" style="font-size:18px;">search</span>');
                        }
                        $search.trigger('focus');
                    }
                });
            });
    }

    function waPopulateWabaTemplateSelectOptions(sel) {
        if (!sel || !waWabaTemplatesList) {
            return;
        }
        sel.innerHTML = '<option value="">' + escapeHtml(strWaSessionTplSelectPlaceholder) + '</option>';
        waWabaTemplatesList.forEach(function (t) {
            var opt = document.createElement('option');
            var previewFull = String(t.preview || t.body_text || '').trim();
            var previewText = previewFull.replace(/\s+/g, ' ').trim();
            opt.value = waTemplateSelectValue(t);
            opt.textContent = (t.name || '') + ' · ' + (t.language || '') + (t.category ? ' (' + t.category + ')' : '');
            opt.setAttribute('data-n', String(t.body_placeholder_count != null ? t.body_placeholder_count : 0));
            opt.setAttribute('data-wa-tpl-name', t.name || '');
            opt.setAttribute('data-wa-tpl-language', t.language || '');
            opt.setAttribute('data-wa-tpl-category', t.category || '');
            opt.setAttribute('data-wa-tpl-preview', previewText);
            opt.setAttribute('data-wa-tpl-preview-full', previewFull);
            sel.appendChild(opt);
        });
    }

    function waInitWabaTemplateSelect2(forceReinit) {
        var sel = document.getElementById('wa-waba-template-select');
        if (!sel || typeof jQuery === 'undefined' || !jQuery.fn || !jQuery.fn.select2) {
            return;
        }
        var $s = jQuery(sel);
        if (!forceReinit && $s.data('select2') && $s.hasClass('select2-hidden-accessible')) {
            waBindWabaTemplateSelect2Chrome($s);
            waSyncWabaTemplateSelect2Layout($s);
            return;
        }
        waDestroyWabaTemplateSelect2();
        $s = jQuery(sel);
        $s.select2({
            width: '100%',
            dropdownParent: jQuery('body'),
            dropdownCssClass: 'select2-wa-session-tpl-dd',
            placeholder: strWaSessionTplSelectPlaceholder,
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
        $s.off('change.waWabaTpl select2:select.waWabaTpl select2:clear.waWabaTpl')
            .on('change.waWabaTpl select2:select.waWabaTpl select2:clear.waWabaTpl', function () {
                waRebuildWabaTemplateFields();
            });
        waBindWabaTemplateSelect2Chrome($s);
        waSyncWabaTemplateSelect2Layout($s);
        requestAnimationFrame(function () {
            waSyncWabaTemplateSelect2Layout($s);
        });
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
            window.WaInboxTemplatePicker.setLoading(strLoadingEllipsis);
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

    /** Meta-style double-brace placeholders; build with unicode escapes so Blade does not parse them. */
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
        if (htc === 0 && tpl.header_named_param_names && tpl.header_named_param_names.length) {
            htc = tpl.header_named_param_names.length;
        }
        if (bpc === 0 && tpl.body_named_param_names && tpl.body_named_param_names.length) {
            bpc = tpl.body_named_param_names.length;
        }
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

    function waChatMessagesInner(panel) {
        if (!panel) {
            return null;
        }
        var inner = panel.querySelector('.wa-chat-messages-inner');
        if (!inner) {
            inner = document.createElement('div');
            inner.className = 'wa-chat-messages-inner px-3 pt-2';
            panel.textContent = '';
            panel.appendChild(inner);
        }
        return inner;
    }

    function waConvLeadsEscapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function waConvLeadsFormatPhoneDisplay(phoneRaw) {
        return formatPhoneDisplay(phoneRaw);
    }

    function waConvLeadsRenderTable(leads) {
        if (!leads || !leads.length) {
            return '<p class="text-muted mb-0">' + waConvLeadsEscapeHtml(strConvLeadsEmpty) + '</p>';
        }
        function leadTypeMeta(type) {
            var normalized = String(type || '').toLowerCase();
            if (normalized === 'invalid') {
                return { label: 'Invalid', badgeClass: 'bg-danger text-white' };
            }
            if (normalized === 'customer') {
                return { label: 'Customer', badgeClass: 'bg-success text-white' };
            }
            if (normalized === 'provider') {
                return { label: 'Provider', badgeClass: 'bg-primary text-white' };
            }
            if (normalized === 'future_customer') {
                return { label: 'Future Customer', badgeClass: 'bg-info text-dark' };
            }
            if (normalized === 'unknown') {
                return { label: 'Unknown', badgeClass: 'bg-warning text-dark' };
            }
            var fallbackLabel = String(type || '—').replace(/_/g, ' ');
            return { label: fallbackLabel, badgeClass: 'bg-warning text-dark' };
        }
        var html = '<div class="table-responsive"><table class="table table-sm align-middle text-nowrap">';
        html += '<thead><tr><th>ID</th><th>Name</th><th>Phone</th><th>Type</th><th>Status</th><th>Received</th><th class="text-end">Action</th></tr></thead><tbody>';
        leads.forEach(function (lead) {
            var typeMeta = leadTypeMeta(lead.lead_type);
            html += '<tr>';
            html += '<td>#' + waConvLeadsEscapeHtml(String(lead.id != null ? lead.id : '')) + '</td>';
            html += '<td>' + waConvLeadsEscapeHtml(lead.name || '—') + '</td>';
            html += '<td>' + waConvLeadsEscapeHtml(waConvLeadsFormatPhoneDisplay(lead.phone_number)) + '</td>';
            html += '<td><span class="badge rounded-pill ' + typeMeta.badgeClass + '">' + waConvLeadsEscapeHtml(typeMeta.label) + '</span></td>';
            var isOpen = !!lead.is_open;
            var statusLabel = isOpen ? 'Open' : 'Closed';
            var statusClass = isOpen ? 'bg-danger' : 'bg-success';
            html += '<td><span class="badge rounded-pill ' + statusClass + '">' + waConvLeadsEscapeHtml(statusLabel) + '</span></td>';
            html += '<td>' + waConvLeadsEscapeHtml(lead.received_at || '—') + '</td>';
            html += '<td class="text-end"><a href="' + waConvLeadsEscapeHtml(lead.url || '#') + '" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success">' + waConvLeadsEscapeHtml(strViewLeadLink) + '</a></td>';
            html += '</tr>';
        });
        html += '</tbody></table></div>';
        return html;
    }

    function waCreateLeadFromChat(phoneRaw) {
        if (!canCreateLeadFromChat || !createLeadFromChatUrl || !phoneRaw) {
            return;
        }
        var runCreate = function () {
            return fetch(createLeadFromChatUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({
                    phone: phoneRaw,
                    name: waCustomerName || ''
                })
            }).then(function (r) {
                return r.json().then(function (json) {
                    return { ok: r.ok, data: json || {} };
                });
            }).then(function (result) {
                if (!result.ok || !result.data.ok) {
                    throw new Error((result.data && result.data.message) || 'Failed');
                }
                if (result.data.lead_url) {
                    window.location.href = result.data.lead_url;
                    return;
                }
                if (window.toastr && typeof window.toastr.success === 'function') {
                    window.toastr.success((result.data && result.data.message) || strNewLead);
                }
            }).catch(function (err) {
                if (window.Swal) {
                    Swal.showValidationMessage(err && err.message ? err.message : 'Failed');
                }
                throw err;
            });
        };
        if (window.Swal) {
            Swal.fire({
                title: strNewLead,
                text: strCreateLeadFromChatConfirm,
                icon: 'question',
                showCancelButton: true,
                reverseButtons: true,
                confirmButtonText: '{{ translate('Yes') }}',
                cancelButtonText: '{{ translate('Cancel') }}',
                showLoaderOnConfirm: true,
                expectRejections: true,
                allowOutsideClick: function () { return !Swal.isLoading(); },
                preConfirm: runCreate
            });
            return;
        }
        if (typeof window.adminConfirm === 'function') {
            window.adminConfirm(strCreateLeadFromChatConfirm).then(function (ok) {
                if (ok) {
                    runCreate();
                }
            });
        }
    }

    function waOpenConversationLeadsModal(phoneRaw) {
        var modalEl = document.getElementById('wa-conversation-leads-modal');
        var bodyEl = document.getElementById('wa-conversation-leads-body');
        if (!modalEl || !bodyEl || !phoneRaw) {
            return;
        }
        bodyEl.innerHTML = '<div class="text-center py-4 text-muted">' + waConvLeadsEscapeHtml(strLoadingEllipsis) + '</div>';
        var bsModal = new bootstrap.Modal(modalEl);
        bsModal.show();
        fetch(waUserDetailsForLeadsUrl + '?phone=' + encodeURIComponent(phoneRaw), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            return r.json().then(function (json) {
                return { ok: r.ok, data: json };
            });
        }).then(function (result) {
            var data = result.data || {};
            if (data.error) {
                bodyEl.innerHTML = '<div class="alert alert-danger">' + waConvLeadsEscapeHtml(data.error || 'Failed to load') + '</div>';
                return;
            }
            var html = waConvLeadsRenderTable(data.leads || []);
            if (canCreateLeadFromChat) {
                html += '<div class="d-flex justify-content-end mt-3">'
                    + '<button type="button" class="btn btn-sm btn-outline-secondary" id="wa-conv-leads-create-btn">'
                    + waConvLeadsEscapeHtml(strNewLead)
                    + '</button></div>';
            }
            bodyEl.innerHTML = html;
            var createBtn = document.getElementById('wa-conv-leads-create-btn');
            if (createBtn) {
                createBtn.addEventListener('click', function () {
                    waCreateLeadFromChat(phoneRaw);
                });
            }
        }).catch(function () {
            bodyEl.innerHTML = '<div class="alert alert-danger">' + waConvLeadsEscapeHtml('Failed to load leads') + '</div>';
        });
    }

    function waHandlerFingerprint(handler) {
        handler = handler || {};
        return String(handler.type || '') + ':' + String(handler.id != null ? handler.id : '');
    }

    function waMessagesFingerprint(res) {
        var msgs = res.data || [];
        var sigs = msgs.map(function (m) {
            return [
                m.id != null ? String(m.id) : '',
                (m.status || '').toLowerCase(),
                JSON.stringify(m.reactions || {}),
            ].join(',');
        });
        var mw = res.messaging_window || {};
        return msgs.length + '|' + sigs.join(';') + '|' + (mw.session_open ? '1' : '0');
    }

    function waCanAppendPollMessages(msgs, inner) {
        if (!inner || !msgs || !msgs.length) {
            return false;
        }
        var existing = inner.querySelectorAll('.wa-msg-row[data-message-id]');
        var n = existing.length;
        if (n === 0 || n >= msgs.length) {
            return false;
        }
        for (var i = 0; i < n; i++) {
            var domId = existing[i].getAttribute('data-message-id') || '';
            var msg = msgs[i];
            var msgId = msg && msg.id != null ? String(msg.id) : '';
            if (domId !== msgId) {
                return false;
            }
        }
        return true;
    }

    function waBindMessageMediaPreviews(scope) {
        if (!scope) {
            return;
        }
        scope.querySelectorAll('.whatsapp-video-thumb').forEach(function (btn) {
            if (btn.dataset.waMediaBound === '1') {
                return;
            }
            btn.dataset.waMediaBound = '1';
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                openVideoPreview(this.getAttribute('data-video-url'));
            });
        });
        scope.querySelectorAll('.whatsapp-audio-thumb').forEach(function (btn) {
            if (btn.dataset.waMediaBound === '1') {
                return;
            }
            btn.dataset.waMediaBound = '1';
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                openAudioPreview(this.getAttribute('data-audio-url'));
            });
        });
    }

    function waBuildMessagesHtml(messages) {
        var html = '';
        (messages || []).forEach(function (m) {
                    var isOut = (m.direction || '').toUpperCase() === 'OUT';
                    var time = '';
                    if (m.created_at) {
                        time = waFormatChatMessageTime(m.created_at);
                    }
                    var rawMsg = String(m.message_text || m.body || '');
                    var mediaUrl = m.media_url || '';
                    var msgType = (m.message_type || '').toUpperCase();
                    var body;
                    if (msgType === 'TEMPLATE' && rawMsg.indexOf('\n\n') !== -1) {
                        var ix = rawMsg.indexOf('\n\n');
                        var tLine = rawMsg.slice(0, ix).trim();
                        var tRest = rawMsg.slice(ix + 2).trim();
                        body = '<div class="fw-semibold small">' + escapeHtml(tLine) + '</div>';
                        if (tRest) {
                            body += '<div class="mt-2 small wa-template-msg-body" style="white-space:pre-wrap;">' + waEscapeHtmlThenNl2br(tRest) + '</div>';
                        }
                    } else {
                        body = waEscapeHtmlThenNl2br(rawMsg);
                    }
                    var isDocument = msgType === 'DOCUMENT';
                    var isVideo = msgType === 'VIDEO';
                    var isAudio = msgType === 'AUDIO';
                    var isImage = msgType === 'IMAGE' || msgType === 'MEDIA';
                    var isMedia = isImage || isVideo || isAudio || isDocument;
                    var status = (m.status || '').toLowerCase();
                    var statusIcon = '';
                    var statusLabel = '';
                    if (isOut) {
                        if (status === 'sent') {
                            statusIcon = ' <span class="opacity-75">✓</span>';
                            statusLabel = 'Sent';
                        } else if (status === 'delivered') {
                            statusIcon = ' <span class="opacity-75">✓✓</span>';
                            statusLabel = 'Delivered';
                        } else if (status === 'read') {
                            statusIcon = ' <span class="opacity-75" style="color:#8ecae6">✓✓</span>';
                            statusLabel = 'Read';
                        } else if (status === 'failed') {
                            statusLabel = 'Failed';
                        }
                    }
                    var statusDetail = (m.status_detail || '').trim();
                    var sentBy = (m.sent_by || '').trim();
                    var midAttr = (m.id != null && m.id !== '') ? String(m.id) : '';
                    var rowFocusClass = (stickyFocusMessageId !== null && m.id != null && Number(m.id) === stickyFocusMessageId)
                        ? ' wa-msg-selected'
                        : '';
                    var waMid = (m.wa_message_id && String(m.wa_message_id).trim()) || '';
                    var safeWaMidAttr = waMid.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                    var canReply = waCanSendOnThread(currentHandler) && waMid !== '';
                    var canReact = canReply && !isOut && waSessionWindowOpen;
                    var plainForCopy = rawMsg;
                    var copyB64 = waB64EncodeUtf8(plainForCopy);
                    var hasCopyText = plainForCopy.trim() !== '';
                    var previewPlain = plainForCopy.replace(/\s+/g, ' ').trim();
                    if (previewPlain.length > 140) previewPlain = previewPlain.slice(0, 140) + '…';
                    var safePreviewAttr = previewPlain.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    var rowDir = isOut ? 'out' : 'in';
                    var rowAlign = isOut ? 'wa-msg-row--out align-items-end' : 'wa-msg-row--in align-items-start';
                    html += '<div class="mb-3 d-flex flex-column wa-msg-row ' + rowAlign + rowFocusClass + '" data-message-id="' + midAttr.replace(/"/g, '') + '" data-wa-message-id="' + safeWaMidAttr + '" data-msg-direction="' + rowDir + '">';
                    var hasReactStrip = canReact;
                    var hasBottomStrip = canReply || hasCopyText;
                    if (hasReactStrip) {
                        html += '<div class="wa-msg-react-strip wa-msg-react-strip--' + rowDir + '">';
                        var quickReactTop = ['👍','❤️','😂','😮','😢','🙏'];
                        quickReactTop.forEach(function(em) {
                            html += '<button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-send-reaction" data-wa-mid="' + safeWaMidAttr + '" data-emoji="' + em.replace(/"/g, '&quot;') + '" title="' + strReact + '">' + em + '</button>';
                        });
                        html += '</div>';
                    }
                    var bubbleCls = 'wa-msg-bubble rounded px-3 py-2 ' + (isOut ? 'bg-primary text-white' : 'bg-light');
                    html += '<div class="' + bubbleCls + '">';
                    var rp = (m.reply_preview || '').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                    var replyTargetWa = (m.reply_to_wa_message_id && String(m.reply_to_wa_message_id).trim()) || '';
                    var safeJumpWa = replyTargetWa.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                    if (rp) {
                        var qCls = 'wa-reply-quote-snippet fz-11 mb-2 mt-1 px-2 py-1 rounded-1 text-start';
                        if (isOut) {
                            qCls += ' wa-reply-quote-snippet--out-hover';
                        }
                        if (replyTargetWa) {
                            html += '<button type="button" class="wa-reply-preview-jump ' + qCls + '" data-jump-wa-mid="' + safeJumpWa + '" title="' + strGoToReplied + '">' + rp + '</button>';
                        } else {
                            html += '<div class="' + qCls + '">' + rp + '</div>';
                        }
                    }
                    if (isDocument && mediaUrl) {
                        var docName = String(waBasenameFromMediaUrl(mediaUrl))
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;');
                        html += '<div class="mt-1 d-flex align-items-center gap-2"><a href="' + mediaUrl.replace(/"/g, '&quot;') + '" target="_blank" rel="noopener" class="text-decoration-none d-flex align-items-center gap-2">';
                        html += '<span class="opacity-90">📄</span><span class="text-break">' + docName + '</span></a></div>';
                    } else if (isVideo && mediaUrl) {
                        var safeVideoUrl = mediaUrl.replace(/"/g, '&quot;');
                        html += '<div class="mt-1">';
                        html += '<button type="button" class="btn p-0 border-0 bg-transparent whatsapp-video-thumb" data-video-url="' + safeVideoUrl + '">';
                        html += '<div class="position-relative bg-dark" style="width:220px; height:140px; border-radius:8px; overflow:hidden;">';
                        html += '<div class="position-absolute top-50 start-50 translate-middle text-white d-flex flex-column align-items-center justify-content-center">';
                        html += '<div style="width:58px; height:58px; border-radius:50%; background:rgba(0,0,0,0.55); display:flex; align-items:center; justify-content:center;">';
                        html += '<span style="border-style:solid; border-width:10px 0 10px 16px; border-color:transparent transparent transparent white; margin-left:3px;"></span>';
                        html += '</div>';
                        html += '</div>';
                        html += '</div>';
                        html += '</button>';
                        html += '</div>';
                    } else if (isAudio && mediaUrl) {
                        var safeAudioUrl = mediaUrl.replace(/"/g, '&quot;');
                        html += '<div class="mt-1">';
                        html += '<button type="button" class="btn p-0 border-0 bg-transparent whatsapp-audio-thumb" data-audio-url="' + safeAudioUrl + '">';
                        html += '<div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill bg-white text-dark border">';
                        html += '<span class="bg-primary rounded-circle d-flex align-items-center justify-content-center" style="width:32px; height:32px;">';
                        html += '<span style="border-style:solid; border-width:6px 0 6px 10px; border-color:transparent transparent transparent #fff; margin-left:2px;"></span>';
                        html += '</span>';
                        html += '<span class="small">Play audio</span>';
                        html += '</div>';
                        html += '</button>';
                        html += '</div>';
                    } else if (isImage && mediaUrl) {
                        html += '<div class="mt-1"><img src="' + mediaUrl.replace(/"/g, '&quot;') + '" alt="" style="max-width:100%; max-height:280px; object-fit:contain; border-radius:6px;" /></div>';
                    }
                    if (body) {
                        html += '<div class="mt-1">' + body + '</div>';
                    }
                    html += waFormatReactionsStrip(isOut, m.reactions || {});
                    html += '</div>';
                    var staffMetaParts = [];
                    staffMetaParts.push(isOut ? 'OUT' : 'IN');
                    staffMetaParts.push(msgType || 'TEXT');
                    if (time) {
                        staffMetaParts.push(time);
                    }
                    if (isOut && statusLabel) {
                        staffMetaParts.push(statusLabel);
                    }
                    var staffMetaLine = staffMetaParts.join(' · ');
                    if (isOut && sentBy) {
                        staffMetaLine += ' · Sent by ' + sentBy.replace(/</g, '&lt;');
                    }
                    html += '<div class="wa-msg-staff-note text-start">';
                    html += '<div class="wa-msg-staff-note__label">' + String(strStaffHeading || 'Staff').replace(/</g, '&lt;') + '</div>';
                    html += '<div class="text-break">' + staffMetaLine.replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
                    if (isOut && status === 'failed' && statusDetail) {
                        var safeDetail = statusDetail.replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                        html += '<div class="mt-1 text-danger text-break">' + safeDetail + '</div>';
                    }
                    if (isOut && waMid === '' && status !== 'failed') {
                        var safeNotSent = String(strOutNotSent || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        html += '<div class="mt-1 text-warning">' + safeNotSent + '</div>';
                    }
                    html += '</div>';
                    if (hasBottomStrip) {
                        html += '<div class="wa-msg-bottom-strip wa-msg-bottom-strip--' + rowDir + '">';
                        if (canReply) {
                            html += '<button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-action-reply" data-wa-mid="' + safeWaMidAttr + '" data-preview="' + safePreviewAttr + '" title="' + escapeHtml(strReply) + '"><span class="material-icons" aria-hidden="true">reply</span></button>';
                        }
                        if (hasCopyText) {
                            html += '<button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-action-copy" data-copy-b64="' + escapeHtml(copyB64) + '" title="' + escapeHtml(strCopy) + '"><span class="material-icons" aria-hidden="true">content_copy</span></button>';
                        }
                        if (canReply && hasCopyText && activeChatsForForwardUrl) {
                            html += '<button type="button" class="btn btn-link btn-sm wa-msg-action-icon wa-action-forward" data-copy-b64="' + escapeHtml(copyB64) + '" title="' + escapeHtml(strForward) + '"><span class="material-icons" aria-hidden="true">forward</span></button>';
                        }
                        html += '</div>';
                    }
                    html += '</div>';
                });
        return html;
    }

    function loadMessages(phone, isPoll) {
        var panel = document.getElementById('whatsapp-chat-messages');
        if (!panel) {
            return;
        }
        var seq = ++waLoadMessagesSeq;
        var requestedPhone = phone;
        var inner = waChatMessagesInner(panel);
        var wasNearBottom = true;
        if (isPoll && panel) {
            var threshold = 100;
            wasNearBottom = (panel.scrollHeight - panel.scrollTop - panel.clientHeight) <= threshold;
        }
        if (!isPoll && inner) {
            inner.innerHTML = '<div class="text-center py-4 text-muted">Loading…</div>';
        }
        var url = messagesUrl + '?phone=' + encodeURIComponent(phone) + '&full=1&mark_seen=1';
        if (stickyFocusMessageId) {
            url += '&focus_message_id=' + encodeURIComponent(String(stickyFocusMessageId));
        }
        fetch(url)
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (seq !== waLoadMessagesSeq || !waInboxAlive()) {
                    return;
                }
                if (currentPhone && !waChatPhonesMatch(currentPhone, requestedPhone) && !(res.thread_phone && waChatPhonesMatch(currentPhone, res.thread_phone))) {
                    return;
                }
                if (res.thread_phone) {
                    var ctp = String(res.thread_phone).trim();
                    if (ctp) {
                        var rpeSync = document.getElementById('whatsapp-reply-phone');
                        if (currentPhone && waChatPhonesMatch(currentPhone, ctp)) {
                            if (rpeSync) {
                                rpeSync.value = currentPhone;
                            }
                        } else {
                            phone = ctp;
                            if (rpeSync) {
                                rpeSync.value = ctp;
                            }
                            if (!currentPhone || !waChatPhonesMatch(currentPhone, ctp)) {
                                currentPhone = ctp;
                                window.__waOpenPhone = ctp;
                                waEnsureOpenChatListItem(ctp);
                                waMarkSelectedChatInList(ctp);
                                waSyncOpenChatInUrl(ctp);
                            }
                        }
                    }
                }
                waApplyMessagingWindow(res);

                var handler = res.handler || currentHandler || { type: 'AI', id: null, name: 'AI' };
                var msgFingerprint = waMessagesFingerprint(res);
                var handlerFingerprint = waHandlerFingerprint(handler);
                var phoneChanged = waLastPollPhone !== phone;
                if (!isPoll || phoneChanged) {
                    waLastPollPhone = phone;
                }
                var msgsUnchanged = isPoll && !phoneChanged && msgFingerprint === waLastMessagesFingerprint;
                var handlerUnchanged = isPoll && !phoneChanged && handlerFingerprint === waLastHandlerFingerprint;

                if (isPoll && !phoneChanged && msgsUnchanged && handlerUnchanged) {
                    currentHandler = handler;
                    try {
                        if (typeof window.pkAdminRefreshWhatsAppUnread === 'function') {
                            window.pkAdminRefreshWhatsAppUnread({ skipSound: true });
                        }
                    } catch (e) {}
                    return;
                }

                var msgs = res.data || [];
                var didUpdateMessages = false;
                if (!msgsUnchanged) {
                    var canAppend = isPoll && !phoneChanged && waCanAppendPollMessages(msgs, inner);
                    if (canAppend) {
                        var existingCount = inner.querySelectorAll('.wa-msg-row[data-message-id]').length;
                        var appendHtml = waBuildMessagesHtml(msgs.slice(existingCount));
                        if (appendHtml && inner) {
                            inner.insertAdjacentHTML('beforeend', appendHtml);
                            waBindMessageMediaPreviews(inner);
                            didUpdateMessages = true;
                        }
                    } else {
                        var html = waBuildMessagesHtml(msgs);
                        if (inner) {
                            inner.innerHTML = html || '<p class="text-muted text-center py-4">No messages yet</p>';
                        }
                        waBindMessageMediaPreviews(panel);
                        didUpdateMessages = true;
                    }
                    waLastMessagesFingerprint = msgFingerprint;
                }
                if (didUpdateMessages) {
                    if (!isPoll && stickyFocusMessageId) {
                        requestAnimationFrame(function() {
                            var hit = panel.querySelector('.wa-msg-row[data-message-id="' + String(stickyFocusMessageId) + '"]');
                            if (hit) {
                                hit.scrollIntoView({ block: 'center', behavior: 'smooth' });
                            }
                        });
                    } else if (!isPoll || wasNearBottom) {
                        panel.scrollTop = panel.scrollHeight;
                    }
                }
                var rebuildToolbar = !isPoll || phoneChanged || !handlerUnchanged;
                if (!isPoll || phoneChanged) {
                    var sysPillsEl = document.getElementById('whatsapp-chat-system-pills');
                    if (sysPillsEl) {
                        sysPillsEl.innerHTML = waRenderedSystemPills(res.system_link || {}, true);
                    }
                    var headerLineAfter = document.getElementById('whatsapp-chat-phone-line');
                    if (headerLineAfter && res.display_line) {
                        if (window.WaPhoneDisplay && typeof window.WaPhoneDisplay.setChatTitle === 'function') {
                            window.WaPhoneDisplay.setChatTitle(headerLineAfter, currentPhone || '', res.display_line);
                        } else {
                            headerLineAfter.textContent = res.display_line;
                        }
                    }
                    waRenderAdAttribution(res.ad_attribution || null);
                    waCustomerName = (res.customer_name != null && res.customer_name !== undefined)
                        ? String(res.customer_name).trim()
                        : '';
                }
                if (rebuildToolbar) {
                var leadsViewSlot = document.getElementById('whatsapp-chat-view-leads-slot');
                var overSlot = document.getElementById('whatsapp-chat-override-slot');
                var overSlotMobile = document.getElementById('whatsapp-chat-override-slot-mobile');
                var delSlot = document.getElementById('whatsapp-chat-delete-slot');
                if (leadsViewSlot) leadsViewSlot.innerHTML = '';
                if (overSlot) overSlot.innerHTML = '';
                if (overSlotMobile) overSlotMobile.innerHTML = '';
                waSyncHandoffMobileBarVisible(false);
                if (delSlot) delSlot.innerHTML = '';
                if (leadsViewSlot && phone) {
                    var btnViewLeads = document.createElement('button');
                    btnViewLeads.type = 'button';
                    btnViewLeads.className = 'btn btn-sm btn-success text-white';
                    btnViewLeads.textContent = strViewLeads;
                    btnViewLeads.addEventListener('click', function () {
                        waOpenConversationLeadsModal(phone);
                    });
                    leadsViewSlot.appendChild(btnViewLeads);
                    if (canCreateLeadFromChat) {
                        var btnNewLead = document.createElement('button');
                        btnNewLead.type = 'button';
                        btnNewLead.className = 'btn btn-sm btn-outline-secondary ms-1';
                        btnNewLead.textContent = strNewLead;
                        btnNewLead.addEventListener('click', function () {
                            waCreateLeadFromChat(phone);
                        });
                        leadsViewSlot.appendChild(btnNewLead);
                    }
                }
                var skipMetaUi =
                    (document.getElementById('wa-chat-status-select') &&
                        !document.getElementById('wa-chat-status-select').classList.contains('d-none')) ||
                    (document.getElementById('wa-manage-tags-panel') &&
                        !document.getElementById('wa-manage-tags-panel').classList.contains('d-none'));
                if (!skipMetaUi && (!isPoll || phoneChanged)) {
                    waApplyChatHeaderMeta(phone, res);
                }
                var actions = document.getElementById('whatsapp-chat-actions');
                if (actions) {
                    actions.innerHTML = '';
                    if (res.booking_link) {
                        var a = document.createElement('a');
                        a.href = res.booking_link;
                        a.target = '_blank';
                        a.className = 'btn btn-sm btn--primary';
                        a.textContent = 'View Booking';
                        actions.appendChild(a);
                    }
                    if (res.conversation_state && (res.conversation_state.active_module || res.conversation_state.current_step)) {
                        var span = document.createElement('span');
                        span.className = 'badge bg-secondary';
                        span.textContent = (res.conversation_state.active_module || '') + ' · ' + (res.conversation_state.current_step || '');
                        actions.appendChild(span);
                    }
                }

                // Handler UI: who owns this chat, and override/assign-back controls
                currentHandler = handler;
                var replyOpenBlock = document.getElementById('wa-reply-session-open-block');
                var replyFooter = document.querySelector('.wa-chat-reply-footer');
                var canSend = waCanSendOnThread(handler);
                if (replyFooter) {
                    replyFooter.style.display = canSend ? '' : 'none';
                }
                if (replyOpenBlock) {
                    replyOpenBlock.style.display = canSend ? '' : 'none';
                }

                var handledPillEl = document.getElementById('whatsapp-chat-handled-pill');
                if (handledPillEl) {
                    handledPillEl.innerHTML = waRenderedHandledPill(handler);
                }

                if (handler.type === 'AI' && canWaHandoff) {
                    var btnTake = document.createElement('button');
                    btnTake.type = 'button';
                    btnTake.className = 'btn btn-sm btn--primary';
                    btnTake.textContent = strOverrideChat;
                    btnTake.onclick = function () {
                        Swal.fire({
                            title: 'Are you sure you want to override this chat?',
                            text: 'Overriding means AI will no longer respond to this chat until it is assigned back.',
                            icon: 'warning',
                            showCancelButton: true,
                            cancelButtonColor: 'var(--bs-secondary)',
                            confirmButtonColor: 'var(--bs-primary)',
                            cancelButtonText: '{{ translate('Cancel') }}',
                            confirmButtonText: '{{ translate('Yes') }}',
                            reverseButtons: true,
                            showLoaderOnConfirm: true,
                            expectRejections: true,
                            allowOutsideClick: () => !Swal.isLoading(),
                            preConfirm: function () {
                                return fetch(handoffUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                        'X-Requested-With': 'XMLHttpRequest'
                                    },
                                    body: JSON.stringify({ phone: phone, mode: 'take' })
                                })
                                    .then(function (response) {
                                        return response.json().then(
                                            function (body) {
                                                if (!response.ok) {
                                                    return Promise.reject(waFormatJsonErrorBody(body, response));
                                                }
                                                if (body && body.ok === false) {
                                                    return Promise.reject(waFormatJsonErrorBody(body, response));
                                                }
                                                return body;
                                            },
                                            function () {
                                                return Promise.reject(
                                                    response.ok
                                                        ? 'Invalid response from server'
                                                        : 'HTTP ' + response.status + (response.statusText ? ': ' + response.statusText : '')
                                                );
                                            }
                                        );
                                    })
                                    .catch(function (err) {
                                        var msg =
                                            err && typeof err === 'string'
                                                ? err
                                                : err && err.message
                                                  ? String(err.message)
                                                  : 'Network error';
                                        return Promise.reject(msg);
                                    });
                            }
                        }).then(function(result) {
                            if (!result.isConfirmed) return;
                            loadMessages(phone, false);
                        });
                    };
                    var handoffSlot = waHandoffActionSlot();
                    if (handoffSlot) {
                        handoffSlot.appendChild(btnTake);
                        waSyncHandoffMobileBarVisible(true);
                    } else if (actions) {
                        actions.appendChild(btnTake);
                    }
                } else if (handler.type === 'USER' && String(handler.id) === String(currentAdminId) && canWaHandoff) {
                    var btnAI = document.createElement('button');
                    btnAI.type = 'button';
                    btnAI.className = 'btn btn-sm btn--secondary';
                    btnAI.textContent = strAssignBackAi;
                    btnAI.onclick = function () {
                        Swal.fire({
                            title: 'Are you sure you want to assign this chat back to AI?',
                            text: 'AI will take over responding to this chat again.',
                            icon: 'warning',
                            showCancelButton: true,
                            cancelButtonColor: 'var(--bs-secondary)',
                            confirmButtonColor: 'var(--bs-primary)',
                            cancelButtonText: '{{ translate('Cancel') }}',
                            confirmButtonText: '{{ translate('Yes') }}',
                            reverseButtons: true,
                            showLoaderOnConfirm: true,
                            expectRejections: true,
                            allowOutsideClick: () => !Swal.isLoading(),
                            preConfirm: function () {
                                return fetch(handoffUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                        'X-Requested-With': 'XMLHttpRequest'
                                    },
                                    body: JSON.stringify({ phone: phone, mode: 'ai' })
                                })
                                    .then(function (response) {
                                        return response.json().then(
                                            function (body) {
                                                if (!response.ok) {
                                                    return Promise.reject(waFormatJsonErrorBody(body, response));
                                                }
                                                if (body && body.ok === false) {
                                                    return Promise.reject(waFormatJsonErrorBody(body, response));
                                                }
                                                return body;
                                            },
                                            function () {
                                                return Promise.reject(
                                                    response.ok
                                                        ? 'Invalid response from server'
                                                        : 'HTTP ' + response.status + (response.statusText ? ': ' + response.statusText : '')
                                                );
                                            }
                                        );
                                    })
                                    .catch(function (err) {
                                        var msg =
                                            err && typeof err === 'string'
                                                ? err
                                                : err && err.message
                                                  ? String(err.message)
                                                  : 'Network error';
                                        return Promise.reject(msg);
                                    });
                            }
                        }).then(function(result) {
                            if (!result.isConfirmed) return;
                            loadMessages(phone, false);
                        });
                    };
                    var handoffSlotAi = waHandoffActionSlot();
                    if (handoffSlotAi) {
                        handoffSlotAi.appendChild(btnAI);
                        waSyncHandoffMobileBarVisible(true);
                    } else if (actions) {
                        actions.appendChild(btnAI);
                    }
                }

                if (canDeleteChatHistory && deleteHistoryUrl) {
                    var btnDel = document.createElement('button');
                    btnDel.type = 'button';
                    btnDel.className = 'btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center px-2';
                    btnDel.setAttribute('title', strDeleteChatTitle);
                    btnDel.setAttribute('aria-label', strDeleteChatTitle);
                    btnDel.innerHTML = '<span class="material-icons" style="font-size:18px;line-height:1;">delete_outline</span>';
                    btnDel.onclick = function () {
                        Swal.fire({
                            title: {!! json_encode(translate('delete_chat') . '?') !!},
                            text: {!! json_encode(translate('are_you_sure')) !!},
                            icon: 'warning',
                            showCancelButton: true,
                            cancelButtonColor: 'var(--bs-secondary)',
                            confirmButtonColor: 'var(--bs-danger)',
                            cancelButtonText: '{{ translate('Cancel') }}',
                            confirmButtonText: '{{ translate('Yes') }}',
                            reverseButtons: true,
                            showLoaderOnConfirm: true,
                            allowOutsideClick: () => !Swal.isLoading(),
                            preConfirm: function () {
                                return fetch(deleteHistoryUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                        'X-Requested-With': 'XMLHttpRequest'
                                    },
                                    body: JSON.stringify({ phone: phone })
                                }).then(function (response) {
                                    if (!response.ok) {
                                        throw new Error('Network response was not ok');
                                    }
                                    return response.json();
                                }).catch(function (error) {
                                    Swal.showValidationMessage('Request failed: ' + error.message);
                                    throw error;
                                });
                            }
                        }).then(function(result) {
                            if (!result.isConfirmed) return;
                            stickyFocusMessageId = null;
                            loadMessages(phone, false);
                            try {
                                var listContainer = document.querySelector('.whatsapp-active-list-container');
                                if (!listContainer || !activeChatsListUrl) return;
                                var loaded = parseInt(listContainer.dataset.loaded || String(waChatListPerPage), 10) || waChatListPerPage;
                                var perPage = Math.max(waChatListPerPage, loaded);
                                waFetchActiveChatsPage(1, perPage, 'replace');
                            } catch (e) {}
                        });
                    };
                    if (delSlot) delSlot.appendChild(btnDel);
                    else if (actions) actions.appendChild(btnDel);
                }
                }
                currentHandler = handler;
                waLastHandlerFingerprint = handlerFingerprint;
                try {
                    if (typeof window.pkAdminRefreshWhatsAppUnread === 'function') {
                        window.pkAdminRefreshWhatsAppUnread({ skipSound: true });
                    }
                } catch (e) {}
            })
            .catch(function() {
                if (!isPoll) {
                    var inEl = waChatMessagesInner(panel);
                    if (inEl) {
                        inEl.innerHTML = '<p class="text-danger text-center py-4">Failed to load messages</p>';
                    }
                }
            });
    }

    function waActiveListScrollParent(listContainer) {
        if (!listContainer) return null;
        var items = listContainer.querySelector('#wa-active-chat-items');
        var n = items ? items.parentElement : null;
        while (n && listContainer.contains(n)) {
            if (n.scrollHeight > n.clientHeight + 1) {
                return n;
            }
            n = n.parentElement;
        }
        return listContainer.querySelector('.wa-active-chat-list-scroll')
            || listContainer.querySelector('.card-body.overflow-auto')
            || listContainer.querySelector('.card-body');
    }

    function startPolling() {
        var t = window.__waChatsInboxTimers || (window.__waChatsInboxTimers = { poll: null, list: null });
        if (t.poll) {
            clearInterval(t.poll);
            t.poll = null;
        }
        if (t.list) {
            clearInterval(t.list);
            t.list = null;
        }
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
        if (activeListTimer) {
            clearInterval(activeListTimer);
            activeListTimer = null;
        }
        if (!currentPhone || !waInboxAlive()) return;
        window.__waOpenPhone = currentPhone;
        pollTimer = setInterval(function() {
            if (!waInboxAlive() || !currentPhone) {
                return;
            }
            loadMessages(currentPhone, true);
        }, 2000);
        t.poll = pollTimer;
    }

    var listCol = document.querySelector('.whatsapp-active-list-container');
    if (listCol) {
        bindActiveChatListClicks(listCol);
        waInitActiveChatLazyLoad();
    }

    window.addEventListener(
        'resize',
        function () {
            waSyncGlobalSearchPlacement();
            waSyncConvHeaderActionsPlacement();
        },
        { passive: true }
    );
    waSyncGlobalSearchPlacement();
    waSyncConvHeaderActionsPlacement();

    (function () {
        var waMobileSearchOc = document.getElementById('wa-mobile-search-offcanvas');
        if (!waMobileSearchOc || typeof bootstrap === 'undefined' || !bootstrap.Offcanvas) {
            return;
        }
        function waPrepareMobileSearchOffcanvas() {
            waSyncGlobalSearchPlacement();
        }
        waMobileSearchOc.addEventListener('show.bs.offcanvas', waPrepareMobileSearchOffcanvas);
        waMobileSearchOc.addEventListener('shown.bs.offcanvas', function () {
            var inp = document.getElementById('wa-global-search');
            if (inp) {
                try {
                    inp.focus();
                } catch (e) {}
            }
        });
        var waListSearchBtn = document.getElementById('wa-mobile-list-search-open');
        if (waListSearchBtn) {
            waListSearchBtn.addEventListener('click', waPrepareMobileSearchOffcanvas);
        }
        var waThreadSearchBtn = document.getElementById('wa-mobile-chat-search-open');
        if (waThreadSearchBtn) {
            waThreadSearchBtn.addEventListener('click', waPrepareMobileSearchOffcanvas);
        }
    })();

    var waMobileBackBtn = document.getElementById('wa-mobile-back-to-chats');
    if (waMobileBackBtn) {
        waMobileBackBtn.addEventListener('click', function (e) {
            e.preventDefault();
            waMobileExitChat();
        });
    }

    document.addEventListener('click', function(e) {
        var tagPanel = document.getElementById('wa-manage-tags-panel');
        if (tagPanel && !tagPanel.classList.contains('d-none') && !e.target.closest('.wa-manage-tags-wrap')) {
            tagPanel.classList.add('d-none');
        }
        if (e.target.closest('#wa-global-search') || e.target.closest('#wa-global-search-dropdown')) {
            return;
        }
        if (typeof window.waHideGlobalSearchDropdown === 'function') {
            window.waHideGlobalSearchDropdown();
        }
        if (
            e.target.closest('#wa-tpl-suggest') ||
            e.target.closest('#wa-reply-body') ||
            e.target.closest('#wa-conv-tpl-wrap') ||
            e.target.closest('.wa-manage-tags-wrap')
        ) {
            return;
        }
        waCloseTplSuggestPanelOnly();
    });

    var waFwdSearchEl = document.getElementById('wa-forward-modal-search');
    if (waFwdSearchEl) {
        waFwdSearchEl.addEventListener('input', function () {
            waRenderForwardList(waForwardChatsFilter(waForwardChatsCache, waFwdSearchEl.value));
        });
    }
    var waFwdSendBtn = document.getElementById('wa-forward-modal-send');
    if (waFwdSendBtn) {
        waFwdSendBtn.addEventListener('click', function () {
            waSendForwardToSelected();
        });
    }

    function waOpenChatFromQuery() {
        if (!waInboxAlive()) {
            return false;
        }
        if (waQueryChatOpened) {
            return !!(currentPhone);
        }
        var hidden = document.getElementById('wa-initial-open-phone');
        var fromInput = hidden && hidden.value ? String(hidden.value).trim() : '';
        var fromUrl = new URLSearchParams(window.location.search).get('phone');
        var raw = (fromInput || fromUrl || '').trim();
        if (!raw) {
            return;
        }
        waQueryChatOpened = true;
        var key = waResolvePhoneToListKey(raw);
        var focusHidden = document.getElementById('wa-initial-focus-message-id');
        var focusRaw = (focusHidden && focusHidden.value ? String(focusHidden.value).trim() : '') || (new URLSearchParams(window.location.search).get('focus_message_id') || '').trim();
        var parsedFocus = focusRaw !== '' ? parseInt(focusRaw, 10) : NaN;
        var focusOpt = !isNaN(parsedFocus) ? { focusMessageId: String(parsedFocus) } : {};
        try {
            openChat(key, focusOpt);
        } catch (e) {
            console.error('waOpenChatFromQuery', e);
        }
        var panel = document.getElementById('whatsapp-chat-panel');
        return !!(panel && !panel.classList.contains('d-none') && currentPhone);
    }

    window.waOpenChatFromSearch = function (phone, messageId) {
        if (typeof window.waHideGlobalSearchDropdown === 'function') {
            window.waHideGlobalSearchDropdown();
        }
        var gInp = document.getElementById('wa-global-search');
        if (gInp) {
            gInp.value = '';
        }
        var mid = messageId != null && String(messageId).trim() !== '' ? String(messageId).trim() : '';
        openChat(phone, mid ? { focusMessageId: mid } : {});
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            requestAnimationFrame(waOpenChatFromQuery);
        });
    } else {
        requestAnimationFrame(waOpenChatFromQuery);
    }

    var replyFormEl = document.getElementById('whatsapp-reply-form');
    var replyBodyEl = document.getElementById('wa-reply-body');
    var attachmentInputEl = document.getElementById('wa-attachment-input');
    var attachmentNameEl = document.getElementById('wa-attachment-name');
    var attachmentPreviewEl = document.getElementById('wa-attachment-preview');
    var emojiToggleEl = document.getElementById('wa-emoji-toggle');
    var emojiPanelEl = document.getElementById('wa-emoji-panel');
    var sendBtnEl = replyFormEl ? replyFormEl.querySelector('button[type="submit"]') : null;
    var attachmentFiles = []; // keep our own list of files across changes

    var waReplyClearBtn = document.getElementById('wa-reply-quote-clear');
    if (waReplyClearBtn) {
        waReplyClearBtn.addEventListener('click', function () {
            waClearReplyTarget();
        });
    }
    var chatMessagesPanel = document.getElementById('whatsapp-chat-messages');
    if (chatMessagesPanel) {
        chatMessagesPanel.addEventListener('click', function (e) {
            var jumpBtn = e.target.closest ? e.target.closest('.wa-reply-preview-jump') : null;
            if (jumpBtn) {
                e.preventDefault();
                var jw = jumpBtn.getAttribute('data-jump-wa-mid');
                waScrollToMessageByWaId(chatMessagesPanel, jw);
                return;
            }
            var copyBtn = e.target.closest ? e.target.closest('.wa-action-copy') : null;
            if (copyBtn) {
                e.preventDefault();
                var b64c = copyBtn.getAttribute('data-copy-b64') || '';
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
                            var ta = document.createElement('textarea');
                            ta.value = t;
                            ta.style.position = 'fixed';
                            ta.style.left = '-9999px';
                            document.body.appendChild(ta);
                            ta.select();
                            document.execCommand('copy');
                            document.body.removeChild(ta);
                            done();
                        } catch (err2) {}
                    });
                } else {
                    try {
                        var ta2 = document.createElement('textarea');
                        ta2.value = t;
                        ta2.style.position = 'fixed';
                        ta2.style.left = '-9999px';
                        document.body.appendChild(ta2);
                        ta2.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta2);
                        done();
                    } catch (err3) {}
                }
                return;
            }
            var fwdBtn = e.target.closest ? e.target.closest('.wa-action-forward') : null;
            if (fwdBtn) {
                e.preventDefault();
                waForwardPayloadB64 = fwdBtn.getAttribute('data-copy-b64') || '';
                waOpenForwardModal();
                return;
            }
            var replyBtn = e.target.closest ? e.target.closest('.wa-action-reply') : null;
            if (replyBtn) {
                e.preventDefault();
                var wm = replyBtn.getAttribute('data-wa-mid');
                var pv = replyBtn.getAttribute('data-preview') || '';
                waSetReplyTarget(wm, pv);
                return;
            }
            var rxBtn = e.target.closest ? e.target.closest('.wa-send-reaction') : null;
            if (rxBtn) {
                e.preventDefault();
                var wm2 = rxBtn.getAttribute('data-wa-mid');
                var em = rxBtn.getAttribute('data-emoji') || '';
                var tel = document.getElementById('whatsapp-reply-phone');
                var ph = tel ? tel.value : '';
                if (!ph || !wm2) return;
                fetch(reactionUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        phone: ph,
                        target_wa_message_id: wm2,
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
                            waPatchReactionsOnRow(chatMessagesPanel, wm2, res.reactions || {});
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

    function waInterpolateConvTemplateBody(text) {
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
        if (!needle) {
            return [];
        }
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

    function waHideTplSuggest() {
        var el = document.getElementById('wa-tpl-suggest');
        if (el) {
            el.classList.add('d-none');
            el.innerHTML = '';
        }
        waTplSuggestSelected = -1;
        waTplSuggestMatches = [];
    }

    function waCloseTplSuggestPanelOnly() {
        var el = document.getElementById('wa-tpl-suggest');
        if (el) {
            el.classList.add('d-none');
            el.innerHTML = '';
        }
        waTplSuggestSelected = -1;
        waTplSuggestMatches = [];
    }

    function waHighlightTplSuggest(newSel) {
        var box = document.getElementById('wa-tpl-suggest');
        if (!box) {
            return;
        }
        var items = box.querySelectorAll('.wa-tpl-suggest-item');
        waTplSuggestSelected = newSel;
        items.forEach(function (node, i) {
            node.classList.toggle('wa-tpl-suggest-item--active', i === newSel);
        });
    }

    function waApplyTemplateIndex(tplIdx) {
        if (!replyBodyEl || waConvTemplates[tplIdx] == null) {
            return;
        }
        replyBodyEl.value = waInterpolateConvTemplateBody(waConvTemplates[tplIdx].body || '');
        replyBodyEl.dispatchEvent(new Event('input', { bubbles: true }));
        waHideTplSuggest();
        replyBodyEl.focus();
        updateSendDisabled();
        if (replyBodyEl.style) {
            replyBodyEl.style.height = 'auto';
            replyBodyEl.style.height = Math.min(replyBodyEl.scrollHeight, 120) + 'px';
        }
    }

    function waSyncTplSuggestUI() {
        var suggestEl = document.getElementById('wa-tpl-suggest');
        if (!suggestEl || !replyBodyEl) {
            return;
        }
        var needle = String(replyBodyEl.value || '').trim();
        if (needle === '') {
            waHideTplSuggest();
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
            var preview = waInterpolateConvTemplateBody(t.body || '');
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

    function waInitConvTemplatePicker() {
        var wrap = document.getElementById('wa-conv-tpl-wrap');
        var host = document.getElementById('wa-conv-tpl-chips');
        if (!wrap || !host) {
            return;
        }
        host.innerHTML = '';
        waHideTplSuggest();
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
            var prev = waInterpolateConvTemplateBody(t.body || '');
            chip.title = (t.title || '') + (prev ? (' \u2014 ' + prev.slice(0, 100)) : '');
            chip.textContent = t.title || ('#' + t.id);
            chip.setAttribute('data-wa-tpl-index', String(i));
            host.appendChild(chip);
        });
    }

    var waTplSuggestEl = document.getElementById('wa-tpl-suggest');
    if (waTplSuggestEl) {
        waTplSuggestEl.addEventListener('click', function (e) {
            var btn = e.target.closest('.wa-tpl-suggest-item');
            if (!btn || !replyBodyEl) {
                return;
            }
            var idx = parseInt(btn.getAttribute('data-wa-tpl-idx'), 10);
            if (!isNaN(idx)) {
                waApplyTemplateIndex(idx);
            }
        });
    }

    if (replyBodyEl) {
        replyBodyEl.addEventListener('input', function () {
            waSyncTplSuggestUI();
        });
        replyBodyEl.addEventListener('focus', function () {
            waSyncTplSuggestUI();
        });
        replyBodyEl.addEventListener('keydown', function (e) {
            var box = document.getElementById('wa-tpl-suggest');
            if (!box || box.classList.contains('d-none') || waTplSuggestMatches.length === 0) {
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                var n = (waTplSuggestSelected + 1) % waTplSuggestMatches.length;
                waHighlightTplSuggest(n);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                var n2 = (waTplSuggestSelected - 1 + waTplSuggestMatches.length) % waTplSuggestMatches.length;
                waHighlightTplSuggest(n2);
            } else if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                var cur = waTplSuggestMatches[waTplSuggestSelected];
                if (cur != null) {
                    waApplyTemplateIndex(cur);
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                waCloseTplSuggestPanelOnly();
            }
        });
    }

    var waConvTplWrapEl = document.getElementById('wa-conv-tpl-wrap');
    if (waConvTplWrapEl && !waConvTplWrapEl.dataset.waChipDelegateBound) {
        waConvTplWrapEl.dataset.waChipDelegateBound = '1';
        waConvTplWrapEl.addEventListener('click', function (e) {
            var chip = e.target.closest('[data-wa-tpl-index]');
            if (!chip || !replyBodyEl) {
                return;
            }
            var idx = parseInt(chip.getAttribute('data-wa-tpl-index'), 10);
            if (isNaN(idx) || !waConvTemplates[idx]) {
                return;
            }
            waApplyTemplateIndex(idx);
        });
    }

    waInitConvTemplatePicker();

    // Lazy-init simple Bootstrap modal for media (video/audio) preview
    var waVideoModalEl = null;
    var waVideoModalBody = null;
    var waVideoModalInstance = null;

    function ensureVideoModal() {
        if (waVideoModalEl) return;
        waVideoModalEl = document.createElement('div');
        waVideoModalEl.className = 'modal fade';
        waVideoModalEl.id = 'waVideoPreviewModal';
        waVideoModalEl.tabIndex = -1;
        waVideoModalEl.innerHTML =
            '<div class="modal-dialog modal-lg modal-dialog-centered">' +
                '<div class="modal-content bg-dark text-white">' +
                    '<div class="modal-header border-0">' +
                        '<h5 class="modal-title">{{ translate('Media') }}</h5>' +
                        '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>' +
                    '</div>' +
                    '<div class="modal-body d-flex justify-content-center" id="waVideoPreviewBody">' +
                        '<div class="text-center py-4 text-muted">{{ translate('Loading…') }}</div>' +
                    '</div>' +
                '</div>' +
            '</div>';
        document.body.appendChild(waVideoModalEl);
        waVideoModalBody = waVideoModalEl.querySelector('#waVideoPreviewBody');
    }

    function openVideoPreview(url) {
        if (!url) return;
        ensureVideoModal();
        if (!waVideoModalBody) return;
        var safeUrl = url.replace(/"/g, '&quot;');
        waVideoModalBody.innerHTML =
            '<video controls style="max-width:100%; max-height:70vh; border-radius:8px;"><source src="' + safeUrl + '"></video>';
        if (typeof bootstrap !== 'undefined') {
            waVideoModalInstance = waVideoModalInstance || new bootstrap.Modal(waVideoModalEl);
            waVideoModalInstance.show();
        } else {
            window.open(url, '_blank');
        }
    }

    function openAudioPreview(url) {
        if (!url) return;
        ensureVideoModal();
        if (!waVideoModalBody) return;
        var safeUrl = url.replace(/"/g, '&quot;');
        waVideoModalBody.innerHTML =
            '<audio controls style="width:100%;"><source src="' + safeUrl + '"></audio>';
        if (typeof bootstrap !== 'undefined') {
            waVideoModalInstance = waVideoModalInstance || new bootstrap.Modal(waVideoModalEl);
            waVideoModalInstance.show();
        } else {
            window.open(url, '_blank');
        }
    }

    function updateSendDisabled() {
        if (!sendBtnEl) return;
        var hasText = replyBodyEl && replyBodyEl.value.trim().length > 0;
        var hasFiles = attachmentFiles && attachmentFiles.length > 0;
        var winOk = typeof waSessionWindowOpen === 'undefined' || waSessionWindowOpen;
        sendBtnEl.disabled = !winOk || !(hasText || hasFiles);
    }

    if (emojiToggleEl && emojiPanelEl) {
        emojiToggleEl.addEventListener('click', function (e) {
            e.stopPropagation();
            emojiPanelEl.classList.toggle('d-none');
        });
        emojiPanelEl.querySelectorAll('.wa-emoji-btn').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var emoji = this.getAttribute('data-emoji') || '';
                if (!replyBodyEl) return;
                var start = replyBodyEl.selectionStart || replyBodyEl.value.length;
                var end = replyBodyEl.selectionEnd || replyBodyEl.value.length;
                var text = replyBodyEl.value;
                replyBodyEl.value = text.slice(0, start) + emoji + text.slice(end);
                replyBodyEl.focus();
                var pos = start + emoji.length;
                replyBodyEl.setSelectionRange(pos, pos);
                // Make sure send button reacts to emoji-only messages
                updateSendDisabled();
            });
        });
        // Close emoji panel when clicking outside
        document.addEventListener('click', function (e) {
            if (!emojiPanelEl || emojiPanelEl.classList.contains('d-none')) return;
            if (emojiPanelEl.contains(e.target) || (emojiToggleEl && emojiToggleEl.contains(e.target))) return;
            emojiPanelEl.classList.add('d-none');
        });
    }

    if (replyBodyEl) {
        var autoResize = function () {
            replyBodyEl.style.height = 'auto';
            var newHeight = Math.min(replyBodyEl.scrollHeight, 120);
            replyBodyEl.style.height = newHeight + 'px';
            updateSendDisabled();
        };
        replyBodyEl.addEventListener('input', autoResize);
        // Initialize height and button state
        autoResize();
    } else {
        updateSendDisabled();
    }

    function renderAttachmentPreview() {
        if (!attachmentPreviewEl) return;
        attachmentPreviewEl.innerHTML = '';
        if (!attachmentFiles || !attachmentFiles.length) {
            attachmentPreviewEl.classList.add('d-none');
            return;
        }
        attachmentPreviewEl.classList.remove('d-none');

        // Show total count badge
        var countBadge = document.createElement('div');
        countBadge.className = 'w-100 mb-1 d-flex justify-content-end';
        countBadge.innerHTML = '<span class="badge bg-secondary">' + attachmentFiles.length + ' file' + (attachmentFiles.length > 1 ? 's' : '') + '</span>';
        attachmentPreviewEl.appendChild(countBadge);

        attachmentFiles.forEach(function (entry, index) {
            var file = entry.file;
            var item = document.createElement('div');
            item.className = 'position-relative me-2 mb-1 d-inline-block';
            var isImage = file.type && file.type.indexOf('image/') === 0;
            var isPdf = file.name && (file.name.toLowerCase().endsWith('.pdf') || (file.type && file.type === 'application/pdf'));
            if (isImage) {
                var img = document.createElement('img');
                img.className = 'img-thumbnail';
                img.style.maxHeight = '80px';
                img.style.maxWidth = '120px';
                img.style.objectFit = 'contain';
                img.src = URL.createObjectURL(file);
                item.appendChild(img);
            } else if (isPdf) {
                var docWrap = document.createElement('div');
                docWrap.className = 'border rounded px-2 py-2 bg-light d-flex align-items-center gap-2';
                docWrap.style.minWidth = '140px';
                var docIcon = document.createElement('span');
                docIcon.className = 'text-danger';
                docIcon.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" fill="currentColor" viewBox="0 0 16 16"><path d="M14 14V4.5L9.5 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2zM9.5 3A1.5 1.5 0 0 0 11 4.5h2V14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1h5.5v2z"/></svg>';
                var docName = document.createElement('span');
                docName.className = 'small text-break';
                docName.textContent = file.name;
                docWrap.appendChild(docIcon);
                docWrap.appendChild(docName);
                item.appendChild(docWrap);
            } else {
                var span = document.createElement('span');
                span.className = 'badge bg-secondary';
                span.textContent = file.name;
                item.appendChild(span);
            }
            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn btn-sm btn-danger position-absolute top-0 end-0 translate-middle p-0 d-flex align-items-center justify-content-center';
            removeBtn.style.width = '18px';
            removeBtn.style.height = '18px';
            removeBtn.innerHTML = '&times;';
            removeBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                e.preventDefault();
                attachmentFiles.splice(index, 1);
                if (attachmentInputEl && window.DataTransfer) {
                    var dt = new DataTransfer();
                    attachmentFiles.forEach(function (entry2) { dt.items.add(entry2.file); });
                    attachmentInputEl.files = dt.files;
                }
                renderAttachmentPreview();
                updateSendDisabled();
            });
            item.appendChild(removeBtn);
            attachmentPreviewEl.appendChild(item);
        });
    }

    if (attachmentInputEl && (attachmentNameEl || attachmentPreviewEl)) {
        attachmentInputEl.addEventListener('change', function () {
            var files = this.files ? Array.from(this.files) : [];

            // If nothing selected, clear everything
            if (!files.length) {
                attachmentFiles = [];
            } else {
                // Add newly selected files on top of existing ones (support multiple OS picks)
                files.forEach(function (f) {
                    var exists = attachmentFiles.some(function (entry) {
                        var ef = entry.file;
                        return ef &&
                            ef.name === f.name &&
                            ef.size === f.size &&
                            ef.lastModified === f.lastModified;
                    });
                    if (!exists) {
                        attachmentFiles.push({ file: f });
                    }
                });
            }

            if (attachmentNameEl) {
                if (attachmentFiles.length === 1) {
                    attachmentNameEl.textContent = attachmentFiles[0].file.name;
                } else if (attachmentFiles.length > 1) {
                    attachmentNameEl.textContent = attachmentFiles.length + ' files selected';
                } else {
                    attachmentNameEl.textContent = '';
                }
            }

            // Sync native input FileList from attachmentFiles, so backend gets all
            if (attachmentInputEl && window.DataTransfer) {
                var dt = new DataTransfer();
                attachmentFiles.forEach(function (entry) { dt.items.add(entry.file); });
                attachmentInputEl.files = dt.files;
            }

            renderAttachmentPreview();
            updateSendDisabled();
        });
    }

    if (replyFormEl) {
    replyFormEl.addEventListener('submit', function(e) {
        e.preventDefault();
        if (typeof waSessionWindowOpen !== 'undefined' && !waSessionWindowOpen) {
            if (typeof toastr !== 'undefined') {
                toastr.warning({!! json_encode(translate('whatsapp_session_window_closed_server')) !!});
            }
            return;
        }
        var phone = document.getElementById('whatsapp-reply-phone').value;
        var body = replyBodyEl.value;
        var hasFilesSubmit = attachmentFiles && attachmentFiles.length > 0;
        if (!phone || (!body && !hasFilesSubmit)) return;

        var replyToEl = document.getElementById('wa-reply-to-wa-id');
        var replyToWaVal = replyToEl && replyToEl.value ? replyToEl.value.trim() : '';
        var replyQuoteBarText = document.getElementById('wa-reply-quote-text');
        var replyQuoteText = replyQuoteBarText ? replyQuoteBarText.textContent : '';
        var safeReplyQuote = String(replyQuoteText || '')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
        var optReplyBlock = (replyToWaVal && safeReplyQuote)
            ? ('<div class="fz-11 mb-1 px-2 py-1 rounded-1 border-start border-3 border-light" style="background:rgba(255,255,255,0.15)">' + safeReplyQuote + '</div>')
            : '';

        // Capture files for request and optimistic UI, then clear preview immediately
        var filesToSend = (attachmentFiles && attachmentFiles.length) ? attachmentFiles.slice() : [];
        attachmentFiles = [];
        if (attachmentInputEl) attachmentInputEl.value = '';
        if (attachmentNameEl) attachmentNameEl.textContent = '';
        if (attachmentPreviewEl) {
            attachmentPreviewEl.innerHTML = '';
            attachmentPreviewEl.classList.add('d-none');
        }
        replyBodyEl.value = '';
        if (replyBodyEl.style) replyBodyEl.style.height = '40px';
        updateSendDisabled();

        // Optimistic UI: show message immediately with \"Sending…\" status.
        var panel = document.getElementById('whatsapp-chat-messages');
        var innerPanel = waChatMessagesInner(panel);
        var time = waFormatChatMessageDateTimeNow();
        var safeBody = body.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>');
        var tempId = 'wa-temp-' + Date.now();
        var statusSpan = null;
        // Optimistic block(s) for attachments + text
        if (filesToSend.length) {
            filesToSend.forEach(function (entry, index) {
                var file = entry.file;
                var wrap = document.createElement('div');
                wrap.className = 'mb-3 d-flex justify-content-end';
                var inner = '<div class=\"rounded px-3 py-2 bg-primary text-white\" style=\"max-width:94%\">' +
                    '<div class=\"fz-12 opacity-75\">OUT · ' + time + ' · <span data-temp-status=\"' + tempId + '\">Sending…</span></div>' +
                    optReplyBlock;
                if (file.type && file.type.indexOf('image/') === 0) {
                    var imgUrl = URL.createObjectURL(file);
                    inner += '<div class=\"mt-1\"><img src=\"' + imgUrl + '\" style=\"max-width:200px; max-height:160px; object-fit:contain;\" /></div>';
                    if (index === 0 && safeBody) {
                        inner += '<div class=\"mt-1\">' + safeBody + '</div>';
                    }
                } else {
                    var isPdfOpt = file.name && (file.name.toLowerCase().endsWith('.pdf') || (file.type && file.type === 'application/pdf'));
                    if (isPdfOpt) {
                        inner += '<div class=\"mt-1 d-flex align-items-center gap-2\"><span class=\"text-danger\"><svg xmlns=\"http://www.w3.org/2000/svg\" width=\"24\" height=\"24\" fill=\"currentColor\" viewBox=\"0 0 16 16\"><path d=\"M14 14V4.5L9.5 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2zM9.5 3A1.5 1.5 0 0 0 11 4.5h2V14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1h5.5v2z\"/></svg></span><span class=\"opacity-90\">' + (file.name || 'Document').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</span></div>';
                    } else {
                        inner += '<div class=\"mt-1 opacity-90\">' + (file.name || 'File').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
                    }
                    if (index === 0 && safeBody) {
                        inner += '<div class=\"mt-1\">' + safeBody + '</div>';
                    }
                }
                inner += '</div>';
                wrap.innerHTML = inner;
                if (innerPanel) {
                    innerPanel.appendChild(wrap);
                }
                if (!statusSpan) {
                    statusSpan = wrap.querySelector('[data-temp-status=\"' + tempId + '\"]');
                }
            });
        } else {
            var wrapper = document.createElement('div');
            wrapper.className = 'mb-3 d-flex justify-content-end';
            wrapper.innerHTML =
                '<div class=\"rounded px-3 py-2 bg-primary text-white\" style=\"max-width:94%\">' +
                    '<div class=\"fz-12 opacity-75\">OUT · ' + time + ' · <span data-temp-status=\"' + tempId + '\">Sending…</span></div>' +
                    optReplyBlock +
                    '<div class=\"mt-1\">' + safeBody + '</div>' +
                '</div>';
            if (innerPanel) {
                innerPanel.appendChild(wrapper);
            }
            statusSpan = wrapper.querySelector('[data-temp-status=\"' + tempId + '\"]');
        }
        if (panel) {
            panel.scrollTop = panel.scrollHeight;
        }

        var btn = this.querySelector('button[type=\"submit\"]');
        btn.disabled = true;
        var formData = new FormData();
        formData.append('phone', phone);
        formData.append('body', body);
        formData.append('_token', csrf);
        if (replyToWaVal) {
            formData.append('reply_to_wa_message_id', replyToWaVal);
        }
        if (filesToSend.length) {
            filesToSend.forEach(function (entry, idx) {
                formData.append('attachments[' + idx + ']', entry.file);
            });
        }
        fetch(replyUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(function(r) { return r.json().catch(function() { return {}; }); })
        .then(function(res) {
            replyBodyEl.value = '';
            if (replyBodyEl) {
                replyBodyEl.style.height = '40px';
            }
            if (attachmentInputEl) {
                attachmentInputEl.value = '';
            }
            if (attachmentNameEl) {
                attachmentNameEl.textContent = '';
            }
            attachmentFiles = [];
            if (attachmentPreviewEl) {
                attachmentPreviewEl.innerHTML = '';
                attachmentPreviewEl.classList.add('d-none');
            }
            var sent = !!(res && res.whatsapp_sent);
            var errCode = res && res.whatsapp_error ? String(res.whatsapp_error) : '';
            if (res && res.whatsapp_graph && typeof console !== 'undefined' && console.info) {
                console.info('WhatsApp Graph API response:', res.whatsapp_graph);
            }
            if (statusSpan) {
                statusSpan.textContent = sent ? 'Sent' : 'Failed';
            }
            if (typeof toastr !== 'undefined') {
                if (sent) {
                    toastr.success('Sent');
                    waClearReplyTarget();
                } else if (errCode === 'invalid_phone') {
                    toastr.error({!! json_encode(translate('Invalid_whatsapp_phone')) !!});
                } else if (errCode === 'whatsapp_session_window_closed' && res.messaging_window) {
                    waApplyMessagingWindow({ messaging_window: res.messaging_window, handler: currentHandler });
                    toastr.warning({!! json_encode(translate('whatsapp_session_window_closed_server')) !!});
                } else {
                    toastr.warning('Saved, but WhatsApp API failed');
                }
            }
            if (sent && currentPhone) {
                loadMessages(currentPhone, false);
            }
            updateSendDisabled();
        }.bind(this))
        .catch(function() {
            if (statusSpan) {
                statusSpan.textContent = 'Failed';
            }
            if (typeof toastr !== 'undefined') toastr.error('Failed to send');
            updateSendDisabled();
        });
    });
    }

    (function waBindWabaTemplateComposer() {
        var waTplSel = document.getElementById('wa-waba-template-select');
        var waTplSend = document.getElementById('wa-waba-template-send-btn');
        var waOpenTplBtn = document.getElementById('wa-open-template-picker-btn');
        if (waOpenTplBtn) {
            if (waOpenTplBtn._waOpenTplHandler) {
                waOpenTplBtn.removeEventListener('click', waOpenTplBtn._waOpenTplHandler);
            }
            waOpenTplBtn._waOpenTplHandler = function () {
                var panel = document.getElementById('wa-waba-template-panel');
                var openBlock = document.getElementById('wa-reply-session-open-block');
                var convWrap = document.getElementById('wa-conv-tpl-wrap');
                if (window.WaInboxTemplatePicker) {
                    window.WaInboxTemplatePicker.setManualOpen(true);
                    window.WaInboxTemplatePicker.setContext({
                        sessionOpen: waSessionWindowOpen,
                        phone: String(currentPhone || '').trim(),
                        contactName: String(waCustomerName || '').trim()
                    });
                }
                if (panel) panel.classList.remove('d-none');
                if (openBlock) openBlock.classList.add('d-none');
                if (convWrap) convWrap.classList.add('d-none');
                waLoadWabaTemplatesIfNeeded();
            };
            waOpenTplBtn.addEventListener('click', waOpenTplBtn._waOpenTplHandler);
        }
        /* The inbox script runs twice on one page. Rebind so Send uses the run that loaded the templates. */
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
                var phoneEl = document.getElementById('whatsapp-reply-phone');
                var phone = (phoneEl && String(phoneEl.value || '').trim()) || String(currentPhone || '').trim();
                if (phoneEl && phone) {
                    phoneEl.value = phone;
                }
                var tpl = waResolveWabaTemplateForSend(sel);
                if (!tpl) {
                    if (typeof toastr !== 'undefined') {
                        toastr.warning({!! json_encode(translate('whatsapp_session_window_select_template')) !!});
                    }
                    return;
                }
                if (!phone) {
                    if (typeof toastr !== 'undefined') {
                        toastr.warning({!! json_encode(translate('Invalid_whatsapp_phone')) !!});
                    }
                    return;
                }
                var tname = tpl.name || '';
                var tlang = tpl.language || 'en';
                var htc = tpl ? (parseInt(tpl.header_text_placeholder_count, 10) || 0) : 0;
                var bpc = tpl ? (parseInt(tpl.body_placeholder_count, 10) || 0) : 0;
                if (htc === 0 && tpl && tpl.header_named_param_names && tpl.header_named_param_names.length) {
                    htc = tpl.header_named_param_names.length;
                }
                if (bpc === 0 && tpl && tpl.body_named_param_names && tpl.body_named_param_names.length) {
                    bpc = tpl.body_named_param_names.length;
                }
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
                        phone: phone,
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
                            if (typeof toastr !== 'undefined') {
                                toastr.success(strTplSentOk);
                            }
                            if (window.WaInboxTemplatePicker) {
                                window.WaInboxTemplatePicker.setManualOpen(false);
                            }
                            waClearWabaTemplateComposer();
                            if (pack.body.messaging_window) {
                                waApplyMessagingWindow({
                                    messaging_window: pack.body.messaging_window,
                                    handler: currentHandler,
                                });
                            }
                            if (currentPhone) {
                                loadMessages(currentPhone, false);
                            }
                        } else {
                            var errMsg = (pack.body && pack.body.user_message) ? String(pack.body.user_message) : strTplSentFail;
                            if (typeof toastr !== 'undefined') {
                                toastr.error(errMsg);
                            }
                        }
                    })
                    .catch(function () {
                        waTplSend.disabled = false;
                        if (typeof toastr !== 'undefined') {
                            toastr.error(strTplSentFail);
                        }
                    });
            };
            waTplSend.addEventListener('click', waTplSend._waTplSendHandler);
        }
    })();
})();
                </script>
                @endpush
            <?php endif; ?>

            {{-- Tab: Provider Leads --}}
            <?php if (($tab ?? '') === 'leads'): ?>
                @php
                    $waProviderCanAddLead = auth()->user()->can('lead_add');
                    $waProviderCanViewLead = auth()->user()->can('lead_view');
                    $waProviderShowLead = $waProviderCanViewLead || $waProviderCanAddLead;
                    $waProviderChannel = request()->route('channel') ?? 'whatsapp';
                @endphp
                <div class="card">
                    <?php if (!empty($leadsError ?? null)) { ?>
                        <div class="alert alert-warning m-3 mb-0">{{ translate('Could not load provider leads') }}: {{ $leadsError }}</div>
                    <?php } ?>
                    @include('whatsappmodule::admin.conversations.partials._request-table-styles')
                    <div class="table-responsive overflow-auto">
                        <table class="table table-sm align-middle table-borderless text-nowrap wa-bookings-table">
                            <thead class="border-bottom">
                            <tr>
                                <th>{{ translate('Date') }}</th>
                                <th>{{ translate('Lead ID') }}</th>
                                <th>{{ translate('Phone') }}</th>
                                <th>{{ translate('Name') }}</th>
                                <th>{{ translate('Service') }}</th>
                                <th>{{ translate('Status') }}</th>
                                @if($waProviderShowLead)
                                    <th>{{ translate('Lead') }}</th>
                                @endif
                                <th class="text-end">{{ translate('Action') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if (($leads ?? collect())->isNotEmpty()) { ?>
                                @foreach($leads as $lead)
                                @php
                                    $waLeadRowId = 'wa-s-l-' . md5((string) ($lead->lead_id ?? $lead->id ?? ''));
                                    $waProviderPhone = $displayPhone($lead->phone ?? null);
                                    $waProviderStatus = \Modules\WhatsAppModule\Entities\ProviderLead::staffStatusMeta($lead->status ?? null);
                                    $waProviderIsOpen = !empty($lead->lead_id) && $lead->isAwaitingStaff();
                                    $waProviderOpenLeadId = ($openProviderLeadIds ?? [])[(string) $lead->lead_id] ?? null;
                                @endphp
                                <tr id="{{ $waLeadRowId }}">
                                    <td>{{ $lead->created_at ? strtoupper($lead->created_at->format('d M Y')).' '.$lead->created_at->format('h:i a') : '—' }}</td>
                                    <td>{{ $lead->lead_id ?? $lead->id ?? '—' }}</td>
                                    <td>
                                        <span class="wa-request-phone">
                                            @include('whatsappmodule::admin.conversations.partials._phone-display', ['phone' => $lead->phone ?? null, 'text' => $waProviderPhone])
                                            @if($waProviderPhone !== '—')
                                                @include('adminmodule::partials._copy-phone-btn', ['phone' => $lead->phone ?? $waProviderPhone])
                                            @endif
                                        </span>
                                    </td>
                                    <td class="wa-bookings-truncate" title="{{ $lead->name ?? '' }}">{{ $lead->name ?? '—' }}</td>
                                    <td class="wa-bookings-truncate" title="{{ $lead->service ?? '' }}">{{ $lead->service ?? '—' }}</td>
                                    <td class="text-wrap" style="max-width: 14rem;">
                                        <span class="wa-booking-status wa-booking-status--{{ $waProviderStatus['tone'] }}">{{ $waProviderStatus['label'] }}</span>
                                        @if(($lead->status ?? '') === \Modules\WhatsAppModule\Entities\ProviderLead::STATUS_CANCELLED && !empty($lead->cancellation_reason))
                                            <div class="small text-muted">{{ \Illuminate\Support\Str::limit((string) $lead->cancellation_reason, 200) }}</div>
                                        @endif
                                    </td>
                                    @if($waProviderShowLead)
                                        <td>
                                            @if($waProviderIsOpen && $waProviderOpenLeadId)
                                                @if($waProviderCanViewLead && $waProviderCanAddLead)
                                                    <form method="post" class="d-inline-flex m-0"
                                                          action="{{ route('admin.whatsapp.conversations.provider-leads.link-lead', ['channel' => $waProviderChannel]) }}"
                                                          data-turbo="false">
                                                        @csrf
                                                        <input type="hidden" name="lead_id" value="{{ $lead->lead_id }}">
                                                        <button type="submit" class="btn btn-sm btn--secondary">{{ translate('Open_lead') }} #{{ $waProviderOpenLeadId }}</button>
                                                    </form>
                                                @elseif($waProviderCanViewLead)
                                                    <a href="{{ route('admin.lead.show', $waProviderOpenLeadId) }}"
                                                       class="btn btn-sm btn--secondary">{{ translate('Open_lead') }} #{{ $waProviderOpenLeadId }}</a>
                                                @else
                                                    <span class="text-muted">#{{ $waProviderOpenLeadId }}</span>
                                                @endif
                                            @elseif($waProviderIsOpen && $waProviderCanAddLead)
                                                <a href="{{ route('admin.lead.create-from-whatsapp-provider', ['lead_id' => $lead->lead_id, 'channel' => $waProviderChannel]) }}" data-wa-create-lead data-turbo="false"
                                                   class="btn btn-sm btn-outline-primary">{{ translate('Create_Lead') }}</a>
                                            @elseif(!$waProviderIsOpen && $waProviderCanViewLead && !empty($lead->crm_lead_id))
                                                <a href="{{ route('admin.lead.show', $lead->crm_lead_id) }}"
                                                   class="btn btn-sm btn--secondary">{{ translate('Open_lead') }} #{{ $lead->crm_lead_id }}</a>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="text-end text-wrap">
                                        <div class="d-inline-flex flex-nowrap align-items-center gap-1 justify-content-end text-nowrap">
                                            @if($waProviderIsOpen && $waProviderCanAddLead)
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-danger wa-open-cancel-wa-booking"
                                                        data-lead-id="{{ $lead->lead_id }}"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#waCancelWhatsappProviderLeadModal">
                                                    {{ translate('WhatsApp_cancel_whatsapp_booking') }}
                                                </button>
                                            @endif
                                            @if(!empty($lead->phone))
                                                <a href="{{ route('admin.whatsapp.conversations.index', ['channel' => $waProviderChannel, 'tab' => 'chats', 'phone' => $lead->phone]) }}"
                                                   class="btn btn-sm btn-outline-secondary wa-booking-view-chat">{{ translate('View chat') }}</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            <?php } else { ?>
                                <tr>
                                    <td colspan="{{ 7 + (int) $waProviderShowLead }}" class="text-center py-5 text-muted">{{ translate('No provider leads') }}</td>
                                </tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (isset($leads) && $leads->hasPages()) { ?>
                        <div class="card-footer border-0">{{ $leads->links() }}</div>
                    <?php } ?>
                </div>

                @can('lead_add')
                    @include('whatsappmodule::admin.conversations.partials._create-lead-modal')
                    <div class="modal fade" id="waCancelWhatsappProviderLeadModal" tabindex="-1" aria-labelledby="waCancelWhatsappProviderLeadModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form method="post" action="{{ route('admin.whatsapp.conversations.provider-leads.cancel', ['channel' => $waProviderChannel]) }}" id="waCancelWhatsappProviderLeadForm">
                                    @csrf
                                    <input type="hidden" name="lead_id" id="waCancelWhatsappProviderLeadId" value="">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="waCancelWhatsappProviderLeadModalLabel">{{ translate('WhatsApp_cancel_provider_lead_modal_title') }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="text-muted small mb-3">{{ translate('WhatsApp_cancel_provider_lead_modal_body') }}</p>
                                        <label class="form-label" for="waCancelWhatsappProviderLeadReason">{{ translate('WhatsApp_cancellation_reason') }}</label>
                                        <textarea class="form-control"
                                                  id="waCancelWhatsappProviderLeadReason"
                                                  name="cancellation_reason"
                                                  rows="4"
                                                  required
                                                  minlength="3"
                                                  maxlength="2000"
                                                  placeholder="{{ translate('WhatsApp_cancellation_reason_placeholder') }}"></textarea>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                        <button type="submit" class="btn btn-danger">{{ translate('WhatsApp_confirm_cancel_booking') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    @push('script')
                    <script>
                    (function () {
                        var modalEl = document.getElementById('waCancelWhatsappProviderLeadModal');
                        if (!modalEl) return;
                        var form = document.getElementById('waCancelWhatsappProviderLeadForm');
                        var idInput = document.getElementById('waCancelWhatsappProviderLeadId');
                        modalEl.addEventListener('show.bs.modal', function (ev) {
                            var btn = ev.relatedTarget;
                            if (btn && btn.getAttribute('data-lead-id') && idInput) {
                                idInput.value = btn.getAttribute('data-lead-id');
                            }
                        });
                        modalEl.addEventListener('hidden.bs.modal', function () {
                            if (form) form.reset();
                            if (idInput) idInput.value = '';
                        });
                    })();
                    </script>
                    @endpush
                @endcan
            <?php endif; ?>

            {{-- Tab: Bookings --}}
            <?php if (($tab ?? '') === 'bookings'): ?>
                @can('lead_add')
                    @include('whatsappmodule::admin.conversations.partials._create-lead-modal')
                @endcan
                @php
                    $waBookingCanView = auth()->user()->can('booking_view');
                    $waBookingCanAddLead = auth()->user()->can('lead_add');
                    $waBookingCanViewLead = auth()->user()->can('lead_view');
                    $waBookingChannel = request()->route('channel') ?? 'whatsapp';
                    $waBookingShowLead = $waBookingCanViewLead || $waBookingCanAddLead;
                    $waBookingCanCancel = $waBookingCanView && auth()->user()->can('booking_add');
                @endphp
                <div class="card">
                    <?php if (!empty($bookingsError ?? null)) { ?>
                        <div class="alert alert-warning m-3 mb-0">{{ translate('Could not load bookings') }}: {{ $bookingsError }}</div>
                    <?php } ?>
                    @include('whatsappmodule::admin.conversations.partials._request-table-styles')
                    <div class="table-responsive overflow-auto">
                        <table class="table table-sm align-middle table-borderless text-nowrap wa-bookings-table">
                            <thead class="border-bottom">
                            <tr>
                                <th>{{ translate('Date') }}</th>
                                <th>{{ translate('Booking ID') }}</th>
                                <th>{{ translate('Phone') }}</th>
                                <th>{{ translate('Name') }}</th>
                                <th>{{ translate('Service') }}</th>
                                <th>{{ translate('Status') }}</th>
                                @if($waBookingShowLead)
                                    <th>{{ translate('Lead') }}</th>
                                @endif
                                @if($waBookingCanView)
                                    <th>{{ translate('Booking') }}</th>
                                @endif
                                <th class="text-end">{{ translate('Action') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if (($bookings ?? collect())->isNotEmpty()) { ?>
                                @foreach($bookings as $booking)
                                <tr id="wa-s-b-{{ (int) ($booking->id ?? 0) }}">
                                    <td>{{ $booking->created_at ? strtoupper($booking->created_at->format('d M Y')).' '.$booking->created_at->format('h:i a') : '—' }}</td>
                                    <td>{{ $booking->booking_id ?? $booking->id ?? '—' }}</td>
                                    <td>
                                        @php
                                            $waBookingPhone = $displayPhone($booking->phone ?? null);
                                        @endphp
                                        <span class="wa-request-phone">
                                            @include('whatsappmodule::admin.conversations.partials._phone-display', ['phone' => $booking->phone ?? null, 'text' => $waBookingPhone])
                                            @if($waBookingPhone !== '—')
                                                @include('adminmodule::partials._copy-phone-btn', ['phone' => $booking->phone ?? $waBookingPhone])
                                            @endif
                                        </span>
                                    </td>
                                    <td class="wa-bookings-truncate" title="{{ $booking->name ?? '' }}">{{ $booking->name ?? '—' }}</td>
                                    <td class="wa-bookings-truncate" title="{{ $booking->service ?? '' }}">{{ $booking->service ?? '—' }}</td>
                                    <td class="text-wrap" style="max-width: 14rem;">
                                        @php
                                            $waBookingStatus = \Modules\WhatsAppModule\Entities\WhatsAppBooking::staffStatusMeta($booking->status ?? null);
                                        @endphp
                                        <span class="wa-booking-status wa-booking-status--{{ $waBookingStatus['tone'] }}">{{ $waBookingStatus['label'] }}</span>
                                        @if(($booking->status ?? '') === \Modules\WhatsAppModule\Entities\WhatsAppBooking::STATUS_CANCELLED && !empty($booking->cancellation_reason))
                                            <div class="small text-muted">{{ \Illuminate\Support\Str::limit((string) $booking->cancellation_reason, 200) }}</div>
                                        @endif
                                    </td>
                                    @php
                                        $waBookingIsOpen = empty($booking->system_booking_id)
                                            && ($booking->status ?? '') !== \Modules\WhatsAppModule\Entities\WhatsAppBooking::STATUS_CANCELLED
                                            && !empty($booking->booking_id);
                                        $waBookingOpenLeadId = ($openBookingLeadIds ?? [])[(int) $booking->id] ?? null;
                                    @endphp
                                    @if($waBookingShowLead)
                                        <td>
                                            @if($waBookingIsOpen && $waBookingOpenLeadId)
                                                @if($waBookingCanViewLead && $waBookingCanAddLead && (int) $booking->lead_id !== (int) $waBookingOpenLeadId)
                                                    <form method="post" class="d-inline-flex m-0"
                                                          action="{{ route('admin.whatsapp.conversations.bookings.create-lead', ['channel' => $waBookingChannel]) }}"
                                                          data-turbo="false">
                                                        @csrf
                                                        <input type="hidden" name="booking_id" value="{{ $booking->booking_id }}">
                                                        <input type="hidden" name="link_only" value="1">
                                                        <button type="submit" class="btn btn-sm btn--secondary">{{ translate('Open_lead') }} #{{ $waBookingOpenLeadId }}</button>
                                                    </form>
                                                @elseif($waBookingCanViewLead)
                                                    <a href="{{ route('admin.lead.show', $waBookingOpenLeadId) }}"
                                                       class="btn btn-sm btn--secondary">{{ translate('Open_lead') }} #{{ $waBookingOpenLeadId }}</a>
                                                @else
                                                    <span class="text-muted">#{{ $waBookingOpenLeadId }}</span>
                                                @endif
                                            @elseif($waBookingIsOpen && $waBookingCanAddLead)
                                                <a href="{{ route('admin.lead.create-from-whatsapp-booking', ['booking_id' => $booking->booking_id, 'channel' => $waBookingChannel]) }}" data-wa-create-lead data-turbo="false"
                                                   class="btn btn-sm btn-outline-primary">{{ translate('Create_Lead') }}</a>
                                            @elseif(!$waBookingIsOpen && $waBookingCanViewLead && !empty($booking->lead_id))
                                                <a href="{{ route('admin.lead.show', $booking->lead_id) }}"
                                                   class="btn btn-sm btn--secondary">{{ translate('Open_lead') }} #{{ $booking->lead_id }}</a>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    @endif
                                    @if($waBookingCanView)
                                        <td>
                                            @if(!empty($booking->system_booking_id))
                                                <a href="{{ route('admin.booking.details', ['id' => $booking->system_booking_id]) }}"
                                                   class="btn btn-sm btn--primary">{{ translate('WhatsApp_open_system_booking') }}</a>
                                            @elseif($waBookingIsOpen)
                                                <a href="{{ route('admin.booking.create-from-whatsapp-booking', ['booking_id' => $booking->booking_id]) }}"
                                                   class="btn btn-sm btn--primary">{{ translate('WhatsApp_create_booking_from_chat') }}</a>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="text-end text-wrap">
                                        <div class="d-inline-flex flex-nowrap align-items-center gap-1 justify-content-end text-nowrap">
                                            @if($waBookingIsOpen && $waBookingCanCancel)
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-danger wa-open-cancel-wa-booking"
                                                        data-booking-id="{{ e($booking->booking_id) }}"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#waCancelWhatsappBookingModal">
                                                    {{ translate('WhatsApp_cancel_whatsapp_booking') }}
                                                </button>
                                            @endif
                                            @if(!empty($booking->phone))
                                                <a href="{{ route('admin.whatsapp.conversations.index', ['channel' => $waBookingChannel, 'tab' => 'chats', 'phone' => $booking->phone]) }}"
                                                   class="btn btn-sm btn-outline-secondary wa-booking-view-chat">{{ translate('View chat') }}</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            <?php } else { ?>
                                <tr>
                                    <td colspan="{{ 7 + (int) $waBookingShowLead + (int) $waBookingCanView }}" class="text-center py-5 text-muted">{{ translate('No bookings') }}</td>
                                </tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (isset($bookings) && $bookings->hasPages()) { ?>
                        <div class="card-footer border-0">{{ $bookings->links() }}</div>
                    <?php } ?>
                </div>

                @can('booking_add')
                    <div class="modal fade" id="waCancelWhatsappBookingModal" tabindex="-1" aria-labelledby="waCancelWhatsappBookingModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form method="post" action="{{ route('admin.whatsapp.conversations.bookings.cancel', ['channel' => request()->route('channel') ?? 'whatsapp']) }}" id="waCancelWhatsappBookingForm">
                                    @csrf
                                    <input type="hidden" name="booking_id" id="waCancelWhatsappBookingId" value="">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="waCancelWhatsappBookingModalLabel">{{ translate('WhatsApp_cancel_whatsapp_booking_modal_title') }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="text-muted small mb-3">{{ translate('WhatsApp_cancel_whatsapp_booking_modal_body') }}</p>
                                        <label class="form-label" for="waCancelWhatsappBookingReason">{{ translate('WhatsApp_cancellation_reason') }}</label>
                                        <textarea class="form-control"
                                                  id="waCancelWhatsappBookingReason"
                                                  name="cancellation_reason"
                                                  rows="4"
                                                  required
                                                  minlength="3"
                                                  maxlength="2000"
                                                  placeholder="{{ translate('WhatsApp_cancellation_reason_placeholder') }}"></textarea>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                        <button type="submit" class="btn btn-danger">{{ translate('WhatsApp_confirm_cancel_booking') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    @push('script')
                    <script>
                    (function () {
                        var modalEl = document.getElementById('waCancelWhatsappBookingModal');
                        if (!modalEl) return;
                        var form = document.getElementById('waCancelWhatsappBookingForm');
                        var idInput = document.getElementById('waCancelWhatsappBookingId');
                        var reasonEl = document.getElementById('waCancelWhatsappBookingReason');
                        modalEl.addEventListener('show.bs.modal', function (ev) {
                            var btn = ev.relatedTarget;
                            if (btn && btn.getAttribute('data-booking-id') && idInput) {
                                idInput.value = btn.getAttribute('data-booking-id');
                            }
                        });
                        modalEl.addEventListener('hidden.bs.modal', function () {
                            if (form) {
                                form.reset();
                            }
                            if (idInput) {
                                idInput.value = '';
                            }
                        });
                    })();
                    </script>
                    @endpush
                @endcan
            <?php endif; ?>

            {{-- Tab: WhatsApp Users (Neon DB only, separate from main app users) --}}
            <?php if (($tab ?? '') === 'users'): ?>
                <div class="card">
                    <?php if (!empty($usersError ?? null)) { ?>
                        <div class="alert alert-warning m-3 mb-0">{{ translate('Could not load WhatsApp users') }}: {{ $usersError }}</div>
                    <?php } ?>
                    <div class="table-responsive overflow-auto">
                        <table class="table align-middle table-borderless text-nowrap" style="min-width: 1200px;">
                            <thead class="border-bottom">
                            <tr>
                                <th>{{ translate('Phone') }}</th>
                                <th>{{ translate('Name') }}</th>
                                <th>{{ translate('Email') }}</th>
                                <th>{{ translate('In system') }}</th>
                                <th>{{ translate('Leads') }}</th>
                                <th>{{ translate('Alternate phone') }}</th>
                                <th>{{ translate('Address') }}</th>
                                <th>{{ translate('Type') }}</th>
                                <th>{{ translate('Created') }}</th>
                                <th class="text-end">{{ translate('Action') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if (($users ?? collect())->isNotEmpty()) { ?>
                                @foreach($users as $waUser)
                                <tr id="wa-s-u-{{ (int) ($waUser->id ?? 0) }}">
                                    <td>@include('whatsappmodule::admin.conversations.partials._phone-display', ['phone' => $waUser->phone ?? null])</td>
                                    <td>{{ $waUser->name ?? '—' }}</td>
                                    <td class="text-break">{{ $waUser->email ?? '—' }}</td>
                                    <td class="align-middle">
                                        @include('whatsappmodule::admin.conversations.partials.system-link-pills', [
                                            'systemLink' => $waUser->system_link ?? [],
                                            'onUnread' => false,
                                            'showNames' => false,
                                        ])
                                    </td>
                                    <td>
                                        <?php $leadCount = (int) ($waUser->lead_count ?? 0); ?>
                                        @if($leadCount > 0)
                                            <span class="badge bg-success">
                                                {{ $leadCount }} {{ $leadCount === 1 ? translate('lead') : translate('leads') }}
                                            </span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $waUser->alternate_phone ?? '—' }}</td>
                                    <td>{{ $waUser->address ?? '—' }}</td>
                                    <td><span class="badge bg-secondary">{{ $waUser->type ?? '—' }}</span></td>
                                    <td>{{ $waUser->created_at?->format('M j, H:i') ?? '—' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('admin.whatsapp.conversations.index', ['channel' => request()->route('channel') ?? 'whatsapp', 'tab' => 'chats', 'phone' => $waUser->phone]) }}" class="btn btn-sm btn--primary">{{ translate('View chat') }}</a>
                                        <button type="button"
                                                class="btn btn-sm btn-success wa-user-leads text-white"
                                                data-phone="{{ e($waUser->phone) }}">
                                            {{ translate('View leads') }}
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn--secondary wa-user-more"
                                                data-phone="{{ e($waUser->phone) }}">
                                            {{ translate('View more') }}
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            <?php } else { ?>
                                <tr>
                                    <td colspan="10" class="text-center py-5 text-muted">{{ translate('No WhatsApp users') }}</td>
                                </tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (isset($users) && $users->hasPages()) { ?>
                        <div class="card-footer border-0">{{ $users->links() }}</div>
                    <?php } ?>
                </div>

                {{-- Modal: View more (full user details + bookings) --}}
                <div class="modal fade" id="waUserDetailsModal" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">{{ translate('User details') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body" id="waUserDetailsBody">
                                <div class="text-center py-4 text-muted">{{ translate('Loading…') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal fade" id="waUserLeadsModal" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">{{ translate('User leads') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body" id="waUserLeadsBody">
                                <div class="text-center py-4 text-muted">{{ translate('Loading…') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
@push('script')
                <script>
(function() {
    var modal = document.getElementById('waUserDetailsModal');
    var body = document.getElementById('waUserDetailsBody');
    var leadsModal = document.getElementById('waUserLeadsModal');
    var leadsBody = document.getElementById('waUserLeadsBody');
    var detailsUrl = '{{ route("admin.whatsapp.users.details", ['channel' => request()->route('channel') ?? 'whatsapp']) }}';
    var strWaCustomerM = {!! json_encode(translate('whatsapp_system_customer')) !!};
    var strWaProviderM = {!! json_encode(translate('whatsapp_system_provider')) !!};
    var strWaNoneM = {!! json_encode(translate('whatsapp_not_in_system')) !!};

    function formatPhoneDisplay(phone) {
        if (window.WaPhoneDisplay && typeof window.WaPhoneDisplay.format === 'function') {
            return window.WaPhoneDisplay.format(phone);
        }
        var digits = String(phone || '').replace(/\D+/g, '');
        if (!digits) return '—';
        return digits;
    }

    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function renderSystemLinkFromApi(link) {
        link = link || {};
        var cust = link.customer;
        var prov = link.provider;
        var parts = [];
        if (cust && cust.url) {
            parts.push('<a href="' + escapeHtml(cust.url) + '" target="_blank" rel="noopener" class="wa-sys-pill wa-sys-pill--customer text-decoration-none">' + escapeHtml(strWaCustomerM) + '</a>');
        }
        if (cust && cust.url && prov && prov.url) {
            parts.push('<span class="wa-sys-pill-sep text-muted px-0">|</span>');
        }
        if (prov && prov.url) {
            parts.push('<a href="' + escapeHtml(prov.url) + '" target="_blank" rel="noopener" class="wa-sys-pill wa-sys-pill--provider text-decoration-none">' + escapeHtml(strWaProviderM) + '</a>');
        }
        if (!parts.length) {
            parts.push('<span class="wa-sys-pill wa-sys-pill--none">' + escapeHtml(strWaNoneM) + '</span>');
        }
        return '<div class="wa-sys-pills d-flex align-items-center gap-1 flex-wrap">' + parts.join('') + '</div>';
    }

    function renderLeadsTable(leads) {
        if (!leads || !leads.length) {
            return '<p class="text-muted mb-0">No leads found</p>';
        }

        function leadTypeMeta(type) {
            var normalized = String(type || '').toLowerCase();
            if (normalized === 'invalid') {
                return { label: 'Invalid', badgeClass: 'bg-danger text-white' };
            }
            if (normalized === 'customer') {
                return { label: 'Customer', badgeClass: 'bg-success text-white' };
            }
            if (normalized === 'provider') {
                return { label: 'Provider', badgeClass: 'bg-primary text-white' };
            }
            if (normalized === 'future_customer') {
                return { label: 'Future Customer', badgeClass: 'bg-info text-dark' };
            }
            if (normalized === 'unknown') {
                return { label: 'Unknown', badgeClass: 'bg-warning text-dark' };
            }
            var fallbackLabel = String(type || '—').replace(/_/g, ' ');
            return { label: fallbackLabel, badgeClass: 'bg-warning text-dark' };
        }

        var html = '<div class="table-responsive"><table class="table table-sm align-middle text-nowrap">';
        html += '<thead><tr><th>ID</th><th>Name</th><th>Phone</th><th>Type</th><th>Status</th><th>Received</th><th class="text-end">Action</th></tr></thead><tbody>';
        leads.forEach(function (lead) {
            var typeMeta = leadTypeMeta(lead.lead_type);
            html += '<tr>';
            html += '<td>#' + escapeHtml(lead.id) + '</td>';
            html += '<td>' + escapeHtml(lead.name || '—') + '</td>';
            html += '<td>' + formatPhoneDisplay(lead.phone_number) + '</td>';
            html += '<td><span class="badge rounded-pill ' + typeMeta.badgeClass + '">' + escapeHtml(typeMeta.label) + '</span></td>';
            var isOpen = !!lead.is_open;
            var statusLabel = isOpen ? 'Open' : 'Closed';
            var statusClass = isOpen ? 'bg-danger' : 'bg-success';
            html += '<td><span class="badge rounded-pill ' + statusClass + '">' + statusLabel + '</span></td>';
            html += '<td>' + escapeHtml(lead.received_at || '—') + '</td>';
            html += '<td class="text-end"><a href="' + escapeHtml(lead.url || '#') + '" target="_blank" class="btn btn-sm btn-outline-success">View lead</a></td>';
            html += '</tr>';
        });
        html += '</tbody></table></div>';
        return html;
    }

    function fetchUserDetails(phone) {
        return fetch(detailsUrl + '?phone=' + encodeURIComponent(phone), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            return r.json().then(function (json) {
                return { ok: r.ok, data: json };
            });
        });
    }

    if (modal && body) {
        document.querySelectorAll('.wa-user-more').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var phone = this.getAttribute('data-phone');
                if (!phone) return;
                body.innerHTML = '<div class="text-center py-4 text-muted">Loading…</div>';
                var bsModal = new bootstrap.Modal(modal);
                bsModal.show();
                fetchUserDetails(phone)
                    .then(function(result) {
                        var data = result.data || {};
                        if (data.error) {
                            body.innerHTML = '<div class="alert alert-danger">' + (data.error || 'Failed to load') + '</div>';
                            return;
                        }
                        var u = data.user || {};
                        var type = (u.type || '').toUpperCase();
                        var html = '<div class="row mb-3">';
                        html += '<div class="col-md-6"><strong>Phone</strong><br>' + (window.WaPhoneDisplay ? window.WaPhoneDisplay.html(u.phone) : formatPhoneDisplay(u.phone)) + '</div>';
                        html += '<div class="col-md-6"><strong>Name</strong><br>' + (u.name || '—') + '</div>';
                        html += '<div class="col-md-6 mt-2"><strong>{{ translate('Email') }}</strong><br>' + (u.email || '—') + '</div>';
                        html += '<div class="col-12 mt-2"><strong>{{ translate('In system') }}</strong><br>' + renderSystemLinkFromApi(data.system_link) + '</div>';
                        html += '<div class="col-md-6 mt-2"><strong>Alternate phone</strong><br>' + (u.alternate_phone || '—') + '</div>';
                        html += '<div class="col-md-6 mt-2"><strong>Type</strong><br><span class="badge bg-secondary">' + (u.type || '—') + '</span></div>';
                        html += '<div class="col-12 mt-2"><strong>Address</strong><br>' + (u.address || '—') + '</div>';
                        html += '<div class="col-md-6 mt-2"><strong>Created</strong><br>' + (u.created_at || '—') + '</div>';
                        html += '<div class="col-md-6 mt-2"><strong>Updated</strong><br>' + (u.updated_at || '—') + '</div>';
                        if (data.leads && data.leads.length > 1) {
                            html += '<div class="col-12 mt-2"><strong>Leads</strong><br><span class="badge bg-warning text-dark">' + data.leads.length + ' linked leads</span></div>';
                        } else if (data.lead && data.lead.id) {
                            html += '<div class="col-md-6 mt-2"><strong>Lead</strong><br><a href="' + data.lead.url + '" target="_blank" class="badge bg-success text-decoration-none">#' + data.lead.id + '</a></div>';
                            html += '<div class="col-md-6 mt-2"><strong>Lead type</strong><br><span class="badge bg-info text-dark">' + (data.lead.lead_type || '—') + '</span></div>';
                        } else {
                            html += '<div class="col-12 mt-2"><strong>Lead</strong><br><span class="text-muted">—</span></div>';
                        }
                        html += '</div>';
                        html += '<hr><h6>' + (type === 'CUSTOMER' ? 'Bookings' : 'Bookings') + '</h6>';
                        if ((data.bookings || []).length === 0) {
                            html += '<p class="text-muted">No bookings</p>';
                        } else {
                            html += '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Booking</th><th>Service</th><th>Status</th><th>Created</th></tr></thead><tbody>';
                            data.bookings.forEach(function(b) {
                                html += '<tr><td>' + (b.booking_id || b.id || '—') + '</td><td>' + (b.service || '—') + '</td><td>' + (b.status || '—') + '</td><td>' + (b.created_at || '—') + '</td></tr>';
                            });
                            html += '</tbody></table></div>';
                        }
                        body.innerHTML = html;
                    })
                    .catch(function() {
                        body.innerHTML = '<div class="alert alert-danger">Failed to load details</div>';
                    });
            });
        });
    }

    if (leadsModal && leadsBody) {
        document.querySelectorAll('.wa-user-leads').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var phone = this.getAttribute('data-phone');
                if (!phone) return;
                leadsBody.innerHTML = '<div class="text-center py-4 text-muted">Loading…</div>';
                var bsLeadsModal = new bootstrap.Modal(leadsModal);
                bsLeadsModal.show();
                fetchUserDetails(phone)
                    .then(function(result) {
                        var data = result.data || {};
                        if (data.error) {
                            leadsBody.innerHTML = '<div class="alert alert-danger">' + (data.error || 'Failed to load') + '</div>';
                            return;
                        }
                        leadsBody.innerHTML = renderLeadsTable(data.leads || []);
                    })
                    .catch(function() {
                        leadsBody.innerHTML = '<div class="alert alert-danger">Failed to load leads</div>';
                    });
            });
        });
    }
})();
                </script>
                @endpush
            <?php endif; ?>

            <?php if (($tab ?? '') === 'quick_replies'): ?>
                @include('whatsappmodule::admin.conversations.partials.quick-replies')
            <?php endif; ?>

            <?php if (($tab ?? '') === 'chat_config'): ?>
                @include('whatsappmodule::admin.conversations.partials.chat-configuration')
            <?php endif; ?>
        </div>
    </div>

    @if(in_array($tab ?? '', $waSearchableTabs ?? [], true))
        @php
            $waNavTabsForSearch = [
                ['key' => 'chats', 'label' => (string) translate('Active Chats'), 'aliases' => ['chat', 'active']],
                ['key' => 'human_support', 'label' => (string) translate('Human support'), 'aliases' => ['human', 'support', 'agent']],
                ['key' => 'leads', 'label' => (string) translate('Provider Leads'), 'aliases' => ['lead', 'provider']],
                ['key' => 'bookings', 'label' => (string) translate('Bookings'), 'aliases' => ['booking', 'order']],
                ['key' => 'users', 'label' => (string) translate('WhatsApp Users'), 'aliases' => ['user', 'whatsapp']],
            ];
            if (auth()->check() && auth()->user()->can('whatsapp_message_template_update')) {
                $waNavTabsForSearch[] = ['key' => 'quick_replies', 'label' => (string) translate('WhatsApp_quick_replies_tab'), 'aliases' => ['quick', 'reply', 'template']];
                $waNavTabsForSearch[] = ['key' => 'chat_config', 'label' => (string) translate('whatsapp_chat_configuration'), 'aliases' => ['config', 'configuration', 'status', 'tag']];
            }
        @endphp
        @push('script')
            <script>
                (function () {
                    var waConvBaseUrl = @json(route('admin.whatsapp.conversations.index', ['channel' => request()->route('channel') ?? 'whatsapp']));
                    var waFullscreenKeep = @json(!empty($fullscreen));
                    var searchUrl = @json(route('admin.whatsapp.conversations.search', ['channel' => request()->route('channel') ?? 'whatsapp']));
                    var waNavTabsForSearch = @json($waNavTabsForSearch);
                    var strPages = {!! json_encode(translate('Pages')) !!};
                    var strOpenTabHint = {!! json_encode(translate('Open')) !!};
                    var strChats = {!! json_encode(translate('Chats')) !!};
                    var strMessages = {!! json_encode(translate('Messages')) !!};
                    var strProviderLeads = {!! json_encode(translate('Provider Leads')) !!};
                    var strBookings = {!! json_encode(translate('Bookings')) !!};
                    var strWaUsers = {!! json_encode(translate('WhatsApp Users')) !!};
                    var strQuickReplies = {!! json_encode(translate('WhatsApp_quick_replies_tab')) !!};
                    var strChatConfig = {!! json_encode(translate('whatsapp_chat_configuration')) !!};
                    var strNoResults = {!! json_encode(translate('No results')) !!};

                    function debounce(fn, ms) {
                        var t;
                        return function () {
                            var a = arguments;
                            var ctx = this;
                            clearTimeout(t);
                            t = setTimeout(function () {
                                fn.apply(ctx, a);
                            }, ms);
                        };
                    }

                    function escapeHtml(value) {
                        return String(value || '')
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#039;');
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

                    function waBuildConvUrl(tab, queryObj) {
                        var u = new URL(waConvBaseUrl, window.location.origin);
                        u.search = '';
                        u.searchParams.set('tab', tab || 'chats');
                        if (waFullscreenKeep) {
                            u.searchParams.set('fullscreen', '1');
                        }
                        queryObj = queryObj || {};
                        Object.keys(queryObj).forEach(function (k) {
                            var v = queryObj[k];
                            if (v != null && String(v).trim() !== '') {
                                u.searchParams.set(k, String(v));
                            }
                        });
                        return u.pathname + u.search;
                    }

                    window.waHideGlobalSearchDropdown = function () {
                        var dd = document.getElementById('wa-global-search-dropdown');
                        if (dd) {
                            dd.style.display = 'none';
                            dd.innerHTML = '';
                        }
                    };

                    function appendSection(html, title, items, renderRow) {
                        if (!items || !items.length) {
                            return html;
                        }
                        html += '<div class="list-group-item text-uppercase fz-11 text-muted border-0 py-1">' + escapeHtml(title) + '</div>';
                        items.forEach(function (item) {
                            html += renderRow(item);
                        });
                        return html;
                    }

                    function waMatchingNavTabs(needle) {
                        needle = String(needle || '').trim().toLowerCase();
                        if (needle.length < 2) {
                            return [];
                        }
                        return waNavTabsForSearch.filter(function (t) {
                            var parts = [t.label, t.key, ((t.aliases || []).join(' '))].join(' ').toLowerCase();
                            return parts.indexOf(needle) !== -1;
                        });
                    }

                    function renderGlobalSearchResults(data, searchQuery) {
                        var dd = document.getElementById('wa-global-search-dropdown');
                        if (!dd) {
                            return;
                        }
                        data = data || {};
                        var tabHits = waMatchingNavTabs(searchQuery);
                        var chats = data.chats || [];
                        var messages = data.messages || [];
                        var leads = data.leads || [];
                        var bookings = data.bookings || [];
                        var users = data.users || [];
                        var quickReplies = data.quick_replies || [];
                        var chatConfig = data.chat_config || [];
                        var total =
                            tabHits.length +
                            chats.length +
                            messages.length +
                            leads.length +
                            bookings.length +
                            users.length +
                            quickReplies.length +
                            chatConfig.length;
                        if (!total) {
                            dd.innerHTML = '<div class="list-group-item text-muted small">' + escapeHtml(strNoResults) + '</div>';
                            dd.style.display = 'block';
                            return;
                        }
                        var html = '';
                        html = appendSection(html, strPages, tabHits, function (t) {
                            var href = waBuildConvUrl(t.key);
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="link" data-href="' +
                                escapeHtml(href) +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                escapeHtml(t.label || t.key) +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                escapeHtml(strOpenTabHint) +
                                '</div></button>'
                            );
                        });
                        html = appendSection(html, strChats, chats, function (c) {
                            var label =
                                c.display_line && String(c.display_line).trim()
                                    ? c.display_line
                                    : (c.name || '').trim()
                                        ? c.name + ' · ' + formatPhoneDisplay(c.phone)
                                        : formatPhoneDisplay(c.phone);
                            var prev = escapeHtml(c.preview || '');
                            var ph = escapeHtml(c.phone || '');
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="chat" data-phone="' +
                                ph +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                (window.WaPhoneDisplay ? window.WaPhoneDisplay.html(c.phone, label) : escapeHtml(label)) +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                prev +
                                '</div></button>'
                            );
                        });
                        html = appendSection(html, strMessages, messages, function (m) {
                            var who =
                                (m.name || '').trim() ? m.name + ' · ' + formatPhoneDisplay(m.phone) : formatPhoneDisplay(m.phone);
                            var snip = escapeHtml(m.snippet || '');
                            var ph = escapeHtml(m.phone || '');
                            var mid = m.id != null && m.id !== '' ? String(m.id) : '';
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="message" data-phone="' +
                                ph +
                                '" data-message-id="' +
                                mid.replace(/"/g, '') +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                escapeHtml(who) +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                snip +
                                '</div></button>'
                            );
                        });
                        html = appendSection(html, strProviderLeads, leads, function (l) {
                            var line =
                                (l.name || '').trim() ? l.name + ' · ' + formatPhoneDisplay(l.phone) : formatPhoneDisplay(l.phone);
                            var href = l.row_anchor ? waBuildConvUrl('leads') + '#' + l.row_anchor : waBuildConvUrl('leads');
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="link" data-href="' +
                                escapeHtml(href) +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                escapeHtml(line) +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                escapeHtml(l.snippet || '') +
                                '</div></button>'
                            );
                        });
                        html = appendSection(html, strBookings, bookings, function (b) {
                            var line =
                                'Booking ' +
                                (b.booking_id || b.id || '') +
                                ' · ' +
                                ((b.name || '').trim() ? b.name : formatPhoneDisplay(b.phone));
                            var href = b.row_anchor ? waBuildConvUrl('bookings') + '#' + b.row_anchor : waBuildConvUrl('bookings');
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="link" data-href="' +
                                escapeHtml(href) +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                escapeHtml(line) +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                escapeHtml(b.snippet || '') +
                                '</div></button>'
                            );
                        });
                        html = appendSection(html, strWaUsers, users, function (u) {
                            var line = (u.name || '').trim() ? u.name + ' · ' + formatPhoneDisplay(u.phone) : formatPhoneDisplay(u.phone);
                            var href = u.row_anchor ? waBuildConvUrl('users') + '#' + u.row_anchor : waBuildConvUrl('users');
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="link" data-href="' +
                                escapeHtml(href) +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                escapeHtml(line) +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                escapeHtml(u.snippet || '') +
                                '</div></button>'
                            );
                        });
                        html = appendSection(html, strQuickReplies, quickReplies, function (t) {
                            var href = t.row_anchor ? waBuildConvUrl('quick_replies') + '#' + t.row_anchor : waBuildConvUrl('quick_replies');
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="link" data-href="' +
                                escapeHtml(href) +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                escapeHtml(t.title || '') +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                escapeHtml(t.snippet || '') +
                                '</div></button>'
                            );
                        });
                        html = appendSection(html, strChatConfig, chatConfig, function (c) {
                            var href = c.row_anchor ? waBuildConvUrl('chat_config') + '#' + c.row_anchor : waBuildConvUrl('chat_config');
                            var sub = c.detail || '';
                            return (
                                '<button type="button" class="list-group-item list-group-item-action text-start wa-global-hit py-2" data-hit-kind="link" data-href="' +
                                escapeHtml(href) +
                                '">' +
                                '<div class="fw-medium text-truncate">' +
                                escapeHtml(c.name || '') +
                                '</div>' +
                                '<div class="small text-muted text-truncate">' +
                                escapeHtml(sub) +
                                '</div></button>'
                            );
                        });
                        dd.innerHTML = html;
                        dd.style.display = 'block';
                        dd.querySelectorAll('.wa-global-hit').forEach(function (btn) {
                            btn.addEventListener('click', function () {
                                var kind = this.getAttribute('data-hit-kind');
                                var ph = this.getAttribute('data-phone');
                                var mid = this.getAttribute('data-message-id');
                                var href = this.getAttribute('data-href');
                                window.waHideGlobalSearchDropdown();
                                var gInp = document.getElementById('wa-global-search');
                                if (gInp) {
                                    gInp.value = '';
                                }
                                if (kind === 'chat' || kind === 'message') {
                                    if (typeof window.waOpenChatFromSearch === 'function') {
                                        window.waOpenChatFromSearch(ph, mid || '');
                                    } else {
                                        var q = { phone: ph };
                                        if (mid) {
                                            q.focus_message_id = mid;
                                        }
                                        window.location.href = waBuildConvUrl('chats', q);
                                    }
                                    return;
                                }
                                if (href) {
                                    window.location.href = href;
                                }
                            });
                        });
                    }

                    var debouncedGlobalSearch = debounce(function () {
                        var inp = document.getElementById('wa-global-search');
                        if (!inp) {
                            return;
                        }
                        var q = inp.value.trim();
                        if (q.length < 2) {
                            window.waHideGlobalSearchDropdown();
                            return;
                        }
                        if (waMatchingNavTabs(q).length) {
                            renderGlobalSearchResults(
                                {
                                    chats: [],
                                    messages: [],
                                    leads: [],
                                    bookings: [],
                                    users: [],
                                    quick_replies: [],
                                    chat_config: [],
                                },
                                q
                            );
                        }
                        fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        })
                            .then(function (r) {
                                return r.json();
                            })
                            .then(function (data) {
                                renderGlobalSearchResults(data, q);
                            })
                            .catch(function () {
                                try {
                                    renderGlobalSearchResults(
                                        {
                                            chats: [],
                                            messages: [],
                                            leads: [],
                                            bookings: [],
                                            users: [],
                                            quick_replies: [],
                                            chat_config: [],
                                        },
                                        q
                                    );
                                } catch (err) {
                                    window.waHideGlobalSearchDropdown();
                                }
                            });
                    }, 350);

                    document.addEventListener('input', function (e) {
                        if (e.target && e.target.id === 'wa-global-search') {
                            debouncedGlobalSearch();
                        }
                    });
                    document.addEventListener('click', function (e) {
                        if (e.target.closest('#wa-global-search') || e.target.closest('#wa-global-search-dropdown')) {
                            return;
                        }
                        window.waHideGlobalSearchDropdown();
                    });

                    function waScrollHashTarget() {
                        var h = window.location.hash;
                        if (!h || h.length < 2) {
                            return;
                        }
                        var id = decodeURIComponent(h.slice(1));
                        if (!/^[-_a-zA-Z0-9]+$/.test(id)) {
                            return;
                        }
                        var el = document.getElementById(id);
                        if (el) {
                            el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                            el.classList.add('table-warning');
                            setTimeout(function () {
                                el.classList.remove('table-warning');
                            }, 2000);
                        }
                    }

                    if (document.readyState === 'loading') {
                        document.addEventListener('DOMContentLoaded', function () {
                            requestAnimationFrame(waScrollHashTarget);
                        });
                    } else {
                        requestAnimationFrame(waScrollHashTarget);
                    }
                })();
            </script>
        @endpush
    @endif
@endsection
