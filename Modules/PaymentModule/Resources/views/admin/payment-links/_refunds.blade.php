<div class="card pl-card pl-filter-card mb-2">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="pl-filters pl-auto-filters" id="pl-refunds-filters">
            <input type="hidden" name="tab" value="refunds">
            <div class="pl-filter-field pl-filter-field--search">
                <label>{{ translate('Search') }}</label>
                <div class="pl-search-wrap">
                    <span class="material-icons">search</span>
                    <input type="search" name="search" class="form-control" value="{{ $search }}" placeholder="{{ translate('Search_razorpay_refunds') }}" autocomplete="off">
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
                <label>{{ translate('Refund_status') }}</label>
                <select name="refund_status" class="form-select js-select">
                    <option value="all" @selected(($refundStatus ?? 'all') === 'all')>{{ translate('All') }}</option>
                    <option value="pending" @selected(($refundStatus ?? '') === 'pending')>{{ translate('Refund_pending') }}</option>
                    <option value="processed" @selected(($refundStatus ?? '') === 'processed')>{{ translate('Refund_processed') }}</option>
                    <option value="failed" @selected(($refundStatus ?? '') === 'failed')>{{ translate('Refund_failed') }}</option>
                </select>
            </div>
        </form>
        <p class="pl-hint mb-0 mt-2">{{ translate('Showing') }} {{ $razorpayRange['label'] ?? translate('All_dates') }}. {{ translate('Choose_dates_for_older_refunds') }}</p>
        @if(!empty($razorpayRange['truncated']))
            <p class="pl-hint mb-0 mt-1">{{ translate('Refund_status_truncated') }}</p>
        @endif
    </div>
</div>

<div class="card pl-card pl-list-card">
    <div class="pl-list-scroll">
        <table class="table table-striped table-hover table-sm align-middle mb-0 pl-list-table pl-refunds-table">
            <thead>
            <tr>
                <th>{{ translate('Refunded_at') }}</th>
                <th>{{ translate('Refund_status') }}</th>
                <th>{{ translate('Amount') }}</th>
                <th>{{ translate('Bank_reference') }}</th>
                <th>{{ translate('Razorpay_refund_id') }}</th>
                <th>{{ translate('Txn_ID') }}</th>
                <th>{{ translate('Linked_record') }}</th>
                <th>{{ translate('Payer') }}</th>
                <th>{{ translate('Refund_speed') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse(($razorpayRefunds ?? []) as $item)
                <tr>
                    <td class="text-nowrap">{{ $item['created_at_label'] ?: '—' }}</td>
                    <td>
                        @php
                            $statusClass = match ($item['status'] ?? '') {
                                'processed' => 'refunded',
                                'failed' => 'cancelled',
                                default => 'pending',
                            };
                        @endphp
                        <div class="pl-refund-status">
                            <span class="pl-status pl-status--{{ $statusClass }}">{{ $item['status_label'] ?: '—' }}</span>
                            @if(!empty($item['transfer_remark']))
                                <button type="button"
                                        class="pl-refund-info"
                                        data-remark="{{ $item['transfer_remark'] }}"
                                        aria-label="{{ translate('Refund_remark_info') }}">
                                    <span class="material-icons">info</span>
                                </button>
                            @endif
                        </div>
                    </td>
                    <td class="text-nowrap">{{ with_currency_symbol($item['amount'] ?? 0) }}</td>
                    <td class="pl-txid" title="{{ $item['arn'] ?? '' }}">{{ $item['arn'] ?: '—' }}</td>
                    <td class="pl-txid" title="{{ $item['refund_id'] }}">{{ $item['refund_id'] ?: '—' }}</td>
                    <td class="pl-txid" title="{{ $item['payment_id'] }}">{{ $item['payment_id'] ?: '—' }}</td>
                    <td>
                        @if(!empty($item['record_url']) && !empty($item['record_label']))
                            <a href="{{ $item['record_url'] }}">{{ $item['record_label'] }}</a>
                        @else
                            {{ $item['record_label'] ?: '—' }}
                        @endif
                    </td>
                    <td title="{{ $item['payer_name'] }} {{ $item['contact'] }}">
                        <div class="pl-payer">{{ $item['payer_name'] }}</div>
                        <div class="pl-subline">{{ $item['contact'] ?: ($item['email'] ?: '—') }}</div>
                    </td>
                    <td>{{ $item['speed_label'] ?: ((($item['speed'] ?? '') === 'instant' || ($item['speed'] ?? '') === 'optimum') ? translate('Instant_refund') : translate('Normal_refund_5_7_days')) }}</td>
                    <td class="text-end text-nowrap">
                        <div class="pl-row-actions">
                            <button type="button"
                                    class="pl-action pl-refund-details"
                                    data-bs-toggle="modal"
                                    data-bs-target="#razorpayRefundDetailModal"
                                    data-refund='@json($item)'
                                    title="{{ translate('Details') }}"
                                    aria-label="{{ translate('Details') }}">
                                <span class="material-icons">visibility</span>
                                <span>{{ translate('Details') }}</span>
                            </button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">{{ translate('No_razorpay_refunds_yet') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if(!empty($razorpayRefunds) && $razorpayRefunds->total() > 0)
        <div class="card-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="pl-hint">{{ translate('Showing') }} {{ $razorpayRefunds->firstItem() }}–{{ $razorpayRefunds->lastItem() }} / {{ $razorpayRefunds->total() }}</span>
            @if($razorpayRefunds->hasPages())
                {{ $razorpayRefunds->links() }}
            @endif
        </div>
    @endif
</div>

<div class="modal fade pl-colored-modal" id="razorpayRefundDetailModal" tabindex="-1" aria-labelledby="razorpayRefundDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered pl-detail-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="razorpayRefundDetailModalLabel">{{ translate('Refund_details') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body pl-detail-body">
                <div class="pl-detail-hero">
                    <div>
                        <div class="pl-detail-amount" data-field="amount">—</div>
                        <div class="pl-subline" data-field="created_at">—</div>
                    </div>
                    <div class="pl-refund-status">
                        <span class="pl-status pl-status--pending" data-field="status">—</span>
                        <button type="button" class="pl-refund-info d-none" data-field-remark="transfer_remark" data-remark="" aria-label="{{ translate('Refund_remark_info') }}">
                            <span class="material-icons">info</span>
                        </button>
                    </div>
                </div>
                <div class="pl-refund-remark pl-refund-remark--detail" data-field="transfer_remark">—</div>
                <div class="pl-detail-grid">
                    <div class="pl-detail-item pl-detail-item--wide"><span>{{ translate('Razorpay_refund_id') }}</span><b data-field="refund_id">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide"><span>{{ translate('Txn_ID') }}</span><b data-field="payment_id">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Customer_transfer') }}</span><b data-field="transfer_label">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Refund_status') }}</span><b data-field="status_label">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Refund_speed') }}</span><b data-field="speed_label">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Payer') }}</span><b data-field="payer_name">—</b></div>
                    <div class="pl-detail-item"><span>{{ translate('Phone') }}</span><b data-field="contact">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="record_label"><span>{{ translate('Linked_record') }}</span><b data-field="record_label">—</b></div>
                    <div class="pl-detail-item" data-optional="payment_amount"><span>{{ translate('Amount_received') }}</span><b data-field="payment_amount">—</b></div>
                    <div class="pl-detail-item" data-optional="order_id"><span>{{ translate('Razorpay_order_id') }}</span><b data-field="order_id">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="destination"><span>{{ translate('Refund_destination') }}</span><b data-field="destination">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="arn"><span>{{ translate('Bank_reference') }}</span><b data-field="arn">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="note"><span>{{ translate('Note') }}</span><b data-field="note">—</b></div>
                    <div class="pl-detail-item pl-detail-item--wide" data-optional="receipt"><span>{{ translate('Receipt') }}</span><b data-field="receipt">—</b></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <a href="#" class="btn btn-outline-primary d-none" id="rf-open-payment-link">{{ translate('Payment_link') }}</a>
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Close') }}</button>
            </div>
        </div>
    </div>
</div>
