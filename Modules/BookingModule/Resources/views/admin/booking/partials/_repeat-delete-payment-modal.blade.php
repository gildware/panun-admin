@php
    $canDeleteRepeatPayment = auth()->check()
        && auth()->user()->can('booking_can_manage_status')
        && ! in_array(strtolower(trim((string) ($booking->booking_status ?? ''))), ['canceled', 'cancelled', 'refunded'], true);
@endphp
@if($canDeleteRepeatPayment)
    <div class="modal fade" id="deleteAdminPartialPaymentConfirm-{{ $booking->id }}" tabindex="-1" aria-labelledby="deleteAdminPartialPaymentConfirmLabel-{{ $booking->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom-0 pb-0">
                    <h5 class="modal-title d-flex align-items-center gap-2 text-danger fz-16 mb-0" id="deleteAdminPartialPaymentConfirmLabel-{{ $booking->id }}">
                        <span class="material-symbols-outlined" aria-hidden="true">warning</span>
                        {{ translate('Delete_payment_entry') }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <div class="modal-body pt-2">
                    <div class="alert alert-warning mb-3 fz-12" role="alert">
                        {{ translate('Delete_payment_entry_confirm') }}
                    </div>
                    <p class="text-muted fz-12 mb-0 fw-medium" id="deletePartialPaymentSummaryLine-{{ $booking->id }}"></p>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                    <form method="post" action="{{ route('admin.booking.partial_payment.delete', $booking->id) }}" class="d-inline" id="deleteAdminPartialPaymentForm-{{ $booking->id }}">
                        @csrf
                        <input type="hidden" name="partial_payment_id" id="deletePartialPaymentIdField-{{ $booking->id }}" value="">
                        <button type="submit" class="btn btn-danger">{{ translate('Yes, Delete') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script>
        (function () {
            var confirmEl = document.getElementById('deleteAdminPartialPaymentConfirm-{{ $booking->id }}');
            if (!confirmEl) return;
            confirmEl.addEventListener('show.bs.modal', function (event) {
                var trigger = event.relatedTarget;
                var idField = document.getElementById('deletePartialPaymentIdField-{{ $booking->id }}');
                var summary = document.getElementById('deletePartialPaymentSummaryLine-{{ $booking->id }}');
                if (!trigger || !idField) return;
                idField.value = trigger.getAttribute('data-partial-payment-id') || '';
                if (summary) {
                    summary.textContent = trigger.getAttribute('data-amount-line') || '';
                }
            });
        })();
    </script>
@endif
