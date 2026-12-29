<div class="modal fade pl-colored-modal" id="razorpayRefundModal" tabindex="-1" aria-labelledby="razorpayRefundModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.payments.refund') }}" id="razorpay-refund-form">
                @csrf
                <input type="hidden" name="payment_id" id="rf-payment-id" value="{{ old('payment_id') }}">
                <input type="hidden" name="return_to" id="rf-return-to" value="{{ old('return_to', url()->full()) }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="razorpayRefundModalLabel">{{ translate('Issue_refund') }}</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <div class="modal-body">
                    <p class="pl-hint mb-2">{{ translate('Razorpay_refund_confirm_hint') }}</p>
                    <div class="pl-refund-summary mb-3">
                        <div><span>{{ translate('Txn_ID') }}</span><b id="rf-payment-label">—</b></div>
                        <div><span>{{ translate('Payer') }}</span><b id="rf-payer-label">—</b></div>
                        <div><span>{{ translate('Linked_record') }}</span><b id="rf-record-label">—</b></div>
                        <div><span>{{ translate('Amount_received') }}</span><b id="rf-paid-label">—</b></div>
                        <div><span>{{ translate('Already_refunded') }}</span><b id="rf-refunded-label">—</b></div>
                        <div><span>{{ translate('Refundable') }}</span><b id="rf-refundable-label">—</b></div>
                    </div>
                    <p class="pl-refund-warning d-none" id="rf-booking-warning">{{ translate('Razorpay_refund_active_booking_warning') }}</p>
                    <div class="mb-3">
                        <label class="form-label" for="rf-amount">{{ translate('Refund_amount') }}</label>
                        <input type="number" name="amount" id="rf-amount" class="form-control" min="0.01" step="0.01" value="{{ old('amount') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="rf-speed">{{ translate('Refund_speed') }}</label>
                        <select name="speed" id="rf-speed" class="form-select js-select" data-dropdown-parent="#razorpayRefundModal">
                            <option value="normal" @selected(old('speed', 'normal') === 'normal')>{{ translate('Normal_refund_5_7_days') }}</option>
                            <option value="optimum" @selected(old('speed') === 'optimum')>{{ translate('Instant_refund') }}</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="rf-note">{{ translate('Reason') }}</label>
                        <input type="text" name="note" id="rf-note" class="form-control" maxlength="500" value="{{ old('note') }}" placeholder="{{ translate('Optional_refund_reason') }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                    <button type="submit" class="btn btn-danger" id="rf-submit">{{ translate('Issue_refund') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
