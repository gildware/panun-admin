@unless(!empty($linkModalOnly))
@if($call->lead)
    @php
        $leadType = (string) ($call->lead->lead_type ?: 'unknown');
        $leadTypeLabel = \Modules\LeadManagement\Entities\Lead::leadTypes()[$leadType] ?? ucfirst($leadType);
    @endphp
    <a class="lead-chip lead-chip--{{ $leadType }}" href="{{ route('admin.lead.show', $call->lead_id) }}">
        <span class="lead-chip__id">#{{ $call->lead_id }}</span>
        <span class="lead-chip__type">{{ translate(str_replace(' ', '_', $leadTypeLabel)) }}</span>
    </a>
@else
    <span class="text-muted">—</span>
@endif
@endunless

@once
@if(empty($rowsOnly))
    <style>
        .calls-lead-line { display: inline-flex; align-items: center; gap: 0.4rem; max-width: 100%; }
        .party-pill { display: inline-flex; align-items: center; padding: 0.22rem 0.45rem; border-radius: 999px; font-size: 0.72rem; font-weight: 700; line-height: 1.2; white-space: nowrap; }
        .party-pill--provider { background: #e7f0ff; color: #1d4ed8; }
        .party-pill--customer { background: #e7f6ee; color: #0f7a3a; }
        .calls-link-lead-btn { padding: 0.42rem 0.95rem; font-size: 0.8125rem; font-weight: 600; border-radius: 8px; line-height: 1.2; }
        .calls-unmatch-btn { background-color: var(--bs-danger); color: #fff; border: 1px solid var(--bs-danger); border-radius: 8px; font-weight: 600; line-height: 1.2; padding: 0.42rem 0.95rem; font-size: 0.8125rem; }
        .calls-unmatch-btn:hover,
        .calls-unmatch-btn:focus { background-color: #bb2d3b; color: #fff; border-color: #bb2d3b; }
        .lead-chip { display: inline-flex; align-items: stretch; border-radius: 999px; overflow: hidden; text-decoration: none; border: 1px solid #e5e7eb; background: #fff; line-height: 1; }
        .lead-chip__id { padding: 0.28rem 0.4rem; color: #111827; font-size: 0.72rem; font-weight: 700; }
        .lead-chip__type { padding: 0.28rem 0.45rem; font-size: 0.68rem; font-weight: 700; }
        .lead-chip--unknown .lead-chip__type { background: #f1f3f5; color: #4b5563; }
        .lead-chip--customer .lead-chip__type { background: #e7f6ee; color: #0f7a3a; }
        .lead-chip--provider .lead-chip__type { background: #e7f0ff; color: #1d4ed8; }
        .lead-chip--invalid .lead-chip__type { background: #fdecea; color: #c62828; }
        .lead-chip--future_customer .lead-chip__type { background: #fff4e5; color: #b45309; }
        .lead-chip--future_provider .lead-chip__type { background: #eef2ff; color: #4338ca; }

        #call-link-lead-modal .modal-dialog {
            max-width: 620px;
            margin: 0.75rem auto;
        }
        #call-link-lead-modal .modal-content {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(26, 28, 56, 0.3);
        }
        #call-link-lead-modal .call-link-modal__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            border: 0;
            padding: 0.85rem 1.05rem;
            background: linear-gradient(135deg, #1d4e89 0%, #16324f 100%);
            color: #fff;
        }
        #call-link-lead-modal .call-link-modal__brand {
            display: flex;
            align-items: center;
            gap: 0.7rem;
        }
        #call-link-lead-modal .call-link-modal__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: rgba(255, 255, 255, 0.14);
        }
        #call-link-lead-modal .call-link-modal__icon .material-icons {
            font-size: 19px;
            color: #fff;
        }
        #call-link-lead-modal .modal-title {
            margin: 0;
            color: #fff;
            font-size: 1.02rem;
            font-weight: 700;
        }
        #call-link-lead-modal .call-link-modal__sub {
            margin: 0.1rem 0 0;
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.76rem;
        }
        #call-link-lead-modal .call-link-modal__close {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border: 0;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
            cursor: pointer;
            transition: background 0.15s ease;
        }
        #call-link-lead-modal .call-link-modal__close:hover {
            background: rgba(255, 255, 255, 0.24);
        }
        #call-link-lead-modal .call-link-modal__close .material-icons {
            font-size: 18px;
        }
        #call-link-lead-modal .modal-body {
            padding: 0.85rem 1rem 0.9rem;
            background: #f7f8fb;
        }
        #call-link-lead-modal .call-link-who {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.68rem 0.82rem;
            border-radius: 13px;
            background: #fff;
            border: 1px solid #e6e8ef;
        }
        #call-link-lead-modal .call-link-who__left {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            min-width: 0;
        }
        #call-link-lead-modal .call-link-who__avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #eef2ff;
            color: #1d4e89;
            flex-shrink: 0;
        }
        #call-link-lead-modal .call-link-who__avatar .material-icons {
            font-size: 19px;
        }
        #call-link-lead-modal .call-link-who__phone {
            font-size: 0.98rem;
            font-weight: 800;
            color: #1a1c38;
            line-height: 1.2;
        }
        #call-link-lead-modal .call-link-who__meta {
            margin-top: 0.12rem;
            font-size: 0.75rem;
            color: #6b7280;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #call-link-lead-modal .call-link-who__badge {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.55rem;
            border-radius: 999px;
            background: #f1f3f8;
            color: #4b5563;
            font-size: 0.71rem;
            font-weight: 700;
            white-space: nowrap;
            flex-shrink: 0;
        }
        #call-link-lead-modal .call-link-who__badge.is-found {
            background: #e7f6ee;
            color: #0f7a3a;
        }
        #call-link-lead-modal .call-link-tabs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.3rem;
            padding: 0.24rem;
            margin: 0.7rem 0 0.65rem;
            border-radius: 11px;
            background: #e9edf5;
            border: 0;
        }
        #call-link-lead-modal .call-link-tabs button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.38rem;
            border: 0;
            border-radius: 8px;
            background: transparent;
            padding: 0.44rem 0.75rem;
            font-size: 0.82rem;
            font-weight: 700;
            color: #4b5563;
            transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }
        #call-link-lead-modal .call-link-tabs button .material-icons {
            font-size: 16px;
        }
        #call-link-lead-modal .call-link-tabs button.is-active {
            background: #25274d;
            color: #fff;
            box-shadow: 0 2px 8px rgba(37, 39, 77, 0.2);
        }
        #call-link-lead-modal .call-link-tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 18px;
            padding: 0 0.35rem;
            border-radius: 999px;
            background: rgba(37, 39, 77, 0.1);
            color: #25274d;
            font-size: 0.68rem;
            font-weight: 800;
        }
        #call-link-lead-modal .call-link-tabs button.is-active .call-link-tab-count {
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
        }
        #call-link-lead-modal .call-link-search {
            position: relative;
        }
        #call-link-lead-modal .call-link-search .material-icons {
            position: absolute;
            left: 0.7rem;
            top: 50%;
            transform: translateY(-50%);
            font-size: 18px;
            color: #8b90a0;
            pointer-events: none;
        }
        #call-link-lead-modal .call-link-search .form-control {
            min-height: 39px;
            padding: 0.45rem 0.75rem 0.45rem 2.25rem;
            border-radius: 10px;
            border: 1px solid #d9dee8;
            background: #fff;
            font-size: 0.84rem;
        }
        #call-link-lead-modal .call-link-search .form-control:focus {
            border-color: #25274d;
            box-shadow: 0 0 0 3px rgba(37, 39, 77, 0.12);
        }
        #call-link-lead-modal .call-link-caption {
            margin: 0.62rem 0 0.38rem;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #7c8294;
        }
        #call-link-lead-modal .call-link-results {
            max-height: 300px;
            overflow: auto;
            padding-right: 2px;
        }
        #call-link-lead-modal .call-link-option {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            width: 100%;
            margin: 0 0 0.48rem;
            padding: 0.68rem 0.78rem;
            border: 1px solid #e4e7f0;
            border-radius: 12px;
            background: #fff;
            text-align: left;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
        }
        #call-link-lead-modal .call-link-option:hover,
        #call-link-lead-modal .call-link-option:focus {
            border-color: #1d4e89;
            background: #f9fbff;
            box-shadow: 0 4px 14px rgba(29, 78, 137, 0.09);
            outline: none;
        }
        #call-link-lead-modal .call-link-option__body {
            min-width: 0;
            flex: 1;
        }
        #call-link-lead-modal .call-link-option__head {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.36rem;
        }
        #call-link-lead-modal .call-link-option__id {
            display: inline-flex;
            align-items: center;
            padding: 0.1rem 0.42rem;
            border-radius: 6px;
            background: #eef2ff;
            color: #1d4e89;
            font-size: 0.72rem;
            font-weight: 800;
        }
        #call-link-lead-modal .call-link-option__main {
            font-size: 0.88rem;
            font-weight: 700;
            color: #1a1c38;
        }
        #call-link-lead-modal .call-link-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.12rem 0.46rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 700;
            background: #f1f3f5;
            color: #4b5563;
        }
        #call-link-lead-modal .call-link-badge--customer { background: #e7f6ee; color: #0f7a3a; }
        #call-link-lead-modal .call-link-badge--provider { background: #e7f0ff; color: #1d4ed8; }
        #call-link-lead-modal .call-link-badge--future_customer { background: #fff4e5; color: #b45309; }
        #call-link-lead-modal .call-link-badge--future_provider { background: #eef2ff; color: #4338ca; }
        #call-link-lead-modal .call-link-badge--invalid { background: #fdecea; color: #c62828; }
        #call-link-lead-modal .call-link-badge--temp-hot { background: #fdecea; color: #c62828; }
        #call-link-lead-modal .call-link-badge--temp-warm { background: #fff4e5; color: #b45309; }
        #call-link-lead-modal .call-link-badge--temp-cold { background: #e7f0ff; color: #1d4ed8; }
        #call-link-lead-modal .call-link-badge--guard-ok { background: #e7f6ee; color: #0f7a3a; }
        #call-link-lead-modal .call-link-badge--guard-info { background: #e7f0ff; color: #1d4ed8; }
        #call-link-lead-modal .call-link-badge--guard-warn { background: #fff4e5; color: #b45309; }
        #call-link-lead-modal .call-link-badge--guard-danger { background: #fdecea; color: #c62828; }
        #call-link-lead-modal .call-link-option.is-blocked {
            background: #fafafa;
            border-color: #eceef4;
            opacity: 0.78;
            cursor: not-allowed;
        }
        #call-link-lead-modal .call-link-option.is-blocked:hover,
        #call-link-lead-modal .call-link-option.is-blocked:focus {
            border-color: #eceef4;
            background: #fafafa;
            box-shadow: none;
        }
        #call-link-lead-modal .call-link-option__block-note {
            margin-top: 0.32rem;
            font-size: 0.73rem;
            font-weight: 600;
            color: #b91c1c;
            line-height: 1.35;
        }
        #call-link-lead-modal .call-link-option__go.is-confirm {
            background: #fff4e5;
            color: #b45309;
        }
        #call-link-lead-modal .call-link-option:hover .call-link-option__go.is-confirm,
        #call-link-lead-modal .call-link-option:focus .call-link-option__go.is-confirm {
            background: #b45309;
            color: #fff;
        }
        #call-link-lead-modal .call-link-caption-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin: 0.62rem 0 0.38rem;
        }
        #call-link-lead-modal .call-link-caption-row .call-link-caption {
            margin: 0;
        }
        #call-link-lead-modal .call-link-closed-toggle {
            display: inline-flex;
            align-items: center;
            gap: 0.32rem;
            margin: 0;
            font-size: 0.73rem;
            font-weight: 600;
            color: #5b6275;
            cursor: pointer;
            user-select: none;
        }
        #call-link-lead-modal .call-link-closed-toggle input {
            margin: 0;
        }
        #call-link-lead-modal .call-link-confirm {
            margin-top: 0.75rem;
            padding: 0.85rem 0.9rem;
            border-radius: 13px;
            background: #fff;
            border: 1px solid #e4e7f0;
        }
        #call-link-lead-modal .call-link-confirm[hidden] { display: none !important; }
        #call-link-lead-modal .call-link-confirm__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.65rem;
        }
        #call-link-lead-modal .call-link-confirm__title {
            font-size: 0.9rem;
            font-weight: 800;
            color: #1a1c38;
        }
        #call-link-lead-modal .call-link-confirm__back {
            display: inline-flex;
            align-items: center;
            gap: 0.2rem;
            border: 1px solid #d9dee8;
            border-radius: 8px;
            background: #fff;
            color: #374151;
            padding: 0.28rem 0.6rem;
            font-size: 0.75rem;
            font-weight: 700;
            cursor: pointer;
        }
        #call-link-lead-modal .call-link-confirm__back .material-icons {
            font-size: 15px;
        }
        #call-link-lead-modal .call-link-confirm__target {
            padding: 0.6rem 0.72rem;
            border-radius: 10px;
            background: #f7f8fb;
            border: 1px solid #e6e8ef;
            margin-bottom: 0.65rem;
        }
        #call-link-lead-modal .call-link-confirm__target-title {
            font-size: 0.86rem;
            font-weight: 700;
            color: #1a1c38;
        }
        #call-link-lead-modal .call-link-confirm__target-meta {
            margin-top: 0.22rem;
            font-size: 0.74rem;
            color: #4b5563;
            line-height: 1.4;
        }
        #call-link-lead-modal .call-link-confirm__warnings {
            margin-bottom: 0.65rem;
            padding: 0.55rem 0.7rem;
            border-radius: 10px;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            color: #9a3412;
            font-size: 0.77rem;
            font-weight: 600;
            line-height: 1.4;
        }
        #call-link-lead-modal .call-link-confirm__warnings[hidden] { display: none !important; }
        #call-link-lead-modal .call-link-confirm__warnings div + div {
            margin-top: 0.25rem;
        }
        #call-link-lead-modal .call-link-confirm__reasons {
            display: flex;
            flex-direction: column;
            gap: 0.38rem;
            margin-bottom: 0.65rem;
        }
        #call-link-lead-modal .call-link-confirm__reason {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.48rem 0.65rem;
            border: 1px solid #e2e6f0;
            border-radius: 9px;
            background: #fff;
            font-size: 0.8rem;
            font-weight: 600;
            color: #1f2937;
            cursor: pointer;
            margin: 0;
        }
        #call-link-lead-modal .call-link-confirm__reason:has(input:checked) {
            border-color: #1d4e89;
            background: #f5f8ff;
        }
        #call-link-lead-modal .call-link-confirm__alt {
            display: flex;
            align-items: center;
            gap: 0.42rem;
            margin: 0 0 0.7rem;
            padding: 0.44rem 0.62rem;
            border-radius: 8px;
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            font-size: 0.76rem;
            font-weight: 600;
            color: #0c4a6e;
            cursor: pointer;
        }
        #call-link-lead-modal .call-link-confirm__alt[hidden] { display: none !important; }
        #call-link-lead-modal .call-link-confirm__actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.5rem;
        }
        #call-link-lead-modal .call-link-option__grid {
            display: flex;
            flex-wrap: wrap;
            gap: 0.28rem 0.85rem;
            margin-top: 0.36rem;
        }
        #call-link-lead-modal .call-link-option__item {
            font-size: 0.74rem;
            color: #374151;
            line-height: 1.35;
        }
        #call-link-lead-modal .call-link-option__label {
            font-weight: 600;
            color: #8b90a0;
            margin-right: 0.22rem;
        }
        #call-link-lead-modal .call-link-option__remarks {
            margin-top: 0.32rem;
            padding-top: 0.28rem;
            border-top: 1px dashed #eceef4;
            font-size: 0.73rem;
            color: #6b7280;
            line-height: 1.35;
        }
        #call-link-lead-modal .call-link-option__go {
            display: inline-flex;
            align-items: center;
            gap: 0.2rem;
            flex-shrink: 0;
            padding: 0.36rem 0.72rem;
            border-radius: 8px;
            background: #eef2ff;
            color: #1d4e89;
            font-size: 0.76rem;
            font-weight: 700;
            transition: background 0.15s ease, color 0.15s ease;
        }
        #call-link-lead-modal .call-link-option__go .material-icons {
            font-size: 15px;
        }
        #call-link-lead-modal .call-link-option:hover .call-link-option__go,
        #call-link-lead-modal .call-link-option:focus .call-link-option__go {
            background: #25274d;
            color: #fff;
        }
        #call-link-lead-modal .call-link-empty {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            margin: 0;
            padding: 1.15rem 0.9rem;
            border-radius: 12px;
            border: 1px dashed #d7dbe6;
            background: #fff;
            font-size: 0.8rem;
            color: #6b7280;
            text-align: center;
        }
        #call-link-lead-modal .call-link-empty .material-icons {
            font-size: 18px;
            color: #9ca3af;
        }
        #call-link-lead-modal .call-link-create-lead {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            width: 100%;
            margin: 0;
            padding: 0.72rem 1rem;
            border-top: 1px solid #e6e8ef;
            background: #fff;
        }
        #call-link-lead-modal .call-link-create-lead[hidden] { display: none !important; }
        #call-link-lead-modal .call-link-create-lead__hint {
            margin: 0;
            font-size: 0.78rem;
            color: #6b7280;
        }
        #call-link-lead-modal .call-link-create-lead__btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.3rem;
            min-height: 36px;
            padding: 0.38rem 0.85rem;
            border: 1px solid #d5dae6;
            border-radius: 9px;
            background: #fff;
            color: #25274d;
            font-size: 0.8rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
            cursor: pointer;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        #call-link-lead-modal .call-link-create-lead__btn .material-icons {
            font-size: 16px;
        }
        #call-link-lead-modal .call-link-create-lead__btn:hover,
        #call-link-lead-modal .call-link-create-lead__btn:focus {
            border-color: #25274d;
            background: #f3f5fa;
            color: #1a1c38;
        }
        @media (max-width: 600px) {
            #call-link-lead-modal .call-link-who,
            #call-link-lead-modal .call-link-option,
            #call-link-lead-modal .call-link-create-lead {
                flex-direction: column;
                align-items: stretch;
            }
            #call-link-lead-modal .call-link-option__go,
            #call-link-lead-modal .call-link-create-lead__btn {
                justify-content: center;
                width: 100%;
            }
        }
    </style>
    <div class="modal fade" id="call-link-lead-modal" tabindex="-1" aria-hidden="true"
         data-lead-search-url="{{ route('admin.calls.lead-search') }}"
         data-booking-search-url="{{ route('admin.calls.booking-search') }}"
         data-token="{{ csrf_token() }}">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header call-link-modal__head">
                    <div class="call-link-modal__brand">
                        <span class="call-link-modal__icon" aria-hidden="true">
                            <span class="material-icons">link</span>
                        </span>
                        <div>
                            <h5 class="modal-title">{{ translate('Link_call') }}</h5>
                            <p class="call-link-modal__sub">{{ translate('Attach_this_call_to_an_open_lead_or_booking') }}</p>
                        </div>
                    </div>
                    <button type="button" class="call-link-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="call-link-who" class="call-link-who">
                        <div class="call-link-who__left">
                            <span class="call-link-who__avatar" aria-hidden="true">
                                <span class="material-icons">call</span>
                            </span>
                            <div>
                                <div id="call-link-phone" class="call-link-who__phone"></div>
                                <div id="call-link-name" class="call-link-who__meta"></div>
                            </div>
                        </div>
                        <span id="call-link-kind" class="call-link-who__badge"></span>
                    </div>
                    <div id="call-link-browse">
                        <div class="call-link-tabs" role="tablist">
                            <button type="button" class="is-active" data-call-link-tab="lead">
                                <span class="material-icons" aria-hidden="true">person</span>
                                <span>{{ translate('Lead') }}</span>
                                <span class="call-link-tab-count" id="call-link-lead-count">0</span>
                            </button>
                            <button type="button" data-call-link-tab="booking">
                                <span class="material-icons" aria-hidden="true">event_note</span>
                                <span>{{ translate('Booking') }}</span>
                                <span class="call-link-tab-count" id="call-link-booking-count">0</span>
                            </button>
                        </div>
                        <div data-call-link-panel="lead">
                            <div class="call-link-search">
                                <span class="material-icons" aria-hidden="true">search</span>
                                <input id="call-link-lead-q" type="search" class="form-control" placeholder="{{ translate('Name_phone_or_lead_id') }}" autocomplete="off">
                            </div>
                            <div class="call-link-caption-row">
                                <p class="call-link-caption" id="call-link-lead-caption">{{ translate('Open_leads') }}</p>
                                <label class="call-link-closed-toggle" for="call-link-lead-include-closed">
                                    <input type="checkbox" id="call-link-lead-include-closed">
                                    <span>Include closed</span>
                                </label>
                            </div>
                            <div id="call-link-lead-results" class="call-link-results"></div>
                        </div>
                        <div data-call-link-panel="booking" class="d-none">
                            <div class="call-link-search">
                                <span class="material-icons" aria-hidden="true">search</span>
                                <input id="call-link-booking-q" type="search" class="form-control" placeholder="{{ translate('Booking_number_customer_or_provider') }}" autocomplete="off">
                            </div>
                            <div class="call-link-caption-row">
                                <p class="call-link-caption" id="call-link-booking-caption">{{ translate('Open_bookings') }}</p>
                                <label class="call-link-closed-toggle" for="call-link-booking-include-closed">
                                    <input type="checkbox" id="call-link-booking-include-closed">
                                    <span>Include closed</span>
                                </label>
                            </div>
                            <div id="call-link-booking-results" class="call-link-results"></div>
                        </div>
                    </div>
                    <form id="call-link-confirm" class="call-link-confirm" method="post" hidden>
                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        <input type="hidden" name="confirmed" value="1">
                        <input type="hidden" id="call-link-confirm-target-input" name="lead_id" value="">
                        <div class="call-link-confirm__head">
                            <span class="call-link-confirm__title">Confirm link</span>
                            <button type="button" class="call-link-confirm__back" id="call-link-confirm-back">
                                <span class="material-icons" aria-hidden="true">arrow_back</span>
                                Back
                            </button>
                        </div>
                        <div class="call-link-confirm__target">
                            <div class="call-link-confirm__target-title" id="call-link-confirm-title"></div>
                            <div class="call-link-confirm__target-meta" id="call-link-confirm-meta"></div>
                        </div>
                        <div class="call-link-confirm__warnings" id="call-link-confirm-warnings" hidden></div>
                        <div class="call-link-confirm__reasons" id="call-link-confirm-reasons"></div>
                        <label class="call-link-confirm__alt" id="call-link-confirm-alt-wrap" for="call-link-confirm-save-alt" hidden>
                            <input type="checkbox" id="call-link-confirm-save-alt" name="save_alternate_phone" value="1">
                            <span>Save this number as alternate phone for future calls</span>
                        </label>
                        <div class="call-link-confirm__actions">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="call-link-confirm-cancel">Cancel</button>
                            <button type="submit" class="btn btn-sm btn--primary" id="call-link-confirm-submit" disabled>Confirm &amp; Link</button>
                        </div>
                    </form>
                </div>
                @can('lead_add')
                    <div class="call-link-create-lead" id="call-link-create-lead" hidden>
                        <p class="call-link-create-lead__hint">{{ translate('Cannot_find_lead_create_new') }}</p>
                        <button type="button" class="call-link-create-lead__btn" id="call-link-create-lead-btn">
                            <span class="material-icons" aria-hidden="true">person_add</span>
                            {{ translate('New_lead') }}
                        </button>
                    </div>
                @endcan
            </div>
        </div>
    </div>
    <script>
        window.bootCallLinkModal = function bootCallLinkModal() {
            var modal = document.getElementById('call-link-lead-modal');
            var leadInput = document.getElementById('call-link-lead-q');
            var leadResults = document.getElementById('call-link-lead-results');
            var bookingInput = document.getElementById('call-link-booking-q');
            var bookingResults = document.getElementById('call-link-booking-results');
            var kind = document.getElementById('call-link-kind');
            var name = document.getElementById('call-link-name');
            var phone = document.getElementById('call-link-phone');
            var leadCount = document.getElementById('call-link-lead-count');
            var bookingCount = document.getElementById('call-link-booking-count');
            if (!modal || !leadInput || !leadResults || !bookingInput || !bookingResults || modal.dataset.bound === '1') {
                return;
            }
            modal.dataset.bound = '1';
            if (modal.parentElement !== document.body) {
                document.body.appendChild(modal);
            }
            var leadAction = '';
            var bookingAction = '';
            var createLeadAction = '';
            var createLeadPhone = '';
            var currentCallId = '';
            var savedLeads = [];
            var savedBookings = [];
            var party = 'none';
            var partyName = '';
            var leadCaption = document.getElementById('call-link-lead-caption');
            var bookingCaption = document.getElementById('call-link-booking-caption');
            var createLeadWrap = document.getElementById('call-link-create-lead');
            var createLeadBtn = document.getElementById('call-link-create-lead-btn');
            var browseWrap = document.getElementById('call-link-browse');
            var confirmForm = document.getElementById('call-link-confirm');
            var confirmTargetInput = document.getElementById('call-link-confirm-target-input');
            var confirmTitle = document.getElementById('call-link-confirm-title');
            var confirmMeta = document.getElementById('call-link-confirm-meta');
            var confirmWarnings = document.getElementById('call-link-confirm-warnings');
            var confirmReasons = document.getElementById('call-link-confirm-reasons');
            var confirmAltWrap = document.getElementById('call-link-confirm-alt-wrap');
            var confirmSaveAlt = document.getElementById('call-link-confirm-save-alt');
            var confirmSubmit = document.getElementById('call-link-confirm-submit');
            var confirmBack = document.getElementById('call-link-confirm-back');
            var confirmCancel = document.getElementById('call-link-confirm-cancel');
            var leadIncludeClosed = document.getElementById('call-link-lead-include-closed');
            var bookingIncludeClosed = document.getElementById('call-link-booking-include-closed');
            var partyLabels = { provider: 'Provider', customer: 'Customer', lead: 'Lead' };
            var reasonLabels = {
                provider_for_customer: 'Called a provider / technician for this lead or booking',
                alternate_phone: 'Customer\'s alternate phone number',
                family_contact: 'Family member / on-site contact',
                closed_record: 'Yes, link this call to this closed record'
            };
            var typeLabelKey = @json(translate('Type')).toLowerCase();
            var tempLabelKey = @json(translate('Temperature')).toLowerCase();
            var statusLabelKey = @json(translate('Status')).toLowerCase();
            var remarksLabelKey = @json(translate('Remarks')).toLowerCase();
            var openLeadCaption = {
                provider: @json(translate('Open_leads_for_this_provider')),
                customer: @json(translate('Open_leads_for_this_customer')),
                lead: @json(translate('Open_leads_for_this_number')),
                none: @json(translate('Open_leads_for_this_number'))
            };
            var openBookingCaption = {
                provider: @json(translate('Open_bookings_for_this_provider')),
                customer: @json(translate('Open_bookings_for_this_customer')),
                lead: @json(translate('Open_bookings_for_this_number')),
                none: @json(translate('Open_bookings_for_this_number'))
            };

            function hiddenToken() {
                var token = document.createElement('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = modal.getAttribute('data-token') || '';
                return token;
            }

            function hideConfirmPanel() {
                if (confirmForm) {
                    confirmForm.hidden = true;
                }
                if (browseWrap) {
                    browseWrap.hidden = false;
                }
                if (createLeadWrap) {
                    createLeadWrap.hidden = createLeadAction === '';
                }
            }

            function updateConfirmState(guard) {
                if (!confirmForm || !confirmSubmit) {
                    return;
                }
                var allowed = (guard && Array.isArray(guard.allowed_reasons)) ? guard.allowed_reasons : [];
                var checked = confirmForm.querySelector('input[name="link_reason"]:checked');
                var selectedReason = checked ? checked.value : '';
                confirmSubmit.disabled = allowed.length > 0 && !selectedReason;

                var showAlt = Boolean(guard && guard.can_save_alternate && selectedReason === 'alternate_phone');
                if (confirmAltWrap) {
                    confirmAltWrap.hidden = !showAlt;
                }
                if (confirmSaveAlt && !showAlt) {
                    confirmSaveAlt.checked = false;
                }
            }

            function openConfirmPanel(action, field, item, isLead) {
                if (!confirmForm || !confirmTargetInput) {
                    return;
                }
                var guard = item.guard || {};
                confirmForm.action = action;
                confirmTargetInput.name = field;
                confirmTargetInput.value = item.id;

                if (confirmTitle) {
                    confirmTitle.textContent = (isLead ? 'Lead ' : 'Booking ') + (item.title || (isLead ? ('#' + item.id) : (item.readable_id || item.id)));
                }
                if (confirmMeta) {
                    var metaParts = [];
                    (item.details || []).forEach(function (line) {
                        if (!line || !line.value) return;
                        var key = String(line.label || '').toLowerCase();
                        if (key === remarksLabelKey) return;
                        metaParts.push(line.label + ': ' + line.value);
                    });
                    confirmMeta.textContent = metaParts.join(' · ');
                }
                if (confirmWarnings) {
                    confirmWarnings.textContent = '';
                    var warns = Array.isArray(guard.warnings) ? guard.warnings : [];
                    if (warns.length > 0) {
                        warns.forEach(function (w) {
                            var row = document.createElement('div');
                            row.textContent = w;
                            confirmWarnings.appendChild(row);
                        });
                        confirmWarnings.hidden = false;
                    } else {
                        confirmWarnings.hidden = true;
                    }
                }
                if (confirmReasons) {
                    confirmReasons.textContent = '';
                    var allowed = Array.isArray(guard.allowed_reasons) ? guard.allowed_reasons : [];
                    var defaultReason = guard.default_reason || (allowed.length === 1 ? allowed[0] : '');
                    allowed.forEach(function (reasonKey) {
                        var lbl = document.createElement('label');
                        lbl.className = 'call-link-confirm__reason';
                        var radio = document.createElement('input');
                        radio.type = 'radio';
                        radio.name = 'link_reason';
                        radio.value = reasonKey;
                        if (reasonKey === defaultReason) {
                            radio.checked = true;
                        }
                        radio.addEventListener('change', function () {
                            updateConfirmState(guard);
                        });
                        lbl.appendChild(radio);
                        lbl.appendChild(document.createTextNode(reasonLabels[reasonKey] || reasonKey));
                        confirmReasons.appendChild(lbl);
                    });
                }
                if (confirmSaveAlt) {
                    confirmSaveAlt.checked = false;
                }
                updateConfirmState(guard);

                if (browseWrap) {
                    browseWrap.hidden = true;
                }
                if (createLeadWrap) {
                    createLeadWrap.hidden = true;
                }
                confirmForm.hidden = false;
            }

            if (confirmBack) {
                confirmBack.addEventListener('click', hideConfirmPanel);
            }
            if (confirmCancel) {
                confirmCancel.addEventListener('click', hideConfirmPanel);
            }

            function selectTab(selected) {
                modal.querySelectorAll('[data-call-link-tab]').forEach(function (item) {
                    item.classList.toggle('is-active', item.getAttribute('data-call-link-tab') === selected);
                });
                modal.querySelectorAll('[data-call-link-panel]').forEach(function (panel) {
                    panel.classList.toggle('d-none', panel.getAttribute('data-call-link-panel') !== selected);
                });
            }

            function makeBadge(text, extraClass) {
                var badge = document.createElement('span');
                badge.className = 'call-link-badge' + (extraClass ? (' ' + extraClass) : '');
                badge.textContent = text;
                return badge;
            }

            function optionForm(action, field, item, isLead) {
                var guard = item.guard || null;
                var guardStatus = guard ? guard.status : 'direct';
                var isBlocked = guardStatus === 'blocked';
                var needsConfirm = guardStatus === 'confirm';

                var form = document.createElement('form');
                form.method = 'post';
                form.action = action;
                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = field;
                hidden.value = item.id;

                var button = document.createElement('button');
                button.type = (isBlocked || needsConfirm) ? 'button' : 'submit';
                button.className = 'call-link-option' + (isBlocked ? ' is-blocked' : '');
                if (isBlocked) {
                    button.disabled = true;
                } else if (needsConfirm) {
                    button.addEventListener('click', function () {
                        openConfirmPanel(action, field, item, isLead);
                    });
                }

                var body = document.createElement('span');
                body.className = 'call-link-option__body d-block';

                var head = document.createElement('span');
                head.className = 'call-link-option__head';

                var idPill = document.createElement('span');
                idPill.className = 'call-link-option__id';
                idPill.textContent = isLead ? ('#' + item.id) : (item.readable_id || item.id);
                head.appendChild(idPill);

                var main = document.createElement('span');
                main.className = 'call-link-option__main';
                main.textContent = isLead
                    ? (item.name || (item.title || '').replace(/^#\d+\s*/, '') || 'Unknown')
                    : (item.status || item.title || '');
                head.appendChild(main);

                if (isLead && item.lead_type_label) {
                    head.appendChild(makeBadge(item.lead_type_label, 'call-link-badge--' + (item.lead_type || 'unknown')));
                }
                if (isLead && item.temperature) {
                    var tKey = String(item.temperature).toLowerCase();
                    var tCls = tKey.indexOf('hot') !== -1 ? 'call-link-badge--temp-hot'
                        : (tKey.indexOf('warm') !== -1 ? 'call-link-badge--temp-warm' : 'call-link-badge--temp-cold');
                    head.appendChild(makeBadge(item.temperature, tCls));
                }
                if (guard && guard.badge) {
                    var tone = guard.badge_tone || 'info';
                    head.appendChild(makeBadge(guard.badge, 'call-link-badge--guard-' + tone));
                }

                body.appendChild(head);

                var grid = document.createElement('span');
                grid.className = 'call-link-option__grid';
                var remarksText = '';

                (item.details || []).forEach(function (line) {
                    if (!line || !line.value) return;
                    var key = String(line.label || '').toLowerCase();
                    if (isLead && (key === typeLabelKey || key === tempLabelKey)) return;
                    if (!isLead && key === statusLabelKey) return;
                    if (key === remarksLabelKey) {
                        remarksText = line.value;
                        return;
                    }
                    var cell = document.createElement('span');
                    cell.className = 'call-link-option__item';
                    var label = document.createElement('span');
                    label.className = 'call-link-option__label';
                    label.textContent = (line.label || '') + ':';
                    cell.appendChild(label);
                    cell.appendChild(document.createTextNode(line.value));
                    grid.appendChild(cell);
                });

                if (grid.childNodes.length > 0) {
                    body.appendChild(grid);
                }

                if (remarksText) {
                    var rem = document.createElement('span');
                    rem.className = 'call-link-option__remarks d-block';
                    rem.textContent = remarksText;
                    body.appendChild(rem);
                }

                if (isBlocked && guard && guard.block_reason) {
                    var blk = document.createElement('span');
                    blk.className = 'call-link-option__block-note d-block';
                    blk.textContent = guard.block_reason;
                    body.appendChild(blk);
                }

                button.appendChild(body);

                if (!isBlocked) {
                    var go = document.createElement('span');
                    go.className = 'call-link-option__go' + (needsConfirm ? ' is-confirm' : '');
                    go.textContent = needsConfirm ? 'Review' : 'Link';
                    var arrow = document.createElement('span');
                    arrow.className = 'material-icons';
                    arrow.setAttribute('aria-hidden', 'true');
                    arrow.textContent = 'arrow_forward';
                    go.appendChild(arrow);
                    button.appendChild(go);
                }

                form.appendChild(hiddenToken());
                form.appendChild(hidden);
                form.appendChild(button);
                return form;
            }

            function emptyNote(target, message, iconName) {
                target.textContent = '';
                var note = document.createElement('p');
                note.className = 'call-link-empty';
                if (iconName) {
                    var ic = document.createElement('span');
                    ic.className = 'material-icons';
                    ic.setAttribute('aria-hidden', 'true');
                    ic.textContent = iconName;
                    note.appendChild(ic);
                }
                note.appendChild(document.createTextNode(message));
                target.appendChild(note);
            }

            function showLeads(leads) {
                leadResults.textContent = '';
                if (!leads.length) {
                    emptyNote(leadResults, 'No open lead for this number. Search above or create a new lead.', 'search_off');
                    return;
                }
                leads.forEach(function (lead) {
                    leadResults.appendChild(optionForm(leadAction, 'lead_id', lead, true));
                });
            }

            function showBookings(bookings) {
                bookingResults.textContent = '';
                if (!bookings.length) {
                    emptyNote(bookingResults, 'No open booking for this number.', 'event_busy');
                    return;
                }
                bookings.forEach(function (booking) {
                    bookingResults.appendChild(optionForm(bookingAction, 'booking_id', booking, false));
                });
            }

            function showOpenCaptions() {
                if (leadCaption) {
                    leadCaption.textContent = openLeadCaption[party] || openLeadCaption.none;
                }
                if (bookingCaption) {
                    bookingCaption.textContent = openBookingCaption[party] || openBookingCaption.none;
                }
            }

            function updateWhoSummary(leadsTotal, bookingsTotal) {
                if (!kind) return;
                var total = leadsTotal + bookingsTotal;
                if (total > 0) {
                    var parts = [];
                    if (leadsTotal > 0) parts.push(leadsTotal + ' open ' + (leadsTotal === 1 ? 'lead' : 'leads'));
                    if (bookingsTotal > 0) parts.push(bookingsTotal + ' open ' + (bookingsTotal === 1 ? 'booking' : 'bookings'));
                    kind.textContent = parts.join(' · ');
                    kind.classList.add('is-found');
                    if (name && party === 'none') {
                        name.textContent = 'Select a matching record below or search another';
                    }
                } else {
                    kind.textContent = partyLabels[party] || 'No direct match';
                    kind.classList.remove('is-found');
                    if (name && party === 'none') {
                        name.textContent = 'Search existing records or create a new lead';
                    }
                }
            }

            modal.addEventListener('hidden.bs.modal', hideConfirmPanel);

            modal.addEventListener('show.bs.modal', function (event) {
                var trigger = event.relatedTarget;
                leadAction = trigger ? (trigger.getAttribute('data-lead-action') || '') : '';
                bookingAction = trigger ? (trigger.getAttribute('data-booking-action') || '') : '';
                createLeadAction = trigger ? (trigger.getAttribute('data-create-lead-action') || '') : '';
                createLeadPhone = trigger ? (trigger.getAttribute('data-create-lead-phone') || trigger.getAttribute('data-phone') || '') : '';
                var optionsUrl = trigger ? (trigger.getAttribute('data-options-url') || '') : '';
                currentCallId = trigger ? (trigger.getAttribute('data-call-id') || '') : '';
                if (!currentCallId && optionsUrl) {
                    var m = optionsUrl.match(/\/calls\/(\d+)\/link-options/);
                    if (m) {
                        currentCallId = m[1];
                    }
                }
                hideConfirmPanel();
                if (leadIncludeClosed) leadIncludeClosed.checked = false;
                if (bookingIncludeClosed) bookingIncludeClosed.checked = false;
                leadInput.value = '';
                bookingInput.value = '';
                savedLeads = [];
                savedBookings = [];
                if (leadCount) leadCount.textContent = '…';
                if (bookingCount) bookingCount.textContent = '…';
                emptyNote(leadResults, 'Looking up leads…', 'hourglass_empty');
                emptyNote(bookingResults, 'Looking up bookings…', 'hourglass_empty');

                var initialTab = trigger ? (trigger.getAttribute('data-initial-tab') || 'lead') : 'lead';
                selectTab(initialTab === 'booking' ? 'booking' : 'lead');

                party = trigger ? (trigger.getAttribute('data-party') || 'none') : 'none';
                partyName = trigger ? (trigger.getAttribute('data-party-name') || '') : '';
                showOpenCaptions();
                if (phone) {
                    phone.textContent = trigger ? (trigger.getAttribute('data-phone') || '—') : '—';
                }
                if (name) {
                    name.textContent = party === 'none'
                        ? 'Checking open leads and bookings…'
                        : ((partyLabels[party] || 'Contact') + ': ' + partyName);
                }
                if (kind) {
                    kind.textContent = partyLabels[party] || 'Checking…';
                    kind.classList.remove('is-found');
                }
                if (optionsUrl === '') {
                    return;
                }
                fetch(optionsUrl, { headers: { 'Accept': 'application/json' } })
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        savedLeads = data.leads || [];
                        savedBookings = data.bookings || [];
                        if (leadCount) leadCount.textContent = String(savedLeads.length);
                        if (bookingCount) bookingCount.textContent = String(savedBookings.length);
                        updateWhoSummary(savedLeads.length, savedBookings.length);
                        if (leadInput.value.trim() === '') {
                            showLeads(savedLeads);
                        }
                        if (bookingInput.value.trim() === '') {
                            showBookings(savedBookings);
                        }
                    })
                    .catch(function () {
                        if (leadCount) leadCount.textContent = '0';
                        if (bookingCount) bookingCount.textContent = '0';
                        emptyNote(leadResults, 'Could not load existing leads.', 'error_outline');
                        emptyNote(bookingResults, 'Could not load existing bookings.', 'error_outline');
                    });
            });

            if (createLeadBtn) {
                createLeadBtn.addEventListener('click', function () {
                    if (!createLeadAction) {
                        return;
                    }
                    if ((document.body.classList.contains('call-wrapup-open') || document.body.classList.contains('call-wrapup-lock'))
                        && typeof window.submitWrapupAsyncLinkForm === 'function') {
                        var wrapupLeadForm = document.createElement('form');
                        wrapupLeadForm.method = 'post';
                        wrapupLeadForm.action = createLeadAction;
                        wrapupLeadForm.appendChild(hiddenToken());
                        window.submitWrapupAsyncLinkForm(wrapupLeadForm, createLeadBtn);
                        return;
                    }
                    var createModal = document.getElementById('call-create-lead-modal');
                    var createForm = document.getElementById('call-create-lead-form');
                    if (createModal && createForm && window.bootstrap) {
                        createForm.action = createLeadAction;
                        var createPhone = document.getElementById('call-create-lead-phone');
                        if (createPhone) {
                            createPhone.textContent = createLeadPhone || '';
                        }
                        var linkInstance = bootstrap.Modal.getInstance(modal) || bootstrap.Modal.getOrCreateInstance(modal);
                        var openCreate = function () {
                            bootstrap.Modal.getOrCreateInstance(createModal).show();
                        };
                        modal.addEventListener('hidden.bs.modal', openCreate, { once: true });
                        linkInstance.hide();
                        return;
                    }
                    var fallbackForm = document.createElement('form');
                    fallbackForm.method = 'post';
                    fallbackForm.action = createLeadAction;
                    fallbackForm.appendChild(hiddenToken());
                    if (document.body.classList.contains('call-wrapup-lock') && typeof window.submitWrapupAsyncLinkForm === 'function') {
                        window.submitWrapupAsyncLinkForm(fallbackForm, createLeadBtn);
                        return;
                    }
                    document.body.appendChild(fallbackForm);
                    fallbackForm.submit();
                });
            }

            modal.querySelectorAll('[data-call-link-tab]').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    selectTab(tab.getAttribute('data-call-link-tab'));
                });
            });

            function shouldSearch(query) {
                if (/^\d+$/.test(query)) {
                    return query.length >= 1;
                }
                return query.length >= 2;
            }

            function watchSearch(input, includeClosedCheckbox, results, urlName, listName, actionField) {
                var timer = null;
                var requestId = 0;
                function runSearch() {
                    clearTimeout(timer);
                    var query = input.value.trim().replace(/^#/, '');
                    if (!shouldSearch(query)) {
                        showOpenCaptions();
                        if (actionField === 'lead') {
                            showLeads(savedLeads);
                        } else {
                            showBookings(savedBookings);
                        }
                        return;
                    }
                    if (actionField === 'lead' && leadCaption) {
                        leadCaption.textContent = @json(translate('Search_results'));
                    }
                    if (actionField !== 'lead' && bookingCaption) {
                        bookingCaption.textContent = @json(translate('Search_results'));
                    }
                    var current = ++requestId;
                    var params = 'q=' + encodeURIComponent(query);
                    if (currentCallId) {
                        params += '&call_id=' + encodeURIComponent(currentCallId);
                    }
                    if (includeClosedCheckbox && includeClosedCheckbox.checked) {
                        params += '&include_closed=1';
                    }
                    timer = setTimeout(function () {
                        fetch(modal.getAttribute(urlName) + '?' + params, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                        }).then(function (response) {
                            if (!response.ok) {
                                throw new Error('search failed');
                            }
                            return response.json();
                        }).then(function (data) {
                            if (current !== requestId) return;
                            var items = data[listName] || [];
                            if (!items.length) {
                                emptyNote(results, 'No matches found.', 'search_off');
                                return;
                            }
                            if (listName === 'leads') {
                                showLeads(items);
                            } else {
                                showBookings(items);
                            }
                        }).catch(function () {
                            if (current !== requestId) return;
                            emptyNote(results, 'Could not search.', 'error_outline');
                        });
                    }, 300);
                }
                input.addEventListener('input', runSearch);
                input.addEventListener('change', runSearch);
                if (includeClosedCheckbox) {
                    includeClosedCheckbox.addEventListener('change', runSearch);
                }
            }

            watchSearch(leadInput, leadIncludeClosed, leadResults, 'data-lead-search-url', 'leads', 'lead');
            watchSearch(bookingInput, bookingIncludeClosed, bookingResults, 'data-booking-search-url', 'bookings', 'booking');
        }
        bootCallLinkModal();
        if (!window.__callLinkModalEvents) {
            window.__callLinkModalEvents = true;
            document.addEventListener('turbo:load', bootCallLinkModal);
            document.addEventListener('turbo:frame-load', bootCallLinkModal);
        }
    </script>
@endif
@endonce
