<script>
    (function () {
        var modalEl = document.getElementById('addFollowupModal');
        if (!modalEl) return;

        var mandatoryNext = modalEl.getAttribute('data-mandatory-next') === '1';
        var labels = {
            saveChanges: @json(translate('Save_changes')),
            nextFollowup: @json(translate('Next_Follow_up_Date')),
            rescheduleTo: @json(translate('New_follow_up_time')),
            thisFollowup: @json(translate('This_Follow_up')),
            rescheduleDetails: @json(translate('Cannot_take_now_details')),
            reschedule: @json(translate('Cannot_take_now')),
            remarks: @json(translate('Remarks')),
            reasonForReschedule: @json(translate('Why_I_cannot_take_this_now')),
            remarksPlaceholder: @json(translate('Add_remarks_from_follow_up')),
            reschedulePlaceholder: @json(translate('Add_a_note_about_why_you_cannot_take_this_follow_up_now')),
            callChannel: @json(\Modules\BookingModule\Entities\BookingFollowup::CHANNEL_CALL),
        };

        var $modal = $('#addFollowupModal');

        function localFollowupScheduleMin() {
            var now = new Date();
            now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
            return now.toISOString().slice(0, 16);
        }

        function applyFollowupFutureMin($root) {
            var min = localFollowupScheduleMin();
            ($root && $root.length ? $root : $(document)).find('input.js-followup-future-only').each(function () {
                this.min = min;
                if (this.value && this.value < min) {
                    var fallback = this.getAttribute('data-default');
                    this.value = (fallback && fallback >= min) ? fallback : min;
                }
            });
        }

        function refreshFollowupNotFutureMax(input, clampValue) {
            if (!input) {
                return localFollowupScheduleMin();
            }
            var max = localFollowupScheduleMin();
            input.max = max;
            if (clampValue && input.value && input.value > max) {
                input.value = max;
            }
            return max;
        }

        function applyFollowupNotFutureMax($root, clampValue) {
            ($root && $root.length ? $root : $(document)).find('input.js-followup-not-future').each(function () {
                refreshFollowupNotFutureMax(this, !!clampValue);
            });
        }

        function isTakenAtInFuture(input) {
            if (!input || !input.value) {
                return false;
            }
            var max = refreshFollowupNotFutureMax(input, false);
            return input.value > max;
        }

        function toggleAddFollowupRecordingField() {
            var channel = $('#booking-add-followup-contact-channel').val();
            var $group = $('#booking-add-followup-recording-group');
            var $input = $('#booking-add-followup-recording-input');
            var showRecording = channel === labels.callChannel
                && !$('#booking-add-followup-datetime-group').hasClass('d-none');
            $group.toggleClass('d-none', !showRecording);
            if (!showRecording) {
                $input.val('');
            }
        }

        function toggleOptionalNextFields() {
            if (mandatoryNext) {
                return;
            }
            var action = $('input[name="followup_action"]:checked', '#booking-add-followup-form').val();
            var scheduleChecked = $('#booking-add-schedule-next-checkbox').is(':checked');
            var showNext = action !== '{{ \Modules\BookingModule\Entities\BookingFollowup::ACTION_RESCHEDULE }}' && scheduleChecked;
            var $nextInput = $('#booking-add-next-followup-input');
            var $urgencyGroup = $('#booking-add-followup-urgency-group');

            if (action === '{{ \Modules\BookingModule\Entities\BookingFollowup::ACTION_RESCHEDULE }}') {
                $nextInput.prop('required', true);
                $urgencyGroup.show();
                $('#booking-add-schedule-next-wrap').hide();
            } else {
                $('#booking-add-schedule-next-wrap').show();
                $nextInput.prop('required', showNext);
                $urgencyGroup.toggle(showNext || false);
                if (!scheduleChecked) {
                    $nextInput.val('');
                } else if (!$nextInput.val()) {
                    $nextInput.val($nextInput.data('default') || '');
                }
            }
        }

        function toggleAddFollowupActionFields() {
            var action = $('input[name="followup_action"]:checked', '#booking-add-followup-form').val()
                || '{{ \Modules\BookingModule\Entities\BookingFollowup::ACTION_TAKEN }}';
            var isReschedule = action === '{{ \Modules\BookingModule\Entities\BookingFollowup::ACTION_RESCHEDULE }}';

            $('#booking-add-followup-datetime-group, #booking-add-followup-channel-group').toggleClass('d-none', isReschedule);
            $('#booking-add-followup-at-input').prop('required', !isReschedule);

            if (isReschedule) {
                $('#booking-add-followup-recording-input').val('');
                $('#booking-add-followup-recording-group').addClass('d-none');
                $('#booking-add-followup-current-section-title').text(labels.rescheduleDetails);
                $('#booking-add-next-followup-label').html(labels.rescheduleTo + ' <span class="text-danger">*</span>');
                $('#booking-add-followup-submit-btn').text(labels.reschedule);
                $('#booking-add-followup-remarks-label').html(labels.reasonForReschedule + ' <span class="text-danger">*</span>');
                $('#booking-add-followup-remarks-input').attr('placeholder', labels.reschedulePlaceholder).prop('required', true);
                $('#booking-add-followup-urgency-group').show();
                $('#booking-add-next-followup-input').prop('required', true);
                if (!$('#booking-add-next-followup-input').val()) {
                    $('#booking-add-next-followup-input').val($('#booking-add-next-followup-input').data('default') || '');
                }
            } else {
                $('#booking-add-followup-current-section-title').text(labels.thisFollowup);
                $('#booking-add-next-followup-label').html(labels.nextFollowup + (mandatoryNext ? ' <span class="text-danger">*</span>' : ''));
                $('#booking-add-followup-submit-btn').text(labels.saveChanges);
                $('#booking-add-followup-remarks-label').text(labels.remarks);
                $('#booking-add-followup-remarks-input').attr('placeholder', labels.remarksPlaceholder).prop('required', false);
                toggleAddFollowupRecordingField();
                toggleOptionalNextFields();
            }
            if (window.CannotTakeNowReasons) {
                if (isReschedule) {
                    window.CannotTakeNowReasons.setVisible('booking-add-followup-remarks-input', true);
                } else {
                    window.CannotTakeNowReasons.clearIfPreset('booking-add-followup-remarks-input');
                }
            }

            applyFollowupFutureMin($modal);
            applyFollowupNotFutureMax($modal, true);
        }

        $modal.on('show.bs.modal', function () {
            $('#booking-add-followup-action-taken').prop('checked', true);
            $('#booking-add-followup-at-input').val(localFollowupScheduleMin());
            applyFollowupFutureMin($modal);
            applyFollowupNotFutureMax($modal, true);
            toggleAddFollowupActionFields();
        });

        $('#booking-add-followup-form').on('submit', function (event) {
            var action = $('input[name="followup_action"]:checked', '#booking-add-followup-form').val();
            if (action === '{{ \Modules\BookingModule\Entities\BookingFollowup::ACTION_RESCHEDULE }}') {
                if (window.CannotTakeNowReasons) {
                    if (!window.CannotTakeNowReasons.isReady('booking-add-followup-remarks-input')) {
                        event.preventDefault();
                        return;
                    }
                    window.CannotTakeNowReasons.applyToField('booking-add-followup-remarks-input');
                }
                return;
            }
            var takenAtInput = document.getElementById('booking-add-followup-at-input');
            if (isTakenAtInFuture(takenAtInput)) {
                event.preventDefault();
                if (typeof toastr !== 'undefined') {
                    toastr.error(@json(translate('Follow_up_taken_at_cannot_be_in_the_future')));
                }
                takenAtInput.focus();
            }
        });

        $(document).on('change input', '#booking-add-followup-at-input', function () {
            if (isTakenAtInFuture(this)) {
                if (typeof toastr !== 'undefined') {
                    toastr.error(@json(translate('Follow_up_taken_at_cannot_be_in_the_future')));
                }
                refreshFollowupNotFutureMax(this, true);
            } else {
                refreshFollowupNotFutureMax(this, false);
            }
        });

        $(document).on('change', '#booking-add-followup-contact-channel', toggleAddFollowupRecordingField);
        $(document).on('change', '#booking-add-followup-form input[name="followup_action"]', toggleAddFollowupActionFields);
        $(document).on('change', '#booking-add-schedule-next-checkbox', toggleOptionalNextFields);
    })();
</script>
