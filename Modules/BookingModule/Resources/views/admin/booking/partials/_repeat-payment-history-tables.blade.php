@php
    $installmentPayload = booking_installment_payments_payload($booking);
    $installmentRows = [];
    foreach ($installmentPayload['rows'] ?? [] as $row) {
        $dateRaw = (string) ($row['date'] ?? '');
        $installmentRows[] = [
            'id' => (string) ($row['id'] ?? ''),
            'paid_with' => (string) ($row['paid_with'] ?? ''),
            'serial' => $row['serial'] ?? 0,
            'date_label' => $dateRaw !== '' ? \Carbon\Carbon::parse($dateRaw)->format('d M Y, H:i:s') : '—',
            'received_by_label' => $row['received_by_label'] ?? '—',
            'amount' => $row['amount'] ?? 0,
            'payment_method_label' => $row['payment_method_label'] ?? '—',
            'transaction_id' => ! empty($row['transaction_id']) ? $row['transaction_id'] : '—',
            'due_after_payment' => $row['due_after_payment'] ?? 0,
        ];
    }
    $hasInstallments = count($installmentRows) > 0;
    $showInstallmentPaymentDeleteColumn = auth()->check()
        && auth()->user()->can('booking_can_manage_status')
        && ! in_array(strtolower(trim((string) ($booking->booking_status ?? ''))), ['canceled', 'cancelled', 'refunded'], true);
    $installmentColumnCount = $showInstallmentPaymentDeleteColumn ? 8 : 7;
    $refundLedgerRows = \Modules\TransactionModule\Entities\LedgerTransaction::query()
        ->where('booking_id', $booking->id)
        ->where('reason', \Modules\TransactionModule\Entities\LedgerTransaction::REASON_REFUND)
        ->where('type', \Modules\TransactionModule\Entities\LedgerTransaction::TYPE_OUT)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get();
    $refundDisplayRows = [];
    foreach ($refundLedgerRows as $idx => $lt) {
        $note = trim((string) ($lt->reference_note ?? ''));
        if ($note === 'wallet_refund') {
            $note = '';
        }
        $refundDisplayRows[] = [
            'serial' => $idx + 1,
            'date_label' => $lt->created_at ? $lt->created_at->format('d M Y, H:i:s') : '—',
            'amount' => (float) ($lt->amount ?? 0),
            'transaction_id' => $lt->transaction_id ? (string) $lt->transaction_id : '—',
            'note' => $note !== '' ? \Illuminate\Support\Str::limit($note, 120) : '—',
        ];
    }
    $hasRefundLedger = count($refundDisplayRows) > 0;
    $canRevertWalletRefund = auth()->check() && auth()->user()->can('booking_can_manage_status');
    $showCustomerRefundActionColumn = $canRevertWalletRefund && $refundLedgerRows->contains(function ($lt) {
        $wallet = function_exists('booking_wallet_refund_is_revertible') && booking_wallet_refund_is_revertible($lt);
        $transfer = function_exists('booking_transfer_refund_is_revertible') && booking_transfer_refund_is_revertible($lt);

        return $wallet || $transfer;
    });
    $snap = booking_provider_api_payment_snapshot($booking);
    $showRefundSnapshot = array_key_exists('refundable_amount', $snap) && (float) ($snap['refundable_amount'] ?? 0) > 0.009;
    $showRefundHistoryBlock = $hasRefundLedger || $showRefundSnapshot;
@endphp

<p class="text-uppercase text-muted fz-11 mb-2 fw-semibold">{{ translate('Installment_payments') }}</p>
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle fz-12 mb-0">
        <thead class="table-light">
            <tr>
                <th class="text-nowrap">#</th>
                <th class="text-nowrap">{{ translate('Date_time_added') }}</th>
                <th class="text-nowrap">{{ translate('Received by') }}</th>
                <th class="text-nowrap">{{ translate('Amount') }}</th>
                <th class="text-nowrap">{{ translate('Payment_Method') }}</th>
                <th class="text-nowrap">{{ translate('transaction_id') }}</th>
                <th class="text-nowrap">{{ translate('Due_after_this_payment') }}</th>
                @if($showInstallmentPaymentDeleteColumn)
                    <th class="text-nowrap text-end">{{ translate('Action') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @if($hasInstallments)
                @foreach($installmentRows as $pp)
                    <tr>
                        <td>{{ $pp['serial'] }}</td>
                        <td class="text-nowrap">{{ $pp['date_label'] }}</td>
                        <td>{{ $pp['received_by_label'] }}</td>
                        <td class="text-end fw-medium">{{ with_currency_symbol($pp['amount']) }}</td>
                        <td class="text-break">{{ $pp['payment_method_label'] }}</td>
                        <td class="text-break">{{ $pp['transaction_id'] }}</td>
                        <td class="text-end">{{ with_currency_symbol($pp['due_after_payment']) }}</td>
                        @if($showInstallmentPaymentDeleteColumn)
                            <td class="text-end text-nowrap">
                                @if($pp['paid_with'] === 'admin_entry' && $pp['id'] !== '')
                                    <button type="button"
                                        class="btn btn-outline-danger btn-sm py-0 px-2 fz-11"
                                        title="{{ translate('Delete_payment_entry') }}"
                                        data-bs-toggle="modal"
                                        data-bs-target="#deleteAdminPartialPaymentConfirm-{{ $booking->id }}"
                                        data-partial-payment-id="{{ $pp['id'] }}"
                                        data-amount-line="{{ e(translate('Amount')) }}: {{ e(with_currency_symbol($pp['amount'])) }}">{{ translate('Delete') }}</button>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            @else
                <tr>
                    <td colspan="{{ $installmentColumnCount }}" class="text-center text-muted py-3">{{ translate('No data available') }}</td>
                </tr>
            @endif
        </tbody>
    </table>
</div>

@if($showRefundHistoryBlock)
    <p class="text-uppercase text-muted fz-11 mb-2 fw-semibold mt-4">{{ translate('Refunds_to_customer') }}</p>
    @if($hasRefundLedger)
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle fz-12 mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-nowrap">#</th>
                        <th class="text-nowrap">{{ translate('Date_time_added') }}</th>
                        <th class="text-nowrap">{{ translate('Amount') }}</th>
                        <th class="text-nowrap">{{ translate('transaction_id') }}</th>
                        <th class="text-nowrap">{{ translate('Reference_Note') }}</th>
                        @if($showCustomerRefundActionColumn)
                            <th class="text-nowrap text-end">{{ translate('Action') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($refundLedgerRows as $idx => $lt)
                        @php
                            $rr = $refundDisplayRows[$idx] ?? null;
                            $ltIsWalletRevertible = function_exists('booking_wallet_refund_is_revertible')
                                && booking_wallet_refund_is_revertible($lt);
                            $ltIsTransferRevertible = function_exists('booking_transfer_refund_is_revertible')
                                && booking_transfer_refund_is_revertible($lt);
                        @endphp
                        @if($rr)
                        <tr>
                            <td>{{ $rr['serial'] }}</td>
                            <td class="text-nowrap">{{ $rr['date_label'] }}</td>
                            <td class="text-end fw-medium text-danger">-{{ with_currency_symbol($rr['amount']) }}</td>
                            <td class="text-break">{{ $rr['transaction_id'] }}</td>
                            <td class="text-break">{{ $rr['note'] }}</td>
                            @if($showCustomerRefundActionColumn)
                                <td class="text-end text-nowrap">
                                    @if($ltIsWalletRevertible)
                                        <button type="button"
                                            class="btn btn-outline-danger btn-sm py-0 px-2 fz-11"
                                            title="{{ translate('Revert_wallet_refund') }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#revertWalletRefundConfirm-{{ $booking->id }}"
                                            data-ledger-id="{{ $lt->id }}"
                                            data-amount-line="{{ e(translate('Refunded_to_wallet')) }}: {{ e(with_currency_symbol($rr['amount'])) }}">{{ translate('Revert_wallet_refund') }}</button>
                                    @elseif($ltIsTransferRevertible)
                                        <button type="button"
                                            class="btn btn-outline-danger btn-sm py-0 px-2 fz-11"
                                            title="{{ translate('Cancel_refund') }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#revertTransferRefundConfirm-{{ $booking->id }}"
                                            data-ledger-id="{{ $lt->id }}"
                                            data-amount-line="{{ e(translate('Refunded_via_transfer')) }}: {{ e(with_currency_symbol($rr['amount'])) }}">{{ translate('Cancel_refund') }}</button>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-muted fz-12 mb-0">{{ translate('No_refund_transactions_recorded_yet') }}</p>
    @endif
@endif
