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
        if (plan.edit) {
            var editBtn = document.querySelector(plan.edit);
            if (editBtn) editBtn.click();
        }
        if (plan.modal && window.bootstrap) {
            var modalEl = document.querySelector(plan.modal);
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
        var field = focusField(focus, plan);
        if (plan.click && !fieldShown(field)) {
            var clickEl = document.querySelector(plan.click);
            if (clickEl) clickEl.click();
            field = focusField(focus, plan);
        }
        if (plan.modal || plan.click || plan.edit) {
            setTimeout(function () { highlight(focusField(focus, plan) || field); }, 280);
        }
        highlight(field);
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

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('.ai-dismiss-form');
        if (!form) return;
        var reason = window.prompt('Why dismiss this issue?');
        if (reason === null || String(reason).trim().length < 3) {
            event.preventDefault();
            return;
        }
        var input = form.querySelector('[name="reason"]');
        if (input) input.value = String(reason).trim();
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
