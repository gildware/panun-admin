@once
@push('css_or_js')
<style>
    .lead-create-compact {
        --lcc-h: 34px;
        --lcc-gap: 10px;
    }

    .lead-create-compact .lcc-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: var(--lcc-gap) 12px;
        margin: 0;
    }
    .lead-create-compact .lcc-grid > *,
    .lead-create-compact .lcc-grid > .col-lg-6 > * {
        min-width: 0;
        width: auto;
        padding: 0;
        margin: 0;
    }
    .lead-create-compact .lcc-grid > .col-lg-6 {
        display: contents;
    }
    .lead-create-compact .lcc-grid > .col-12,
    .lead-create-compact .lcc-full {
        grid-column: 1 / -1;
    }
    .lead-create-compact .lcc-grid > .col-12:not(:has(> :not(.d-none))) {
        display: none;
    }
    .lead-create-compact .lcc-grid > .lcc-stack {
        display: contents;
    }
    .lead-create-compact .lcc-stack > *,
    .lead-create-compact .lcc-reasons > :last-child {
        grid-column: 1 / -1;
        min-width: 0;
    }

    .lead-create-compact .mb-30 {
        margin-block-end: 0;
    }
    .lead-create-compact .form-label {
        display: block;
        margin-bottom: 3px;
        font-size: 12px;
        font-weight: 500;
        line-height: 1.3;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .lead-create-compact input.form-control,
    .lead-create-compact select.form-control:not(.select2-hidden-accessible),
    .lead-create-compact select.form-select:not(.select2-hidden-accessible) {
        height: var(--lcc-h);
        min-height: var(--lcc-h);
        padding-block: 4px;
        padding-inline-start: 10px;
        font-size: 13px;
        line-height: 1.3;
    }
    .lead-create-compact input.form-control {
        padding-inline-end: 10px;
    }
    .lead-create-compact input[type="file"].form-control {
        height: auto;
        min-height: var(--lcc-h);
        padding-block: 5px;
        font-size: 12px;
    }
    .lead-create-compact select.form-select:not(.select2-hidden-accessible) {
        padding-inline-end: 28px;
        background-position: right 8px center;
    }
    .lead-create-compact textarea.form-control {
        min-height: 64px;
        padding: 6px 10px;
        font-size: 13px;
        line-height: 1.4;
    }
    .lead-create-compact .ai-improvise-field:not(.ai-improvise-field--inline) > textarea:not(.staff-chat-compose-backing) {
        min-height: 70px !important;
        padding-bottom: 28px !important;
    }
    .lead-create-compact .ai-improvise-control--inside {
        inset-inline-end: 14px;
        bottom: 5px;
    }
    .lead-create-compact .ai-improvise-control--inside .ai-improvise-btn,
    .lead-create-compact .ai-improvise-control--inside .ai-improvise-undo-btn {
        padding: 1px 7px;
        font-size: 11px;
    }
    .lead-create-compact .ai-improvise-btn__icon {
        font-size: 13px;
    }

    .lead-create-compact .select2-container--default .select2-selection--single {
        height: var(--lcc-h);
        min-block-size: var(--lcc-h);
    }
    .lead-create-compact .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: calc(var(--lcc-h) - 2px);
        padding-inline: 10px 28px;
        font-size: 13px;
    }
    .lead-create-compact .select2-container--default .select2-selection--single .select2-selection__rendered img {
        width: 18px !important;
        height: 18px !important;
    }
    .lead-create-compact .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: calc(var(--lcc-h) - 2px);
        width: 26px;
    }
    .lead-create-compact .select2-container--default .select2-selection--single .select2-selection__clear {
        position: absolute;
        inset-inline-end: 24px;
        top: 0;
        height: calc(var(--lcc-h) - 2px);
        margin: 0;
        padding: 0 2px;
        line-height: calc(var(--lcc-h) - 2px);
    }
    .lead-create-compact .select2-container--default .select2-selection--single.select2-selection--clearable .select2-selection__rendered {
        padding-inline-end: 42px;
    }
    .lead-create-compact .select2-container--default .select2-selection--multiple {
        min-block-size: var(--lcc-h) !important;
        padding: 0 6px 3px;
        border-radius: var(--bs-border-radius, 6px);
        font-size: 13px;
    }
    .lead-create-compact .select2-container--default .select2-selection--multiple .select2-selection__choice {
        margin-top: 4px !important;
        padding: 2px 8px 2px 20px;
        font-size: 12px;
    }
    .lead-create-compact .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        font-size: 15px;
        top: 0;
    }
    .lead-create-compact .select2-container .select2-search--inline .select2-search__field {
        margin-top: 6px !important;
        margin-left: 4px !important;
        font-size: 13px;
        font-family: inherit;
    }

    .lead-create-compact .text-muted.small,
    .lead-create-compact .text-danger.small {
        font-size: 11px;
        line-height: 1.3;
        margin-top: 2px !important;
    }

    .lead-create-compact .lcc-reasons {
        display: contents;
    }
    .lead-create-compact .lcc-reasons > * {
        min-width: 0;
    }

    .lead-create-compact fieldset {
        min-width: 0;
        padding-top: 10px !important;
    }
    .lead-create-compact fieldset > h5 {
        margin-bottom: 8px !important;
        font-size: 13px;
        font-weight: 600;
    }
    .lead-create-compact fieldset > .row {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: var(--lcc-gap) 12px;
        margin: 0;
    }
    .lead-create-compact fieldset > .row > * {
        min-width: 0;
        width: auto;
        padding: 0;
        margin: 0;
    }
    .lead-create-compact fieldset > .row > .col-12 {
        grid-column: 1 / -1;
    }
    @media (min-width: 721px) {
        .lead-create-compact .lcc-grid:has(> .col-12 > #lead-create-customer-details:not(.d-none)) {
            grid-template-columns: repeat(6, minmax(0, 1fr));
        }
        .lead-create-compact .lcc-grid:has(> .col-12 > #lead-create-customer-details:not(.d-none)) > :not(.col-12),
        .lead-create-compact .lcc-grid:has(> .col-12 > #lead-create-customer-details:not(.d-none)) .lcc-reasons > :not(:last-child) {
            grid-column: span 2;
        }
        .lead-create-compact .lcc-grid:has(> .col-12 > #lead-create-customer-details:not(.d-none)) > .col-12:has(> #lead-create-customer-details),
        .lead-create-compact #lead-create-customer-details,
        .lead-create-compact #lead-create-customer-details > .row {
            display: contents;
        }
        .lead-create-compact #lead-create-customer-details > p {
            grid-column: 1 / -1;
            margin: 0;
        }
        .lead-create-compact #lead-create-customer-details > h5 {
            grid-column: 1 / -1;
            margin: 2px 0 0 !important;
            padding-top: 10px;
            border-top: 1px solid var(--border-color, #e7ecf4);
        }
        .lead-create-compact #lead-create-customer-details > .row > * {
            grid-column: span 2;
        }
        .lead-create-compact #lead-create-customer-details > .row > :nth-child(7),
        .lead-create-compact #lead-create-customer-details > .row > :nth-child(8) {
            grid-column: span 3;
        }
        .lead-create-compact #lead-create-customer-details > .row > .col-12,
        .lead-create-compact .lcc-grid:has(> .col-12 > #lead-create-customer-details:not(.d-none)) #lead-create-general-remarks-wrap,
        .lead-create-compact .lcc-grid:has(> .col-12 > #lead-create-customer-details:not(.d-none)) #lead-modal-create-general-remarks-wrap {
            grid-column: span 3;
        }
        .lead-create-compact #lead-create-customer-details textarea,
        .lead-create-compact .lcc-grid:has(> .col-12 > #lead-create-customer-details:not(.d-none)) #lead-create-remarks {
            min-height: 84px !important;
        }
        .lead-create-compact #lead-create-provider-details > .row {
            grid-template-columns: repeat(6, minmax(0, 1fr));
        }
        .lead-create-compact #lead-create-provider-details > .row > * {
            grid-column: span 2;
        }
        .lead-create-compact #lead-create-provider-details > .row > :nth-child(4),
        .lead-create-compact #lead-create-provider-details > .row > :nth-child(5) {
            grid-column: span 3;
        }
    }

    .lead-create-compact [data-lead-open-duplicates-alert] .alert {
        padding: 8px 10px;
        font-size: 12px;
    }
    .lead-create-compact [data-lead-open-duplicates-alert] .alert p {
        margin-bottom: 4px !important;
    }
    .lead-create-compact [data-lead-open-duplicates-alert] .alert li {
        margin-bottom: 2px !important;
    }

    .lead-create-compact .lcc-actions {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        margin-top: 2px;
    }
    .lead-create-compact .lcc-actions .btn {
        padding: 6px 16px;
        font-size: 13px;
        line-height: 1.4;
    }

    .lead-create-page .page-title-wrap {
        margin-bottom: 8px;
    }
    .lead-create-page .page-title {
        font-size: 18px;
        line-height: 1.3;
    }
    .lead-create-page .card-body {
        padding: 14px 16px 16px;
    }
    .lead-create-compact .lcc-proof-row {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 8px;
    }
    @media (max-width: 720px) {
        .lead-create-compact .lcc-proof-row {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 480px) {
        .lead-create-compact .lcc-proof-row {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .lead-create-modal .modal-dialog {
        max-width: 860px;
    }
    .lead-create-modal .modal-header {
        padding: 10px 16px;
    }
    .lead-create-modal .modal-title {
        font-size: 15px;
        font-weight: 600;
    }
    .lead-create-modal .modal-header .btn-close {
        box-sizing: border-box;
        width: 26px;
        height: 26px;
        min-width: 26px;
        padding: 0;
        margin: 0;
        margin-inline-start: auto;
        background-size: 10px;
    }
    .lead-create-modal .modal-body {
        padding: 12px 16px 14px;
    }

    @media (max-width: 720px) {
        .lead-create-compact .lcc-grid,
        .lead-create-compact fieldset > .row {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 480px) {
        .lead-create-compact .lcc-grid,
        .lead-create-compact fieldset > .row {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
@endpush
@endonce
