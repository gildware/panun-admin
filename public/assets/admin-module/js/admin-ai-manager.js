(function () {
    if (window.aiManagerReady) return;
    window.aiManagerReady = true;

    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    var focusPlan = {
        next_followup_at: { edit: '.lead-card-date .lead-card-edit-btn', field: '[name="next_followup_at"]' },
        handled_by: { edit: '#lead-assignee-edit-btn', field: '#lead-assignee-select' },
        remarks: { edit: '.lead-card-remarks .lead-card-edit-btn', field: '.lead-card-remarks [name="remarks"]' },
        zone_id: { modal: '#leadCustomerModal', field: '#lead-zone-select' },
        area_id: { modal: '#leadCustomerModal', field: '#lead-area-select' },
        service_category: { modal: '#leadCustomerModal', field: '#lead-category-select' },
        service_subcategory: { modal: '#leadCustomerModal', field: '#lead-subcategory-select' },
        estimated_service_at: { modal: '#leadCustomerModal', field: '[name="estimated_service_at"]' },
        service_description: { modal: '#leadCustomerModal', field: '[name="service_description"]' },
        start_hunting: { field: '#lead-hunting-start-form button[type="submit"], .lead-hunting-alert' },
        add_followup: { click: '[data-bs-target="#addFollowupModal"]', field: '#followup-at-input, #next-followup-input' },
        create_booking: { field: '[data-workflow-action="lead.create_booking"]' },
        booking_status: { field: '#booking-status-overview-actions, .booking-header__status-actions' },
        booking_followup: { click: '[data-booking-take-followup], [data-bs-target="#takeFollowupModal"]', field: '.booking-followup-alert, [data-booking-take-followup], a[href*="web_page=followups"]' },
        provider_approve: { field: '.approval_provider, [data-ai-focus="provider_approve"]' },
        callback: { field: '[data-ai-focus="callback"]' },
        link_call: { field: '[data-ai-focus="link_call"]' }
    };

    function visibleFocusTarget(el) {
        if (!el) return el;
        if (el.classList.contains('select2-hidden-accessible')) {
            var next = el.nextElementSibling;
            if (next && next.classList.contains('select2')) {
                return next.querySelector('.select2-selection') || next;
            }
            var container = el.parentElement && el.parentElement.querySelector('.select2-container');
            if (container) return container.querySelector('.select2-selection') || container;
        }
        return el;
    }

    function highlight(el) {
        if (!el) return;
        var target = visibleFocusTarget(el);
        document.querySelectorAll('.ai-focus-highlight').forEach(function (node) {
            node.classList.remove('ai-focus-highlight');
        });
        target.classList.add('ai-focus-highlight');
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (typeof el.focus === 'function') {
            try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
        }
        setTimeout(function () { target.classList.remove('ai-focus-highlight'); }, 4000);
    }

    function fieldShown(el) {
        if (!el || !el.getBoundingClientRect) return false;
        var target = visibleFocusTarget(el);
        var rect = target.getBoundingClientRect();
        if (rect.width < 4 || rect.height < 4) return false;
        var style = window.getComputedStyle(target);
        return style.display !== 'none' && style.visibility !== 'hidden';
    }

    function findField(selector) {
        if (!selector) return null;
        var parts = String(selector).split(',');
        var fallback = null;
        for (var i = 0; i < parts.length; i++) {
            var nodes = document.querySelectorAll(parts[i].trim());
            for (var n = 0; n < nodes.length; n++) {
                if (!fallback) fallback = nodes[n];
                if (fieldShown(nodes[n])) return nodes[n];
            }
        }
        return fallback;
    }

    function focusField(focus, plan) {
        return findField(plan.field)
            || document.querySelector('[data-ai-focus="' + focus + '"]')
            || document.getElementById(focus)
            || document.querySelector('[name="' + focus + '"]');
    }

    function applyFocus(focus) {
        focus = String(focus || '').trim();
        if (!focus) return null;
        var plan = focusPlan[focus] || {};
        var guideOpen = !!document.getElementById('ai-manager-fix-guide');
        if (!guideOpen && plan.edit) {
            var editBtn = document.querySelector(plan.edit);
            if (editBtn) editBtn.click();
        }
        if (!guideOpen && plan.modal && window.bootstrap) {
            var modalEl = document.querySelector(plan.modal);
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
        var field = focusField(focus, plan);
        if (!guideOpen && plan.click && !fieldShown(field)) {
            var clickEl = document.querySelector(plan.click);
            if (clickEl) clickEl.click();
            field = focusField(focus, plan);
        }
        if (!guideOpen && (plan.modal || plan.click || plan.edit)) {
            setTimeout(function () { highlight(focusField(focus, plan) || field); }, 280);
        }
        if (!guideOpen || fieldShown(field)) {
            highlight(field);
        }
        return visibleFocusTarget(fieldShown(field) ? field : (focusField(focus, plan) || field));
    }

    function currentFocus() {
        try {
            return new URL(location.href).searchParams.get('focus') || '';
        } catch (e) {
            return '';
        }
    }

    function runFocus() {
        var focus = currentFocus();
        if (focus) applyFocus(focus);
    }

    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('[data-ai-guide-toggle]');
        if (!toggle) return;
        var guide = toggle.closest('.ai-fix-guide');
        if (!guide) return;
        var collapsed = guide.classList.toggle('is-collapsed');
        toggle.textContent = collapsed ? 'Show' : 'Hide';
    });

    document.addEventListener('click', function (event) {
        var link = event.target.closest('.ai-fix-link');
        if (!link) return;
        var href = link.getAttribute('href') || '';
        var focus = link.getAttribute('data-ai-fix') || '';
        try {
            var target = new URL(href, location.origin);
            if (target.pathname === location.pathname && focus) {
                event.preventDefault();
                applyFocus(focus);
            }
        } catch (e) {}
    });

    function ensureDismissModal() {
        var existing = document.getElementById('ai-dismiss-modal');
        if (existing) return existing;

        var wrap = document.createElement('div');
        wrap.innerHTML = ''
            + '<div class="modal fade ai-dismiss-modal" id="ai-dismiss-modal" tabindex="-1" aria-labelledby="aiDismissModalLabel" aria-hidden="true">'
            + '  <div class="modal-dialog modal-dialog-centered">'
            + '    <div class="modal-content">'
            + '      <div class="modal-header">'
            + '        <h5 class="modal-title" id="aiDismissModalLabel">Dismiss this issue</h5>'
            + '        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>'
            + '      </div>'
            + '      <div class="modal-body">'
            + '        <label class="form-label" for="ai-dismiss-reason">Why dismiss this issue?</label>'
            + '        <textarea id="ai-dismiss-reason" class="form-control" rows="3" maxlength="500" placeholder="Add a short reason"></textarea>'
            + '        <p class="ai-dismiss-modal__error" id="ai-dismiss-error">Write at least 3 characters.</p>'
            + '      </div>'
            + '      <div class="modal-footer">'
            + '        <button type="button" class="ai-btn ai-btn--ghost" data-bs-dismiss="modal">Cancel</button>'
            + '        <button type="button" class="ai-btn ai-btn--primary" id="ai-dismiss-confirm">Dismiss</button>'
            + '      </div>'
            + '    </div>'
            + '  </div>'
            + '</div>';
        document.body.appendChild(wrap.firstElementChild);
        return document.getElementById('ai-dismiss-modal');
    }

    function askDismissReason() {
        return new Promise(function (resolve) {
            var modalEl = ensureDismissModal();
            var reasonEl = document.getElementById('ai-dismiss-reason');
            var errorEl = document.getElementById('ai-dismiss-error');
            var confirmBtn = document.getElementById('ai-dismiss-confirm');
            var settled = false;

            function finish(value) {
                if (settled) return;
                settled = true;
                resolve(value);
            }

            reasonEl.value = '';
            errorEl.classList.remove('is-visible');

            function onConfirm() {
                var reason = String(reasonEl.value || '').trim();
                if (reason.length < 3) {
                    errorEl.classList.add('is-visible');
                    reasonEl.focus();
                    return;
                }
                finish(reason);
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }
            }

            function onHidden() {
                modalEl.removeEventListener('hidden.bs.modal', onHidden);
                confirmBtn.removeEventListener('click', onConfirm);
                finish(null);
            }

            confirmBtn.addEventListener('click', onConfirm);
            modalEl.addEventListener('hidden.bs.modal', onHidden);

            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                setTimeout(function () { reasonEl.focus(); }, 180);
            } else {
                modalEl.classList.add('show');
                modalEl.style.display = 'block';
                reasonEl.focus();
            }
        });
    }

    window.aiManagerAskDismissReason = askDismissReason;

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('.ai-dismiss-form');
        if (!form) return;
        if (form.dataset.aiDismissReady === '1') {
            form.dataset.aiDismissReady = '';
            return;
        }
        event.preventDefault();
        askDismissReason().then(function (reason) {
            if (!reason) return;
            var input = form.querySelector('[name="reason"]');
            if (input) input.value = reason;
            form.dataset.aiDismissReady = '1';
            form.submit();
        });
    });

    window.aiManagerApplyFocus = applyFocus;
    document.addEventListener('turbo:load', runFocus);
    document.addEventListener('turbo:frame-load', runFocus);
    document.addEventListener('admin:page-loaded', runFocus);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runFocus);
    } else {
        runFocus();
    }
})();
