@extends('adminmodule::layouts.new-master')

@section('title', translate('Razorpay_payment'))

@php
    $tab = in_array(($tab ?? 'generate'), ['status', 'refunds', 'payouts'], true) ? $tab : 'generate';
    $openGenerateModal = (bool) ($openGenerateModal ?? false);
    $openLinkDetail = $openLinkDetail ?? null;
    $startPurpose = old('purpose', $prefill['purpose'] ?? 'booking');
    if (! in_array($startPurpose, ['booking', 'lead_confirmation', 'provider_collect'], true)) {
        $startPurpose = 'booking';
    }
@endphp

@section('content')
    <div class="main-content">
        <div class="container-fluid pl-page">
            @php
                $balanceAmount = is_array($razorpayBalance ?? null) ? ($razorpayBalance['amount'] ?? null) : null;
            @endphp
            <div class="pl-head">
                <div class="pl-head-copy">
                    <h2 class="page-title mb-0">{{ translate('Razorpay_payment') }}</h2>
                </div>
                @if($tab === 'generate')
                    <div class="pl-head-actions">
                        <button type="button" class="btn btn--primary pl-generate-btn" data-bs-toggle="modal" data-bs-target="#generatePaymentLinkModal">
                            <span class="material-icons">add</span>
                            {{ translate('Generate_payment_link') }}
                        </button>
                    </div>
                @elseif($tab === 'payouts')
                    <div class="pl-head-actions">
                        <button type="button" class="btn btn--primary pl-generate-btn" data-bs-toggle="modal" data-bs-target="#sendMoneyModal">
                            <span class="material-icons">payments</span>
                            {{ translate('Send_money') }}
                        </button>
                    </div>
                @endif
            </div>

            <div class="pl-tabs" role="tablist">
                <a href="{{ route('admin.payments.index', ['tab' => 'generate']) }}" class="pl-tab {{ $tab === 'generate' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'generate' ? 'true' : 'false' }}">{{ translate('Generate_payment_link') }}</a>
                <a href="{{ route('admin.payments.index', ['tab' => 'status']) }}" class="pl-tab {{ $tab === 'status' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'status' ? 'true' : 'false' }}">{{ translate('Payments') }}</a>
                <a href="{{ route('admin.payments.index', ['tab' => 'refunds']) }}" class="pl-tab {{ $tab === 'refunds' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'refunds' ? 'true' : 'false' }}">{{ translate('Refunds') }}</a>
                <a href="{{ route('admin.payments.index', ['tab' => 'payouts']) }}" class="pl-tab {{ $tab === 'payouts' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'payouts' ? 'true' : 'false' }}">{{ translate('Send_money') }}</a>
            </div>

            <p class="pl-sub pl-tab-hint">{{ $tab === 'status' ? translate('Payment_status_hint') : ($tab === 'refunds' ? translate('Refunds_hint') : ($tab === 'payouts' ? translate('Payouts_hint') : translate('Payment_Links_hint'))) }}</p>

            <div class="pl-widgets pl-widgets--tab">
                @if($tab === 'status')
                    @php
                        $statusQuery = [
                            'tab' => 'status',
                            'search' => $search ?: null,
                            'source' => ($source ?? 'all') !== 'all' ? $source : null,
                            'method' => ($method ?? 'all') !== 'all' ? $method : null,
                            'period' => ($period ?? 'all') !== 'all' ? $period : null,
                            'date_from' => $dateFrom ?: null,
                            'date_to' => $dateTo ?: null,
                        ];
                    @endphp
                    <a href="{{ route('admin.payments.index', array_filter($statusQuery + ['pay_status' => 'received'])) }}" class="pl-widget pl-widget--received {{ ($payStatus ?? 'received') === 'received' ? 'is-active' : '' }}">
                        <span>{{ translate('Received') }}</span>
                        <b>{{ $razorpaySummary['received'] ?? 0 }}</b>
                        <small>{{ translate('Captured_payments') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($statusQuery + ['pay_status' => 'failed'])) }}" class="pl-widget pl-widget--failed {{ ($payStatus ?? '') === 'failed' ? 'is-active' : '' }}">
                        <span>{{ translate('Failed') }}</span>
                        <b>{{ $razorpaySummary['failed'] ?? 0 }}</b>
                        <small>{{ translate('Did_not_complete') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', ['tab' => 'refunds']) }}" class="pl-widget pl-widget--refunded">
                        <span>{{ translate('Refunded') }}</span>
                        <b>{{ $razorpaySummary['refunded'] ?? 0 }}</b>
                        <small>{{ with_currency_symbol($razorpaySummary['refunded_amount'] ?? 0) }} {{ translate('Returned_to_customer') }}</small>
                    </a>
                    <div class="pl-widget pl-widget--amount">
                        <span>{{ translate('Amount_received') }}</span>
                        <b>{{ with_currency_symbol($razorpaySummary['received_amount'] ?? 0) }}</b>
                        <small>{{ translate('After_refunds') }}</small>
                    </div>
                    <div class="pl-widget pl-widget--balance">
                        <span>{{ translate('Current_balance') }}</span>
                        <b>{{ $balanceAmount !== null ? with_currency_symbol($balanceAmount) : '—' }}</b>
                        <small>{{ translate('Razorpay_account') }}</small>
                    </div>
                @elseif($tab === 'refunds')
                    @php
                        $refundQuery = [
                            'tab' => 'refunds',
                            'search' => $search ?: null,
                            'period' => ($period ?? 'all') !== 'all' ? $period : null,
                            'date_from' => $dateFrom ?: null,
                            'date_to' => $dateTo ?: null,
                        ];
                    @endphp
                    <a href="{{ route('admin.payments.index', array_filter($refundQuery + ['refund_status' => 'all'])) }}" class="pl-widget pl-widget--total {{ ($refundStatus ?? 'all') === 'all' ? 'is-active' : '' }}">
                        <span>{{ translate('Refunds') }}</span>
                        <b>{{ $razorpayRefundSummary['total'] ?? 0 }}</b>
                        <small>{{ translate('Refund_status') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($refundQuery + ['refund_status' => 'pending'])) }}" class="pl-widget pl-widget--pending {{ ($refundStatus ?? '') === 'pending' ? 'is-active' : '' }}">
                        <span>{{ translate('Pending_refunds') }}</span>
                        <b>{{ $razorpayRefundSummary['pending'] ?? 0 }}</b>
                        <small>{{ with_currency_symbol($razorpayRefundSummary['pending_amount'] ?? 0) }} {{ translate('Waiting_to_settle') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($refundQuery + ['refund_status' => 'processed'])) }}" class="pl-widget pl-widget--paid {{ ($refundStatus ?? '') === 'processed' ? 'is-active' : '' }}">
                        <span>{{ translate('Processed_refunds') }}</span>
                        <b>{{ $razorpayRefundSummary['processed'] ?? 0 }}</b>
                        <small>{{ with_currency_symbol($razorpayRefundSummary['processed_amount'] ?? 0) }} {{ translate('Refund_processed') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($refundQuery + ['refund_status' => 'failed'])) }}" class="pl-widget pl-widget--failed {{ ($refundStatus ?? '') === 'failed' ? 'is-active' : '' }}">
                        <span>{{ translate('Failed_refunds') }}</span>
                        <b>{{ $razorpayRefundSummary['failed'] ?? 0 }}</b>
                        <small>{{ translate('Did_not_complete') }}</small>
                    </a>
                    <div class="pl-widget pl-widget--amount">
                        <span>{{ translate('Refunded') }}</span>
                        <b>{{ with_currency_symbol($razorpayRefundSummary['processed_amount'] ?? 0) }}</b>
                        <small>{{ translate('Refund_processed') }}</small>
                    </div>
                @elseif($tab === 'payouts')
                    @php
                        $payoutQuery = [
                            'tab' => 'payouts',
                            'search' => $search ?: null,
                        ];
                    @endphp
                    <a href="{{ route('admin.payments.index', array_filter($payoutQuery + ['payout_status' => 'all'])) }}" class="pl-widget pl-widget--total {{ ($payoutStatus ?? 'all') === 'all' ? 'is-active' : '' }}">
                        <span>{{ translate('Send_money') }}</span>
                        <b>{{ $razorpayPayoutSummary['total'] ?? 0 }}</b>
                        <small>{{ translate('Payout_status') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($payoutQuery + ['payout_status' => 'processing'])) }}" class="pl-widget pl-widget--pending {{ in_array(($payoutStatus ?? ''), ['pending', 'issued', 'processing', 'queued'], true) ? 'is-active' : '' }}">
                        <span>{{ translate('Payout_pending') }}</span>
                        <b>{{ $razorpayPayoutSummary['pending'] ?? 0 }}</b>
                        <small>{{ with_currency_symbol($razorpayPayoutSummary['pending_amount'] ?? 0) }} {{ translate('Waiting_to_settle') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($payoutQuery + ['payout_status' => 'processed'])) }}" class="pl-widget pl-widget--paid {{ ($payoutStatus ?? '') === 'processed' ? 'is-active' : '' }}">
                        <span>{{ translate('Payout_processed') }}</span>
                        <b>{{ $razorpayPayoutSummary['processed'] ?? 0 }}</b>
                        <small>{{ with_currency_symbol($razorpayPayoutSummary['processed_amount'] ?? 0) }} {{ translate('Sent_to_customer') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($payoutQuery + ['payout_status' => 'failed'])) }}" class="pl-widget pl-widget--failed {{ ($payoutStatus ?? '') === 'failed' ? 'is-active' : '' }}">
                        <span>{{ translate('Payout_failed') }}</span>
                        <b>{{ $razorpayPayoutSummary['failed'] ?? 0 }}</b>
                        <small>{{ translate('Did_not_complete') }}</small>
                    </a>
                @else
                    @php
                        $linkQuery = [
                            'tab' => 'generate',
                            'search' => $search ?: null,
                            'purpose' => ($purpose ?? 'all') !== 'all' ? $purpose : null,
                        ];
                    @endphp
                    <a href="{{ route('admin.payments.index', array_filter($linkQuery + ['status' => 'all'])) }}" class="pl-widget pl-widget--total {{ ($status ?? 'all') === 'all' ? 'is-active' : '' }}">
                        <span>{{ translate('Total_links') }}</span>
                        <b>{{ $summary['total'] ?? 0 }}</b>
                        <small>{{ ($summary['pending'] ?? 0) }} {{ translate('Pending') }} · {{ ($summary['paid'] ?? 0) }} {{ translate('Paid') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($linkQuery + ['status' => 'pending'])) }}" class="pl-widget pl-widget--pending {{ ($status ?? '') === 'pending' ? 'is-active' : '' }}">
                        <span>{{ translate('Pending') }}</span>
                        <b>{{ $summary['pending'] ?? 0 }}</b>
                        <small>{{ with_currency_symbol($summary['pending_amount'] ?? 0) }} {{ translate('Waiting_to_collect') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($linkQuery + ['status' => 'paid'])) }}" class="pl-widget pl-widget--paid {{ ($status ?? '') === 'paid' ? 'is-active' : '' }}">
                        <span>{{ translate('Paid') }}</span>
                        <b>{{ $summary['paid'] ?? 0 }}</b>
                        <small>{{ with_currency_symbol($summary['paid_amount'] ?? 0) }} {{ translate('From_paid_links') }}</small>
                    </a>
                    <a href="{{ route('admin.payments.index', array_filter($linkQuery + ['status' => 'cancelled'])) }}" class="pl-widget pl-widget--cancelled {{ ($status ?? '') === 'cancelled' ? 'is-active' : '' }}">
                        <span>{{ translate('Cancelled') }}</span>
                        <b>{{ $summary['cancelled'] ?? 0 }}</b>
                        <small>{{ translate('Closed_unpaid') }}</small>
                    </a>
                    <div class="pl-widget pl-widget--amount">
                        <span>{{ translate('Amount_received') }}</span>
                        <b>{{ with_currency_symbol($summary['paid_amount'] ?? 0) }}</b>
                        <small>{{ translate('From_paid_links') }}</small>
                    </div>
                @endif
            </div>

            @if(session('success'))
                <div class="alert alert-success py-2">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger py-2">{{ session('error') }}</div>
            @endif
            @if($tab === 'status' && !empty($razorpayFetchError))
                <div class="alert alert-warning py-2">{{ translate('Razorpay_status_local_fallback') }}</div>
            @endif
            @if($tab === 'refunds' && !empty($razorpayFetchError))
                <div class="alert alert-warning py-2">{{ translate('Razorpay_refunds_local_fallback') }}</div>
            @endif

            @if($tab === 'status')
                @include('paymentmodule::admin.payment-links._status')
            @elseif($tab === 'refunds')
                @include('paymentmodule::admin.payment-links._refunds')
            @elseif($tab === 'payouts')
                @include('paymentmodule::admin.payment-links._payouts')
            @else
            <div class="card pl-card pl-filter-card mb-2">
                <div class="card-body">
                    <form method="GET" action="{{ route('admin.payments.index') }}" class="pl-filters pl-auto-filters" id="pl-generate-filters">
                        <input type="hidden" name="tab" value="generate">
                        <div class="pl-filter-field pl-filter-field--search">
                            <label>{{ translate('Search') }}</label>
                            <div class="pl-search-wrap">
                                <span class="material-icons">search</span>
                                <input type="search" name="search" class="form-control" value="{{ $search }}" placeholder="{{ translate('Search_payment_links') }}" autocomplete="off">
                            </div>
                        </div>
                        <div class="pl-filter-field">
                            <label>{{ translate('Purpose') }}</label>
                            <select name="purpose" class="form-select js-select">
                                <option value="all" @selected(($purpose ?? 'all') === 'all')>{{ translate('All') }}</option>
                                <option value="booking" @selected(($purpose ?? '') === 'booking')>{{ translate('Booking_payment') }}</option>
                                <option value="lead_confirmation" @selected(($purpose ?? '') === 'lead_confirmation')>{{ translate('Lead_confirmation') }}</option>
                                <option value="provider_collect" @selected(($purpose ?? '') === 'provider_collect')>{{ translate('Provider_collection') }}</option>
                            </select>
                        </div>
                        <div class="pl-filter-field">
                            <label>{{ translate('Status') }}</label>
                            <select name="status" class="form-select js-select">
                                <option value="all" @selected($status === 'all')>{{ translate('All') }}</option>
                                <option value="pending" @selected($status === 'pending')>{{ translate('Pending') }}</option>
                                <option value="paid" @selected($status === 'paid')>{{ translate('Paid') }}</option>
                                <option value="expired" @selected($status === 'expired')>{{ translate('Expired') }}</option>
                                <option value="cancelled" @selected($status === 'cancelled')>{{ translate('Cancelled') }}</option>
                                <option value="refunded" @selected($status === 'refunded')>{{ translate('Refunded') }}</option>
                            </select>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card pl-card pl-list-card">
                <div class="pl-list-scroll">
                    <table class="table table-striped table-hover table-sm align-middle mb-0 pl-list-table">
                        <thead>
                        <tr>
                            <th>{{ translate('Created_at') }}</th>
                            <th>{{ translate('Created_by') }}</th>
                            <th>{{ translate('Purpose') }}</th>
                            <th>{{ translate('Linked_record') }}</th>
                            <th>{{ translate('Payer') }}</th>
                            <th>{{ translate('Amount') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th>{{ translate('Note') }}</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($links as $item)
                            <tr>
                                <td class="text-nowrap">{{ $item->created_at?->format('d M, h:i A') }}</td>
                                <td title="{{ trim(($item->creator->first_name ?? '').' '.($item->creator->last_name ?? '')) }}">{{ trim(($item->creator->first_name ?? '').' '.($item->creator->last_name ?? '')) ?: '—' }}</td>
                                <td><span class="pl-pill pl-pill--{{ $item->purpose }}">{{ $item->purposeLabel() }}</span></td>
                                <td>
                                    @if(!empty($item->context_label))
                                        <a href="{{ $item->context_url }}">{{ $item->context_label }}</a>
                                    @else
                                        —
                                    @endif
                                    @if(!empty($item->applied_booking_label))
                                        <div class="pl-subline"><a href="{{ $item->applied_booking_url }}">{{ $item->applied_booking_label }}</a></div>
                                    @endif
                                </td>
                                <td title="{{ $item->payer_name }} {{ $item->payer_phone }}">
                                    <div class="pl-payer">{{ $item->payer_name }}</div>
                                    <div class="pl-subline">{{ $item->payer_phone ?: '—' }}</div>
                                </td>
                                <td class="text-nowrap">
                                    {{ with_currency_symbol($item->amount) }}
                                    @if(($item->refunded_amount ?? 0) > 0)
                                        <div class="pl-subline">{{ translate('Refunded') }} {{ with_currency_symbol($item->refunded_amount) }}</div>
                                    @endif
                                    @if(!empty($item->refund_status_label))
                                        <div class="pl-subline">{{ $item->refund_status_label }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="pl-status pl-status--{{ $item->status }}">{{ translate(ucfirst($item->status)) }}</span>
                                    @if(!empty($item->refund_status_label) && $item->status !== 'refunded')
                                        <div class="pl-subline">{{ $item->refund_status_label }}</div>
                                    @endif
                                </td>
                                <td title="{{ $item->note }}">{{ $item->note ?: '—' }}</td>
                                <td class="text-end text-nowrap">
                                    <div class="pl-row-actions">
                                        <button type="button" class="pl-action pl-copy" data-url="{{ $item->shareUrl() }}" title="{{ translate('Copy_link') }}" aria-label="{{ translate('Copy_link') }}">
                                            <span class="material-icons">content_copy</span>
                                            <span>{{ translate('Copy_link') }}</span>
                                        </button>
                                        <button type="button"
                                                class="pl-action pl-link-details"
                                                data-bs-toggle="modal"
                                                data-bs-target="#paymentLinkDetailModal"
                                                data-link='@json($item->detail ?? [])'
                                                title="{{ translate('Details') }}"
                                                aria-label="{{ translate('Details') }}">
                                            <span class="material-icons">visibility</span>
                                            <span>{{ translate('Details') }}</span>
                                        </button>
                                        @if($item->status === 'pending')
                                            <button type="button"
                                                    class="pl-action pl-action--success pl-whatsapp"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#whatsappPaymentLinkModal"
                                                    data-purpose="{{ $item->purpose }}"
                                                    data-name="{{ $item->payer_name }}"
                                                    data-phone="{{ $item->payer_phone }}"
                                                    data-payer-type="{{ $item->payer_type }}"
                                                    data-other-phones='@json($item->detail['whatsapp_other_phones'] ?? [])'
                                                    data-amount="{{ with_currency_symbol($item->amount) }}"
                                                    data-record="{{ $item->context_label ?: '—' }}"
                                                    data-url="{{ $item->shareUrl() }}"
                                                    data-send-url="{{ route('admin.payment-links.whatsapp', $item->id) }}"
                                                    data-template="{{ match($item->purpose) {
                                                        'lead_confirmation' => 'payment_link_booking_confirmation',
                                                        'provider_collect' => 'payment_link_provider_balance',
                                                        default => 'payment_link_customer_booking',
                                                    } }}"
                                                    title="{{ translate('WhatsApp_link') }}"
                                                    aria-label="{{ translate('WhatsApp_link') }}">
                                                <span class="material-icons">chat</span>
                                                <span>{{ translate('WhatsApp_link') }}</span>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">{{ translate('No_payment_links_yet') }}</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($links->hasPages())
                    <div class="card-body py-2">{{ $links->links() }}</div>
                @endif
            </div>
            @endif
        </div>
    </div>

    <div class="modal fade pl-colored-modal" id="generatePaymentLinkModal" tabindex="-1" aria-labelledby="generatePaymentLinkModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('admin.payment-links.store') }}" id="payment-link-form">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="generatePaymentLinkModalLabel">{{ translate('Generate_payment_link') }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">{{ translate('Purpose') }}</label>
                            <select name="purpose" id="pl-purpose" class="form-select js-select" data-dropdown-parent="#generatePaymentLinkModal" required>
                                <option value="booking" @selected($startPurpose === 'booking')>{{ translate('Booking_payment') }}</option>
                                <option value="lead_confirmation" @selected($startPurpose === 'lead_confirmation')>{{ translate('Lead_confirmation') }}</option>
                                <option value="provider_collect" @selected($startPurpose === 'provider_collect')>{{ translate('Provider_collection') }}</option>
                            </select>
                        </div>
                        <div class="mb-3" data-purpose-field="booking">
                            <label class="form-label">{{ translate('Booking') }}</label>
                            <select name="booking_id" id="pl-booking" class="form-select js-select js-select-manual" data-dropdown-parent="#generatePaymentLinkModal" data-placeholder="{{ translate('Search_booking') }}"></select>
                        </div>
                        <div class="mb-3 d-none" data-purpose-field="lead_confirmation">
                            <label class="form-label">{{ translate('Lead') }}</label>
                            <select name="lead_id" id="pl-lead" class="form-select js-select js-select-manual" data-dropdown-parent="#generatePaymentLinkModal" data-placeholder="{{ translate('Search_lead') }}"></select>
                        </div>
                        <div class="mb-3 d-none" data-purpose-field="provider_collect">
                            <label class="form-label">{{ translate('Provider') }}</label>
                            <select name="payer_id" id="pl-provider" class="form-select js-select js-select-manual" data-dropdown-parent="#generatePaymentLinkModal" data-placeholder="{{ translate('Search_provider') }}"></select>
                        </div>
                        <div class="row g-2">
                            <div class="col-5">
                                <label class="form-label">{{ translate('Amount') }}</label>
                                <input type="number" name="amount" id="pl-amount" class="form-control" min="1" step="0.01" value="{{ old('amount') }}" required>
                            </div>
                            <div class="col-7">
                                <label class="form-label">{{ translate('Note') }}</label>
                                <input type="text" name="note" class="form-control" maxlength="500" value="{{ old('note') }}" placeholder="{{ translate('Optional_purpose') }}">
                            </div>
                        </div>
                        <p class="pl-hint mb-0 mt-2" id="pl-hint">{{ translate('Payment_link_generate_hint') }}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                        <button type="submit" class="btn btn--primary">{{ translate('Generate_link') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade pl-colored-modal" id="whatsappPaymentLinkModal" tabindex="-1" aria-labelledby="whatsappPaymentLinkModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="whatsappPaymentLinkModalLabel">{{ translate('WhatsApp_link') }}</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <form method="POST" id="wa-pl-form" action="#">
                    @csrf
                    <div class="modal-body">
                        <p class="pl-hint mb-2">{{ translate('WhatsApp_payment_link_preview') }}</p>
                        <div class="mb-1"><strong id="wa-pl-template-name">—</strong></div>
                        <div class="pl-wa-share">
                            <div class="pl-wa-share__label">{{ translate('Send_WhatsApp_to') }}</div>
                            <div class="pl-wa-share__choices" id="wa-pl-choices"></div>
                            <div class="pl-wa-share__other d-none" id="wa-pl-other-wrap">
                                <input type="text" class="form-control" id="wa-pl-other-phone" maxlength="32" inputmode="tel" autocomplete="off" placeholder="{{ translate('Enter_the_other_customer_number') }}" aria-label="{{ translate('Other_number') }}">
                            </div>
                            <p class="pl-hint mb-0 d-none" id="wa-pl-other-hint"></p>
                            <p class="pl-wa-error d-none" id="wa-pl-phone-error"></p>
                        </div>
                        <input type="hidden" name="phone" id="wa-pl-phone-input" value="">
                        <div class="pl-hint mb-2" id="wa-pl-phone"></div>
                        <div class="pl-wa-preview" id="wa-pl-preview"></div>
                        <p class="pl-hint mt-2 mb-0 d-none" id="wa-pl-pending">{{ translate('WhatsApp_payment_link_pending_approval') }}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Close') }}</button>
                        <button type="submit" class="btn btn--primary" id="wa-pl-send">{{ translate('Send_WhatsApp') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if($tab === 'generate')
        @include('paymentmodule::admin.payment-links._link-detail-modal')
    @endif
    @if($tab === 'payouts')
        @include('paymentmodule::admin.payment-links._payout-modal')
    @endif

    <div class="modal fade pl-colored-modal" id="deletePaymentLinkModal" tabindex="-1" aria-labelledby="deletePaymentLinkModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deletePaymentLinkModalLabel">{{ translate('Cancel_link') }}</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-1">{{ translate('Cancel_payment_link_confirm') }}</p>
                    <p class="pl-hint mb-0" id="delete-payment-link-meta"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Keep_link') }}</button>
                    <form method="POST" action="#" id="delete-payment-link-form">
                        @csrf
                        <button type="submit" class="btn btn-danger">{{ translate('Cancel_link') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('css_or_js')
    <style>
        .pl-page { --pl-border: #e5e7eb; --pl-navy: #1d4e89; }
        .pl-head { display: flex; justify-content: space-between; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 8px; }
        .pl-head-copy { min-width: 0; }
        .pl-head .page-title { font-size: 1.1rem; line-height: 1.2; }
        .pl-head-actions { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .pl-sub { color: #6b7280; font-size: 12px; max-width: 46rem; }
        .pl-generate-btn { height: 32px; padding: 0 0.75rem; font-size: 0.76rem; display: inline-flex; align-items: center; gap: 0.25rem; flex-shrink: 0; }
        .pl-generate-btn .material-icons { font-size: 16px; }
        .pl-widgets { display: grid; grid-template-columns: repeat(auto-fit, minmax(148px, 1fr)); gap: 6px; margin: 0 0 8px; }
        .pl-tab-hint { margin: 0 0 8px; }
        .pl-widget { display: flex; flex-direction: column; justify-content: center; min-height: 68px; padding: 8px 10px; background: #fff; border: 1px solid var(--pl-border); border-radius: 10px; text-decoration: none; color: inherit; box-shadow: 0 1px 0 rgba(17, 24, 39, 0.03); }
        a.pl-widget:hover { filter: brightness(0.98); }
        .pl-widget.is-active { box-shadow: inset 0 0 0 1px currentColor; }
        .pl-widget span { color: #6b7280; font-size: 0.66rem; font-weight: 600; letter-spacing: 0.01em; }
        .pl-widget b { color: #111827; font-size: 0.95rem; font-weight: 700; line-height: 1.2; margin-top: 1px; }
        .pl-widget small { color: #6b7280; font-size: 0.64rem; line-height: 1.25; margin-top: 2px; }
        .pl-widget--total { background: #eef4fb; border-color: #c9d9ee; color: #1d4e89; }
        .pl-widget--total span, .pl-widget--total b { color: #1d4e89; }
        .pl-widget--pending { background: #fff6ea; border-color: #f3d7ad; color: #b45309; }
        .pl-widget--pending span, .pl-widget--pending b { color: #b45309; }
        .pl-widget--paid, .pl-widget--received { background: #eef8f2; border-color: #b7e0c6; color: #0f7a3a; }
        .pl-widget--paid span, .pl-widget--paid b, .pl-widget--received span, .pl-widget--received b { color: #0f7a3a; }
        .pl-widget--cancelled { background: #f4f5f7; border-color: #d7dbe2; color: #4b5563; }
        .pl-widget--cancelled span, .pl-widget--cancelled b { color: #4b5563; }
        .pl-widget--failed, .pl-widget--refunded { background: #fdf1f0; border-color: #f0c2be; color: #b42318; }
        .pl-widget--failed span, .pl-widget--failed b, .pl-widget--refunded span, .pl-widget--refunded b { color: #b42318; }
        .pl-widget--amount { background: #eef4fb; border-color: #c9d9ee; color: #1d4e89; }
        .pl-widget--amount span, .pl-widget--amount b { color: #1d4e89; }
        .pl-widget--balance { background: #f3f7fc; border-color: #d5e2f2; color: #1d4e89; }
        .pl-widget--balance span, .pl-widget--balance b { color: #1d4e89; }
        .pl-tabs { display: inline-flex; gap: 3px; margin: 0 0 8px; padding: 3px; background: #fff; border: 1px solid var(--pl-border); border-radius: 10px; }
        .pl-tab { display: inline-flex; align-items: center; height: 30px; padding: 0 12px; border: 0; border-radius: 8px; background: transparent; color: #4b5563; font-size: 0.76rem; font-weight: 600; text-decoration: none; }
        .pl-tab:hover { background: #f3f4f6; color: #111827; }
        .pl-tab.is-active { background: var(--pl-navy); color: #fff; }
        .pl-txid { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.7rem; }
        .pl-detail-dialog { max-width: 460px; }
        .pl-detail-body { padding: 0.75rem 0.85rem 0.35rem; }
        .pl-detail-hero { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 0.65rem; }
        .pl-detail-amount { font-size: 1.15rem; font-weight: 700; color: #111827; line-height: 1.2; }
        .pl-detail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.4rem 0.7rem; }
        .pl-detail-item { min-width: 0; }
        .pl-detail-item span { display: block; color: #6b7280; font-size: 0.66rem; font-weight: 600; }
        .pl-detail-item b { display: block; color: #111827; font-size: 0.75rem; font-weight: 600; word-break: break-word; }
        .pl-detail-item--wide { grid-column: 1 / -1; }
        #razorpayPaymentDetailModal .modal-header { padding-left: 0.85rem; padding-right: 0.85rem; }
        #razorpayPaymentDetailModal .modal-title { font-size: 0.95rem; }
        #razorpayPaymentDetailModal .modal-footer .btn { height: 32px; padding: 0 0.7rem; font-size: 0.78rem; }
        #paymentLinkDetailModal .modal-header { padding-left: 0.85rem; padding-right: 0.85rem; }
        #paymentLinkDetailModal .modal-title { font-size: 0.95rem; }
        #paymentLinkDetailModal .pl-detail-hero { margin-bottom: 0.55rem; }
        #paymentLinkDetailModal .pl-detail-pills { display: inline-flex; align-items: center; gap: 4px; flex-wrap: wrap; justify-content: flex-end; }
        #paymentLinkDetailModal .pl-detail-table-wrap { border: 1px solid #e5e7eb; border-radius: 10px; overflow: hidden; }
        #paymentLinkDetailModal .pl-detail-table { width: 100%; margin: 0; border-collapse: collapse; }
        #paymentLinkDetailModal .pl-detail-table th,
        #paymentLinkDetailModal .pl-detail-table td { padding: 0.38rem 0.6rem; vertical-align: middle; border-bottom: 1px solid #eef2f6; }
        #paymentLinkDetailModal .pl-detail-table tr:last-child th,
        #paymentLinkDetailModal .pl-detail-table tr:last-child td { border-bottom: 0; }
        #paymentLinkDetailModal .pl-detail-table th { width: 36%; background: #f8fafc; color: #6b7280; font-size: 0.68rem; font-weight: 600; }
        #paymentLinkDetailModal .pl-detail-table td { color: #111827; font-size: 0.75rem; font-weight: 600; word-break: break-word; }
        #paymentLinkDetailModal .pl-detail-table td a { color: #1d4e89; font-weight: 600; text-decoration: none; }
        #paymentLinkDetailModal .pl-detail-table td a:hover { text-decoration: underline; }
        #paymentLinkDetailModal .pl-detail-share { display: flex; gap: 6px; align-items: center; margin: 0; }
        #paymentLinkDetailModal .pl-detail-share .form-control { height: 30px; min-height: 30px; padding: 0 8px; font-size: 0.72rem; border-radius: 8px; text-align: left; }
        #paymentLinkDetailModal .pl-detail-share .pl-refund-info { flex-shrink: 0; }
        #paymentLinkDetailModal .pl-detail-actions { display: flex; justify-content: flex-end; gap: 4px; flex-wrap: wrap; }
        #paymentLinkDetailModal .pl-action { height: 28px; width: auto; padding: 0 8px; }
        #paymentLinkDetailModal.modal .pl-detail-dialog { max-width: 520px; }
        #paymentLinkDetailModal .pl-txid { font-size: 0.72rem; word-break: break-all; }
        .pl-status-table { min-width: 1040px; }
        .pl-refunds-table { min-width: 1180px; }
        .pl-card { border: 1px solid var(--pl-border); box-shadow: none; }
        .pl-filter-card .card-body { padding: 0.65rem 0.75rem; }
        .pl-filters { display: flex; align-items: flex-end; flex-wrap: wrap; gap: 0.5rem 0.45rem; }
        .pl-filter-field { display: flex; flex-direction: column; gap: 0.15rem; flex: 1 1 140px; min-width: 120px; }
        .pl-filter-field--search { flex: 1.8 1 240px; }
        .pl-filter-field--date { flex: 0 1 140px; min-width: 132px; }
        .pl-filter-field label { margin: 0; font-size: 0.68rem; font-weight: 600; color: #6b7280; }
        .pl-filters .form-control, .pl-filters .form-select, .pl-filters .select2-container .select2-selection--single { height: 36px; min-height: 36px; font-size: 0.78rem; border-radius: 8px; }
        .pl-filters .select2-container .select2-selection--single .select2-selection__rendered { line-height: 34px; padding-left: 0.55rem; }
        .pl-filters .select2-container .select2-selection--single .select2-selection__arrow { height: 34px; }
        .pl-search-wrap { position: relative; }
        .pl-search-wrap .material-icons { position: absolute; left: 8px; top: 50%; transform: translateY(-50%); font-size: 16px; color: #9ca3af; pointer-events: none; }
        .pl-search-wrap .form-control { padding-left: 30px; }
        .pl-search-wrap .form-control:focus { border-color: #9db4d4; box-shadow: 0 0 0 3px rgba(29, 78, 137, 0.12); }
        .pl-list-card { overflow: hidden; }
        .pl-list-scroll { max-height: calc(100dvh - 20.5rem); overflow: auto; }
        .pl-list-table { width: 100%; min-width: 0; table-layout: auto; font-size: 0.75rem; border-collapse: separate; border-spacing: 0; --bs-table-striped-bg: #f3f5f8; --bs-table-hover-bg: #e7eef6; }
        .pl-list-table thead th { position: sticky; top: 0; z-index: 2; background: #fff; box-shadow: inset 0 -1px 0 #e5e7eb; font-size: 0.68rem; font-weight: 600; color: #6b7280; }
        .pl-list-table.table > :not(caption) > * > * { padding: 0.45rem 0.65rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; vertical-align: middle; }
        .pl-list-table.table > thead > tr > th { height: 40px; }
        .pl-list-table.table > tbody > tr > td { height: 46px; max-width: 220px; }
        .pl-list-table:not(.pl-status-table):not(.pl-refunds-table) th:nth-child(9), .pl-list-table:not(.pl-status-table):not(.pl-refunds-table) td:nth-child(9) { max-width: none; position: sticky; right: 0; background: #fff; z-index: 1; box-shadow: inset 1px 0 0 #e5e7eb; }
        .pl-list-table:not(.pl-status-table):not(.pl-refunds-table).table-striped > tbody > tr:nth-of-type(odd) > td:nth-child(9) { background: #f3f5f8; }
        .pl-list-table:not(.pl-status-table):not(.pl-refunds-table).table-hover > tbody > tr:hover > td:nth-child(9) { background: #e7eef6; }
        .pl-list-table:not(.pl-status-table):not(.pl-refunds-table) thead th:nth-child(9) { z-index: 3; }
        .pl-list-table.pl-status-table td:nth-child(2) { position: static; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pl-list-table.pl-status-table th:nth-child(10), .pl-list-table.pl-status-table td:nth-child(10) { max-width: none; position: sticky; right: 0; background: #fff; z-index: 1; box-shadow: inset 1px 0 0 #e5e7eb; }
        .pl-list-table.pl-status-table.table-striped > tbody > tr:nth-of-type(odd) > td:nth-child(10) { background: #f3f5f8; }
        .pl-list-table.pl-status-table.table-hover > tbody > tr:hover > td:nth-child(10) { background: #e7eef6; }
        .pl-list-table.pl-status-table thead th:nth-child(10) { z-index: 3; }
        .pl-list-table.pl-refunds-table th:nth-child(10), .pl-list-table.pl-refunds-table td:nth-child(10) { max-width: none; position: sticky; right: 0; background: #fff; z-index: 1; box-shadow: inset 1px 0 0 #e5e7eb; }
        .pl-list-table.pl-refunds-table.table-striped > tbody > tr:nth-of-type(odd) > td:nth-child(10) { background: #f3f5f8; }
        .pl-list-table.pl-refunds-table.table-hover > tbody > tr:hover > td:nth-child(10) { background: #e7eef6; }
        .pl-list-table.pl-refunds-table thead th:nth-child(10) { z-index: 3; }
        .pl-list-table.pl-refunds-table td:nth-child(2) { overflow: visible; max-width: 220px; }
        .pl-refund-status { display: inline-flex; align-items: center; gap: 6px; }
        .pl-refund-info { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; padding: 0; border: 0; border-radius: 999px; background: transparent; color: #1d4ed8; cursor: pointer; }
        .pl-refund-info .material-icons { font-size: 16px; line-height: 1; }
        .pl-refund-info:hover, .pl-refund-info:focus { background: #e8f1ff; outline: none; }
        .pl-refund-tooltip { position: fixed; z-index: 1080; max-width: 320px; padding: 0.55rem 0.7rem; background: #111827; color: #fff; border-radius: 8px; font-size: 0.72rem; line-height: 1.4; box-shadow: 0 8px 24px rgba(17, 24, 39, 0.18); pointer-events: none; }
        .pl-refund-remark--detail { margin: 0 0 0.7rem; padding: 0.55rem 0.7rem; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 8px; font-size: 0.75rem; color: #111827; }
        #razorpayRefundDetailModal .modal-header { padding-left: 0.85rem; padding-right: 0.85rem; }
        #razorpayRefundDetailModal .modal-title { font-size: 0.95rem; }
        #razorpayRefundDetailModal .modal-footer .btn { height: 32px; padding: 0 0.7rem; font-size: 0.78rem; }
        .pl-payer { font-weight: 600; color: #111827; }
        .pl-subline { color: #6b7280; font-size: 0.68rem; }
        .pl-pill, .pl-status { display: inline-flex; align-items: center; padding: 0.12rem 0.45rem; border-radius: 999px; font-size: 0.68rem; font-weight: 700; line-height: 1.2; }
        .pl-pill--booking { background: #e8f1ff; color: #1d4ed8; }
        .pl-pill--lead_confirmation { background: #fff4e5; color: #b45309; }
        .pl-pill--provider_collect { background: #e7f6ee; color: #0f7a3a; }
        .pl-status--pending { background: #fff4e5; color: #b45309; }
        .pl-status--paid { background: #e7f6ee; color: #0f7a3a; }
        .pl-status--expired, .pl-status--cancelled { background: #f3f4f6; color: #4b5563; }
        .pl-status--refunded { background: #fdecec; color: #b42318; }
        .pl-refund-summary { display: grid; gap: 6px; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 0.75rem 0.85rem; }
        .pl-refund-summary div { display: flex; justify-content: space-between; gap: 12px; font-size: 0.8rem; }
        .pl-refund-summary span { color: #6b7280; }
        .pl-refund-summary b { color: #111827; font-weight: 600; text-align: right; }
        .pl-refund-warning { color: #b45309; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 0.55rem 0.7rem; font-size: 0.78rem; }
        .pl-list-table .btn { padding: 0.18rem 0.45rem; font-size: 0.72rem; }
        .pl-row-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 4px; flex-wrap: nowrap; }
        .pl-action { display: inline-flex; align-items: center; gap: 3px; height: 28px; padding: 0 8px; border: 1px solid #d7dee8; border-radius: 8px; background: #fff; color: #374151; font-size: 0.7rem; font-weight: 600; text-decoration: none; white-space: nowrap; }
        .pl-action:hover { background: #f8fafc; color: #111827; border-color: #c5d0de; }
        .pl-action .material-icons { font-size: 14px; }
        .pl-action--success { color: #0f7a3a; border-color: #b7e0c6; background: #f3fbf6; }
        .pl-action--success:hover { background: #e7f6ee; color: #0b6330; }
        .pl-action--danger { color: #b42318; border-color: #f0c2be; background: #fff7f6; }
        .pl-action--danger:hover { background: #fdecec; color: #9b1c14; }
        @media (max-width: 1180px) {
            .pl-action span:not(.material-icons) { display: none; }
            .pl-action { width: 28px; padding: 0; justify-content: center; }
            #paymentLinkDetailModal .pl-action span:not(.material-icons) { display: inline; }
            #paymentLinkDetailModal .pl-action { width: auto; padding: 0 8px; }
        }
        @media (max-width: 720px) {
            .pl-widgets { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .pl-hint { color: #6b7280; font-size: 12px; }
        #generatePaymentLinkModal .form-label { font-size: 12px; margin-bottom: 4px; }
        #generatePaymentLinkModal .form-control { min-height: 38px; height: 38px; }
        #generatePaymentLinkModal .select2-container .select2-selection--single { min-height: 38px; height: 38px; }
        #generatePaymentLinkModal .select2-container .select2-selection--single .select2-selection__rendered { line-height: 36px; color: #1f2937; }
        #generatePaymentLinkModal .select2-container .select2-selection--single .select2-selection__placeholder { color: #9ca3af; }
        #generatePaymentLinkModal .select2-container .select2-selection--single .select2-selection__arrow { height: 36px; }
        .pl-colored-modal .modal-header {
            background: linear-gradient(135deg, #1d4e89 0%, #16324f 100%);
            color: #fff;
            border: 0;
        }
        .pl-colored-modal .modal-title { color: #fff; font-weight: 700; }
        .pl-colored-modal .btn-close { filter: none; }
        .pl-wa-preview { white-space: pre-wrap; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 0.75rem 0.85rem; font-size: 0.8rem; color: #111827; }
        #wa-pl-send:disabled { opacity: 0.55; cursor: not-allowed; }
        .pl-wa-share { display: grid; gap: 0.45rem; margin-bottom: 0.75rem; }
        .pl-wa-share__label { font-size: 0.72rem; font-weight: 700; color: #166534; }
        .pl-wa-share__choices { display: flex; flex-wrap: wrap; gap: 0.3rem; }
        .pl-wa-chip { margin: 0; position: relative; }
        .pl-wa-chip input { position: absolute; opacity: 0; pointer-events: none; }
        .pl-wa-chip span { display: inline-flex; align-items: center; min-height: 30px; padding: 0.2rem 0.55rem; border: 1px solid #dbe2ea; border-radius: 999px; background: #fff; font-size: 0.74rem; font-weight: 600; cursor: pointer; }
        .pl-wa-chip input:checked + span, .pl-wa-chip input:focus-visible + span { border-color: #16a34a; background: #f0fdf4; color: #166534; }
        #whatsappPaymentLinkModal .form-control { min-height: 38px; height: 38px; }
        .pl-wa-error { color: #b42318; font-size: 0.75rem; margin: 0; }
        #pl-payout-settings .btn, #sendMoneyModal .form-control, #sendMoneyModal .select2-container .select2-selection--single { min-height: 38px; height: 38px; }
        #sendMoneyModal .select2-container .select2-selection--single .select2-selection__rendered { line-height: 36px; }
        #sendMoneyModal .select2-container .select2-selection--single .select2-selection__arrow { height: 36px; }
        .pl-row-actions form { display: inline; }
    </style>
@endpush

@push('script')
    <script>
        (function () {
            document.querySelectorAll('body > #generatePaymentLinkModal, body > #whatsappPaymentLinkModal, body > #razorpayPaymentDetailModal, body > #paymentLinkDetailModal, body > #razorpayRefundModal, body > #deletePaymentLinkModal').forEach(function (el) { el.remove(); });
            const frameModals = document.querySelectorAll('#generatePaymentLinkModal');
            frameModals.forEach(function (el, index) { if (index > 0) el.remove(); });
            document.querySelectorAll('#whatsappPaymentLinkModal').forEach(function (el, index) { if (index > 0) el.remove(); });
            document.querySelectorAll('#razorpayPaymentDetailModal').forEach(function (el, index) { if (index > 0) el.remove(); });
            document.querySelectorAll('#paymentLinkDetailModal').forEach(function (el, index) { if (index > 0) el.remove(); });
            document.querySelectorAll('#razorpayRefundModal').forEach(function (el, index) { if (index > 0) el.remove(); });
            document.querySelectorAll('#deletePaymentLinkModal').forEach(function (el, index) { if (index > 0) el.remove(); });
            const modalEl = document.getElementById('generatePaymentLinkModal');
            const purposeEl = document.getElementById('pl-purpose');
            const amountEl = document.getElementById('pl-amount');
            const hintEl = document.getElementById('pl-hint');
            const urls = {
                booking: @json(route('admin.payment-links.search-bookings')),
                lead_confirmation: @json(route('admin.payment-links.search-leads')),
                provider_collect: @json(route('admin.payment-links.search-providers')),
                lookup: @json(route('admin.payment-links.lookup'))
            };
            const prefill = @json($prefill ?? []);
            const confirmationAmount = @json($confirmationAmount ?? 100);
            const openGenerateModal = @json($openGenerateModal);
            const openLinkDetail = @json($openLinkDetail);
            const oldBookingId = @json(old('booking_id'));
            const oldLeadId = @json(old('lead_id'));
            const oldPayerId = @json(old('payer_id'));
            let modalSelectsReady = false;

            function selectFor(purpose) {
                return {
                    booking: $('#pl-booking'),
                    lead_confirmation: $('#pl-lead'),
                    provider_collect: $('#pl-provider')
                }[purpose];
            }

            function initAjaxSelect($el, url) {
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.select2('destroy');
                }
                $el.empty();
                $el.select2({
                    width: '100%',
                    placeholder: $el.data('placeholder'),
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    dropdownParent: $('#generatePaymentLinkModal'),
                    ajax: {
                        url: url,
                        dataType: 'json',
                        delay: 200,
                        data: function (params) { return { q: params.term || '' }; },
                        processResults: function (data) { return data; }
                    }
                });
            }

            function showPurpose(purpose) {
                document.querySelectorAll('[data-purpose-field]').forEach(function (wrap) {
                    const active = wrap.getAttribute('data-purpose-field') === purpose;
                    wrap.classList.toggle('d-none', !active);
                    wrap.querySelectorAll('select').forEach(function (select) {
                        select.disabled = !active;
                        select.required = active;
                    });
                });
                const $el = selectFor(purpose);
                if ($el && $el.length) {
                    initAjaxSelect($el, urls[purpose]);
                }
                hintEl.textContent = purpose === 'lead_confirmation'
                    ? '{{ translate('Payment_link_lead_hint') }}'
                    : (purpose === 'booking'
                        ? '{{ translate('Payment_link_booking_hint') }}'
                        : '{{ translate('Payment_link_provider_hint') }}');
                if (purpose === 'lead_confirmation' && !amountEl.value) {
                    amountEl.value = confirmationAmount;
                }
            }

            function lookupAmount(purpose, id) {
                if (!id) return;
                $.getJSON(urls.lookup, { purpose: purpose, id: id }).done(function (data) {
                    if (data && data.amount) amountEl.value = data.amount;
                    if (data && data.hint) hintEl.textContent = data.hint;
                });
            }

            function preload(purpose, id) {
                if (!id) return;
                const $el = selectFor(purpose);
                const url = urls[purpose];
                if (!$el || !url) return;
                $.getJSON(url, { selected: id }).done(function (data) {
                    const item = (data.results || [])[0];
                    if (!item) return;
                    const option = new Option(item.text, item.id, true, true);
                    $el.append(option).trigger('change');
                    lookupAmount(purpose, item.id);
                });
            }

            function setupModalSelects() {
                if (modalSelectsReady) return;
                modalSelectsReady = true;
                if ($('#pl-purpose').hasClass('select2-hidden-accessible')) {
                    $('#pl-purpose').select2('destroy');
                }
                $('#pl-purpose').select2({
                    width: '100%',
                    minimumResultsForSearch: 0,
                    dropdownParent: $('#generatePaymentLinkModal')
                });

                const startPurpose = prefill.lead_id ? 'lead_confirmation'
                    : (prefill.provider_id ? 'provider_collect'
                    : (prefill.booking_id ? 'booking' : (purposeEl.value || 'booking')));
                if (purposeEl.value !== startPurpose) {
                    $('#pl-purpose').val(startPurpose).trigger('change.select2');
                }
                showPurpose(startPurpose);
                preload(startPurpose, oldBookingId || oldLeadId || oldPayerId || prefill.booking_id || prefill.lead_id || prefill.provider_id);

                $('#pl-purpose').on('change', function () { showPurpose(this.value); });
                $('#pl-booking, #pl-lead, #pl-provider').on('select2:select', function (e) {
                    lookupAmount(purposeEl.value, e.params.data.id);
                });
            }

            $(function () {
                $('select[name="purpose"], select[name="status"], select[name="pay_status"], select[name="refund_status"], select[name="source"], select[name="method"], select[name="period"]').filter(function () {
                    return this.id !== 'pl-purpose';
                }).each(function () {
                    if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
                    $(this).select2({ width: '100%', minimumResultsForSearch: 0 });
                });

                const statusForm = document.getElementById('pl-status-filters');
                const refundsForm = document.getElementById('pl-refunds-filters');
                const generateForm = document.getElementById('pl-generate-filters');
                const periodEl = document.getElementById('pl-period');
                const dateFromEl = document.getElementById('pl-date-from');
                const dateToEl = document.getElementById('pl-date-to');
                const searchFocusKey = 'pl-auto-search-focus';

                const formSignature = function (form) {
                    return Array.from(new FormData(form).entries()).map(function (pair) {
                        return pair[0] + '=' + pair[1];
                    }).join('&');
                };

                const bindAutoFilters = function (form) {
                    if (!form) return;
                    let timer = null;
                    let lastSubmitted = formSignature(form);
                    const searchInput = form.querySelector('input[name="search"]');

                    try {
                        if (searchInput && sessionStorage.getItem(searchFocusKey) === form.id) {
                            sessionStorage.removeItem(searchFocusKey);
                            searchInput.focus();
                            const end = searchInput.value.length;
                            searchInput.setSelectionRange(end, end);
                        }
                    } catch (e) {}

                    const submitForm = function (fromSearch) {
                        const next = formSignature(form);
                        if (next === lastSubmitted) return;
                        lastSubmitted = next;
                        if (fromSearch) {
                            try { sessionStorage.setItem(searchFocusKey, form.id); } catch (e) {}
                        }
                        form.submit();
                    };

                    if (searchInput) {
                        searchInput.addEventListener('input', function () {
                            clearTimeout(timer);
                            timer = setTimeout(function () { submitForm(true); }, 400);
                        });
                        searchInput.addEventListener('keydown', function (e) {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                clearTimeout(timer);
                                submitForm(true);
                            }
                        });
                    }

                    form.querySelectorAll('select').forEach(function (select) {
                        const onChange = function () {
                            if (select.id === 'pl-period' && select.value === 'custom' && dateFromEl && dateToEl && !dateFromEl.value && !dateToEl.value) {
                                return;
                            }
                            submitForm(false);
                        };
                        select.addEventListener('change', onChange);
                        if (window.jQuery) $(select).on('select2:select select2:clear', onChange);
                    });
                    form.querySelectorAll('input[type="date"]').forEach(function (input) {
                        input.addEventListener('change', function () { submitForm(false); });
                    });
                };

                const markCustomDates = function () {
                    if (!periodEl) return;
                    periodEl.value = 'custom';
                    if (window.jQuery && $(periodEl).hasClass('select2-hidden-accessible')) {
                        $(periodEl).val('custom').trigger('change.select2');
                    }
                };
                if (dateFromEl) dateFromEl.addEventListener('change', markCustomDates);
                if (dateToEl) dateToEl.addEventListener('change', markCustomDates);
                if (periodEl && statusForm && window.jQuery) {
                    $(periodEl).on('change', function () {
                        if (this.value === 'custom') return;
                        if (dateFromEl) dateFromEl.value = '';
                        if (dateToEl) dateToEl.value = '';
                    });
                }
                bindAutoFilters(generateForm);
                bindAutoFilters(statusForm);
                bindAutoFilters(refundsForm);

                document.addEventListener('turbo:before-cache', function () {
                    document.querySelectorAll('body > #generatePaymentLinkModal, body > #whatsappPaymentLinkModal, body > #razorpayPaymentDetailModal, body > #paymentLinkDetailModal, body > #razorpayRefundDetailModal, body > #razorpayRefundModal, body > #deletePaymentLinkModal').forEach(function (el) { el.remove(); });
                });
                if (modalEl) {
                    modalEl.addEventListener('shown.bs.modal', setupModalSelects);
                }

                if (openGenerateModal && modalEl && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }

                const linkDetailModal = document.getElementById('paymentLinkDetailModal');
                const setLinkField = function (key, value, url) {
                    if (!linkDetailModal) return;
                    const cell = linkDetailModal.querySelector('[data-field="' + key + '"]');
                    if (!cell) return;
                    const empty = value == null || value === '';
                    if (!empty && url) {
                        cell.textContent = '';
                        const anchor = document.createElement('a');
                        anchor.href = url;
                        anchor.textContent = value;
                        cell.appendChild(anchor);
                    } else {
                        cell.textContent = empty ? '—' : value;
                    }
                    const wrap = cell.closest('[data-optional]');
                    if (wrap) wrap.classList.toggle('d-none', empty);
                };
                const fillPaymentLinkDetail = function (link) {
                    if (!linkDetailModal) return;
                    setLinkField('amount_label', link.amount_label || '');
                    setLinkField('purpose_label', link.purpose_label || '');
                    setLinkField('created_at', link.created_at || '');
                    setLinkField('status_label', link.status_label || '');
                    setLinkField('payer_name', [link.payer_name, link.payer_type_label].filter(Boolean).join(' · '));
                    setLinkField('payer_phone', link.payer_phone || '');
                    setLinkField('context_label', link.context_label || '', link.context_url || '');
                    setLinkField('applied_booking_label', link.applied_booking_label || '', link.applied_booking_url || '');
                    setLinkField('note', link.note || '');
                    setLinkField('created_by', link.created_by || '');
                    setLinkField('expires_at', link.expires_at || '');
                    setLinkField('paid_at', link.paid_at || '');
                    setLinkField('refunded_label', link.refunded_label || '');
                    setLinkField('refundable_label', link.refundable_label || '');
                    setLinkField('refund_status_label', link.refund_status_label || '');
                    setLinkField('razorpay_payment_id', link.razorpay_payment_id || '');
                    setLinkField('razorpay_order_id', link.razorpay_order_id || '');
                    setLinkField('razorpay_payment_link_id', link.razorpay_payment_link_id || '');
                    setLinkField('refund_id', link.refund_id || '');
                    const statusEl = linkDetailModal.querySelector('[data-field="status_label"]');
                    if (statusEl) {
                        const raw = link.status || '';
                        statusEl.className = 'pl-status pl-status--' + (raw === 'paid' ? 'paid' : (raw === 'refunded' ? 'refunded' : ((raw === 'expired' || raw === 'cancelled') ? 'cancelled' : 'pending')));
                    }
                    const purposeEl = linkDetailModal.querySelector('[data-field="purpose_label"]');
                    if (purposeEl) {
                        purposeEl.className = 'pl-pill pl-pill--' + (link.purpose || 'booking');
                    }
                    const shareInput = document.getElementById('pl-detail-share');
                    const copyBtn = document.getElementById('pl-detail-copy');
                    if (shareInput) shareInput.value = link.share_url || '';
                    if (copyBtn) {
                        copyBtn.setAttribute('data-url', link.share_url || '');
                        const copyLabel = copyBtn.querySelector('span:not(.material-icons)');
                        if (copyLabel) copyLabel.textContent = '{{ translate('Copy') }}';
                    }
                    const shareHint = document.getElementById('pl-detail-share-hint');
                    if (shareHint) shareHint.classList.toggle('d-none', link.status !== 'pending');
                    const waBtn = document.getElementById('pl-link-whatsapp');
                    if (waBtn) {
                        waBtn.classList.toggle('d-none', !link.can_whatsapp);
                        waBtn.setAttribute('data-purpose', link.purpose || 'booking');
                        waBtn.setAttribute('data-name', link.payer_name || '');
                        waBtn.setAttribute('data-phone', link.payer_phone || '');
                        waBtn.setAttribute('data-payer-type', link.payer_type || '');
                        waBtn.setAttribute('data-other-phones', JSON.stringify(link.whatsapp_other_phones || []));
                        waBtn.setAttribute('data-amount', link.amount_label || '');
                        waBtn.setAttribute('data-record', link.context_label || '—');
                        waBtn.setAttribute('data-url', link.share_url || '');
                        waBtn.setAttribute('data-send-url', link.whatsapp_url || '#');
                        waBtn.setAttribute('data-template', link.whatsapp_template || '');
                    }
                    const deleteBtn = document.getElementById('pl-link-delete');
                    if (deleteBtn) {
                        deleteBtn.classList.toggle('d-none', !link.can_delete);
                        deleteBtn.setAttribute('data-delete-url', link.delete_url || '#');
                        deleteBtn.setAttribute('data-payer', link.payer_name || '');
                        deleteBtn.setAttribute('data-amount', link.amount_label || '');
                    }
                };
                document.querySelectorAll('.pl-link-details').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        let link = {};
                        try { link = JSON.parse(btn.getAttribute('data-link') || '{}'); } catch (e) { link = {}; }
                        fillPaymentLinkDetail(link);
                    });
                });
                if (openLinkDetail && linkDetailModal && window.bootstrap) {
                    fillPaymentLinkDetail(openLinkDetail);
                    bootstrap.Modal.getOrCreateInstance(linkDetailModal).show();
                }

                const detailModal = document.getElementById('razorpayPaymentDetailModal');
                document.querySelectorAll('.pl-pay-details').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        let payment = {};
                        try { payment = JSON.parse(btn.getAttribute('data-payment') || '{}'); } catch (e) { payment = {}; }
                        const card = [payment.card_network, payment.card_type, payment.card_last4 ? ('**** ' + payment.card_last4) : ''].filter(Boolean).join(' · ');
                        const money = function (value) {
                            if (value == null || value === '') return '';
                            return '₹' + Number(value).toFixed(2);
                        };
                        const values = {
                            payment_id: payment.payment_id,
                            order_id: payment.order_id,
                            amount: payment.amount != null ? money(payment.amount) : '',
                            amount_refunded: Number(payment.amount_refunded || 0) > 0 ? money(payment.amount_refunded) : '',
                            refundable_amount: payment.refundable_amount != null ? money(payment.refundable_amount) : '',
                            refund_status_label: payment.refund_status_label || '',
                            refund_id: payment.refund_id || '',
                            status: payment.display_status === 'partial_refund'
                                ? '{{ translate('Partially_refunded') }}'
                                : (payment.display_status === 'refund_pending'
                                    ? '{{ translate('Refund_pending') }}'
                                    : (payment.display_status === 'refunded'
                                        ? '{{ translate('Refunded') }}'
                                        : (payment.status ? payment.status.charAt(0).toUpperCase() + payment.status.slice(1) : ''))),
                            instrument: payment.instrument,
                            payer_name: payment.payer_name,
                            contact: payment.contact,
                            email: payment.email && payment.email !== 'void@razorpay.com' ? payment.email : '',
                            vpa: payment.vpa,
                            bank: payment.bank,
                            wallet: payment.wallet,
                            card: card,
                            fee: payment.fee != null && payment.fee !== '' ? money(payment.fee) : '',
                            tax: payment.tax != null && payment.tax !== '' ? money(payment.tax) : '',
                            paid_at: payment.paid_at_label,
                            source_label: payment.source_label,
                            record_label: payment.record_label && payment.record_label !== '—' ? payment.record_label : '',
                            payment_request_id: payment.payment_request_id,
                            description: payment.description,
                            error_description: payment.error_description || payment.error_reason || payment.error_code
                        };
                        if (!detailModal) return;
                        Object.keys(values).forEach(function (key) {
                            const cell = detailModal.querySelector('[data-field="' + key + '"]');
                            if (!cell) return;
                            const empty = values[key] == null || values[key] === '';
                            cell.textContent = empty ? '—' : values[key];
                            const wrap = cell.closest('[data-optional]');
                            if (wrap) wrap.classList.toggle('d-none', empty);
                        });
                        const statusEl = detailModal.querySelector('[data-field="status"]');
                        if (statusEl) {
                            const raw = payment.display_status || payment.status || '';
                            statusEl.className = 'pl-status ' + (raw === 'captured' ? 'pl-status--paid' : (raw === 'failed' ? 'pl-status--cancelled' : (raw === 'refunded' || raw === 'partial_refund' || raw === 'refund_pending' ? 'pl-status--refunded' : 'pl-status--pending')));
                        }
                    });
                });

                const refundDetailModal = document.getElementById('razorpayRefundDetailModal');
                document.querySelectorAll('.pl-refund-details').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        let refund = {};
                        try { refund = JSON.parse(btn.getAttribute('data-refund') || '{}'); } catch (e) { refund = {}; }
                        const money = function (value) {
                            if (value == null || value === '') return '';
                            return '₹' + Number(value).toFixed(2);
                        };
                        const values = {
                            amount: refund.amount != null ? money(refund.amount) : '',
                            created_at: refund.created_at_label || '',
                            status: refund.status_label || '',
                            refund_id: refund.refund_id || '',
                            payment_id: refund.payment_id || '',
                            transfer_label: refund.transfer_label || '',
                            transfer_hint: refund.transfer_hint || '',
                            transfer_remark: refund.transfer_remark || '',
                            status_label: refund.status_label || '',
                            speed_label: refund.speed_label || ((refund.speed === 'instant' || refund.speed === 'optimum') ? '{{ translate('Instant_refund') }}' : '{{ translate('Normal_refund_5_7_days') }}'),
                            payer_name: refund.payer_name || '',
                            contact: refund.contact || '',
                            record_label: refund.record_label && refund.record_label !== '—' ? refund.record_label : '',
                            payment_amount: refund.payment_amount != null ? money(refund.payment_amount) : '',
                            order_id: refund.order_id || '',
                            destination: refund.destination || '',
                            arn: refund.arn || '',
                            note: refund.note || '',
                            receipt: refund.receipt || ''
                        };
                        if (!refundDetailModal) return;
                        Object.keys(values).forEach(function (key) {
                            const cell = refundDetailModal.querySelector('[data-field="' + key + '"]');
                            if (!cell) return;
                            const empty = values[key] == null || values[key] === '';
                            cell.textContent = empty ? '—' : values[key];
                            const wrap = cell.closest('[data-optional]');
                            if (wrap) wrap.classList.toggle('d-none', empty);
                        });
                        const statusEl = refundDetailModal.querySelector('[data-field="status"]');
                        if (statusEl) {
                            const raw = refund.status || '';
                            statusEl.className = 'pl-status ' + (raw === 'processed' ? 'pl-status--refunded' : (raw === 'failed' ? 'pl-status--cancelled' : 'pl-status--pending'));
                        }
                        const remarkBtn = refundDetailModal.querySelector('.pl-refund-info');
                        if (remarkBtn) {
                            const remark = refund.transfer_remark || '';
                            remarkBtn.setAttribute('data-remark', remark);
                            remarkBtn.classList.toggle('d-none', remark === '');
                        }
                        const linkBtn = document.getElementById('rf-open-payment-link');
                        if (linkBtn) {
                            if (refund.payment_link_url) {
                                linkBtn.href = refund.payment_link_url;
                                linkBtn.classList.remove('d-none');
                            } else {
                                linkBtn.classList.add('d-none');
                            }
                        }
                    });
                });

                document.querySelectorAll('.pl-copy').forEach(function (btn) {
                    btn.addEventListener('click', async function () {
                        const url = btn.getAttribute('data-url') || '';
                        const label = btn.querySelector('span:not(.material-icons)') || btn;
                        const original = label.textContent;
                        try {
                            await navigator.clipboard.writeText(url);
                            label.textContent = '{{ translate('Copied') }}';
                        } catch (e) {
                            const input = document.createElement('input');
                            input.value = url;
                            document.body.appendChild(input);
                            input.select();
                            document.execCommand('copy');
                            input.remove();
                            label.textContent = '{{ translate('Copied') }}';
                        }
                        setTimeout(function () { label.textContent = original; }, 1400);
                    });
                });

                const waModal = document.getElementById('whatsappPaymentLinkModal');
                const waStatuses = @json($whatsappTemplateStatuses ?? []);
                const waTemplates = {
                    lead_confirmation: {
                        name: 'payment_link_booking_confirmation',
                        body: function (d) {
                            return 'Hi ' + d.name + ',\n\nTo confirm your booking with Panun Kaergar, please pay the confirmation amount of ' + d.amount + '.\n\nThis amount is adjusted in the final bill. It is refundable if the booking is cancelled before the provider visit, or if we cannot provide the service.\n\nTap Pay now to complete the payment. This link stays valid for 7 days.\n\nThanks for choosing Panun Kaergar\nPay now: ' + d.url;
                        }
                    },
                    provider_collect: {
                        name: 'payment_link_provider_balance',
                        body: function (d) {
                            return 'Hi ' + d.name + ',\n\nAn amount of ' + d.amount + ' is pending from your side with Panun Kaergar.\n\nPlease clear this balance using the Pay now button. If you have already paid, please ignore this message.\n\nThanks for choosing Panun Kaergar\nPay now: ' + d.url;
                        }
                    },
                    booking: {
                        name: 'payment_link_customer_booking',
                        body: function (d) {
                            return 'Hi ' + d.name + ',\n\nA payment of ' + d.amount + ' is due for booking ' + d.record + '.\n\nPlease pay using the Pay now button. If you have already paid, please ignore this message.\n\nThanks for choosing Panun Kaergar\nPay now: ' + d.url;
                        }
                    }
                };
                const waChoices = document.getElementById('wa-pl-choices');
                const waOtherWrap = document.getElementById('wa-pl-other-wrap');
                const waOtherPhone = document.getElementById('wa-pl-other-phone');
                const waOtherHint = document.getElementById('wa-pl-other-hint');
                const waPhoneError = document.getElementById('wa-pl-phone-error');
                const waPhoneInput = document.getElementById('wa-pl-phone-input');
                const waPhoneLabel = document.getElementById('wa-pl-phone');
                const waForm = document.getElementById('wa-pl-form');
                const parseOtherPhones = function (btn) {
                    try {
                        const parsed = JSON.parse(btn.getAttribute('data-other-phones') || '[]');
                        return Array.isArray(parsed) ? parsed.filter(Boolean) : [];
                    } catch (e) {
                        return [];
                    }
                };
                const selectedWaChoice = function () {
                    return waChoices ? waChoices.querySelector('input[name="wa_pl_to"]:checked') : null;
                };
                const setWaPhoneError = function (message) {
                    if (!waPhoneError) return;
                    waPhoneError.textContent = message || '';
                    waPhoneError.classList.toggle('d-none', !message);
                };
                const syncWaRecipient = function () {
                    const choice = selectedWaChoice();
                    const isOther = choice && choice.value === 'other';
                    if (waOtherWrap) waOtherWrap.classList.toggle('d-none', !isOther);
                    if (waOtherHint) waOtherHint.classList.toggle('d-none', !isOther);
                    let phone = choice ? (choice.getAttribute('data-phone') || '') : '';
                    if (isOther) phone = (waOtherPhone && waOtherPhone.value || '').trim();
                    if (waPhoneInput) waPhoneInput.value = phone;
                    if (waPhoneLabel) waPhoneLabel.textContent = phone;
                    setWaPhoneError('');
                    if (isOther && waOtherPhone) waOtherPhone.focus();
                };
                const fillWhatsAppModal = function (btn) {
                    const purpose = btn.getAttribute('data-purpose') || 'booking';
                    const tpl = waTemplates[purpose] || waTemplates.booking;
                    const data = {
                        name: btn.getAttribute('data-name') || 'there',
                        amount: btn.getAttribute('data-amount') || '',
                        record: btn.getAttribute('data-record') || '',
                        url: btn.getAttribute('data-url') || ''
                    };
                    const defaultPhone = btn.getAttribute('data-phone') || '';
                    document.getElementById('wa-pl-template-name').textContent = tpl.name;
                    document.getElementById('wa-pl-preview').textContent = tpl.body(data);
                    if (waForm) waForm.setAttribute('action', btn.getAttribute('data-send-url') || '#');
                    if (waChoices) {
                        waChoices.innerHTML = '';
                        const addChip = function (value, label, phone) {
                            const chip = document.createElement('label');
                            chip.className = 'pl-wa-chip';
                            const input = document.createElement('input');
                            input.type = 'radio';
                            input.name = 'wa_pl_to';
                            input.value = value;
                            if (phone) input.setAttribute('data-phone', phone);
                            if (value === 'this') input.checked = true;
                            const text = document.createElement('span');
                            text.textContent = label;
                            chip.appendChild(input);
                            chip.appendChild(text);
                            waChoices.appendChild(chip);
                        };
                        addChip('this', '{{ translate('This_number') }}' + (defaultPhone ? ' · ' + defaultPhone : ''), defaultPhone);
                        parseOtherPhones(btn).forEach(function (phone) {
                            addChip('saved:' + phone, phone, phone);
                        });
                        addChip('other', '{{ translate('Other_number') }}', '');
                    }
                    if (waOtherPhone) waOtherPhone.value = '';
                    if (waOtherHint) {
                        waOtherHint.textContent = (btn.getAttribute('data-payer-type') || '') === 'provider'
                            ? '{{ translate('Other_number_will_be_saved_on_provider') }}'
                            : '{{ translate('Other_number_will_be_saved_on_customer') }}';
                    }
                    syncWaRecipient();
                    const approved = (waStatuses[tpl.name] || '') === 'APPROVED';
                    document.getElementById('wa-pl-pending').classList.toggle('d-none', approved);
                    document.getElementById('wa-pl-send').disabled = !approved;
                };
                document.querySelectorAll('.pl-whatsapp').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        fillWhatsAppModal(btn);
                    });
                });
                if (waChoices) waChoices.addEventListener('change', syncWaRecipient);
                if (waOtherPhone) waOtherPhone.addEventListener('input', syncWaRecipient);
                if (waForm) {
                    waForm.addEventListener('submit', function (event) {
                        const choice = selectedWaChoice();
                        const phone = (waPhoneInput && waPhoneInput.value || '').trim();
                        if (choice && choice.value === 'other' && !phone) {
                            event.preventDefault();
                            setWaPhoneError('{{ translate('Enter_the_other_customer_number') }}');
                            if (waOtherPhone) waOtherPhone.focus();
                            return;
                        }
                        if (!phone) {
                            event.preventDefault();
                            setWaPhoneError('{{ translate('Payment_link_whatsapp_phone_missing') }}');
                        }
                    });
                }

            });

            const switchFromLinkDetail = function (nextId) {
                const from = document.getElementById('paymentLinkDetailModal');
                const next = document.getElementById(nextId);
                if (!from || !next || !window.bootstrap) return;
                from.addEventListener('hidden.bs.modal', function once() {
                    from.removeEventListener('hidden.bs.modal', once);
                    bootstrap.Modal.getOrCreateInstance(next).show();
                });
                bootstrap.Modal.getOrCreateInstance(from).hide();
            };
            document.getElementById('pl-link-whatsapp')?.addEventListener('click', function () {
                switchFromLinkDetail('whatsappPaymentLinkModal');
            });
            document.getElementById('pl-link-delete')?.addEventListener('click', function () {
                switchFromLinkDetail('deletePaymentLinkModal');
            });
            const deleteModal = document.getElementById('deletePaymentLinkModal');
            const deleteForm = document.getElementById('delete-payment-link-form');
            const deleteMeta = document.getElementById('delete-payment-link-meta');
            document.querySelectorAll('.pl-delete-link').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (deleteForm) deleteForm.setAttribute('action', btn.getAttribute('data-delete-url') || '#');
                    if (deleteMeta) {
                        const payer = btn.getAttribute('data-payer') || '';
                        const amount = btn.getAttribute('data-amount') || '';
                        deleteMeta.textContent = [payer, amount].filter(Boolean).join(' · ');
                    }
                });
            });
            if (deleteForm) {
                deleteForm.addEventListener('submit', function () {
                    const submit = deleteForm.querySelector('button[type="submit"]');
                    if (submit) submit.disabled = true;
                });
            }

            const refundTooltip = document.createElement('div');
            refundTooltip.className = 'pl-refund-tooltip d-none';
            refundTooltip.setAttribute('role', 'tooltip');
            document.body.appendChild(refundTooltip);
            let refundTooltipPinned = false;

            const hideRefundTooltip = function () {
                refundTooltipPinned = false;
                refundTooltip.classList.add('d-none');
                refundTooltip.textContent = '';
            };

            const showRefundTooltip = function (btn) {
                const remark = (btn.getAttribute('data-remark') || '').trim();
                if (!remark) return;
                refundTooltip.textContent = remark;
                refundTooltip.classList.remove('d-none');
                const rect = btn.getBoundingClientRect();
                const tipRect = refundTooltip.getBoundingClientRect();
                let left = rect.left;
                let top = rect.bottom + 8;
                if (left + tipRect.width > window.innerWidth - 12) left = window.innerWidth - tipRect.width - 12;
                if (left < 12) left = 12;
                if (top + tipRect.height > window.innerHeight - 12) top = rect.top - tipRect.height - 8;
                refundTooltip.style.left = left + 'px';
                refundTooltip.style.top = top + 'px';
            };

            document.querySelectorAll('.pl-refund-info').forEach(function (btn) {
                btn.addEventListener('mouseenter', function () { showRefundTooltip(btn); });
                btn.addEventListener('focus', function () { showRefundTooltip(btn); });
                btn.addEventListener('mouseleave', function () { if (!refundTooltipPinned) hideRefundTooltip(); });
                btn.addEventListener('blur', function () { if (!refundTooltipPinned) hideRefundTooltip(); });
                btn.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    if (refundTooltipPinned && refundTooltip.textContent === (btn.getAttribute('data-remark') || '').trim()) {
                        hideRefundTooltip();
                        return;
                    }
                    refundTooltipPinned = true;
                    showRefundTooltip(btn);
                });
            });
            document.addEventListener('click', function (event) {
                if (!event.target.closest('.pl-refund-info')) hideRefundTooltip();
            });
            window.addEventListener('scroll', hideRefundTooltip, true);
        })();
    </script>
    @if(($tab ?? '') === 'payouts')
    <script>
        (function () {
            const kindEl = document.getElementById('po-kind');
            const hintEl = document.getElementById('po-kind-hint');
            const hints = {
                payout_link: @json(translate('Payout_link_hint')),
                upi: @json(translate('Payout_upi_hint')),
                bank: @json(translate('Payout_bank_hint'))
            };
            function syncKind() {
                const kind = kindEl ? kindEl.value : 'payout_link';
                document.querySelectorAll('[data-payout-kind]').forEach(function (el) {
                    el.classList.toggle('d-none', el.getAttribute('data-payout-kind') !== kind);
                });
                if (hintEl) hintEl.textContent = hints[kind] || hints.payout_link;
            }
            if (kindEl) {
                kindEl.addEventListener('change', syncKind);
                if (window.jQuery) $(kindEl).on('select2:select', syncKind);
                syncKind();
            }

            function resetSelect($el) {
                if (!$el || !$el.length) return;
                if ($el.hasClass('select2-hidden-accessible')) {
                    try { $el.select2('destroy'); } catch (e) {}
                }
                $el.nextAll('.select2-container').remove();
                $el.removeClass('select2-hidden-accessible').removeAttr('data-select2-id aria-hidden tabindex');
            }

            function initPayoutSelects() {
                if (!window.jQuery) return;
                const $customer = $('#po-customer');
                if ($customer.length) {
                    resetSelect($customer);
                    $customer.select2({
                        width: '100%',
                        minimumResultsForSearch: 0,
                        dropdownParent: $('#sendMoneyModal'),
                        placeholder: $customer.data('placeholder') || '',
                        allowClear: true,
                        ajax: {
                            url: @json(route('admin.payment-links.search-customers')),
                            dataType: 'json',
                            delay: 200,
                            data: function (params) { return { q: params.term || '' }; },
                            processResults: function (data) { return { results: data.results || [] }; }
                        }
                    });
                    $customer.off('select2:select.payout').on('select2:select.payout', function (e) {
                        const id = e.params && e.params.data ? e.params.data.id : '';
                        if (!id) return;
                        fetch(@json(url('admin/payments/payouts/customer')) + '/' + encodeURIComponent(id), { headers: { 'Accept': 'application/json' } })
                            .then(function (res) { return res.json(); })
                            .then(function (data) {
                                if (!data || !data.customer) return;
                                document.getElementById('po-name').value = data.customer.name || '';
                                document.getElementById('po-phone').value = data.customer.phone || '';
                                document.getElementById('po-email').value = data.customer.email || '';
                            });
                    });
                }
                ['#po-purpose', '#po-kind', '#po-mode'].forEach(function (selector) {
                    const $el = $(selector);
                    if (!$el.length) return;
                    resetSelect($el);
                    $el.select2({ width: '100%', minimumResultsForSearch: 0, dropdownParent: $('#sendMoneyModal') });
                });
                if (kindEl) $(kindEl).off('select2:select.payout').on('select2:select.payout', syncKind);
            }

            initPayoutSelects();
            const sendMoneyModal = document.getElementById('sendMoneyModal');
            if (sendMoneyModal) {
                sendMoneyModal.addEventListener('shown.bs.modal', initPayoutSelects);
            }

            const reviewBtn = document.getElementById('po-review');
            const form = document.getElementById('send-money-form');
            if (reviewBtn && form) {
                reviewBtn.addEventListener('click', function () {
                    if (!form.reportValidity()) return;
                    const kind = document.getElementById('po-kind').value;
                    document.getElementById('po-confirm-name').textContent = document.getElementById('po-name').value || '—';
                    document.getElementById('po-confirm-amount').textContent = document.getElementById('po-amount').value || '—';
                    document.getElementById('po-confirm-kind').textContent = document.getElementById('po-kind').selectedOptions[0]?.text || kind;
                    let dest = document.getElementById('po-email').value || document.getElementById('po-phone').value || '—';
                    if (kind === 'upi') dest = document.getElementById('po-upi').value || '—';
                    if (kind === 'bank') dest = (document.getElementById('po-bank').value || '—') + ' · ' + (document.getElementById('po-ifsc').value || '');
                    document.getElementById('po-confirm-dest').textContent = dest;
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('sendMoneyModal')).hide();
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmSendMoneyModal')).show();
                });
            }

            const cancelModal = document.getElementById('cancelPayoutModal');
            if (cancelModal) {
                cancelModal.addEventListener('show.bs.modal', function (event) {
                    const btn = event.relatedTarget;
                    const formEl = document.getElementById('cancel-payout-form');
                    if (!btn || !formEl) return;
                    formEl.action = btn.getAttribute('data-cancel-url') || '#';
                    document.getElementById('cancel-payout-label').textContent = btn.getAttribute('data-cancel-label') || '—';
                });
            }

            @if(!empty($openPayoutModal))
            bootstrap.Modal.getOrCreateInstance(document.getElementById('sendMoneyModal')).show();
            @endif
        })();
    </script>
    @endif
@endpush
