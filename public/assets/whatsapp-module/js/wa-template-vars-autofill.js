(function () {
    'use strict';

    if (window.WaTemplateVarsHelper) {
        return;
    }

    var ALIAS_TO_CANONICAL = {
        customer_name: 'customer_name',
        user_name: 'customer_name',
        client_name: 'customer_name',
        first_name: 'customer_name',
        name: 'customer_name',

        customer_full_name: 'customer_full_name',
        full_name: 'customer_full_name',

        customer_phone: 'customer_phone',
        user_phone: 'customer_phone',
        phone: 'customer_phone',
        mobile: 'customer_phone',
        mobile_number: 'customer_phone',

        customer_email: 'customer_email',
        email: 'customer_email',

        customer_address: 'customer_address',
        service_address: 'customer_address',
        address: 'customer_address',
        location: 'customer_address',
        area: 'customer_address',

        booking_id: 'booking_id',
        booking_no: 'booking_id',
        booking_number: 'booking_id',
        order_id: 'booking_id',
        reference_id: 'booking_id',

        service_name: 'service_name',
        service: 'service_name',
        service_type: 'service_name',

        service_category: 'service_category',
        category: 'service_category',
        category_name: 'service_category',

        service_subcategory: 'service_subcategory',
        subcategory: 'service_subcategory',
        subcategory_name: 'service_subcategory',

        booking_datetime: 'booking_datetime',
        service_schedule: 'booking_datetime',
        schedule_datetime: 'booking_datetime',
        scheduled_at: 'booking_datetime',
        appointment_time: 'booking_datetime',
        visit_time: 'booking_datetime',
        service_date: 'booking_datetime',

        booking_status: 'booking_status',
        status: 'booking_status',

        total_bill: 'total_bill',
        booking_final_amount: 'total_bill',
        total_amount: 'total_bill',
        bill_amount: 'total_bill',

        amount_paid: 'amount_paid',
        paid_amount: 'amount_paid',

        due_amount: 'due_amount',
        balance_due: 'due_amount',
        pending_amount: 'due_amount',
        booking_customer_still_due: 'due_amount',
        customer_pending_balance: 'due_amount',

        provider_name: 'provider_name',
        technician_name: 'provider_name',
        partner_name: 'provider_name',

        provider_phone: 'provider_phone',
        technician_phone: 'provider_phone',
        partner_phone: 'provider_phone',

        serviceman_name: 'serviceman_name',
        serviceman_phone: 'serviceman_phone',

        lead_id: 'lead_id',
        lead_status: 'lead_status',

        preferred_datetime: 'preferred_datetime',
        preferred_time: 'preferred_datetime',
        estimated_service_at: 'preferred_datetime',

        callback_time: 'callback_time',
        followup_time: 'callback_time',
        follow_up_time: 'callback_time',
        next_followup: 'callback_time',
        next_followup_at: 'callback_time',

        agent_name: 'agent_name',
        staff_name: 'agent_name',
        executive_name: 'agent_name'
    };

    var DEFAULT_LABELS = {
        customer_name: 'First Name',
        customer_full_name: 'Full Name',
        customer_phone: 'Phone',
        customer_address: 'Address / Area',
        customer_email: 'Email',
        booking_id: 'Booking ID',
        service_name: 'Service',
        service_category: 'Category',
        service_subcategory: 'Sub-category',
        service_description: 'Service Details',
        booking_datetime: 'Booking Schedule',
        booking_status: 'Booking Status',
        total_bill: 'Total Bill',
        amount_paid: 'Amount Paid',
        due_amount: 'Due Amount',
        provider_name: 'Provider Name',
        provider_phone: 'Provider Phone',
        serviceman_name: 'Serviceman Name',
        serviceman_phone: 'Serviceman Phone',
        lead_id: 'Lead ID',
        lead_status: 'Lead Status',
        preferred_datetime: 'Preferred Date & Time',
        callback_time: 'Next Follow-up',
        agent_name: 'Agent Name'
    };

    var BOOKING_FIELD_ORDER = [
        'booking_id',
        'customer_name',
        'customer_full_name',
        'customer_phone',
        'service_name',
        'service_category',
        'service_subcategory',
        'service_description',
        'booking_datetime',
        'booking_status',
        'due_amount',
        'total_bill',
        'amount_paid',
        'customer_address',
        'provider_name',
        'provider_phone',
        'serviceman_name',
        'serviceman_phone',
        'callback_time'
    ];

    var LEAD_FIELD_ORDER = [
        'customer_name',
        'customer_full_name',
        'service_name',
        'service_category',
        'service_subcategory',
        'service_description',
        'customer_address',
        'preferred_datetime',
        'callback_time',
        'lead_status',
        'lead_id'
    ];

    var PROFILE_FIELD_ORDER = [
        'customer_name',
        'customer_full_name',
        'customer_phone',
        'customer_address',
        'customer_email',
        'service_name',
        'provider_name',
        'provider_phone'
    ];

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function sanitizeValue(val) {
        var s = String(val == null ? '' : val).trim();
        if (!s || s === '—' || s === '-' || /^unknown$/i.test(s)) return '';
        return s.replace(/[\r\n\t]+/g, ' ').replace(/ {2,}/g, ' ').trim();
    }

    function friendlyFirstName(name) {
        var clean = sanitizeValue(name);
        if (!clean || /^\+?\d[\d\s\-()]+$/.test(clean)) return '';
        return clean.split(/\s+/)[0] || '';
    }

    function getActiveBooking(ctx, selection) {
        var bookings = (ctx && Array.isArray(ctx.bookings)) ? ctx.bookings : [];
        if (!bookings.length) return null;
        var targetId = (selection && selection.bookingId) ? String(selection.bookingId) : (ctx.active_booking_id ? String(ctx.active_booking_id) : '');
        if (targetId) {
            for (var i = 0; i < bookings.length; i++) {
                if (String(bookings[i].id) === targetId) return bookings[i];
            }
        }
        return bookings[0];
    }

    function getActiveLead(ctx, selection) {
        var leads = (ctx && Array.isArray(ctx.leads)) ? ctx.leads : [];
        if (!leads.length) return null;
        var targetId = (selection && selection.leadId) ? String(selection.leadId) : (ctx.active_lead_id ? String(ctx.active_lead_id) : '');
        if (targetId) {
            for (var i = 0; i < leads.length; i++) {
                if (String(leads[i].id) === targetId) return leads[i];
            }
        }
        return leads[0];
    }

    function resolveAutoValue(ctx, paramName, indexZeroBased, opts) {
        opts = opts || {};
        var lower = String(paramName || '').trim().toLowerCase();
        var canonical = '';
        if (lower && Object.prototype.hasOwnProperty.call(ALIAS_TO_CANONICAL, lower)) {
            canonical = ALIAS_TO_CANONICAL[lower];
        } else if (!lower && indexZeroBased === 0) {
            canonical = (ctx && ctx.is_provider) ? 'provider_name' : 'customer_name';
        } else {
            return { value: '', source: '', key: '' };
        }

        // Live overrides (e.g. Call Wrap-up's live follow-up input)
        var live = opts.liveOverrides || {};
        if (live[canonical]) {
            var liveVal = sanitizeValue(live[canonical].value != null ? live[canonical].value : live[canonical]);
            if (liveVal) {
                return {
                    value: liveVal,
                    source: (live[canonical].source) ? String(live[canonical].source) : 'Form',
                    key: canonical
                };
            }
        }

        if (canonical === 'agent_name') {
            var ag = sanitizeValue(ctx && ctx.agent_name);
            return ag ? { value: ag, source: 'Staff', key: 'agent_name' } : { value: '', source: '', key: '' };
        }

        var candidateKeys = [canonical];
        if (ctx && ctx.is_provider && canonical === 'customer_name') {
            candidateKeys = ['provider_name', 'customer_name'];
        } else if (canonical === 'callback_time') {
            candidateKeys = ['callback_time', 'preferred_datetime', 'booking_datetime'];
        } else if (canonical === 'booking_datetime') {
            candidateKeys = ['booking_datetime', 'preferred_datetime', 'callback_time'];
        } else if (canonical === 'service_name') {
            candidateKeys = ['service_name', 'service_subcategory', 'service_category', 'service_description'];
        }

        var selection = opts.selection || {};
        var activeBooking = getActiveBooking(ctx, selection);
        var activeLead = getActiveLead(ctx, selection);
        var profile = (ctx && ctx.profile && typeof ctx.profile === 'object') ? ctx.profile : { label: 'Profile', fields: {} };
        var profileFields = (profile.fields && typeof profile.fields === 'object') ? profile.fields : {};

        var sources = [];
        if (canonical === 'customer_name' || canonical === 'customer_full_name' || canonical === 'customer_phone' || canonical === 'customer_email') {
            sources.push({ label: profile.label || 'Profile', fields: profileFields });
            if (activeBooking) sources.push({ label: activeBooking.short_label || activeBooking.label || 'Booking', fields: activeBooking.fields || {} });
            if (activeLead) sources.push({ label: activeLead.short_label || activeLead.label || 'Lead', fields: activeLead.fields || {} });
        } else {
            if (activeBooking) sources.push({ label: activeBooking.short_label || activeBooking.label || 'Booking', fields: activeBooking.fields || {} });
            if (activeLead) sources.push({ label: activeLead.short_label || activeLead.label || 'Lead', fields: activeLead.fields || {} });
            sources.push({ label: profile.label || 'Profile', fields: profileFields });
        }

        // Sibling fallback: if the active lead/booking is blank (e.g. a brand-new Unknown lead),
        // pull known identity/service/address fields from other linked records for the same phone.
        var siblingKeys = {
            customer_name: true,
            customer_full_name: true,
            customer_phone: true,
            customer_email: true,
            customer_address: true,
            service_name: true,
            service_category: true,
            service_subcategory: true,
            provider_name: true,
            provider_phone: true
        };
        if (siblingKeys[canonical] && ctx) {
            var allBookings = Array.isArray(ctx.bookings) ? ctx.bookings : [];
            var activeBId = activeBooking ? String(activeBooking.id) : '';
            for (var bi = 0; bi < allBookings.length; bi++) {
                if (String(allBookings[bi].id) === activeBId) continue;
                sources.push({
                    label: allBookings[bi].short_label || allBookings[bi].label || 'Booking',
                    fields: allBookings[bi].fields || {}
                });
            }
            var allLeads = Array.isArray(ctx.leads) ? ctx.leads : [];
            var activeLId = activeLead ? String(activeLead.id) : '';
            for (var li = 0; li < allLeads.length; li++) {
                if (String(allLeads[li].id) === activeLId) continue;
                sources.push({
                    label: allLeads[li].short_label || allLeads[li].label || 'Lead',
                    fields: allLeads[li].fields || {}
                });
            }
        }

        // Fallbacks when async context hasn't loaded yet
        if (opts.fallback) {
            var fbFields = {};
            if (opts.fallback.contactName) {
                var fn = friendlyFirstName(opts.fallback.contactName);
                if (fn) fbFields.customer_name = fn;
                fbFields.customer_full_name = sanitizeValue(opts.fallback.contactName);
            }
            if (opts.fallback.serviceName) fbFields.service_name = sanitizeValue(opts.fallback.serviceName);
            if (opts.fallback.callbackTime) fbFields.callback_time = sanitizeValue(opts.fallback.callbackTime);
            if (opts.fallback.phone) fbFields.customer_phone = sanitizeValue(opts.fallback.phone);
            sources.push({ label: 'Profile', fields: fbFields });
        }

        for (var k = 0; k < candidateKeys.length; k++) {
            var key = candidateKeys[k];
            for (var s = 0; s < sources.length; s++) {
                var v = sanitizeValue(sources[s].fields ? sources[s].fields[key] : '');
                if (v) {
                    return { value: v, source: sources[s].label, key: key };
                }
            }
        }

        return { value: '', source: '', key: '' };
    }

    function buildInsertGroups(ctx, opts) {
        opts = opts || {};
        var labels = Object.assign({}, DEFAULT_LABELS, (ctx && ctx.field_labels) || {});
        var selection = opts.selection || {};
        var groups = [];

        // Live form overrides (e.g. Call Wrap-up next follow-up)
        var live = opts.liveOverrides || {};
        var liveItems = [];
        Object.keys(live).forEach(function (k) {
            var entry = live[k];
            var v = sanitizeValue(entry && entry.value != null ? entry.value : entry);
            if (!v) return;
            liveItems.push({
                key: k,
                label: labels[k] || k,
                value: v,
                source: (entry && entry.source) ? String(entry.source) : 'Current form'
            });
        });
        if (liveItems.length) {
            groups.push({ title: 'Current form', badge: 'live', items: liveItems });
        }

        var activeBooking = getActiveBooking(ctx, selection);
        if (activeBooking && activeBooking.fields) {
            var bItems = [];
            BOOKING_FIELD_ORDER.forEach(function (k) {
                var v = sanitizeValue(activeBooking.fields[k]);
                if (!v) return;
                bItems.push({
                    key: k,
                    label: labels[k] || k,
                    value: v,
                    source: activeBooking.short_label || 'Booking'
                });
            });
            if (bItems.length) {
                groups.push({
                    title: activeBooking.label || activeBooking.short_label || 'Booking',
                    badge: 'booking',
                    items: bItems
                });
            }
        }

        var activeLead = getActiveLead(ctx, selection);
        var seenLeadKeys = {};
        if (activeLead && activeLead.fields) {
            var lItems = [];
            LEAD_FIELD_ORDER.forEach(function (k) {
                var v = sanitizeValue(activeLead.fields[k]);
                if (!v) return;
                seenLeadKeys[k] = true;
                lItems.push({
                    key: k,
                    label: labels[k] || k,
                    value: v,
                    source: activeLead.short_label || 'Lead'
                });
            });
            if (lItems.length) {
                groups.push({
                    title: activeLead.label || activeLead.short_label || 'Lead',
                    badge: 'lead',
                    items: lItems
                });
            }
        }

        // Include missing identity/service/address fields from sibling leads for the same phone
        // (e.g. active lead is Unknown #22 while Lead #21 has customer name / service / address)
        if (ctx && Array.isArray(ctx.leads) && ctx.leads.length > 1) {
            var activeLId = activeLead ? String(activeLead.id) : '';
            var siblingFieldOrder = ['customer_name', 'customer_full_name', 'service_name', 'service_category', 'service_subcategory', 'service_description', 'customer_address'];
            ctx.leads.forEach(function (sib) {
                if (String(sib.id) === activeLId || !sib.fields) return;
                var sItems = [];
                siblingFieldOrder.forEach(function (k) {
                    if (seenLeadKeys[k]) return;
                    var v = sanitizeValue(sib.fields[k]);
                    if (!v) return;
                    seenLeadKeys[k] = true;
                    sItems.push({
                        key: k,
                        label: labels[k] || k,
                        value: v,
                        source: sib.short_label || 'Lead'
                    });
                });
                if (sItems.length) {
                    groups.push({
                        title: sib.label || sib.short_label || 'Other Lead',
                        badge: 'lead',
                        items: sItems
                    });
                }
            });
        }

        var profile = (ctx && ctx.profile) ? ctx.profile : null;
        var pFields = (profile && profile.fields) ? Object.assign({}, profile.fields) : {};
        if (opts.fallback) {
            if (!pFields.customer_name && opts.fallback.contactName) {
                var fn = friendlyFirstName(opts.fallback.contactName);
                if (fn) pFields.customer_name = fn;
            }
            if (!pFields.customer_full_name && opts.fallback.contactName) {
                pFields.customer_full_name = sanitizeValue(opts.fallback.contactName);
            }
            if (!pFields.customer_phone && opts.fallback.phone) {
                pFields.customer_phone = sanitizeValue(opts.fallback.phone);
            }
        }
        var pItems = [];
        PROFILE_FIELD_ORDER.forEach(function (k) {
            var v = sanitizeValue(pFields[k]);
            if (!v) return;
            pItems.push({
                key: k,
                label: labels[k] || k,
                value: v,
                source: (profile && profile.label) ? profile.label : 'Profile'
            });
        });
        var agentVal = sanitizeValue(ctx && ctx.agent_name);
        if (agentVal) {
            pItems.push({
                key: 'agent_name',
                label: labels.agent_name || 'Agent Name',
                value: agentVal,
                source: 'Staff'
            });
        }
        if (pItems.length) {
            groups.push({
                title: (profile && profile.label) ? profile.label : 'Profile',
                badge: 'profile',
                items: pItems
            });
        }

        return groups;
    }

    // Singleton floating popover menu anchored to document.body
    var activeMenu = null;
    var activeTrigger = null;

    function closeMenu() {
        if (activeMenu && activeMenu.parentNode) {
            activeMenu.parentNode.removeChild(activeMenu);
        }
        if (activeTrigger) {
            activeTrigger.setAttribute('aria-expanded', 'false');
            activeTrigger.classList.remove('is-open');
        }
        activeMenu = null;
        activeTrigger = null;
    }

    document.addEventListener('mousedown', function (ev) {
        if (!activeMenu) return;
        if (activeMenu.contains(ev.target) || (activeTrigger && activeTrigger.contains(ev.target))) {
            return;
        }
        closeMenu();
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && activeMenu) {
            closeMenu();
        }
    });

    window.addEventListener('resize', closeMenu);

    function openInsertMenu(triggerBtn, groups, onPick) {
        if (activeTrigger === triggerBtn && activeMenu) {
            closeMenu();
            return;
        }
        closeMenu();

        if (!groups || !groups.length) return;

        var menu = document.createElement('div');
        menu.className = 'wa-tv-menu';
        menu.setAttribute('role', 'menu');

        groups.forEach(function (grp) {
            var grpEl = document.createElement('div');
            grpEl.className = 'wa-tv-menu-group';

            var head = document.createElement('div');
            head.className = 'wa-tv-menu-head is-' + (grp.badge || 'profile');
            head.textContent = grp.title;
            grpEl.appendChild(head);

            grp.items.forEach(function (item) {
                var row = document.createElement('button');
                row.type = 'button';
                row.className = 'wa-tv-menu-item';
                row.setAttribute('role', 'menuitem');
                row.innerHTML = '<span class="wa-tv-menu-label">' + escapeHtml(item.label) + '</span>'
                    + '<span class="wa-tv-menu-val" title="' + escapeHtml(item.value) + '">' + escapeHtml(item.value) + '</span>';
                row.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    closeMenu();
                    if (typeof onPick === 'function') {
                        onPick(item);
                    }
                });
                grpEl.appendChild(row);
            });

            menu.appendChild(grpEl);
        });

        document.body.appendChild(menu);

        // Position menu relative to trigger button within viewport
        var rect = triggerBtn.getBoundingClientRect();
        var menuW = Math.min(320, Math.max(240, window.innerWidth - 24));
        menu.style.width = menuW + 'px';
        var menuH = Math.min(menu.offsetHeight || 280, 310);

        var left = rect.right - menuW;
        if (left < 12) left = Math.max(12, rect.left);
        if (left + menuW > window.innerWidth - 12) {
            left = Math.max(12, window.innerWidth - menuW - 12);
        }

        var top = rect.bottom + 5;
        if (top + menuH > window.innerHeight - 12 && rect.top - menuH - 5 > 12) {
            top = rect.top - menuH - 5;
        } else if (top + menuH > window.innerHeight - 12) {
            top = Math.max(12, window.innerHeight - menuH - 12);
        }

        menu.style.left = Math.round(left) + 'px';
        menu.style.top = Math.round(top) + 'px';

        triggerBtn.setAttribute('aria-expanded', 'true');
        triggerBtn.classList.add('is-open');
        activeMenu = menu;
        activeTrigger = triggerBtn;
    }

    function renderContextBar(hostEl, ctx, selection, onChange) {
        if (!hostEl) return;
        hostEl.innerHTML = '';

        var bookings = (ctx && Array.isArray(ctx.bookings)) ? ctx.bookings : [];
        var leads = (ctx && Array.isArray(ctx.leads)) ? ctx.leads : [];

        if (!bookings.length && !leads.length) {
            hostEl.classList.add('d-none');
            hostEl.hidden = true;
            return;
        }

        var bar = document.createElement('div');
        bar.className = 'wa-tv-ctx-bar';

        var title = document.createElement('span');
        title.className = 'wa-tv-ctx-title';
        title.innerHTML = '<span class="material-icons" aria-hidden="true">auto_fix_high</span><span>Auto-fill:</span>';
        bar.appendChild(title);

        if (bookings.length === 1) {
            var bChip = document.createElement('span');
            bChip.className = 'wa-tv-ctx-chip is-booking';
            bChip.textContent = bookings[0].label || bookings[0].short_label || 'Booking';
            bar.appendChild(bChip);
        } else if (bookings.length > 1) {
            var activeB = getActiveBooking(ctx, selection);
            var bSel = document.createElement('select');
            bSel.className = 'wa-tv-ctx-select is-booking';
            bSel.setAttribute('aria-label', 'Select linked booking for template auto-fill');
            bookings.forEach(function (b) {
                var opt = document.createElement('option');
                opt.value = String(b.id);
                opt.textContent = b.label || b.short_label || ('Booking #' + b.readable_id);
                if (activeB && String(activeB.id) === String(b.id)) {
                    opt.selected = true;
                }
                bSel.appendChild(opt);
            });
            bSel.addEventListener('change', function () {
                closeMenu();
                selection.bookingId = bSel.value;
                if (typeof onChange === 'function') onChange();
            });
            bar.appendChild(bSel);
        }

        if (leads.length === 1) {
            var lChip = document.createElement('span');
            lChip.className = 'wa-tv-ctx-chip is-lead';
            lChip.textContent = leads[0].label || leads[0].short_label || 'Lead';
            bar.appendChild(lChip);
        } else if (leads.length > 1) {
            var activeL = getActiveLead(ctx, selection);
            var lSel = document.createElement('select');
            lSel.className = 'wa-tv-ctx-select is-lead';
            lSel.setAttribute('aria-label', 'Select linked lead for template auto-fill');
            leads.forEach(function (l) {
                var opt = document.createElement('option');
                opt.value = String(l.id);
                opt.textContent = l.label || l.short_label || ('Lead #' + l.id);
                if (activeL && String(activeL.id) === String(l.id)) {
                    opt.selected = true;
                }
                lSel.appendChild(opt);
            });
            lSel.addEventListener('change', function () {
                closeMenu();
                selection.leadId = lSel.value;
                if (typeof onChange === 'function') onChange();
            });
            bar.appendChild(lSel);
        }

        hostEl.appendChild(bar);
        hostEl.classList.remove('d-none');
        hostEl.hidden = false;
    }

    function updateSourceBadge(badgeEl, source) {
        if (!badgeEl) return;
        var text = String(source || '').trim();
        if (text) {
            badgeEl.textContent = text;
            badgeEl.classList.remove('d-none');
            badgeEl.hidden = false;
        } else {
            badgeEl.textContent = '';
            badgeEl.classList.add('d-none');
            badgeEl.hidden = true;
        }
    }

    function applyAutoFillToContainer(containerEl, ctx, opts) {
        if (!containerEl) return false;
        opts = opts || {};
        var changed = false;
        var fields = containerEl.querySelectorAll('input[data-wa-var-index], textarea[data-wa-var-index]');
        fields.forEach(function (inp) {
            if (inp.dataset.waManual === '1') {
                return;
            }
            var pName = inp.getAttribute('data-wa-var-name') || '';
            var pIdx = parseInt(inp.getAttribute('data-wa-var-index') || '0', 10);
            var resolved = resolveAutoValue(ctx, pName, pIdx, opts);
            var badgeId = inp.getAttribute('data-wa-badge-id');
            var badgeEl = badgeId ? document.getElementById(badgeId) : null;

            if (resolved.value) {
                if (inp.value !== resolved.value) {
                    inp.value = resolved.value;
                    changed = true;
                }
                inp.dataset.waAutofilled = '1';
                updateSourceBadge(badgeEl, resolved.source);
            } else if (inp.dataset.waAutofilled === '1') {
                inp.value = '';
                inp.dataset.waAutofilled = '0';
                updateSourceBadge(badgeEl, '');
                changed = true;
            }
        });
        return changed;
    }

    function hasAnyInsertData(ctx, opts) {
        return buildInsertGroups(ctx, opts).length > 0;
    }

    window.WaTemplateVarsHelper = {
        sanitizeValue: sanitizeValue,
        friendlyFirstName: friendlyFirstName,
        resolveAutoValue: resolveAutoValue,
        buildInsertGroups: buildInsertGroups,
        hasAnyInsertData: hasAnyInsertData,
        openInsertMenu: openInsertMenu,
        closeMenu: closeMenu,
        renderContextBar: renderContextBar,
        updateSourceBadge: updateSourceBadge,
        applyAutoFillToContainer: applyAutoFillToContainer
    };
})();
