@extends('adminmodule::layouts.master')

@section('title', translate('provider_details') . ' - ' . translate('Payment'))

@push('css_or_js')
    <style>
        .pk-pay-panel {
            display: flex;
            flex-direction: column;
            min-height: 100%;
            border: 1px solid rgba(0, 0, 0, .09);
            border-radius: .5rem;
            background: #fff;
        }
        .pk-pay-panel__head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .5rem;
            padding: .45rem .875rem;
            font-size: .75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: #4b5563;
            background: #f8fafc;
            border-bottom: 1px solid rgba(0, 0, 0, .07);
            border-radius: calc(.5rem - 1px) calc(.5rem - 1px) 0 0;
        }
        .pk-pay-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .75rem;
            padding: .425rem .875rem;
            font-size: .8125rem;
            line-height: 1.35;
        }
        .pk-pay-row + .pk-pay-row { border-top: 1px dashed rgba(0, 0, 0, .07); }
        .pk-pay-row__label {
            flex: 1 1 auto;
            min-width: 0;
            color: #4b5563;
            overflow-wrap: break-word;
        }
        .pk-pay-row__value {
            flex-shrink: 0;
            text-align: end;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            color: #111827;
        }
        .pk-pay-row--sub { padding-top: .2rem; padding-bottom: .2rem; border-top-style: dotted !important; }
        .pk-pay-row--sub .pk-pay-row__label { padding-inline-start: .75rem; font-size: .75rem; color: #6b7280; }
        .pk-pay-row--sub .pk-pay-row__value { font-weight: 500; font-size: .75rem; color: #4b5563; }
        .pk-pay-row--total {
            margin-top: auto;
            background: rgba(13, 110, 253, .04);
            border-top: 1px solid rgba(0, 0, 0, .08) !important;
            border-radius: 0 0 calc(.5rem - 1px) calc(.5rem - 1px);
        }
        .pk-pay-row--total .pk-pay-row__label { color: #111827; font-weight: 600; }
        .pk-pay-row__value.text-primary { color: var(--bs-primary, #0d6efd) !important; }
        .pk-pay-row__value.text-success,
        .pk-pay-hero__value.text-success { color: var(--bs-success, #198754) !important; }
        .pk-pay-row__value.text-danger,
        .pk-pay-hero__value.text-danger { color: var(--bs-danger, #dc3545) !important; }
        .pk-pay-row__value.text-warning { color: #d97706 !important; }
        .pk-pay-row__value.text-info { color: #0891b2 !important; }
        .pk-pay-hero {
            padding: .55rem .875rem;
            background: rgba(13, 110, 253, .025);
            border-bottom: 1px solid rgba(0, 0, 0, .07);
        }
        .pk-pay-hero .pk-pay-row__label { color: #111827; font-weight: 600; font-size: .875rem; }
        .pk-pay-hero__value {
            flex-shrink: 0;
            font-size: 1.125rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            color: #111827;
        }
        .pk-pay-dot {
            display: inline-block;
            width: .5rem;
            height: .5rem;
            border-radius: 50%;
            vertical-align: middle;
            margin-inline-end: .375rem;
        }
        .pk-pay-steps {
            flex: 1 1 auto;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .pk-pay-step {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .pk-pay-step:first-child .pk-pay-row--total { border-bottom-right-radius: 0; }
        .pk-pay-step + .pk-pay-step { border-inline-start: 1px solid rgba(0, 0, 0, .07); }
        .pk-pay-step + .pk-pay-step .pk-pay-row--total { border-bottom-left-radius: 0; }
        @media (max-width: 767.98px) {
            .pk-pay-steps { grid-template-columns: minmax(0, 1fr); }
            .pk-pay-step:first-child .pk-pay-row--total { border-radius: 0; }
            .pk-pay-step + .pk-pay-step { border-inline-start: 0; border-top: 1px solid rgba(0, 0, 0, .08); }
            .pk-pay-step + .pk-pay-step .pk-pay-row--total { border-radius: 0 0 calc(.5rem - 1px) calc(.5rem - 1px); }
        }
        .pk-pay-step__title {
            padding: .45rem .875rem .2rem;
            font-size: .6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .03em;
            color: #6b7280;
        }
        .pk-pay-view {
            display: inline;
            margin-inline-start: .375rem;
            padding: 0 .375rem;
            border: 1px solid rgba(13, 110, 253, .35);
            border-radius: 999px;
            background: transparent;
            color: var(--bs-primary, #0d6efd);
            font-size: .6875rem;
            font-weight: 600;
            line-height: 1.5;
            text-transform: capitalize;
            white-space: nowrap;
            cursor: pointer;
        }
        .pk-pay-view:hover { background: var(--bs-primary, #0d6efd); color: #fff; }
        .pk-balance-table { font-size: .8125rem; line-height: 1.35; }
        .pk-balance-table > :not(caption) > * > * {
            padding: .4rem .75rem !important;
            border-bottom: 1px solid rgba(0, 0, 0, .06);
            vertical-align: middle;
        }
        .pk-balance-table thead th {
            position: sticky;
            top: 0;
            z-index: 1;
            background: #f8fafc !important;
            font-size: .6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .03em;
            color: #6b7280;
            white-space: nowrap;
        }
        .pk-balance-table tbody tr:hover > * { background: rgba(13, 110, 253, .03); }
        .pk-balance-table tfoot td {
            background: rgba(13, 110, 253, .04) !important;
            border-bottom: 0;
            font-weight: 700;
        }
        .pk-balance-table .pk-bt-nowrap { white-space: nowrap; }
        .pk-balance-table .pk-bt-ellipsis {
            max-width: 11rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .pk-balance-table .pk-bt-muted { color: #6b7280; }
        #pkBalanceEntriesModal .modal-dialog { max-width: min(760px, calc(100vw - 1.5rem)); }
        #pkBalanceEntriesModal .modal-header { padding: .6rem 1rem; }
        #pkBalanceEntriesModal .modal-title { font-size: .9375rem; font-weight: 600; }
        #pkBalanceEntriesModal .modal-footer { padding: .4rem 1rem; }
        .pk-payment-widget-info-btn {
            z-index: 2;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            width: 16px !important;
            height: 16px !important;
            inline-size: 16px !important;
            block-size: 16px !important;
            min-width: 0 !important;
            min-height: 0 !important;
            padding: 0 !important;
            margin-inline-start: 2px;
            border: 0;
            line-height: 1;
            vertical-align: text-bottom;
            opacity: 0.55;
            text-decoration: none !important;
        }
        .pk-payment-widget-info-btn .material-icons { font-size: 14px; line-height: 1; }
        .pk-payment-widget-info-btn:hover,
        .pk-payment-widget-info-btn:focus {
            opacity: 1;
        }
        .popover.pk-payment-widget-popover {
            max-width: min(22rem, 92vw);
        }
        .popover.pk-payment-widget-popover .popover-body {
            text-align: start;
        }
        .pk-payment-report-grid {
            table-layout: fixed;
        }
        .pk-payment-report-grid th,
        .pk-payment-report-grid td {
            width: 200px;
            min-width: 200px;
            max-width: 200px;
            overflow-wrap: break-word;
            word-break: break-word;
        }
        .pk-payment-report-grid thead th {
            text-align: center !important;
            vertical-align: middle;
        }
    </style>
@endpush

@section('content')
    <div class="main-content">
        <div class="container-fluid">
            <div class="page-title-wrap mb-3">
                @include('providermanagement::admin.provider.partials.provider-status-header', ['provider' => $provider])
            </div>

            <div class="mb-3">
                @include('providermanagement::admin.provider.partials._provider-detail-tabs', ['webPage' => $webPage])
            </div>

            <div class="card">
                <div class="card-body p-30">
                    @php
                        $ppLedger = $providerPaymentLedgerContext ?? provider_payment_ledger_context([
                            'collect_in_total' => (float) ($ledgerManualTotals['collect_in_total'] ?? 0),
                            'payout_out_total' => (float) ($ledgerManualTotals['payout_out_total'] ?? 0),
                            'booking_settlement_net_before_ledger' => (float) ($bookingSettlementNetBeforeLedger ?? 0),
                            'booking_settlement_net_after_ledger' => (float) ($bookingSettlementNet ?? 0),
                            'provider_account_payable' => (float) ($provider->owner->account->account_payable ?? 0),
                            'provider_account_receivable' => (float) ($provider->owner->account->account_receivable ?? 0),
                        ]);
                        $providerPayable = (float) ($provider->owner->account->account_payable ?? 0);
                        $providerReceivable = (float) ($provider->owner->account->account_receivable ?? 0);
                        $ledgerNetPayable = $providerReceivable - $providerPayable;
                        $bookingSettlementNet = (float) ($bookingSettlementNet ?? 0);
                        $netPayableAmount = $bookingSettlementNet;
                        $paymentNetBalance = $paymentNetBalance ?? provider_payment_net_balance_context(
                            (string) $provider->id,
                            (string) $provider->user_id,
                            $bookingSettlementNet,
                            $providerReceivable,
                            $providerPayable
                        );
                        $displayNetBalance = (float) ($paymentNetBalance['display_amount'] ?? abs($netPayableAmount));
                        $activeWithdrawTotal = (float) ($paymentNetBalance['active_withdraw_total'] ?? 0);
                        $pendingWithdrawTotal = (float) ($paymentNetBalance['pending_withdraw_total'] ?? 0);
                        $approvedWithdrawTotal = (float) ($paymentNetBalance['approved_withdraw_total'] ?? 0);
                        $settledWithdrawTotal = (float) ($paymentNetBalance['settled_withdraw_total'] ?? 0);
                        $companyPaysProvider = (bool) ($paymentNetBalance['company_pays_provider'] ?? ($netPayableAmount > 0.009));
                        $providerPaysCompany = (bool) ($paymentNetBalance['provider_pays_company'] ?? ($netPayableAmount < -0.009));
                        $customerRefundDueTotal = (float) ($customerRefundDueTotal ?? 0);
                        $payoutCapWhenCompanyOwes = $companyPaysProvider
                            ? max($providerReceivable, max(0.0, $bookingSettlementNet))
                            : max(0.0, $providerReceivable);
                        $addPaymentFormMax = $companyPaysProvider ? max(0.0, $bookingSettlementNet) : 0.0;
                        $payLimits = provider_pay_to_admin_limits($bookingSettlementNet, $providerPayable, $providerReceivable);
                        $collectFormMax = $payLimits['max'];
                        $collectModalMaxLedger = max(0.0, $providerPayable);
                        $addPaymentModalMaxLedger = $payoutCapWhenCompanyOwes;
                        $showProviderPaymentReminderBtn = max(0.0, -$netPayableAmount) > 0.009 || $collectModalMaxLedger > 0.009;
                    @endphp

                    @can('provider_update')
                        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
                            @if($showProviderPaymentReminderBtn)
                                <button type="button" class="btn btn-outline--primary text-capitalize" data-bs-toggle="modal" data-bs-target="#providerPaymentReminderWaModal">
                                    {{ translate('Send_payment_reminder_to_provider') }}
                                </button>
                            @endif
                            <button type="button" class="btn btn--primary text-capitalize" data-bs-toggle="modal" data-bs-target="#collectAmountFromProviderModal">
                                {{ translate('Collect_Amount_From_Provider') }}
                            </button>
                            <button type="button" class="btn btn--primary text-capitalize" data-bs-toggle="modal" data-bs-target="#addPaymentToProviderModal">
                                {{ translate('Add_Payment_to_Provider') }}
                            </button>
                        </div>
                    @endcan

                    @php
                        $cb = $commissionBreakdown ?? null;
                        $cbNetOwed = is_array($cb) ? (float) $cb['net_owed_by_provider'] : 0.0;
                        $netBalanceIsZero = abs($displayNetBalance) <= 0.009;
                        $netPayableInfoWarn = \Illuminate\Support\Facades\Gate::check('provider_update')
                            && (($companyPaysProvider && $addPaymentModalMaxLedger <= 0.009) || ($providerPaysCompany && $collectFormMax <= 0.009 && ! ($payLimits['is_advance'] ?? false)));
                    @endphp
                    {{-- Row 1: Summary + How the net balance is calculated --}}
                    <div class="row g-3 mb-3">
                        <div class="col-12 {{ is_array($cb) ? 'col-lg-4' : '' }}">
                            <div class="pk-pay-panel">
                                <div class="pk-pay-panel__head">{{ translate('Summary') }}</div>
                                <div class="pk-pay-hero">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="pk-pay-row__label">
                                            {{ translate('Net_Balance') }}
                                            <button type="button" class="btn btn-link pk-payment-widget-info-btn {{ $netPayableInfoWarn ? 'text-warning' : 'text-muted' }}" data-pk-popover-src="pk-pop-body-net-payable" data-pk-popover-title="{{ translate('Net_Balance') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                        </span>
                                        <span @class(['pk-pay-hero__value', 'text-danger' => $companyPaysProvider && ! $netBalanceIsZero, 'text-success' => $providerPaysCompany && ! $netBalanceIsZero])>{{ with_currency_symbol(abs($displayNetBalance)) }}</span>
                                    </div>
                                    @if(($companyPaysProvider || $providerPaysCompany) && ! $netBalanceIsZero)
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-1">
                                            @if($companyPaysProvider)
                                                <span class="small text-danger">{{ translate('Company_has_to_pay_to_provider') }}</span>
                                            @else
                                                <span class="small text-success">{{ translate('Provider_has_to_pay_to_company') }}</span>
                                            @endif
                                            @can('provider_update')
                                                @if($companyPaysProvider && $addPaymentFormMax > 0.009)
                                                    <button type="button" class="btn btn--primary btn-sm text-capitalize" data-bs-toggle="modal" data-bs-target="#addPaymentToProviderModal">{{ translate('Add_Payment_to_Provider') }}</button>
                                                @elseif($providerPaysCompany && $collectFormMax > 0.009)
                                                    <button type="button" class="btn btn--primary btn-sm text-capitalize" data-bs-toggle="modal" data-bs-target="#collectAmountFromProviderModal">{{ translate('Collect_Amount') }}</button>
                                                @endif
                                            @endcan
                                        </div>
                                    @endif
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Total_Revenue') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-total-revenue" data-pk-popover-title="{{ translate('Total_Revenue') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value text-primary">{{ with_currency_symbol($totalRevenue ?? 0) }}</span>
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Provider_Earning') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-provider-net" data-pk-popover-title="{{ translate('Provider_Earning') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value">{{ with_currency_symbol($providerNetEarning ?? 0) }}</span>
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Total_Company_Commission') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-company-commission" data-pk-popover-title="{{ translate('Total_Company_Commission') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value">{{ with_currency_symbol($totalCompanyCommission ?? 0) }}</span>
                                </div>
                            </div>
                        </div>

                        @if(is_array($cb))
                            @php
                                $cbPendingSigned = round((float) $cb['due_from_provider'] - (float) $cb['paid_by_provider'], 2);
                            @endphp
                            <div class="col-12 col-lg-8">
                                <div class="pk-pay-panel">
                                    <div class="pk-pay-panel__head">{{ translate('How_net_balance_is_calculated') }}</div>
                                    <div class="pk-pay-steps">
                                        <div class="pk-pay-step">
                                            <div class="pk-pay-step__title">{{ translate('Step_1_commission') }}</div>
                                            <div class="pk-pay-row">
                                                <span class="pk-pay-row__label">
                                                    {{ translate('Total_admin_commission') }}
                                                    @if(abs((float) $cb['commission_adjustment']) > 0.009)
                                                        <span class="text-muted small">({{ translate('Commission_after_loss_or_dispute_adjustments') }})</span>
                                                    @endif
                                                </span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol($cb['settlement_commission']) }}</span>
                                            </div>
                                            <div class="pk-pay-row">
                                                <span class="pk-pay-row__label">− {{ translate('Commission_taken_directly_from_customers') }}
                                                    <button type="button" class="pk-pay-view js-pk-balance-view" data-pk-balance-type="direct" data-pk-balance-title="{{ translate('Commission_taken_directly_from_customers') }}">{{ translate('view') }}</button>
                                                </span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol($cb['from_customers_direct']) }}</span>
                                            </div>
                                            @if((float) $cb['not_collected'] > 0.009)
                                                <div class="pk-pay-row">
                                                    <span class="pk-pay-row__label">− {{ translate('Commission_not_collected') }}</span>
                                                    <span class="pk-pay-row__value">{{ with_currency_symbol($cb['not_collected']) }}</span>
                                                </div>
                                            @endif
                                            <div class="pk-pay-row">
                                                <span class="pk-pay-row__label">− {{ translate('Commission_paid_by_provider') }}
                                                    <button type="button" class="pk-pay-view js-pk-balance-view" data-pk-balance-type="paid_by_provider" data-pk-balance-title="{{ translate('Commission_paid_by_provider') }}">{{ translate('view') }}</button>
                                                </span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol($cb['paid_by_provider']) }}</span>
                                            </div>
                                            <div class="pk-pay-row pk-pay-row--total">
                                                <span class="pk-pay-row__label">= {{ $cbPendingSigned >= 0 ? translate('Commission_pending_from_provider') : translate('Provider_paid_in_advance') }}</span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol(abs($cbPendingSigned)) }}</span>
                                            </div>
                                        </div>
                                        <div class="pk-pay-step">
                                            <div class="pk-pay-step__title">{{ translate('Step_2_settle_with_provider') }}</div>
                                            <div class="pk-pay-row">
                                                <span class="pk-pay-row__label">{{ $cbPendingSigned >= 0 ? translate('Commission_pending_from_provider') : '− ' . translate('Provider_paid_in_advance') }}</span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol(abs($cbPendingSigned)) }}</span>
                                            </div>
                                            <div class="pk-pay-row">
                                                <span class="pk-pay-row__label">− {{ translate('Provider_money_held_by_company') }}
                                                    <button type="button" class="pk-pay-view js-pk-balance-view" data-pk-balance-type="held" data-pk-balance-title="{{ translate('Provider_money_held_by_company') }}">{{ translate('view') }}</button>
                                                </span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol($cb['company_holds_for_provider']) }}</span>
                                            </div>
                                            <div class="pk-pay-row">
                                                <span class="pk-pay-row__label">+ {{ translate('Paid_to_provider_by_company') }}
                                                    <button type="button" class="pk-pay-view js-pk-balance-view" data-pk-balance-type="paid_to_provider" data-pk-balance-title="{{ translate('Paid_to_provider_by_company') }}">{{ translate('view') }}</button>
                                                </span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol($cb['paid_to_provider']) }}</span>
                                            </div>
                                            <div class="pk-pay-row pk-pay-row--total">
                                                <span class="pk-pay-row__label">
                                                    = {{ translate('Net_Balance') }}
                                                    @if($cbNetOwed > 0.009)
                                                        <span class="text-success fw-normal">({{ translate('Provider_has_to_pay_to_company') }})</span>
                                                    @elseif($cbNetOwed < -0.009)
                                                        <span class="text-danger fw-normal">({{ translate('Company_has_to_pay_to_provider') }})</span>
                                                    @endif
                                                </span>
                                                <span class="pk-pay-row__value">{{ with_currency_symbol(abs($cbNetOwed)) }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Row 2: Commission breakdown + Provider receipts + Withdraw Requests --}}
                    <div class="row g-3 mb-3">
                        @if(is_array($cb))
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="pk-pay-panel">
                                    <div class="pk-pay-panel__head">{{ translate('Commission_breakdown') }}</div>
                                    <div class="pk-pay-row">
                                        <span class="pk-pay-row__label">{{ translate('Total_admin_commission') }}
                                            <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-cb-total" data-pk-popover-title="{{ translate('Total_admin_commission') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                        </span>
                                        <span class="pk-pay-row__value text-primary">{{ with_currency_symbol($cb['total_commission']) }}</span>
                                    </div>
                                    @if(abs((float) $cb['commission_adjustment']) > 0.009)
                                        <div class="pk-pay-row pk-pay-row--sub">
                                            <span class="pk-pay-row__label">{{ translate('Commission_after_loss_or_dispute_adjustments') }}</span>
                                            <span class="pk-pay-row__value">{{ with_currency_symbol($cb['settlement_commission']) }}</span>
                                        </div>
                                    @endif
                                    <div class="pk-pay-row">
                                        <span class="pk-pay-row__label">{{ translate('Commission_taken_directly_from_customers') }}
                                            <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-cb-direct" data-pk-popover-title="{{ translate('Commission_taken_directly_from_customers') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                        </span>
                                        <span class="pk-pay-row__value text-success">{{ with_currency_symbol($cb['from_customers_direct']) }}</span>
                                    </div>
                                    <div class="pk-pay-row">
                                        <span class="pk-pay-row__label">{{ translate('Commission_paid_by_provider') }}
                                            <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-cb-paid-by-provider" data-pk-popover-title="{{ translate('Commission_paid_by_provider') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                        </span>
                                        <span class="pk-pay-row__value text-success">{{ with_currency_symbol($cb['paid_by_provider']) }}</span>
                                    </div>
                                    @if((float) $cb['provider_advance'] > 0.009)
                                        <div class="pk-pay-row pk-pay-row--sub">
                                            <span class="pk-pay-row__label">{{ translate('Provider_paid_in_advance') }}</span>
                                            <span class="pk-pay-row__value">{{ with_currency_symbol($cb['provider_advance']) }}</span>
                                        </div>
                                    @endif
                                    @if((float) $cb['not_collected'] > 0.009)
                                        <div class="pk-pay-row">
                                            <span class="pk-pay-row__label">{{ translate('Commission_not_collected') }}
                                                <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-cb-not-collected" data-pk-popover-title="{{ translate('Commission_not_collected') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                            </span>
                                            <span class="pk-pay-row__value text-danger">{{ with_currency_symbol($cb['not_collected']) }}</span>
                                        </div>
                                    @endif
                                    <div class="pk-pay-row pk-pay-row--total">
                                        <span class="pk-pay-row__label">{{ translate('Commission_pending_from_provider') }}
                                            <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-cb-pending" data-pk-popover-title="{{ translate('Commission_pending_from_provider') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                        </span>
                                        <span class="pk-pay-row__value text-warning">{{ with_currency_symbol($cb['pending_from_provider']) }}</span>
                                    </div>
                                </div>
                            </div>

                            <div id="pk-pop-body-cb-total" class="d-none" aria-hidden="true">
                                <p class="small text-body mb-0">{{ translate('Commission_breakdown_total_hint') }}</p>
                            </div>
                            <div id="pk-pop-body-cb-direct" class="d-none" aria-hidden="true">
                                <p class="small text-body mb-0">{{ translate('Commission_breakdown_direct_hint') }}</p>
                            </div>
                            <div id="pk-pop-body-cb-paid-by-provider" class="d-none" aria-hidden="true">
                                <p class="small text-body mb-0">{{ translate('Commission_breakdown_paid_by_provider_hint') }}</p>
                            </div>
                            <div id="pk-pop-body-cb-pending" class="d-none" aria-hidden="true">
                                <p class="small text-body mb-0">{{ translate('Commission_breakdown_pending_hint') }}</p>
                            </div>
                            <div id="pk-pop-body-cb-not-collected" class="d-none" aria-hidden="true">
                                <p class="small text-body mb-0">{{ translate('Commission_breakdown_not_collected_hint') }}</p>
                            </div>
                        @endif

                        <div class="col-12 col-md-6 {{ is_array($cb) ? 'col-lg-4' : '' }}">
                            <div class="pk-pay-panel">
                                <div class="pk-pay-panel__head">{{ translate('Provider_payment_receipts_section') }}</div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Provider_payment_total_from_company') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-received-from-company" data-pk-popover-title="{{ translate('Provider_payment_total_from_company') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value">{{ with_currency_symbol($providerReceivedFromCompanyTotal ?? 0) }}</span>
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Provider_payment_total_from_customer') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-received-from-customer" data-pk-popover-title="{{ translate('Provider_payment_total_from_customer') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value">{{ with_currency_symbol($providerReceivedFromCustomerTotal ?? 0) }}</span>
                                </div>
                                <div class="pk-pay-row pk-pay-row--total">
                                    <span class="pk-pay-row__label">{{ translate('Provider_payment_total_received') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-received-total" data-pk-popover-title="{{ translate('Provider_payment_total_received') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value text-primary">{{ with_currency_symbol($providerReceivedTotalAllSources ?? 0) }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 {{ is_array($cb) ? 'col-md-12 col-lg-4' : 'col-md-6' }}">
                            <div class="pk-pay-panel">
                                <div class="pk-pay-panel__head">
                                    <span>
                                        {{ translate('Withdraw_Requests') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-withdraw-requests" data-pk-popover-title="{{ translate('Withdrawal_requests') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    @can('withdraw_view')
                                        <a href="{{ route('admin.withdraw.request.list', ['status' => 'all', 'provider_id' => $provider->id]) }}" class="small fw-normal text-capitalize text-nowrap">{{ translate('view_all') }}</a>
                                    @endcan
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label"><span class="pk-pay-dot bg-warning"></span>{{ translate('pending') }}</span>
                                    <span class="pk-pay-row__value text-warning">{{ with_currency_symbol($pendingWithdrawTotal) }}</span>
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label"><span class="pk-pay-dot bg-info"></span>{{ translate('approved') }}</span>
                                    <span class="pk-pay-row__value text-info">{{ with_currency_symbol($approvedWithdrawTotal) }}</span>
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label"><span class="pk-pay-dot bg-success"></span>{{ translate('settled') }}</span>
                                    <span class="pk-pay-row__value text-success">{{ with_currency_symbol($settledWithdrawTotal) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Row 3: Compensation + Losses --}}
                    <div class="row g-3 mb-30">
                        <div class="col-12 col-md-6">
                            <div class="pk-pay-panel">
                                <div class="pk-pay-panel__head">{{ translate('Compensation') }}</div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Provider_compensated_to_customers') }}</span>
                                    <span class="pk-pay-row__value text-danger">{{ with_currency_symbol((float) ($providerCompensatedToCustomersTotal ?? 0)) }}</span>
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Company_compensated_to_provider') }}</span>
                                    <span class="pk-pay-row__value text-warning">{{ with_currency_symbol((float) ($companyCompensatedToProviderTotal ?? 0)) }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="pk-pay-panel">
                                <div class="pk-pay-panel__head">{{ translate('Losses') }}</div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Provider_loss_absorbed_total') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-provider-loss-absorbed" data-pk-popover-title="{{ translate('Provider_loss_absorbed_total') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value text-danger">{{ with_currency_symbol($scaledLossProviderShareTotal ?? 0) }}</span>
                                </div>
                                <div class="pk-pay-row">
                                    <span class="pk-pay-row__label">{{ translate('Company_loss_absorbed_total') }}
                                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted" data-pk-popover-src="pk-pop-body-company-loss-absorbed" data-pk-popover-title="{{ translate('Company_loss_absorbed_total') }}" aria-label="{{ translate('Payment_widget_info_aria') }}"><i class="material-icons">info_outline</i></button>
                                    </span>
                                    <span class="pk-pay-row__value text-danger">{{ with_currency_symbol($scaledLossCompanyShareTotal ?? 0) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Hidden HTML sources for widget popovers (Bootstrap reads innerHTML once at init) --}}
                    <div id="pk-pop-body-withdraw-requests" class="d-none" aria-hidden="true">
                        <div class="small text-body">
                            <p class="mb-2">{{ translate('Payment_widget_hint_pending_withdrawn') }}</p>
                            <p class="mb-2"><strong>{{ translate('pending') }}:</strong> {{ translate('Withdraw_requests_awaiting_admin_review') }}</p>
                            <p class="mb-2"><strong>{{ translate('approved') }}:</strong> {{ translate('Withdraw_requests_approved_awaiting_payout') }}</p>
                            <p class="mb-0"><strong>{{ translate('settled') }}:</strong> {{ translate('Withdraw_requests_settled_paid_out') }}</p>
                        </div>
                    </div>
                    <div id="pk-pop-body-net-payable" class="d-none" aria-hidden="true">
                        <div class="small text-body">
                            @if($companyPaysProvider)
                                <p class="mb-2"><strong>{{ translate('Company_has_to_pay_to_provider') }}</strong></p>
                            @elseif($providerPaysCompany)
                                <p class="mb-2"><strong>{{ translate('Provider_has_to_pay_to_company') }}</strong></p>
                            @else
                                <p class="mb-2">{{ translate('No_outstanding_balance') }}</p>
                            @endif
                            @if($customerRefundDueTotal > 0.009)
                                <p class="mb-2">{{ translate('Customer_refunds_due_total') }}: {{ with_currency_symbol($customerRefundDueTotal) }}</p>
                            @endif
                            @if($activeWithdrawTotal > 0.009)
                                <p class="mb-2">{{ translate('Payment_widget_hint_pending_withdrawn') }} {{ with_currency_symbol($activeWithdrawTotal) }}</p>
                                <p class="mb-2">{{ translate('Net_Payable_booking_settlement_explanation') }}: {{ with_currency_symbol(abs($netPayableAmount)) }}</p>
                            @else
                                <p class="mb-2">{{ translate('Net_Payable_booking_settlement_explanation') }}</p>
                            @endif
                            @php
                                $ledgerPayoutOut = (float) ($ppLedger['amount_paid_to_provider'] ?? 0);
                                $ledgerCollectIn = (float) ($ppLedger['amount_collected_from_provider'] ?? 0);
                            @endphp
                            @if($ledgerPayoutOut > 0.009 || $ledgerCollectIn > 0.009)
                                <p class="mb-2">
                                    <span class="d-block">{{ translate('Net_balance_provider_ledger_adjustment_hint') }}</span>
                                    @if($ledgerPayoutOut > 0.009)
                                        <span class="d-block">{{ translate('Net_balance_ledger_out_paid_to_provider') }}: {{ with_currency_symbol($ledgerPayoutOut) }}</span>
                                    @endif
                                    @if($ledgerCollectIn > 0.009)
                                        <span class="d-block">{{ translate('Net_balance_ledger_in_collected_from_provider') }}: {{ with_currency_symbol($ledgerCollectIn) }}</span>
                                    @endif
                                </p>
                            @endif
                            @if((float) ($ppLedger['balance_after_payment_collected'] ?? 0) > 0.009 || (float) ($ppLedger['balance_remaining_to_pay_to_provider'] ?? 0) > 0.009)
                                <p class="mb-2 small text-muted">
                                    @if((float) ($ppLedger['balance_after_payment_collected'] ?? 0) > 0.009)
                                        <span class="d-block">{{ translate('Balance_after_payment_collected_hint') }}: {{ with_currency_symbol($ppLedger['balance_after_payment_collected']) }}</span>
                                    @endif
                                    @if((float) ($ppLedger['balance_remaining_to_pay_to_provider'] ?? 0) > 0.009)
                                        <span class="d-block">{{ translate('Balance_remaining_to_pay_provider_hint') }}: {{ with_currency_symbol($ppLedger['balance_remaining_to_pay_to_provider']) }}</span>
                                    @endif
                                </p>
                            @endif
                            <p class="mb-2">{{ translate('Net_Payable_ledger_reference') }}: {{ with_currency_symbol(abs($ledgerNetPayable)) }}
                                @if($ledgerNetPayable > 0.009)({{ translate('Company_has_to_pay_to_provider') }})@elseif($ledgerNetPayable < -0.009)({{ translate('Provider_has_to_pay_to_company') }})@else({{ translate('No_outstanding_balance') }})@endif
                            </p>
                            @can('provider_update')
                                @if($companyPaysProvider && $addPaymentModalMaxLedger <= 0.009)
                                    <p class="mb-0 text-warning">{{ translate('Booking_settlement_no_receivable_for_payout') }}</p>
                                @elseif($providerPaysCompany && $collectFormMax <= 0.009 && ! ($payLimits['is_advance'] ?? false))
                                    <p class="mb-0 text-warning">{{ translate('Booking_settlement_no_payable_for_collect') }}</p>
                                @endif
                            @endcan
                        </div>
                    </div>
                    <div id="pk-pop-body-total-revenue" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Grand_total_of_all_completed_bookings') }}</p>
                    </div>
                    <div id="pk-pop-body-provider-net" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Provider_net_earning_payment_tab_hint') }}</p>
                    </div>
                    <div id="pk-pop-body-company-commission" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Company_commission_of_completed_bookings') }}</p>
                    </div>
                    <div id="pk-pop-body-provider-loss-absorbed" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Provider_loss_absorbed_payment_tab_hint') }}</p>
                    </div>
                    <div id="pk-pop-body-company-loss-absorbed" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Company_loss_absorbed_payment_tab_hint') }}</p>
                    </div>
                    <div id="pk-pop-body-received-from-company" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Provider_payment_total_from_company_hint') }}</p>
                    </div>
                    <div id="pk-pop-body-received-from-customer" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Provider_payment_total_from_customer_hint') }}</p>
                    </div>
                    <div id="pk-pop-body-received-total" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Provider_payment_total_received_hint') }}</p>
                    </div>
                    <div id="pk-pop-body-ledger-section" class="d-none" aria-hidden="true">
                        <p class="small text-body mb-0">{{ translate('Payment_widget_hint_ledger_section') }}</p>
                    </div>

                    @php
                        $paymentSubActive = $paymentSub ?? request('payment_sub', 'ledger');
                        $paymentTabBaseQuery = array_merge(
                            request()->except(['ledger_page', 'trx_page', 'booking_page', 'special_booking_page', 'disputed_page']),
                            ['web_page' => 'payment']
                        );
                    @endphp
                    <div class="border-bottom pb-2 mb-4 pk-payment-subtabs-wrap" data-pk-scroll-provider-id="{{ $provider->id }}">
                        <ul class="nav nav--tabs flex-wrap gap-2">
                            <li class="nav-item">
                                <a class="nav-link js-pk-payment-subtab {{ $paymentSubActive === 'ledger' ? 'active' : '' }}" href="{{ url()->current() }}?{{ http_build_query(array_merge($paymentTabBaseQuery, ['payment_sub' => 'ledger'])) }}">{{ translate('Provider_Ledger') }}</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link js-pk-payment-subtab {{ $paymentSubActive === 'recorded' ? 'active' : '' }}" href="{{ url()->current() }}?{{ http_build_query(array_merge($paymentTabBaseQuery, ['payment_sub' => 'recorded'])) }}">{{ translate('Payment_transactions_all_parties') }}</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link js-pk-payment-subtab {{ $paymentSubActive === 'earning' ? 'active' : '' }}" href="{{ url()->current() }}?{{ http_build_query(array_merge($paymentTabBaseQuery, ['payment_sub' => 'earning'])) }}">{{ translate('Booking_Earning_Report') }}</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link js-pk-payment-subtab {{ $paymentSubActive === 'special_earning' ? 'active' : '' }}" href="{{ url()->current() }}?{{ http_build_query(array_merge($paymentTabBaseQuery, ['payment_sub' => 'special_earning'])) }}">{{ translate('Special_Booking_Earning_Report') }}</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link js-pk-payment-subtab {{ $paymentSubActive === 'disputed' ? 'active' : '' }}" href="{{ url()->current() }}?{{ http_build_query(array_merge($paymentTabBaseQuery, ['payment_sub' => 'disputed'])) }}">{{ translate('Disputed_bookings') }}</a>
                            </li>
                        </ul>
                    </div>

                    @if($paymentSubActive === 'ledger')
                    @php
                        $canRevertProviderSettlement = \Illuminate\Support\Facades\Gate::check('provider_update');
                    @endphp
                    {{-- 1. Provider Ledger: company sent to provider / company received from provider --}}
                    <div class="d-flex align-items-start justify-content-between gap-2 flex-wrap mb-3">
                        <h4 class="mb-0">{{ translate('Provider_Ledger') }}</h4>
                        <button type="button" class="btn btn-link pk-payment-widget-info-btn text-muted p-1" data-pk-popover-src="pk-pop-body-ledger-section" data-pk-popover-title="{{ translate('Provider_Ledger') }}" aria-label="{{ translate('Payment_widget_info_aria') }}">
                            <i class="material-icons" style="font-size:20px;">info_outline</i>
                        </button>
                    </div>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ translate('Date') }}</th>
                                    <th>{{ translate('Booking_ID') }}</th>
                                    <th>{{ translate('Type') }}</th>
                                    <th>{{ translate('Payment_ledger_column_payment_type') }}</th>
                                    <th>{{ translate('payment_method') }}</th>
                                    <th class="text-end">{{ translate('Amount') }}</th>
                                    <th>{{ translate('Transaction_ID') }}</th>
                                    <th>{{ translate('Reference') }}</th>
                                    <th>{{ translate('Entry_by') }}</th>
                                    @if($canRevertProviderSettlement)
                                        <th>{{ translate('Action') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($providerLedger as $entry)
                                    <tr>
                                        <td class="text-nowrap">{{ $entry->created_at ? $entry->created_at->format('d M Y H:i') : '—' }}</td>
                                        <td>
                                            @if($entry->booking_id && $entry->booking)
                                                <a href="{{ route('admin.booking.details', [$entry->booking_id]) }}" class="fw-semibold text-decoration-none" target="_blank" rel="noopener noreferrer">{{ $entry->booking->readable_id ?? $entry->booking_id }}</a>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>
                                            @if($entry->type === \Modules\TransactionModule\Entities\LedgerTransaction::TYPE_IN)
                                                <span class="badge bg-success">{{ translate('In') }}</span>
                                            @else
                                                <span class="badge bg-danger">{{ translate('Out') }}</span>
                                            @endif
                                        </td>
                                        <td>{!! payment_counterparty_flow_badge_html($entry->counterpartyFlowKey()) !!}</td>
                                        <td class="text-nowrap">{{ $entry->formatPaymentMethodForDisplay() }}</td>
                                        <td class="text-end fw-semibold">{{ with_currency_symbol($entry->amount) }}</td>
                                        <td>{{ $entry->transaction_id ?: '—' }}</td>
                                        <td>
                                            {{ $entry->reference_note ?: '—' }}
                                            @if($entry->booking_repeat_id && $entry->repeat)
                                                <br><small class="text-muted">{{ translate('Repeat') }}: {{ $entry->repeat->readable_id ?? $entry->booking_repeat_id }}</small>
                                            @endif
                                        </td>
                                        <td>{{ $entry->resolvedEntryByLabel() }}</td>
                                        @if($canRevertProviderSettlement)
                                            <td class="text-nowrap">
                                                @if(provider_settlement_ledger_is_revertible($entry))
                                                    <button type="button"
                                                            class="btn btn-outline-danger btn-sm text-capitalize"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#revertProviderSettlementModal"
                                                            data-ledger-id="{{ $entry->id }}"
                                                            data-kind="{{ $entry->type === \Modules\TransactionModule\Entities\LedgerTransaction::TYPE_OUT ? 'payout' : 'collect' }}"
                                                            data-amount-line="{{ with_currency_symbol($entry->amount) }}">
                                                        {{ translate('Revert_provider_settlement') }}
                                                    </button>
                                                @else
                                                    —
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $canRevertProviderSettlement ? 10 : 9 }}" class="text-center text-muted py-4">{{ translate('No_ledger_entries') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($providerLedger->hasPages())
                        <div class="d-flex justify-content-end mb-30">
                            {{ $providerLedger->links() }}
                        </div>
                    @endif
                    @endif

                    @if($paymentSubActive === 'recorded')
                    <h4 class="mb-2">{{ translate('Payment_transactions_all_parties') }}</h4>
                    <p class="text-muted small mb-3">{{ translate('Payment_transactions_booking_log_hint') }}</p>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ translate('Date') }}</th>
                                    <th>{{ translate('Booking_ID') }}</th>
                                    <th>{{ translate('Payment_transactions_column_company_flow') }}</th>
                                    <th>{{ translate('Payment_ledger_column_payment_type') }}</th>
                                    <th>{{ translate('Channel') }}</th>
                                    <th>{{ translate('Transaction_ID') }}</th>
                                    <th class="text-end">{{ translate('Amount') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($providerPaymentEvents as $row)
                                    @php
                                        $cf = (string) ($row->company_flow ?? '');
                                        $cfLabel = match ($cf) {
                                            \Modules\TransactionModule\Entities\Transaction::FLOW_IN => translate('Company_money_flow_in'),
                                            \Modules\TransactionModule\Entities\Transaction::FLOW_OUT => translate('Company_money_flow_out'),
                                            \Modules\TransactionModule\Entities\Transaction::FLOW_NONE => translate('Company_money_flow_none'),
                                            default => '—',
                                        };
                                        $cfBadge = match ($cf) {
                                            \Modules\TransactionModule\Entities\Transaction::FLOW_IN => 'bg-success',
                                            \Modules\TransactionModule\Entities\Transaction::FLOW_OUT => 'bg-danger',
                                            \Modules\TransactionModule\Entities\Transaction::FLOW_NONE => 'bg-secondary',
                                            default => 'bg-light text-dark',
                                        };
                                        $__flowKey = (string) ($row->counterparty_flow ?? 'unknown');
                                    @endphp
                                    <tr>
                                        <td class="text-nowrap">{{ $row->date ? \Illuminate\Support\Carbon::parse($row->date)->format('d M Y H:i') : '—' }}</td>
                                        <td>
                                            @if(!empty($row->booking_id))
                                                <a href="{{ route('admin.booking.details', [$row->booking_id]) }}" class="fw-semibold text-decoration-none" target="_blank" rel="noopener noreferrer">{{ $row->booking_readable_id ?? $row->booking_id }}</a>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td><span class="badge {{ $cfBadge }}">{{ $cfLabel }}</span></td>
                                        <td>{!! payment_counterparty_flow_badge_html($__flowKey) !!}</td>
                                        <td class="text-nowrap">{{ $row->channel }}</td>
                                        <td>{{ $row->transaction_id ?: '—' }}</td>
                                        <td class="text-end fw-semibold">{{ with_currency_symbol((float) $row->amount) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">{{ translate('No_data_available') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($providerPaymentEvents->hasPages())
                        <div class="d-flex justify-content-end mb-30">
                            {{ $providerPaymentEvents->links() }}
                        </div>
                    @endif
                    @endif

                    @if($paymentSubActive === 'earning')
                    {{-- 2. Booking Earning Report (below, max 20 per page) --}}
                    <h4 class="mb-3">{{ translate('Booking_Earning_Report') }}</h4>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-hover align-middle pk-payment-report-grid">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center">{{ translate('Booking_ID') }}</th>
                                    <th class="text-center">{{ translate('Total_Amount') }}</th>
                                    <th class="text-center">{{ translate('Service_Charges') }}</th>
                                    <th class="text-center">{{ translate('Extra_Service_Charges') }}</th>
                                    <th class="text-center">{{ translate('Parts_Charges') }}</th>
                                    <th class="text-center">{{ translate('Provider_Earning') }}</th>
                                    <th class="text-center">{{ translate('Admin_Commission') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_received_by_company') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_received_by_provider') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_provider_owes_company') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_company_owes_provider') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($bookingEarningReportPaginated as $row)
                                    <tr>
                                        <td>
                                            @if(!empty($row->booking_id))
                                                <a href="{{ route('admin.booking.details', [$row->booking_id]) }}" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none">{{ $row->readable_id }}</a>
                                            @else
                                                {{ $row->readable_id }}
                                            @endif
                                        </td>
                                        <td class="text-end">{{ with_currency_symbol($row->total_amount) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->service_charges) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->extra_service_charges ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->parts_charges) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->provider_earning) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->admin_commission) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->amount_received_by_company ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->amount_received_by_provider ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->provider_owes_company ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->company_owes_provider ?? 0) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" class="text-center text-muted py-4">{{ translate('No_completed_bookings') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($bookingEarningReportPaginated->total() > 0)
                            <tfoot class="table-light">
                                <tr class="fw-semibold">
                                    <th scope="row">{{ translate('total') }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['total_amount'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['service_charges'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['extra_service_charges'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['parts_charges'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['provider_earning'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['admin_commission'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['amount_received_by_company'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['amount_received_by_provider'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['provider_owes_company'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($bookingEarningReportTotals['company_owes_provider'] ?? 0) }}</th>
                                </tr>
                            </tfoot>
                            @endif
                        </table>
                    </div>
                    @if($bookingEarningReportPaginated->hasPages())
                        <div class="d-flex justify-content-end">
                            {{ $bookingEarningReportPaginated->links() }}
                        </div>
                    @endif
                    @endif

                    @if($paymentSubActive === 'special_earning')
                    <h4 class="mb-3 mt-4">{{ translate('Special_Booking_Earning_Report') }}</h4>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-hover align-middle pk-payment-report-grid">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center">{{ translate('Booking_ID') }}</th>
                                    <th class="text-center">{{ translate('Total_Amount') }}</th>
                                    <th class="text-center">{{ translate('Bfs_preview_visiting_charges') }}</th>
                                    <th class="text-center">{{ translate('Bfs_preview_closing_amount') }}</th>
                                    <th class="text-center">{{ translate('Provider_Earning') }}</th>
                                    <th class="text-center">{{ translate('Admin_Commission') }}</th>
                                    <th class="text-center">{{ translate('Company_loss_absorbed_line') }}</th>
                                    <th class="text-center">{{ translate('Provider_loss_absorbed_line') }}</th>
                                    <th class="text-center">{{ translate('Write_off_amount') }}</th>
                                    <th class="text-center">{{ translate('Write_off_company_amount') }}</th>
                                    <th class="text-center">{{ translate('Write_off_provider_amount') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_received_by_company') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_received_by_provider') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_provider_owes_company') }}</th>
                                    <th class="text-center">{{ translate('Earning_report_company_owes_provider') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($specialBookingEarningReportPaginated as $row)
                                    <tr>
                                        <td>
                                            @if(!empty($row->booking_id))
                                                <a href="{{ route('admin.booking.details', [$row->booking_id]) }}" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none">{{ $row->readable_id }}</a>
                                            @else
                                                {{ $row->readable_id }}
                                            @endif
                                        </td>
                                        <td class="text-end">{{ with_currency_symbol($row->total_amount ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->visiting_charges ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->closing_amount ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->provider_earning) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->admin_commission) }}</td>
                                        <td class="text-end">
                                            @if(!empty($row->scaled_loss_making_split))
                                                {{ with_currency_symbol($row->scaled_company_loss_line ?? 0) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if(!empty($row->scaled_loss_making_split))
                                                {{ with_currency_symbol($row->scaled_provider_loss_line ?? 0) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if(!empty($row->scaled_loss_making_split) && (float) ($row->scaled_writeoff_line ?? 0) > 0.009)
                                                {{ with_currency_symbol($row->scaled_writeoff_line ?? 0) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if(!empty($row->scaled_loss_making_split) && (float) ($row->scaled_writeoff_company_line ?? 0) > 0.009)
                                                {{ with_currency_symbol($row->scaled_writeoff_company_line ?? 0) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if(!empty($row->scaled_loss_making_split) && (float) ($row->scaled_writeoff_provider_line ?? 0) > 0.009)
                                                {{ with_currency_symbol($row->scaled_writeoff_provider_line ?? 0) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="text-end">{{ with_currency_symbol($row->amount_received_by_company ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->amount_received_by_provider ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->provider_owes_company ?? 0) }}</td>
                                        <td class="text-end">{{ with_currency_symbol($row->company_owes_provider ?? 0) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="12" class="text-center text-muted py-4">{{ translate('No_special_settlement_bookings_in_report') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($specialBookingEarningReportPaginated->total() > 0)
                            <tfoot class="table-light">
                                <tr class="fw-semibold">
                                    <th scope="row">{{ translate('total') }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['total_amount'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['visiting_charges'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['closing_amount'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['provider_earning'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['admin_commission'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['scaled_company_loss_line'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['scaled_provider_loss_line'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['scaled_writeoff_line'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['scaled_writeoff_company_line'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['scaled_writeoff_provider_line'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['amount_received_by_company'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['amount_received_by_provider'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['provider_owes_company'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($specialBookingEarningReportTotals['company_owes_provider'] ?? 0) }}</th>
                                </tr>
                            </tfoot>
                            @endif
                        </table>
                    </div>
                    @if($specialBookingEarningReportPaginated->hasPages())
                        <div class="d-flex justify-content-end mb-30">
                            {{ $specialBookingEarningReportPaginated->links() }}
                        </div>
                    @endif
                    @endif

                    @if($paymentSubActive === 'disputed')
                    <h4 class="mb-2">{{ translate('Disputed_bookings') }}</h4>
                    <p class="text-muted small mb-2">{{ translate('Disputed_bookings_tab_hint') }}</p>
                    <p class="fw-semibold small mb-3">{{ translate('Reopen_disputed_settlement_snapshot') }}</p>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-hover table-sm align-middle pk-payment-report-grid">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center">{{ translate('Booking_ID') }}</th>
                                    <th class="text-center">{{ translate('status') }}</th>
                                    <th class="text-center">{{ translate('Total_Amount') }}</th>
                                    <th class="text-center">{{ translate('Refund_paid_from_company_pool') }}</th>
                                    <th class="text-center">{{ translate('Refund_paid_from_provider_pool') }}</th>
                                    <th class="text-center">{{ translate('Provider_owes_company_refund_above_pool') }}</th>
                                    <th class="text-center">{{ translate('Company_owes_provider_refund_above_pool') }}</th>
                                    <th class="text-center">{{ translate('Final_amount_retained_from_customer_after_refunds') }}</th>
                                    <th class="text-center">{{ translate('Final_admin_commission_net_basis') }}</th>
                                    <th class="text-center">{{ translate('Final_provider_earning_net_basis') }}</th>
                                    <th class="text-center">{{ translate('Disputed_recorded_at') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($disputedBookingsPaginated as $disputedBooking)
                                    @php
                                        $disputedAt = $disputedBooking->reopen_resolved_at ?? $disputedBooking->updated_at;
                                        $snap = is_array($disputedBooking->reopen_disputed_snapshot ?? null) ? $disputedBooking->reopen_disputed_snapshot : [];
                                    @endphp
                                    <tr>
                                        <td>
                                            <a href="{{ route('admin.booking.details', [$disputedBooking->id]) }}" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none">{{ $disputedBooking->readable_id ?? $disputedBooking->id }}</a>
                                        </td>
                                        <td><span class="text-capitalize">{{ str_replace('_', ' ', (string) $disputedBooking->booking_status) }}</span></td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($disputedBooking->total_booking_amount ?? 0)) }}</td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($snap['refund_company_amount'] ?? 0)) }}</td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($snap['refund_provider_amount'] ?? 0)) }}</td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($snap['provider_owes_company'] ?? 0)) }}</td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($snap['company_owes_provider'] ?? 0)) }}</td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($snap['retained_from_customer'] ?? $snap['final_net_to_customer'] ?? 0)) }}</td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($snap['final_admin_commission'] ?? 0)) }}</td>
                                        <td class="text-end">{{ with_currency_symbol((float) ($snap['final_provider_earning'] ?? 0)) }}</td>
                                        <td>{{ $disputedAt ? $disputedAt->format('d M Y H:i') : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" class="text-center text-muted py-4">{{ translate('No_disputed_bookings_for_provider') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($disputedBookingsPaginated->total() > 0 && !empty($disputedBookingsTotals))
                            <tfoot class="table-light">
                                <tr class="fw-semibold">
                                    <th scope="row">{{ translate('total') }}</th>
                                    <th class="fw-normal">—</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['total_booking_amount'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['refund_company_amount'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['refund_provider_amount'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['provider_owes_company'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['company_owes_provider'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['retained_from_customer'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['final_admin_commission'] ?? 0) }}</th>
                                    <th class="text-end fw-normal">{{ with_currency_symbol($disputedBookingsTotals['final_provider_earning'] ?? 0) }}</th>
                                    <th class="fw-normal">—</th>
                                </tr>
                            </tfoot>
                            @endif
                        </table>
                    </div>
                    @if($disputedBookingsPaginated->hasPages())
                        <div class="d-flex justify-content-end mb-30">
                            {{ $disputedBookingsPaginated->links() }}
                        </div>
                    @endif
                    @endif

                    @can('provider_update')
                        <div class="modal fade" id="collectAmountFromProviderModal" tabindex="-1" aria-labelledby="collectAmountFromProviderModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <form action="{{ route('admin.provider.details.collect_amount', $provider->id) }}" method="post" id="collect-from-provider-form">
                                        @csrf
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="collectAmountFromProviderModalLabel">{{ translate('Collect_Amount') }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p class="text-muted small mb-3">{{ translate('Record_amount_collected_from_provider._It_will_be_added_as_IN_in_ledger.') }}</p>
                                            <p class="small text-body-secondary mb-3">{{ translate('Collect_from_provider_advance_hint') }}</p>
                                            @if($collectModalMaxLedger > 0.009)
                                                <p class="small mb-2"><span class="text-muted">{{ translate('Provider_ledger_payable_current') }}:</span> <span class="fw-semibold">{{ with_currency_symbol($collectModalMaxLedger) }}</span></p>
                                            @else
                                                <p class="small text-warning mb-2">{{ translate('Collect_from_provider_zero_payable_advance_only') }}</p>
                                            @endif
                                            <div class="mb-3">
                                                <label for="collect_amount_amount" class="form-label">{{ translate('Amount') }} <span class="text-danger">*</span></label>
                                                <input type="number" step="0.01" min="0.01" name="amount" id="collect_amount_amount" class="form-control" required placeholder="0.00">
                                                @if($providerPaysCompany && $collectFormMax > 0.009)
                                                    <small class="d-block text-muted mt-1 fz-11">{{ translate('Booking_settlement_suggested_max_collect') }}: {{ with_currency_symbol($collectFormMax) }}</small>
                                                @endif
                                            </div>
                                            <div class="row g-2">
                                                @include('bookingmodule::admin.booking.partials._admin-company-inflow-payment-method', [
                                                    'instanceId' => 'collect-provider-' . $provider->id,
                                                    'advancePaymentMethodGroups' => $advancePaymentMethodGroups ?? [],
                                                    'advancePmDisabled' => false,
                                                    'advancePmSelected' => '',
                                                ])
                                            </div>
                                            <div class="mb-3 mt-2">
                                                <label for="collect_company_inflow_note" class="form-label">{{ translate('Reference_Note') }} <span class="text-muted small">({{ translate('Optional') }})</span></label>
                                                <textarea name="company_inflow_note" id="collect_company_inflow_note" class="form-control" rows="2" maxlength="2000" placeholder="{{ translate('Optional_note') }}"></textarea>
                                                <small class="text-muted d-block mt-1 fz-11">{{ translate('Reference_note_can_fill_transaction_field') }}</small>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                            <button type="submit" class="btn btn--primary">{{ translate('Collect_Amount') }}</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="addPaymentToProviderModal" tabindex="-1" aria-labelledby="addPaymentToProviderModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <form action="{{ route('admin.provider.details.add_payment', $provider->id) }}" method="post">
                                        @csrf
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="addPaymentToProviderModalLabel">{{ translate('Add_Payment_to_Provider') }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p class="text-muted small mb-3">{{ translate('Record_a_payment_sent_to_provider._It_will_be_added_as_OUT_in_ledger.') }}</p>
                                            <p class="small text-body-secondary mb-3">{{ translate('Add_payment_to_provider_advance_hint') }}</p>
                                            @if($addPaymentModalMaxLedger > 0.009)
                                                <p class="small mb-2"><span class="text-muted">{{ translate('Provider_ledger_receivable_current') }}:</span> <span class="fw-semibold">{{ with_currency_symbol($addPaymentModalMaxLedger) }}</span></p>
                                            @else
                                                <p class="small text-warning mb-2">{{ translate('Add_payment_to_provider_zero_receivable_advance') }}</p>
                                            @endif
                                            <div class="mb-3">
                                                <label for="add_payment_amount" class="form-label">{{ translate('Amount') }} <span class="text-danger">*</span></label>
                                                <input type="number" step="0.01" min="0.01" name="amount" id="add_payment_amount" class="form-control" required placeholder="0.00">
                                                @if($companyPaysProvider && $addPaymentFormMax > 0.009)
                                                    <small class="d-block text-muted mt-1 fz-11">{{ translate('Booking_settlement_suggested_max_payout') }}: {{ with_currency_symbol($addPaymentFormMax) }}</small>
                                                @endif
                                            </div>
                                            <div class="mb-3">
                                                <label for="add_payment_transaction_id" class="form-label">{{ translate('Transaction_ID') }}</label>
                                                <input type="text" name="transaction_id" id="add_payment_transaction_id" class="form-control" maxlength="255" placeholder="{{ translate('e.g._bank_reference') }}">
                                            </div>
                                            <div class="mb-3">
                                                <label for="add_payment_reference_note" class="form-label">{{ translate('Reference_Note') }}</label>
                                                <textarea name="reference_note" id="add_payment_reference_note" class="form-control" rows="2" maxlength="500" placeholder="{{ translate('Optional_note') }}"></textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                            <button type="submit" class="btn btn--primary">{{ translate('Add_Payment') }}</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="revertProviderSettlementModal" tabindex="-1" aria-labelledby="revertProviderSettlementModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0 shadow">
                                    <div class="modal-header border-bottom-0 pb-0">
                                        <h5 class="modal-title d-flex align-items-center gap-2 text-danger fz-16 mb-0" id="revertProviderSettlementModalLabel">
                                            <span class="material-symbols-outlined" aria-hidden="true">undo</span>
                                            {{ translate('Revert_provider_settlement') }}
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                                    </div>
                                    <div class="modal-body pt-2">
                                        <div class="alert alert-warning mb-3 fz-12" role="alert" id="revertProviderSettlementConfirmPayout">
                                            {{ translate('Revert_provider_settlement_confirm_payout') }}
                                        </div>
                                        <div class="alert alert-warning mb-3 fz-12 d-none" role="alert" id="revertProviderSettlementConfirmCollect">
                                            {{ translate('Revert_provider_settlement_confirm_collect') }}
                                        </div>
                                        <p class="text-muted fz-12 mb-0 fw-medium" id="revertProviderSettlementSummary"></p>
                                    </div>
                                    <div class="modal-footer border-top-0 pt-0">
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                        <form method="post" action="{{ route('admin.provider.details.revert_settlement_payment', $provider->id) }}" class="d-inline" id="revertProviderSettlementForm">
                                            @csrf
                                            <input type="hidden" name="ledger_id" id="revertProviderSettlementLedgerId" value="">
                                            <button type="submit" class="btn btn-danger">{{ translate('Revert_provider_settlement') }}</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <script>
                            (function () {
                                var confirmEl = document.getElementById('revertProviderSettlementModal');
                                if (!confirmEl) return;
                                confirmEl.addEventListener('show.bs.modal', function (event) {
                                    var trigger = event.relatedTarget;
                                    var idField = document.getElementById('revertProviderSettlementLedgerId');
                                    var summary = document.getElementById('revertProviderSettlementSummary');
                                    var payoutNote = document.getElementById('revertProviderSettlementConfirmPayout');
                                    var collectNote = document.getElementById('revertProviderSettlementConfirmCollect');
                                    if (!trigger || !idField) return;
                                    var kind = trigger.getAttribute('data-kind') || 'payout';
                                    idField.value = trigger.getAttribute('data-ledger-id') || '';
                                    if (summary) summary.textContent = trigger.getAttribute('data-amount-line') || '';
                                    if (payoutNote) payoutNote.classList.toggle('d-none', kind !== 'payout');
                                    if (collectNote) collectNote.classList.toggle('d-none', kind !== 'collect');
                                });
                                var form = document.getElementById('revertProviderSettlementForm');
                                if (form) {
                                    form.addEventListener('submit', function () {
                                        var btn = form.querySelector('button[type="submit"]');
                                        if (btn) {
                                            if (btn.disabled) return false;
                                            btn.disabled = true;
                                        }
                                        return true;
                                    });
                                }
                            })();
                        </script>

                        <div class="modal fade" id="providerPaymentReminderWaModal" tabindex="-1" aria-labelledby="providerPaymentReminderWaModalLabel" aria-hidden="true"
                             data-preview-url="{{ route('admin.provider.details.whatsapp.provider_payment_reminder.preview', $provider->id) }}">
                            <div class="modal-dialog modal-dialog-centered modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="providerPaymentReminderWaModalLabel">{{ translate('Send_payment_reminder_to_provider') }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="text-muted small mb-2">{{ translate('WhatsApp_payment_reminder_modal_intro') }}</p>
                                        <p class="small mb-2"><span class="text-muted">{{ translate('phone') }}:</span> <span class="fw-semibold" id="pk-provider-reminder-phone">—</span></p>
                                        <div class="border rounded p-3 bg-light" style="white-space: pre-wrap; min-height: 4rem;" id="pk-provider-reminder-preview">{{ translate('Loading…') }}</div>
                                        <p class="text-danger small mt-2 d-none" id="pk-provider-reminder-err"></p>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                                        <form method="post" action="{{ route('admin.provider.details.whatsapp.provider_payment_reminder.send', $provider->id) }}" class="d-inline" id="pk-provider-reminder-send-form">
                                            @csrf
                                            <button type="submit" class="btn btn--primary" id="pk-provider-reminder-submit">{{ translate('Send') }}</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="waLedgerSendResultModal" tabindex="-1" aria-labelledby="waLedgerSendResultModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="waLedgerSendResultModalLabel" data-role="result-title">{{ translate('WhatsApp_message_sent_modal_title') }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="mb-0" id="waLedgerSendResultMessage"></p>
                                    </div>
                                    <div class="modal-footer flex-wrap gap-2">
                                        <a href="#" class="btn btn--primary d-none" id="waLedgerSendResultChatBtn">{{ translate('WhatsApp_view_chat_inbox') }}</a>
                                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('close') }}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    {{-- "How the net balance is calculated" → entries behind a figure --}}
    <div class="modal fade" id="pkBalanceEntriesModal" tabindex="-1" aria-labelledby="pkBalanceEntriesModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="pkBalanceEntriesModalTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="pkBalanceEntriesState" class="text-center text-muted small py-4">{{ translate('Loading') }}…</div>
                    <div class="table-responsive d-none" id="pkBalanceEntriesTableWrap">
                        <table class="table table-sm align-middle mb-0 pk-balance-table">
                            <thead><tr id="pkBalanceEntriesHead"></tr></thead>
                            <tbody id="pkBalanceEntriesBody"></tbody>
                            <tfoot><tr class="fw-semibold" id="pkBalanceEntriesFoot"></tr></tfoot>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn--secondary btn-sm" data-bs-dismiss="modal">{{ translate('close') }}</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        "use strict";
        (function () {
            var modalEl = document.getElementById('pkBalanceEntriesModal');
            if (!modalEl) return;
            var url = @json(route('admin.provider.details.payment_balance_entries', $provider->id));
            @php
                $pkBalanceLabels = [
                    'loading' => translate('Loading') . '…',
                    'empty' => translate('No_data_found'),
                    'error' => translate('something_went_wrong'),
                    'date' => translate('Date'),
                    'booking' => translate('Booking'),
                    'commission' => translate('Commission'),
                    'received' => translate('Received_by_company'),
                    'amount' => translate('Amount'),
                    'total' => translate('Total'),
                    'method' => translate('payment_method'),
                    'txn' => translate('Transaction_ID'),
                    'reference' => translate('Reference'),
                    'entry_by' => translate('Entry_by'),
                    'repeat' => translate('Repeat'),
                ];
            @endphp
            var L = @json($pkBalanceLabels);
            var titleEl = document.getElementById('pkBalanceEntriesModalTitle');
            var stateEl = document.getElementById('pkBalanceEntriesState');
            var wrapEl = document.getElementById('pkBalanceEntriesTableWrap');
            var headEl = document.getElementById('pkBalanceEntriesHead');
            var bodyEl = document.getElementById('pkBalanceEntriesBody');
            var footEl = document.getElementById('pkBalanceEntriesFoot');
            var reqSeq = 0;

            function cell(text, cls) {
                var td = document.createElement('td');
                if (cls) td.className = cls;
                td.textContent = text == null ? '' : String(text);
                return td;
            }
            function headCell(text, cls) {
                var th = document.createElement('th');
                th.className = 'text-nowrap ' + (cls || '');
                th.textContent = text;
                return th;
            }
            function showState(msg) {
                wrapEl.classList.add('d-none');
                stateEl.textContent = msg;
                stateEl.classList.remove('d-none');
            }
            function render(data) {
                headEl.innerHTML = '';
                bodyEl.innerHTML = '';
                footEl.innerHTML = '';
                if (!data.rows || !data.rows.length) {
                    showState(L.empty);
                    return;
                }
                var cols;
                if (data.kind === 'bookings') {
                    var isDirect = data.type === 'direct';
                    headEl.append(headCell(L.date), headCell(L.booking), headCell(L.commission, 'text-end'));
                    if (isDirect) headEl.append(headCell(L.received, 'text-end'));
                    headEl.append(headCell(L.amount, 'text-end'));
                    cols = isDirect ? 5 : 4;
                    data.rows.forEach(function (r) {
                        var tr = document.createElement('tr');
                        tr.appendChild(cell(r.date, 'pk-bt-nowrap'));
                        var td = document.createElement('td');
                        td.className = 'pk-bt-nowrap';
                        var a = document.createElement('a');
                        a.href = r.booking_url;
                        a.target = '_blank';
                        a.rel = 'noopener noreferrer';
                        a.className = 'fw-semibold text-decoration-none';
                        a.textContent = r.readable_id;
                        td.appendChild(a);
                        if (r.is_repeat) {
                            var b = document.createElement('span');
                            b.className = 'badge bg-light text-muted border ms-1';
                            b.textContent = L.repeat;
                            td.appendChild(b);
                        }
                        tr.appendChild(td);
                        tr.appendChild(cell(r.commission, 'text-end pk-bt-nowrap'));
                        if (isDirect) tr.appendChild(cell(r.received, 'text-end pk-bt-nowrap'));
                        tr.appendChild(cell(r.amount, 'text-end pk-bt-nowrap fw-semibold'));
                        bodyEl.appendChild(tr);
                    });
                } else {
                    headEl.append(headCell(L.date), headCell(L.method), headCell(L.txn), headCell(L.reference), headCell(L.entry_by), headCell(L.amount, 'text-end'));
                    cols = 6;
                    data.rows.forEach(function (r) {
                        var tr = document.createElement('tr');
                        var dateTd = cell(r.date, 'pk-bt-nowrap');
                        if (r.date_full) dateTd.title = r.date_full;
                        tr.appendChild(dateTd);
                        var methodTd = cell(r.method, 'pk-bt-ellipsis');
                        methodTd.title = r.method;
                        tr.appendChild(methodTd);
                        tr.appendChild(cell(r.transaction_id, 'pk-bt-nowrap pk-bt-muted'));
                        var refTd = cell(r.reference, 'pk-bt-ellipsis pk-bt-muted');
                        refTd.title = r.reference;
                        tr.appendChild(refTd);
                        tr.appendChild(cell(r.entry_by, 'pk-bt-ellipsis'));
                        tr.appendChild(cell(r.amount, 'text-end pk-bt-nowrap fw-semibold'));
                        bodyEl.appendChild(tr);
                    });
                }
                var totalLabel = cell(L.total, 'text-end');
                totalLabel.colSpan = cols - 1;
                footEl.appendChild(totalLabel);
                footEl.appendChild(cell(data.total, 'text-end pk-bt-nowrap'));
                stateEl.classList.add('d-none');
                wrapEl.classList.remove('d-none');
            }

            document.addEventListener('click', function (e) {
                var btn = e.target && e.target.closest ? e.target.closest('.js-pk-balance-view') : null;
                if (!btn) return;
                e.preventDefault();
                var type = btn.getAttribute('data-pk-balance-type');
                titleEl.textContent = btn.getAttribute('data-pk-balance-title') || '';
                showState(L.loading);
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                var seq = ++reqSeq;
                fetch(url + '?type=' + encodeURIComponent(type), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (res) {
                    if (!res.ok) throw new Error('http_' + res.status);
                    return res.json();
                }).then(function (data) {
                    if (seq !== reqSeq) return;
                    if (!data || !data.ok) throw new Error('bad_payload');
                    render(data);
                }).catch(function () {
                    if (seq !== reqSeq) return;
                    showState(L.error);
                });
            });
        })();
        (function () {
            var wrap = document.querySelector('.pk-payment-subtabs-wrap[data-pk-scroll-provider-id]');
            if (wrap) {
                var providerId = String(wrap.getAttribute('data-pk-scroll-provider-id') || '');
                var scrollKey = 'pk_payment_subtab_scroll_' + providerId;
                function applyStoredScroll() {
                    var raw = sessionStorage.getItem(scrollKey);
                    if (raw === null) return;
                    sessionStorage.removeItem(scrollKey);
                    var y = parseInt(raw, 10);
                    if (isNaN(y) || y < 0) return;
                    window.scrollTo(0, y);
                    requestAnimationFrame(function () {
                        window.scrollTo(0, y);
                    });
                }
                if (document.readyState === 'complete') {
                    applyStoredScroll();
                } else {
                    window.addEventListener('load', applyStoredScroll);
                }
                wrap.addEventListener('click', function (e) {
                    var a = e.target && e.target.closest ? e.target.closest('a.js-pk-payment-subtab') : null;
                    if (!a || !wrap.contains(a)) return;
                    var y = window.pageYOffset || document.documentElement.scrollTop || 0;
                    try {
                        sessionStorage.setItem(scrollKey, String(Math.round(y)));
                    } catch (err) { /* ignore */ }
                });
            }
        })();
        (function () {
            if (typeof bootstrap === 'undefined' || !bootstrap.Popover) return;
            document.querySelectorAll('.pk-payment-widget-info-btn[data-pk-popover-src]').forEach(function (btn) {
                var srcId = btn.getAttribute('data-pk-popover-src');
                var title = btn.getAttribute('data-pk-popover-title') || '';
                var srcEl = srcId ? document.getElementById(srcId) : null;
                if (!srcEl) return;
                new bootstrap.Popover(btn, {
                    container: 'body',
                    placement: 'auto',
                    html: true,
                    sanitize: false,
                    trigger: 'click',
                    title: title,
                    content: srcEl.innerHTML,
                    customClass: 'pk-payment-widget-popover',
                });
                btn.addEventListener('show.bs.popover', function () {
                    document.querySelectorAll('.pk-payment-widget-info-btn[data-pk-popover-src]').forEach(function (other) {
                        if (other === btn) return;
                        var inst = bootstrap.Popover.getInstance(other);
                        if (inst) inst.hide();
                    });
                });
            });
        })();
        var pkAdminAdvanceMethodConfig = @json(\Modules\BookingModule\Services\AdminCompanyInflowPaymentService::fieldConfigMapFromGroups($advancePaymentMethodGroups ?? []));

        function pkApmRenderDynamic($scope, selectedKey, $form, opts) {
            opts = opts || {};
            var useInitial = !!opts.useInitial;
            var $box = $scope.find('.pk-apm-dynamic-fields');
            $box.empty();
            if (!selectedKey || !pkAdminAdvanceMethodConfig[selectedKey]) return;
            var fields = (pkAdminAdvanceMethodConfig[selectedKey].fields || []);
            fields.forEach(function (f) {
                var fid = 'pkdyn-col-' + String(f.name || '').replace(/[^a-zA-Z0-9_-]/g, '_');
                var $col = $('<div class="col-md-6"></div>');
                var $grp = $('<div class="mb-0"></div>');
                var req = !!f.required;
                var $label = $('<label class="form-label" for="' + fid + '"></label>').text(f.label || '');
                if (req) $label.append(' <span class="text-danger">*</span>');
                var $input = $('<input type="text" class="form-control" autocomplete="off">')
                    .attr('id', fid).attr('name', f.input_name || '').attr('placeholder', f.placeholder || '');
                if (req) $input.attr('required', 'required');
                $grp.append($label).append($input);
                $col.append($grp);
                $box.append($col);
            });
        }
        function pkApmTier2Visibility($scope) {
            var t1 = $scope.find('.pk-apm-tier1:checked').val();
            $scope.find('.pk-apm-tier2-digital-wrap').toggleClass('d-none', t1 !== 'digital');
            $scope.find('.pk-apm-tier2-offline-wrap').toggleClass('d-none', t1 !== 'offline');
        }
        function pkApmUpdateHidden($scope) {
            var t1 = $scope.find('.pk-apm-tier1:checked').val();
            var v = '';
            if (t1 === 'cas') v = 'cash_after_service';
            else if (t1 === 'digital') v = ($scope.find('.pk-apm-tier2-digital:checked').val() || '').trim();
            else if (t1 === 'offline') v = ($scope.find('.pk-apm-tier2-offline:checked').val() || '').trim();
            $scope.find('.pk-apm-hidden').val(v);
        }
        function pkApmSync($scope, $form, opts) {
            opts = opts || {};
            pkApmUpdateHidden($scope);
            var v = ($scope.find('.pk-apm-hidden').val() || '').trim();
            pkApmRenderDynamic($scope, v, $form, { useInitial: !!opts.hydrateFromInitial });
        }
        function pkApmInitScope($scope, $form) {
            $scope.find('.pk-apm-tier1').off('change.pkApmCol').on('change.pkApmCol', function (e, payload) {
                var hydrate = payload && payload.hydrateFromInitial;
                if (!hydrate) {
                    $scope.find('.pk-apm-tier2-digital').prop('checked', false);
                    $scope.find('.pk-apm-tier2-offline').prop('checked', false);
                }
                var t1 = $scope.find('.pk-apm-tier1:checked').val();
                pkApmTier2Visibility($scope);
                if (!hydrate && t1 === 'digital' && $scope.find('.pk-apm-tier2-digital').length === 1) {
                    $scope.find('.pk-apm-tier2-digital').first().prop('checked', true);
                }
                if (!hydrate && t1 === 'offline' && $scope.find('.pk-apm-tier2-offline').length === 1) {
                    $scope.find('.pk-apm-tier2-offline').first().prop('checked', true);
                }
                pkApmSync($scope, $form, { hydrateFromInitial: !!hydrate });
            });
            $scope.find('.pk-apm-tier2-digital, .pk-apm-tier2-offline').off('change.pkApmCol').on('change.pkApmCol', function () {
                pkApmSync($scope, $form, {});
            });
        }
        function pkApmBindCollectForm() {
            var $form = $('#collect-from-provider-form');
            if (!$form.length) return;
            $form.find('.pk-apm-scope').each(function () {
                var $scope = $(this);
                pkApmInitScope($scope, $form);
                pkApmTier2Visibility($scope);
                pkApmSync($scope, $form, {});
            });
        }
        $('#collectAmountFromProviderModal').on('shown.bs.modal', function () {
            pkApmBindCollectForm();
        });
        $('#collect-from-provider-form').on('submit', function () {
            var $form = $(this);
            var $sc = $form.find('.pk-apm-scope').first();
            if ($sc.length) {
                pkApmUpdateHidden($sc);
            }
        });
        (function () {
            var modal = document.getElementById('providerPaymentReminderWaModal');
            if (!modal || typeof fetch === 'undefined') return;
            var previewEl = document.getElementById('pk-provider-reminder-preview');
            var errEl = document.getElementById('pk-provider-reminder-err');
            var phoneEl = document.getElementById('pk-provider-reminder-phone');
            var submitBtn = document.getElementById('pk-provider-reminder-submit');
            function csrf() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            }
            modal.addEventListener('show.bs.modal', function () {
                if (previewEl) previewEl.textContent = @json(translate('Loading…'));
                if (errEl) { errEl.textContent = ''; errEl.classList.add('d-none'); }
                if (phoneEl) phoneEl.textContent = '—';
                if (submitBtn) submitBtn.disabled = true;
                var url = modal.getAttribute('data-preview-url');
                if (!url || !previewEl) return;
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf(),
                        'Accept': 'application/json'
                    },
                    body: '{}'
                }).then(function (r) { return r.json(); }).then(function (data) {
                    if (phoneEl) phoneEl.textContent = data.phone || '—';
                    if (data.ok) {
                        if (previewEl) previewEl.textContent = data.body || '';
                        if (submitBtn) submitBtn.disabled = false;
                    } else {
                        if (previewEl) previewEl.textContent = '';
                        if (errEl) {
                            errEl.textContent = data.message || data.error || '';
                            errEl.classList.remove('d-none');
                        }
                    }
                }).catch(function () {
                    if (previewEl) previewEl.textContent = '';
                    if (errEl) {
                        errEl.textContent = @json(translate('WhatsApp_payment_reminder_failed'));
                        errEl.classList.remove('d-none');
                    }
                });
            });
        })();
        (function () {
            var sendForm = document.getElementById('pk-provider-reminder-send-form');
            var resultModalEl = document.getElementById('waLedgerSendResultModal');
            if (!sendForm || !resultModalEl || typeof bootstrap === 'undefined') return;
            function csrf() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            }
            var titleOk = @json(translate('WhatsApp_message_sent_modal_title'));
            var titleFail = @json(translate('WhatsApp_message_send_failed_modal_title'));
            sendForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var submitBtn = document.getElementById('pk-provider-reminder-submit');
                if (submitBtn) submitBtn.disabled = true;
                var fd = new FormData(sendForm);
                fetch(sendForm.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf(),
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: fd,
                    credentials: 'same-origin'
                }).then(function (r) {
                    return r.json().then(function (data) {
                        return { status: r.status, data: data };
                    });
                }).then(function (pack) {
                    var data = pack.data || {};
                    var reminderEl = document.getElementById('providerPaymentReminderWaModal');
                    if (reminderEl) {
                        var inst = bootstrap.Modal.getInstance(reminderEl);
                        if (inst) inst.hide();
                    }
                    var titleEl = resultModalEl.querySelector('[data-role="result-title"]');
                    var msgEl = document.getElementById('waLedgerSendResultMessage');
                    var chatBtn = document.getElementById('waLedgerSendResultChatBtn');
                    if (titleEl) titleEl.textContent = data.ok ? titleOk : titleFail;
                    if (msgEl) msgEl.textContent = data.message || '';
                    if (chatBtn) {
                        if (data.ok && data.show_chat_link && data.chat_url) {
                            chatBtn.href = data.chat_url;
                            chatBtn.classList.remove('d-none');
                        } else {
                            chatBtn.classList.add('d-none');
                            chatBtn.removeAttribute('href');
                        }
                    }
                    var rm = bootstrap.Modal.getOrCreateInstance(resultModalEl);
                    rm.show();
                }).catch(function () {
                    var reminderEl = document.getElementById('providerPaymentReminderWaModal');
                    if (reminderEl) {
                        var inst = bootstrap.Modal.getInstance(reminderEl);
                        if (inst) inst.hide();
                    }
                    var titleEl = resultModalEl.querySelector('[data-role="result-title"]');
                    var msgEl = document.getElementById('waLedgerSendResultMessage');
                    var chatBtn = document.getElementById('waLedgerSendResultChatBtn');
                    if (titleEl) titleEl.textContent = titleFail;
                    if (msgEl) msgEl.textContent = @json(translate('WhatsApp_payment_reminder_failed'));
                    if (chatBtn) chatBtn.classList.add('d-none');
                    bootstrap.Modal.getOrCreateInstance(resultModalEl).show();
                }).finally(function () {
                    if (submitBtn) submitBtn.disabled = false;
                });
            });
        })();
    </script>
@endpush
