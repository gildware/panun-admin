(function () {
    'use strict';

    if (window.__pkAiImproviseBound) {
        return;
    }
    window.__pkAiImproviseBound = true;

    var scriptEl = document.currentScript || document.querySelector('script[data-ai-improvise-url]');
    var globalEndpointUrl = (scriptEl && scriptEl.getAttribute('data-ai-improvise-url'))
        || '/admin/ai/improvise-text';

    var undoHistory = new WeakMap();
    var controlToTarget = new WeakMap();

    var EXCLUDED_IDS = {
        'ai-assist-input': true,
        'biz-ai-input': true,
        'wa-play-input': true,
        'coordinates': true
    };

    var EXCLUDED_NAME_OR_ID_RE = /(^|_|-)(coordinates|polygon|firebase|service_file|service_account|private_key|api_key|secret_key|webhook|allowed_policy|forbidden_policy|system_prompt|assistant_persona|prompt_addendum|tools_description|scenario_prompts|json|script|header_code|footer_code|meta_pixel|gtm|iframe|embed)(_|-|$)/i;
    var TRANSFER_CLASS_RE = /^(m[bty]-(?:0|1|2|3|4|5|auto|30)|flex-grow-1)$/;

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function notify(type, message) {
        if (!message) {
            return;
        }
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message, '', { CloseButton: true, ProgressBar: true });
            return;
        }
        if (type === 'error' || type === 'warning') {
            if (typeof window.adminAlert === 'function') {
                window.adminAlert(message);
            }
        }
    }

    function stripInvisibles(value) {
        return String(value || '')
            .replace(/[\u200b\u200c\u200d\u2060\ufeff]/g, '')
            .replace(/\u00a0/g, ' ');
    }

    function resolveTarget(triggerEl) {
        if (!triggerEl) {
            return null;
        }
        var control = triggerEl.closest('[data-ai-improvise-control]');
        if (control && controlToTarget.has(control)) {
            return controlToTarget.get(control);
        }

        var selector = triggerEl.getAttribute('data-ai-improvise-target') || '';
        if (selector) {
            var scope = triggerEl.closest('.ai-improvise-field, form, .staff-chat-compose-wrap, .modal-content, .card, section');
            if (scope) {
                var scoped = scope.querySelector(selector);
                if (scoped) {
                    return scoped;
                }
            }
            var globalMatch = document.querySelector(selector);
            if (globalMatch) {
                return globalMatch;
            }
        }

        var field = triggerEl.closest('.ai-improvise-field');
        if (field) {
            return field.querySelector('textarea:not(.staff-chat-compose-backing)') || field.querySelector('textarea');
        }
        return null;
    }

    function findEditableFor(target) {
        if (!target) {
            return null;
        }
        var editor = target.closest('.staff-chat-compose-editor');
        return editor ? editor.querySelector('.staff-chat-compose-editable') : null;
    }

    function readTargetValue(target) {
        if (!target) {
            return '';
        }
        var editable = findEditableFor(target);
        if (editable) {
            if (typeof window.syncStaffChatComposeFromEditable === 'function') {
                window.syncStaffChatComposeFromEditable(target, editable);
            }
            var fromEditable = '';
            if (typeof window.serializeStaffChatEditable === 'function') {
                fromEditable = stripInvisibles(window.serializeStaffChatEditable(editable));
            }
            if (fromEditable.trim() === '') {
                fromEditable = stripInvisibles(editable.innerText || editable.textContent || '');
            }
            if (fromEditable.trim() !== '') {
                return fromEditable;
            }
        }
        return stripInvisibles(target.value || '');
    }

    function writeTargetValue(target, value) {
        if (!target) {
            return;
        }
        var finalValue = value;
        if (typeof target.maxLength === 'number' && target.maxLength > 0 && finalValue.length > target.maxLength) {
            finalValue = finalValue.slice(0, target.maxLength).trimEnd();
        }
        target.value = finalValue;
        if (typeof window.syncStaffChatComposeHighlight === 'function') {
            window.syncStaffChatComposeHighlight(target);
        } else {
            var editable = findEditableFor(target);
            if (editable) {
                editable.textContent = finalValue;
            }
        }
        target.dispatchEvent(new Event('input', { bubbles: true }));
        target.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function focusTarget(target) {
        if (!target) {
            return;
        }
        var editable = findEditableFor(target);
        if (editable && typeof editable.focus === 'function') {
            editable.focus();
            return;
        }
        if (typeof target.focus === 'function') {
            target.focus();
        }
    }

    function collectPreserveTokens(text) {
        var tokens = [];
        var seen = Object.create(null);
        var registry = Array.isArray(window.staffChatTagRegistry) ? window.staffChatTagRegistry : [];
        for (var i = 0; i < registry.length; i++) {
            var entry = registry[i];
            if (!entry || typeof entry.display !== 'string') {
                continue;
            }
            var display = entry.display.trim();
            if (display && !seen[display] && text.indexOf(display) !== -1) {
                seen[display] = true;
                tokens.push(display);
                if (tokens.length >= 30) {
                    break;
                }
            }
        }
        return tokens;
    }

    function setLoading(btn, target, loading) {
        var labelEl = btn.querySelector('.ai-improvise-btn__label');
        var defaultLabel = btn.getAttribute('data-label-default') || 'Improvise with AI';
        var loadingLabel = btn.getAttribute('data-label-loading') || 'Improving...';

        btn.disabled = loading;
        btn.classList.toggle('is-loading', loading);
        btn.setAttribute('aria-busy', loading ? 'true' : 'false');
        if (labelEl) {
            labelEl.textContent = loading ? loadingLabel : defaultLabel;
        }

        var visibleEl = findEditableFor(target) || target;
        if (visibleEl) {
            visibleEl.classList.toggle('ai-improvise-target--busy', loading);
        }
    }

    function flashTarget(target) {
        var visibleEl = findEditableFor(target) || target;
        if (!visibleEl) {
            return;
        }
        visibleEl.classList.add('ai-improvise-target--flash');
        window.setTimeout(function () {
            visibleEl.classList.remove('ai-improvise-target--flash');
        }, 900);
    }

    function undoButtonFor(btn) {
        var control = btn ? btn.closest('[data-ai-improvise-control]') : null;
        return control ? control.querySelector('[data-ai-improvise-undo]') : null;
    }

    function hideUndoForControl(control) {
        if (!control) {
            return;
        }
        var undoBtn = control.querySelector('[data-ai-improvise-undo]');
        if (undoBtn) {
            undoBtn.classList.add('d-none');
        }
    }

    function hideAllUndoIn(container) {
        if (!container || typeof container.querySelectorAll !== 'function') {
            return;
        }
        var controls = container.querySelectorAll('[data-ai-improvise-control]');
        for (var i = 0; i < controls.length; i++) {
            hideUndoForControl(controls[i]);
        }
    }

    function inferContext(el) {
        var explicit = el.getAttribute('data-ai-improvise-context');
        if (explicit) {
            return explicit;
        }
        var haystack = [
            el.id || '',
            el.name || '',
            el.className || '',
            el.getAttribute('placeholder') || '',
            window.location ? window.location.pathname : ''
        ].join(' ').toLowerCase();

        if (haystack.indexOf('wrapup') !== -1 || haystack.indexOf('wrap-up') !== -1) {
            return 'call_wrapup';
        }
        if (
            haystack.indexOf('wa-reply') !== -1
            || haystack.indexOf('wa-chat') !== -1
            || haystack.indexOf('wa-message') !== -1
            || haystack.indexOf('waconv') !== -1
            || haystack.indexOf('whatsapp') !== -1
            || haystack.indexOf('push-notification') !== -1
            || haystack.indexOf('remind-message') !== -1
            || haystack.indexOf('message_body') !== -1
        ) {
            return 'customer_message';
        }
        if (haystack.indexOf('followup') !== -1 || haystack.indexOf('follow_up') !== -1 || haystack.indexOf('follow-up') !== -1) {
            return 'followup_remarks';
        }
        if (haystack.indexOf('mcl-') !== -1 || haystack.indexOf('call-contact') !== -1 || haystack.indexOf('/calls') !== -1) {
            return 'call_description';
        }
        if (haystack.indexOf('comment') !== -1) {
            return 'comment';
        }
        if (haystack.indexOf('ticket') !== -1 || haystack.indexOf('task-board') !== -1) {
            return 'task_description';
        }
        if (
            haystack.indexOf('timesheet') !== -1
            || haystack.indexOf('ts-desc') !== -1
            || haystack.indexOf('pk-gap-note') !== -1
            || haystack.indexOf('staff-activity') !== -1
            || haystack.indexOf('leave') !== -1
            || haystack.indexOf('decision_note') !== -1
        ) {
            return 'hr_note';
        }
        if (
            haystack.indexOf('booking') !== -1
            || haystack.indexOf('reopen') !== -1
            || haystack.indexOf('settlement') !== -1
            || haystack.indexOf('complaint_notes') !== -1
            || haystack.indexOf('visit_remarks') !== -1
            || haystack.indexOf('visit-extra') !== -1
        ) {
            return 'booking_description';
        }
        if (haystack.indexOf('lead') !== -1 || haystack.indexOf('outbound') !== -1 || haystack.indexOf('hunting') !== -1) {
            return 'lead_description';
        }
        return 'general';
    }

    function shouldEnhanceTextarea(el) {
        if (!el || el.tagName !== 'TEXTAREA') {
            return false;
        }
        if (el.dataset.aiImproviseAttached === '1') {
            return false;
        }
        var parent = el.parentElement;
        if (!parent || parent === document.body) {
            return false;
        }
        if (el.closest('.ai-improvise-field, .staff-chat-compose-editor, .select2-container, .select2, [data-no-ai-improvise], #ai-assist-panel, .ai-assist-panel')) {
            return false;
        }
        if (el.hasAttribute('data-no-ai-improvise')) {
            return false;
        }
        if (
            el.hidden
            || el.classList.contains('d-none')
            || el.classList.contains('select2-search__field')
            || el.classList.contains('staff-chat-compose-backing')
            || el.classList.contains('staff-chat-message-input')
            || el.classList.contains('staff-chat-compose-input')
            || (el.style && el.style.display === 'none')
        ) {
            return false;
        }
        if (
            el.classList.contains('ckeditor')
            || el.classList.contains('tinymce')
            || el.classList.contains('summernote')
            || el.classList.contains('trn-editor')
            || el.classList.contains('font-monospace')
            || el.classList.contains('code-editor')
        ) {
            return false;
        }
        if (parent.querySelector('.ck-editor, .tox-tinymce, .note-editor, .CodeMirror')) {
            return false;
        }
        if (el.id && EXCLUDED_IDS[el.id]) {
            return false;
        }
        var idAndName = (el.id || '') + ' ' + (el.name || '');
        if (idAndName.trim() !== '' && EXCLUDED_NAME_OR_ID_RE.test(idAndName)) {
            return false;
        }
        return true;
    }

    function isInlineTextarea(el) {
        if (el.classList.contains('rounded-pill')) {
            return true;
        }
        if (el.id === 'wa-reply-body') {
            return true;
        }
        return false;
    }

    function buildControl(el, context, inlineMode) {
        var control = document.createElement('span');
        control.className = 'ai-improvise-control ai-improvise-control--inside';
        control.setAttribute('data-ai-improvise-control', '');

        var undoBtn = document.createElement('button');
        undoBtn.type = 'button';
        undoBtn.className = 'ai-improvise-undo-btn d-none';
        undoBtn.setAttribute('data-ai-improvise-undo', '');
        undoBtn.title = 'Restore original text';
        undoBtn.innerHTML = '<span class="material-icons" aria-hidden="true">undo</span><span>Undo</span>';

        var defaultLabel = inlineMode ? 'AI' : 'Improvise with AI';
        var loadingLabel = inlineMode ? '...' : 'Improving...';

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ai-improvise-btn';
        btn.setAttribute('data-ai-improvise-btn', '');
        btn.setAttribute('data-ai-improvise-context', context);
        btn.setAttribute('data-ai-improvise-url', globalEndpointUrl);
        btn.setAttribute('data-label-default', defaultLabel);
        btn.setAttribute('data-label-loading', loadingLabel);
        btn.title = 'Fix spelling, grammar, and formatting with AI';
        btn.innerHTML =
            '<span class="material-icons ai-improvise-btn__icon" aria-hidden="true">auto_awesome</span>'
            + '<span class="ai-improvise-btn__spinner spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
            + '<span class="ai-improvise-btn__label">' + defaultLabel + '</span>';

        control.appendChild(undoBtn);
        control.appendChild(btn);
        controlToTarget.set(control, el);
        return control;
    }

    function enhanceTextarea(el) {
        if (!shouldEnhanceTextarea(el)) {
            return;
        }
        el.dataset.aiImproviseAttached = '1';

        var parent = el.parentElement;
        var inlineMode = isInlineTextarea(el);
        var context = inferContext(el);
        var control = buildControl(el, context, inlineMode);

        if (parent.classList.contains('form-floating')) {
            parent.classList.add('ai-improvise-field');
            if (inlineMode) {
                parent.classList.add('ai-improvise-field--inline');
            }
            parent.appendChild(control);
            return;
        }

        var wrapperTag = parent.tagName === 'LABEL' ? 'span' : 'div';
        var wrapper = document.createElement(wrapperTag);
        wrapper.className = 'ai-improvise-field' + (inlineMode ? ' ai-improvise-field--inline' : '');

        var classesToMove = [];
        for (var i = 0; i < el.classList.length; i++) {
            var cls = el.classList[i];
            if (TRANSFER_CLASS_RE.test(cls)) {
                classesToMove.push(cls);
            }
        }
        for (var j = 0; j < classesToMove.length; j++) {
            el.classList.remove(classesToMove[j]);
            wrapper.classList.add(classesToMove[j]);
        }

        parent.insertBefore(wrapper, el);
        wrapper.appendChild(el);
        wrapper.appendChild(control);
    }

    function scanAndEnhance(root) {
        var container = root && typeof root.querySelectorAll === 'function' ? root : document;
        if (root && root.tagName === 'TEXTAREA') {
            enhanceTextarea(root);
            return;
        }
        var textareas = container.querySelectorAll('textarea');
        for (var i = 0; i < textareas.length; i++) {
            enhanceTextarea(textareas[i]);
        }
    }

    function handleImproviseClick(btn) {
        if (btn.disabled || btn.classList.contains('is-loading')) {
            return;
        }

        var target = resolveTarget(btn);
        if (!target) {
            return;
        }

        var rawText = readTargetValue(target);
        var trimmed = rawText.trim();
        if (trimmed.length < 2) {
            notify('info', 'Please write some text first to improvise with AI.');
            focusTarget(target);
            return;
        }

        var url = btn.getAttribute('data-ai-improvise-url')
            || document.body.getAttribute('data-ai-improvise-url')
            || globalEndpointUrl
            || '';
        if (!url) {
            notify('error', 'AI improvise endpoint is unavailable.');
            return;
        }

        var context = btn.getAttribute('data-ai-improvise-context') || 'general';
        var preserveTokens = collectPreserveTokens(rawText);

        setLoading(btn, target, true);

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                text: rawText,
                context: context,
                preserve_tokens: preserveTokens
            })
        })
            .then(function (response) {
                return response.json().catch(function () {
                    return {};
                }).then(function (data) {
                    return { ok: response.ok, status: response.status, data: data };
                });
            })
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.ok) {
                    var msg = (res.data && res.data.message)
                        || (res.data && res.data.errors && res.data.errors.text && res.data.errors.text[0])
                        || 'Could not improvise text right now. Please try again.';
                    notify('error', msg);
                    return;
                }

                var improved = String(res.data.improved_text || '').trim();
                if (!improved) {
                    notify('error', 'AI returned an empty suggestion. Please try again.');
                    return;
                }

                undoHistory.set(target, rawText);
                writeTargetValue(target, improved);
                flashTarget(target);
                focusTarget(target);

                var undoBtn = undoButtonFor(btn);
                if (undoBtn) {
                    undoBtn.classList.remove('d-none');
                }

                if (res.data.changed === false) {
                    notify('info', 'Your text already looks clear and well-written.');
                } else {
                    notify('success', 'Text improvised with AI. Click Undo to restore original.');
                }
            })
            .catch(function () {
                notify('error', 'Network error while contacting AI. Please try again.');
            })
            .finally(function () {
                setLoading(btn, target, false);
            });
    }

    function handleUndoClick(undoBtn) {
        var target = resolveTarget(undoBtn);
        if (!target || !undoHistory.has(target)) {
            undoBtn.classList.add('d-none');
            return;
        }
        var previous = undoHistory.get(target);
        undoHistory.delete(target);
        writeTargetValue(target, previous);
        focusTarget(target);
        undoBtn.classList.add('d-none');
        notify('info', 'Original text restored.');
    }

    document.addEventListener('click', function (event) {
        var improviseBtn = event.target.closest('[data-ai-improvise-btn]');
        if (improviseBtn) {
            event.preventDefault();
            event.stopPropagation();
            handleImproviseClick(improviseBtn);
            return;
        }

        var undoBtn = event.target.closest('[data-ai-improvise-undo]');
        if (undoBtn) {
            event.preventDefault();
            event.stopPropagation();
            handleUndoClick(undoBtn);
            return;
        }

        if (event.target.closest('#btnAddComment')) {
            var wrap = event.target.closest('.ticket-comment-compose, .staff-chat-compose-wrap');
            hideAllUndoIn(wrap || document);
        }
    });

    document.addEventListener('submit', function (event) {
        hideAllUndoIn(event.target);
    }, true);

    document.addEventListener('hidden.bs.modal', function (event) {
        hideAllUndoIn(event.target);
    });

    document.addEventListener('shown.bs.modal', function (event) {
        scanAndEnhance(event.target);
    });

    document.addEventListener('shown.bs.tab', function (event) {
        scanAndEnhance(document);
    });

    document.addEventListener('input', function (event) {
        var el = event.target;
        if (!el || (el.tagName !== 'TEXTAREA' && el.tagName !== 'INPUT')) {
            return;
        }
        if (stripInvisibles(el.value || '').trim() === '' && undoHistory.has(el)) {
            undoHistory.delete(el);
            var scope = el.closest('.ai-improvise-field, form, .staff-chat-compose-wrap, .modal-content');
            hideAllUndoIn(scope);
        }
    });

    var pendingRoots = [];
    var scanRafId = null;

    function scheduleScan(node) {
        pendingRoots.push(node);
        if (scanRafId !== null) {
            return;
        }
        scanRafId = window.requestAnimationFrame(function () {
            scanRafId = null;
            var batch = pendingRoots.splice(0, pendingRoots.length);
            for (var i = 0; i < batch.length; i++) {
                if (batch[i] && batch[i].isConnected) {
                    scanAndEnhance(batch[i]);
                }
            }
        });
    }

    function bootAutoEnhance() {
        scanAndEnhance(document);

        if (typeof MutationObserver === 'function' && document.body && !window.__pkAiImproviseObserver) {
            var observer = new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    var added = mutations[i].addedNodes;
                    for (var j = 0; j < added.length; j++) {
                        var node = added[j];
                        if (!node || node.nodeType !== 1) {
                            continue;
                        }
                        if (node.tagName === 'TEXTAREA') {
                            if (node.dataset.aiImproviseAttached !== '1') {
                                scheduleScan(node);
                            }
                        } else if (node.querySelector && node.querySelector('textarea:not([data-ai-improvise-attached="1"])')) {
                            scheduleScan(node);
                        }
                    }
                }
            });
            observer.observe(document.body, { childList: true, subtree: true });
            window.__pkAiImproviseObserver = observer;
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootAutoEnhance);
    } else {
        bootAutoEnhance();
    }

    document.addEventListener('turbo:load', function () {
        scanAndEnhance(document);
    });

    document.addEventListener('turbo:frame-load', function (event) {
        scanAndEnhance(event.target || document);
    });

    window.pkAiImproviseScan = scanAndEnhance;
})();
