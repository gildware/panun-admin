<div class="card pl-card pl-filter-card mb-2">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="pl-filters pl-auto-filters" id="pl-status-filters">
            <input type="hidden" name="tab" value="status">
            <div class="pl-filter-field pl-filter-field--search">
                <label>{{ translate('Search') }}</label>
                <div class="pl-search-wrap">
                    <span class="material-icons">search</span>
                    <input type="search" name="search" class="form-control" value="{{ $search }}" placeholder="{{ translate('Search_razorpay_payments') }}" autocomplete="off">
                </div>
            </div>
            <div class="pl-filter-field">
                <label>{{ translate('Date_range') }}</label>
                <select name="period" id="pl-period" class="form-select js-select">
                    <option value="all" @selected(($period ?? 'all') === 'all')>{{ translate('All_dates') }}</option>
                    <option value="this_month" @selected(($period ?? '') === 'this_month')>{{ translate('This_month') }}</option>
                    <option value="last_month" @selected(($period ?? '') === 'last_month')>{{ translate('Last_month') }}</option>
                    <option value="last_90" @selected(($period ?? '') === 'last_90')>{{ translate('Last_90_days') }}</option>
                    <option value="custom" @selected(($period ?? '') === 'custom')>{{ translate('Custom_dates') }}</option>
                </select>
            </div>
            <div class="pl-filter-field pl-filter-field--date">
                <label>{{ translate('From_date') }}</label>
                <input type="date" name="date_from" id="pl-date-from" class="form-control" value="{{ $dateFrom ?? '' }}">
            </div>
            <div class="pl-filter-field pl-filter-field--date">
                <label>{{ translate('To_date') }}</label>
                <input type="date" name="date_to" id="pl-date-to" class="form-control" value="{{ $dateTo ?? '' }}">
            </div>
            <div class="pl-filter-field">
                <label>{{ translate('Status') }}</label>
                <select name="pay_status" class="form-select js-select">
                    <option value="received" @selected(($payStatus ?? 'received') === 'received')>{{ translate('Received') }}</option>
                    <option value="all" @selected(($payStatus ?? '') === 'all')>{{ translate('All') }}</option>
                    <option value="failed" @selected(($payStatus ?? '') === 'failed')>{{ translate('Failed') }}</option>
                    <option value="authorized" @selected(($payStatus ?? '') === 'authorized')>{{ translate('Authorized') }}</option>
                    <option value="refunded" @selected(($payStatus ?? '') === 'refunded')>{{ translate('Refunded') }}</option>
                </select>
            </div>
            <div class="pl-filter-field">
                <label>{{ translate('Source') }}</label>
                <select name="source" class="form-select js-select">
                    <option value="all" @selected(($source ?? 'all') === 'all')>{{ translate('All') }}</option>
                    <option value="payment_link" @selected(($source ?? '') === 'payment_link')>{{ translate('Payment_link') }}</option>
                    <option value="app" @selected(($source ?? '') === 'app')>{{ translate('App_checkout') }}</option>
                </select>
            </div>
            <div class="pl-filter-field">
                <label>{{ translate('Method') }}</label>
                <select name="method" class="form-select js-select">
                    <option value="all" @selected(($method ?? 'all') === 'all')>{{ translate('All') }}</option>
                    <option value="upi" @selected(($method ?? '') === 'upi')>{{ translate('UPI') }}</option>
                    <option value="card" @selected(($method ?? '') === 'card')>{{ translate('Card') }}</option>
                    <option value="netbanking" @selected(($method ?? '') === 'netbanking')>{{ translate('Netbanking') }}</option>
                    <option value="wallet" @selected(($method ?? '') === 'wallet')>{{ translate('Wallet') }}</option>
                </select>
            </div>
        </form>
        <p class="pl-hint mb-0 mt-2">{{ translate('Showing') }} {{ $razorpayRange['label'] ?? translate('All_dates') }}. {{ translate('Choose_dates_for_older_payments') }}</p>
        @if(!empty($razorpayRange['truncated']))
            <p class="pl-hint mb-0 mt-1">{{ translate('Payment_status_truncated') }}</p>
        @endif
    </div>
</div>

<div class="card pl-card pl-list-card">
    <div class="pl-list-scroll">
        <table class="table table-striped table-hover table-sm align-middle mb-0 pl-list-table pl-status-table">
            <thead>
            <tr>
                <th>{{ translate('Paid_at') }}</th>
                <th>{{ translate('Linked_record') }}</th>
                <th>{{ translate('Amount') }}</th>
                <th>{{ translate('Status') }}</th>
                <th>{{ translate('Payer') }}</th>
                <th>{{ translate('Source') }}</th>
                <th>{{ translate('Method') }}</th>
                <th>{{ translate('Txn_ID') }}</th>
                <th>{{ translate('Razorpay_order_id') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse(($razorpayPayments ?? []) as $item)
                <tr>
                    <td class="text-nowrap">{{ $item['paid_at_label'] ?: '—' }}</td>
                    <td>
                        @if(!empty($item['record_url']) && !empty($item['record_label']))
                            <a href="{{ $item['record_url'] }}">{{ $item['record_label'] }}</a>
                        @else
                            {{ $item['record_label'] ?: '—' }}
                        @endif
                    </td>
                    <td class="text-nowrap">
                        {{ with_currency_symbol($item['amount'] ?? 0) }}
                        @if(($item['amount_refunded'] ?? 0) > 0)
                            <div class="pl-subline">{{ translate('Refunded') }} {{ with_currency_symbol($item['amount_refunded']) }}</div>
                        @endif
                    </td>
                    <td>
                        @php
                            $displayStatus = $item['display_status'] ?? $item['status'];
                            $statusClass = match ($displayStatus) {
                                'captured' => 'paid',
                                'failed' => 'cancelled',
                                'refunded', 'partial_refund', 'refund_pending' => 'refunded',
                                default => 'pending',
                            };
                            $statusLabel = match ($displayStatus) {
                                'partial_refund' => translate('Partially_refunded'),
                                'refund_pending' => translate('Refund_pending'),
                                'refunded' => translate('Refunded'),
                                'captured' => translate('Received'),
                                default => ucfirst((string) ($item['status'] ?: '—')),
                            };
                        @endphp
                        <span class="pl-status pl-status--{{ $statusClass }}">{{ $statusLabel }}</span>
                        @if(!empty($item['refund_status_label']))
                            <div class="pl-subline">{{ $item['refund_status_label'] }}@if(!empty($item['refund_id'])) · {{ $item['refund_id'] }}@endif</div>
                        @endif
                    </td>
                    <td title="{{ $item['payer_name'] }} {{ $item['contact'] }}">
                        <div class="pl-payer">{{ $item['payer_name'] }}</div>
                        <div class="pl-subline">{{ $item['contact'] ?: ($item['email'] ?: '—') }}</div>
                    </td>
                    <td><span class="pl-pill pl-pill--{{ $item['source'] === 'payment_link' ? 'booking' : 'provider_collect' }}">{{ $item['source_label'] }}</span></td>
                    <td title="{{ $item['instrument'] }}">{{ $item['instrument'] ?: '—' }}</td>
                    <td class="pl-txid" title="{{ $item['payment_id'] }}">{{ $item['payment_id'] ?: '—' }}</td>
                    <td title="{{ $item['order_id'] }}">{{ $item['order_id'] ?: '—' }}</td>
                    <td class="text-end text-nowrap">
                        <div class="pl-row-actions">
                            <button type="button"
                                    class="pl-action pl-pay-details"
                                    data-bs-toggle="modal"
                                    data-bs-target="#razorpayPaymentDetailModal"
                                    data-payment='@json(collect($item)->except(['paid_at'])->all())'
                                    title="{{ translate('Details') }}"
                                    aria-label="{{ translate('Details') }}">
                                <span class="material-icons">visibility</span>
                                <span>{{ translate('Details') }}</span>
                            </button>
                            @if(!empty($item['can_refund']) && auth()->user()?->can('razorpay_refund'))
                                <button type="button"
                                        class="pl-action pl-action--danger pl-pay-refund"
                                        data-bs-toggle="modal"
                                        data-bs-target="#razorpayRefundModal"
                                        data-payment='@json(collect($item)->except(['paid_at'])->all())'
                                        title="{{ translate('Refund') }}"
                                        aria-label="{{ translate('Refund') }}">
                                    <span class="material-icons">undo</span>
                                    <span>{{ translate('Refund') }}</span>
                                </button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">{{ translate('No_razorpay_payments_yet') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if(!empty($razorpayPayments) && $razorpayPayments->total() > 0)
        <div class="card-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="pl-hint">{{ translate('Showing') }} {{ $razorpayPayments->firstItem() }}–{{ $razorpayPayments->lastItem() }} / {{ $razorpayPayments->total() }}</span>
            @if($razorpayPayments->hasPages())
                {{ $razorpayPayments->links() }}
            @endif
        </div>
    @endif
</div>

<div class="modal fade pl-colored-modal" id="razorpayPaymentDetailModal" tabindex="-1" aria-labelledby="razorpayPaymentDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered pl-detail-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="razorpayPaymentDetailModalLabel">{{ translate('Payment_details') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body pl-detail-body">
                <div class="pl-detail-hero">
                    <div>
                        <div class="pl-detail-amount" data-field="amount">—</div>
                        <div class="pl-subline" data-field="paid_at">—</div>
                    </div>
                    <span class="pl-status pl-status--pending" data-field="status">—</span>
                </div>
                <div class="pl-detail-grid">
                    <div class="pl-detail-item"><span>{{ translate('Txn_ID') }}</span><b data-field="payment_id">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Razorpay_order_id') }}</span><b data-field="order_id">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Method') }}</span><b data-field="instrument">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Source') }}</span><b data-field="source_label">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Payer') }}</span><b data-field="payer_name">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Phone') }}</span><b data-field="contact">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="email"><span>{{ translate('Email') }}</span><b data-field="email">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="record_label"><span>{{ translate('Linked_record') }}</span><b data-field="record_label">—</b></div>
                    <div class="pl-detail-item" data-optional="amount_refunded"><span>{{ translate('Refunded') }}</span><b data-field="amount_refunded">—</b></div>
                    <div class="pl-detail-item" data-optional="refundable_amount"><span>{{ translate('Refundable') }}</span><b data-field="refundable_amount">—</b></div>
                    <div class="pl-detail-item" data-optional="refund_status_label"><span>{{ translate('Refund_status') }}</span><b data-field="refund_status_label">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="refund_id"><span>{{ translate('Razorpay_refund_id') }}</span><b data-field="refund_id">—</b></div>
                    <div class="pl-detail-item" data-optional="vpa"><span>{{ translate('UPI') }}</span><b data-field="vpa">—</b></div>
                    <div class="pl-detail-item" data-optional="bank"><span>{{ translate('Bank') }}</span><b data-field="bank">—</b></div>
                    <div class="pl-detail-item" data-optional="wallet"><span>{{ translate('Wallet') }}</span><b data-field="wallet">—</b></div>
                    <div class="pl-detail-item" data-optional="card"><span>{{ translate('Card') }}</span><b data-field="card">—</b></div>
                    <div class="pl-detail-item" data-optional="fee"><span>{{ translate('Fee') }}</span><b data-field="fee">—</b></div>
                    <div class="pl-detail-item" data-optional="tax"><span>{{ translate('Tax') }}</span><b data-field="tax">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="payment_request_id"><span>{{ translate('Payment_request_id') }}</span><b data-field="payment_request_id">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="description"><span>{{ translate('Description') }}</span><b data-field="description">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="error_description"><span>{{ translate('Error') }}</span><b data-field="error_description">—</b></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                @can('razorpay_refund')
                    <button type="button" class="btn btn-outline-danger d-none" id="rf-from-details">{{ translate('Refund') }}</button>
                @endcan
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Close') }}</button>
            </div>
        </div>
    </div>
</div>
