<style>
    #providerPerformanceFeedbackModal {
        z-index: 20060 !important;
    }

    #providerPerformanceFeedbackModal .modal-dialog,
    #providerPerformanceFeedbackModal .modal-content,
    #providerPerformanceFeedbackModal .modal-body,
    #providerPerformanceFeedbackModal form,
    #providerPerformanceFeedbackModal label,
    #providerPerformanceFeedbackModal input,
    #providerPerformanceFeedbackModal textarea,
    #providerPerformanceFeedbackModal button {
        pointer-events: auto !important;
    }
</style>

@php
    $feedbackBooking = $booking ?? null;
    $providerFeedbackName = $feedbackBooking?->provider?->company_name
        ?: trim(($feedbackBooking?->provider?->owner?->first_name ?? '') . ' ' . ($feedbackBooking?->provider?->owner?->last_name ?? ''));
    $providerComplaintTags = \Modules\ProviderManagement\Entities\FeedbackTagConfig::query()
        ->where('entity_type', 'provider')
        ->where('feedback_type', 'complaint')
        ->where('is_active', 1)
        ->whereNotIn('tag_key', \Modules\ProviderManagement\Services\BookingAdminFeedbackService::SYSTEM_TAGS)
        ->orderBy('label')
        ->get();
    $providerPositiveTags = \Modules\ProviderManagement\Entities\FeedbackTagConfig::query()
        ->where('entity_type', 'provider')
        ->where('feedback_type', 'positive_feedback')
        ->where('is_active', 1)
        ->whereNotIn('tag_key', \Modules\ProviderManagement\Services\BookingAdminFeedbackService::SYSTEM_TAGS)
        ->orderBy('label')
        ->get();
    $providerNonComplaintTags = \Modules\ProviderManagement\Entities\FeedbackTagConfig::query()
        ->where('entity_type', 'provider')
        ->where('feedback_type', 'non_complaint')
        ->where('is_active', 1)
        ->whereNotIn('tag_key', \Modules\ProviderManagement\Services\BookingAdminFeedbackService::SYSTEM_TAGS)
        ->orderBy('label')
        ->get();
@endphp

<div class="modal fade" id="providerPerformanceFeedbackModal" tabindex="-1" aria-labelledby="providerPerformanceFeedbackModalLabel" aria-hidden="true"
     data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form id="providerPerformanceFeedbackForm" method="POST"
                  action="{{ route('admin.provider.provider-performance-feedback.store') }}"
                  data-feedback-route="{{ route('admin.provider.provider-performance-feedback.store') }}">
                @csrf
                <div class="modal-header border-0 pb-1 align-items-start">
                    <div class="d-flex flex-column gap-1 flex-grow-1 pe-2">
                        <h5 class="mb-0" id="providerPerformanceFeedbackModalLabel">{{ translate('Provider Performance Feedback') }}</h5>
                        <div class="text-muted fs-12">{{ translate('Required internal feedback for this booking.') }}</div>
                        <div class="fs-12" id="providerPerformanceFeedbackContext">
                            @if($feedbackBooking)
                                {{ translate('Booking') }} #{{ $feedbackBooking->readable_id }}
                                @if($providerFeedbackName)
                                    · {{ $providerFeedbackName }}
                                @endif
                                · <span id="providerPerformanceFeedbackOutcome">{{ translate(ucfirst($feedbackBooking->booking_status === 'canceled' ? 'cancelled' : ($feedbackBooking->booking_status ?: 'completed'))) }}</span>
                            @endif
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>

                <div class="modal-body p-4 pt-3">
                    <input type="hidden" name="context_booking_id" id="providerPerformanceContextBookingId">
                    <input type="hidden" name="provider_id" id="providerPerformanceProviderId">
                    <input type="hidden" name="action_type" id="providerPerformanceActionType" value="completed">

                    <div class="alert alert-danger d-none py-2" id="providerPerformanceFeedbackError" role="alert"></div>

                    <div class="row g-3">
                        <div class="col-12">
                            <div class="mb-2">
                                <label class="form-label" id="providerPerformanceTypeLabel">{{ translate('Select Type') }} <span class="text-danger">*</span></label>
                                <div class="d-flex gap-4 flex-wrap">
                                    <div class="custom-radio">
                                        <input type="radio" id="feedback_incident_complaint" name="incident_type" value="complaint">
                                        <label for="feedback_incident_complaint">{{ translate('Complaint') }}</label>
                                    </div>
                                    <div class="custom-radio">
                                        <input type="radio" id="feedback_incident_positive_feedback" name="incident_type" value="positive_feedback">
                                        <label for="feedback_incident_positive_feedback">{{ translate('Positive Feedback') }}</label>
                                    </div>
                                    <div class="custom-radio">
                                        <input type="radio" id="feedback_incident_non_complaint" name="incident_type" value="non_complaint">
                                        <label for="feedback_incident_non_complaint">{{ translate('No issue') }}</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="mb-2 d-none" id="complaintTagsBlock">
                                <label class="form-label">{{ translate('Select Complaint Tags') }} <span class="text-danger">*</span></label>
                                <div class="d-flex gap-3 flex-wrap">
                                    @foreach($providerComplaintTags as $tag)
                                        <div class="form-check">
                                            <input class="form-check-input provider-feedback-tag-checkbox" type="checkbox"
                                                   id="tag_{{ $tag->tag_key }}" name="tags[]" value="{{ $tag->tag_key }}">
                                            <label class="form-check-label" for="tag_{{ $tag->tag_key }}">{{ $tag->label }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="mb-2 d-none" id="positiveFeedbackTagsBlock">
                                <label class="form-label">{{ translate('Select Positive Feedback Tags') }} <span class="text-danger">*</span></label>
                                <div class="d-flex gap-3 flex-wrap">
                                    @foreach($providerPositiveTags as $tag)
                                        <div class="form-check">
                                            <input class="form-check-input provider-feedback-tag-checkbox" type="checkbox"
                                                   id="tag_{{ $tag->tag_key }}" name="tags[]" value="{{ $tag->tag_key }}">
                                            <label class="form-check-label" for="tag_{{ $tag->tag_key }}">{{ $tag->label }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="mb-2 d-none" id="nonComplaintTagsBlock">
                                <label class="form-label">{{ translate('Optional tags') }}</label>
                                <div class="d-flex gap-3 flex-wrap">
                                    @foreach($providerNonComplaintTags as $tag)
                                        <div class="form-check">
                                            <input class="form-check-input provider-feedback-tag-checkbox" type="checkbox"
                                                   id="tag_{{ $tag->tag_key }}" name="tags[]" value="{{ $tag->tag_key }}">
                                            <label class="form-check-label" for="tag_{{ $tag->tag_key }}">{{ $tag->label }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="mb-2">
                                <label for="providerPerformanceNotes" class="form-label">{{ translate('Notes (optional)') }}</label>
                                <textarea id="providerPerformanceNotes" name="notes" class="form-control" rows="3" maxlength="2000"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-0 pb-4">
                    <button type="submit" class="btn btn--primary w-100" id="providerPerformanceFeedbackSubmit">
                        {{ translate('Submit_Feedback') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function providerFeedbackShowError(message) {
        const errorEl = document.getElementById('providerPerformanceFeedbackError');
        if (!errorEl) {
            if (window.toastr) {
                toastr.error(message);
            }
            return;
        }
        errorEl.textContent = message;
        errorEl.classList.remove('d-none');
    }

    function providerFeedbackClearError() {
        const errorEl = document.getElementById('providerPerformanceFeedbackError');
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
        }
    }

    function providerFeedbackToggleTagsByType() {
        const selectedType = document.querySelector('#providerPerformanceFeedbackForm input[name="incident_type"]:checked')?.value;
        const complaintBlock = document.getElementById('complaintTagsBlock');
        const positiveBlock = document.getElementById('positiveFeedbackTagsBlock');
        const nonComplaintBlock = document.getElementById('nonComplaintTagsBlock');

        if (!complaintBlock || !positiveBlock || !nonComplaintBlock) {
            return;
        }

        complaintBlock.classList.toggle('d-none', selectedType !== 'complaint');
        positiveBlock.classList.toggle('d-none', selectedType !== 'positive_feedback');
        nonComplaintBlock.classList.toggle('d-none', selectedType !== 'non_complaint');

        [complaintBlock, positiveBlock, nonComplaintBlock].forEach((block) => {
            if (block.classList.contains('d-none')) {
                block.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
                    checkbox.checked = false;
                });
            }
        });
    }

    function providerFeedbackUpdateTypePrompt() {
        const actionType = document.getElementById('providerPerformanceActionType')?.value;
        const labelEl = document.getElementById('providerPerformanceTypeLabel');
        const outcomeEl = document.getElementById('providerPerformanceFeedbackOutcome');
        if (outcomeEl && actionType) {
            outcomeEl.textContent = actionType === 'provider_changed'
                ? @json(translate('Provider changed'))
                : (actionType === 'cancelled' || actionType === 'canceled'
                    ? @json(translate('Cancelled'))
                    : @json(translate('Completed')));
        }
        if (!labelEl) {
            return;
        }

        if (actionType === 'provider_changed') {
            labelEl.innerHTML = @json(translate('Why provider was changed?')) + ' <span class="text-danger">*</span>';
        } else {
            labelEl.innerHTML = @json(translate('Select Type')) + ' <span class="text-danger">*</span>';
        }
    }

    function providerFeedbackValidateForm(form) {
        const selectedType = form.querySelector('input[name="incident_type"]:checked')?.value;
        if (!selectedType) {
            return @json(translate('Please select a feedback type.'));
        }
        if (selectedType === 'complaint' || selectedType === 'positive_feedback') {
            const checked = form.querySelectorAll('input[name="tags[]"]:checked');
            if (!checked.length) {
                return @json(translate('Select at least one tag'));
            }
        }
        return null;
    }

    document.addEventListener('shown.bs.modal', function (event) {
        if (event?.target?.id !== 'providerPerformanceFeedbackModal') {
            return;
        }

        event.target.style.zIndex = '20060';
        document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
            backdrop.style.zIndex = '20050';
        });

        const form = event.target.querySelector('#providerPerformanceFeedbackForm');
        if (form) {
            form.querySelectorAll('input, textarea, button').forEach(function (el) {
                if (el.type !== 'hidden') {
                    el.disabled = false;
                }
            });
            providerFeedbackClearError();
            providerFeedbackUpdateTypePrompt();
            providerFeedbackToggleTagsByType();
        }
    });

    document.addEventListener('change', function (event) {
        if (event.target?.form?.id === 'providerPerformanceFeedbackForm' && event.target?.name === 'incident_type') {
            providerFeedbackClearError();
            providerFeedbackToggleTagsByType();
        }
    });

    (function () {
        function bindProviderPerformanceFeedbackForm() {
            const form = document.getElementById('providerPerformanceFeedbackForm');
            if (!form || form.dataset.pkAjaxBound === '1') {
                return;
            }
            form.dataset.pkAjaxBound = '1';

            const route = form.getAttribute('action') || form.dataset.feedbackRoute;
            if (!route) {
                return;
            }

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                providerFeedbackClearError();

                const validationMessage = providerFeedbackValidateForm(form);
                if (validationMessage) {
                    providerFeedbackShowError(validationMessage);
                    return;
                }

                const submitBtn = document.getElementById('providerPerformanceFeedbackSubmit');
                if (submitBtn) {
                    submitBtn.disabled = true;
                }

                fetch(route, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                }).then(function (response) {
                    return response.json().then(function (body) {
                        return { ok: response.ok, body: body };
                    }).catch(function () {
                        return { ok: response.ok, body: null };
                    });
                }).then(function (result) {
                    if (!result.ok) {
                        throw new Error((result.body && result.body.message) || @json(translate('Failed to store feedback')));
                    }

                    const modalEl = document.getElementById('providerPerformanceFeedbackModal');
                    if (modalEl && window.bootstrap?.Modal) {
                        window.bootstrap.Modal.getInstance(modalEl)?.hide();
                    }

                    const evt = new CustomEvent('pk:provider-feedback-stored', {
                        cancelable: true,
                        detail: { form: form, response: result.body },
                    });
                    document.dispatchEvent(evt);

                    if (!evt.defaultPrevented) {
                        window.location.reload();
                    }
                }).catch(function (err) {
                    providerFeedbackShowError(err.message || @json(translate('Failed to store feedback')));
                }).finally(function () {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                    }
                });
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bindProviderPerformanceFeedbackForm);
        } else {
            bindProviderPerformanceFeedbackForm();
        }
    })();
</script>
