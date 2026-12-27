(function () {
    'use strict';

    if (window.__pkQuickPhoneLookupBound) {
        if (typeof window.__pkQuickPhoneLookupHydrate === 'function') {
            window.__pkQuickPhoneLookupHydrate();
        }
        return;
    }
    window.__pkQuickPhoneLookupBound = true;

    var STORAGE_KEY = 'pk_dashboard_quick_phone_recents_v1';
    var MAX_RECENTS = 5;
    var SUGGEST_DEBOUNCE_MS = 200;
    var AUTOSEARCH_DEBOUNCE_MS = 380;
    var activeAbort = null;
    var suggestAbort = null;
    var suggestTimer = null;
    var autoSearchTimer = null;

    function escapeHtml(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function digitsOnly(val) {
        return String(val || '').replace(/\D+/g, '');
    }

    function initialsFor(name) {
        var cleaned = String(name || '').trim();
        if (!cleaned || cleaned.toLowerCase() === 'unknown caller') {
            return '?';
        }
        var parts = cleaned.split(/\s+/).filter(Boolean);
        if (parts.length === 1) {
            return parts[0].slice(0, 2).toUpperCase();
        }
        return (parts[0].charAt(0) + parts[1].charAt(0)).toUpperCase();
    }

    function loadRecents() {
        try {
            var raw = localStorage.getItem(STORAGE_KEY);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.slice(0, MAX_RECENTS) : [];
        } catch (e) {
            return [];
        }
    }

    function saveRecent(digits, displayPhone, displayName) {
        if (!digits) {
            return;
        }
        var list = loadRecents().filter(function (item) {
            return item && item.digits !== digits;
        });
        list.unshift({
            digits: digits,
            phone: displayPhone || digits,
            name: displayName || ''
        });
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(list.slice(0, MAX_RECENTS)));
        } catch (e) {}
    }

    function renderRecents(shell) {
        var container = shell.querySelector('.js-qpl-recents');
        if (!container) {
            return;
        }
        var recents = loadRecents();
        if (!recents.length) {
            container.classList.add('d-none');
            container.innerHTML = '';
            return;
        }
        var html = '<span class="qpl-recents__label">Recent:</span>';
        recents.forEach(function (item) {
            var namePart = item.name && item.name.toLowerCase() !== 'unknown caller'
                ? ' <span class="qpl-recent-chip__name">· ' + escapeHtml(item.name) + '</span>'
                : '';
            html += '<button type="button" class="qpl-recent-chip js-qpl-recent-chip" data-phone="' + escapeHtml(item.digits) + '" title="' + escapeHtml((item.phone || item.digits) + (item.name ? ' — ' + item.name : '')) + '">'
                + '<span>' + escapeHtml(item.digits) + '</span>'
                + namePart
                + '</button>';
        });
        container.innerHTML = html;
        container.classList.remove('d-none');
    }

    function linkAttrs(shell) {
        if (shell.getAttribute('data-partial-nav') === '1') {
            return ' data-turbo-frame="admin-main" data-turbo-action="advance"';
        }
        return '';
    }

    function copyButtonHtml(shell, phoneValue) {
        if (!phoneValue) {
            return '';
        }
        var copyLabel = shell.getAttribute('data-copy-label') || 'Copy';
        var copiedLabel = shell.getAttribute('data-copied-label') || 'Copied';
        return '<button type="button" class="pk-copy-phone-btn" data-copy-phone="' + escapeHtml(phoneValue) + '" data-copied-label="' + escapeHtml(copiedLabel) + '" title="' + escapeHtml(copyLabel) + '" aria-label="' + escapeHtml(copyLabel + ' ' + phoneValue) + '"><span class="material-icons" aria-hidden="true">content_copy</span></button>';
    }

    function callSourceBadgeHtml(call) {
        if (!call || !call.source_label) {
            return '';
        }
        var tone = 'slate';
        if (call.source === 'whatsapp') {
            tone = 'whatsapp';
        } else if (call.is_manual) {
            tone = 'blue';
        }
        var html = '<span class="qpl-badge qpl-badge--' + tone + '">' + escapeHtml(call.source_label) + '</span>';
        if (call.is_conference) {
            html += '<span class="qpl-badge qpl-badge--violet">Conference</span>';
        }
        return html;
    }

    function renderLastCall(shell, data) {
        var call = data.last_call;
        var stats = data.call_stats;
        var turbo = linkAttrs(shell);

        if (!data.permissions || (!data.permissions.lead_view && !data.permissions.booking_view)) {
            return '';
        }

        if (!call) {
            return '<div class="qpl-last-call qpl-last-call--none">'
                + '<span class="d-inline-flex align-items-center gap-1">'
                + '<span class="material-symbols-outlined" style="font-size:15px;">call_end</span>'
                + 'No calls recorded for this number yet.'
                + '</span></div>';
        }

        var toneClass = 'qpl-last-call--other';
        var badgeTone = 'amber';
        if (call.outcome === 'missed' && call.direction !== 'OUTBOUND') {
            toneClass = 'qpl-last-call--missed';
            badgeTone = 'red';
        } else if (call.outcome === 'answered') {
            toneClass = 'qpl-last-call--answered';
            badgeTone = 'green';
        }

        var noteText = call.remarks || call.summary || '';
        var html = '<div class="qpl-last-call ' + toneClass + '">';
        html += '<div class="qpl-last-call__main">';
        html += '<div class="qpl-last-call__eyebrow">'
            + '<span class="qpl-eyebrow-label">Last Call</span>'
            + callSourceBadgeHtml(call)
            + '<span class="qpl-badge qpl-badge--' + badgeTone + '">' + escapeHtml(call.direction_label + ' · ' + call.outcome_label) + '</span>';
        if (call.has_recording) {
            html += '<span class="qpl-badge qpl-badge--slate"><span class="material-symbols-outlined" style="font-size:12px;">graphic_eq</span> Recording</span>';
        }
        if (call.wrapup_pending && call.wrapup_url) {
            html += '<a href="' + escapeHtml(call.wrapup_url) + '" class="qpl-badge qpl-badge--red text-decoration-none"' + turbo + '>Wrap-up Pending</a>';
        }
        html += '</div>';

        html += '<div class="qpl-last-call__meta">';
        html += '<span><span class="material-symbols-outlined">schedule</span>' + escapeHtml(call.at_label) + (call.at_human ? ' (' + escapeHtml(call.at_human) + ')' : '') + '</span>';
        if (call.duration_label && call.duration_label !== '—') {
            html += '<span><span class="material-symbols-outlined">timer</span>' + escapeHtml(call.duration_label) + '</span>';
        }
        if (call.agent_name) {
            html += '<span><span class="material-symbols-outlined">support_agent</span>' + escapeHtml(call.agent_name) + '</span>';
        }
        if (call.conference_label) {
            html += '<span><span class="material-symbols-outlined">groups</span>' + escapeHtml(call.conference_label) + '</span>';
        }
        if (call.linked_label) {
            if (call.linked_url) {
                html += '<span><span class="material-symbols-outlined">link</span><a href="' + escapeHtml(call.linked_url) + '" class="qpl-row__link"' + turbo + '>' + escapeHtml(call.linked_label) + '</a></span>';
            } else {
                html += '<span><span class="material-symbols-outlined">link</span>' + escapeHtml(call.linked_label) + '</span>';
            }
        }
        if (call.url) {
            html += '<a href="' + escapeHtml(call.url) + '" class="qpl-row__link"' + turbo + '>Open call →</a>';
        }
        html += '</div>';

        if (noteText) {
            html += '<div class="qpl-last-call__note">' + escapeHtml(noteText) + '</div>';
        }
        html += '</div>';

        if (stats && stats.total > 0) {
            var totalTitle = (stats.superfone_total != null || stats.manual_total != null)
                ? ' title="Superfone: ' + escapeHtml(stats.superfone_total || 0) + ' · Manual: ' + escapeHtml(stats.manual_total || 0) + '"'
                : '';
            html += '<div class="qpl-call-stats">'
                + '<span class="qpl-stat-pill"' + totalTitle + '>Total <strong>' + escapeHtml(stats.total) + '</strong></span>'
                + '<span class="qpl-stat-pill">Answered <strong>' + escapeHtml(stats.answered) + '</strong></span>'
                + '<span class="qpl-stat-pill">Missed <strong>' + escapeHtml(stats.missed) + '</strong></span>'
                + '<span class="qpl-stat-pill">Outbound <strong>' + escapeHtml(stats.outbound) + '</strong></span>'
                + (stats.manual_total > 0 ? '<span class="qpl-stat-pill">Manual <strong>' + escapeHtml(stats.manual_total) + '</strong></span>' : '')
                + '</div>';
        }

        html += '</div>';
        return html;
    }

    function renderLastWhatsAppStrip(shell, data) {
        if (!data.permissions || !data.permissions.whatsapp_chat_view) {
            return '';
        }
        var wa = data.whatsapp;
        if (!wa) {
            return '';
        }
        var userMsg = wa.last_user_message || null;
        var aiMsg = wa.last_ai_message || null;
        var outMsg = wa.last_outbound_message || null;
        if (!userMsg && !aiMsg && !outMsg) {
            return '';
        }

        var turbo = linkAttrs(shell);
        var html = '<div class="qpl-last-wa">';
        html += '<div class="qpl-last-wa__head">';
        html += '<div class="d-flex align-items-center gap-1 flex-wrap">'
            + '<span class="qpl-eyebrow-label">Last WhatsApp Messages</span>'
            + '<span class="qpl-badge qpl-badge--whatsapp">' + escapeHtml(wa.total_messages || 0) + ' Total</span>';
        if (wa.ai_message_count > 0) {
            html += '<span class="qpl-badge qpl-badge--ai"><span class="material-symbols-outlined" style="font-size:12px;">smart_toy</span> ' + escapeHtml(wa.ai_message_count) + ' AI</span>';
        }
        if (wa.handled_by) {
            var isAiHandler = String(wa.handled_by).toUpperCase() === 'AI';
            html += '<span class="qpl-badge qpl-badge--' + (isAiHandler ? 'ai' : 'slate') + '">Handler: ' + escapeHtml(wa.handled_by) + '</span>';
        }
        if (wa.unread_count > 0) {
            html += '<span class="qpl-badge qpl-badge--red">' + escapeHtml(wa.unread_count) + ' Unread</span>';
        }
        html += '</div>';
        if (wa.url) {
            html += '<a href="' + escapeHtml(wa.url) + '" class="qpl-row__link" style="font-size:11px;"' + turbo + '>Open WhatsApp Chat →</a>';
        }
        html += '</div>';

        html += '<div class="qpl-last-wa__grid">';
        if (userMsg) {
            html += '<div class="qpl-wa-bubble qpl-wa-bubble--user">'
                + '<div class="qpl-wa-bubble__top">'
                + '<span class="qpl-wa-bubble__who"><span class="material-symbols-outlined">chat</span> Last User Message</span>'
                + '<span class="qpl-tl-time" title="' + escapeHtml(userMsg.at_label || '') + '">' + escapeHtml(userMsg.at_human || userMsg.at_label || '') + '</span>'
                + '</div>'
                + '<div class="qpl-wa-bubble__text">' + escapeHtml(userMsg.text || '') + '</div>'
                + '</div>';
        }
        if (aiMsg) {
            html += '<div class="qpl-wa-bubble qpl-wa-bubble--ai">'
                + '<div class="qpl-wa-bubble__top">'
                + '<span class="qpl-wa-bubble__who"><span class="material-symbols-outlined">smart_toy</span> Last AI Reply</span>'
                + '<span class="qpl-tl-time" title="' + escapeHtml(aiMsg.at_label || '') + '">' + escapeHtml(aiMsg.at_human || aiMsg.at_label || '') + '</span>'
                + '</div>'
                + '<div class="qpl-wa-bubble__text">' + escapeHtml(aiMsg.text || '') + '</div>'
                + '</div>';
        }
        if (outMsg && (!aiMsg || (outMsg.id && outMsg.id !== aiMsg.id && !outMsg.is_ai))) {
            html += '<div class="qpl-wa-bubble qpl-wa-bubble--staff">'
                + '<div class="qpl-wa-bubble__top">'
                + '<span class="qpl-wa-bubble__who"><span class="material-symbols-outlined">support_agent</span> Last Staff Reply' + (outMsg.sender_label ? ' · ' + escapeHtml(outMsg.sender_label) : '') + '</span>'
                + '<span class="qpl-tl-time" title="' + escapeHtml(outMsg.at_label || '') + '">' + escapeHtml(outMsg.at_human || outMsg.at_label || '') + '</span>'
                + '</div>'
                + '<div class="qpl-wa-bubble__text">' + escapeHtml(outMsg.text || '') + '</div>'
                + '</div>';
        }
        html += '</div></div>';
        return html;
    }

    function renderProviderSection(shell, provider) {
        if (!provider) {
            return '';
        }
        var turbo = linkAttrs(shell);
        var statusTone = provider.is_suspended ? 'red' : (provider.is_approved ? (provider.is_active ? 'green' : 'amber') : 'amber');
        var statusText = provider.is_suspended ? 'Suspended' : (provider.approval_status + (provider.is_approved ? (provider.is_active ? ' · Active' : ' · Inactive') : ''));

        var html = '<div class="qpl-section">'
            + '<div class="qpl-section__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">engineering</span> Provider Profile</span>'
            + '<div class="d-flex align-items-center gap-2">'
            + '<span class="qpl-badge qpl-badge--' + statusTone + '">' + escapeHtml(statusText) + '</span>'
            + (provider.url ? '<a href="' + escapeHtml(provider.url) + '" class="qpl-row__link" style="font-size:11px;"' + turbo + '>View →</a>' : '')
            + '</div></div>'
            + '<div class="qpl-section__body">'
            + '<div class="qpl-kv-grid">';

        html += '<div><div class="qpl-kv__label">Company / Name</div><div class="qpl-kv__val">' + escapeHtml(provider.company_name) + '</div></div>';
        if (provider.contact_person) {
            html += '<div><div class="qpl-kv__label">Contact Person</div><div class="qpl-kv__val">' + escapeHtml(provider.contact_person) + '</div></div>';
        }
        if (provider.serviceman_name) {
            html += '<div><div class="qpl-kv__label">Matched Serviceman</div><div class="qpl-kv__val">' + escapeHtml(provider.serviceman_name) + '</div></div>';
        }
        if (provider.location) {
            html += '<div><div class="qpl-kv__label">Area / Zone</div><div class="qpl-kv__val">' + escapeHtml(provider.location) + '</div></div>';
        }
        var ratingText = provider.rating_count > 0 && provider.avg_rating != null
            ? ('★ ' + provider.avg_rating + ' (' + provider.rating_count + ')')
            : 'No ratings yet';
        html += '<div><div class="qpl-kv__label">Rating & Orders</div><div class="qpl-kv__val">' + escapeHtml(ratingText + ' · ' + provider.order_count + ' orders') + '</div></div>';
        html += '</div>';

        if (provider.services && provider.services.length) {
            html += '<div class="qpl-chip-row">';
            provider.services.forEach(function (svc) {
                html += '<span class="qpl-mini-chip">' + escapeHtml(svc) + '</span>';
            });
            html += '</div>';
        }
        html += '</div></div>';
        return html;
    }

    function renderCustomerSection(shell, customer) {
        if (!customer) {
            return '';
        }
        var turbo = linkAttrs(shell);
        var html = '<div class="qpl-section">'
            + '<div class="qpl-section__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">person</span> Customer Profile</span>'
            + '<div class="d-flex align-items-center gap-2">'
            + '<span class="qpl-badge qpl-badge--' + (customer.is_active ? 'blue' : 'slate') + '">' + (customer.is_active ? 'Active' : 'Inactive') + '</span>'
            + (customer.url ? '<a href="' + escapeHtml(customer.url) + '" class="qpl-row__link" style="font-size:11px;"' + turbo + '>View →</a>' : '')
            + '</div></div>'
            + '<div class="qpl-section__body">'
            + '<div class="qpl-kv-grid">'
            + '<div><div class="qpl-kv__label">Name</div><div class="qpl-kv__val">' + escapeHtml(customer.name) + '</div></div>'
            + '<div><div class="qpl-kv__label">Bookings</div><div class="qpl-kv__val">' + escapeHtml(customer.bookings_total + ' total (' + customer.bookings_open + ' open, ' + customer.bookings_completed + ' done)') + '</div></div>';
        if (customer.email) {
            html += '<div><div class="qpl-kv__label">Email</div><div class="qpl-kv__val">' + escapeHtml(customer.email) + '</div></div>';
        }
        if (customer.address) {
            html += '<div><div class="qpl-kv__label">Saved Address</div><div class="qpl-kv__val">' + escapeHtml(customer.address) + '</div></div>';
        }
        html += '</div></div></div>';
        return html;
    }

    function renderStaffSection(staff) {
        if (!staff) {
            return '';
        }
        return '<div class="qpl-section">'
            + '<div class="qpl-section__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">badge</span> Internal Staff</span>'
            + '<span class="qpl-badge qpl-badge--violet">' + escapeHtml(staff.role_label) + '</span>'
            + '</div>'
            + '<div class="qpl-section__body"><div class="qpl-kv-grid">'
            + '<div><div class="qpl-kv__label">Name</div><div class="qpl-kv__val">' + escapeHtml(staff.name) + '</div></div>'
            + (staff.email ? '<div><div class="qpl-kv__label">Email</div><div class="qpl-kv__val">' + escapeHtml(staff.email) + '</div></div>' : '')
            + '</div></div></div>';
    }

    function renderLeadsSection(shell, leads, permissions) {
        if (!permissions || !permissions.lead_view) {
            return '';
        }
        var items = (leads && Array.isArray(leads.items)) ? leads.items : [];
        var total = (leads && leads.total) || items.length;
        var openCount = (leads && leads.open) || 0;
        var deletedCount = (leads && leads.deleted) || 0;
        var turbo = linkAttrs(shell);
        var html = '<div class="qpl-section qpl-section--half">'
            + '<div class="qpl-section__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">leaderboard</span> Leads (' + escapeHtml(total) + ')</span>'
            + '<div class="d-flex align-items-center gap-1">'
            + (openCount > 0
                ? '<span class="qpl-badge qpl-badge--red">' + escapeHtml(openCount) + ' Open</span>'
                : (total > 0 ? '<span class="qpl-badge qpl-badge--slate">All Closed</span>' : '<span class="qpl-badge qpl-badge--slate">None</span>'))
            + (deletedCount > 0 ? '<span class="qpl-badge qpl-badge--slate">' + escapeHtml(deletedCount) + ' Deleted</span>' : '')
            + '</div></div>';

        if (!items.length) {
            var emptyMsg = deletedCount > 0
                ? 'Only soft-deleted lead history exists for this number.'
                : 'No leads found for this number.';
            html += '<div class="qpl-empty">' + emptyMsg + '</div></div>';
            return html;
        }

        html += '<div class="qpl-list">';
        items.forEach(function (lead) {
            var openTone = lead.is_open ? 'red' : (lead.open_label === 'Non Responsive' ? 'slate' : 'green');
            html += '<div class="qpl-row">';
            html += '<div class="qpl-row__top">';
            html += '<div class="d-flex align-items-center gap-1 flex-wrap">';
            if (lead.url) {
                html += '<a href="' + escapeHtml(lead.url) + '" class="qpl-row__link"' + turbo + '>Lead #' + escapeHtml(lead.id) + ' · ' + escapeHtml(lead.name) + '</a>';
            } else {
                html += '<span class="qpl-row__link">Lead #' + escapeHtml(lead.id) + ' · ' + escapeHtml(lead.name) + '</span>';
            }
            html += '<span class="qpl-badge qpl-badge--amber">' + escapeHtml(lead.type_label) + '</span>';
            html += '<span class="qpl-badge qpl-badge--' + openTone + '">' + escapeHtml(lead.open_label) + '</span>';
            if (lead.status_label) {
                html += '<span class="qpl-badge qpl-badge--slate">' + escapeHtml(lead.status_label) + '</span>';
            }
            if (lead.temperature) {
                html += '<span class="qpl-badge qpl-badge--blue">' + escapeHtml(lead.temperature) + '</span>';
            }
            html += '</div>';
            if (lead.received_at_label) {
                html += '<span class="qpl-tl-time">' + escapeHtml(lead.received_at_label) + '</span>';
            }
            html += '</div>';

            var meta = [];
            if (lead.handler) meta.push('Handler: ' + lead.handler);
            if (lead.source) meta.push('Source: ' + lead.source + (lead.ad_source ? ' (' + lead.ad_source + ')' : ''));
            if (lead.context_summary) meta.push(lead.context_summary);
            if (meta.length) {
                html += '<div class="qpl-row__sub">' + escapeHtml(meta.join(' · ')) + '</div>';
            }

            if (lead.next_followup_label) {
                var dueClass = lead.next_followup_overdue ? ' qpl-followup-due--overdue' : '';
                html += '<div class="qpl-followup-due' + dueClass + '">'
                    + '<span class="material-symbols-outlined" style="font-size:13px;">event</span>'
                    + (lead.next_followup_overdue ? 'Overdue follow-up: ' : 'Next follow-up: ')
                    + escapeHtml(lead.next_followup_label)
                    + (lead.next_followup_reason ? ' — ' + escapeHtml(lead.next_followup_reason) : '')
                    + '</div>';
            }

            if (lead.remarks) {
                html += '<div class="qpl-row__remark">' + escapeHtml(lead.remarks) + '</div>';
            }

            html += '</div>';
        });
        html += '</div></div>';
        return html;
    }

    function renderBookingsSection(shell, bookings, permissions) {
        if (!permissions || !permissions.booking_view) {
            return '';
        }
        var items = (bookings && Array.isArray(bookings.items)) ? bookings.items : [];
        var turbo = linkAttrs(shell);
        var c = (bookings && bookings.counts) || {};
        var total = c.total || items.length;
        var html = '<div class="qpl-section qpl-section--half">'
            + '<div class="qpl-section__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">event_note</span> Bookings (' + escapeHtml(total) + ')</span>'
            + '<div class="d-flex align-items-center gap-1">'
            + (c.open ? '<span class="qpl-badge qpl-badge--green">' + escapeHtml(c.open) + ' Open</span>' : '')
            + (c.completed ? '<span class="qpl-badge qpl-badge--blue">' + escapeHtml(c.completed) + ' Done</span>' : '')
            + (c.cancelled ? '<span class="qpl-badge qpl-badge--slate">' + escapeHtml(c.cancelled) + ' Cancelled</span>' : '')
            + (!total ? '<span class="qpl-badge qpl-badge--slate">None</span>' : '')
            + '</div></div>';

        if (!items.length) {
            html += '<div class="qpl-empty">No bookings found for this number.</div></div>';
            return html;
        }

        html += '<div class="qpl-list">';
        items.forEach(function (b) {
            var statusTone = b.is_open ? 'green' : (b.status === 'completed' ? 'blue' : 'slate');
            html += '<div class="qpl-row">';
            html += '<div class="qpl-row__top"><div class="d-flex align-items-center gap-1 flex-wrap">';
            if (b.url) {
                html += '<a href="' + escapeHtml(b.url) + '" class="qpl-row__link"' + turbo + '>#' + escapeHtml(b.readable_id) + '</a>';
            } else {
                html += '<span class="qpl-row__link">#' + escapeHtml(b.readable_id) + '</span>';
            }
            html += '<span class="qpl-badge qpl-badge--' + statusTone + '">' + escapeHtml(b.status_label) + '</span>';
            html += '<span class="qpl-badge qpl-badge--slate">As ' + escapeHtml(b.role) + '</span>';
            if (b.amount != null) {
                html += '<span class="qpl-badge qpl-badge--' + (b.is_paid ? 'green' : 'amber') + '">₹' + escapeHtml(b.amount) + ' · ' + (b.is_paid ? 'Paid' : 'Unpaid') + '</span>';
            }
            html += '</div>';
            if (b.schedule_label) {
                html += '<span class="qpl-tl-time">' + escapeHtml(b.schedule_label) + '</span>';
            }
            html += '</div>';

            var sub = [];
            if (b.service) sub.push(b.service);
            if (b.counterparty) sub.push((b.role === 'Customer' ? 'Provider: ' : 'Customer: ') + b.counterparty);
            if (b.assignee) sub.push('Assignee: ' + b.assignee);
            if (sub.length) {
                html += '<div class="qpl-row__sub">' + escapeHtml(sub.join(' · ')) + '</div>';
            }
            html += '</div>';
        });

        html += '</div></div>';
        return html;
    }

    function renderWhatsAppSection(shell, whatsapp, providerGroups) {
        if (!whatsapp && (!providerGroups || !providerGroups.length)) {
            return '';
        }
        var turbo = linkAttrs(shell);
        var html = '<div class="qpl-section">'
            + '<div class="qpl-section__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">forum</span> WhatsApp</span>'
            + '<div class="d-flex align-items-center gap-2">'
            + (whatsapp && whatsapp.human_support_requested ? '<span class="qpl-badge qpl-badge--red">Human Support Requested</span>' : '')
            + (whatsapp && whatsapp.unread_count > 0 ? '<span class="qpl-badge qpl-badge--whatsapp">' + escapeHtml(whatsapp.unread_count) + ' Unread</span>' : '')
            + (whatsapp && whatsapp.url ? '<a href="' + escapeHtml(whatsapp.url) + '" class="qpl-row__link" style="font-size:11px;"' + turbo + '>Open Chat →</a>' : '')
            + '</div></div>'
            + '<div class="qpl-section__body">';

        if (whatsapp) {
            html += '<div class="qpl-kv-grid">';
            if (whatsapp.name) {
                html += '<div><div class="qpl-kv__label">WhatsApp Name</div><div class="qpl-kv__val">' + escapeHtml(whatsapp.name) + '</div></div>';
            }
            if (whatsapp.handled_by) {
                html += '<div><div class="qpl-kv__label">Handled By</div><div class="qpl-kv__val">' + escapeHtml(whatsapp.handled_by) + '</div></div>';
            }
            if (whatsapp.thread_status) {
                html += '<div><div class="qpl-kv__label">Chat Status</div><div class="qpl-kv__val">' + escapeHtml(whatsapp.thread_status) + '</div></div>';
            }
            html += '<div><div class="qpl-kv__label">Messages</div><div class="qpl-kv__val">' + escapeHtml(whatsapp.total_messages) + (whatsapp.last_message_human ? ' · last ' + escapeHtml(whatsapp.last_message_human) : '') + '</div></div>';
            html += '</div>';
        }

        if (providerGroups && providerGroups.length) {
            html += '<div class="qpl-chip-row">'
                + '<span class="qpl-kv__label" style="margin-right:4px;">Provider WA Groups:</span>';
            providerGroups.forEach(function (g) {
                html += '<span class="qpl-mini-chip">' + escapeHtml(g.group_name) + '</span>';
            });
            html += '</div>';
        }

        html += '</div></div>';
        return html;
    }

    function renderAvatar(data, primaryTone) {
        var initials = escapeHtml(initialsFor(data.display_name));
        var fallbackHtml = '<span class="qpl-avatar qpl-avatar--' + escapeHtml(primaryTone) + '">' + initials + '</span>';
        if (data.avatar_url) {
            return '<img src="' + escapeHtml(data.avatar_url) + '" alt="' + escapeHtml(data.display_name || '') + '" class="qpl-avatar-img" onerror="this.style.display=\'none\';if(this.nextElementSibling){this.nextElementSibling.classList.remove(\'d-none\');}">'
                + '<span class="qpl-avatar qpl-avatar--' + escapeHtml(primaryTone) + ' d-none">' + initials + '</span>';
        }
        return fallbackHtml;
    }

    function renderProfileCard(shell, data) {
        var turbo = linkAttrs(shell);
        var primaryTone = (data.classifications && data.classifications[0] && data.classifications[0].tone) || 'slate';

        var html = '<div class="qpl-top-card qpl-top-card--profile">';
        html += '<div class="qpl-top-card__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">badge</span> Profile Details</span>'
            + '<div class="d-flex align-items-center gap-1 flex-wrap">';
        if (data.provider) {
            var p = data.provider;
            var pTone = p.is_suspended ? 'red' : (p.is_approved ? (p.is_active ? 'green' : 'amber') : 'amber');
            var pStatus = p.is_suspended ? 'Suspended' : (p.approval_status + (p.is_approved ? (p.is_active ? ' · Active' : ' · Inactive') : ''));
            html += '<span class="qpl-badge qpl-badge--' + pTone + '">' + escapeHtml(pStatus) + '</span>';
        } else if (data.customer) {
            html += '<span class="qpl-badge qpl-badge--' + (data.customer.is_active ? 'green' : 'red') + '">' + (data.customer.is_active ? 'Active' : 'Inactive') + '</span>';
        } else if (data.staff) {
            html += '<span class="qpl-badge qpl-badge--slate">' + escapeHtml(data.staff.role || 'Staff') + '</span>';
        }
        html += '</div></div>';

        html += '<div class="qpl-top-card__body">';
        html += '<div class="qpl-profile-top">';
        html += renderAvatar(data, primaryTone);
        html += '<div class="qpl-identity__main">';
        html += '<div class="qpl-identity__top">'
            + '<h6 class="qpl-name">' + escapeHtml(data.display_name) + '</h6>'
            + '<span class="qpl-phone-line">' + escapeHtml(data.display_phone) + copyButtonHtml(shell, data.display_phone) + '</span>'
            + '</div>';
        html += '<div class="qpl-badges">';
        (data.classifications || []).forEach(function (badge) {
            html += '<span class="qpl-badge qpl-badge--' + escapeHtml(badge.tone || 'slate') + '">' + escapeHtml(badge.label) + '</span>';
        });
        html += '</div></div></div>';

        // Key profile fields merged compactly (Provider / Customer / Staff / Lead / WhatsApp)
        var meta = [];
        if (data.provider) {
            var prov = data.provider;
            if (prov.contact_person_name && prov.contact_person_name !== data.display_name) {
                meta.push({ label: 'Contact', val: prov.contact_person_name });
            }
            if (prov.zone) meta.push({ label: 'Area', val: prov.zone });
            if (prov.order_count != null || prov.avg_rating > 0) {
                var ratingStr = prov.avg_rating > 0 ? ('★ ' + prov.avg_rating + ' (' + prov.rating_count + ') · ') : '';
                meta.push({ label: 'Orders', val: ratingStr + (prov.order_count || 0) });
            }
            if (prov.serviceman && prov.serviceman.name) {
                meta.push({ label: 'Serviceman', val: prov.serviceman.name });
            }
        }
        if (data.customer) {
            var cust = data.customer;
            if (cust.email) meta.push({ label: 'Email', val: cust.email });
            if (cust.addresses && cust.addresses.length) {
                var a = cust.addresses[0];
                meta.push({ label: 'Address', val: (a.label ? a.label + ': ' : '') + a.address });
            }
        }
        if (data.staff) {
            if (data.staff.email) meta.push({ label: 'Email', val: data.staff.email });
        }
        if (!data.provider && !data.customer && !data.staff && data.leads && data.leads.items && data.leads.items.length) {
            var topLead = data.leads.items[0];
            if (topLead.handler) meta.push({ label: 'Handler', val: topLead.handler });
            if (topLead.source) meta.push({ label: 'Source', val: topLead.source });
        }
        if (data.whatsapp && data.whatsapp.handled_by) {
            meta.push({ label: 'WA Handler', val: data.whatsapp.handled_by });
        }

        if (meta.length) {
            html += '<div class="qpl-profile-meta">';
            meta.slice(0, 4).forEach(function (m) {
                html += '<span class="qpl-profile-meta__item"><span class="qpl-profile-meta__label">' + escapeHtml(m.label) + ':</span> <span class="qpl-profile-meta__val">' + escapeHtml(m.val) + '</span></span>';
            });
            html += '</div>';
        }

        if (data.matched_via_alternate || (data.other_phones && data.other_phones.length)) {
            html += '<div class="qpl-alt-note">';
            if (data.matched_via_alternate) {
                html += '<span class="qpl-badge qpl-badge--amber">Alt #' + (data.owner_label ? ' of ' + escapeHtml(data.owner_label) : '') + '</span>';
            }
            if (data.other_phones && data.other_phones.length) {
                html += '<span>Linked:</span>';
                data.other_phones.forEach(function (p) {
                    html += '<span class="qpl-alt-pill">' + escapeHtml(p.display) + copyButtonHtml(shell, p.display) + '</span>';
                });
            }
            html += '</div>';
        }

        if (data.provider_groups && data.provider_groups.length) {
            html += '<div class="qpl-chip-row" style="margin-top:0;">'
                + '<span class="qpl-profile-meta__label" style="margin-right:3px;">WA Groups:</span>';
            data.provider_groups.forEach(function (g) {
                html += '<span class="qpl-mini-chip">' + escapeHtml(g.group_name) + '</span>';
            });
            html += '</div>';
        }

        if (data.quick_actions && data.quick_actions.length) {
            html += '<div class="qpl-profile-actions">';
            data.quick_actions.forEach(function (act) {
                html += '<a href="' + escapeHtml(act.url) + '" class="qpl-action-btn qpl-action-btn--' + escapeHtml(act.tone || 'slate') + '"' + turbo + '>'
                    + '<span class="material-symbols-outlined">' + escapeHtml(act.icon || 'open_in_new') + '</span>'
                    + '<span>' + escapeHtml(act.label) + '</span></a>';
            });
            html += '</div>';
        }

        html += '</div></div>';
        return html;
    }

    function renderLastCallCard(shell, data) {
        var call = data.last_call;
        var stats = data.call_stats;
        var turbo = linkAttrs(shell);
        var hasPerm = data.permissions && (data.permissions.lead_view || data.permissions.booking_view);

        var cardTone = '';
        var badgeTone = 'amber';
        if (call) {
            if (call.outcome === 'missed' && call.direction !== 'OUTBOUND') {
                cardTone = ' qpl-top-card--call-missed';
                badgeTone = 'red';
            } else if (call.outcome === 'answered') {
                cardTone = ' qpl-top-card--call-answered';
                badgeTone = 'green';
            } else {
                cardTone = ' qpl-top-card--call-other';
            }
        }

        var html = '<div class="qpl-top-card qpl-top-card--call' + cardTone + '">';
        html += '<div class="qpl-top-card__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">call</span> Last Call</span>'
            + '<div class="d-flex align-items-center gap-1 flex-wrap">';
        if (call) {
            html += callSourceBadgeHtml(call);
            html += '<span class="qpl-badge qpl-badge--' + badgeTone + '">' + escapeHtml(call.direction_label + ' · ' + call.outcome_label) + '</span>';
            if (call.wrapup_pending && call.wrapup_url) {
                html += '<a href="' + escapeHtml(call.wrapup_url) + '" class="qpl-badge qpl-badge--red text-decoration-none"' + turbo + '>Wrap-up</a>';
            }
            if (call.url) {
                html += '<a href="' + escapeHtml(call.url) + '" class="qpl-row__link" style="font-size:10.5px;"' + turbo + '>Open →</a>';
            }
        }
        html += '</div></div>';

        html += '<div class="qpl-top-card__body">';
        if (!hasPerm) {
            html += '<div class="qpl-top-card__empty">No call view permission.</div>';
        } else if (!call) {
            html += '<div class="qpl-top-card__empty"><span class="material-symbols-outlined" style="font-size:16px;">call_end</span><span>No calls recorded yet.</span></div>';
        } else {
            html += '<div class="qpl-last-call__meta">';
            html += '<span><span class="material-symbols-outlined">schedule</span>' + escapeHtml(call.at_label) + (call.at_human ? ' (' + escapeHtml(call.at_human) + ')' : '') + '</span>';
            if (call.duration_label && call.duration_label !== '—') {
                html += '<span><span class="material-symbols-outlined">timer</span>' + escapeHtml(call.duration_label) + '</span>';
            }
            if (call.agent_name) {
                html += '<span><span class="material-symbols-outlined">support_agent</span>' + escapeHtml(call.agent_name) + '</span>';
            }
            if (call.conference_label) {
                html += '<span><span class="material-symbols-outlined">groups</span>' + escapeHtml(call.conference_label) + '</span>';
            }
            if (call.linked_label) {
                if (call.linked_url) {
                    html += '<span><span class="material-symbols-outlined">link</span><a href="' + escapeHtml(call.linked_url) + '" class="qpl-row__link"' + turbo + '>' + escapeHtml(call.linked_label) + '</a></span>';
                } else {
                    html += '<span><span class="material-symbols-outlined">link</span>' + escapeHtml(call.linked_label) + '</span>';
                }
            }
            if (call.has_recording) {
                html += '<span class="qpl-badge qpl-badge--slate"><span class="material-symbols-outlined" style="font-size:11px;">graphic_eq</span> Recording</span>';
            }
            html += '</div>';

            var noteText = call.remarks || call.summary || '';
            if (noteText) {
                html += '<div class="qpl-last-call__note" style="margin-top:0;">' + escapeHtml(noteText) + '</div>';
            }

            if (stats && stats.total > 0) {
                var totalTitle = (stats.superfone_total != null || stats.manual_total != null)
                    ? ' title="Superfone: ' + escapeHtml(stats.superfone_total || 0) + ' · Manual: ' + escapeHtml(stats.manual_total || 0) + '"'
                    : '';
                html += '<div class="qpl-call-stats" style="margin-top:auto;">'
                    + '<span class="qpl-stat-pill"' + totalTitle + '>Total <strong>' + escapeHtml(stats.total) + '</strong></span>'
                    + '<span class="qpl-stat-pill">Ans <strong>' + escapeHtml(stats.answered) + '</strong></span>'
                    + '<span class="qpl-stat-pill">Miss <strong>' + escapeHtml(stats.missed) + '</strong></span>'
                    + '<span class="qpl-stat-pill">Out <strong>' + escapeHtml(stats.outbound) + '</strong></span>'
                    + (stats.manual_total > 0 ? '<span class="qpl-stat-pill">Manual <strong>' + escapeHtml(stats.manual_total) + '</strong></span>' : '')
                    + '</div>';
            }
        }
        html += '</div></div>';
        return html;
    }

    function renderLastMessageCard(shell, data) {
        var hasPerm = data.permissions && data.permissions.whatsapp_chat_view;
        var wa = hasPerm ? data.whatsapp : null;
        var userMsg = wa && wa.last_user_message ? wa.last_user_message : null;
        var aiMsg = wa && wa.last_ai_message ? wa.last_ai_message : null;
        var outMsg = wa && wa.last_outbound_message ? wa.last_outbound_message : null;
        var turbo = linkAttrs(shell);

        var html = '<div class="qpl-top-card qpl-top-card--msg">';
        html += '<div class="qpl-top-card__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">forum</span> Last Message</span>'
            + '<div class="d-flex align-items-center gap-1 flex-wrap">';
        if (wa) {
            if (wa.ai_message_count > 0) {
                html += '<span class="qpl-badge qpl-badge--ai"><span class="material-symbols-outlined" style="font-size:11px;">smart_toy</span> ' + escapeHtml(wa.ai_message_count) + ' AI</span>';
            }
            if (wa.unread_count > 0) {
                html += '<span class="qpl-badge qpl-badge--red">' + escapeHtml(wa.unread_count) + ' Unread</span>';
            }
            if (wa.url) {
                html += '<a href="' + escapeHtml(wa.url) + '" class="qpl-row__link" style="font-size:10.5px;"' + turbo + '>Chat →</a>';
            }
        }
        html += '<button type="button" class="qpl-close-btn js-qpl-close" style="width:22px;height:22px;" title="Close" aria-label="Close"><span class="material-symbols-outlined" style="font-size:14px;">close</span></button>';
        html += '</div></div>';

        html += '<div class="qpl-top-card__body">';
        if (!hasPerm) {
            html += '<div class="qpl-top-card__empty">No WhatsApp view permission.</div>';
        } else if (!userMsg && !aiMsg && !outMsg) {
            html += '<div class="qpl-top-card__empty"><span class="material-symbols-outlined" style="font-size:16px;">chat_bubble_outline</span><span>No WhatsApp / AI messages yet.</span></div>';
        } else {
            html += '<div class="qpl-msg-stack">';
            if (userMsg) {
                html += '<div class="qpl-wa-bubble qpl-wa-bubble--user">'
                    + '<div class="qpl-wa-bubble__top">'
                    + '<span class="qpl-wa-bubble__who"><span class="material-symbols-outlined">chat</span> Last User Message</span>'
                    + '<span class="qpl-tl-time" title="' + escapeHtml(userMsg.at_label || '') + '">' + escapeHtml(userMsg.at_human || userMsg.at_label || '') + '</span>'
                    + '</div>'
                    + '<div class="qpl-wa-bubble__text">' + escapeHtml(userMsg.text || '') + '</div>'
                    + '</div>';
            }
            if (aiMsg) {
                html += '<div class="qpl-wa-bubble qpl-wa-bubble--ai">'
                    + '<div class="qpl-wa-bubble__top">'
                    + '<span class="qpl-wa-bubble__who"><span class="material-symbols-outlined">smart_toy</span> Last AI Reply</span>'
                    + '<span class="qpl-tl-time" title="' + escapeHtml(aiMsg.at_label || '') + '">' + escapeHtml(aiMsg.at_human || aiMsg.at_label || '') + '</span>'
                    + '</div>'
                    + '<div class="qpl-wa-bubble__text">' + escapeHtml(aiMsg.text || '') + '</div>'
                    + '</div>';
            } else if (outMsg) {
                html += '<div class="qpl-wa-bubble qpl-wa-bubble--staff">'
                    + '<div class="qpl-wa-bubble__top">'
                    + '<span class="qpl-wa-bubble__who"><span class="material-symbols-outlined">support_agent</span> Last Staff Reply' + (outMsg.sender_label ? ' · ' + escapeHtml(outMsg.sender_label) : '') + '</span>'
                    + '<span class="qpl-tl-time" title="' + escapeHtml(outMsg.at_label || '') + '">' + escapeHtml(outMsg.at_human || outMsg.at_label || '') + '</span>'
                    + '</div>'
                    + '<div class="qpl-wa-bubble__text">' + escapeHtml(outMsg.text || '') + '</div>'
                    + '</div>';
            }
            html += '</div>';
        }
        html += '</div></div>';
        return html;
    }

    function renderTimelineItemsHtml(items, turbo) {
        var html = '';
        items.forEach(function (item) {
            var iconTone = item.tone ? ' qpl-tl-icon--' + escapeHtml(item.tone) : '';
            html += '<div class="qpl-tl-item js-qpl-tl-item" data-category="' + escapeHtml(item.category || 'note') + '">';
            html += '<span class="qpl-tl-icon' + iconTone + '" aria-hidden="true"><span class="material-symbols-outlined">' + escapeHtml(item.icon || 'history') + '</span></span>';
            html += '<div class="qpl-tl-body">';
            html += '<div class="qpl-tl-top">'
                + '<span class="qpl-tl-badge">' + escapeHtml(item.badge || '') + '</span>'
                + '<span class="qpl-tl-time" title="' + escapeHtml(item.at_label || '') + '">' + escapeHtml(item.at_human || item.at_label || '—') + '</span>'
                + '</div>';

            var subParts = [];
            if (item.title) subParts.push(item.title);
            if (item.actor) subParts.push('By ' + item.actor);
            if (item.context) subParts.push(item.context);
            if (item.at_label && item.at_human) subParts.push(item.at_label);

            html += '<div class="qpl-tl-sub">';
            if (subParts.length) {
                html += '<span>' + escapeHtml(subParts.join(' · ')) + '</span>';
            }
            if (item.url) {
                html += '<a href="' + escapeHtml(item.url) + '" class="qpl-row__link" style="font-size:10.5px;"' + turbo + '>View →</a>';
            }
            html += '</div>';

            if (item.body) {
                html += '<div class="qpl-tl-text">' + escapeHtml(item.body) + '</div>';
            }
            html += '</div></div>';
        });
        return html;
    }

    function renderInteractionsSection(shell, data) {
        var list = Array.isArray(data.interactions) ? data.interactions : [];
        var turbo = linkAttrs(shell);

        // Split into Call/Follow-up/Note history vs WhatsApp/AI Message history
        var callItems = list.filter(function (item) {
            return item.category !== 'whatsapp';
        });

        var msgItems = [];
        var wa = data.whatsapp;
        var waUrl = wa && wa.url ? wa.url : null;
        if (wa && Array.isArray(wa.recent_messages) && wa.recent_messages.length) {
            msgItems = wa.recent_messages.map(function (m) {
                var isIn = !!m.is_inbound;
                var isAi = !!m.is_ai;
                return {
                    category: 'whatsapp',
                    icon: isIn ? 'chat' : (isAi ? 'smart_toy' : 'forum'),
                    tone: isIn ? 'whatsapp' : (isAi ? 'ai' : 'info'),
                    badge: isIn ? 'WhatsApp · User' : (isAi ? 'WhatsApp · AI' : 'WhatsApp · Staff'),
                    title: isIn ? 'User message' : (isAi ? 'AI reply' : 'Staff reply'),
                    actor: !isIn ? (m.sender_label || null) : null,
                    context: null,
                    body: m.text || '',
                    at_label: m.at_label || '—',
                    at_human: m.at_human || null,
                    url: waUrl
                };
            });
        } else {
            msgItems = list.filter(function (item) {
                return item.category === 'whatsapp';
            });
        }

        var callCounts = { all: callItems.length, call: 0, followup: 0, note: 0 };
        callItems.forEach(function (item) {
            if (callCounts[item.category] != null) {
                callCounts[item.category]++;
            }
        });

        var html = '<div class="qpl-section qpl-section--full">'
            + '<div class="qpl-section__head">'
            + '<span class="qpl-section__title"><span class="material-symbols-outlined">history</span> Last Interactions</span>'
            + '<div class="d-flex align-items-center gap-1">'
            + '<span class="qpl-badge qpl-badge--slate">Calls &amp; Notes (' + escapeHtml(callItems.length) + ')</span>'
            + '<span class="qpl-badge qpl-badge--whatsapp">Messages (' + escapeHtml(msgItems.length) + ')</span>'
            + '</div></div>';

        html += '<div class="qpl-interactions-split">';

        // Internal Box 1: Call & Follow-up History
        html += '<div class="qpl-subbox js-qpl-call-box">'
            + '<div class="qpl-subbox__head">'
            + '<span class="qpl-subbox__title"><span class="material-symbols-outlined">call</span> Call History (' + escapeHtml(callItems.length) + ')</span>'
            + '<div class="qpl-filter-pills">';
        var callPills = [
            { key: 'all', label: 'All' },
            { key: 'call', label: 'Calls (' + callCounts.call + ')' },
            { key: 'followup', label: 'Follow-ups (' + callCounts.followup + ')' },
            { key: 'note', label: 'Notes (' + callCounts.note + ')' }
        ];
        if (callItems.length > 0) {
            callPills.forEach(function (p) {
                if (p.key !== 'all' && callCounts[p.key] === 0) {
                    return;
                }
                html += '<button type="button" class="qpl-filter-pill js-qpl-tl-filter' + (p.key === 'all' ? ' is-active' : '') + '" data-category="' + p.key + '">' + escapeHtml(p.label) + '</button>';
            });
        }
        html += '</div></div>';

        if (!callItems.length) {
            html += '<div class="qpl-subbox__empty">No call or follow-up history found.</div>';
        } else {
            html += '<div class="qpl-subbox__body">' + renderTimelineItemsHtml(callItems, turbo) + '</div>';
        }
        html += '</div>';

        // Internal Box 2: Message History (User + AI + Staff)
        html += '<div class="qpl-subbox js-qpl-msg-box">'
            + '<div class="qpl-subbox__head">'
            + '<span class="qpl-subbox__title"><span class="material-symbols-outlined">forum</span> Message History (' + escapeHtml(msgItems.length) + ')</span>'
            + (waUrl ? '<a href="' + escapeHtml(waUrl) + '" class="qpl-row__link" style="font-size:10.5px;"' + turbo + '>Open Chat →</a>' : '')
            + '</div>';

        if (!msgItems.length) {
            html += '<div class="qpl-subbox__empty">No WhatsApp / AI message history found.</div>';
        } else {
            html += '<div class="qpl-subbox__body">' + renderTimelineItemsHtml(msgItems, turbo) + '</div>';
        }
        html += '</div>';

        html += '</div></div>';
        return html;
    }

    function renderResult(shell, data) {
        var resultEl = shell.querySelector('.js-qpl-result');
        if (!resultEl) {
            return;
        }

        if (!data.found) {
            var html = '<div class="qpl-top-row" style="padding-bottom:12px;">'
                + renderProfileCard(shell, data)
                + '<div class="qpl-top-card" style="grid-column: span 2;">'
                + '<div class="qpl-top-card__head">'
                + '<span class="qpl-section__title"><span class="material-symbols-outlined">person_off</span> No Existing Records</span>'
                + '<button type="button" class="qpl-close-btn js-qpl-close" style="width:22px;height:22px;" title="Close" aria-label="Close"><span class="material-symbols-outlined" style="font-size:14px;">close</span></button>'
                + '</div>'
                + '<div class="qpl-top-card__empty" style="flex-direction:column;gap:4px;">'
                + '<strong style="color:#334155;">No records found for ' + escapeHtml(data.display_phone) + '.</strong>'
                + '<span>No matching lead, provider, customer, booking, call, or WhatsApp thread exists in the system.</span>'
                + '</div></div></div>';
            resultEl.innerHTML = html;
            resultEl.classList.remove('d-none');
            return;
        }

        var topRowHtml = '<div class="qpl-top-row">'
            + renderProfileCard(shell, data)
            + renderLastCallCard(shell, data)
            + renderLastMessageCard(shell, data)
            + '</div>';

        var leftHtml = ''
            + renderLeadsSection(shell, data.leads, data.permissions)
            + renderBookingsSection(shell, data.bookings, data.permissions);

        var rightHtml = renderInteractionsSection(shell, data);

        var gridHtml = '<div class="qpl-grid">';
        if (leftHtml) {
            gridHtml += '<div class="qpl-col qpl-col--left">' + leftHtml + '</div>';
            gridHtml += '<div class="qpl-col qpl-col--right">' + rightHtml + '</div>';
        } else {
            gridHtml += '<div class="qpl-col qpl-col--right" style="grid-column: 1 / -1;">' + rightHtml + '</div>';
        }
        gridHtml += '</div>';

        resultEl.innerHTML = topRowHtml + gridHtml;
        resultEl.classList.remove('d-none');
    }

    function setLoading(shell, isLoading) {
        var loadingEl = shell.querySelector('.js-qpl-loading');
        var submitBtn = shell.querySelector('.js-qpl-submit');
        if (loadingEl) loadingEl.classList.toggle('d-none', !isLoading);
        if (submitBtn) submitBtn.disabled = !!isLoading;
    }

    function showError(shell, message) {
        var errorEl = shell.querySelector('.js-qpl-error');
        var textEl = shell.querySelector('.js-qpl-error-text');
        if (textEl) textEl.textContent = message || 'Unable to look up this number.';
        if (errorEl) errorEl.classList.remove('d-none');
    }

    function hideError(shell) {
        var errorEl = shell.querySelector('.js-qpl-error');
        if (errorEl) errorEl.classList.add('d-none');
    }

    function updateClearVisibility(shell) {
        var input = shell.querySelector('.js-qpl-input');
        var clearBtn = shell.querySelector('.js-qpl-clear');
        if (input && clearBtn) {
            clearBtn.classList.toggle('d-none', input.value.trim() === '');
        }
    }

    function normalizeLookupDigits(val) {
        var d = digitsOnly(val);
        return d.length >= 10 ? d.slice(-10) : d;
    }

    function clearPendingTimers() {
        if (suggestTimer) {
            clearTimeout(suggestTimer);
            suggestTimer = null;
        }
        if (autoSearchTimer) {
            clearTimeout(autoSearchTimer);
            autoSearchTimer = null;
        }
    }

    function hideSuggestions(shell) {
        if (!shell) {
            return;
        }
        var box = shell.querySelector('.js-qpl-suggest');
        var input = shell.querySelector('.js-qpl-input');
        if (box) {
            box.classList.add('d-none');
            box.innerHTML = '';
        }
        if (input) {
            input.setAttribute('aria-expanded', 'false');
        }
        shell.__qplSuggestItems = [];
        shell.__qplSuggestIndex = -1;
    }

    function highlightPhoneDigits(displayPhone, query) {
        var needle = digitsOnly(query);
        if (needle.length > 10) {
            needle = needle.slice(-10);
        } else if (needle.length >= 5 && needle.indexOf('91') === 0 && String(query || '').trim().indexOf('+') === 0) {
            needle = needle.slice(2);
        } else if (needle.length > 3 && needle.indexOf('0') === 0) {
            var trimmed = needle.replace(/^0+/, '');
            if (trimmed.length >= 3) {
                needle = trimmed;
            }
        }
        var text = String(displayPhone || '');
        if (!needle) {
            return escapeHtml(text);
        }
        var idx = text.indexOf(needle);
        if (idx === -1) {
            return escapeHtml(text);
        }
        return escapeHtml(text.slice(0, idx))
            + '<mark>' + escapeHtml(text.slice(idx, idx + needle.length)) + '</mark>'
            + escapeHtml(text.slice(idx + needle.length));
    }

    function setActiveSuggestion(shell, nextIndex) {
        var box = shell.querySelector('.js-qpl-suggest');
        if (!box) {
            return;
        }
        var rows = box.querySelectorAll('.js-qpl-suggest-item');
        if (!rows.length) {
            shell.__qplSuggestIndex = -1;
            return;
        }
        if (nextIndex < 0) {
            nextIndex = rows.length - 1;
        } else if (nextIndex >= rows.length) {
            nextIndex = 0;
        }
        shell.__qplSuggestIndex = nextIndex;
        rows.forEach(function (row, idx) {
            var active = idx === nextIndex;
            row.classList.toggle('is-active', active);
            row.setAttribute('aria-selected', active ? 'true' : 'false');
            if (active && typeof row.scrollIntoView === 'function') {
                row.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function renderSuggestions(shell, items, rawQuery) {
        var box = shell.querySelector('.js-qpl-suggest');
        var input = shell.querySelector('.js-qpl-input');
        if (!box) {
            return;
        }
        if (!Array.isArray(items) || !items.length) {
            hideSuggestions(shell);
            return;
        }

        shell.__qplSuggestItems = items;
        shell.__qplSuggestIndex = -1;

        var html = '<div class="qpl-suggest__list">';
        items.forEach(function (item, idx) {
            var badges = '';
            (item.roles || []).forEach(function (r) {
                badges += '<span class="qpl-badge qpl-badge--' + escapeHtml(r.tone || 'slate') + '">' + escapeHtml(r.label) + '</span>';
            });
            var phoneHtml = highlightPhoneDigits(item.display_phone || item.digits, rawQuery);
            var subHtml = item.subtitle
                ? '<span>·</span><span class="qpl-suggest__sub">' + escapeHtml(item.subtitle) + '</span>'
                : '';

            html += '<button type="button" role="option" aria-selected="false" class="qpl-suggest__item js-qpl-suggest-item" data-index="' + idx + '" data-phone="' + escapeHtml(item.digits) + '">'
                + '<span class="qpl-suggest__avatar">' + escapeHtml(initialsFor(item.name)) + '</span>'
                + '<span class="qpl-suggest__main">'
                + '<span class="qpl-suggest__top">'
                + '<span class="qpl-suggest__name">' + escapeHtml(item.name || 'Unknown Caller') + '</span>'
                + badges
                + '</span>'
                + '<span class="qpl-suggest__bottom">'
                + '<span class="qpl-suggest__phone">' + phoneHtml + '</span>'
                + subHtml
                + '</span>'
                + '</span>'
                + '</button>';
        });
        html += '</div>';
        html += '<div class="qpl-suggest__foot">'
            + '<span>Quick pick · click or press Enter</span>'
            + '<span>' + items.length + ' match' + (items.length === 1 ? '' : 'es') + '</span>'
            + '</div>';

        box.innerHTML = html;
        box.classList.remove('d-none');
        if (input) {
            input.setAttribute('aria-expanded', 'true');
        }
    }

    function fetchSuggestions(shell, rawQuery) {
        var suggestUrl = shell.getAttribute('data-suggest-url');
        var input = shell.querySelector('.js-qpl-input');
        if (!suggestUrl || !input) {
            return;
        }
        var trimmed = String(rawQuery || '').trim();
        if (digitsOnly(trimmed).length < 3) {
            hideSuggestions(shell);
            return;
        }

        if (suggestAbort && typeof suggestAbort.abort === 'function') {
            suggestAbort.abort();
        }
        suggestAbort = typeof AbortController === 'function' ? new AbortController() : null;

        fetch(suggestUrl + '?q=' + encodeURIComponent(trimmed), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            signal: suggestAbort ? suggestAbort.signal : undefined
        })
            .then(function (response) {
                return response.ok ? response.json().catch(function () { return {}; }) : {};
            })
            .then(function (body) {
                // Only render if input still holds the same value and user didn't close/blur
                if (!input || String(input.value || '').trim() !== trimmed) {
                    return;
                }
                if (document.activeElement !== input) {
                    return;
                }
                var items = body && Array.isArray(body.data) ? body.data : [];
                renderSuggestions(shell, items, trimmed);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') {
                    return;
                }
                hideSuggestions(shell);
            });
    }

    function runLookup(shell, rawPhone) {
        var phone = String(rawPhone || '').trim();
        var digits = digitsOnly(phone);
        clearPendingTimers();
        if (suggestAbort && typeof suggestAbort.abort === 'function') {
            suggestAbort.abort();
        }
        hideSuggestions(shell);
        hideError(shell);

        if (!phone) {
            showError(shell, 'Enter a phone number to search.');
            return;
        }
        if (digits.length < 7) {
            showError(shell, 'Enter at least 7 digits of the phone number.');
            return;
        }

        var url = shell.getAttribute('data-lookup-url');
        if (!url) {
            return;
        }

        if (activeAbort && typeof activeAbort.abort === 'function') {
            activeAbort.abort();
        }
        activeAbort = typeof AbortController === 'function' ? new AbortController() : null;

        shell.__qplLastLookupDigits = normalizeLookupDigits(phone);
        setLoading(shell, true);

        fetch(url + '?phone=' + encodeURIComponent(phone), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            signal: activeAbort ? activeAbort.signal : undefined
        })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (body) {
                    return { ok: response.ok, body: body };
                });
            })
            .then(function (res) {
                if (!res.ok || !res.body || !res.body.data) {
                    showError(shell, (res.body && res.body.message) || 'Could not look up that phone number.');
                    return;
                }
                var data = res.body.data;
                shell.__qplLastLookupDigits = data.digits || normalizeLookupDigits(phone);
                renderResult(shell, data);
                saveRecent(data.digits, data.display_phone, data.display_name);
                document.querySelectorAll('.js-quick-phone-lookup').forEach(renderRecents);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') {
                    return;
                }
                showError(shell, 'Network error while fetching caller details. Please try again.');
            })
            .finally(function () {
                setLoading(shell, false);
            });
    }

    function isMacPlatform() {
        var platform = (navigator.userAgentData && navigator.userAgentData.platform)
            || navigator.platform
            || navigator.userAgent
            || '';
        return /mac|iphone|ipad|ipod/i.test(platform);
    }

    function updateFabShortcutHint() {
        var fab = document.getElementById('qpl-floating-btn');
        if (!fab) {
            return;
        }
        var isMac = isMacPlatform();
        var badge = fab.querySelector('.js-qpl-fab-kbd') || fab.querySelector('.qpl-fab__kbd');
        if (badge) {
            badge.textContent = isMac ? 'Opt+P' : 'Alt+P';
        }
        var baseTitle = fab.getAttribute('data-title-base') || fab.getAttribute('aria-label') || 'Quick Number Search';
        fab.setAttribute('title', baseTitle + (isMac ? ' (Option+P / ⌥P)' : ' (Alt+P)'));
    }

    function hydrateAll() {
        document.querySelectorAll('.js-quick-phone-lookup').forEach(function (shell) {
            renderRecents(shell);
            updateClearVisibility(shell);
        });
        updateFabShortcutHint();
        initDraggableFab();
    }
    window.__pkQuickPhoneLookupHydrate = hydrateAll;

    document.addEventListener('submit', function (event) {
        var form = event.target && event.target.closest ? event.target.closest('.js-qpl-form') : null;
        if (!form) {
            return;
        }
        event.preventDefault();
        var shell = form.closest('.js-quick-phone-lookup');
        var input = form.querySelector('.js-qpl-input');
        if (shell && input) {
            runLookup(shell, input.value);
        }
    });

    document.addEventListener('input', function (event) {
        var input = event.target && event.target.closest ? event.target.closest('.js-qpl-input') : null;
        if (!input) {
            return;
        }
        var shell = input.closest('.js-quick-phone-lookup');
        if (!shell) {
            return;
        }
        updateClearVisibility(shell);
        hideError(shell);
        clearPendingTimers();

        var val = input.value || '';
        var digits = digitsOnly(val);

        if (digits.length === 0) {
            shell.__qplLastLookupDigits = '';
            hideSuggestions(shell);
            return;
        }

        if (digits.length < 3) {
            hideSuggestions(shell);
            return;
        }

        // Debounced quick-pick suggestions while typing (3+ digits)
        suggestTimer = setTimeout(function () {
            fetchSuggestions(shell, input.value);
        }, SUGGEST_DEBOUNCE_MS);

        // Debounced automatic full lookup once a full 10-digit number is entered
        var normDigits = normalizeLookupDigits(val);
        if (digits.length >= 10 && normDigits !== shell.__qplLastLookupDigits) {
            autoSearchTimer = setTimeout(function () {
                if (digitsOnly(input.value).length >= 10) {
                    runLookup(shell, input.value);
                }
            }, AUTOSEARCH_DEBOUNCE_MS);
        }
    });

    document.addEventListener('paste', function (event) {
        var input = event.target && event.target.closest ? event.target.closest('.js-qpl-input') : null;
        if (!input) {
            return;
        }
        var shell = input.closest('.js-quick-phone-lookup');
        if (!shell) {
            return;
        }
        setTimeout(function () {
            updateClearVisibility(shell);
            var d = digitsOnly(input.value);
            if (d.length >= 10) {
                runLookup(shell, input.value);
            } else if (d.length >= 3) {
                fetchSuggestions(shell, input.value);
            }
        }, 20);
    });

    document.addEventListener('focusin', function (event) {
        var input = event.target && event.target.closest ? event.target.closest('.js-qpl-input') : null;
        if (!input) {
            return;
        }
        var shell = input.closest('.js-quick-phone-lookup');
        if (!shell) {
            return;
        }
        var d = digitsOnly(input.value);
        if (d.length >= 3 && d.length < 10) {
            fetchSuggestions(shell, input.value);
        }
    });

    document.addEventListener('keydown', function (event) {
        var input = event.target && event.target.closest ? event.target.closest('.js-qpl-input') : null;
        if (!input) {
            return;
        }
        var shell = input.closest('.js-quick-phone-lookup');
        if (!shell) {
            return;
        }

        var box = shell.querySelector('.js-qpl-suggest');
        var suggestOpen = box && !box.classList.contains('d-none') && Array.isArray(shell.__qplSuggestItems) && shell.__qplSuggestItems.length > 0;

        if (event.key === 'ArrowDown' && suggestOpen) {
            event.preventDefault();
            var nextDown = typeof shell.__qplSuggestIndex === 'number' ? shell.__qplSuggestIndex + 1 : 0;
            setActiveSuggestion(shell, nextDown);
            return;
        }

        if (event.key === 'ArrowUp' && suggestOpen) {
            event.preventDefault();
            var nextUp = typeof shell.__qplSuggestIndex === 'number' && shell.__qplSuggestIndex >= 0
                ? shell.__qplSuggestIndex - 1
                : shell.__qplSuggestItems.length - 1;
            setActiveSuggestion(shell, nextUp);
            return;
        }

        if (event.key === 'Enter' && suggestOpen && typeof shell.__qplSuggestIndex === 'number' && shell.__qplSuggestIndex >= 0) {
            var picked = shell.__qplSuggestItems[shell.__qplSuggestIndex];
            if (picked && picked.digits) {
                event.preventDefault();
                input.value = picked.digits;
                updateClearVisibility(shell);
                runLookup(shell, picked.digits);
                return;
            }
        }

        if (event.key !== 'Escape') {
            return;
        }

        if (suggestOpen) {
            hideSuggestions(shell);
            return;
        }

        var resultEl = shell.querySelector('.js-qpl-result');
        if (resultEl && !resultEl.classList.contains('d-none')) {
            resultEl.classList.add('d-none');
            hideError(shell);
        } else {
            input.value = '';
            shell.__qplLastLookupDigits = '';
            updateClearVisibility(shell);
            hideError(shell);
        }
    });

    document.addEventListener('mousedown', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        var suggestItem = target.closest('.js-qpl-suggest-item');
        if (suggestItem) {
            event.preventDefault();
            var shell = suggestItem.closest('.js-quick-phone-lookup');
            var phone = suggestItem.getAttribute('data-phone') || '';
            if (shell && phone) {
                var input = shell.querySelector('.js-qpl-input');
                if (input) {
                    input.value = phone;
                }
                updateClearVisibility(shell);
                runLookup(shell, phone);
            }
            return;
        }

        if (!target.closest('.qpl-input-wrap')) {
            document.querySelectorAll('.js-quick-phone-lookup').forEach(function (s) {
                hideSuggestions(s);
            });
        }
    });

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        var clearBtn = target.closest('.js-qpl-clear');
        if (clearBtn) {
            var shell = clearBtn.closest('.js-quick-phone-lookup');
            if (shell) {
                clearPendingTimers();
                hideSuggestions(shell);
                shell.__qplLastLookupDigits = '';
                var input = shell.querySelector('.js-qpl-input');
                var resultEl = shell.querySelector('.js-qpl-result');
                if (input) {
                    input.value = '';
                    input.focus();
                }
                if (resultEl) {
                    resultEl.classList.add('d-none');
                    resultEl.innerHTML = '';
                }
                hideError(shell);
                updateClearVisibility(shell);
            }
            return;
        }

        var closeBtn = target.closest('.js-qpl-close');
        if (closeBtn) {
            var closeShell = closeBtn.closest('.js-quick-phone-lookup');
            if (closeShell) {
                var closeResult = closeShell.querySelector('.js-qpl-result');
                if (closeResult) {
                    closeResult.classList.add('d-none');
                }
            }
            return;
        }

        var recentChip = target.closest('.js-qpl-recent-chip');
        if (recentChip) {
            var recentShell = recentChip.closest('.js-quick-phone-lookup');
            var phone = recentChip.getAttribute('data-phone') || '';
            if (recentShell && phone) {
                var recentInput = recentShell.querySelector('.js-qpl-input');
                if (recentInput) {
                    recentInput.value = phone;
                }
                updateClearVisibility(recentShell);
                runLookup(recentShell, phone);
            }
            return;
        }

        var filterPill = target.closest('.js-qpl-tl-filter');
        if (filterPill) {
            var scope = filterPill.closest('.qpl-subbox') || filterPill.closest('.qpl-section');
            if (!scope) {
                return;
            }
            var cat = filterPill.getAttribute('data-category') || 'all';
            scope.querySelectorAll('.js-qpl-tl-filter').forEach(function (btn) {
                btn.classList.toggle('is-active', btn === filterPill);
            });
            scope.querySelectorAll('.js-qpl-tl-item').forEach(function (row) {
                var match = cat === 'all' || row.getAttribute('data-category') === cat;
                row.classList.toggle('d-none', !match);
            });
        }
    });

    function getFloatingModal() {
        return document.getElementById('qpl-floating-modal');
    }

    function openFloatingModal() {
        var modal = getFloatingModal();
        if (!modal) {
            return;
        }
        modal.hidden = false;
        requestAnimationFrame(function () {
            modal.classList.add('is-open');
        });
        document.body.classList.add('qpl-modal-open');

        var shell = modal.querySelector('.js-quick-phone-lookup');
        if (shell) {
            renderRecents(shell);
            updateClearVisibility(shell);
            var input = shell.querySelector('.js-qpl-input');
            if (input) {
                setTimeout(function () {
                    input.focus();
                    if (input.value) {
                        input.select();
                    }
                }, 40);
            }
        }
    }

    function closeFloatingModal() {
        var modal = getFloatingModal();
        if (!modal || modal.hidden) {
            return;
        }
        var shell = modal.querySelector('.js-quick-phone-lookup');
        if (shell) {
            hideSuggestions(shell);
        }
        modal.classList.remove('is-open');
        document.body.classList.remove('qpl-modal-open');
        setTimeout(function () {
            if (!modal.classList.contains('is-open')) {
                modal.hidden = true;
            }
        }, 160);
    }

    window.__pkQuickPhoneLookupOpenModal = openFloatingModal;
    window.__pkQuickPhoneLookupCloseModal = closeFloatingModal;

    var FAB_POS_KEY = 'pk_qpl_fab_pos_v1';
    var FAB_DRAG_THRESHOLD = 5;
    var FAB_EDGE_SNAP = 14;
    var fabSuppressClickUntil = 0;

    function clampFabCoords(fab, x, y) {
        var rect = fab.getBoundingClientRect();
        var w = rect.width || 68;
        var h = rect.height || 66;
        var maxX = Math.max(0, window.innerWidth - w);
        var maxY = Math.max(0, window.innerHeight - h);
        return {
            x: Math.min(Math.max(0, x), maxX),
            y: Math.min(Math.max(0, y), maxY),
            maxX: maxX,
            maxY: maxY
        };
    }

    function applyFabPosition(fab, pos, snapToEdge) {
        if (!fab || !pos) {
            return;
        }
        var clamped = clampFabCoords(fab, pos.x, pos.y);
        var x = clamped.x;
        var y = clamped.y;
        var dock = 'free';

        if (snapToEdge) {
            if (x <= FAB_EDGE_SNAP) {
                x = 0;
                dock = 'left';
            } else if (clamped.maxX - x <= FAB_EDGE_SNAP) {
                x = clamped.maxX;
                dock = 'right';
            }
        } else if (pos.dock === 'left') {
            x = 0;
            dock = 'left';
        } else if (pos.dock === 'right') {
            x = clamped.maxX;
            dock = 'right';
        }

        fab.classList.add('is-positioned');
        fab.classList.toggle('is-dock-left', dock === 'left');
        fab.classList.toggle('is-free', dock === 'free');
        if (dock === 'right') {
            fab.style.left = 'auto';
            fab.style.right = '0px';
        } else {
            fab.style.left = Math.round(x) + 'px';
            fab.style.right = 'auto';
        }
        fab.style.top = Math.round(y) + 'px';

        return { x: Math.round(x), y: Math.round(y), dock: dock };
    }

    function loadSavedFabPosition() {
        try {
            var raw = localStorage.getItem(FAB_POS_KEY);
            if (!raw) return null;
            var parsed = JSON.parse(raw);
            if (parsed && typeof parsed.x === 'number' && typeof parsed.y === 'number') {
                return parsed;
            }
        } catch (e) {}
        return null;
    }

    function saveFabPosition(pos) {
        try {
            localStorage.setItem(FAB_POS_KEY, JSON.stringify(pos));
        } catch (e) {}
    }

    function initDraggableFab() {
        var fab = document.getElementById('qpl-floating-btn');
        if (!fab || fab.__qplDragBound) {
            return;
        }
        fab.__qplDragBound = true;

        var saved = loadSavedFabPosition();
        if (saved) {
            applyFabPosition(fab, saved, false);
        }

        var state = null;

        fab.addEventListener('pointerdown', function (event) {
            if (event.button != null && event.button !== 0) {
                return;
            }
            var rect = fab.getBoundingClientRect();
            state = {
                pointerId: event.pointerId,
                startX: event.clientX,
                startY: event.clientY,
                originX: rect.left,
                originY: rect.top,
                dragging: false
            };
            if (fab.setPointerCapture) {
                try { fab.setPointerCapture(event.pointerId); } catch (e) {}
            }
        });

        fab.addEventListener('pointermove', function (event) {
            if (!state || event.pointerId !== state.pointerId) {
                return;
            }
            var dx = event.clientX - state.startX;
            var dy = event.clientY - state.startY;
            if (!state.dragging) {
                if (Math.hypot(dx, dy) < FAB_DRAG_THRESHOLD) {
                    return;
                }
                state.dragging = true;
                fab.classList.add('is-dragging');
            }
            event.preventDefault();
            applyFabPosition(fab, { x: state.originX + dx, y: state.originY + dy, dock: 'free' }, false);
        });

        function finishDrag(event) {
            if (!state || event.pointerId !== state.pointerId) {
                return;
            }
            var wasDragging = state.dragging;
            var dx = event.clientX - state.startX;
            var dy = event.clientY - state.startY;
            var originX = state.originX;
            var originY = state.originY;
            state = null;

            fab.classList.remove('is-dragging');
            if (fab.releasePointerCapture) {
                try { fab.releasePointerCapture(event.pointerId); } catch (e) {}
            }
            if (wasDragging) {
                fabSuppressClickUntil = Date.now() + 250;
                var finalPos = applyFabPosition(fab, { x: originX + dx, y: originY + dy }, true);
                if (finalPos) {
                    saveFabPosition(finalPos);
                }
            }
        }

        fab.addEventListener('pointerup', finishDrag);
        fab.addEventListener('pointercancel', finishDrag);

        window.addEventListener('resize', function () {
            if (!fab.classList.contains('is-positioned')) {
                return;
            }
            var cur = loadSavedFabPosition();
            if (cur) {
                applyFabPosition(fab, cur, false);
            } else {
                var r = fab.getBoundingClientRect();
                applyFabPosition(fab, { x: r.left, y: r.top }, true);
            }
        });
    }

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        if (target.closest('.js-qpl-fab-open')) {
            event.preventDefault();
            if (Date.now() < fabSuppressClickUntil) {
                return;
            }
            openFloatingModal();
            return;
        }

        if (target.closest('.js-qpl-modal-close')) {
            event.preventDefault();
            closeFloatingModal();
            return;
        }

        var modal = getFloatingModal();
        if (modal && !modal.hidden && target === modal) {
            closeFloatingModal();
            return;
        }

        // Auto-close floating modal when navigating to a linked record
        if (modal && !modal.hidden && modal.contains(target)) {
            var navLink = target.closest('a[href]');
            if (navLink && !navLink.getAttribute('href').startsWith('#') && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
                closeFloatingModal();
            }
        }
    });

    function isQuickSearchShortcut(event) {
        if (!event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
            return false;
        }
        // Use event.code === 'KeyP' so macOS Option+P (which reports event.key === 'π')
        // and non-Latin keyboard layouts trigger reliably alongside Alt+P on Windows/Linux.
        return event.code === 'KeyP'
            || event.key === 'p'
            || event.key === 'P'
            || event.key === 'π'
            || event.keyCode === 80;
    }

    window.addEventListener('keydown', function (event) {
        // Alt+P (Windows/Linux) or Option+P (macOS) toggles floating Quick Number Search modal from anywhere
        if (!isQuickSearchShortcut(event)) {
            return;
        }
        var modal = getFloatingModal();
        if (!modal) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        if (event.repeat) {
            return;
        }
        if (modal.hidden || !modal.classList.contains('is-open')) {
            openFloatingModal();
        } else {
            closeFloatingModal();
        }
    }, true);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            var openModal = getFloatingModal();
            if (openModal && !openModal.hidden) {
                var modalShell = openModal.querySelector('.js-quick-phone-lookup');
                var suggestBox = modalShell ? modalShell.querySelector('.js-qpl-suggest') : null;
                if (suggestBox && !suggestBox.classList.contains('d-none')) {
                    hideSuggestions(modalShell);
                    return;
                }
                closeFloatingModal();
            }
        }
    });

    document.addEventListener('DOMContentLoaded', hydrateAll);
    document.addEventListener('turbo:load', hydrateAll);
    document.addEventListener('turbo:frame-load', hydrateAll);
    hydrateAll();
})();
