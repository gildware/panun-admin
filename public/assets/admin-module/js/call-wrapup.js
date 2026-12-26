(function () {
    var pendingUrl = document.body.getAttribute('data-call-wrapup-pending');
    if (!pendingUrl) {
        return;
    }

    var loading = false;
    var openCallId = null;
    var activeModalUrl = null;
    var activeAlertKey = null;
    var alertExpanded = false;
    var openIsLocked = false;
    var openedManually = false;
    var manualMutated = false;

    function emitUpdated(callId) {
        try {
            window.dispatchEvent(new CustomEvent('call-wrapup:updated', {
                detail: { callId: callId ? String(callId) : null }
            }));
        } catch (e) {}
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getRoot() {
        return document.getElementById('call-wrapup-modal-root');
    }

    function notify(type, message) {
        if (!message) {
            return;
        }
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
        }
    }

    function runScripts(container) {
        container.querySelectorAll('script').forEach(function (oldScript) {
            var script = document.createElement('script');
            if (oldScript.src) {
                script.src = oldScript.src;
            } else {
                script.textContent = oldScript.textContent;
            }
            oldScript.replaceWith(script);
        });
    }

    function humanRemarksText(raw) {
        var text = String(raw || '').trim();
        if (!text) {
            return '';
        }
        var kept = [];
        text.split(/\r\n|\n|\r/).forEach(function (line) {
            var trimmed = line.trim();
            if (!trimmed) return;
            if (trimmed.indexOf('Superfone ') === 0) return;
            if (/^(Answered|Unanswered|Missed)(\s*·.*)?$/i.test(trimmed)) return;
            if (/^(Agent|Provider):\s+/i.test(trimmed)) return;
            kept.push(trimmed);
        });
        return kept.join('\n').trim();
    }

    function bindWrapupValidation() {
        var mainForm = document.getElementById('wrapup-main-form');
        var saveBtn = document.getElementById('wrapup-save-btn');
        var submitNote = document.getElementById('wrapup-submit-note');
        var remarksEl = document.getElementById('wrapup-remarks');
        var remarksCount = document.getElementById('wrapup-remarks-count');
        var followupAtEl = document.getElementById('wrapup-followup-at');
        var followupReasonEl = document.getElementById('wrapup-followup-reason');
        var noFollowupEl = document.getElementById('wrapup-no-followup');
        var followupRowEl = document.getElementById('wrapup-followup-row');
        var noFollowupHintEl = document.getElementById('wrapup-no-followup-hint');

        function evaluateMain() {
            if (!mainForm || !saveBtn) {
                return false;
            }
            var linked = mainForm.getAttribute('data-linked') === '1';
            var needsRemarks = mainForm.getAttribute('data-needs-remarks') === '1';
            var minRemarks = parseInt(mainForm.getAttribute('data-min-remarks') || '12', 10) || 12;
            var hasLead = mainForm.getAttribute('data-has-lead') === '1';
            var leadOpen = mainForm.getAttribute('data-lead-open') === '1';
            var skipFollowup = Boolean(noFollowupEl && noFollowupEl.checked);
            var missing = [];

            if (followupRowEl) {
                followupRowEl.hidden = skipFollowup;
            }
            if (noFollowupHintEl) {
                noFollowupHintEl.hidden = !skipFollowup;
            }
            if (followupAtEl) {
                followupAtEl.disabled = skipFollowup;
                followupAtEl.required = !skipFollowup;
            }
            if (followupReasonEl) {
                followupReasonEl.disabled = skipFollowup;
                followupReasonEl.required = !skipFollowup;
            }

            if (!linked) {
                missing.push('link this call');
            }

            var humanLen = remarksEl ? humanRemarksText(remarksEl.value).length : 0;
            if (remarksCount) {
                if (humanLen >= minRemarks) {
                    remarksCount.textContent = humanLen + ' / ' + minRemarks + ' ✓';
                    remarksCount.classList.add('is-ready');
                } else {
                    remarksCount.textContent = humanLen + ' / ' + minRemarks + ' min';
                    remarksCount.classList.remove('is-ready');
                }
            }
            if (needsRemarks && humanLen < minRemarks) {
                missing.push('write remarks (' + minRemarks + '+ chars)');
            }

            if (hasLead && leadOpen && !skipFollowup) {
                var atVal = followupAtEl ? (followupAtEl.value || '').trim() : '';
                var reasonVal = followupReasonEl ? (followupReasonEl.value || '').trim() : '';
                var atValid = false;
                if (atVal) {
                    var parsed = new Date(atVal);
                    atValid = !isNaN(parsed.getTime()) && parsed.getTime() > Date.now();
                }
                if (!atVal || !atValid) {
                    missing.push('set future follow-up');
                }
                if (!reasonVal) {
                    missing.push('enter follow-up task');
                }
            }

            var ready = missing.length === 0;
            saveBtn.disabled = !ready;
            if (submitNote) {
                submitNote.textContent = ready ? '' : ('Still needed: ' + missing.join(', '));
                submitNote.hidden = ready;
            }
            return ready;
        }

        if (mainForm && mainForm.dataset.validationBound !== '1') {
            mainForm.dataset.validationBound = '1';
            mainForm.addEventListener('input', evaluateMain);
            mainForm.addEventListener('change', evaluateMain);
            mainForm.addEventListener('submit', function (event) {
                event.preventDefault();
                if (!evaluateMain()) {
                    return;
                }
                submitWrapupForm(mainForm, saveBtn, evaluateMain);
            });
        }
        evaluateMain();

        var skipForm = document.getElementById('wrapup-skip-form');
        var skipCategory = document.getElementById('wrapup-skip-category');
        var skipDetails = document.getElementById('wrapup-skip-details');
        var skipDetailsReq = document.getElementById('wrapup-skip-details-req');
        var skipNote = document.getElementById('wrapup-skip-note');
        var skipBtn = document.getElementById('wrapup-skip-submit');

        function evaluateSkip() {
            if (!skipForm || !skipCategory || !skipDetails || !skipBtn) {
                return false;
            }
            var cat = (skipCategory.value || '').trim();
            var details = (skipDetails.value || '').trim();
            var hasCategory = cat !== '';
            skipDetails.required = hasCategory;
            if (hasCategory) {
                skipDetails.setAttribute('minlength', '8');
            } else {
                skipDetails.removeAttribute('minlength');
            }
            if (skipDetailsReq) {
                skipDetailsReq.hidden = !hasCategory;
            }
            skipDetails.placeholder = hasCategory
                ? (skipDetails.getAttribute('data-placeholder-required') || 'Explain why this call is not relevant (at least 8 characters)')
                : (skipDetails.getAttribute('data-placeholder-empty') || 'Select a reason first, then add details');

            var valid = hasCategory && details.length >= 8;
            skipBtn.disabled = !valid;
            if (skipNote) {
                if (hasCategory && details.length < 8) {
                    skipNote.textContent = 'More info required (' + details.length + ' / 8 min)';
                    skipNote.hidden = false;
                } else {
                    skipNote.textContent = '';
                    skipNote.hidden = true;
                }
            }
            return valid;
        }

        if (skipCategory && window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
            var $jq = window.jQuery;
            var $skipSelect = $jq(skipCategory);
            if (!$skipSelect.hasClass('select2-hidden-accessible')) {
                var $modalParent = $jq('#call-wrapup-modal');
                $skipSelect.select2({
                    width: '100%',
                    placeholder: skipCategory.getAttribute('data-placeholder') || 'Select reason',
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    dropdownParent: $modalParent.length ? $modalParent : $jq(document.body)
                });
                $skipSelect.on('change.wrapupSkip select2:select.wrapupSkip select2:clear.wrapupSkip', evaluateSkip);
            }
        }

        if (skipForm && skipForm.dataset.validationBound !== '1') {
            skipForm.dataset.validationBound = '1';
            skipForm.addEventListener('input', evaluateSkip);
            skipForm.addEventListener('change', evaluateSkip);
            skipForm.addEventListener('submit', function (event) {
                event.preventDefault();
                if (!evaluateSkip()) {
                    return;
                }
                submitWrapupForm(skipForm, skipBtn, evaluateSkip);
            });
        }
        evaluateSkip();
    }

    function submitWrapupForm(form, button, reevaluate) {
        if (!form || form.dataset.submitting === '1') {
            return;
        }
        form.dataset.submitting = '1';
        if (button) {
            button.disabled = true;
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
                return { ok: response.ok, message: '' };
            }).then(function (payload) {
                return { ok: response.ok && payload && payload.ok !== false, payload: payload };
            });
        }).then(function (result) {
            if (!result.ok) {
                var errMsg = (result.payload && result.payload.message) || 'Please fill all required fields.';
                notify('error', errMsg);
                if (typeof reevaluate === 'function') {
                    reevaluate();
                }
                return;
            }
            if (result.payload && result.payload.message) {
                notify('success', result.payload.message);
            }
            var savedCallId = openCallId;
            openedManually = false;
            openIsLocked = false;
            manualMutated = false;
            openCallId = null;
            activeModalUrl = null;
            emitUpdated(savedCallId);
            check();
        }).catch(function () {
            notify('error', 'Something went wrong. Please try again.');
            if (typeof reevaluate === 'function') {
                reevaluate();
            }
        }).finally(function () {
            form.dataset.submitting = '0';
        });
    }

    function closeLinkModalOnly() {
        var linkModal = document.getElementById('call-link-lead-modal');
        if (linkModal && linkModal.classList.contains('show') && window.bootstrap && bootstrap.Modal) {
            var instance = bootstrap.Modal.getInstance(linkModal);
            if (instance) {
                instance.hide();
            }
        }
    }

    function reloadModalBody(preserveDraft) {
        if (!activeModalUrl) {
            return Promise.resolve();
        }
        var modalEl = document.getElementById('call-wrapup-modal');
        var bodyEl = modalEl ? modalEl.querySelector('.modal-body') : null;
        if (!modalEl || !bodyEl) {
            return Promise.resolve();
        }

        var draftRemarks = '';
        var draftFollowupReason = '';
        if (preserveDraft) {
            var rEl = document.getElementById('wrapup-remarks');
            var frEl = document.getElementById('wrapup-followup-reason');
            draftRemarks = rEl ? rEl.value : '';
            draftFollowupReason = frEl ? frEl.value : '';
        }

        return fetch(activeModalUrl, {
            headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('wrap-up body refresh failed');
            }
            return response.text();
        }).then(function (html) {
            var parser = new DOMParser();
            var doc = parser.parseFromString(html, 'text/html');
            var freshBody = doc.querySelector('#call-wrapup-modal .modal-body');
            if (!freshBody) {
                return;
            }
            var prevSkip = document.getElementById('wrapup-skip-category');
            if (prevSkip && window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
                var $prevSkip = window.jQuery(prevSkip);
                if ($prevSkip.hasClass('select2-hidden-accessible')) {
                    $prevSkip.off('.wrapupSkip').select2('destroy');
                }
            }
            bodyEl.innerHTML = freshBody.innerHTML;
            if (preserveDraft) {
                var nextRemarks = document.getElementById('wrapup-remarks');
                if (nextRemarks && !nextRemarks.value && draftRemarks) {
                    nextRemarks.value = draftRemarks;
                }
                var nextReason = document.getElementById('wrapup-followup-reason');
                if (nextReason && !nextReason.value && draftFollowupReason) {
                    nextReason.value = draftFollowupReason;
                }
            }
            bindWrapupValidation();
            if (typeof window.bootCallLinkModal === 'function') {
                window.bootCallLinkModal();
            }
            document.body.classList.add('call-wrapup-open', 'modal-open');
            document.body.classList.toggle('call-wrapup-lock', openIsLocked);
        }).catch(function () {});
    }

    function submitAsyncLinkForm(form, triggerBtn) {
        if (!form || form.dataset.submitting === '1') {
            return;
        }
        var confirmText = form.getAttribute('data-wrapup-confirm');
        if (confirmText && !window.confirm(confirmText)) {
            return;
        }

        form.dataset.submitting = '1';
        var btn = triggerBtn || form.querySelector('button[type="submit"], button:not([type])');
        if (btn) {
            btn.disabled = true;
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
                return { ok: response.ok, message: '' };
            }).then(function (payload) {
                return { ok: response.ok && payload && payload.ok !== false, payload: payload };
            });
        }).then(function (result) {
            if (!result.ok) {
                var errMsg = (result.payload && result.payload.message) || 'Could not link this call.';
                notify('error', errMsg);
                if (btn) {
                    btn.disabled = false;
                }
                return;
            }
            manualMutated = true;
            closeLinkModalOnly();
            if (result.payload && result.payload.message) {
                notify('success', result.payload.message);
            }
            return reloadModalBody(true);
        }).catch(function () {
            notify('error', 'Could not link this call.');
            if (btn) {
                btn.disabled = false;
            }
        }).finally(function () {
            form.dataset.submitting = '0';
        });
    }

    window.submitWrapupAsyncLinkForm = submitAsyncLinkForm;

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM') {
            return;
        }
        var isWrapupLink = form.getAttribute('data-wrapup-async-link') === '1';
        var isLinkModalForm = (document.body.classList.contains('call-wrapup-open')
            || document.body.classList.contains('call-wrapup-lock'))
            && Boolean(form.closest('#call-link-lead-modal'));
        if (!isWrapupLink && !isLinkModalForm) {
            return;
        }
        event.preventDefault();
        submitAsyncLinkForm(form, event.submitter || null);
    });

    function cleanupModalDom() {
        var root = getRoot();
        var prevSkip = document.getElementById('wrapup-skip-category');
        if (prevSkip && window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
            var $prevSkip = window.jQuery(prevSkip);
            if ($prevSkip.hasClass('select2-hidden-accessible')) {
                $prevSkip.off('.wrapupSkip').select2('destroy');
            }
        }
        document.body.classList.remove('call-wrapup-open', 'call-wrapup-lock');
        if (root) {
            root.innerHTML = '';
        }
        if (!document.querySelector('.modal.show')) {
            document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
                backdrop.remove();
            });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }
    }

    function hideModal() {
        var modalEl = document.getElementById('call-wrapup-modal');
        openIsLocked = false;
        openedManually = false;
        manualMutated = false;
        openCallId = null;
        activeModalUrl = null;
        document.body.classList.remove('call-wrapup-open', 'call-wrapup-lock');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            var instance = bootstrap.Modal.getInstance(modalEl);
            if (instance) {
                instance.hide();
            }
        }
        cleanupModalDom();
    }

    function raiseNestedBackdrop() {
        var backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 1) {
            backdrops[backdrops.length - 1].style.zIndex = '2095';
        }
    }

    function showModal(callId) {
        var modalEl = document.getElementById('call-wrapup-modal');
        if (!modalEl || !window.bootstrap || !bootstrap.Modal) {
            return;
        }
        var isLocked = modalEl.getAttribute('data-locked') === '1';
        openIsLocked = isLocked;
        if (isLocked) {
            openedManually = false;
        }
        document.body.classList.add('call-wrapup-open');
        document.body.classList.toggle('call-wrapup-lock', isLocked);
        openCallId = String(modalEl.getAttribute('data-call-id') || callId || '');
        if (modalEl.dataset.lockBound !== '1') {
            modalEl.dataset.lockBound = '1';
            modalEl.addEventListener('hide.bs.modal', function (event) {
                if (openIsLocked && document.body.classList.contains('call-wrapup-lock')) {
                    event.preventDefault();
                }
            });
            modalEl.addEventListener('hidden.bs.modal', function () {
                if (openIsLocked) {
                    return;
                }
                var shouldEmit = manualMutated;
                var closedCallId = openCallId;
                openCallId = null;
                activeModalUrl = null;
                openedManually = false;
                manualMutated = false;
                cleanupModalDom();
                if (shouldEmit) {
                    emitUpdated(closedCallId);
                }
            });
        }
        if (!modalEl.classList.contains('show')) {
            bootstrap.Modal.getOrCreateInstance(modalEl, {
                backdrop: isLocked ? 'static' : true,
                keyboard: !isLocked
            }).show();
        }
        bindWrapupValidation();
        if (typeof window.bootCallLinkModal === 'function') {
            window.bootCallLinkModal();
        }
        var linkModal = document.getElementById('call-link-lead-modal');
        if (linkModal && linkModal.dataset.wrapupBound !== '1') {
            linkModal.dataset.wrapupBound = '1';
            linkModal.addEventListener('shown.bs.modal', raiseNestedBackdrop);
            linkModal.addEventListener('hidden.bs.modal', function () {
                if (!document.body.classList.contains('call-wrapup-open')) {
                    return;
                }
                document.body.classList.add('modal-open');
                var wrap = document.getElementById('call-wrapup-modal');
                if (wrap && !wrap.classList.contains('show') && openCallId) {
                    showModal(openCallId);
                }
            });
        }
    }

    function loadModal(url, callId, options) {
        options = options || {};
        var root = getRoot();
        if (!root || loading) {
            return;
        }
        if (openCallId === String(callId) && document.getElementById('call-wrapup-modal')) {
            activeModalUrl = url;
            showModal(callId);
            return;
        }
        if (document.getElementById('call-wrapup-modal') && !openIsLocked) {
            hideModal();
        }
        activeModalUrl = url;
        if (options.manual) {
            openedManually = true;
            manualMutated = false;
        }
        loading = true;
        fetch(url, {
            headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('wrap-up modal failed');
            }
            return response.text();
        }).then(function (html) {
            var liveRoot = getRoot();
            if (!liveRoot) {
                return;
            }
            liveRoot.innerHTML = html;
            var linkModals = document.querySelectorAll('#call-link-lead-modal');
            if (linkModals.length > 1) {
                Array.prototype.slice.call(linkModals, 1).forEach(function (duplicate) {
                    duplicate.remove();
                });
            }
            runScripts(liveRoot);
            showModal(callId);
        }).catch(function () {
            if (options.manual) {
                openedManually = false;
                activeModalUrl = null;
                notify('error', 'Could not open call wrap-up.');
            }
        }).finally(function () {
            loading = false;
        });
    }

    function openManualModal(url, callId) {
        if (!url) {
            return;
        }
        if (openIsLocked && openCallId) {
            showModal(openCallId);
            return;
        }
        loadModal(url, callId || '', { manual: true });
    }

    window.openCallWrapupModal = openManualModal;

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-call-wrapup-modal]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        openManualModal(
            trigger.getAttribute('data-call-wrapup-modal'),
            trigger.getAttribute('data-call-wrapup-id') || ''
        );
    });

    function hideAlert(preserveExpanded) {
        activeAlertKey = null;
        if (!preserveExpanded) {
            alertExpanded = false;
        }
        var el = document.getElementById('call-wrapup-alert');
        if (el) {
            el.remove();
        }
    }

    function renderAlertLinkHtml(link) {
        if (!link || !link.title) {
            return '';
        }
        var kindClass = link.kind === 'booking' ? 'is-booking' : 'is-lead';
        var statusHtml = link.status
            ? '<span class="call-wrapup__status-pill">' + escapeHtml(link.status) + '</span>'
            : '';
        return ''
            + '<div class="call-wrapup-alert__link">'
            + '  <span class="call-wrapup__kind ' + kindClass + '">' + escapeHtml(link.kind_label || '') + '</span>'
            + '  <a href="' + escapeHtml(link.url || '#') + '" target="_blank" rel="noopener" class="call-wrapup-alert__link-title">'
            +      escapeHtml(link.title)
            + '  </a>'
            +    statusHtml
            + '</div>';
    }

    function pickAlertCall(item, onFail) {
        if (!item || !item.pick_url) {
            return;
        }
        fetch(item.pick_url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken()
            },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().catch(function () {
                return { ok: response.ok };
            }).then(function (payload) {
                return { ok: response.ok && payload && payload.ok !== false, payload: payload };
            });
        }).then(function (result) {
            hideAlert(false);
            if (!result.ok) {
                notify('info', (result.payload && result.payload.message) || 'Call is no longer available.');
                check();
                return;
            }
            if (result.payload && result.payload.modal_url) {
                loadModal(result.payload.modal_url, result.payload.call_id || item.call_id);
            } else {
                check();
            }
        }).catch(function () {
            if (typeof onFail === 'function') {
                onFail();
            }
            notify('error', 'Could not pick up this call.');
        });
    }

    function dismissAlertCall(item, keepExpanded, onFail) {
        if (!item || !item.dismiss_url) {
            return;
        }
        fetch(item.dismiss_url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken()
            },
            credentials: 'same-origin'
        }).then(function () {
            activeAlertKey = null;
            if (!keepExpanded) {
                hideAlert(false);
            }
            check();
        }).catch(function () {
            if (typeof onFail === 'function') {
                onFail();
            }
        });
    }

    function showAlert(alertData) {
        if (!alertData || !alertData.call_id) {
            hideAlert(false);
            return;
        }

        var items = Array.isArray(alertData.items) && alertData.items.length
            ? alertData.items
            : [alertData];
        var topItem = items[0] || alertData;
        var restItems = items.slice(1);
        var moreCount = Math.max(restItems.length, Math.max(0, (parseInt(alertData.queue_count || items.length, 10) || 1) - 1));
        if (moreCount <= 0) {
            alertExpanded = false;
        }

        var key = [
            items.map(function (it) { return it.call_id; }).join(','),
            moreCount,
            topItem.matched_reason || '',
            topItem.link ? topItem.link.title : '',
            alertExpanded ? 'open' : 'closed'
        ].join('|');
        if (activeAlertKey === key && document.getElementById('call-wrapup-alert')) {
            return;
        }
        activeAlertKey = key;

        var existing = document.getElementById('call-wrapup-alert');
        var prevScrollTop = 0;
        if (existing) {
            var prevList = existing.querySelector('.call-wrapup-alert__list');
            if (prevList) {
                prevScrollTop = prevList.scrollTop || 0;
            }
            existing.remove();
        }

        var isMissed = topItem.outcome_class === 'is-missed';
        var titleText = isMissed ? 'Missed call · Pick up?' : 'Unassigned call · Pick up?';
        var snoozeMin = parseInt(topItem.snooze_minutes || alertData.snooze_minutes || 15, 10) || 15;
        var linkHtml = renderAlertLinkHtml(topItem.link);

        var moreHtml = '';
        if (moreCount > 0) {
            var callsLinkHtml = alertData.calls_url
                ? '<a href="' + escapeHtml(alertData.calls_url) + '" class="call-wrapup-alert__drawer-link">Calls list</a>'
                : '';

            var dismissAllHtml = alertData.dismiss_all_url
                ? '<button type="button" class="call-wrapup-alert__dismiss-all">Dismiss all (' + snoozeMin + 'm)</button>'
                : '';

            moreHtml = ''
                + '<div class="call-wrapup-alert__more-bar' + (alertExpanded ? ' is-open' : '') + '">'
                + '  <button type="button" class="call-wrapup-alert__more' + (alertExpanded ? ' is-open' : '') + '" aria-expanded="' + (alertExpanded ? 'true' : 'false') + '">'
                + '    <span>' + (alertExpanded ? ('Hide +' + moreCount + ' more') : ('+' + moreCount + ' more')) + '</span>'
                + '    <span class="material-icons" aria-hidden="true">' + (alertExpanded ? 'expand_less' : 'expand_more') + '</span>'
                + '  </button>'
                + (alertExpanded
                    ? '<div class="call-wrapup-alert__drawer-tools">' + callsLinkHtml + dismissAllHtml + '</div>'
                    : '<span class="call-wrapup-alert__more-hint">View all</span>')
                + '</div>';
        }

        var drawerHtml = '';
        if (alertExpanded && restItems.length > 0) {
            var rowsHtml = restItems.map(function (it, idx) {
                var rowMissed = it.outcome_class === 'is-missed';
                var rowLink = renderAlertLinkHtml(it.link);
                return ''
                    + '<div class="call-wrapup-alert__item ' + (rowMissed ? 'is-missed' : 'is-normal') + '" data-item-index="' + idx + '">'
                    + '  <div class="call-wrapup-alert__item-info">'
                    + '    <div class="call-wrapup-alert__item-top">'
                    + '      <span class="call-wrapup-alert__item-phone">' + escapeHtml(it.phone || '—') + '</span>'
                    + '      <span class="call-wrapup__pill">' + escapeHtml(it.direction || '') + '</span>'
                    + '      <span class="call-wrapup__pill ' + escapeHtml(it.outcome_class || '') + '">' + escapeHtml(it.outcome || '') + '</span>'
                    + '    </div>'
                    + '    <div class="call-wrapup-alert__item-meta">'
                    + '      <span>' + escapeHtml(it.when || '') + '</span>'
                    + '      <span class="call-wrapup-alert__item-dot">·</span>'
                    + '      <span>' + escapeHtml(it.matched_reason || '') + '</span>'
                    + '    </div>'
                    +      rowLink
                    + '  </div>'
                    + '  <div class="call-wrapup-alert__item-actions">'
                    + '    <button type="button" class="call-wrapup-alert__item-dismiss" data-item-index="' + idx + '" title="Dismiss (' + snoozeMin + 'm)" aria-label="Dismiss call">'
                    + '      <span class="material-icons" aria-hidden="true">close</span>'
                    + '    </button>'
                    + '    <button type="button" class="btn btn--primary call-wrapup-alert__item-pick" data-item-index="' + idx + '">Pick</button>'
                    + '  </div>'
                    + '</div>';
            }).join('');

            drawerHtml = ''
                + '<div class="call-wrapup-alert__drawer">'
                + '  <div class="call-wrapup-alert__list">' + rowsHtml + '</div>'
                + '</div>';
        }

        var card = document.createElement('aside');
        card.id = 'call-wrapup-alert';
        card.className = 'call-wrapup-alert ' + (isMissed ? 'is-missed' : 'is-normal') + (alertExpanded ? ' is-expanded' : '');
        card.setAttribute('role', 'status');
        card.setAttribute('aria-live', 'polite');
        card.innerHTML = ''
            + '<div class="call-wrapup-alert__head">'
            + '  <div class="call-wrapup-alert__title">'
            + '    <span class="material-icons" aria-hidden="true">' + (isMissed ? 'phone_missed' : 'phone_in_talk') + '</span>'
            + '    <strong>' + escapeHtml(titleText) + '</strong>'
            + '  </div>'
            + '  <span class="call-wrapup-alert__reason">' + escapeHtml(topItem.matched_reason || '') + '</span>'
            + '</div>'
            + '<div class="call-wrapup-alert__body">'
            + '  <div class="call-wrapup-alert__main">'
            + '    <span class="call-wrapup-alert__phone">' + escapeHtml(topItem.phone || '—') + '</span>'
            + '    <div class="call-wrapup-alert__pills">'
            + '      <span class="call-wrapup__pill">' + escapeHtml(topItem.direction || '') + '</span>'
            + '      <span class="call-wrapup__pill ' + escapeHtml(topItem.outcome_class || '') + '">' + escapeHtml(topItem.outcome || '') + '</span>'
            + '    </div>'
            + '  </div>'
            + '  <div class="call-wrapup-alert__time">' + escapeHtml(topItem.when || '') + '</div>'
            +    linkHtml
            + '</div>'
            + '<div class="call-wrapup-alert__actions">'
            + '  <button type="button" class="btn call-wrapup__btn-ghost call-wrapup-alert__dismiss">Dismiss (' + snoozeMin + 'm)</button>'
            + '  <button type="button" class="btn btn--primary call-wrapup-alert__pick">'
            + '    <span class="material-icons" aria-hidden="true">call_received</span>'
            + '    Pick &amp; finish'
            + '  </button>'
            + '</div>'
            + moreHtml
            + drawerHtml;

        document.body.appendChild(card);

        if (prevScrollTop > 0) {
            var nextList = card.querySelector('.call-wrapup-alert__list');
            if (nextList) {
                nextList.scrollTop = prevScrollTop;
            }
        }

        var moreBar = card.querySelector('.call-wrapup-alert__more-bar');
        var moreBtn = card.querySelector('.call-wrapup-alert__more');
        if (moreBar && moreBtn) {
            moreBar.addEventListener('click', function (event) {
                if (event.target.closest('a, .call-wrapup-alert__dismiss-all')) {
                    return;
                }
                alertExpanded = !alertExpanded;
                showAlert(alertData);
            });
        }

        var pickBtn = card.querySelector('.call-wrapup-alert__pick');
        var dismissBtn = card.querySelector('.call-wrapup-alert__dismiss');

        if (pickBtn) {
            pickBtn.addEventListener('click', function () {
                if (pickBtn.disabled) return;
                pickBtn.disabled = true;
                if (dismissBtn) dismissBtn.disabled = true;
                pickAlertCall(topItem, function () {
                    pickBtn.disabled = false;
                    if (dismissBtn) dismissBtn.disabled = false;
                });
            });
        }

        if (dismissBtn) {
            dismissBtn.addEventListener('click', function () {
                if (dismissBtn.disabled) return;
                dismissBtn.disabled = true;
                if (pickBtn) pickBtn.disabled = true;
                dismissAlertCall(topItem, alertExpanded, function () {
                    dismissBtn.disabled = false;
                    if (pickBtn) pickBtn.disabled = false;
                });
            });
        }

        card.querySelectorAll('.call-wrapup-alert__item-pick').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var idx = parseInt(btn.getAttribute('data-item-index') || '-1', 10);
                var target = restItems[idx];
                if (!target || btn.disabled) return;
                btn.disabled = true;
                pickAlertCall(target, function () {
                    btn.disabled = false;
                });
            });
        });

        card.querySelectorAll('.call-wrapup-alert__item-dismiss').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var idx = parseInt(btn.getAttribute('data-item-index') || '-1', 10);
                var target = restItems[idx];
                if (!target || btn.disabled) return;
                btn.disabled = true;
                dismissAlertCall(target, true, function () {
                    btn.disabled = false;
                });
            });
        });

        var dismissAllBtn = card.querySelector('.call-wrapup-alert__dismiss-all');
        if (dismissAllBtn && alertData.dismiss_all_url) {
            dismissAllBtn.addEventListener('click', function () {
                if (dismissAllBtn.disabled) return;
                dismissAllBtn.disabled = true;
                var allIds = items.map(function (it) { return it.call_id; }).filter(Boolean);

                fetch(alertData.dismiss_all_url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken()
                    },
                    body: JSON.stringify({ call_ids: allIds }),
                    credentials: 'same-origin'
                }).then(function () {
                    hideAlert(false);
                    check();
                }).catch(function () {
                    dismissAllBtn.disabled = false;
                });
            });
        }
    }

    function check() {
        fetch(pendingUrl, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            if (!response.ok) {
                return null;
            }
            return response.json();
        }).then(function (data) {
            if (!data) {
                return;
            }
            if (data.pending && (data.modal_url || data.url)) {
                hideAlert();
                openedManually = false;
                loadModal(data.modal_url || data.url, data.call_id);
                return;
            }
            if (!openedManually || openIsLocked) {
                hideModal();
            }
            if (data.alert && data.alert.call_id) {
                showAlert(data.alert);
            } else {
                hideAlert();
            }
        }).catch(function () {});
    }

    check();
    window.setInterval(check, 8000);
    document.addEventListener('turbo:load', check);
    document.addEventListener('turbo:frame-load', check);
})();
