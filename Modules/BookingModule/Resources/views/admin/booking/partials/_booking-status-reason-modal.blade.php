{{-- Expects: $booking, $bookingCancellationReasons, $bookingHoldReasons --}}
@php
    use Carbon\Carbon;
    $bsrHoldByResp = ($bookingHoldReasons ?? collect())->groupBy('responsible')->map(fn ($rows) => $rows->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values())->toArray();
    $bsrHoldReasonsFlat = ($bookingHoldReasons ?? collect())->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'responsible' => $r->responsible])->values()->toArray();
    $bsrHoldReasonResponsible = ($bookingHoldReasons ?? collect())->mapWithKeys(fn ($r) => [(string) $r->id => (string) $r->responsible])->toArray();
    $bsrCancelByResp = ($bookingCancellationReasons ?? collect())->groupBy('responsible')->map(fn ($rows) => $rows->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values())->toArray();
    $bsrRespOptions = \Modules\BookingModule\Entities\BookingCancellationReason::responsibleOptions();
    $bsrRespLabels = ['customer' => translate('Customer'), 'provider' => translate('Provider'), 'staff' => translate('Staff'), 'no_one' => translate('No_one')];
    $bsrHoldScheduleDefault = '';
    if (isset($booking) && ($booking->service_schedule ?? null)) {
        try {
            $bsrHoldScheduleDefault = Carbon::parse($booking->service_schedule)->format('Y-m-d\TH:i');
        } catch (\Throwable $e) {
            $bsrHoldScheduleDefault = '';
        }
    }
@endphp
<div class="modal fade" id="bookingStatusReasonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title" id="bsr-modal-title">{{ translate('Booking_Status') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body pt-0">
                <input type="hidden" id="bsr-target-status" value="">
                <input type="hidden" id="bsr-previous-status" value="">
                <input type="hidden" id="bsr-hold-reason-responsible" value="">
                <div id="bsr-group-responsible" class="mb-3">
                    <label class="form-label">{{ translate('Who_is_responsible') }} <span class="text-danger">*</span></label>
                    <select id="bsr-responsible" class="form-select js-select" autocomplete="off">
                        <option value="">{{ translate('Select') }}</option>
                        @foreach($bsrRespOptions as $resp)
                            <option value="{{ $resp }}">{{ $bsrRespLabels[$resp] ?? $resp }}</option>
                        @endforeach
                    </select>
                    <div class="form-text small text-muted">{{ translate('Responsible_then_reason_hint') }}</div>
                </div>
                <div id="bsr-group-hold" class="d-none mb-3">
                    <label class="form-label">{{ translate('Booking_hold_reasons') }} <span class="text-danger">*</span></label>
                    <select id="bsr-hold-reason-id" class="form-select js-select">
                        <option value="">{{ translate('Select') }}</option>
                    </select>
                    <div id="bsr-hold-no-reasons" class="form-text small text-danger d-none">{{ translate('No_hold_reasons_configured') }}</div>
                </div>
                <div id="bsr-group-hold-schedule" class="d-none mb-3">
                    <label class="form-label" for="bsr-hold-estimated-schedule">{{ translate('Hold_estimated_service_schedule') }} <span class="text-danger">*</span></label>
                    <input type="datetime-local" id="bsr-hold-estimated-schedule" class="form-control" value="{{ $bsrHoldScheduleDefault }}" autocomplete="off">
                    <div class="form-text small text-muted">{{ translate('Hold_estimated_service_schedule_hint') }}</div>
                </div>
                <div id="bsr-group-cancel" class="d-none mb-3">
                    <label class="form-label">{{ translate('Booking_cancellation_reasons') }} <span class="text-danger">*</span></label>
                    <select id="bsr-cancel-reason-id" class="form-select js-select" disabled>
                        <option value="">{{ translate('Select_responsible_first') }}</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label">{{ translate('Status_change_remarks') }}</label>
                    <textarea id="bsr-remarks" class="form-control" rows="3" maxlength="2000" placeholder="{{ translate('Optional') }}"></textarea>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                <button type="button" class="btn btn--primary" id="bsr-confirm-btn">{{ translate('Confirm') }}</button>
            </div>
        </div>
    </div>
</div>

@push('script')
    @php
        $bsrStatusLabels = [
            'pending' => translate('Pending'),
            'accepted' => translate('Accepted'),
            'ongoing' => translate('Ongoing'),
            'on_hold' => translate('On_hold'),
            'completed' => translate('Completed'),
            'canceled' => translate('Canceled'),
            'cancelled' => translate('Canceled'),
            'hold_after_visit' => translate('Hold_after_visit'),
        ];
    @endphp
    <script>
        window.__bsrStatusLabels = @json($bsrStatusLabels);
        (function () {
            const bsrStatusUpdateUrl = @json(route('admin.booking.status_update', [$booking->id]));
            const bsrCsrf = $('meta[name="csrf-token"]').attr('content');
            const bsrHoldByResp = @json($bsrHoldByResp);
            const bsrHoldReasonsFlat = @json($bsrHoldReasonsFlat);
            const bsrHoldReasonResponsible = @json($bsrHoldReasonResponsible);
            const bsrCancelByResp = @json($bsrCancelByResp);
            const bsrTitles = {
                on_hold: @json(translate('Put_on_hold')),
                canceled: @json(translate('Cancel_Booking')),
            };
            const bsrDefaultHoldSchedule = @json($bsrHoldScheduleDefault);

            function bsrFillReasonSelect($select, items, placeholder) {
                $select.empty();
                $select.append($('<option>', { value: '', text: placeholder || '{{ translate('Select') }}' }));
                (items || []).forEach(function (row) {
                    $select.append($('<option>', {
                        value: String(row.id),
                        text: row.name,
                        'data-responsible': row.responsible || ''
                    }));
                });
            }

            function bsrVisibleModal() {
                var shown = document.querySelector('#bookingStatusReasonModal.show');
                var el = shown || document.getElementById('bookingStatusReasonModal');
                return el ? $(el) : $();
            }

            function bsrResolveHoldSelection($select) {
                var id = String($select.val() || '').trim();
                var $opt = $select.find('option:selected');
                var text = String($opt.text() || '').trim();
                var rows = bsrHoldReasonsFlat || [];
                var row = null;
                if (id) {
                    row = rows.find(function (item) { return String(item.id) === id; }) || null;
                }
                if (!row && text) {
                    row = rows.find(function (item) { return String(item.name || '').trim() === text; }) || null;
                }
                var responsible = String(
                    $opt.attr('data-responsible')
                    || (row && row.responsible)
                    || (id && bsrHoldReasonResponsible[id])
                    || ''
                );
                return {
                    reasonId: row ? String(row.id) : id,
                    responsible: responsible
                };
            }

            window.bookingAdminPaintStatus = function (status, previousStatus) {
                var key = String(status || '');
                var from = String(previousStatus || '');
                var labels = window.__bsrStatusLabels || {};
                var label = (key === 'on_hold' && from === 'ongoing')
                    ? labels.hold_after_visit
                    : (labels[key] || key.replace(/_/g, ' '));
                document.querySelectorAll('.booking-status-badge').forEach(function (el) {
                    el.textContent = label;
                    el.setAttribute('data-status', key === 'cancelled' ? 'canceled' : key);
                });
                var select = document.getElementById('booking_status');
                if (select) {
                    select.setAttribute('data-current', key);
                }
                var actions = document.getElementById('booking-status-overview-actions');
                if (actions) {
                    actions.setAttribute('aria-busy', 'true');
                    actions.style.pointerEvents = 'none';
                    actions.style.opacity = '0.55';
                }
            };

            window.bookingAdminStatusNeedsReason = function (toStatus, fromStatus) {
                const to = String(toStatus);
                return to === 'on_hold' || to === 'canceled';
            };

            function bsrResetGroups() {
                var $ = window.jQuery;
                if (!$) {
                    return;
                }
                $('#bsr-responsible').val('');
                $('#bsr-hold-reason-responsible').val('');
                $('#bsr-group-responsible').removeClass('d-none');
                $('#bsr-group-hold').addClass('d-none');
                $('#bsr-group-hold-schedule').addClass('d-none');
                $('#bsr-group-cancel').addClass('d-none');
                $('#bsr-hold-reason-id').prop('disabled', false).val('');
                $('#bsr-cancel-reason-id').prop('disabled', true).val('');
                bsrFillReasonSelect($('#bsr-hold-reason-id'), [], '{{ translate('Select') }}');
                $('#bsr-hold-no-reasons').addClass('d-none');
                bsrFillReasonSelect($('#bsr-cancel-reason-id'), [], '{{ translate('Select_responsible_first') }}');
                $('#bsr-hold-estimated-schedule').val(bsrDefaultHoldSchedule || '');
                $('#bsr-remarks').val('');
            }

            function bsrPopulateHoldReasons() {
                var $ = window.jQuery;
                if (!$) {
                    return;
                }
                const rows = bsrHoldReasonsFlat || [];
                $('#bsr-hold-reason-id').prop('disabled', rows.length === 0);
                bsrFillReasonSelect($('#bsr-hold-reason-id'), rows, rows.length ? '{{ translate('Select') }}' : '{{ translate('No_hold_reasons_configured') }}');
                $('#bsr-hold-no-reasons').toggleClass('d-none', rows.length > 0);
            }

            function initBookingStatusReasonModalHandlers(root) {
                var $ = window.jQuery;
                if (!$ || typeof $.fn !== 'object') {
                    return;
                }

                root = root || document;
                var $root = $(root);
                if (!$root.find('#bookingStatusReasonModal').length) {
                    return;
                }

                $root.find('#bsr-hold-reason-id').off('change.bsrHoldReason').on('change.bsrHoldReason', function () {
                    const reasonId = String($(this).val() || '');
                    const resp = reasonId ? (bsrHoldReasonResponsible[reasonId] || '') : '';
                    $('#bsr-hold-reason-responsible').val(resp);
                });

                $root.find('#bsr-responsible').off('change.bsrResponsible').on('change.bsrResponsible', function () {
                    const resp = String($(this).val() || '');
                    const to = String($('#bsr-target-status').val() || '');
                    if (to === 'on_hold') {
                        return;
                    }
                    if (!resp) {
                        if (to === 'canceled') {
                            $('#bsr-cancel-reason-id').prop('disabled', true).val('');
                            bsrFillReasonSelect($('#bsr-cancel-reason-id'), [], '{{ translate('Select_responsible_first') }}');
                        }
                        return;
                    }
                    if (to === 'canceled') {
                        const rows = bsrCancelByResp[resp] || [];
                        $('#bsr-cancel-reason-id').prop('disabled', rows.length === 0);
                        bsrFillReasonSelect($('#bsr-cancel-reason-id'), rows, rows.length ? '{{ translate('Select') }}' : '{{ translate('No_reasons_for_this_party') }}');
                    }
                });

                $('#bsr-confirm-btn').off('click.bsrConfirm').on('click.bsrConfirm', function () {
                    const $modal = bsrVisibleModal();
                    const to = String($modal.find('#bsr-target-status').val() || '');
                    let resp = String($modal.find('#bsr-responsible').val() || '');
                    let holdSelection = null;
                    if (to === 'on_hold') {
                        holdSelection = bsrResolveHoldSelection($modal.find('#bsr-hold-reason-id'));
                        resp = holdSelection.responsible;
                        $modal.find('#bsr-hold-reason-responsible').val(resp);
                    }
                    if (!resp) {
                        toastr.error(to === 'on_hold'
                            ? '{{ translate('Booking_hold_reasons') }} {{ translate('is_required') }}'
                            : '{{ translate('Who_is_responsible') }} {{ translate('is_required') }}');
                        return;
                    }
                    const data = {
                        _token: bsrCsrf,
                        booking_status: to,
                        reason_responsible: resp,
                        status_change_remarks: $modal.find('#bsr-remarks').val() || ''
                    };
                    if (to === 'on_hold') {
                        data.booking_hold_reopen_reason_id = holdSelection ? holdSelection.reasonId : '';
                        if (!data.booking_hold_reopen_reason_id) {
                            toastr.error('{{ translate('Booking_hold_reasons') }} {{ translate('is_required') }}');
                            return;
                        }
                        data.hold_estimated_service_schedule = $modal.find('#bsr-hold-estimated-schedule').val();
                        if (!data.hold_estimated_service_schedule) {
                            toastr.error('{{ translate('Hold_estimated_service_schedule') }} {{ translate('is_required') }}');
                            return;
                        }
                    }
                    if (to === 'canceled') {
                        data.booking_cancellation_reason_id = $modal.find('#bsr-cancel-reason-id').val();
                        if (!data.booking_cancellation_reason_id) {
                            toastr.error('{{ translate('Booking_cancellation_reasons') }} {{ translate('is_required') }}');
                            return;
                        }
                    }

                    const $btn = $(this);
                    $btn.prop('disabled', true);
                    $.ajax({
                        url: window.__bsrStatusUpdateUrlOverride || bsrStatusUpdateUrl,
                        method: 'POST',
                        dataType: 'json',
                        data: data,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    }).done(function (res) {
                        if (typeof window.bookingAdminPaintStatus === 'function') {
                            window.bookingAdminPaintStatus(to, $modal.find('#bsr-previous-status').val() || '');
                        }
                        const modalEl = $modal.get(0) || document.getElementById('bookingStatusReasonModal');
                        if (modalEl && bootstrap.Modal) {
                            bootstrap.Modal.getInstance(modalEl)?.hide();
                        }
                        if (res && res.message && typeof toastr !== 'undefined') {
                            toastr.success(res.message, { CloseButton: true, ProgressBar: true });
                        }
                        var finish = function () {
                            if (to === 'completed' || to === 'canceled') {
                                var bookingCurrentProviderId = typeof window.bookingCurrentProviderId !== 'undefined' ? window.bookingCurrentProviderId : null;
                                var bookingCustomerId = typeof window.bookingCustomerId !== 'undefined' ? window.bookingCustomerId : null;
                                if (bookingCurrentProviderId && typeof openProviderPerformanceFeedbackModal === 'function') {
                                    if (typeof pendingPostFeedbackAction !== 'undefined') {
                                        window.pendingPostFeedbackAction = 'reload';
                                    }
                                    window.bookingNeedCustomerAdminFb = !!bookingCustomerId;
                                    openProviderPerformanceFeedbackModal(bookingCurrentProviderId, to === 'canceled' ? 'canceled' : 'completed');
                                    $btn.prop('disabled', false);
                                    return;
                                }
                                if (bookingCustomerId && typeof openCustomerPerformanceFeedbackModal === 'function') {
                                    openCustomerPerformanceFeedbackModal(bookingCustomerId, to === 'canceled' ? 'canceled' : 'completed');
                                    $btn.prop('disabled', false);
                                    return;
                                }
                            }
                            location.reload();
                        };
                        if (typeof window.waAdminAfterAjaxWithOptionalWhatsAppPrompt === 'function') {
                            window.waAdminAfterAjaxWithOptionalWhatsAppPrompt(res, finish);
                        } else {
                            finish();
                        }
                    }).fail(function (xhr) {
                        $btn.prop('disabled', false);
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : '{{ translate('Something went wrong. Please try again.') }}';
                        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                            var errs = xhr.responseJSON.errors;
                            if (typeof errs === 'object' && !Array.isArray(errs)) {
                                var first = Object.values(errs)[0];
                                if (Array.isArray(first) && first[0]) {
                                    msg = first[0];
                                }
                            }
                        }
                        toastr.error(msg, { CloseButton: true, ProgressBar: true });
                    });
                });
            }

            window.bookingAdminOpenStatusReasonModal = function (targetStatus, previousStatus, statusUrl) {
                var $ = window.jQuery;
                if (!$) {
                    return;
                }
                window.__bsrStatusUpdateUrlOverride = statusUrl || null;
                bsrResetGroups();
                const to = String(targetStatus);
                $('#bsr-target-status').val(to);
                $('#bsr-previous-status').val(previousStatus || '');
                let bsrTitle = bsrTitles[to] || '{{ translate('Booking_Status') }}';
                if (to === 'on_hold' && String(previousStatus || '') === 'ongoing') {
                    bsrTitle = @json(translate('Hold_after_visit'));
                }
                $('#bsr-modal-title').text(bsrTitle);
                if (to === 'on_hold') {
                    $('#bsr-group-responsible').addClass('d-none');
                    $('#bsr-group-hold').removeClass('d-none');
                    $('#bsr-group-hold-schedule').removeClass('d-none');
                    bsrPopulateHoldReasons();
                }
                if (to === 'canceled') {
                    $('#bsr-group-cancel').removeClass('d-none');
                }
                const el = document.getElementById('bookingStatusReasonModal');
                if (el && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(el).show();
                }
            };

            if (!window.__bookingStatusReasonModalHandlersBound) {
                window.__bookingStatusReasonModalHandlersBound = true;
                document.addEventListener('admin:page-loaded', function (event) {
                    initBookingStatusReasonModalHandlers(event.detail && event.detail.root ? event.detail.root : document);
                });
            }

            window.addEventListener('load', function () {
                initBookingStatusReasonModalHandlers(document.getElementById('admin-main') || document);
            }, { once: true });
        })();
    </script>
@endpush
