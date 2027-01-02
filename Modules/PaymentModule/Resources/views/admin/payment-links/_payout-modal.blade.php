@php
    $capability = $payoutCapability ?? ['ready' => false, 'message' => ''];
    $prefill = $payoutPrefill ?? ['customer_id' => '', 'booking_id' => '', 'customer' => null];
    $customer = $prefill['customer'] ?? null;
@endphp
<div class="modal fade pl-colored-modal" id="sendMoneyModal" tabindex="-1" aria-labelledby="sendMoneyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.payments.payouts.store') }}" id="send-money-form">
                @csrf
                <input type="hidden" name="booking_id" id="po-booking-id" value="{{ old('booking_id', $prefill['booking_id'] ?? '') }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="sendMoneyModalLabel">{{ translate('Send_money_to_customer') }}</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <div class="modal-body">
                    @if(empty($capability['ready']))
                        <div class="alert alert-warning py-2">{{ $capability['message'] ?? translate('RazorpayX_payouts_not_enabled') }}</div>
                    @else
                        <p class="pl-hint mb-2">{{ translate('Send_money_hint') }}</p>
                    @endif
                    <div class="mb-3">
                        <label class="form-label" for="po-customer">{{ translate('Customer') }}</label>
                        <select name="customer_id" id="po-customer" class="form-select js-select js-select-manual" data-dropdown-parent="#sendMoneyModal" data-placeholder="{{ translate('Search_customer') }}">
                            @if(!empty($prefill['customer_id']))
                                <option value="{{ $prefill['customer_id'] }}" selected>{{ $customer['name'] ?? $prefill['customer_id'] }}</option>
                            @endif
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="po-name">{{ translate('Recipient_name') }}</label>
                        <input type="text" name="recipient_name" id="po-name" class="form-control" maxlength="120" value="{{ old('recipient_name', $customer['name'] ?? '') }}" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="po-phone">{{ translate('Phone') }}</label>
                            <input type="text" name="recipient_phone" id="po-phone" class="form-control" maxlength="32" value="{{ old('recipient_phone', $customer['phone'] ?? '') }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="po-email">{{ translate('Email') }}</label>
                            <input type="email" name="recipient_email" id="po-email" class="form-control" maxlength="191" value="{{ old('recipient_email', $customer['email'] ?? '') }}">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="po-amount">{{ translate('Amount') }}</label>
                            <input type="number" name="amount" id="po-amount" class="form-control" min="1" step="0.01" value="{{ old('amount') }}" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="po-purpose">{{ translate('Purpose') }}</label>
                            <select name="purpose" id="po-purpose" class="form-select js-select js-select-manual" data-dropdown-parent="#sendMoneyModal">
                                <option value="refund" @selected(old('purpose', 'refund') === 'refund')>{{ translate('Payout_purpose_refund') }}</option>
                                <option value="cashback" @selected(old('purpose') === 'cashback')>{{ translate('Payout_purpose_cashback') }}</option>
                                <option value="payout" @selected(old('purpose') === 'payout')>{{ translate('Payout_purpose_payout') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="po-kind">{{ translate('Payout_method') }}</label>
                        <select name="kind" id="po-kind" class="form-select js-select js-select-manual" data-dropdown-parent="#sendMoneyModal">
                            <option value="payout_link" @selected(old('kind', 'payout_link') === 'payout_link')>{{ translate('Payout_link') }}</option>
                            <option value="upi" @selected(old('kind') === 'upi')>{{ translate('Payout_to_upi') }}</option>
                            <option value="bank" @selected(old('kind') === 'bank')>{{ translate('Payout_to_bank') }}</option>
                        </select>
                        <p class="pl-hint mb-0 mt-1" id="po-kind-hint">{{ translate('Payout_link_hint') }}</p>
                    </div>
                    <div class="mb-3 d-none" data-payout-kind="upi">
                        <label class="form-label" for="po-upi">{{ translate('UPI_ID') }}</label>
                        <input type="text" name="upi_id" id="po-upi" class="form-control" maxlength="191" value="{{ old('upi_id') }}" placeholder="name@upi">
                    </div>
                    <div class="d-none" data-payout-kind="bank">
                        <div class="mb-3">
                            <label class="form-label" for="po-holder">{{ translate('Account_holder_name') }}</label>
                            <input type="text" name="account_holder" id="po-holder" class="form-control" maxlength="120" value="{{ old('account_holder') }}">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label" for="po-bank">{{ translate('Bank_account_number') }}</label>
                                <input type="text" name="bank_account" id="po-bank" class="form-control" maxlength="32" value="{{ old('bank_account') }}">
                            </div>
                            <div class="col-5">
                                <label class="form-label" for="po-ifsc">{{ translate('IFSC') }}</label>
                                <input type="text" name="ifsc" id="po-ifsc" class="form-control" maxlength="16" value="{{ old('ifsc') }}">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="po-mode">{{ translate('Transfer_mode') }}</label>
                            <select name="mode" id="po-mode" class="form-select js-select js-select-manual" data-dropdown-parent="#sendMoneyModal">
                                <option value="IMPS" @selected(old('mode', 'IMPS') === 'IMPS')>IMPS</option>
                                <option value="NEFT" @selected(old('mode') === 'NEFT')>NEFT</option>
                                <option value="RTGS" @selected(old('mode') === 'RTGS')>RTGS</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="po-note">{{ translate('Reason') }}</label>
                        <input type="text" name="note" id="po-note" class="form-control" maxlength="500" value="{{ old('note') }}" placeholder="{{ translate('Optional_payout_reason') }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                    <button type="button" class="btn btn--primary" id="po-review">{{ translate('Review_and_send') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade pl-colored-modal" id="confirmSendMoneyModal" tabindex="-1" aria-labelledby="confirmSendMoneyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmSendMoneyModalLabel">{{ translate('Confirm_send_money') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">{{ translate('Confirm_send_money_hint') }}</p>
                <div class="pl-refund-summary">
                    <div><span>{{ translate('Customer') }}</span><b id="po-confirm-name">—</b></div>
                    <div><span>{{ translate('Amount') }}</span><b id="po-confirm-amount">—</b></div>
                    <div><span>{{ translate('Payout_method') }}</span><b id="po-confirm-kind">—</b></div>
                    <div><span>{{ translate('Destination') }}</span><b id="po-confirm-dest">—</b></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Back') }}</button>
                <button type="submit" form="send-money-form" class="btn btn--primary" id="po-confirm-submit">{{ translate('Send_money') }}</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade pl-colored-modal" id="cancelPayoutModal" tabindex="-1" aria-labelledby="cancelPayoutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="#" id="cancel-payout-form">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="cancelPayoutModalLabel">{{ translate('Cancel_payout_link') }}</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0">{{ translate('Cancel_payout_link_hint') }}</p>
                    <p class="fw-semibold mt-2 mb-0" id="cancel-payout-label">—</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Keep_payout_link') }}</button>
                    <button type="submit" class="btn btn-danger">{{ translate('Cancel_payout_link') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
