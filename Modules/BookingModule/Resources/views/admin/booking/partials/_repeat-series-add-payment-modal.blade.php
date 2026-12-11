@php
    $seriesAddPaymentRemaining = round((float) ($seriesAddPaymentRemaining ?? 0), 2);
    $seriesAddPaymentStatus = strtolower(trim((string) ($seriesAddPaymentStatus ?? ($booking->booking_status ?? ''))));
    $advancePaymentMethodGroups = $advancePaymentMethodGroups
        ?? \Modules\BookingModule\Services\AdminCompanyInflowPaymentService::advanceMethodGroups();
@endphp
<div class="modal fade" id="addPaymentModal-{{ $booking->id }}" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post"
                  action="{{ route('admin.booking.add-payment', $booking->id) }}"
                  class="add-payment-form"
                  data-due-amount="{{ $seriesAddPaymentRemaining }}"
                  data-loss-allocation="0"
                  novalidate>
                @csrf
                <input type="hidden" name="submit_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="modal-header">
                    <h5 class="modal-title">{{ translate('Add payment') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger d-none add-payment-modal-errors mb-3" role="alert"></div>
                    <p class="small text-muted">{{ translate('This payment is recorded on the whole repeat series.') }}</p>
                    <div class="mb-3">
                        <label class="form-label">{{ translate('Amount') }} <span class="text-danger">*</span> <small class="text-muted">({{ translate('Due amount') }}: {{ with_currency_symbol($seriesAddPaymentRemaining) }})</small></label>
                        <input type="number" step="0.01" min="0.01" max="{{ $seriesAddPaymentRemaining }}" name="amount" class="form-control add-payment-amount" required placeholder="{{ translate('Max') }} {{ with_currency_symbol($seriesAddPaymentRemaining) }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">{{ translate('Received by') }} <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="received_by" id="addPaymentReceivedProvider--{{ $booking->id }}" value="provider" @if($seriesAddPaymentStatus === 'ongoing') checked @endif>
                                <label class="form-check-label" for="addPaymentReceivedProvider--{{ $booking->id }}">{{ translate('Provider') }}</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="received_by" id="addPaymentReceivedCompany--{{ $booking->id }}" value="company" @if($seriesAddPaymentStatus !== 'ongoing') checked @endif>
                                <label class="form-check-label" for="addPaymentReceivedCompany--{{ $booking->id }}">{{ translate('Company') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3 add-payment-company-inflow-wrap d-none">
                        <div class="row g-2">
                            @include('bookingmodule::admin.booking.partials._admin-company-inflow-payment-method', [
                                'instanceId' => 'addpay-' . $booking->id,
                                'advancePaymentMethodGroups' => $advancePaymentMethodGroups,
                                'advancePmDisabled' => false,
                                'advancePmSelected' => '',
                            ])
                        </div>
                        <div class="mb-0 mt-2">
                            <label class="form-label">{{ translate('Reference_Note') }} <span class="text-muted small">({{ translate('Optional') }})</span></label>
                            <textarea name="company_inflow_note" class="form-control" rows="2" maxlength="2000" placeholder="{{ translate('Optional_note') }}"></textarea>
                            <small class="text-muted d-block mt-1 fz-11">{{ translate('Reference_note_can_fill_transaction_field') }}</small>
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">{{ translate('Date') }}</label>
                        <input type="date" name="date" class="form-control" value="{{ date('Y-m-d') }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
