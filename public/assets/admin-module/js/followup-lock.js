(function () {
    if (window.top !== window.self) {
        return;
    }

    var pendingUrl = document.body.getAttribute('data-followup-lock-pending');
    if (!pendingUrl) {
        return;
    }

    var openKey = null;
    var loading = false;

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function notify(type, message) {
        if (!message) {
            return;
        }
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
        }
    }

    function wrapupBlocking() {
        return Boolean(document.getElementById('call-wrapup-modal'))
            || document.body.classList.contains('call-wrapup-open')
            || Boolean(document.getElementById('callback-lock-modal'))
            || document.body.classList.contains('callback-lock-open');
    }

    function root() {
        return document.getElementById('followup-lock-modal-root');
    }

    function hideModal() {
        var modalEl = document.getElementById('followup-lock-modal');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            var instance = bootstrap.Modal.getInstance(modalEl);
            if (instance) {
                instance.hide();
            }
        }
        document.body.classList.remove('followup-lock-open', 'call-wrapup-lock');
        var host = root();
        if (host) {
            host.innerHTML = '';
        }
        openKey = null;
    }

    function ensureVisible() {
        var modalEl = document.getElementById('followup-lock-modal');
        if (!openKey || !modalEl || wrapupBlocking()) {
            return;
        }
        document.body.classList.add('followup-lock-open', 'call-wrapup-lock');
        if (window.bootstrap && bootstrap.Modal && !modalEl.classList.contains('show')) {
            bootstrap.Modal.getOrCreateInstance(modalEl, { backdrop: 'static', keyboard: false }).show();
        }
    }

    function bindModal() {
        var modalEl = document.getElementById('followup-lock-modal');
        var form = document.getElementById('followup-lock-form');
        if (!modalEl || !form) {
            return;
        }

        document.body.classList.add('followup-lock-open', 'call-wrapup-lock');
        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl, { backdrop: 'static', keyboard: false }).show();
        }
        if (modalEl.dataset.lockKeepOpen !== '1') {
            modalEl.dataset.lockKeepOpen = '1';
            modalEl.addEventListener('hidden.bs.modal', function () {
                window.setTimeout(ensureVisible, 0);
            });
        }
        document.dispatchEvent(new Event('followup-lock:shown'));

        function setFieldState(el, enabled, required) {
            if (!el) {
                return;
            }
            el.disabled = !enabled;
            if (required) {
                el.setAttribute('required', 'required');
            } else {
                el.removeAttribute('required');
            }
        }

        function applyAction(action) {
            var requiresNext = modalEl.getAttribute('data-requires-next') === '1';
            var isTaken = action === 'taken';
            var isReschedule = action === 'reschedule';
            var takenFields = document.getElementById('followup-lock-taken-fields');
            var takenRemarks = document.getElementById('followup-lock-taken-remarks');
            var nextBox = document.getElementById('followup-lock-next-box');
            var nextTitle = document.getElementById('followup-lock-next-title');
            var nextReasonGroup = document.getElementById('followup-lock-next-reason-group');
            var rescheduleReasonGroup = document.getElementById('followup-lock-reschedule-reason-group');
            var submitRow = document.getElementById('followup-lock-submit');
            var saveBtn = document.getElementById('followup-lock-save-btn');
            var remarks = document.getElementById('followup-lock-remarks');
            var nextAt = document.getElementById('followup-lock-next-at');
            var nextReason = document.getElementById('followup-lock-next-reason');
            var rescheduleReason = document.getElementById('followup-lock-reschedule-reason');
            var channel = document.getElementById('followup-lock-channel');
            var proof = document.getElementById('followup-lock-proof');
            var proofGroup = document.getElementById('followup-lock-proof-group');
            var channelValue = channel ? channel.value : '';
            var hasCall = modalEl.getAttribute('data-has-call') === '1';
            var showTakenDetails = isTaken && (channelValue === 'whatsapp' || (channelValue === 'call' && hasCall));
            var showNext = isReschedule || (showTakenDetails && requiresNext);
            var showProof = isTaken && channelValue === 'whatsapp';

            if (takenFields) {
                takenFields.hidden = !isTaken;
            }
            if (takenRemarks) {
                takenRemarks.hidden = !showTakenDetails;
            }
            if (nextBox) {
                nextBox.hidden = !showNext;
            }
            if (nextTitle) {
                nextTitle.textContent = isReschedule
                    ? (modalEl.getAttribute('data-label-reschedule-to') || 'New follow-up time')
                    : (modalEl.getAttribute('data-label-next') || 'Next follow-up');
            }
            if (nextReasonGroup) {
                nextReasonGroup.hidden = !(showTakenDetails && requiresNext);
            }
            if (rescheduleReasonGroup) {
                rescheduleReasonGroup.hidden = !isReschedule;
            }
            if (window.CannotTakeNowReasons) {
                window.CannotTakeNowReasons.setVisible('followup-lock-reschedule-reason', isReschedule);
            }
            if (submitRow) {
                submitRow.hidden = !isReschedule && !showTakenDetails;
            }
            if (saveBtn) {
                saveBtn.textContent = isReschedule
                    ? (modalEl.getAttribute('data-label-reschedule') || 'Save new time')
                    : (isTaken ? (modalEl.getAttribute('data-label-take') || 'Take follow-up') : (modalEl.getAttribute('data-label-save') || 'Save'));
            }

            setFieldState(channel, isTaken, false);
            setFieldState(remarks, showTakenDetails, showTakenDetails);
            if (proofGroup) {
                proofGroup.hidden = !showProof;
            }
            setFieldState(proof, showProof, showProof);
            setFieldState(nextAt, showNext, showNext);
            setFieldState(nextReason, (showTakenDetails && requiresNext) || isReschedule, showTakenDetails && requiresNext);
            setFieldState(rescheduleReason, isReschedule, false);

            ['followup-lock-next-date', 'followup-lock-next-time', 'followup-lock-next-time-entry', 'followup-lock-next-time-btn'].forEach(function (id) {
                var pickerEl = document.getElementById(id);
                if (pickerEl) {
                    pickerEl.disabled = !showNext;
                }
            });
            document.dispatchEvent(new Event('followup-lock:action'));
            evaluateLockForm();
        }

        function futureLocal(value) {
            if (!value) {
                return false;
            }
            var parsed = new Date(value);
            return !isNaN(parsed.getTime()) && parsed.getTime() > Date.now();
        }

        function setSubmitNote(note, missing) {
            if (!note) {
                return;
            }
            if (missing.length) {
                note.textContent = 'Cannot finish yet: ' + missing.join('. ') + '.';
                note.classList.add('is-blocked');
                note.hidden = false;
            } else {
                note.textContent = '';
                note.classList.remove('is-blocked');
                note.hidden = true;
            }
        }

        function evaluateCallLogForm() {
            var saveBtn = document.getElementById('followup-lock-call-log-save');
            if (!saveBtn) {
                return false;
            }
            var status = document.getElementById('followup-lock-call-status');
            var remarks = document.getElementById('followup-lock-call-remarks');
            var recording = document.getElementById('followup-lock-call-recording');
            var nextAt = document.getElementById('followup-lock-call-next-at');
            var nextReason = document.getElementById('followup-lock-call-next-reason');
            var connected = !status || status.value === 'connected';
            var missing = [];
            if (connected && remarks && remarks.value.trim().length < 12) {
                missing.push('Write at least 12 characters in What happened');
            }
            if (connected && recording && (!recording.files || !recording.files.length)) {
                missing.push('Upload the voice recording for this connected call');
            }
            if (modalEl.getAttribute('data-requires-next') === '1') {
                if (!nextAt || !futureLocal(nextAt.value)) {
                    missing.push('Set a future follow-up date and time');
                }
                if (!nextReason || nextReason.value.trim() === '') {
                    missing.push('Write what needs to be done on the next follow-up');
                }
            }
            saveBtn.disabled = missing.length > 0;
            return missing.length === 0;
        }

        function evaluateLockForm() {
            var actionInput = document.getElementById('followup-lock-action');
            var action = actionInput ? actionInput.value : '';
            var saveBtn = document.getElementById('followup-lock-save-btn');
            var note = document.getElementById('followup-lock-submit-note');
            var shortForm = document.getElementById('followup-lock-call-log-form');
            var callLogOpen = Boolean(shortForm && !shortForm.hidden);
            evaluateCallLogForm();
            if (!saveBtn) {
                return false;
            }
            if (callLogOpen) {
                saveBtn.disabled = true;
                return false;
            }
            var missing = [];
            var nextAt = document.getElementById('followup-lock-next-at');
            if (action === 'reschedule') {
                var rescheduleReason = document.getElementById('followup-lock-reschedule-reason');
                var reasonReady = window.CannotTakeNowReasons
                    ? window.CannotTakeNowReasons.isReady('followup-lock-reschedule-reason')
                    : Boolean(rescheduleReason && rescheduleReason.value.trim().length >= 12);
                if (!nextAt || !futureLocal(nextAt.value)) {
                    missing.push('Set a future reschedule date and time');
                }
                if (!reasonReady) {
                    missing.push('Pick why you cannot take this follow-up now');
                }
            } else if (action === 'taken') {
                var channelInput = document.getElementById('followup-lock-channel');
                var channelValue = channelInput ? channelInput.value : '';
                var remarks = document.getElementById('followup-lock-remarks');
                var proof = document.getElementById('followup-lock-proof');
                var nextReason = document.getElementById('followup-lock-next-reason');
                var requiresNext = modalEl.getAttribute('data-requires-next') === '1';
                var hasCall = modalEl.getAttribute('data-has-call') === '1';
                if (channelValue !== 'call' && channelValue !== 'whatsapp') {
                    missing.push('Choose Call or WhatsApp');
                }
                if (channelValue === 'whatsapp' && (!proof || !proof.files || !proof.files.length)) {
                    missing.push('Upload WhatsApp proof');
                }
                if (channelValue === 'call' && !hasCall) {
                    missing.push('Save the short call log first');
                }
                if ((channelValue === 'whatsapp' || (channelValue === 'call' && hasCall)) && remarks && remarks.value.trim().length < 12) {
                    missing.push('Write at least 12 characters in What happened');
                }
                if (requiresNext && (channelValue === 'whatsapp' || (channelValue === 'call' && hasCall))) {
                    if (!nextAt || !futureLocal(nextAt.value)) {
                        missing.push('Set a future follow-up date and time');
                    }
                    if (!nextReason || nextReason.value.trim() === '') {
                        missing.push('Write what needs to be done on the next follow-up');
                    }
                }
            } else {
                missing.push('Select Taken or Cannot take now first');
            }
            var ready = missing.length === 0;
            saveBtn.disabled = !ready;
            setSubmitNote(note, missing);
            return ready;
        }

        applyAction('');

        modalEl.querySelectorAll('[data-followup-lock-action]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                modalEl.querySelectorAll('[data-followup-lock-action]').forEach(function (other) {
                    other.classList.remove('is-active');
                });
                btn.classList.add('is-active');
                var action = btn.getAttribute('data-followup-lock-action') || '';
                document.getElementById('followup-lock-action').value = action;
                closeShortCallLog();
                applyAction(action);
            });
        });

        modalEl.querySelectorAll('[data-followup-lock-call]').forEach(function (link) {
            link.addEventListener('click', function () {
                var attempted = document.getElementById('followup-lock-contact-attempted');
                if (attempted) {
                    attempted.value = '1';
                }
            });
        });

        function setSplitOpen(open) {
            var record = document.getElementById('followup-lock-split-record');
            if (record) {
                record.hidden = !open;
            }
            modalEl.classList.toggle('is-side-by-side', Boolean(open));
            if (!open) {
                modalEl.classList.remove('is-call-log-open');
            }
            modalEl.querySelectorAll('[data-followup-lock-split-label]').forEach(function (label) {
                label.textContent = open
                    ? (modalEl.getAttribute('data-label-split-hide') || 'Hide side by side')
                    : (modalEl.getAttribute('data-label-split-open') || 'View side by side');
            });
        }

        function bindFileName(input) {
            if (!input) {
                return;
            }
            var label = input.closest('.followup-lock__upload');
            var nameEl = label ? label.querySelector('[data-followup-lock-file-name]') : null;
            var emptyLabel = nameEl ? nameEl.textContent : '';
            input.addEventListener('change', function () {
                if (nameEl) {
                    nameEl.textContent = input.files && input.files[0] ? input.files[0].name : emptyLabel;
                }
            });
        }

        function setShortCallLogOpen(open) {
            var main = document.getElementById('followup-lock-main');
            var shortForm = document.getElementById('followup-lock-call-log-form');
            if (main) {
                main.hidden = Boolean(open);
            }
            if (shortForm) {
                shortForm.hidden = !open;
            }
            modalEl.classList.toggle('is-short-call-log', Boolean(open));
            if (open) {
                setSplitOpen(false);
            }
            document.dispatchEvent(new Event('followup-lock:action'));
            evaluateLockForm();
        }

        function syncCallRecordingNeed() {
            var status = document.getElementById('followup-lock-call-status');
            var recording = document.getElementById('followup-lock-call-recording');
            var req = document.getElementById('followup-lock-call-recording-req');
            var connected = !status || status.value === 'connected';
            if (recording) {
                recording.required = connected;
            }
            if (req) {
                req.hidden = !connected;
            }
            evaluateCallLogForm();
        }

        function openShortCallLog() {
            setShortCallLogOpen(true);
            syncCallRecordingNeed();
        }

        function closeShortCallLog() {
            setShortCallLogOpen(false);
        }

        modalEl.querySelectorAll('[data-followup-lock-channel]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                modalEl.querySelectorAll('[data-followup-lock-channel]').forEach(function (other) {
                    other.classList.remove('is-active');
                });
                btn.classList.add('is-active');
                var channelValue = btn.getAttribute('data-followup-lock-channel') || 'call';
                document.getElementById('followup-lock-channel').value = channelValue;
                var remarks = document.getElementById('followup-lock-remarks');
                if (remarks) {
                    remarks.placeholder = channelValue === 'whatsapp'
                        ? (modalEl.getAttribute('data-placeholder-whatsapp') || 'Write what happened on WhatsApp.')
                        : (modalEl.getAttribute('data-placeholder-call') || 'Write what happened on the call.');
                }
                var hint = document.getElementById('followup-lock-channel-hint');
                if (hint) {
                    hint.textContent = channelValue === 'whatsapp'
                        ? (modalEl.getAttribute('data-proof-needed') || 'Upload WhatsApp proof before marking this follow-up taken.')
                        : (modalEl.getAttribute('data-has-call') === '1'
                            ? (modalEl.getAttribute('data-call-logged') || 'A call is already logged. Finish this follow-up.')
                            : (modalEl.getAttribute('data-call-needed') || 'Save the short call log. This follow-up will close.'));
                }
                applyAction(document.getElementById('followup-lock-action').value || 'taken');
                if (channelValue === 'call' && modalEl.getAttribute('data-has-call') !== '1') {
                    openShortCallLog();
                } else {
                    closeShortCallLog();
                }
            });
        });

        bindFileName(document.getElementById('followup-lock-proof'));
        bindFileName(document.getElementById('followup-lock-call-recording'));

        modalEl.querySelectorAll('[data-followup-lock-call-status]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                modalEl.querySelectorAll('[data-followup-lock-call-status]').forEach(function (other) {
                    other.classList.remove('is-active');
                });
                btn.classList.add('is-active');
                var statusInput = document.getElementById('followup-lock-call-status');
                if (statusInput) {
                    statusInput.value = btn.getAttribute('data-followup-lock-call-status') || 'connected';
                }
                var remarks = document.getElementById('followup-lock-call-remarks');
                var defaultRemark = btn.getAttribute('data-default-remark') || '';
                if (remarks && remarks.value.trim() === '' && defaultRemark) {
                    remarks.value = defaultRemark;
                }
                var nextReason = document.getElementById('followup-lock-call-next-reason');
                var defaultReason = btn.getAttribute('data-default-reason') || '';
                if (nextReason && nextReason.value.trim() === '' && defaultReason) {
                    nextReason.value = defaultReason;
                }
                syncCallRecordingNeed();
                evaluateLockForm();
            });
        });

        var backBtn = modalEl.querySelector('[data-followup-lock-call-log-back]');
        if (backBtn) {
            backBtn.addEventListener('click', function () {
                closeShortCallLog();
            });
        }

        var shortForm = document.getElementById('followup-lock-call-log-form');
        if (shortForm) {
            shortForm.addEventListener('submit', function (event) {
                event.preventDefault();
                var status = document.getElementById('followup-lock-call-status');
                var remarks = document.getElementById('followup-lock-call-remarks');
                var recording = document.getElementById('followup-lock-call-recording');
                var nextReason = document.getElementById('followup-lock-call-next-reason');
                var connected = !status || status.value === 'connected';
                if (connected && remarks && remarks.value.trim().length < 12) {
                    notify('error', 'Write what happened on this call.');
                    remarks.focus();
                    return;
                }
                if (connected && recording && (!recording.files || !recording.files.length)) {
                    notify('error', 'Upload the voice recording for this connected call.');
                    return;
                }
                if (modalEl.getAttribute('data-requires-next') === '1' && nextReason && nextReason.value.trim() === '') {
                    notify('error', 'Write what needs to be done on the next follow-up.');
                    nextReason.focus();
                    return;
                }
                var saveBtn = document.getElementById('followup-lock-call-log-save');
                if (!evaluateCallLogForm()) {
                    return;
                }
                if (saveBtn) {
                    saveBtn.disabled = true;
                }
                fetch(shortForm.action, {
                    method: 'POST',
                    body: new FormData(shortForm),
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                }).then(function (response) {
                    return response.json().catch(function () {
                        return { ok: response.ok };
                    }).then(function (payload) {
                        return { ok: response.ok && payload && payload.ok !== false, payload: payload };
                    });
                }).then(function (result) {
                    if (!result.ok) {
                        evaluateCallLogForm();
                        var message = (result.payload && (result.payload.message || (result.payload.errors && Object.values(result.payload.errors)[0]))) || 'Please fill all required fields.';
                        if (Array.isArray(message)) {
                            message = message[0];
                        }
                        notify('error', message);
                        return;
                    }
                    hideModal();
                    check();
                }).catch(function () {
                    evaluateCallLogForm();
                    notify('error', 'Could not save this call log.');
                });
            });
        }

        modalEl.querySelectorAll('[data-followup-lock-split-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var record = document.getElementById('followup-lock-split-record');
                setSplitOpen(Boolean(record && record.hidden));
            });
        });

        var snoozeBtn = modalEl.querySelector('[data-followup-lock-snooze]');
        if (snoozeBtn) {
            snoozeBtn.addEventListener('click', function () {
                snoozeBtn.disabled = true;
                fetch(snoozeBtn.getAttribute('data-followup-lock-snooze'), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken()
                    },
                    credentials: 'same-origin'
                }).then(function (response) {
                    return response.json().then(function (payload) {
                        return { ok: response.ok, payload: payload };
                    });
                }).then(function (result) {
                    if (!result.ok) {
                        snoozeBtn.disabled = false;
                        notify('info', (result.payload && result.payload.message) || 'Could not snooze this follow-up.');
                        return;
                    }
                    hideModal();
                    check();
                }).catch(function () {
                    snoozeBtn.disabled = false;
                    notify('error', 'Could not snooze this follow-up.');
                });
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var actionInput = document.getElementById('followup-lock-action');
            var action = actionInput ? actionInput.value : '';
            if (action !== 'taken' && action !== 'reschedule') {
                notify('error', 'Select Taken or Cannot take now first.');
                return;
            }
            var remarks = document.getElementById('followup-lock-remarks');
            var rescheduleReason = document.getElementById('followup-lock-reschedule-reason');
            var nextReason = document.getElementById('followup-lock-next-reason');
            if (action === 'taken') {
                var channelInput = document.getElementById('followup-lock-channel');
                var channelValue = channelInput ? channelInput.value : '';
                if (channelValue !== 'call' && channelValue !== 'whatsapp') {
                    notify('error', modalEl.getAttribute('data-placeholder-call') ? 'Choose Call or WhatsApp after you contact them.' : 'Choose Call or WhatsApp.');
                    return;
                }
                if (channelValue === 'whatsapp') {
                    var proofInput = document.getElementById('followup-lock-proof');
                    if (!proofInput || !proofInput.files || !proofInput.files.length) {
                        notify('error', modalEl.getAttribute('data-proof-needed') || 'Upload WhatsApp proof before marking this follow-up taken.');
                        return;
                    }
                }
                if (channelValue === 'call' && modalEl.getAttribute('data-has-call') !== '1') {
                    notify('error', modalEl.getAttribute('data-call-needed') || 'Save the short call log. This follow-up will close.');
                    openShortCallLog();
                    return;
                }
            }
            if (action === 'taken' && remarks && remarks.value.trim().length < 12) {
                notify('error', 'Write what happened.');
                remarks.focus();
                return;
            }
            if (action === 'reschedule') {
                var reason = window.CannotTakeNowReasons
                    ? window.CannotTakeNowReasons.composedReason('followup-lock-reschedule-reason')
                    : (rescheduleReason ? rescheduleReason.value.trim() : '');
                var nextAtInput = document.getElementById('followup-lock-next-at');
                if (!nextAtInput || !futureLocal(nextAtInput.value)) {
                    notify('error', 'Set a future reschedule date and time.');
                    evaluateLockForm();
                    return;
                }
                if (!reason || reason.length < 12) {
                    notify('error', 'Pick why you cannot take this follow-up now.');
                    evaluateLockForm();
                    return;
                }
                if (remarks) {
                    remarks.disabled = false;
                    remarks.value = reason;
                }
                if (nextReason) {
                    nextReason.disabled = false;
                    if (!nextReason.value.trim()) {
                        nextReason.value = 'Continue this follow-up';
                    }
                }
            }
            if (!evaluateLockForm()) {
                return;
            }
            var saveBtn = document.getElementById('followup-lock-save-btn');
            if (saveBtn) {
                saveBtn.disabled = true;
            }
            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            }).then(function (response) {
                return response.json().catch(function () {
                    return { ok: response.ok };
                }).then(function (payload) {
                    return { ok: response.ok && payload && payload.ok !== false, payload: payload, status: response.status };
                });
            }).then(function (result) {
                if (!result.ok) {
                    evaluateLockForm();
                    var message = (result.payload && (result.payload.message || (result.payload.errors && Object.values(result.payload.errors)[0]))) || 'Please fill all required fields.';
                    if (Array.isArray(message)) {
                        message = message[0];
                    }
                    notify('error', message);
                    return;
                }
                hideModal();
                check();
            }).catch(function () {
                evaluateLockForm();
                notify('error', 'Could not save this follow-up.');
            });
        });

        form.addEventListener('input', evaluateLockForm);
        form.addEventListener('change', evaluateLockForm);
        if (shortForm) {
            shortForm.addEventListener('input', evaluateLockForm);
            shortForm.addEventListener('change', evaluateLockForm);
        }

        var frame = document.getElementById('followup-lock-split-frame');
        if (frame) {
            frame.addEventListener('load', function () {
                check();
            });
        }
    }

    function loadModal(url, key) {
        if (loading) {
            return;
        }
        if (openKey && openKey === key && document.getElementById('followup-lock-modal')) {
            ensureVisible();
            return;
        }
        loading = true;
        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.ok ? response.text() : '';
        }).then(function (html) {
            loading = false;
            if (!html) {
                return;
            }
            var host = root();
            if (!host) {
                return;
            }
            host.innerHTML = html;
            openKey = key;
            bindModal();
        }).catch(function () {
            loading = false;
        });
    }

    function check() {
        if (wrapupBlocking()) {
            return;
        }
        fetch(pendingUrl, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.ok ? response.json() : null;
        }).then(function (data) {
            if (!data) {
                return;
            }
            if (data.pending && data.modal_url) {
                if (openKey && openKey === data.key && document.getElementById('followup-lock-modal')) {
                    ensureVisible();
                    return;
                }
                loadModal(data.modal_url, data.key);
                return;
            }
            if (openKey) {
                hideModal();
            }
        }).catch(function () {});
    }

    document.addEventListener('show.bs.modal', function (event) {
        if (!openKey || !event.target || event.target.id === 'followup-lock-modal' || wrapupBlocking()) {
            return;
        }
        event.preventDefault();
        ensureVisible();
    });

    check();
    window.setInterval(check, 8000);
    document.addEventListener('turbo:load', check);
    window.addEventListener('call-wrapup:updated', check);
})();
