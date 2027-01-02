@extends('adminmodule::layouts.new-master')

@section('title', translate('Calls'))

@push('css_or_js')
    <style>
        /* Align Calls page outer edges with top sub-navigation chrome */
        @media (min-width: 480px) {
            .calls-index-container {
                padding-inline: 0 !important;
            }
        }
        .calls-filter-bar { display: flex; align-items: flex-end; flex-wrap: wrap; gap: 0.5rem 0.4rem; width: 100%; margin-bottom: 0; }
        .calls-filter-field { display: flex; flex-direction: column; gap: 0.15rem; flex: 1 1 100px; min-width: 96px; }
        .calls-filter-field--search { flex: 1.5 1 155px; min-width: 145px; }
        .calls-filter-field--range { flex: 1.7 1 244px; min-width: 240px; max-width: 340px; }
        .calls-filter-field--direction { flex: 0 0 auto; min-width: 84px; }
        .calls-filter-field label { margin: 0; font-size: 0.68rem; font-weight: 600; line-height: 1.1; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .calls-filter-bar .form-control,
        .calls-filter-bar .form-select { height: 34px; width: 100%; min-width: 0; padding: 0.2rem 0.45rem; font-size: 0.78rem; }
        .calls-date-range { display: flex; align-items: center; gap: 0.25rem; min-width: 0; }
        .calls-date-range .form-control { flex: 1 1 116px; min-width: 112px; }
        .calls-date-range__sep { flex: 0 0 auto; color: #6b7280; font-size: 0.75rem; line-height: 1; }
        .calls-filter-bar .btn { flex: 0 0 auto; height: 34px; padding: 0 0.7rem; font-size: 0.78rem; white-space: nowrap; }
        .calls-sort-btn { width: 34px; padding: 0; display: inline-flex; align-items: center; justify-content: center; }
        .calls-sort-btn .material-icons { font-size: 18px; line-height: 1; }
        .calls-sort-btn.is-active { border-color: #111827; color: #111827; }
        .calls-sort .dropdown-item { font-size: 0.8rem; }
        .calls-sort .dropdown-item.active { font-weight: 700; background: #f3f5f8; color: #111827; }
        .calls-filter-card .card-body { padding: 0.65rem 0.75rem; }
        .calls-list-card .card-body { padding: 0; }
        .calls-list-card { overflow: hidden; }
        .calls-list-scroll { max-height: calc(100dvh - 16.5rem); overflow-x: auto; overflow-y: auto; -webkit-overflow-scrolling: touch; }
        .calls-list-table thead th { position: sticky; top: 0; z-index: 2; background: #fff; box-shadow: inset 0 -1px 0 #e5e7eb; }
        .calls-list-table { width: 100%; max-width: none; table-layout: fixed; font-size: 0.75rem; border-collapse: separate; border-spacing: 0; --bs-table-striped-bg: #f3f5f8; --bs-table-hover-bg: #e7eef6; }
        .calls-list-table td.calls-mobile-break,
        .calls-list-table td.calls-card-line,
        .calls-card-only { display: none; }
        .calls-select-cell { width: 36px; text-align: center; overflow: visible !important; text-overflow: clip !important; }
        .calls-select-cell .form-check-input { margin: 0; cursor: pointer; }
        .calls-bulk-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.55rem 0.85rem;
            border-bottom: 1px solid #e5e7eb;
            background: #f8fafc;
        }
        .calls-bulk-bar[hidden] { display: none !important; }
        .calls-bulk-bar__meta { font-size: 0.8125rem; font-weight: 600; color: #111827; }
        .calls-bulk-bar__actions { display: inline-flex; align-items: center; gap: 0.4rem; }
        .calls-list-table.table > :not(caption) > * > * {
            height: auto;
            padding: 0.45rem 0.65rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
        }
        .calls-list-table.table > thead > tr > th {
            height: 40px;
            padding: 0.45rem 0.85rem 0.45rem 0.65rem;
        }
        .calls-list-table.table > thead > tr > th.calls-select-cell,
        .calls-list-table.table > tbody > tr > td.calls-select-cell {
            padding-inline: 0.35rem;
        }
        .calls-list-table.table > tbody > tr > td {
            height: 46px;
        }
        .calls-list-table td[data-col="time"],
        .calls-list-table td[data-col="phone"],
        .calls-list-table td[data-col="duration"] {
            font-variant-numeric: tabular-nums;
        }
        .calls-employee-cell {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 0.2rem;
            max-width: 100%;
            line-height: 1.2;
        }
        .calls-employee-cell__name {
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .calls-audit-pill {
            display: inline-flex;
            align-items: center;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: 0.66rem;
            font-weight: 700;
            line-height: 1.15;
            padding: 0.12rem 0.45rem;
            border-radius: 999px;
            white-space: nowrap;
        }
        .calls-audit-pill--ok { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        .calls-audit-pill--bad { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .calls-audit-pill--info { background: #f0f9ff; color: #0284c7; border: 1px solid #bae6fd; }
        .calls-audit-pill--warn { background: #fffbeb; color: #d97706; border: 1px solid #fde68a; }
        .calls-list-table.table > :not(caption) > * > *.calls-actions-cell {
            height: auto;
            min-height: 46px;
            overflow: visible;
            text-overflow: clip;
            padding: 0.4rem 0.65rem;
            text-align: left;
            vertical-align: middle;
            white-space: nowrap;
        }
        @media (min-width: 768px) {
            .calls-list-table thead th[data-col="select"],
            .calls-list-table tbody td[data-col="select"],
            .calls-list-table thead th[data-col="time"],
            .calls-list-table tbody td[data-col="time"],
            .calls-list-table thead th[data-col="phone"],
            .calls-list-table tbody td[data-col="phone"] {
                position: sticky;
                background-clip: padding-box;
            }
            .calls-list-table thead th[data-col="select"],
            .calls-list-table tbody td[data-col="select"] {
                inset-inline-start: 0;
            }
            .calls-list-table thead th[data-col="time"],
            .calls-list-table tbody td[data-col="time"] {
                inset-inline-start: var(--calls-sticky-time-left, 0px);
            }
            .calls-list-table thead th[data-col="phone"],
            .calls-list-table tbody td[data-col="phone"] {
                inset-inline-start: var(--calls-sticky-phone-left, 148px);
            }
            .calls-list-table thead th[data-col="select"],
            .calls-list-table thead th[data-col="time"],
            .calls-list-table thead th[data-col="phone"] {
                z-index: 4;
                background-color: #fff;
                box-shadow: inset 0 -1px 0 #e5e7eb;
            }
            .calls-list-table thead th[data-col="phone"] {
                box-shadow: inset -1px 0 0 #e5e7eb, inset 0 -1px 0 #e5e7eb;
            }
            .calls-list-table tbody td[data-col="select"],
            .calls-list-table tbody td[data-col="time"],
            .calls-list-table tbody td[data-col="phone"] {
                z-index: 2;
                background-color: #fff;
            }
            .calls-list-table tbody td[data-col="phone"] {
                box-shadow: inset -1px 0 0 #e5e7eb;
            }
            .calls-list-scroll.is-scrollable-x:not(.is-scrolled-start) .calls-list-table thead th[data-col="phone"] {
                box-shadow: inset -1px 0 0 #e5e7eb, inset 0 -1px 0 #e5e7eb, 8px 0 12px -8px rgba(15, 23, 42, 0.22);
            }
            .calls-list-scroll.is-scrollable-x:not(.is-scrolled-start) .calls-list-table tbody td[data-col="phone"] {
                box-shadow: inset -1px 0 0 #e5e7eb, 8px 0 12px -8px rgba(15, 23, 42, 0.18);
            }
            .calls-list-table.table-striped > tbody > tr:nth-of-type(odd) > td[data-col="select"],
            .calls-list-table.table-striped > tbody > tr:nth-of-type(odd) > td[data-col="time"],
            .calls-list-table.table-striped > tbody > tr:nth-of-type(odd) > td[data-col="phone"] {
                background-color: #f3f5f8;
            }
            .calls-list-table.table-hover > tbody > tr:hover > td[data-col="select"],
            .calls-list-table.table-hover > tbody > tr:hover > td[data-col="time"],
            .calls-list-table.table-hover > tbody > tr:hover > td[data-col="phone"] {
                background-color: #e7eef6;
            }
            .calls-list-table.table > tbody > tr.calls-row--needs-callback > td[data-col="select"],
            .calls-list-table.table > tbody > tr.calls-row--needs-callback > td[data-col="time"],
            .calls-list-table.table > tbody > tr.calls-row--needs-callback > td[data-col="phone"] {
                background-color: #fdecea;
            }
            .calls-list-table.table > tbody > tr.calls-row--contacted > td[data-col="select"],
            .calls-list-table.table > tbody > tr.calls-row--contacted > td[data-col="time"],
            .calls-list-table.table > tbody > tr.calls-row--contacted > td[data-col="phone"] {
                background-color: #e7f6ee;
            }
            .calls-list-table.table > tbody > tr.calls-row--not-picked > td[data-col="select"],
            .calls-list-table.table > tbody > tr.calls-row--not-picked > td[data-col="time"],
            .calls-list-table.table > tbody > tr.calls-row--not-picked > td[data-col="phone"] {
                background-color: #fff4e5;
            }
            .calls-list-table.table-hover > tbody > tr.calls-row--needs-callback:hover > td[data-col="select"],
            .calls-list-table.table-hover > tbody > tr.calls-row--needs-callback:hover > td[data-col="time"],
            .calls-list-table.table-hover > tbody > tr.calls-row--needs-callback:hover > td[data-col="phone"] {
                background-color: #f8d7d4;
            }
            .calls-list-table thead th.calls-actions-cell,
            .calls-list-table tbody td.calls-actions-cell {
                position: sticky;
                inset-inline-end: 0;
                background-clip: padding-box;
            }
            .calls-list-table thead th.calls-actions-cell {
                z-index: 4;
                background-color: #fff;
                box-shadow: inset 1px 0 0 #e5e7eb, inset 0 -1px 0 #e5e7eb;
            }
            .calls-list-table tbody td.calls-actions-cell {
                z-index: 2;
                background-color: #fff;
                box-shadow: inset 1px 0 0 #e5e7eb;
            }
            .calls-list-scroll.is-scrollable-x:not(.is-scrolled-end) .calls-list-table thead th.calls-actions-cell {
                box-shadow: inset 1px 0 0 #e5e7eb, inset 0 -1px 0 #e5e7eb, -8px 0 12px -8px rgba(15, 23, 42, 0.22);
            }
            .calls-list-scroll.is-scrollable-x:not(.is-scrolled-end) .calls-list-table tbody td.calls-actions-cell {
                box-shadow: inset 1px 0 0 #e5e7eb, -8px 0 12px -8px rgba(15, 23, 42, 0.18);
            }
            .calls-list-table.table-striped > tbody > tr:nth-of-type(odd) > td.calls-actions-cell {
                background-color: #f3f5f8;
            }
            .calls-list-table.table-hover > tbody > tr:hover > td.calls-actions-cell {
                background-color: #e7eef6;
            }
            .calls-list-table.table > tbody > tr.calls-row--needs-callback > td.calls-actions-cell {
                background-color: #fdecea;
            }
            .calls-list-table.table > tbody > tr.calls-row--contacted > td.calls-actions-cell {
                background-color: #e7f6ee;
            }
            .calls-list-table.table > tbody > tr.calls-row--not-picked > td.calls-actions-cell {
                background-color: #fff4e5;
            }
            .calls-list-table.table-hover > tbody > tr.calls-row--needs-callback:hover > td.calls-actions-cell {
                background-color: #f8d7d4;
            }
        }
        .calls-actions-stack {
            display: flex;
            flex-direction: row;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.35rem;
            width: 100%;
            min-width: max-content;
            max-width: none;
        }
        .calls-actions-primary {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 0.2rem;
            width: max-content;
            max-width: none;
        }
        .calls-actions-primary:empty { display: none; }
        .calls-actions-primary-row {
            display: inline-flex;
            flex-direction: row;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: flex-start;
            gap: 0.25rem;
            width: max-content;
            max-width: none;
        }
        .calls-actions-primary-row:empty { display: none; }
        .calls-actions-icons {
            display: inline-flex;
            flex-direction: row;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: flex-end;
            gap: 0.25rem;
            margin-inline-start: auto;
            width: max-content;
            max-width: none;
        }
        .calls-actions-stack > *,
        .calls-actions-primary > *,
        .calls-actions-primary-row > *,
        .calls-actions-icons > * { flex: 0 0 auto; }
        .calls-actions-stack > form,
        .calls-actions-primary > form,
        .calls-actions-primary-row > form { display: inline-flex; margin: 0; flex: 0 0 auto; }
        .calls-list-table .calls-link-lead-btn,
        .calls-list-table .calls-unmatch-btn,
        .calls-list-table .calls-new-lead-btn,
        .calls-list-table .calls-edit-wrapup-btn,
        .calls-list-table .calls-revert-wrapup-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: auto;
            min-width: 0;
            min-height: 26px;
            padding: 0.15rem 0.4rem;
            font-size: 0.68rem;
            font-weight: 600;
            line-height: 1.15;
            border-radius: 6px;
            white-space: nowrap;
            box-sizing: border-box;
        }
        .calls-list-table .calls-contact-btn,
        .calls-list-table .calls-view-btn,
        .calls-list-table .calls-delete-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            min-width: 26px;
            height: 26px;
            padding: 0;
            border-radius: 6px;
            flex: 0 0 26px;
        }
        .calls-list-table .calls-contact-btn .material-icons,
        .calls-list-table .calls-view-btn .material-icons,
        .calls-list-table .calls-delete-btn .material-icons {
            margin: 0;
        }
        .calls-view-btn { border-color: #cbd5e1; color: #374151; background: #fff; }
        .calls-view-btn:hover,
        .calls-view-btn:focus { border-color: #94a3b8; color: #111827; background: #f1f5f9; }
        .calls-contact-btn .material-icons,
        .calls-view-btn .material-icons { font-size: 16px; line-height: 1; }
        .calls-contact-btn { background: #fff; }
        #call-contact-modal .call-contact-channels { display: flex; flex-direction: column; gap: 0.45rem; }
        #call-contact-modal .form-check { margin-bottom: 0; }
        #call-contact-modal .form-check-label { font-weight: 600; }
        .calls-unmatch-btn { background-color: var(--bs-danger); color: #fff; border: 1px solid var(--bs-danger); border-radius: 8px; font-weight: 600; line-height: 1.2; }
        .calls-unmatch-btn:hover,
        .calls-unmatch-btn:focus { background-color: #bb2d3b; color: #fff; border-color: #bb2d3b; }
        .calls-delete-btn .material-icons { font-size: 17px; line-height: 1; }
        .calls-new-lead-btn { border-color: #cbd5e1; color: #111827; background: #fff; }
        .calls-new-lead-btn:hover,
        .calls-new-lead-btn:focus { border-color: #94a3b8; color: #111827; background: #f8fafc; }
        .calls-edit-wrapup-btn { border-color: #bfdbfe; color: #1d4ed8; background: #eff6ff; font-weight: 600; border-radius: 8px; line-height: 1.2; }
        .calls-edit-wrapup-btn:hover,
        .calls-edit-wrapup-btn:focus { border-color: #93c5fd; color: #1e40af; background: #dbeafe; }
        .calls-revert-wrapup-btn { border-color: #fcd34d; color: #92400e; background: #fffbeb; font-weight: 600; border-radius: 8px; line-height: 1.2; }
        .calls-revert-wrapup-btn:hover,
        .calls-revert-wrapup-btn:focus { border-color: #f59e0b; color: #78350f; background: #fef3c7; }
        .calls-list-table td.calls-lead-cell { white-space: nowrap; }
        .calls-lead-line { display: inline-flex; align-items: center; gap: 0.4rem; max-width: 100%; }
        .party-pill { display: inline-flex; align-items: center; max-width: 100%; overflow: hidden; text-overflow: ellipsis; padding: 0.22rem 0.45rem; border-radius: 999px; font-size: 0.72rem; font-weight: 700; line-height: 1.2; white-space: nowrap; }
        .party-pill--provider { background: #e7f0ff; color: #1d4ed8; }
        .party-pill--customer { background: #e7f6ee; color: #0f7a3a; }
        .call-link-who { padding: 0.75rem 0.85rem; border: 1px solid #e5e7eb; border-radius: 10px; background: #f8fafc; }
        .call-link-who__kind { font-size: 0.72rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #6b7280; }
        .call-link-who__name { font-weight: 700; color: #111827; }
        .calls-link-lead-btn { font-weight: 600; border-radius: 8px; line-height: 1.2; }
        .lead-chip { display: inline-flex; align-items: stretch; border-radius: 999px; overflow: hidden; text-decoration: none; border: 1px solid #e5e7eb; background: #fff; line-height: 1; }
        .lead-chip__id { padding: 0.28rem 0.4rem; color: #111827; font-size: 0.72rem; font-weight: 700; }
        .lead-chip__type { padding: 0.28rem 0.45rem; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.01em; }
        .lead-chip--unknown .lead-chip__type { background: #f1f3f5; color: #4b5563; }
        .lead-chip--customer .lead-chip__type { background: #e7f6ee; color: #0f7a3a; }
        .lead-chip--provider .lead-chip__type { background: #e7f0ff; color: #1d4ed8; }
        .lead-chip--invalid .lead-chip__type { background: #fdecea; color: #c62828; }
        .lead-chip--future_customer .lead-chip__type { background: #fff4e5; color: #b45309; }
        .lead-chip--future_provider .lead-chip__type { background: #eef2ff; color: #4338ca; }
        .lead-chip:hover { border-color: #cbd5e1; }
        .booking-chip { display: inline-flex; align-items: stretch; max-width: 100%; min-width: 0; border-radius: 999px; overflow: hidden; text-decoration: none; border: 1px solid #e5e7eb; background: #fff; line-height: 1; }
        .booking-chip__id { min-width: 0; overflow: hidden; text-overflow: ellipsis; padding: 0.28rem 0.4rem; color: #111827; font-size: 0.72rem; font-weight: 700; }
        .booking-chip__status { flex-shrink: 0; padding: 0.28rem 0.45rem; font-size: 0.68rem; font-weight: 700; background: #f1f3f5; color: #4b5563; white-space: nowrap; }
        .booking-chip--pending .booking-chip__status, .booking-chip--accepted .booking-chip__status { background: #fff4e5; color: #b45309; }
        .booking-chip--completed .booking-chip__status, .booking-chip--ongoing .booking-chip__status { background: #e7f6ee; color: #0f7a3a; }
        .booking-chip--canceled .booking-chip__status, .booking-chip--cancelled .booking-chip__status, .booking-chip--refund_request .booking-chip__status { background: #fdecea; color: #c62828; }
        .booking-chip:hover { border-color: #cbd5e1; }
        .calls-list-table thead th { font-size: 0.68rem; font-weight: 600; }
        .calls-list-table .calls-th { min-width: 0; }
        .calls-list-table .calls-th-label { overflow: hidden; text-overflow: ellipsis; }
        .calls-col-resizer {
            position: absolute;
            inset-block: 0;
            inset-inline-end: 0;
            width: 8px;
            cursor: col-resize;
            user-select: none;
            touch-action: none;
            z-index: 3;
        }
        .calls-col-resizer::after {
            content: "";
            position: absolute;
            inset-block: 22%;
            inset-inline-end: 3px;
            width: 2px;
            border-radius: 1px;
            background: rgba(17, 24, 39, 0.16);
        }
        .calls-list-table thead th:hover .calls-col-resizer::after,
        .calls-col-resizer.is-dragging::after {
            background: #2563eb;
        }
        body.calls-col-resizing,
        body.calls-col-resizing * {
            cursor: col-resize !important;
            user-select: none !important;
        }
        .calls-list-table .material-icons { font-size: 14px; line-height: 1; vertical-align: middle; }
        .calls-scroll-sentinel { display: flex; align-items: center; justify-content: center; gap: 0.4rem; min-height: 36px; color: #6b7280; font-size: 0.75rem; }
        .calls-scroll-sentinel[hidden] { display: none; }
        .calls-scroll-sentinel__spin { width: 14px; height: 14px; border: 2px solid #d1d5db; border-top-color: #4b5563; border-radius: 50%; animation: calls-scroll-spin 0.7s linear infinite; }
        @keyframes calls-scroll-spin { to { transform: rotate(360deg); } }
        .call-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.2rem;
            max-width: 100%;
            padding: 0.12rem 0.5rem 0.12rem 0.35rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
        }
        .call-pill .material-icons { font-size: 14px; }
        .call-pill--in { background: #e7f6ee; color: #0f7a3a; }
        .call-pill--out { background: #e7f0ff; color: #1d4ed8; }
        .call-pill--answered { background: #e7f6ee; color: #0f7a3a; }
        .call-pill--missed { background: #fdecea; color: #c62828; }
        .call-pill--needs-callback { background: #c62828; color: #fff; }
        .call-pill--contact-phone { background: #e7f6ee; color: #0f7a3a; }
        .call-pill--contact-chat { background: #e7f0ff; color: #1d4ed8; }
        .call-pill--contact-not_picked { background: #fff4e5; color: #b45309; }
        .call-pill--wrapup-pending { background: #fff4e5; color: #b45309; }
        .call-pill--wrapup-wrapped { background: #e7f6ee; color: #0f7a3a; }
        .call-pill--wrapup-not-relevant { background: #f1f3f5; color: #4b5563; }
        .call-pill--wrapup-status-warn { background: #fff4e5; color: #92400e; }
        .calls-wrapup-pills { display: inline-flex; flex-direction: column; align-items: flex-start; gap: 0.2rem; vertical-align: middle; max-width: 100%; }
        .calls-result-pills { display: inline-flex; flex-direction: column; align-items: flex-start; gap: 0.2rem; vertical-align: middle; max-width: 100%; }
        .calls-list-table.table > tbody > tr.calls-row--needs-callback > * {
            --bs-table-bg: #fff6f6;
            --bs-table-accent-bg: #fdecea;
            --bs-table-bg-type: #fdecea;
            background-color: #fff6f6;
        }
        .calls-list-table.table > tbody > tr.calls-row--needs-callback > td:first-child {
            box-shadow: inset 3px 0 0 #c62828, inset 0 0 0 9999px #fdecea;
        }
        .calls-list-table.table-hover > tbody > tr.calls-row--needs-callback:hover > * {
            --bs-table-accent-bg: #f8d7d4;
            --bs-table-bg-type: #f8d7d4;
            background-color: #f8d7d4;
        }
        .calls-list-table.table-hover > tbody > tr.calls-row--needs-callback:hover > td:first-child {
            box-shadow: inset 3px 0 0 #c62828, inset 0 0 0 9999px #f8d7d4;
        }
        .calls-list-table.table > tbody > tr.calls-row--contacted > * {
            --bs-table-bg: #f3fbf6;
            --bs-table-accent-bg: #e7f6ee;
            --bs-table-bg-type: #e7f6ee;
            background-color: #f3fbf6;
        }
        .calls-list-table.table > tbody > tr.calls-row--contacted > td:first-child {
            box-shadow: inset 3px 0 0 #0f7a3a, inset 0 0 0 9999px #e7f6ee;
        }
        .calls-list-table.table > tbody > tr.calls-row--not-picked > * {
            --bs-table-bg: #fffaf3;
            --bs-table-accent-bg: #fff4e5;
            --bs-table-bg-type: #fff4e5;
            background-color: #fffaf3;
        }
        .calls-list-table.table > tbody > tr.calls-row--not-picked > td:first-child {
            box-shadow: inset 3px 0 0 #b45309, inset 0 0 0 9999px #fff4e5;
        }
        .calls-list-table.table > tbody > tr.calls-row--needs-callback > td,
        .calls-list-table.table > tbody > tr.calls-row--contacted > td,
        .calls-list-table.table > tbody > tr.calls-row--not-picked > td {
            height: auto;
        }
        .call-pill--unanswered { background: #fff4e5; color: #b45309; }
        .call-pill--other { background: #fff4e5; color: #b45309; }
        .call-pill--unknown { background: #f1f3f5; color: #6b7280; }
        .call-pill--type-unknown { background: #f1f3f5; color: #6b7280; }
        .call-pill--type-customer { background: #e7f6ee; color: #0f7a3a; }
        .call-pill--type-provider { background: #e7f0ff; color: #1d4ed8; }
        .call-pill--type-invalid { background: #fdecea; color: #c62828; }
        .call-pill--type-future_customer { background: #fff4e5; color: #b45309; }
        .call-pill--type-future_provider { background: #eef2ff; color: #4338ca; }
        .call-pill--rec { background: #eef2ff; color: #4338ca; padding-left: 0.35rem; padding-right: 0.35rem; }
        button.call-pill--rec { border: 0; cursor: pointer; }
        button.call-pill--rec:hover,
        button.call-pill--rec:focus { background: #e0e7ff; color: #3730a3; }
        .call-pill--note { background: #f3f4f6; color: #4b5563; padding-left: 0.35rem; padding-right: 0.35rem; }
        .calls-direction-btn { height: 34px; display: inline-flex; align-items: center; gap: 0.3rem; padding: 0 0.55rem; font-size: 0.78rem; font-weight: 600; white-space: nowrap; }
        .calls-direction-btn .material-icons { font-size: 16px; line-height: 1; }
        .calls-direction .dropdown-item { display: flex; align-items: center; gap: 0.35rem; font-size: 0.8rem; }
        .calls-direction .dropdown-item .material-icons { font-size: 16px; }
        .calls-direction .dropdown-item.active { font-weight: 700; background: #f3f5f8; color: #111827; }
        .calls-th { display: flex; align-items: center; gap: 0.1rem; }
        .calls-th-label { white-space: nowrap; }
        .calls-th-sort { display: inline-flex; align-items: center; flex: 0 0 auto; gap: 0; }
        .calls-th-sort a { display: inline-flex; color: #c4c9d1; text-decoration: none; line-height: 1; }
        .calls-th-sort a .material-icons { font-size: 13px; }
        .calls-th-sort a:hover { color: #4b5563; }
        .calls-th-sort a.is-active { color: #111827; }
        .calls-filter-actions { display: inline-flex; align-items: center; gap: 0.4rem; flex: 0 0 auto; margin-inline-start: auto; }
        .calls-filter-toggle { display: none; }

        @media (max-width: 767px) {
            .calls-filter-card { margin-bottom: 0.45rem !important; }
            .calls-filter-card .card-body { padding: 0.4rem; }
            .calls-filter-toggle {
                display: inline-flex;
                align-items: center;
                gap: 0.3rem;
                width: 100%;
                height: 34px;
                padding: 0 0.65rem;
                border: 1px solid #e5e7eb;
                border-radius: 0.5rem;
                background: #fff;
                color: #111827;
                font-size: 0.8125rem;
                font-weight: 700;
            }
            .calls-filter-toggle .material-icons { font-size: 18px; color: #4b5563; }
            .calls-filter-toggle__count {
                margin-left: auto;
                min-width: 1.15rem;
                height: 1.15rem;
                padding: 0 0.3rem;
                border-radius: 999px;
                background: #111827;
                color: #fff;
                font-size: 0.68rem;
                line-height: 1.15rem;
                text-align: center;
            }
            .calls-filter-card:not(.is-open) .calls-filter-bar { display: none; }
            .calls-filter-card.is-open .calls-filter-toggle { margin-bottom: 0.45rem; }
            .calls-filter-bar {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                align-items: end;
                gap: 0.4rem;
            }
            .calls-filter-field,
            .calls-filter-field--search,
            .calls-filter-field--range,
            .calls-filter-field--direction {
                flex: none;
                width: auto;
                min-width: 0;
                max-width: none;
            }
            .calls-filter-field--search,
            .calls-filter-field--direction,
            .calls-filter-field--range,
            .calls-filter-actions {
                grid-column: 1 / -1;
            }
            .calls-filter-field label { font-size: 0.68rem; }
            .calls-filter-bar .form-control,
            .calls-filter-bar .form-select,
            .calls-direction-btn,
            .calls-filter-bar .btn {
                height: 34px;
                font-size: 0.78rem;
            }
            .calls-direction,
            .calls-direction-btn { width: 100%; }
            .calls-direction-btn { justify-content: space-between; }
            .calls-date-range { flex-wrap: nowrap; }
            .calls-date-range .form-control { flex: 1 1 0; width: auto; min-width: 0; }
            .calls-filter-actions {
                display: flex;
                align-items: center;
                gap: 0.4rem;
                margin-inline-start: 0;
            }
            .calls-filter-actions > .btn { flex: 1 1 0; }
            .calls-bulk-bar { flex-wrap: wrap; align-items: flex-start; }
            .calls-bulk-bar__actions { flex-wrap: wrap; }
            .calls-list-scroll {
                max-height: none;
                overflow: visible;
            }
            .calls-list-card { overflow: visible; }
            .calls-col-resizer { display: none !important; }
            .calls-list-table {
                display: block;
                width: 100% !important;
                min-width: 0 !important;
                table-layout: auto !important;
            }
            .calls-list-table colgroup,
            .calls-list-table thead { display: none; }
            .calls-list-table tbody { display: flex; flex-direction: column; gap: 0.65rem; padding: 0.5rem; }
            .calls-list-table tbody tr {
                position: relative;
                display: flex;
                flex-wrap: wrap;
                gap: 0.4rem 0.45rem;
                align-items: center;
                margin: 0;
                padding: 0.75rem 0.8rem 0.65rem;
                border: 1px solid #e6e8ee;
                border-radius: 1rem;
                background: #fff;
                box-shadow: inset 4px 0 0 #e5e7eb, 0 1px 2px rgba(16, 24, 40, 0.05);
                overflow: hidden;
            }
            .calls-list-table tbody tr:has(.calls-select-cell) { padding-left: 2.15rem; }
            .calls-list-table.table-striped > tbody > tr > * { --bs-table-bg-type: transparent; background-color: transparent; }
            .calls-list-table.table > tbody > tr > td {
                display: flex;
                align-items: center;
                width: auto !important;
                height: auto !important;
                min-height: 0 !important;
                min-width: 0;
                padding: 0 !important;
                overflow: hidden !important;
                white-space: nowrap !important;
                text-overflow: ellipsis !important;
                text-align: start;
                border: 0 !important;
                background: transparent !important;
                box-shadow: none !important;
                font-size: 0.75rem;
                line-height: 1.3;
                color: #4b5563;
            }
            .calls-list-table.table > tbody > tr > td::before { content: none; }
            .calls-list-table td.calls-mobile-empty,
            .calls-list-table td.calls-mobile-break,
            .calls-list-table td[data-col="duration"],
            .calls-list-table td[data-col="employee"],
            .calls-desktop-only { display: none !important; }
            .calls-card-only { display: inline-flex !important; align-items: center; gap: 0.2rem; }
            .calls-list-table td.calls-select-cell { position: absolute; top: 0.85rem; left: 0.7rem; width: auto !important; overflow: visible !important; }
            .calls-list-table td.calls-select-cell .form-check-input { margin: 0; }
            .calls-list-table.table > tbody > tr > td[data-col="direction"] { order: 1; flex: 0 0 auto; min-width: max-content !important; overflow: visible !important; white-space: nowrap !important; text-overflow: clip !important; }
            .calls-list-table td[data-col="direction"] .call-pill {
                background: transparent !important;
                padding: 0 !important;
                border-radius: 0;
                color: #111827 !important;
                font-size: 0.95rem;
                font-weight: 700;
                gap: 0.3rem;
            }
            .calls-list-table td[data-col="direction"] .call-pill--in .material-icons { color: #ef4444; font-size: 18px; }
            .calls-list-table td[data-col="direction"] .call-pill--out .material-icons { color: #16a34a; font-size: 18px; }
            .calls-list-table.table > tbody > tr > td[data-col="result"] {
                order: 2;
                flex: 1 1 auto;
                justify-content: flex-end;
                align-self: center;
                flex-wrap: wrap;
                margin-left: auto;
                gap: 0.3rem;
                overflow: visible !important;
                white-space: normal !important;
                text-overflow: clip !important;
            }
            .calls-list-table.table > tbody > tr > td[data-col="time"] {
                order: 3;
                flex: 1 0 100%;
                gap: 0.3rem;
                min-width: 0;
                overflow: visible !important;
                white-space: nowrap !important;
                text-overflow: clip !important;
                color: #6b7280;
                font-size: 0.75rem;
                font-weight: 500;
            }
            .calls-list-table td[data-col="time"] a { color: inherit; text-decoration: none; }
            .calls-card-meta-icon { font-size: 14px; color: #9ca3af; }
            .calls-list-table td[data-col="phone"] {
                order: 4;
                flex: 1 0 100%;
                gap: 0.45rem;
                min-width: 0;
                margin-top: 0.15rem;
                color: #111827;
                font-size: 0.95rem;
                font-weight: 700;
            }
            .calls-card-avatar { width: 1.7rem; height: 1.7rem; border-radius: 999px; background: #f3f4f6; color: #6b7280; justify-content: center; }
            .calls-card-avatar .material-icons { font-size: 16px; }
            .calls-copy-phone { display: inline-flex; padding: 0; border: 0; background: transparent; color: #9ca3af; }
            .calls-copy-phone .material-icons { font-size: 15px; }
            .calls-list-table.table > tbody > tr > td[data-col="recording"] { order: 5; flex: 1 0 100%; overflow: visible !important; white-space: normal !important; text-overflow: clip !important; color: #9ca3af; }
            .calls-card-notes { gap: 0.35rem; font-size: 0.8rem; font-weight: 500; }
            .calls-card-notes .material-icons { font-size: 16px; }
            .calls-list-table td[data-col="recording"] .calls-play-recording,
            .calls-list-table td[data-col="recording"] .call-pill--note {
                display: inline-flex;
                align-items: center;
                gap: 0.35rem;
                max-width: 100%;
                padding: 0.28rem 0.7rem;
                border: 0;
                border-radius: 999px;
                background: #eff6ff !important;
                color: #2563eb !important;
                font-size: 0.75rem;
                font-weight: 600;
            }
            .calls-list-table td[data-col="recording"] .material-icons { font-size: 16px; }
            .calls-list-table td.calls-card-line {
                display: flex !important;
                order: 6;
                flex: 1 0 100%;
                gap: 0.85rem;
                color: #6b7280;
                font-size: 0.75rem;
            }
            .calls-list-table td.calls-card-line .material-icons { font-size: 14px; color: #9ca3af; margin-right: 0.2rem; }
            .calls-card-more { width: 1.6rem; height: 1.6rem; border-radius: 999px; color: #9ca3af; justify-content: center; text-decoration: none; }
            .calls-card-more .material-icons { font-size: 18px; }
            .calls-list-table td[data-col="party"],
            .calls-list-table td[data-col="lead"],
            .calls-list-table td[data-col="booking"],
            .calls-list-table td[data-col="wrapup"] { flex: 1 0 100%; overflow: visible !important; white-space: normal !important; }
            .calls-list-table td[data-col="party"] { order: 7; }
            .calls-list-table td[data-col="lead"] { order: 8; }
            .calls-list-table td[data-col="booking"] { order: 9; }
            .calls-list-table td[data-col="wrapup"] { order: 10; }
            .calls-list-table.table > tbody > tr > td.calls-actions-cell {
                order: 11;
                flex: 1 0 100%;
                display: grid !important;
                grid-template-columns: repeat(auto-fit, minmax(7.4rem, 1fr));
                gap: 0.4rem;
                width: auto !important;
                margin-top: 0.2rem;
                padding: 0.15rem 0 0 !important;
                border: 0 !important;
                background: transparent !important;
                overflow: visible !important;
                white-space: normal !important;
            }
            .calls-list-table .calls-actions-stack,
            .calls-list-table .calls-actions-primary,
            .calls-list-table .calls-actions-primary-row,
            .calls-list-table .calls-actions-icons { display: contents; }
            .calls-list-table td.calls-actions-cell form { display: flex; margin: 0; min-width: 0; }
            .calls-list-table td.calls-actions-cell .btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 0.25rem;
                width: 100%;
                min-height: 2.15rem;
                margin: 0;
                padding: 0.35rem 0.4rem;
                border: 1px solid #e5e7eb !important;
                border-radius: 0.7rem !important;
                background: #fff !important;
                box-shadow: none !important;
                color: #374151 !important;
                font-size: 0.72rem;
                font-weight: 600;
                line-height: 1.15;
                white-space: nowrap;
            }
            .calls-list-table td.calls-actions-cell .btn .material-icons { font-size: 15px; }
            .calls-list-table td.calls-actions-cell .calls-contact-btn { order: -1; color: #16a34a !important; border-color: #bbf7d0 !important; background: #f0fdf4 !important; }
            .calls-list-table td.calls-actions-cell .btn--primary { color: #2563eb !important; border-color: #bfdbfe !important; background: #eff6ff !important; }
            .calls-list-table td.calls-actions-cell .calls-unmatch-btn { color: #dc2626 !important; border-color: #fecaca !important; background: #fff !important; }
            .calls-list-table td.calls-actions-cell .calls-edit-wrapup-btn { color: #1d4ed8 !important; border-color: #bfdbfe !important; background: #eff6ff !important; }
            .calls-list-table td.calls-actions-cell .calls-revert-wrapup-btn { color: #92400e !important; border-color: #fcd34d !important; background: #fffbeb !important; }
            .calls-list-table td.calls-actions-cell .calls-contact-btn,
            .calls-list-table td.calls-actions-cell .calls-view-btn,
            .calls-list-table td.calls-actions-cell .calls-delete-btn {
                width: 100%;
                min-width: 0;
                height: auto;
                flex: initial;
                padding: 0.35rem 0.4rem;
            }
            .calls-list-table td.calls-actions-cell .calls-view-btn { color: #1f2937 !important; border-color: #cbd5e1 !important; background: #f8fafc !important; }
            .calls-list-table td.calls-actions-cell .calls-delete-btn { color: #dc2626 !important; border-color: #fecaca !important; background: #fef2f2 !important; }
            .calls-list-table .calls-result-pills { display: inline-flex; flex-direction: row; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: 0.25rem; }
            .calls-list-table td[data-col="result"] .call-pill { padding: 0.12rem 0.45rem; border-radius: 999px; font-size: 0.68rem; font-weight: 700; }
            .calls-list-table.table > tbody > tr > td[colspan] { grid-column: 1 / -1; display: block; text-align: center; white-space: normal !important; padding: 0.75rem !important; }
            .calls-list-table tbody tr.calls-row--needs-callback,
            .calls-list-table tbody tr.calls-row--contacted,
            .calls-list-table tbody tr.calls-row--not-picked,
            .calls-list-table tbody tr:has(.call-pill--answered),
            .calls-list-table tbody tr:has(.call-pill--missed) { background: #fff; }
            .calls-list-table tbody tr:has(.call-pill--answered) { box-shadow: inset 4px 0 0 #22c55e, 0 1px 2px rgba(16, 24, 40, 0.05); }
            .calls-list-table tbody tr:has(.call-pill--missed),
            .calls-list-table tbody tr.calls-row--needs-callback { box-shadow: inset 4px 0 0 #ef4444, 0 1px 2px rgba(16, 24, 40, 0.05); }
            .calls-list-table tbody tr.calls-row--contacted { box-shadow: inset 4px 0 0 #22c55e, 0 1px 2px rgba(16, 24, 40, 0.05); }
            .calls-list-table tbody tr.calls-row--not-picked,
            .calls-list-table tbody tr:has(.call-pill--unanswered) { box-shadow: inset 4px 0 0 #f59e0b, 0 1px 2px rgba(16, 24, 40, 0.05); }
        }
    </style>
@endpush

@section('content')
    @php
        $showingDeleted = $showingDeleted ?? false;
        $directionToggle = request('direction');
        $toggleQuery = request()->except(['direction', 'page']);
        $directionReset = in_array($directionToggle, ['INBOUND', 'OUTBOUND'], true)
            ? ['direction' => $directionToggle]
            : [];
    @endphp

    <div class="main-content">
        <div class="container-fluid calls-index-container">
            <div class="card calls-filter-card mb-3">
                <div class="card-body">
            @php
                $callsActiveFilters = collect(['q', 'outcome', 'agent', 'employee', 'matched', 'wrapup', 'from', 'to', 'direction'])
                    ->filter(fn ($key) => request()->filled($key))
                    ->count();
                if ($showingDeleted) {
                    $callsActiveFilters++;
                }
            @endphp
            <button type="button"
                    class="calls-filter-toggle"
                    id="calls-filter-toggle"
                    aria-expanded="false"
                    aria-controls="calls-filter-form">
                <span class="material-icons" aria-hidden="true">filter_list</span>
                {{ translate('Filters') }}
                @if($callsActiveFilters > 0)
                    <span class="calls-filter-toggle__count">{{ $callsActiveFilters }}</span>
                @endif
            </button>
            <form method="get" action="{{ route('admin.calls.index') }}" class="calls-filter-bar" id="calls-filter-form">
                @if($directionReset)
                    <input type="hidden" name="direction" value="{{ $directionReset['direction'] }}">
                @endif
                @if(request()->filled('employee'))
                    <input type="hidden" name="employee" value="{{ request('employee') }}">
                @endif
                <div class="calls-filter-field calls-filter-field--search">
                    <label for="call-q">{{ translate('Search') }}</label>
                    <input id="call-q" type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="{{ translate('Phone_name_or_agent') }}">
                </div>
                @if(is_super_admin())
                    <div class="calls-filter-field">
                        <label for="call-status">{{ translate('Status') }}</label>
                        <select id="call-status" name="status" class="form-select js-select">
                            <option value="">{{ translate('Active') }}</option>
                            <option value="deleted" @selected($showingDeleted)>{{ translate('Deleted_calls') }}</option>
                        </select>
                    </div>
                @endif
                <div class="calls-filter-field">
                    <label for="call-outcome">{{ translate('Call_result') }}</label>
                    <select id="call-outcome" name="outcome" class="form-select js-select">
                        <option value="">{{ translate('All') }}</option>
                        <option value="answered" @selected(request('outcome') === 'answered')>{{ translate('Answered') }}</option>
                        <option value="missed" @selected(request('outcome') === 'missed')>{{ translate('Missed') }}</option>
                        <option value="needs_callback" @selected(request('outcome') === 'needs_callback')>{{ translate('Needs_callback') }}</option>
                        <option value="contacted" @selected(request('outcome') === 'contacted')>{{ translate('Contacted') }}</option>
                        <option value="unanswered" @selected(request('outcome') === 'unanswered')>{{ translate('Unanswered') }}</option>
                        <option value="other" @selected(request('outcome') === 'other')>{{ translate('Other') }}</option>
                        <option value="unknown" @selected(request('outcome') === 'unknown')>{{ translate('Unknown') }}</option>
                    </select>
                </div>
                <div class="calls-filter-field">
                    <label for="call-agent">{{ translate('Employee') }}</label>
                    <select id="call-agent" name="agent" class="form-select js-select">
                        <option value="">{{ translate('All') }}</option>
                        @foreach($agents as $agent)
                            <option value="{{ $agent }}" @selected(request('agent') === $agent)>{{ $agent }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="calls-filter-field">
                    <label for="call-matched">{{ translate('Match_type') }}</label>
                    <select id="call-matched" name="matched" class="form-select js-select">
                        <option value="">{{ translate('All') }}</option>
                        <option value="yes" @selected(request('matched') === 'yes')>{{ translate('Matched') }}</option>
                        <option value="no" @selected(request('matched') === 'no')>{{ translate('Unmatched') }}</option>
                    </select>
                </div>
                <div class="calls-filter-field">
                    <label for="call-wrapup">{{ translate('Wrap_up') }}</label>
                    <select id="call-wrapup" name="wrapup" class="form-select js-select">
                        <option value="">{{ translate('All') }}</option>
                        <option value="pending" @selected(request('wrapup') === 'pending')>{{ translate('Pending') }}</option>
                        <option value="wrapped" @selected(request('wrapup') === 'wrapped')>{{ translate('Wrapped') }}</option>
                        <option value="not_relevant" @selected(request('wrapup') === 'not_relevant')>{{ translate('Not_relevant') }}</option>
                        <option value="not_required" @selected(request('wrapup') === 'not_required')>{{ translate('Not_required') }}</option>
                        <optgroup label="Call status">
                            @foreach(\Modules\LeadManagement\Services\CallWrapupService::callStatusCatalog() as $stKey => $stMeta)
                                <option value="status:{{ $stKey }}" @selected(request('wrapup') === 'status:'.$stKey)>{{ $stMeta['label'] }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>
                <div class="calls-filter-field calls-filter-field--direction">
                    <label id="call-direction-label">{{ translate('Direction') }}</label>
                    <div class="dropdown calls-direction">
                        <button type="button"
                                class="btn btn-outline-secondary calls-direction-btn"
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                                aria-labelledby="call-direction-label">
                            @if($directionToggle === 'INBOUND')
                                <span class="material-icons">call_received</span>
                                {{ translate('Inbound') }}
                            @elseif($directionToggle === 'OUTBOUND')
                                <span class="material-icons">call_made</span>
                                {{ translate('Outbound') }}
                            @else
                                {{ translate('All') }}
                            @endif
                            <span class="material-icons">expand_more</span>
                        </button>
                        <ul class="dropdown-menu">
                            <li>
                                <a class="dropdown-item {{ in_array($directionToggle, ['INBOUND', 'OUTBOUND'], true) ? '' : 'active' }}"
                                   href="{{ route('admin.calls.index', $toggleQuery) }}">{{ translate('All') }}</a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ $directionToggle === 'INBOUND' ? 'active' : '' }}"
                                   href="{{ route('admin.calls.index', array_merge($toggleQuery, ['direction' => 'INBOUND'])) }}">
                                    <span class="material-icons">call_received</span>
                                    {{ translate('Inbound') }}
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ $directionToggle === 'OUTBOUND' ? 'active' : '' }}"
                                   href="{{ route('admin.calls.index', array_merge($toggleQuery, ['direction' => 'OUTBOUND'])) }}">
                                    <span class="material-icons">call_made</span>
                                    {{ translate('Outbound') }}
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="calls-filter-field calls-filter-field--range">
                    <label for="call-from">{{ translate('Date_range') }}</label>
                    <div class="calls-date-range">
                        <input id="call-from" type="date" name="from" value="{{ request('from') }}" class="form-control" aria-label="{{ translate('From') }}">
                        <span class="calls-date-range__sep" aria-hidden="true">–</span>
                        <input id="call-to" type="date" name="to" value="{{ request('to') }}" class="form-control" aria-label="{{ translate('To') }}">
                    </div>
                </div>
                <input type="hidden" name="sort" value="{{ $sort }}">
                <input type="hidden" name="dir" value="{{ $dir }}">
                <div class="calls-filter-actions">
                <a href="{{ route('admin.calls.export', array_merge(request()->except(['page', 'rows']), ['step' => 1])) }}"
                   class="btn btn--primary"
                   data-turbo="false">{{ translate('Export') }}</a>
                <a href="{{ route('admin.calls.index') }}" class="btn btn--secondary">{{ translate('Clear_filter') }}</a>
                @php
                    $sortOptions = [
                        ['sort' => 'started_at', 'dir' => 'desc', 'label' => translate('Newest_first')],
                        ['sort' => 'started_at', 'dir' => 'asc', 'label' => translate('Oldest_first')],
                        ['sort' => 'duration', 'dir' => 'desc', 'label' => translate('Longest_first')],
                        ['sort' => 'duration', 'dir' => 'asc', 'label' => translate('Shortest_first')],
                        ['sort' => 'employee', 'dir' => 'asc', 'label' => translate('Employee_A_to_Z')],
                        ['sort' => 'employee', 'dir' => 'desc', 'label' => translate('Employee_Z_to_A')],
                    ];
                    $sortIsCustom = !($sort === 'started_at' && $dir === 'desc');
                @endphp
                <div class="dropdown calls-sort">
                    <button type="button"
                            class="btn btn-outline-secondary calls-sort-btn {{ $sortIsCustom ? 'is-active' : '' }}"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            aria-label="{{ translate('Sort') }}">
                        <span class="material-icons">sort</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @foreach($sortOptions as $option)
                            <li>
                                <button type="button"
                                        class="dropdown-item {{ $sort === $option['sort'] && $dir === $option['dir'] ? 'active' : '' }}"
                                        data-sort="{{ $option['sort'] }}"
                                        data-dir="{{ $option['dir'] }}">
                                    {{ $option['label'] }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
                </div>
            </form>
                </div>
            </div>

            <div class="card calls-list-card">
                <div class="card-body">
                @if(is_super_admin() && ! $showingDeleted)
                    <div class="calls-bulk-bar" id="calls-bulk-bar" hidden>
                        <div class="calls-bulk-bar__meta">
                            <span id="calls-bulk-count">0</span> {{ translate('selected') }}
                        </div>
                        <div class="calls-bulk-bar__actions">
                            <button type="button"
                                    class="btn btn-outline-secondary btn-sm"
                                    id="calls-bulk-clear">
                                {{ translate('Clear_selection') }}
                            </button>
                            <button type="button"
                                    class="btn btn-danger btn-sm"
                                    id="calls-bulk-delete"
                                    data-bs-toggle="modal"
                                    data-bs-target="#call-bulk-delete-modal">
                                <span class="material-icons" aria-hidden="true" style="font-size:16px;vertical-align:middle;">delete</span>
                                {{ translate('Delete_selected') }}
                            </button>
                        </div>
                    </div>
                @endif
                <div class="calls-list-scroll" id="calls-list-scroll" data-has-more="{{ $calls->hasMorePages() ? '1' : '0' }}" data-next-page="2">
                    <table class="table table-striped table-hover table-sm align-middle mb-0 calls-list-table" id="calls-list-table">
                        <colgroup>
                            @if(is_super_admin() && ! $showingDeleted)
                                <col data-col="select" style="width: 36px">
                            @endif
                            <col data-col="time">
                            <col data-col="phone">
                            <col data-col="direction">
                            <col data-col="employee">
                            <col data-col="result">
                            <col data-col="duration">
                            <col data-col="recording">
                            <col data-col="party">
                            <col data-col="lead">
                            <col data-col="booking">
                            <col data-col="wrapup">
                            <col data-col="actions">
                        </colgroup>
                        <thead>
                        @php
                            $sortUrl = function (string $column, string $order) {
                                return route('admin.calls.index', array_merge(request()->except(['sort', 'dir', 'page']), [
                                    'sort' => $column,
                                    'dir' => $order,
                                ]));
                            };
                            $callsColspan = (is_super_admin() && ! $showingDeleted) ? 13 : 12;
                        @endphp
                        <tr>
                            @if(is_super_admin() && ! $showingDeleted)
                                <th class="calls-select-cell" data-col="select">
                                    <input type="checkbox"
                                           class="form-check-input"
                                           id="calls-select-all"
                                           aria-label="{{ translate('Select_all') }}">
                                </th>
                            @endif
                            <th data-col="time"><span class="calls-th"><span class="calls-th-label">{{ translate('Time') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'started_at'])</span></th>
                            <th data-col="phone"><span class="calls-th"><span class="calls-th-label">{{ translate('Phone') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'phone'])</span></th>
                            <th data-col="direction"><span class="calls-th"><span class="calls-th-label">{{ translate('Direction') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'direction'])</span></th>
                            <th data-col="employee"><span class="calls-th"><span class="calls-th-label">{{ translate('Employee') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'employee'])</span></th>
                            <th data-col="result"><span class="calls-th"><span class="calls-th-label">{{ translate('Result') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'outcome'])</span></th>
                            <th data-col="duration"><span class="calls-th"><span class="calls-th-label">{{ translate('Duration') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'duration'])</span></th>
                            <th data-col="recording"><span class="calls-th"><span class="calls-th-label">{{ translate('Recording') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'recording'])</span></th>
                            <th data-col="party"><span class="calls-th"><span class="calls-th-label">{{ translate('Customer_or_Provider') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'party'])</span></th>
                            <th data-col="lead"><span class="calls-th"><span class="calls-th-label">{{ translate('Lead') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'lead'])</span></th>
                            <th data-col="booking"><span class="calls-th"><span class="calls-th-label">{{ translate('Booking') }}</span> @include('leadmanagement::admin.calls._sort_icons', ['column' => 'booking'])</span></th>
                            <th data-col="wrapup"><span class="calls-th"><span class="calls-th-label">{{ translate('Wrap_up') }}</span></span></th>
                            <th class="calls-actions-cell" data-col="actions">{{ translate('Actions') }}</th>
                        </tr>
                        </thead>
                        <tbody id="calls-list-body">
                        @if($calls->isEmpty())
                            <tr>
                                <td colspan="{{ $callsColspan }}" class="text-center text-muted py-3">{{ $showingDeleted ? translate('No_deleted_calls') : translate('No_calls_yet') }}</td>
                            </tr>
                        @else
                            @include('leadmanagement::admin.calls._rows')
                        @endif
                        </tbody>
                    </table>
                    <div id="calls-scroll-sentinel" class="calls-scroll-sentinel" hidden>
                        <span class="calls-scroll-sentinel__spin" aria-hidden="true"></span>
                        <span>{{ translate('Loading') }}…</span>
                    </div>
                </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="call-contact-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" id="call-contact-form" enctype="multipart/form-data" action="{{ session('contact_modal_action', '#') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">{{ translate('Mark_contacted') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p id="call-contact-phone" class="fw-bold mb-1">{{ session('contact_modal_phone') }}</p>
                        <p class="text-muted small">{{ translate('Picked_up_or_chat_contact_clears_earlier_missed_calls') }}</p>
                        <div class="mb-3">
                            <div class="form-label">{{ translate('Contacted_through') }}</div>
                            <div class="call-contact-channels">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="channel" id="call-contact-channel-phone" value="phone" @checked(old('channel', 'phone') !== 'chat')>
                                    <label class="form-check-label" for="call-contact-channel-phone">{{ translate('Phone') }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="channel" id="call-contact-channel-chat" value="chat" @checked(old('channel') === 'chat')>
                                    <label class="form-check-label" for="call-contact-channel-chat">{{ translate('Chat') }}</label>
                                </div>
                            </div>
                            <div class="mt-3" data-phone-result>
                                <div class="form-label">{{ translate('Phone_result') }}</div>
                                <div class="call-contact-channels">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="phone_result" id="call-contact-picked" value="picked" @checked(old('phone_result', 'picked') !== 'not_picked')>
                                        <label class="form-check-label" for="call-contact-picked">{{ translate('Customer_picked_up') }}</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="phone_result" id="call-contact-not-picked" value="not_picked" @checked(old('phone_result') === 'not_picked')>
                                        <label class="form-check-label" for="call-contact-not-picked">{{ translate('Customer_did_not_pick_up') }}</label>
                                    </div>
                                </div>
                            </div>
                            @error('channel')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="mb-3" data-contact-file="phone">
                            <label class="form-label" for="call-contact-recording">{{ translate('Recording') }} <span class="text-muted" data-recording-required>({{ translate('Required_when_customer_picked_up') }})</span></label>
                            <input id="call-contact-recording" type="file" name="recording" class="form-control" accept="audio/*,.mp3,.wav,.m4a,.aac,.ogg,.webm,.mp4">
                            @error('recording')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="mb-3" data-contact-file="chat">
                            <label class="form-label" for="call-contact-screenshot">{{ translate('Screenshot') }} <span class="text-muted">({{ translate('Required') }})</span></label>
                            <input id="call-contact-screenshot" type="file" name="screenshot" class="form-control" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
                            @error('screenshot')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>
                        <div>
                            <label class="form-label" for="call-contact-remarks">{{ translate('Remarks') }}</label>
                            <textarea id="call-contact-remarks" name="remarks" class="form-control" rows="3" required maxlength="2000">{{ old('remarks') }}</textarea>
                            @error('remarks')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ translate('Close') }}</button>
                        <button type="submit" class="btn btn--primary">{{ translate('Mark_contacted') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="call-recording-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="call-recording-title">{{ translate('Recording') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <div class="modal-body">
                    <audio id="call-recording-audio" controls preload="metadata" class="w-100" style="height: 54px;"></audio>
                    <p id="call-recording-error" class="text-danger small mb-0 mt-2 d-none">{{ translate('No_recording_available') }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="call-create-lead-modal" tabindex="-1" aria-labelledby="call-create-lead-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" id="call-create-lead-form" action="#">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="call-create-lead-modal-title">{{ translate('New_lead') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">{{ translate('Create_new_lead_from_this_call_confirm') }}</p>
                        <p id="call-create-lead-phone" class="fw-bold mb-0"></p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                        <button type="submit" class="btn btn--primary">{{ translate('Confirm') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="call-revert-wrapup-modal" tabindex="-1" aria-labelledby="call-revert-wrapup-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" id="call-revert-wrapup-form" action="{{ session('revert_modal_action', '#') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="call-revert-wrapup-modal-title">{{ translate('Revert_not_relevant') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-2" id="call-revert-wrapup-item">{{ session('revert_modal_label', '') }}</p>
                        <div class="alert alert-light border py-2 px-3 small mb-3 @if(!session('revert_modal_skip_reason')) d-none @endif" id="call-revert-wrapup-skip-wrap">
                            <span class="text-muted">{{ translate('Marked_not_relevant_reason') }}:</span>
                            <span class="fw-medium" id="call-revert-wrapup-skip-reason">{{ session('revert_modal_skip_reason', '') }}</span>
                        </div>
                        <div class="mb-0">
                            <label class="form-label" for="call-revert-reason">{{ translate('Revert_reason') }} <span class="text-danger">*</span></label>
                            <textarea name="revert_reason"
                                      id="call-revert-reason"
                                      class="form-control @error('revert_reason') is-invalid @enderror"
                                      rows="3"
                                      minlength="5"
                                      maxlength="500"
                                      required
                                      placeholder="{{ translate('Enter_call_revert_reason') }}">{{ old('revert_reason') }}</textarea>
                            @error('revert_reason')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                        <button type="submit" class="btn btn-warning">{{ translate('Revert_to_pending') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if(is_super_admin())
        <div class="modal fade" id="call-delete-modal" tabindex="-1" aria-labelledby="call-delete-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-body pt-5 p-md-5">
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                        <div class="d-flex justify-content-center mb-4">
                            <img width="75" height="75"
                                 src="{{ asset('assets/admin-module/img/media/delete.png') }}"
                                 class="rounded-circle" alt="">
                        </div>
                        <h3 class="text-center mb-2 fw-medium" id="call-delete-modal-title">
                            {{ translate('Are_you_sure_you_want_to_delete_this_call') }}
                        </h3>
                        <p class="text-center fs-12 fw-medium text-muted mb-1" id="call-delete-modal-item"></p>
                        <p class="text-center fs-12 text-muted mb-0">{{ translate('Call_will_move_to_deleted_calls') }}</p>
                        <form method="post" id="call-delete-form" action="#">
                            @csrf
                            @method('DELETE')
                            <div class="d-flex justify-content-center gap-3 mt-3">
                                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">
                                    {{ translate('Cancel') }}
                                </button>
                                <button type="submit" class="btn btn-danger">
                                    {{ translate('Delete') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="call-bulk-delete-modal" tabindex="-1" aria-labelledby="call-bulk-delete-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-body pt-5 p-md-5">
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                        <div class="d-flex justify-content-center mb-4">
                            <img width="75" height="75"
                                 src="{{ asset('assets/admin-module/img/media/delete.png') }}"
                                 class="rounded-circle" alt="">
                        </div>
                        <h3 class="text-center mb-2 fw-medium" id="call-bulk-delete-modal-title">
                            {{ translate('Are_you_sure_you_want_to_delete_these_calls') }}
                        </h3>
                        <p class="text-center fs-12 fw-medium text-muted mb-1" id="call-bulk-delete-modal-item"></p>
                        <p class="text-center fs-12 text-muted mb-0">{{ translate('Calls_will_move_to_deleted_calls') }}</p>
                        <form method="post" id="call-bulk-delete-form" action="{{ route('admin.calls.bulk-destroy') }}">
                            @csrf
                            <div id="call-bulk-delete-ids"></div>
                            <div class="d-flex justify-content-center gap-3 mt-3">
                                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">
                                    {{ translate('Cancel') }}
                                </button>
                                <button type="submit" class="btn btn-danger">
                                    {{ translate('Delete') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        @if($showingDeleted)
            <div class="modal fade" id="restoreCallModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="post" action="" data-turbo="false" data-once-submit>
                            @csrf
                            <div class="modal-header border-0">
                                <h5 class="modal-title">{{ translate('Restore') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                            </div>
                            <div class="modal-body pt-0">
                                <p class="mb-0" data-confirm-text>{{ translate('Confirm_restore_call') }}</p>
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                <button type="submit" class="btn btn-success">{{ translate('Restore') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="forceDeleteCallModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="post" action="" data-turbo="false" data-once-submit>
                            @csrf
                            @method('DELETE')
                            <div class="modal-header border-0">
                                <h5 class="modal-title text-danger">{{ translate('Delete_permanently') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                            </div>
                            <div class="modal-body pt-0">
                                <p class="mb-0" data-confirm-text>{{ translate('Confirm_permanent_delete_call') }}</p>
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                <button type="submit" class="btn btn-danger">{{ translate('Delete_permanently') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endif
@endsection

@push('script')
    <script>
        (function () {
            var filterToggle = document.getElementById('calls-filter-toggle');
            var filterCard = filterToggle ? filterToggle.closest('.calls-filter-card') : null;
            if (filterToggle && filterCard) {
                filterToggle.addEventListener('click', function () {
                    var open = filterCard.classList.toggle('is-open');
                    filterToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
            }

            var form = document.getElementById('calls-filter-form');
            var search = form ? form.querySelector('[name="q"]') : null;
            var scroller = document.getElementById('calls-list-scroll');
            var body = document.getElementById('calls-list-body');
            var sentinel = document.getElementById('calls-scroll-sentinel');
            if (!form || !body) return;

            var timer = null;
            var nextPage = 2;
            var loading = false;
            var done = scroller ? scroller.getAttribute('data-has-more') !== '1' : true;
            var failed = false;
            var listRequestId = 0;
            var noCallsLabel = @json($showingDeleted ? translate('No_deleted_calls') : translate('No_calls_yet'));
            var callsColspan = {{ (is_super_admin() && ! $showingDeleted) ? 13 : 12 }};

            var bindTips = function (root) {
                if (!window.bootstrap || !bootstrap.Tooltip) return;
                root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
                    if (!bootstrap.Tooltip.getInstance(el)) {
                        new bootstrap.Tooltip(el);
                    }
                });
            };

            var syncUrlFromForm = function () {
                var url = new URL(window.location.href);
                var params = new URLSearchParams(new FormData(form));
                ['page', 'rows'].forEach(function (key) { params.delete(key); });
                Array.from(params.keys()).forEach(function (key) {
                    if (String(params.get(key) || '').trim() === '') {
                        params.delete(key);
                    }
                });
                var query = params.toString();
                history.replaceState({}, '', url.pathname + (query ? '?' + query : ''));
            };

            var keepSearchFocus = function () {
                if (!search || document.activeElement === search) return;
                search.focus({ preventScroll: true });
                try {
                    var len = search.value.length;
                    search.setSelectionRange(len, len);
                } catch (e) {}
            };

            var setListHtml = function (html, hasMore, next) {
                var trimmed = (html || '').trim();
                if (trimmed === '') {
                    body.innerHTML = '<tr><td colspan="' + callsColspan + '" class="text-center text-muted py-3">' + noCallsLabel + '</td></tr>';
                } else {
                    var template = document.createElement('template');
                    template.innerHTML = '<table><tbody>' + trimmed + '</tbody></table>';
                    body.innerHTML = '';
                    template.content.querySelectorAll('tr').forEach(function (row) {
                        body.appendChild(row);
                    });
                    bindTips(body);
                }
                nextPage = next || 2;
                done = !hasMore;
                failed = false;
                loading = false;
                if (scroller) {
                    scroller.setAttribute('data-has-more', hasMore ? '1' : '0');
                    scroller.scrollTop = 0;
                }
                if (sentinel) sentinel.hidden = true;
                if (typeof window.callsSelectionSync === 'function') {
                    window.callsSelectionSync({ clearMissing: true });
                }
                if (typeof window.callsRefitColumns === 'function') {
                    window.callsRefitColumns({ fromData: true });
                }
            };

            var refreshList = function (options) {
                options = options || {};
                var req = ++listRequestId;
                syncUrlFromForm();
                var url = new URL(window.location.href);
                url.searchParams.set('rows', '1');
                url.searchParams.set('page', '1');
                loading = true;
                done = false;
                failed = false;
                if (sentinel) sentinel.hidden = false;
                fetch(url.toString(), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                }).then(function (response) {
                    if (!response.ok) throw new Error('load failed');
                    return response.json();
                }).then(function (data) {
                    if (req !== listRequestId) return;
                    setListHtml(
                        data && data.html ? data.html : '',
                        !!(data && data.has_more),
                        data && data.next_page ? data.next_page : 2
                    );
                    if (options.focusSearch) {
                        keepSearchFocus();
                    }
                    if (!done && scroller && nearEnd()) {
                        loadMore();
                    }
                }).catch(function () {
                    if (req !== listRequestId) return;
                    loading = false;
                    failed = true;
                    if (sentinel) sentinel.hidden = true;
                    if (options.focusSearch) {
                        keepSearchFocus();
                    }
                });
            };

            var scrollerScrolls = function () {
                return scroller && scroller.scrollHeight > scroller.clientHeight + 8;
            };

            var nearEnd = function () {
                if (!scroller) return false;
                if (scrollerScrolls()) {
                    return scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 160;
                }
                if (!sentinel) return false;
                return sentinel.getBoundingClientRect().top < window.innerHeight + 160;
            };

            var loadMore = function () {
                if (!scroller || !sentinel || loading || done) return;
                if (!nearEnd() && scroller.scrollHeight > scroller.clientHeight + 8) return;
                loading = true;
                sentinel.hidden = false;
                var url = new URL(window.location.href);
                url.searchParams.set('rows', '1');
                url.searchParams.set('page', String(nextPage));
                var req = listRequestId;
                fetch(url.toString(), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                }).then(function (response) {
                    if (!response.ok) throw new Error('load failed');
                    return response.json();
                }).then(function (data) {
                    if (req !== listRequestId) return;
                    var html = (data && data.html) ? data.html.trim() : '';
                    if (html !== '') {
                        var template = document.createElement('template');
                        template.innerHTML = '<table><tbody>' + html + '</tbody></table>';
                        template.content.querySelectorAll('tr').forEach(function (row) {
                            body.appendChild(row);
                        });
                        bindTips(body);
                        if (typeof window.callsSelectionSync === 'function') {
                            window.callsSelectionSync();
                        }
                        if (typeof window.callsRefitColumns === 'function') {
                            window.callsRefitColumns();
                        }
                    }
                    if (!data || !data.has_more || html === '') {
                        done = true;
                    } else {
                        nextPage = data.next_page || (nextPage + 1);
                    }
                }).catch(function () {
                    if (req !== listRequestId) return;
                    failed = true;
                }).then(function () {
                    if (req !== listRequestId) return;
                    loading = false;
                    sentinel.hidden = true;
                    if (!done && !failed && nearEnd()) loadMore();
                });
            };

            var applyFilterChange = function (event) {
                if (search && event.target === search) return;
                if (event.target && event.target.name === 'status') {
                    form.submit();
                    return;
                }
                refreshList();
            };
            form.addEventListener('change', applyFilterChange);
            // Select2 updates the hidden select through jQuery, which does not
            // fire the native change listener above. Bind both so dropdown
            // filters still refresh the list.
            if (window.jQuery) {
                window.jQuery(form).on('change.callsFilter', 'select', applyFilterChange);
            }
            form.querySelectorAll('[data-sort]').forEach(function (item) {
                item.addEventListener('click', function () {
                    form.querySelector('[name="sort"]').value = item.getAttribute('data-sort');
                    form.querySelector('[name="dir"]').value = item.getAttribute('data-dir');
                    refreshList();
                });
            });
            if (search) {
                search.addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(function () {
                        refreshList({ focusSearch: true });
                    }, 400);
                });
                search.addEventListener('keydown', function (event) {
                    if (event.key !== 'Enter') return;
                    event.preventDefault();
                    clearTimeout(timer);
                    refreshList({ focusSearch: true });
                });
            }
            if (scroller && sentinel) {
                scroller.addEventListener('scroll', function () {
                    failed = false;
                    if (nearEnd()) loadMore();
                });
                window.addEventListener('scroll', function () {
                    if (scrollerScrolls()) return;
                    failed = false;
                    if (nearEnd()) loadMore();
                }, { passive: true });
                if (!done) loadMore();
            }

            window.addEventListener('call-wrapup:updated', function () {
                refreshList();
            });
        })();

        document.addEventListener('click', function (event) {
            var button = event.target.closest('.calls-copy-phone');
            if (!button) return;
            var text = button.getAttribute('data-copy') || '';
            var icon = button.querySelector('.material-icons');
            var done = function () {
                if (!icon) return;
                icon.textContent = 'check';
                setTimeout(function () { icon.textContent = 'content_copy'; }, 1200);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {});
            }
        });

        (function () {
            var modalEl = document.getElementById('call-contact-modal');
            var form = document.getElementById('call-contact-form');
            if (!modalEl || !form) return;

            var syncChannel = function () {
                var selected = form.querySelector('[name="channel"]:checked');
                var channel = selected ? selected.value : 'phone';
                var phoneResult = form.querySelector('[data-phone-result]');
                if (phoneResult) {
                    phoneResult.hidden = channel !== 'phone';
                    phoneResult.querySelectorAll('input').forEach(function (input) {
                        input.disabled = channel !== 'phone';
                    });
                }
                var picked = form.querySelector('[name="phone_result"]:checked');
                var needsRecording = channel === 'phone' && (!picked || picked.value !== 'not_picked');
                form.querySelectorAll('[data-contact-file]').forEach(function (block) {
                    var active = block.getAttribute('data-contact-file') === channel;
                    block.hidden = !active;
                    block.querySelectorAll('input').forEach(function (input) {
                        input.disabled = !active;
                        if (input.name === 'recording') {
                            input.required = active && needsRecording;
                        }
                        if (input.name === 'screenshot') {
                            input.required = active;
                        }
                    });
                });
            };

            form.querySelectorAll('[name="channel"], [name="phone_result"]').forEach(function (input) {
                input.addEventListener('change', syncChannel);
            });
            syncChannel();

            modalEl.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;
                form.action = button.getAttribute('data-contact-action') || form.action;
                var phone = document.getElementById('call-contact-phone');
                if (phone) phone.textContent = button.getAttribute('data-contact-phone') || '';
                form.reset();
                var phoneChannel = form.querySelector('[name="channel"][value="phone"]');
                var picked = form.querySelector('[name="phone_result"][value="picked"]');
                if (phoneChannel) phoneChannel.checked = true;
                if (picked) picked.checked = true;
                syncChannel();
            });

            @if(session('contact_modal_action') && ($errors->has('channel') || $errors->has('phone_result') || $errors->has('remarks') || $errors->has('recording') || $errors->has('screenshot')))
            if (window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            @endif
        })();

        (function () {
            var modalEl = document.getElementById('call-create-lead-modal');
            var form = document.getElementById('call-create-lead-form');
            if (!modalEl || !form) return;

            modalEl.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;
                form.action = button.getAttribute('data-create-lead-action') || '#';
                var phone = document.getElementById('call-create-lead-phone');
                if (phone) phone.textContent = button.getAttribute('data-create-lead-phone') || '';
            });
        })();

        (function () {
            var modalEl = document.getElementById('call-revert-wrapup-modal');
            var form = document.getElementById('call-revert-wrapup-form');
            var labelEl = document.getElementById('call-revert-wrapup-item');
            var skipWrap = document.getElementById('call-revert-wrapup-skip-wrap');
            var skipReasonEl = document.getElementById('call-revert-wrapup-skip-reason');
            var reasonInput = document.getElementById('call-revert-reason');
            if (!modalEl || !form) return;

            modalEl.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;
                form.action = button.getAttribute('data-revert-url') || '#';
                if (labelEl) {
                    labelEl.textContent = button.getAttribute('data-revert-label') || '';
                }
                var skipReason = (button.getAttribute('data-revert-skip-reason') || '').trim();
                if (skipReasonEl) {
                    skipReasonEl.textContent = skipReason;
                }
                if (skipWrap) {
                    skipWrap.classList.toggle('d-none', skipReason === '');
                }
                if (reasonInput) {
                    reasonInput.value = '';
                    reasonInput.classList.remove('is-invalid');
                }
            });

            modalEl.addEventListener('shown.bs.modal', function () {
                if (reasonInput) {
                    reasonInput.focus();
                }
            });

            @if(session('revert_modal_action') && $errors->has('revert_reason'))
            if (window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            @endif
        })();

        (function () {
            var modalEl = document.getElementById('call-delete-modal');
            var form = document.getElementById('call-delete-form');
            var labelEl = document.getElementById('call-delete-modal-item');
            if (!modalEl || !form) return;

            modalEl.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;
                form.action = button.getAttribute('data-delete-url') || '#';
                if (labelEl) {
                    labelEl.textContent = button.getAttribute('data-delete-label') || '';
                }
            });
        })();

        (function () {
            var body = document.getElementById('calls-list-body');
            var selectAll = document.getElementById('calls-select-all');
            var bulkBar = document.getElementById('calls-bulk-bar');
            var bulkCount = document.getElementById('calls-bulk-count');
            var bulkClear = document.getElementById('calls-bulk-clear');
            var bulkModal = document.getElementById('call-bulk-delete-modal');
            var bulkIds = document.getElementById('call-bulk-delete-ids');
            var bulkItemLabel = document.getElementById('call-bulk-delete-modal-item');
            if (!body || !selectAll || !bulkBar) return;

            var selected = new Set();
            var selectedLabel = @json(translate(':count_calls_selected'));

            var rowChecks = function () {
                return body.querySelectorAll('.calls-row-select');
            };

            var sync = function (options) {
                options = options || {};
                if (options.clearMissing) {
                    var visible = {};
                    rowChecks().forEach(function (input) {
                        visible[String(input.value)] = true;
                    });
                    Array.from(selected).forEach(function (id) {
                        if (!visible[id]) selected.delete(id);
                    });
                }

                rowChecks().forEach(function (input) {
                    var id = String(input.value);
                    var isOn = selected.has(id);
                    input.checked = isOn;
                    var row = input.closest('tr');
                    if (row) row.classList.toggle('table-active', isOn);
                });

                var checks = rowChecks();
                var checkedVisible = 0;
                checks.forEach(function (input) {
                    if (input.checked) checkedVisible++;
                });
                selectAll.checked = checks.length > 0 && checkedVisible === checks.length;
                selectAll.indeterminate = checkedVisible > 0 && checkedVisible < checks.length;

                var count = selected.size;
                if (bulkCount) bulkCount.textContent = String(count);
                bulkBar.hidden = count <= 1;
            };

            window.callsSelectionSync = sync;

            body.addEventListener('change', function (event) {
                var input = event.target.closest('.calls-row-select');
                if (!input) return;
                var id = String(input.value);
                if (input.checked) selected.add(id);
                else selected.delete(id);
                sync();
            });

            selectAll.addEventListener('change', function () {
                rowChecks().forEach(function (input) {
                    var id = String(input.value);
                    if (selectAll.checked) selected.add(id);
                    else selected.delete(id);
                });
                sync();
            });

            if (bulkClear) {
                bulkClear.addEventListener('click', function () {
                    selected.clear();
                    sync();
                });
            }

            if (bulkModal && bulkIds) {
                bulkModal.addEventListener('show.bs.modal', function (event) {
                    if (selected.size < 2) {
                        event.preventDefault();
                        return;
                    }
                    bulkIds.innerHTML = '';
                    Array.from(selected).forEach(function (id) {
                        var input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'ids[]';
                        input.value = id;
                        bulkIds.appendChild(input);
                    });
                    if (bulkItemLabel) {
                        bulkItemLabel.textContent = selectedLabel.replace(':count', String(selected.size));
                    }
                });

                var bulkForm = document.getElementById('call-bulk-delete-form');
                if (bulkForm) {
                    bulkForm.addEventListener('submit', function (event) {
                        if (selected.size < 2) {
                            event.preventDefault();
                        }
                    });
                }
            }

            sync();
        })();

        (function () {
            var modalEl = document.getElementById('call-recording-modal');
            var audio = document.getElementById('call-recording-audio');
            var error = document.getElementById('call-recording-error');
            var title = document.getElementById('call-recording-title');
            if (!modalEl || !audio || !window.bootstrap) return;

            document.addEventListener('click', function (event) {
                var button = event.target.closest('.calls-play-recording');
                if (!button) return;
                if (error) error.classList.add('d-none');
                if (title) title.textContent = button.getAttribute('data-recording-title') || '';
                audio.src = button.getAttribute('data-recording-url') || '';
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                var play = audio.play();
                if (play && typeof play.catch === 'function') {
                    play.catch(function () {
                        if (error) error.classList.remove('d-none');
                    });
                }
            });

            audio.addEventListener('error', function () {
                if (audio.getAttribute('src') && error) error.classList.remove('d-none');
            });

            modalEl.addEventListener('hidden.bs.modal', function () {
                audio.pause();
                audio.removeAttribute('src');
                audio.load();
            });
        })();

        (function () {
            var table = document.getElementById('calls-list-table');
            var scroller = document.getElementById('calls-list-scroll');
            if (!table) return;

            var cols = Array.prototype.slice.call(table.querySelectorAll('colgroup col'));
            var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'));
            if (!cols.length || cols.length !== headers.length) return;

            var mobileQuery = window.matchMedia('(max-width: 767px)');
            var isMobileLayout = function () {
                return mobileQuery.matches;
            };
            var clearMobileLayout = function () {
                cols.forEach(function (col) {
                    col.style.width = '';
                });
                table.style.width = '';
                table.style.tableLayout = '';
                table.style.removeProperty('--calls-sticky-time-left');
                table.style.removeProperty('--calls-sticky-phone-left');
                if (scroller) {
                    scroller.style.overflowX = '';
                    scroller.classList.remove('is-scrollable-x', 'is-scrolled-start', 'is-scrolled-end');
                }
            };

            var storageKey = 'admin-calls-column-widths-v4';
            var minFlex = 72;
            var selectWidth = 36;
            var actionsMinWidth = 136;
            var rtl = document.documentElement.getAttribute('dir') === 'rtl';
            var widths = [];
            var userResized = false;

            var containerWidth = function () {
                return Math.max(320, (scroller || table.parentElement || table).clientWidth);
            };

            var colKey = function (index) {
                return cols[index].getAttribute('data-col') || '';
            };

            var isSelect = function (index) {
                return colKey(index) === 'select';
            };

            var measureActionsMinWidth = function () {
                var max = 136;
                table.querySelectorAll('tbody td[data-col="actions"]').forEach(function (cell) {
                    if (!cell || cell.colSpan > 1) return;
                    var stack = cell.querySelector('.calls-actions-stack');
                    var style = window.getComputedStyle(cell);
                    var padX = (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0);
                    var contentWidth = 0;
                    if (stack) {
                        var parts = Array.prototype.filter.call(stack.children, function (child) {
                            return child && child.getBoundingClientRect().width > 0;
                        });
                        if (parts.length > 0) {
                            var stackStyle = window.getComputedStyle(stack);
                            var gap = parseFloat(stackStyle.columnGap || stackStyle.gap) || 0;
                            contentWidth = Math.ceil(parts.reduce(function (sum, child) {
                                return sum + child.getBoundingClientRect().width;
                            }, 0) + gap * Math.max(0, parts.length - 1));
                        } else {
                            contentWidth = Math.ceil(stack.getBoundingClientRect().width);
                        }
                    } else {
                        contentWidth = Math.ceil(cell.scrollWidth - padX);
                    }
                    if (contentWidth > 0) {
                        max = Math.max(max, contentWidth + Math.ceil(padX) + 6);
                    }
                });
                actionsMinWidth = Math.min(560, Math.max(136, max));
                return actionsMinWidth;
            };

            var minFor = function (index) {
                if (isSelect(index)) return selectWidth;
                var key = colKey(index);
                if (key === 'time') return 148;
                if (key === 'direction') return 104;
                if (key === 'phone') return 120;
                if (key === 'employee') return 128;
                if (key === 'result') return 138;
                if (key === 'duration') return 100;
                if (key === 'recording') return 108;
                if (key === 'party') return 170;
                if (key === 'lead') return 134;
                if (key === 'booking') return 112;
                if (key === 'wrapup') return 144;
                if (key === 'actions') return actionsMinWidth;
                return minFlex;
            };

            var maxFor = function (index) {
                var key = colKey(index);
                if (key === 'actions') return Math.max(actionsMinWidth + 24, 160);
                if (key === 'wrapup') return 180;
                if (key === 'result' || key === 'party') return 320;
                if (key === 'time' || key === 'phone' || key === 'employee') return 240;
                if (key === 'duration' || key === 'recording') return 120;
                return 280;
            };

            var syncScrollEdge = function () {
                if (!scroller) return;
                var maxScroll = scroller.scrollWidth - scroller.clientWidth;
                var atStart = Math.abs(scroller.scrollLeft) <= 1;
                var atEnd = maxScroll <= 1 || Math.abs(scroller.scrollLeft) >= maxScroll - 2;
                scroller.classList.toggle('is-scrolled-start', atStart);
                scroller.classList.toggle('is-scrolled-end', atEnd);
            };

            var saveWidths = function () {
                try {
                    var payload = {};
                    widths.forEach(function (width, index) {
                        var key = colKey(index);
                        if (key && key !== 'select') payload[key] = Math.round(width);
                    });
                    localStorage.setItem(storageKey, JSON.stringify(payload));
                } catch (e) {}
            };

            var loadSaved = function () {
                try {
                    var raw = JSON.parse(localStorage.getItem(storageKey) || 'null');
                    return raw && typeof raw === 'object' ? raw : null;
                } catch (e) {
                    return null;
                }
            };

            var preferredFromSaved = function (saved) {
                return cols.map(function (col, index) {
                    if (isSelect(index)) return selectWidth;
                    var key = colKey(index);
                    var value = saved && saved[key];
                    return typeof value === 'number' && value > 0 ? value : minFor(index);
                });
            };

            var applyWidths = function () {
                var total = 0;
                var timeLeft = 0;
                var phoneLeft = 0;
                widths.forEach(function (width, index) {
                    var px = Math.max(minFor(index), Math.round(width));
                    widths[index] = px;
                    cols[index].style.width = px + 'px';
                    var key = colKey(index);
                    if (key === 'select') {
                        timeLeft = px;
                    } else if (key === 'time') {
                        phoneLeft = timeLeft + px;
                    }
                    total += px;
                });
                table.style.setProperty('--calls-sticky-time-left', timeLeft + 'px');
                table.style.setProperty('--calls-sticky-phone-left', phoneLeft + 'px');
                var available = containerWidth();
                var overflows = total > available + 1;
                table.style.tableLayout = 'fixed';
                table.style.width = overflows ? (total + 'px') : '100%';
                if (scroller) {
                    scroller.style.overflowX = overflows ? 'auto' : 'hidden';
                    scroller.classList.toggle('is-scrollable-x', overflows);
                    syncScrollEdge();
                }
            };

            var sumWidths = function (list) {
                return list.reduce(function (total, width) { return total + width; }, 0);
            };

            var fitToContainer = function (preferred) {
                var available = containerWidth();
                var next = cols.map(function (_, index) {
                    if (isSelect(index)) return selectWidth;
                    var width = preferred && typeof preferred[index] === 'number' ? preferred[index] : minFor(index);
                    return Math.max(minFor(index), Math.min(maxFor(index), width));
                });

                var total = sumWidths(next);
                var delta = available - total;

                if (delta > 0) {
                    var room = next.map(function (width, index) {
                        return isSelect(index) ? 0 : Math.max(0, maxFor(index) - width);
                    });
                    var roomTotal = sumWidths(room);
                    if (roomTotal > 0) {
                        var grow = Math.min(delta, roomTotal);
                        var usedGrow = 0;
                        next.forEach(function (width, index) {
                            if (room[index] <= 0) return;
                            var add = Math.min(room[index], Math.round(grow * (room[index] / roomTotal)));
                            next[index] = width + add;
                            usedGrow += add;
                        });
                        var leftover = grow - usedGrow;
                        for (var growIndex = next.length - 1; growIndex >= 0 && leftover > 0; growIndex--) {
                            var cap = maxFor(growIndex) - next[growIndex];
                            if (cap <= 0) continue;
                            var give = Math.min(cap, leftover);
                            next[growIndex] += give;
                            leftover -= give;
                        }
                    }
                } else if (delta < 0) {
                    var need = -delta;
                    var slack = next.map(function (width, index) {
                        return Math.max(0, width - minFor(index));
                    });
                    var slackTotal = sumWidths(slack);
                    if (slackTotal > 0) {
                        var cut = Math.min(need, slackTotal);
                        var usedCut = 0;
                        next.forEach(function (width, index) {
                            if (slack[index] <= 0) return;
                            var sub = Math.min(slack[index], Math.round(cut * (slack[index] / slackTotal)));
                            next[index] = width - sub;
                            usedCut += sub;
                        });
                        var remain = cut - usedCut;
                        for (var shrinkIndex = 0; shrinkIndex < next.length && remain > 0; shrinkIndex++) {
                            var canShrink = next[shrinkIndex] - minFor(shrinkIndex);
                            if (canShrink <= 0) continue;
                            var take = Math.min(canShrink, remain);
                            next[shrinkIndex] -= take;
                            remain -= take;
                        }
                    }
                }

                widths = next;
                applyWidths();
            };

            var measurePreferred = function () {
                cols.forEach(function (col) {
                    col.style.width = '';
                });
                table.style.tableLayout = 'auto';
                table.style.width = 'max-content';
                void table.offsetWidth;

                var measured = headers.map(function (th, index) {
                    if (isSelect(index)) return selectWidth;
                    var key = colKey(index);
                    var max = Math.ceil(th.getBoundingClientRect().width);
                    table.querySelectorAll('tbody tr').forEach(function (row) {
                        var cell = key ? row.querySelector('td[data-col="' + key + '"]') : row.children[index];
                        if (!cell || cell.colSpan > 1) return;
                        max = Math.max(max, Math.ceil(cell.getBoundingClientRect().width));
                    });
                    return Math.max(minFor(index), Math.min(maxFor(index), max + 12));
                });

                table.style.tableLayout = 'fixed';
                return measured;
            };

            var measureColumn = function (index) {
                var preferred = measurePreferred();
                return preferred[index] || minFor(index);
            };

            var refit = function (options) {
                options = options || {};
                if (isMobileLayout()) {
                    clearMobileLayout();
                    return;
                }
                measureActionsMinWidth();
                if (options.fromData || !userResized) {
                    fitToContainer(measurePreferred());
                    return;
                }
                fitToContainer(widths.length ? widths.slice() : measurePreferred());
            };

            window.callsRefitColumns = refit;

            var saved = loadSaved();
            if (isMobileLayout()) {
                clearMobileLayout();
            } else if (saved) {
                userResized = true;
                measureActionsMinWidth();
                fitToContainer(preferredFromSaved(saved));
            } else {
                measureActionsMinWidth();
                fitToContainer(measurePreferred());
            }

            if (document.fonts && typeof document.fonts.ready === 'object' && typeof document.fonts.ready.then === 'function') {
                document.fonts.ready.then(function () {
                    refit({ fromData: !userResized });
                });
            }

            if (typeof mobileQuery.addEventListener === 'function') {
                mobileQuery.addEventListener('change', function () {
                    refit({ fromData: !userResized });
                });
            }

            headers.forEach(function (header, index) {
                if (index >= cols.length - 1 || isSelect(index)) return;

                var handle = document.createElement('span');
                handle.className = 'calls-col-resizer';
                handle.title = 'Drag to resize. Double-click to fit content.';
                handle.setAttribute('role', 'separator');
                handle.setAttribute('aria-orientation', 'vertical');
                header.appendChild(handle);

                handle.addEventListener('pointerdown', function (event) {
                    if (event.button !== 0) return;
                    event.preventDefault();
                    event.stopPropagation();
                    handle.setPointerCapture(event.pointerId);
                    handle.classList.add('is-dragging');
                    document.body.classList.add('calls-col-resizing');

                    widths = headers.map(function (th) {
                        return th.getBoundingClientRect().width;
                    });
                    var startX = event.clientX;
                    var startLeft = widths[index];
                    var nextIndex = index + 1;
                    var startRight = widths[nextIndex];
                    var pairTotal = startLeft + startRight;

                    var onMove = function (moveEvent) {
                        var delta = moveEvent.clientX - startX;
                        if (rtl) delta = -delta;
                        var left = Math.max(minFor(index), Math.min(pairTotal - minFor(nextIndex), startLeft + delta));
                        widths[index] = left;
                        widths[nextIndex] = pairTotal - left;
                        applyWidths();
                    };

                    var onUp = function () {
                        handle.classList.remove('is-dragging');
                        document.body.classList.remove('calls-col-resizing');
                        handle.removeEventListener('pointermove', onMove);
                        handle.removeEventListener('pointerup', onUp);
                        handle.removeEventListener('pointercancel', onUp);
                        userResized = true;
                        saveWidths();
                    };

                    handle.addEventListener('pointermove', onMove);
                    handle.addEventListener('pointerup', onUp);
                    handle.addEventListener('pointercancel', onUp);
                });

                handle.addEventListener('dblclick', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    widths = headers.map(function (th) {
                        return th.getBoundingClientRect().width;
                    });
                    var nextIndex = index + 1;
                    var pairTotal = widths[index] + widths[nextIndex];
                    var fitted = measureColumn(index);
                    fitted = Math.max(minFor(index), Math.min(pairTotal - minFor(nextIndex), fitted));
                    widths[index] = fitted;
                    widths[nextIndex] = pairTotal - fitted;
                    applyWidths();
                    userResized = true;
                    saveWidths();
                });
            });

            if (scroller) {
                scroller.addEventListener('scroll', syncScrollEdge, { passive: true });
                if (typeof ResizeObserver === 'function') {
                    var lastObservedWidth = containerWidth();
                    var resizeObserver = new ResizeObserver(function () {
                        var currentWidth = containerWidth();
                        if (Math.abs(currentWidth - lastObservedWidth) <= 1) return;
                        lastObservedWidth = currentWidth;
                        refit({ fromData: !userResized });
                    });
                    resizeObserver.observe(scroller);
                }
            }

            window.addEventListener('resize', function () {
                refit({ fromData: !userResized });
            });
        })();

        (function () {
            ['restoreCallModal', 'forceDeleteCallModal'].forEach(function (id) {
                var modal = document.getElementById(id);
                if (!modal) return;
                modal.addEventListener('show.bs.modal', function (event) {
                    var button = event.relatedTarget;
                    if (!button) return;
                    var form = modal.querySelector('form');
                    if (!form) return;
                    form.action = button.getAttribute('data-action') || '';
                    form.dataset.submitting = '';
                    var submitBtn = form.querySelector('[type="submit"]');
                    if (submitBtn) {
                        submitBtn.disabled = false;
                    }
                    var text = modal.querySelector('[data-confirm-text]');
                    if (!text) return;
                    if (!text.getAttribute('data-base')) {
                        text.setAttribute('data-base', text.textContent);
                    }
                    var name = button.getAttribute('data-name') || '';
                    text.textContent = text.getAttribute('data-base') + (name ? ' (' + name + ')' : '');
                });
            });

            document.querySelectorAll('form[data-once-submit]').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    if (form.dataset.submitting === '1') {
                        event.preventDefault();
                        return;
                    }
                    form.dataset.submitting = '1';
                    var submitBtn = form.querySelector('[type="submit"]');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                    }
                });
            });
        })();

    </script>
@endpush
