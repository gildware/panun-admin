@extends('adminmodule::layouts.new-master')

@section('title', translate('Call_details'))

@push('css_or_js')
    <style>
        .call-show-compact { font-size: 0.78rem; color: #0f172a; }
        .call-show-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem 0.75rem;
            padding: 0.55rem 0.85rem;
            margin-bottom: 0.65rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .call-show-header__left {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.4rem 0.5rem;
            min-width: 0;
        }
        .call-show-header__title {
            margin: 0;
            font-size: 0.96rem;
            font-weight: 700;
            line-height: 1.2;
            color: #0f172a;
        }
        .call-show-header__id {
            font-size: 0.76rem;
            font-weight: 600;
            color: #64748b;
            background: #f1f5f9;
            padding: 0.1rem 0.42rem;
            border-radius: 6px;
        }
        .call-show-header__phone {
            font-size: 0.86rem;
            font-weight: 700;
            color: #1d4ed8;
            letter-spacing: 0.01em;
        }
        .call-show-header__actions {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.32rem;
        }
        .call-show-header__actions form { display: inline-flex; margin: 0; }
        .call-show-compact .call-act-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.22rem;
            height: 28px;
            padding: 0 0.6rem;
            font-size: 0.72rem;
            font-weight: 600;
            line-height: 1;
            border-radius: 6px;
            white-space: nowrap;
        }
        .call-show-compact .call-act-btn--icon { width: 28px; padding: 0; }
        .call-show-compact .call-act-btn .material-icons { font-size: 15px; line-height: 1; }
        .call-show-compact .call-revert-btn {
            border-color: #fcd34d;
            color: #92400e;
            background: #fffbeb;
        }
        .call-show-compact .call-revert-btn:hover,
        .call-show-compact .call-revert-btn:focus {
            border-color: #f59e0b;
            color: #78350f;
            background: #fef3c7;
        }

        .call-show-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.18rem;
            padding: 0.16rem 0.5rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }
        .call-show-pill .material-icons { font-size: 13px; line-height: 1; }
        .call-show-pill--in { background: #dcfce7; color: #166534; }
        .call-show-pill--out { background: #dbeafe; color: #1e40af; }
        .call-show-pill--answered { background: #dcfce7; color: #166534; }
        .call-show-pill--missed { background: #fee2e2; color: #b91c1c; }
        .call-show-pill--unanswered,
        .call-show-pill--other { background: #fef3c7; color: #92400e; }
        .call-show-pill--unknown { background: #f1f5f9; color: #475569; }
        .call-show-pill--wrapped { background: #dcfce7; color: #166534; }
        .call-show-pill--status-warn { background: #fef3c7; color: #92400e; }
        .call-show-pill--status-ok { background: #dcfce7; color: #166534; }
        .call-show-pill--not_relevant { background: #f1f5f9; color: #475569; }
        .call-show-pill--pending { background: #fef3c7; color: #92400e; }
        .call-show-pill--not_required { background: #f1f5f9; color: #64748b; font-weight: 600; }

        .call-show-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .call-show-card__head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.4rem 0.65rem;
            padding: 0.48rem 0.8rem;
            background: linear-gradient(180deg, #fafcff 0%, #f4f7fb 100%);
            border-bottom: 1px solid #e2e8f0;
        }
        .call-show-card__title {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            margin: 0;
            font-size: 0.8rem;
            font-weight: 700;
            color: #0f172a;
        }
        .call-show-card__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 6px;
            flex: 0 0 22px;
        }
        .call-show-card__icon .material-icons { font-size: 14px; line-height: 1; }
        .call-show-card__icon--details { background: #dbeafe; color: #1d4ed8; }
        .call-show-card__icon--wrapup { background: #dcfce7; color: #15803d; }
        .call-show-card__icon--recording { background: #e0e7ff; color: #4338ca; }
        .call-show-card__icon--summary { background: #fef3c7; color: #b45309; }
        .call-show-card__icon--contact { background: #fce7f3; color: #be185d; }
        .call-show-card__icon--history { background: #e2e8f0; color: #334155; }
        .call-show-card__head-meta {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem 0.5rem;
            font-size: 0.72rem;
            color: #64748b;
        }
        .call-show-card__body { padding: 0.65rem 0.8rem; }

        /* Separate Details Card — compact alternating rows */
        .call-details-table {
            width: 100%;
            margin: 0;
            border-collapse: collapse;
            font-size: 0.76rem;
        }
        .call-details-table tr:nth-child(odd) { background-color: #ffffff; }
        .call-details-table tr:nth-child(even) { background-color: #f6f8fc; }
        .call-details-table th,
        .call-details-table td {
            padding: 0.36rem 0.7rem;
            border-bottom: 1px solid #edf2f7;
            vertical-align: middle;
            line-height: 1.3;
        }
        .call-details-table tr:last-child th,
        .call-details-table tr:last-child td { border-bottom: 0; }
        .call-details-table th {
            width: 16%;
            font-size: 0.67rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            white-space: nowrap;
        }
        .call-details-table td {
            width: 34%;
            font-weight: 500;
            color: #0f172a;
            word-break: break-word;
        }
        .call-details-table td + th { border-left: 1px solid #edf2f7; }
        .call-details-table code {
            font-size: 0.7rem;
            color: #334155;
            background: #f1f5f9;
            padding: 0.08rem 0.35rem;
            border-radius: 4px;
        }
        @media (max-width: 767px) {
            .call-details-table,
            .call-details-table tbody,
            .call-details-table tr { display: block; width: 100%; }
            .call-details-table tr {
                display: grid;
                grid-template-columns: 112px minmax(0, 1fr);
                border-bottom: 1px solid #edf2f7;
            }
            .call-details-table th,
            .call-details-table td {
                width: auto;
                border-bottom: 0;
                border-left: 0 !important;
                padding: 0.28rem 0.6rem;
            }
        }

        /* Separate Wrap-up Box & Full-Width Remarks */
        .call-wrapup-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.45rem 1.25rem;
            font-size: 0.75rem;
        }
        .call-wrapup-meta__item {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .call-wrapup-meta__label {
            font-size: 0.66rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
        }
        .call-remarks-box {
            display: block;
            width: 100%;
            margin-top: 0.5rem;
            padding: 0.5rem 0.7rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #2563eb;
            border-radius: 6px;
        }
        .call-remarks-box--muted { border-left-color: #64748b; }
        .call-remarks-box--warn { background: #fffbeb; border-color: #fde68a; border-left-color: #d97706; }
        .call-remarks-box--wa { background: #f0fdf4; border-color: #bbf7d0; border-left-color: #16a34a; }
        .call-remarks-box--danger { background: #fef2f2; border-color: #fecaca; border-left-color: #dc2626; }
        .call-remarks-box__label {
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            margin-bottom: 0.18rem;
        }
        .call-remarks-box__text {
            font-size: 0.77rem;
            color: #0f172a;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-word;
        }

        /* Contact marks alternating strips */
        .call-contact-row {
            padding: 0.55rem 0.8rem;
            border-bottom: 1px solid #edf2f7;
        }
        .call-contact-row:nth-child(odd) { background: #ffffff; }
        .call-contact-row:nth-child(even) { background: #f6f8fc; }
        .call-contact-row:last-child { border-bottom: 0; }

        .call-summary-text {
            font-size: 0.76rem;
            line-height: 1.45;
            color: #1e293b;
            white-space: pre-wrap;
            margin: 0;
        }
        .call-summary-insights {
            margin: 0.45rem 0 0;
            padding-left: 1.1rem;
            font-size: 0.74rem;
            color: #334155;
            line-height: 1.4;
        }
        .call-summary-insights li + li { margin-top: 0.18rem; }

        /* Separate Change History Card — alternating row color + full-width remarks */
        .call-history-table {
            width: 100%;
            font-size: 0.75rem;
            margin-bottom: 0;
            border-collapse: collapse;
        }
        .call-history-table thead th {
            padding: 0.4rem 0.7rem;
            font-size: 0.66rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #475569;
            background: #eef2f7;
            border-bottom: 1px solid #dbe2ec;
            white-space: nowrap;
        }
        .call-history-table tbody td {
            padding: 0.4rem 0.7rem;
            vertical-align: middle;
            line-height: 1.35;
            border-top: 0;
            border-bottom: 1px solid #e6ebf2;
        }
        .call-history-table tbody tr.call-hist-entry--odd > td { background-color: #ffffff; }
        .call-history-table tbody tr.call-hist-entry--even > td { background-color: #f3f6fb; }
        .call-history-table tbody tr.call-hist-has-notes > td {
            border-bottom: 0;
            padding-bottom: 0.25rem;
        }
        .call-history-table tbody tr.call-hist-notes-row > td {
            padding-top: 0;
            padding-bottom: 0.48rem;
            border-bottom: 1px solid #e6ebf2;
        }
        .call-history-table tbody tr:last-child > td { border-bottom: 0; }
        .call-history-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.16rem 0.5rem;
            border-radius: 999px;
            font-size: 0.67rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }
        .call-history-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.2rem 0.65rem;
            margin-top: 0.15rem;
            font-size: 0.71rem;
            color: #64748b;
        }
        .call-hist-full-remarks {
            display: block;
            width: 100%;
            padding: 0.36rem 0.6rem;
            background: rgba(255, 255, 255, 0.85);
            border: 1px solid #dde5f0;
            border-left: 3px solid #3b82f6;
            border-radius: 6px;
            font-size: 0.74rem;
            color: #1e293b;
            line-height: 1.4;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .call-hist-full-remarks + .call-hist-full-remarks { margin-top: 0.28rem; }
        .call-hist-full-remarks__label {
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            margin-right: 0.4rem;
        }
        .call-deleted-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.5rem 0.8rem;
            margin-bottom: 0.65rem;
            border-radius: 8px;
            font-size: 0.76rem;
        }
    </style>
@endpush

@section('content')
    @php
        $outcome = $call->outcome ?: 'unknown';
        if ($outcome === 'missed' && $call->direction === 'OUTBOUND') {
            $outcome = 'unanswered';
        }
        $wrapupStatus = $call->wrapupStatus();
        $isWrapped = $call->isWrappedUp();
        $currentUserId = auth()->id() ? (string) auth()->id() : '';
        $canWrapCall = ! $call->trashed()
            && ! $isWrapped
            && (is_super_admin() || $call->employee_user_id === null || (string) $call->employee_user_id === $currentUserId);
        $canEditWrapup = ! $call->trashed()
            && $wrapupStatus === 'wrapped'
            && (is_super_admin()
                || $call->employee_user_id === null
                || (string) $call->employee_user_id === $currentUserId
                || auth()->user()?->can('lead_update'));
        $canRevertNotRelevant = ! $call->trashed() && $wrapupStatus === 'not_relevant';
        $wrappedByUser = $call->wrapupCompletedByUser;
        $wrappedByName = trim((string) (($wrappedByUser->first_name ?? '').' '.($wrappedByUser->last_name ?? '')));
        if ($wrappedByName === '' && $wrappedByUser) {
            $wrappedByName = (string) ($wrappedByUser->email ?: $wrappedByUser->phone);
        }
        $wrapupText = $wrapupStatus === 'not_relevant'
            ? trim((string) ($call->wrapup_skip_reason ?: ''))
            : trim((string) ($call->wrapup_remarks ?: ''));
        $wrapupPillClass = in_array($wrapupStatus, ['wrapped', 'not_relevant', 'pending'], true)
            ? $wrapupStatus
            : 'not_required';
        $hasWhatsappInfo = !empty($call->wrapup_whatsapp_status) && $call->wrapup_whatsapp_status !== 'not_applicable';
        $waBadgeStyle = match ($call->wrapup_whatsapp_status) {
            'sent', 'already_sent' => 'background:#dcfce7;color:#166534;',
            'failed' => 'background:#fee2e2;color:#b91c1c;',
            default => 'background:#fef3c7;color:#92400e;',
        };
        $waBadgeLabel = match ($call->wrapup_whatsapp_status) {
            'sent' => 'WhatsApp sent',
            'already_sent' => 'WhatsApp already sent',
            'failed' => 'WhatsApp failed',
            'skipped' => 'WhatsApp skipped',
            default => ucfirst((string) $call->wrapup_whatsapp_status),
        };
        $historyCount = isset($callHistory) ? $callHistory->count() : 0;
    @endphp
    <div class="main-content">
        <div class="container-fluid call-show-compact">
            <div class="call-show-header">
                <div class="call-show-header__left">
                    <h2 class="call-show-header__title">{{ translate('Call_details') }}</h2>
                    <span class="call-show-header__id">#{{ $call->id }}</span>
                    @if($call->customer_phone)
                        <span class="call-show-header__phone">{{ $call->customer_phone }}</span>
                    @endif
                    @if($call->direction === 'INBOUND')
                        <span class="call-show-pill call-show-pill--in"><span class="material-icons" aria-hidden="true">call_received</span>{{ translate('Inbound') }}</span>
                    @elseif($call->direction === 'OUTBOUND')
                        <span class="call-show-pill call-show-pill--out"><span class="material-icons" aria-hidden="true">call_made</span>{{ translate('Outbound') }}</span>
                    @else
                        <span class="call-show-pill call-show-pill--unknown">{{ $call->directionLabel() }}</span>
                    @endif
                    <span class="call-show-pill call-show-pill--{{ $outcome }}">{{ $call->outcomeLabel() }}</span>
                    <span class="call-show-pill call-show-pill--{{ $wrapupPillClass }}" @if($wrapupPillClass === 'not_required') title="{{ translate('Wrap_up_not_required_for_this_call') }}" @endif>
                        @if($wrapupStatus === 'wrapped')
                            {{ translate('Wrapped') }}
                        @elseif($wrapupStatus === 'not_relevant')
                            {{ translate('Not_relevant') }}
                        @elseif($wrapupStatus === 'pending')
                            {{ translate('Pending') }}
                        @else
                            {{ translate('Not_required') }}
                        @endif
                    </span>
                    @php $headerCallStatusMeta = $wrapupStatus === 'wrapped' ? $call->wrapupCallStatusMeta() : null; @endphp
                    @if($call->relationLoaded('panelAudit') && $call->panelAudit)
                        @php
                            $showAuditMeta = \Modules\AdminModule\Entities\SuperfoneCallPanelAudit::statusMeta($call->panelAudit->audit_status);
                            $showAuditStyle = match ($showAuditMeta['tone']) {
                                'ok' => 'background:#ecfdf5;color:#059669;border:1px solid #a7f3d0',
                                'bad' => 'background:#fef2f2;color:#dc2626;border:1px solid #fecaca',
                                'info' => 'background:#f0f9ff;color:#0284c7;border:1px solid #bae6fd',
                                default => 'background:#fffbeb;color:#d97706;border:1px solid #fde68a',
                            };
                            $auditTimelineUrl = $call->employee_user_id
                                ? route('admin.staff-activity.timeline', ['user' => $call->employee_user_id, 'date' => ($call->started_at ?? $call->created_at)->copy()->timezone('Asia/Kolkata')->toDateString()])
                                : null;
                        @endphp
                        @if($auditTimelineUrl)
                            <a href="{{ $auditTimelineUrl }}" style="text-decoration:none;display:inline-flex;align-items:center;gap:4px;font-size:11.5px;font-weight:700;padding:2px 9px;border-radius:99px;{{ $showAuditStyle }}"
                               title="Panel status during call: {{ $call->panelAudit->presence_during_call }}{{ $call->panelAudit->matched_surface ? ' · Surface: '.$call->panelAudit->matched_surface : '' }}">
                                Panel: {{ $showAuditMeta['label'] }}
                            </a>
                        @else
                            <span style="display:inline-flex;align-items:center;gap:4px;font-size:11.5px;font-weight:700;padding:2px 9px;border-radius:99px;{{ $showAuditStyle }}">
                                Panel: {{ $showAuditMeta['label'] }}
                            </span>
                        @endif
                    @endif
                    @if($headerCallStatusMeta)
                        <span class="call-show-pill call-show-pill--status-{{ $headerCallStatusMeta['tone'] }}">
                            <span class="material-icons" aria-hidden="true">{{ $headerCallStatusMeta['icon'] }}</span>
                            {{ $headerCallStatusMeta['label'] }}
                        </span>
                    @endif
                </div>

                <div class="call-show-header__actions">
                    @if(! $call->trashed())
                        @if($canWrapCall)
                            <button type="button"
                                    class="btn btn--primary call-act-btn"
                                    data-call-wrapup-modal="{{ route('admin.calls.wrap-up.modal', $call) }}"
                                    data-call-wrapup-id="{{ $call->id }}">
                                {{ translate('Wrap_call') }}
                            </button>
                        @endif
                        @if($canEditWrapup)
                            <button type="button"
                                    class="btn btn-outline-secondary call-act-btn"
                                    data-call-wrapup-modal="{{ route('admin.calls.wrap-up.modal', $call) }}"
                                    data-call-wrapup-id="{{ $call->id }}">
                                {{ translate('Edit_wrap_up') }}
                            </button>
                        @endif
                        @if($canRevertNotRelevant)
                            <button type="button"
                                    class="btn btn-outline-secondary call-act-btn call-revert-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#call-revert-wrapup-modal">
                                {{ translate('Revert_not_relevant') }}
                            </button>
                        @endif
                        @if($call->lead || $call->booking)
                            <form method="post" action="{{ route('admin.calls.unmatch', $call) }}" data-confirm-message="{{ translate('Unmatch_this_call') }}">
                                @csrf
                                <button type="submit" class="btn btn--danger call-act-btn">{{ translate('Unmatch') }}</button>
                            </form>
                        @endif
                        @can('lead_add')
                            @if(strlen((string) ($call->customer_phone_digits ?: '')) >= 8 && ! $call->provider_id)
                                <button type="button"
                                        class="btn btn-outline-secondary call-act-btn"
                                        data-bs-toggle="modal"
                                        data-bs-target="#call-create-lead-modal">
                                    {{ translate('New_lead') }}
                                </button>
                            @endif
                        @endcan
                        @if(is_super_admin())
                            <button type="button"
                                    class="btn btn-outline-danger call-act-btn call-act-btn--icon"
                                    data-bs-toggle="modal"
                                    data-bs-target="#call-delete-modal"
                                    title="{{ translate('Delete') }}"
                                    aria-label="{{ translate('Delete') }}">
                                <span class="material-icons" aria-hidden="true">delete</span>
                            </button>
                        @endif
                    @endif
                    <a href="{{ $call->trashed() ? route('admin.calls.index', ['status' => 'deleted']) : route('admin.calls.index') }}" class="btn btn-outline-secondary call-act-btn">
                        <span class="material-icons" aria-hidden="true">arrow_back</span>
                        {{ $call->trashed() ? translate('Back_to_deleted_calls') : translate('Back') }}
                    </a>
                </div>
            </div>

            @if($call->trashed())
                @php
                    $deletedByUser = $call->deletedByUser;
                    $deletedByName = trim((string) (($deletedByUser->first_name ?? '').' '.($deletedByUser->last_name ?? '')));
                    if ($deletedByName === '' && $deletedByUser) {
                        $deletedByName = (string) ($deletedByUser->email ?: $deletedByUser->phone);
                    }
                @endphp
                <div class="alert alert-warning call-deleted-banner">
                    <div>
                        <span class="fw-semibold">{{ translate('This_call_is_deleted') }}</span>
                        <span class="text-muted ms-1">
                            · {{ translate('Deleted_by') }}: {{ $deletedByName !== '' ? $deletedByName : '—' }}
                            · {{ translate('Deleted_at') }}: {{ optional($call->deleted_at)->format('d M Y H:i') }}
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted small">{{ translate('Restore_to_edit_this_call') }}</span>
                        @if(is_super_admin())
                            <form method="post" action="{{ route('admin.calls.deleted.restore', $call->id) }}" data-turbo="false" class="m-0">
                                @csrf
                                <button type="submit" class="btn btn-success call-act-btn">{{ translate('Restore') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Row 1: Separate Call Details Box + Recording / AI Summary --}}
            <div class="row g-2">
                <div class="col-lg-7">
                    <div class="card call-show-card h-100">
                        <div class="call-show-card__head">
                            <h3 class="call-show-card__title">
                                <span class="call-show-card__icon call-show-card__icon--details">
                                    <span class="material-icons" aria-hidden="true">call</span>
                                </span>
                                {{ translate('Call_details') }}
                            </h3>
                            <div class="call-show-card__head-meta">
                                <span>{{ $call->formatIst('started_at') }}</span>
                                <span>·</span>
                                <span class="fw-semibold text-dark">{{ $call->durationLabel() }}</span>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <table class="call-details-table">
                                <tbody>
                                    <tr>
                                        <th>{{ translate('Time') }}</th>
                                        <td>{{ $call->formatIst('started_at') }}</td>
                                        <th>{{ translate('Duration') }}</th>
                                        <td>{{ $call->durationLabel() }}</td>
                                    </tr>
                                    <tr>
                                        <th>{{ translate('Phone') }}</th>
                                        <td class="fw-semibold">{{ $call->customer_phone ?: '—' }}</td>
                                        <th>{{ translate('Superfone_number') }}</th>
                                        <td>{{ $call->superfone_number ?: '—' }}</td>
                                    </tr>
                                    <tr>
                                        <th>{{ translate('Employee') }}</th>
                                        <td>
                                            {{ $call->staff_name ?: '—' }}
                                            @if($call->staff_phone)
                                                <span class="text-muted">· {{ $call->staff_phone }}</span>
                                            @endif
                                        </td>
                                        <th>{{ translate('Result') }}</th>
                                        <td>
                                            {{ $call->outcomeLabel() }}
                                            @if($call->disposition)
                                                <span class="text-muted">({{ $call->disposition }})</span>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>{{ translate('Answered_at') }}</th>
                                        <td>{{ $call->formatIst('answered_at') }}</td>
                                        <th>{{ translate('Ended_at') }}</th>
                                        <td>{{ $call->formatIst('ended_at') }}</td>
                                    </tr>
                                    <tr>
                                        <th>{{ translate('Lead') }}</th>
                                        <td>
                                            @include('leadmanagement::admin.calls._lead_cell', [
                                                'call' => $call,
                                                'openBookings' => $bookingChoices ?? collect(),
                                            ])
                                        </td>
                                        <th>{{ translate('Booking') }}</th>
                                        <td>
                                            @if($call->booking)
                                                <a href="{{ route('admin.booking.details', [$call->booking_id, 'web_page' => 'details']) }}" class="fw-semibold">
                                                    {{ $call->booking->readable_id ?: $call->booking_id }}
                                                </a>
                                                <span class="text-muted">· {{ ucfirst(str_replace('_', ' ', (string) $call->booking->booking_status)) }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>{{ translate('Call_id') }}</th>
                                        <td colspan="3"><code>{{ $call->cdr_uuid }}</code></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5 d-flex flex-column gap-2">
                    <div class="card call-show-card">
                        <div class="call-show-card__head">
                            <h3 class="call-show-card__title">
                                <span class="call-show-card__icon call-show-card__icon--recording">
                                    <span class="material-icons" aria-hidden="true">mic</span>
                                </span>
                                {{ translate('Recording') }}
                            </h3>
                        </div>
                        <div class="card-body call-show-card__body">
                            @if($call->hasRecording())
                                <audio controls preload="metadata" class="w-100" style="height: 36px;" src="{{ route('admin.calls.recording', $call) }}">
                                    <source src="{{ route('admin.calls.recording', $call) }}" type="{{ $call->recording_mime ?: 'audio/mpeg' }}">
                                </audio>
                            @elseif($call->recording_url)
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <span class="text-muted" style="font-size:0.74rem;">{{ $call->recording_error ?: translate('Recording_is_not_saved_yet') }}</span>
                                    <form method="post" action="{{ route('admin.calls.recording.download', $call) }}" class="m-0">
                                        @csrf
                                        <button type="submit" class="btn btn--primary call-act-btn">{{ translate('Download_recording') }}</button>
                                    </form>
                                </div>
                            @else
                                <p class="text-muted mb-0" style="font-size:0.74rem;">{{ translate('No_recording') }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="card call-show-card flex-grow-1">
                        <div class="call-show-card__head">
                            <h3 class="call-show-card__title">
                                <span class="call-show-card__icon call-show-card__icon--summary">
                                    <span class="material-icons" aria-hidden="true">auto_awesome</span>
                                </span>
                                {{ translate('AI_summary') }}
                            </h3>
                        </div>
                        <div class="card-body call-show-card__body">
                            @if($call->summary_text)
                                <p class="call-summary-text">{{ $call->summary_text }}</p>
                            @else
                                <p class="text-muted mb-0" style="font-size:0.74rem;">{{ translate('No_summary_yet') }}</p>
                            @endif
                            @if(is_array($call->summary_insights) && $call->summary_insights !== [])
                                <ul class="call-summary-insights">
                                    @foreach($call->summary_insights as $insight)
                                        <li>{{ is_scalar($insight) ? $insight : json_encode($insight) }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- Row 2: Separate Wrap-up Box (Full-Width Remarks) --}}
            <div class="card call-show-card mt-2" id="call-wrapup-card">
                <div class="call-show-card__head">
                    <h3 class="call-show-card__title">
                        <span class="call-show-card__icon call-show-card__icon--wrapup">
                            <span class="material-icons" aria-hidden="true">assignment_turned_in</span>
                        </span>
                        {{ translate('Wrap_up') }}
                        <span class="call-show-pill call-show-pill--{{ $wrapupPillClass }}" @if($wrapupPillClass === 'not_required') title="{{ translate('Wrap_up_not_required_for_this_call') }}" @endif>
                            @if($wrapupStatus === 'wrapped')
                                {{ translate('Wrapped') }}
                            @elseif($wrapupStatus === 'not_relevant')
                                {{ translate('Not_relevant') }}
                            @elseif($wrapupStatus === 'pending')
                                {{ translate('Pending') }}
                            @else
                                {{ translate('Not_required') }}
                            @endif
                        </span>
                        @if(!empty($headerCallStatusMeta))
                            <span class="call-show-pill call-show-pill--status-{{ $headerCallStatusMeta['tone'] }}">
                                <span class="material-icons" aria-hidden="true">{{ $headerCallStatusMeta['icon'] }}</span>
                                {{ $headerCallStatusMeta['label'] }}
                            </span>
                        @endif
                    </h3>
                    <div class="call-show-card__head-meta">
                        @if($isWrapped)
                            @if($wrappedByName !== '')
                                <span><strong class="text-dark">{{ $wrappedByName }}</strong></span>
                            @endif
                            @if($call->wrapup_completed_at)
                                <span>· {{ $call->wrapup_completed_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                            @endif
                        @endif
                        @if($hasWhatsappInfo)
                            <span class="call-history-badge" style="{{ $waBadgeStyle }}">{{ $waBadgeLabel }}</span>
                            @if($call->wrapup_whatsapp_sent_at)
                                <span>{{ $call->wrapup_whatsapp_sent_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                            @endif
                        @endif
                    </div>
                </div>
                <div class="card-body call-show-card__body">
                    @if($wrapupText !== '')
                        <div class="call-remarks-box {{ $wrapupStatus === 'not_relevant' ? 'call-remarks-box--muted' : '' }} mt-0">
                            <div class="call-remarks-box__label">
                                {{ $wrapupStatus === 'not_relevant' ? translate('Marked_not_relevant_reason') : translate('Remarks') }}
                            </div>
                            <div class="call-remarks-box__text">{{ $wrapupText }}</div>
                        </div>
                    @elseif(! $call->wrapup_reverted_at && ! $hasWhatsappInfo)
                        <p class="text-muted mb-0" style="font-size: 0.75rem;">
                            @if($wrapupStatus === 'pending')
                                {{ translate('This_call_is_not_finished_until_it_is_linked_and_updated') }}
                            @elseif($wrapupPillClass === 'not_required')
                                {{ translate('Wrap_up_not_required_for_this_call') }}
                            @else
                                —
                            @endif
                        </p>
                    @endif

                    @if($call->wrapup_reverted_at)
                        @php
                            $revertedByUser = $call->wrapupRevertedByUser;
                            $revertedByName = trim((string) (($revertedByUser->first_name ?? '').' '.($revertedByUser->last_name ?? '')));
                            if ($revertedByName === '' && $revertedByUser) {
                                $revertedByName = (string) ($revertedByUser->email ?: $revertedByUser->phone);
                            }
                        @endphp
                        <div class="call-remarks-box call-remarks-box--warn {{ $wrapupText === '' ? 'mt-0' : '' }}">
                            <div class="call-remarks-box__label">
                                {{ translate('Reverted_from_not_relevant') }}
                                @if($revertedByName !== '') · {{ $revertedByName }}@endif
                                · {{ $call->wrapup_reverted_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
                            </div>
                            @if(filled($call->wrapup_revert_reason))
                                <div class="call-remarks-box__text">{{ $call->wrapup_revert_reason }}</div>
                            @endif
                        </div>
                    @endif

                    @if($hasWhatsappInfo)
                        @if(!empty($call->wrapup_whatsapp_body))
                            <div class="call-remarks-box call-remarks-box--wa {{ $wrapupText === '' && ! $call->wrapup_reverted_at ? 'mt-0' : '' }}">
                                <div class="call-remarks-box__label">{{ $waBadgeLabel }}</div>
                                <div class="call-remarks-box__text">{{ $call->wrapup_whatsapp_body }}</div>
                            </div>
                        @elseif(!empty($call->wrapup_whatsapp_skip_reason))
                            <div class="call-remarks-box call-remarks-box--warn {{ $wrapupText === '' && ! $call->wrapup_reverted_at ? 'mt-0' : '' }}">
                                <div class="call-remarks-box__label">{{ $waBadgeLabel }}</div>
                                <div class="call-remarks-box__text">{{ $call->wrapup_whatsapp_skip_reason }}</div>
                            </div>
                        @endif
                        @if(!empty($call->wrapup_whatsapp_error))
                            <div class="call-remarks-box call-remarks-box--danger">
                                <div class="call-remarks-box__label">{{ $waBadgeLabel }}</div>
                                <div class="call-remarks-box__text text-danger">{{ $call->wrapup_whatsapp_error }}</div>
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            {{-- Optional Row 2b: Separate Marked Contacted Box --}}
            @if(isset($contactMarks) && $contactMarks->isNotEmpty())
                <div class="card call-show-card mt-2" id="call-contact-marks-card">
                    <div class="call-show-card__head">
                        <h3 class="call-show-card__title">
                            <span class="call-show-card__icon call-show-card__icon--contact">
                                <span class="material-icons" aria-hidden="true">phone_callback</span>
                            </span>
                            {{ translate('Marked_contacted') }}
                            <span class="badge rounded-pill bg-white text-dark border" style="font-size:0.66rem;">{{ $contactMarks->count() }}</span>
                        </h3>
                    </div>
                    <div class="card-body p-0">
                        @foreach($contactMarks as $cm)
                            @php
                                $cmActor = $cm->actorName();
                                $cmWhen = $cm->formattedContactedAt();
                                $cmBadgeStyle = match ($cm->channel) {
                                    'not_picked' => 'background:#fef3c7;color:#92400e;',
                                    'chat' => 'background:#dbeafe;color:#1e40af;',
                                    default => 'background:#dcfce7;color:#166534;',
                                };
                            @endphp
                            <div class="call-contact-row">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="call-history-badge" style="{{ $cmBadgeStyle }}">{{ $cm->channelLabel() }}</span>
                                        @if($cmActor !== '')
                                            <span class="fw-semibold text-dark" style="font-size:0.74rem;">{{ $cmActor }}</span>
                                        @endif
                                        @if((int) $cm->superfone_call_id !== (int) $call->id)
                                            <a href="{{ route('admin.calls.show', $cm->superfone_call_id) }}" style="font-size:0.72rem;">{{ translate('Via_related_call') }} #{{ $cm->superfone_call_id }}</a>
                                        @endif
                                    </div>
                                    @if($cmWhen !== '')
                                        <span class="text-muted" style="font-size:0.72rem;">{{ $cmWhen }}</span>
                                    @endif
                                </div>
                                @if(filled($cm->remarks))
                                    <div class="call-remarks-box call-remarks-box--muted">
                                        <div class="call-remarks-box__label">{{ translate('Remarks') }}</div>
                                        <div class="call-remarks-box__text">{{ trim((string) $cm->remarks) }}</div>
                                    </div>
                                @endif
                                @if($cm->hasAttachment())
                                    @php $cmAttachmentUrl = route('admin.calls.contact.attachment', $cm); @endphp
                                    <div class="mt-2">
                                        @if($cm->isAudioAttachment())
                                            <audio controls preload="metadata" class="w-100" style="height: 32px;" src="{{ $cmAttachmentUrl }}"></audio>
                                        @elseif($cm->isImageAttachment())
                                            <a href="{{ $cmAttachmentUrl }}" target="_blank" rel="noopener" class="d-inline-block">
                                                <img src="{{ $cmAttachmentUrl }}" alt="{{ $cm->attachment_original_name ?: translate('Attachment') }}" class="rounded border" style="max-height: 96px; max-width: 100%;">
                                            </a>
                                        @else
                                            <a href="{{ $cmAttachmentUrl }}" target="_blank" rel="noopener" style="font-size:0.72rem;">
                                                {{ $cm->attachment_original_name ?: translate('View_attachment') }}
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Row 3: Separate Change History Box (Alternating Row Colors + Full-Width Remarks) --}}
            <div class="card call-show-card mt-2" id="call-change-history-card">
                <div class="call-show-card__head">
                    <h3 class="call-show-card__title">
                        <span class="call-show-card__icon call-show-card__icon--history">
                            <span class="material-icons" aria-hidden="true">history</span>
                        </span>
                        {{ translate('Change_History') }}
                        <span class="badge rounded-pill bg-white text-dark border" style="font-size:0.66rem;">{{ $historyCount }}</span>
                    </h3>
                </div>
                <div class="card-body p-0">
                    @if(isset($callHistory) && $callHistory->isNotEmpty())
                        <div class="table-responsive">
                            <table class="call-history-table">
                                <thead>
                                    <tr>
                                        <th style="width: 150px;">{{ translate('Time') }}</th>
                                        <th style="width: 145px;">{{ translate('By') }}</th>
                                        <th style="width: 150px;">{{ translate('Action') }}</th>
                                        <th>{{ translate('Details') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($callHistory as $entry)
                                        @php
                                            $d = is_array($entry['details'] ?? null) ? $entry['details'] : [];
                                            $entryContact = $entry['contact'] ?? null;
                                            $rowStripeClass = $loop->even ? 'call-hist-entry--even' : 'call-hist-entry--odd';
                                            $hasInlineMeta = (!empty($d['from']) && !empty($d['to']) && $d['from'] !== $d['to'])
                                                || (!empty($d['from']) && empty($d['to']))
                                                || !empty($d['call_status'])
                                                || !empty($d['link_reason'])
                                                || !empty($d['whatsapp_status'])
                                                || !empty($d['wrapup_reset'])
                                                || ($entryContact && $entryContact->hasAttachment())
                                                || !empty($d['attachment']);
                                            $hasFullNotes = !empty($d['remarks']) || !empty($d['reason']) || !empty($d['previous_reason']);
                                        @endphp
                                        <tr class="{{ $rowStripeClass }} {{ $hasFullNotes ? 'call-hist-has-notes' : '' }}">
                                            <td class="text-nowrap text-muted">{{ $entry['when'] }}</td>
                                            <td class="fw-semibold text-dark">{{ $entry['actor'] }}</td>
                                            <td class="text-nowrap">
                                                <span class="call-history-badge" style="{{ $entry['badge_style'] }}">{{ $entry['action_label'] }}</span>
                                            </td>
                                            <td>
                                                <div class="fw-medium text-dark">{{ $entry['summary'] }}</div>
                                                @if($hasInlineMeta)
                                                    <div class="call-history-meta">
                                                        @if(!empty($d['from']) && !empty($d['to']) && $d['from'] !== $d['to'])
                                                            <span>{{ $d['from'] }} → {{ $d['to'] }}</span>
                                                        @elseif(!empty($d['from']) && empty($d['to']))
                                                            <span>{{ translate('Previous') }}: {{ $d['from'] }}</span>
                                                        @endif
                                                        @if(!empty($d['call_status']))
                                                            <span>Call status: {{ $d['call_status'] }}</span>
                                                        @endif
                                                        @if(!empty($d['link_reason']))
                                                            <span>{{ translate('Link_reason') }}: {{ ucfirst(str_replace('_', ' ', (string) $d['link_reason'])) }}</span>
                                                        @endif
                                                        @if(!empty($d['whatsapp_status']))
                                                            <span>WhatsApp: {{ ucfirst(str_replace('_', ' ', (string) $d['whatsapp_status'])) }}</span>
                                                        @endif
                                                        @if(!empty($d['wrapup_reset']))
                                                            <span>{{ translate('Wrap_up_reset_to_pending') }}</span>
                                                        @endif
                                                        @if($entryContact && $entryContact->hasAttachment())
                                                            @php $histAttUrl = route('admin.calls.contact.attachment', $entryContact); @endphp
                                                            <a href="{{ $histAttUrl }}" target="_blank" rel="noopener">
                                                                {{ $entryContact->attachment_original_name ?: translate('View_attachment') }}
                                                            </a>
                                                        @elseif(!empty($d['attachment']))
                                                            <span>{{ translate('Attachment') }}: {{ $d['attachment'] }}</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                        @if($hasFullNotes)
                                            <tr class="{{ $rowStripeClass }} call-hist-notes-row">
                                                <td colspan="4">
                                                    @if(!empty($d['remarks']))
                                                        <div class="call-hist-full-remarks"><span class="call-hist-full-remarks__label">{{ translate('Remarks') }}:</span>{{ $d['remarks'] }}</div>
                                                    @endif
                                                    @if(!empty($d['reason']))
                                                        <div class="call-hist-full-remarks"><span class="call-hist-full-remarks__label">{{ translate('Reason') }}:</span>{{ $d['reason'] }}</div>
                                                    @endif
                                                    @if(!empty($d['previous_reason']))
                                                        <div class="call-hist-full-remarks"><span class="call-hist-full-remarks__label">{{ translate('Marked_not_relevant_reason') }}:</span>{{ $d['previous_reason'] }}</div>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endif
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-muted mb-0" style="padding: 0.65rem 0.8rem; font-size: 0.74rem;">{{ translate('No_call_history_yet') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @can('lead_add')
        @if(strlen((string) ($call->customer_phone_digits ?: '')) >= 8 && ! $call->provider_id)
            <div class="modal fade" id="call-create-lead-modal" tabindex="-1" aria-labelledby="call-create-lead-modal-title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="post" id="call-create-lead-form" action="{{ route('admin.calls.create-lead', $call) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="call-create-lead-modal-title">{{ translate('New_lead') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                            </div>
                            <div class="modal-body">
                                <p class="mb-2">{{ translate('Create_new_lead_from_this_call_confirm') }}</p>
                                <p id="call-create-lead-phone" class="fw-bold mb-0">{{ $call->customer_phone }}</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                <button type="submit" class="btn btn--primary">{{ translate('Confirm') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan

    @if($canRevertNotRelevant)
        <div class="modal fade" id="call-revert-wrapup-modal" tabindex="-1" aria-labelledby="call-revert-wrapup-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="post" id="call-revert-wrapup-form" action="{{ route('admin.calls.wrap-up.revert', $call) }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="call-revert-wrapup-modal-title">{{ translate('Revert_not_relevant') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted mb-2">
                                {{ $call->customer_phone ?: ($call->cdr_uuid ?: ('#'.$call->id)) }} · {{ $call->formatIst('started_at') }}
                            </p>
                            @if(filled($call->wrapup_skip_reason))
                                <div class="alert alert-light border py-2 px-3 small mb-3">
                                    <span class="text-muted">{{ translate('Marked_not_relevant_reason') }}:</span>
                                    <span class="fw-medium">{{ trim((string) $call->wrapup_skip_reason) }}</span>
                                </div>
                            @endif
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
    @endif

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
                        <p class="text-center fs-12 fw-medium text-muted mb-1">
                            {{ $call->customer_phone ?: ($call->cdr_uuid ?: ('#'.$call->id)) }} · {{ $call->formatIst('started_at') }}
                        </p>
                        <p class="text-center fs-12 text-muted mb-0">{{ translate('Call_will_move_to_deleted_calls') }}</p>
                        <form method="post" action="{{ route('admin.calls.destroy', $call) }}">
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
    @endif
@endsection

@push('script')
    <script>
        window.addEventListener('call-wrapup:updated', function () {
            window.location.reload();
        });

        (function () {
            var modalEl = document.getElementById('call-revert-wrapup-modal');
            var reasonInput = document.getElementById('call-revert-reason');
            if (!modalEl) return;

            modalEl.addEventListener('shown.bs.modal', function () {
                if (reasonInput) {
                    reasonInput.focus();
                }
            });

            @if($errors->has('revert_reason'))
            if (window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            @endif
        })();
    </script>
@endpush
