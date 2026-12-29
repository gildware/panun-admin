@php
    $editEntity = $feedbackEntity ?? 'provider';
    $editComplaintTags = \Modules\ProviderManagement\Entities\FeedbackTagConfig::query()
        ->where('entity_type', $editEntity)
        ->where('feedback_type', 'complaint')
        ->where('is_active', 1)
        ->whereNotIn('tag_key', \Modules\ProviderManagement\Services\BookingAdminFeedbackService::SYSTEM_TAGS)
        ->orderBy('label')
        ->get();
    $editPositiveTags = \Modules\ProviderManagement\Entities\FeedbackTagConfig::query()
        ->where('entity_type', $editEntity)
        ->where('feedback_type', 'positive_feedback')
        ->where('is_active', 1)
        ->whereNotIn('tag_key', \Modules\ProviderManagement\Services\BookingAdminFeedbackService::SYSTEM_TAGS)
        ->orderBy('label')
        ->get();
    $editNonComplaintTags = \Modules\ProviderManagement\Entities\FeedbackTagConfig::query()
        ->where('entity_type', $editEntity)
        ->where('feedback_type', 'non_complaint')
        ->where('is_active', 1)
        ->whereNotIn('tag_key', \Modules\ProviderManagement\Services\BookingAdminFeedbackService::SYSTEM_TAGS)
        ->orderBy('label')
        ->get();
    $editRouteName = $editEntity === 'customer'
        ? 'admin.provider.customer-performance-feedback.update'
        : 'admin.provider.provider-performance-feedback.update';
@endphp

<div class="modal fade" id="performanceIncidentEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form id="performanceIncidentEditForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">{{ translate('Correct feedback') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="performanceIncidentEditId">
                    <div class="alert alert-danger d-none py-2" id="performanceIncidentEditError"></div>
                    <div class="mb-3">
                        <label class="form-label">{{ translate('Select Type') }} <span class="text-danger">*</span></label>
                        <div class="d-flex gap-4 flex-wrap">
                            <div class="custom-radio">
                                <input type="radio" id="edit_incident_complaint" name="incident_type" value="complaint">
                                <label for="edit_incident_complaint">{{ translate('Complaint') }}</label>
                            </div>
                            <div class="custom-radio">
                                <input type="radio" id="edit_incident_positive_feedback" name="incident_type" value="positive_feedback">
                                <label for="edit_incident_positive_feedback">{{ translate('Positive Feedback') }}</label>
                            </div>
                            <div class="custom-radio">
                                <input type="radio" id="edit_incident_non_complaint" name="incident_type" value="non_complaint">
                                <label for="edit_incident_non_complaint">{{ translate('No issue') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="editComplaintTagsBlock">
                        <label class="form-label">{{ translate('Select Complaint Tags') }} <span class="text-danger">*</span></label>
                        <div class="d-flex gap-3 flex-wrap">
                            @foreach($editComplaintTags as $tag)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tags[]" value="{{ $tag->tag_key }}" id="edit_tag_c_{{ $tag->tag_key }}">
                                    <label class="form-check-label" for="edit_tag_c_{{ $tag->tag_key }}">{{ $tag->label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="editPositiveTagsBlock">
                        <label class="form-label">{{ translate('Select Positive Feedback Tags') }} <span class="text-danger">*</span></label>
                        <div class="d-flex gap-3 flex-wrap">
                            @foreach($editPositiveTags as $tag)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tags[]" value="{{ $tag->tag_key }}" id="edit_tag_p_{{ $tag->tag_key }}">
                                    <label class="form-check-label" for="edit_tag_p_{{ $tag->tag_key }}">{{ $tag->label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="editNonComplaintTagsBlock">
                        <label class="form-label">{{ translate('Optional tags') }}</label>
                        <div class="d-flex gap-3 flex-wrap">
                            @foreach($editNonComplaintTags as $tag)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tags[]" value="{{ $tag->tag_key }}" id="edit_tag_n_{{ $tag->tag_key }}">
                                    <label class="form-check-label" for="edit_tag_n_{{ $tag->tag_key }}">{{ $tag->label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="performanceIncidentEditNotes">{{ translate('Notes (optional)') }}</label>
                        <textarea id="performanceIncidentEditNotes" class="form-control" rows="3" maxlength="2000"></textarea>
                    </div>
                    <div class="text-muted fs-12">{{ translate('The previous values stay in history, and the score is recalculated.') }}</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                    <button type="submit" class="btn btn--primary" id="performanceIncidentEditSubmit">{{ translate('Save correction') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function () {
        const updateRouteTemplate = @json(route($editRouteName, ['incident' => '__ID__']));

        function editToggleTags() {
            const selectedType = document.querySelector('#performanceIncidentEditForm input[name="incident_type"]:checked')?.value;
            document.getElementById('editComplaintTagsBlock')?.classList.toggle('d-none', selectedType !== 'complaint');
            document.getElementById('editPositiveTagsBlock')?.classList.toggle('d-none', selectedType !== 'positive_feedback');
            document.getElementById('editNonComplaintTagsBlock')?.classList.toggle('d-none', selectedType !== 'non_complaint');
        }

        function editShowError(message) {
            const errorEl = document.getElementById('performanceIncidentEditError');
            if (!errorEl) return;
            errorEl.textContent = message;
            errorEl.classList.remove('d-none');
        }

        document.addEventListener('change', function (event) {
            if (event.target?.form?.id === 'performanceIncidentEditForm' && event.target?.name === 'incident_type') {
                document.querySelectorAll('#performanceIncidentEditForm input[name="tags[]"]').forEach((el) => { el.checked = false; });
                editToggleTags();
            }
        });

        document.addEventListener('click', function (event) {
            const btn = event.target.closest('.js-edit-performance-incident');
            if (!btn) return;
            const form = document.getElementById('performanceIncidentEditForm');
            document.getElementById('performanceIncidentEditId').value = btn.dataset.incidentId;
            document.getElementById('performanceIncidentEditNotes').value = btn.dataset.notes || '';
            document.getElementById('performanceIncidentEditError')?.classList.add('d-none');
            form.querySelectorAll('input[name="incident_type"]').forEach((el) => {
                el.checked = el.value === btn.dataset.incidentType;
            });
            const tags = (btn.dataset.tags || '').split(',').filter(Boolean);
            form.querySelectorAll('input[name="tags[]"]').forEach((el) => {
                el.checked = tags.includes(el.value);
            });
            editToggleTags();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('performanceIncidentEditModal')).show();
        });

        document.getElementById('performanceIncidentEditForm')?.addEventListener('submit', function (e) {
            e.preventDefault();
            const form = e.target;
            const selectedType = form.querySelector('input[name="incident_type"]:checked')?.value;
            if (!selectedType) {
                editShowError(@json(translate('Please select a feedback type.')));
                return;
            }
            const tags = Array.from(form.querySelectorAll('input[name="tags[]"]:checked')).map((el) => el.value);
            if ((selectedType === 'complaint' || selectedType === 'positive_feedback') && !tags.length) {
                editShowError(@json(translate('Select at least one tag')));
                return;
            }
            const incidentId = document.getElementById('performanceIncidentEditId').value;
            const submitBtn = document.getElementById('performanceIncidentEditSubmit');
            submitBtn.disabled = true;
            fetch(updateRouteTemplate.replace('__ID__', incidentId), {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify({
                    incident_type: selectedType,
                    tags: tags,
                    notes: document.getElementById('performanceIncidentEditNotes').value,
                }),
            }).then(function (response) {
                return response.json().then(function (body) {
                    return { ok: response.ok, body: body };
                });
            }).then(function (result) {
                if (!result.ok) {
                    throw new Error((result.body && result.body.message) || @json(translate('Unable to update feedback')));
                }
                window.location.reload();
            }).catch(function (err) {
                editShowError(err.message);
            }).finally(function () {
                submitBtn.disabled = false;
            });
        });
    })();
</script>
