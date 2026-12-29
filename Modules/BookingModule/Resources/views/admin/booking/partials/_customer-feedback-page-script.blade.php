        var bookingCustomerId = window.bookingCustomerId || @json($booking->customer_id ?? null);
        window.bookingCustomerId = bookingCustomerId;
        if (typeof window.bookingNeedCustomerAdminFb === 'undefined') {
            window.bookingNeedCustomerAdminFb = !!bookingCustomerId;
        }
        var skipBookingFeedbackUrl = @json(route('admin.provider.booking-admin-feedback.skip'));

        window.openCustomerPerformanceFeedbackModal = function (customerId, actionType) {
            actionType = actionType || 'completed';
            if (!customerId) {
                toastr.error('{{ translate('Customer not found for feedback.') }}');
                return;
            }
            $('#customerPerformanceContextBookingId').val(typeof bookingContextId !== 'undefined' ? bookingContextId : @json($booking->id));
            $('#customerPerformanceCustomerId').val(customerId);
            $('#customerPerformanceActionType').val(actionType === 'canceled' ? 'cancelled' : actionType);
            $('#customerPerformanceNotes').val('');
            $('#customerPerformanceFeedbackForm input[type="radio"]').prop('checked', false);
            $('#customerPerformanceFeedbackForm input[type="checkbox"]').prop('checked', false);

            document.querySelectorAll('.modal.show').forEach((m) => {
                if (m?.id !== 'customerPerformanceFeedbackModal') {
                    bootstrap.Modal.getInstance(m)?.hide();
                }
            });
            $('.modal-backdrop').remove();

            const modalEl = document.getElementById('customerPerformanceFeedbackModal');
            if (!modalEl) {
                return;
            }
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        };

        $(document).off('click.pkCustomerFeedbackSkip').on('click.pkCustomerFeedbackSkip', '#customerPerformanceFeedbackSkip', function () {
            $.ajax({
                url: skipBookingFeedbackUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    booking_id: typeof bookingContextId !== 'undefined' ? bookingContextId : @json($booking->id),
                    side: 'customer'
                },
                success: function () {
                    const modalEl = document.getElementById('customerPerformanceFeedbackModal');
                    bootstrap.Modal.getInstance(modalEl)?.hide();
                    location.reload();
                },
                error: function (xhr) {
                    toastr.error(xhr?.responseJSON?.message ?? '{{ translate('Something went wrong') }}');
                }
            });
        });

        document.addEventListener('pk:provider-feedback-stored', function (e) {
            if (typeof pendingPostFeedbackAction !== 'undefined' && pendingPostFeedbackAction === 'reassign') {
                return;
            }
            if (window.bookingNeedCustomerAdminFb && window.bookingCustomerId && typeof window.openCustomerPerformanceFeedbackModal === 'function') {
                e.preventDefault();
                const statusEl = document.getElementById('booking_status');
                const st = statusEl?.dataset?.current || statusEl?.value || @json($booking->booking_status ?? 'completed');
                window.openCustomerPerformanceFeedbackModal(window.bookingCustomerId, (st === 'canceled' || st === 'cancelled') ? 'canceled' : 'completed');
            }
        });
