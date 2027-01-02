@php
    $capability = $payoutCapability ?? ['status' => 'unreachable', 'ready' => false, 'message' => translate('RazorpayX_request_failed'), 'account_number_set' => false];
    $settings = $payoutSettings ?? ['account_number' => ''];
    $prefill = $payoutPrefill ?? ['customer_id' => '', 'booking_id' => '', 'customer' => null];
@endphp

@if(!empty($capability['message']))
    <div class="alert {{ !empty($capability['ready']) ? 'alert-success' : 'alert-warning' }} py-2">
        {{ $capability['message'] }}
        @if(!empty($capability['razorpay_error']) && empty($capability['ready']))
            <div class="pl-hint mt-1">{{ translate('Razorpay_response') }}: {{ $capability['razorpay_error'] }}</div>
        @endif
    </div>
@endif

<div class="card pl-card pl-filter-card mb-2">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.payments.payouts.settings') }}" class="pl-filters" id="pl-payout-settings">
            @csrf
            <div class="pl-filter-field pl-filter-field--search">
                <label>{{ translate('RazorpayX_account_number') }}</label>
                <input type="text" name="account_number" class="form-control" value="{{ old('account_number', $settings['account_number'] ?? '') }}" placeholder="{{ translate('RazorpayX_account_number_placeholder') }}" autocomplete="off">
            </div>
            <div class="pl-filter-field">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
            </div>
            <div class="pl-filter-field">
                <label>&nbsp;</label>
                <button type="submit" form="pl-payout-recheck" class="btn btn--secondary">{{ translate('Check_payout_access') }}</button>
            </div>
        </form>
        <form method="POST" action="{{ route('admin.payments.payouts.recheck') }}" id="pl-payout-recheck" class="d-none">
            @csrf
        </form>
        <p class="pl-hint mb-0 mt-2">{{ translate('RazorpayX_account_number_hint') }}</p>
    </div>
</div>

<div class="card pl-card pl-filter-card mb-2">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="pl-filters pl-auto-filters" id="pl-payouts-filters">
            <input type="hidden" name="tab" value="payouts">
            <div class="pl-filter-field pl-filter-field--search">
                <label>{{ translate('Search') }}</label>
                <div class="pl-search-wrap">
                    <span class="material-icons">search</span>
                    <input type="search" name="search" class="form-control" value="{{ $search }}" placeholder="{{ translate('Search_razorpay_payouts') }}" autocomplete="off">
                </div>
            </div>
            <div class="pl-filter-field">
                <label>{{ translate('Payout_status') }}</label>
                <select name="payout_status" class="form-select js-select">
                    <option value="all" @selected(($payoutStatus ?? 'all') === 'all')>{{ translate('All') }}</option>
                    <option value="issued" @selected(($payoutStatus ?? '') === 'issued')>{{ translate('Payout_link_issued') }}</option>
                    <option value="pending" @selected(($payoutStatus ?? '') === 'pending')>{{ translate('Payout_pending') }}</option>
                    <option value="processing" @selected(($payoutStatus ?? '') === 'processing')>{{ translate('Payout_processing') }}</option>
                    <option value="queued" @selected(($payoutStatus ?? '') === 'queued')>{{ translate('Payout_queued') }}</option>
                    <option value="processed" @selected(($payoutStatus ?? '') === 'processed')>{{ translate('Payout_processed') }}</option>
                    <option value="failed" @selected(($payoutStatus ?? '') === 'failed')>{{ translate('Payout_failed') }}</option>
                    <option value="cancelled" @selected(($payoutStatus ?? '') === 'cancelled')>{{ translate('Payout_cancelled') }}</option>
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
                <th>{{ translate('Payout_status') }}</th>
                <th>{{ translate('Amount') }}</th>
                <th>{{ translate('Customer') }}</th>
                <th>{{ translate('Payout_method') }}</th>
                <th>{{ translate('Destination') }}</th>
                <th>{{ translate('Reference') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse(($razorpayPayouts ?? []) as $item)
                @php
                    $statusClass = match ($item->status) {
                        'processed' => 'paid',
                        'failed', 'reversed', 'cancelled' => 'cancelled',
                        default => 'pending',
                    };
                    $payoutService = app(\Modules\PaymentModule\Services\RazorpayPayoutService::class);
                @endphp
                <tr>
                    <td class="text-nowrap">{{ $item->created_at?->format('d M Y, H:i') ?: '—' }}</td>
                    <td>
                        <span class="pl-status pl-status--{{ $statusClass }}">{{ $payoutService->statusLabel((string) $item->status) }}</span>
                        @if(filled($item->failure_reason))
                            <div class="pl-subline">{{ $item->failure_reason }}</div>
                        @endif
                    </td>
                    <td class="text-nowrap">{{ with_currency_symbol($item->amount) }}</td>
                    <td>
                        <div class="pl-payer">{{ $item->recipient_name }}</div>
                        <div class="pl-subline">{{ $item->recipient_phone ?: ($item->recipient_email ?: '—') }}</div>
                    </td>
                    <td>{{ $payoutService->kindLabel((string) $item->kind) }}</td>
                    <td>
                        <div>{{ $item->destination_label ?: '—' }}</div>
                        @if(filled($item->short_url))
                            <a href="{{ $item->short_url }}" target="_blank" rel="noopener">{{ translate('Open_payout_link') }}</a>
                        @endif
                    </td>
                    <td class="pl-txid">{{ $item->utr ?: ($item->razorpay_payout_id ?: ($item->razorpay_payout_link_id ?: '—')) }}</td>
                    <td class="text-end text-nowrap">
                        <div class="pl-row-actions">
                            @if($item->canRefresh())
                                <form method="POST" action="{{ route('admin.payments.payouts.refresh', $item->id) }}">
                                    @csrf
                                    <button type="submit" class="pl-action" title="{{ translate('Refresh_status') }}">
                                        <span class="material-icons">refresh</span>
                                        <span>{{ translate('Refresh_status') }}</span>
                                    </button>
                                </form>
                            @endif
                            @if($item->canCancel())
                                <button type="button"
                                        class="pl-action"
                                        data-bs-toggle="modal"
                                        data-bs-target="#cancelPayoutModal"
                                        data-cancel-url="{{ route('admin.payments.payouts.cancel', $item->id) }}"
                                        data-cancel-label="{{ $item->recipient_name }} · {{ with_currency_symbol($item->amount) }}">
                                    <span class="material-icons">close</span>
                                    <span>{{ translate('Cancel') }}</span>
                                </button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">{{ translate('No_razorpay_payouts_yet') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if(!empty($razorpayPayouts) && $razorpayPayouts->total() > 0)
        <div class="card-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="pl-hint">{{ translate('Showing') }} {{ $razorpayPayouts->firstItem() }}–{{ $razorpayPayouts->lastItem() }} / {{ $razorpayPayouts->total() }}</span>
            @if($razorpayPayouts->hasPages())
                {{ $razorpayPayouts->links() }}
            @endif
        </div>
    @endif
</div>
