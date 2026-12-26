(function () {
    'use strict';

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function humanLabel(tpl) {
        if (tpl && tpl.label) return String(tpl.label);
        var raw = String((tpl && tpl.name) || '');
        return raw.replace(/_+/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); }).trim();
    }

    function tplKey(tpl) {
        return String((tpl && tpl.name) || '') + '|' + String((tpl && tpl.language) || 'en');
    }

    function friendlyFirstName(name) {
        var s = String(name || '').trim();
        if (!s || /^unknown$/i.test(s) || /^\+?\d[\d\s\-()]+$/.test(s)) return '';
        return s.split(/\s+/)[0] || '';
    }

    function highlightPlaceholders(rawText) {
        var escaped = escapeHtml(String(rawText || '').trim());
        return escaped.replace(/\{\{([^{}]+)\}\}/g, function (_m, token) {
            return '<span class="wa-tp-ph">{{' + token + '}}</span>';
        });
    }

    var state = {
        templates: [],
        selected: null,
        filter: 'recommended',
        filterManuallyPicked: false,
        fullMessageMode: false,
        expandedKeys: {},
        panelCollapsed: false,
        previewExpanded: false,
        sessionOpen: false,
        manualOpen: false,
        phone: '',
        contactName: '',
        isProvider: false,
        onBackToText: null,
        bound: false,
        varContext: null,
        varContextCache: {},
        varContextPendingPhone: '',
        selection: { bookingId: '', leadId: '' }
    };

    function els() {
        return {
            shell: document.getElementById('wa-tp-shell'),
            select: document.getElementById('wa-waba-template-select'),
            windowChip: document.getElementById('wa-tp-window-chip'),
            collapsedSummary: document.getElementById('wa-tp-collapsed-summary'),
            collapseBtn: document.getElementById('wa-tp-collapse-btn'),
            backBtn: document.getElementById('wa-tp-back-to-text-btn'),
            selectedBox: document.getElementById('wa-tp-selected'),
            selectedTitle: document.getElementById('wa-tp-selected-title'),
            selectedMeta: document.getElementById('wa-tp-selected-meta'),
            changeBtn: document.getElementById('wa-tp-change-btn'),
            picker: document.getElementById('wa-tp-picker'),
            search: document.getElementById('wa-tp-search'),
            fullMsgBtn: document.getElementById('wa-tp-full-msg-btn'),
            list: document.getElementById('wa-tp-list'),
            ctxBar: document.getElementById('wa-tp-ctx-bar'),
            paramsHost: document.getElementById('wa-waba-template-params'),
            previewWrap: document.getElementById('wa-tp-preview-wrap'),
            previewPhone: document.getElementById('wa-tp-preview-phone'),
            previewExpandBtn: document.getElementById('wa-tp-preview-expand-btn'),
            previewBubble: document.getElementById('wa-tp-preview-bubble'),
            statusNote: document.getElementById('wa-tp-status-note'),
            sendBtn: document.getElementById('wa-waba-template-send-btn')
        };
    }

    function varsHelper() {
        return window.WaTemplateVarsHelper || null;
    }

    function helperOpts() {
        return {
            selection: state.selection,
            fallback: {
                contactName: state.contactName,
                phone: state.phone
            }
        };
    }

    function hasAnyTextParams(tpl) {
        if (!tpl) return false;
        var hNamed = Array.isArray(tpl.header_named_param_names) ? tpl.header_named_param_names : [];
        var htc = parseInt(tpl.header_text_placeholder_count, 10) || hNamed.length;
        var bNamed = Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
        var bpc = parseInt(tpl.body_placeholder_count, 10) || bNamed.length;
        return (htc + bpc) > 0;
    }

    function renderContextBar() {
        var e = els();
        var helper = varsHelper();
        if (!e.ctxBar) return;
        if (!helper || !state.selected || !hasAnyTextParams(state.selected) || !state.varContext) {
            e.ctxBar.innerHTML = '';
            e.ctxBar.classList.add('d-none');
            return;
        }
        helper.renderContextBar(e.ctxBar, state.varContext, state.selection, function () {
            if (e.paramsHost) {
                helper.applyAutoFillToContainer(e.paramsHost, state.varContext, helperOpts());
                renderPreview();
                evaluateSendReady();
            }
        });
    }

    function syncInsertButtonsVisibility() {
        var e = els();
        var helper = varsHelper();
        if (!e.paramsHost || !helper) return;
        var show = helper.hasAnyInsertData(state.varContext, helperOpts());
        e.paramsHost.querySelectorAll('[data-wa-insert-for]').forEach(function (btn) {
            btn.classList.toggle('d-none', !show);
        });
    }

    function applyVarContext(ctx) {
        state.varContext = ctx || null;
        state.selection = {
            bookingId: (ctx && ctx.active_booking_id) ? String(ctx.active_booking_id) : '',
            leadId: (ctx && ctx.active_lead_id) ? String(ctx.active_lead_id) : ''
        };
        renderContextBar();
        var e = els();
        var helper = varsHelper();
        if (helper && e.paramsHost && state.selected) {
            helper.applyAutoFillToContainer(e.paramsHost, state.varContext, helperOpts());
            syncInsertButtonsVisibility();
            renderPreview();
            evaluateSendReady();
        }
    }

    function fetchVarContextForPhone(phone) {
        var key = String(phone || '').trim();
        if (!key) {
            state.varContext = null;
            state.selection = { bookingId: '', leadId: '' };
            renderContextBar();
            return;
        }

        if (Object.prototype.hasOwnProperty.call(state.varContextCache, key)) {
            applyVarContext(state.varContextCache[key]);
            return;
        }

        var e = els();
        var baseUrl = e.shell ? e.shell.getAttribute('data-template-context-url') : '';
        if (!baseUrl) return;

        if (state.varContextPendingPhone === key) return;
        state.varContextPendingPhone = key;

        var sep = baseUrl.indexOf('?') === -1 ? '?' : '&';
        var url = baseUrl + sep + 'phone=' + encodeURIComponent(key);

        fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        }).then(function (resp) {
            return resp.json().catch(function () { return null; });
        }).then(function (res) {
            if (state.varContextPendingPhone === key) {
                state.varContextPendingPhone = '';
            }
            if (!res || !res.ok || !res.context) return;
            state.varContextCache[key] = res.context;
            if (state.phone === key) {
                applyVarContext(res.context);
            }
        }).catch(function () {
            if (state.varContextPendingPhone === key) {
                state.varContextPendingPhone = '';
            }
        });
    }

    function syncCollapseUi() {
        var e = els();
        if (e.shell) {
            e.shell.classList.toggle('is-collapsed', !!state.panelCollapsed);
        }
        if (e.collapseBtn) {
            e.collapseBtn.setAttribute('aria-expanded', state.panelCollapsed ? 'false' : 'true');
            e.collapseBtn.title = state.panelCollapsed
                ? 'Expand Meta template picker'
                : 'Hide template panel to view full chat messages';
            e.collapseBtn.innerHTML = state.panelCollapsed
                ? '<span class="material-icons" aria-hidden="true">unfold_more</span><span>Open template</span>'
                : '<span class="material-icons" aria-hidden="true">unfold_less</span><span>Full chat</span>';
        }
        if (e.collapsedSummary) {
            if (state.panelCollapsed && state.selected) {
                e.collapsedSummary.textContent = '· ' + humanLabel(state.selected);
                e.collapsedSummary.classList.remove('d-none');
            } else {
                e.collapsedSummary.textContent = '';
                e.collapsedSummary.classList.add('d-none');
            }
        }
    }

    function syncFullMsgUi() {
        var e = els();
        if (e.fullMsgBtn) {
            e.fullMsgBtn.classList.toggle('is-active', !!state.fullMessageMode);
            e.fullMsgBtn.setAttribute('aria-pressed', state.fullMessageMode ? 'true' : 'false');
        }
        if (e.list) {
            e.list.classList.toggle('is-full-msg', !!state.fullMessageMode);
        }
    }

    function syncPreviewExpandUi() {
        var e = els();
        if (e.previewBubble) {
            e.previewBubble.classList.toggle('is-expanded', !!state.previewExpanded);
        }
        if (e.previewExpandBtn) {
            e.previewExpandBtn.classList.toggle('is-active', !!state.previewExpanded);
            e.previewExpandBtn.setAttribute('aria-pressed', state.previewExpanded ? 'true' : 'false');
            e.previewExpandBtn.innerHTML = state.previewExpanded
                ? '<span class="material-icons" aria-hidden="true">close_fullscreen</span><span>Compact</span>'
                : '<span class="material-icons" aria-hidden="true">open_in_full</span><span>Full preview</span>';
        }
    }

    function syncHiddenSelect(tpl) {
        var e = els();
        if (!e.select) return;
        if (!tpl) {
            e.select.value = '';
            e.select.removeAttribute('data-wa-active-tpl-name');
            e.select.removeAttribute('data-wa-active-tpl-lang');
            return;
        }
        var val = tplKey(tpl);
        var opt = Array.prototype.find.call(e.select.options, function (o) { return o.value === val; });
        if (!opt) {
            opt = document.createElement('option');
            opt.value = val;
            opt.textContent = (tpl.name || '') + ' (' + (tpl.language || 'en') + ')';
            opt.setAttribute('data-wa-tpl-name', tpl.name || '');
            opt.setAttribute('data-wa-tpl-language', tpl.language || 'en');
            opt.setAttribute('data-wa-tpl-category', tpl.category || '');
            e.select.appendChild(opt);
        }
        e.select.value = val;
        e.select.setAttribute('data-wa-active-tpl-name', tpl.name || '');
        e.select.setAttribute('data-wa-active-tpl-lang', tpl.language || 'en');
    }

    function syncFilterPills() {
        var e = els();
        if (!e.shell) return;
        e.shell.querySelectorAll('[data-wa-tp-filter]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-wa-tp-filter') === state.filter);
        });
    }

    function renderPreview() {
        var e = els();
        var tpl = state.selected;
        if (!e.previewWrap || !e.previewBubble) return;
        if (!tpl || !(tpl.body_text || tpl.preview)) {
            e.previewWrap.classList.add('d-none');
            e.previewBubble.innerHTML = '';
            return;
        }

        var bodyHtml = escapeHtml(String(tpl.body_text || tpl.preview || ''));
        var named = Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
        var bpc = parseInt(tpl.body_placeholder_count, 10) || named.length;

        for (var i = 1; i <= bpc; i++) {
            var inp = document.getElementById('wa-waba-body-param-' + i);
            var val = inp ? String(inp.value || '').trim() : '';
            var tokenName = named[i - 1] || String(i);
            var replacement = val !== ''
                ? escapeHtml(val)
                : ('<span class="wa-tp-ph">{{' + escapeHtml(tokenName) + '}}</span>');
            if (named[i - 1]) {
                bodyHtml = bodyHtml.split('{{' + escapeHtml(named[i - 1]) + '}}').join(replacement);
            }
            bodyHtml = bodyHtml.split('{{' + i + '}}').join(replacement);
        }

        e.previewBubble.innerHTML = bodyHtml;
        if (e.previewPhone) {
            e.previewPhone.textContent = state.phone ? ('· will send to ' + state.phone) : '';
        }
        e.previewWrap.classList.remove('d-none');
    }

    function evaluateSendReady() {
        var e = els();
        if (!e.sendBtn || !e.statusNote) return;
        var tpl = state.selected;
        if (!tpl) {
            e.sendBtn.disabled = true;
            e.statusNote.classList.remove('is-ready');
            e.statusNote.textContent = 'Select a template above to preview and send.';
            return;
        }

        var missing = false;
        if (e.paramsHost) {
            e.paramsHost.querySelectorAll('input, textarea').forEach(function (field) {
                if (String(field.value || '').trim() === '') {
                    missing = true;
                }
            });
        }

        if (missing) {
            e.sendBtn.disabled = true;
            e.statusNote.classList.remove('is-ready');
            e.statusNote.textContent = 'Still needed: fill all required template fields.';
            return;
        }

        e.sendBtn.disabled = false;
        e.statusNote.classList.add('is-ready');
        e.statusNote.textContent = state.phone
            ? ('Ready — will send "' + humanLabel(tpl) + '" to ' + state.phone + '.')
            : ('Ready — will send "' + humanLabel(tpl) + '".');
    }

    function resolveInitialParam(paramName, zeroBasedIdx) {
        var helper = varsHelper();
        if (helper) {
            return helper.resolveAutoValue(state.varContext, paramName, zeroBasedIdx, helperOpts());
        }
        var lower = String(paramName || '').toLowerCase();
        var first = friendlyFirstName(state.contactName);
        if (first && (lower === 'customer_name' || lower === 'user_name' || lower === 'provider_name' || lower === 'name' || (!lower && zeroBasedIdx === 0))) {
            return { value: first, source: 'Profile', key: 'customer_name' };
        }
        return { value: '', source: '', key: '' };
    }

    function buildParamCol(opts) {
        var col = document.createElement('div');
        col.className = opts.colClass || 'col-12 col-md-6';

        var badgeId = opts.inputId + '-src';
        var showInsert = varsHelper() ? varsHelper().hasAnyInsertData(state.varContext, helperOpts()) : false;
        var hasVal = opts.defaultVal !== '';
        var hasSrc = hasVal && opts.source !== '';

        col.innerHTML = '<div class="wa-tv-var-head">'
            + '<div class="wa-tv-var-head-left">'
            + '<label class="form-label" for="' + escapeHtml(opts.inputId) + '">' + escapeHtml(opts.label) + ' <span class="text-danger">*</span></label>'
            + '<span id="' + escapeHtml(badgeId) + '" class="wa-tv-source-badge' + (hasSrc ? '' : ' d-none') + '">' + escapeHtml(hasSrc ? opts.source : '') + '</span>'
            + '</div>'
            + '<div class="wa-tv-var-head-actions">'
            + '<button type="button" class="wa-tv-insert-btn' + (showInsert ? '' : ' d-none') + '" data-wa-insert-for="' + escapeHtml(opts.inputId) + '" aria-haspopup="menu" aria-expanded="false" title="Insert value from Profile, Lead, or Booking">'
            + '<span class="material-icons" aria-hidden="true">bolt</span><span>Insert ▾</span>'
            + '</button>'
            + '</div>'
            + '</div>'
            + '<input type="text" class="form-control form-control-sm" id="' + escapeHtml(opts.inputId) + '" autocomplete="off"'
            + ' data-wa-var-name="' + escapeHtml(opts.varName) + '"'
            + ' data-wa-var-index="' + escapeHtml(String(opts.zeroBasedIdx)) + '"'
            + ' data-wa-badge-id="' + escapeHtml(badgeId) + '"'
            + (hasVal ? ' data-wa-autofilled="1"' : '')
            + ' value="' + escapeHtml(opts.defaultVal) + '"'
            + ' placeholder="' + escapeHtml(opts.label) + '">';

        return col;
    }

    function renderParams(tpl) {
        var e = els();
        if (!e.paramsHost) return;
        e.paramsHost.innerHTML = '';
        if (varsHelper()) {
            varsHelper().closeMenu();
        }
        if (!tpl) {
            e.paramsHost.classList.add('d-none');
            renderContextBar();
            return;
        }

        var headerNamed = Array.isArray(tpl.header_named_param_names) ? tpl.header_named_param_names : [];
        var htc = parseInt(tpl.header_text_placeholder_count, 10) || headerNamed.length;
        var bodyNamed = Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
        var bpc = parseInt(tpl.body_placeholder_count, 10) || bodyNamed.length;
        var mediaFmt = tpl.header_media_format || null;
        var i;

        for (i = 1; i <= htc; i++) {
            var hName = headerNamed[i - 1] || '';
            var hLabel = hName ? ('Header: ' + hName) : ('Header {{' + i + '}}');
            var hResolved = resolveInitialParam(hName, i - 1);
            e.paramsHost.appendChild(buildParamCol({
                colClass: htc === 1 && bpc === 0 ? 'col-12' : 'col-12 col-md-6',
                inputId: 'wa-waba-hdr-param-' + i,
                label: hLabel,
                varName: hName,
                zeroBasedIdx: i - 1,
                defaultVal: hResolved.value,
                source: hResolved.source
            }));
        }

        if (mediaFmt && htc === 0) {
            var colM = document.createElement('div');
            colM.className = 'col-12';
            colM.innerHTML = '<label class="form-label" for="wa-waba-header-media-url">Header ' + escapeHtml(String(mediaFmt).toLowerCase()) + ' URL <span class="text-danger">*</span></label>'
                + '<input type="url" class="form-control form-control-sm" id="wa-waba-header-media-url" autocomplete="off" placeholder="https://...">';
            e.paramsHost.appendChild(colM);
        }

        for (i = 1; i <= bpc; i++) {
            var bName = bodyNamed[i - 1] || '';
            var bLabel = bName ? ('Variable: ' + bName) : ('Variable {{' + i + '}}');
            var bResolved = resolveInitialParam(bName, i - 1);
            e.paramsHost.appendChild(buildParamCol({
                colClass: bpc === 1 ? 'col-12' : 'col-12 col-md-6',
                inputId: 'wa-waba-body-param-' + i,
                label: bLabel,
                varName: bName,
                zeroBasedIdx: i - 1,
                defaultVal: bResolved.value,
                source: bResolved.source
            }));
        }

        if (e.paramsHost.children.length > 0) {
            e.paramsHost.classList.remove('d-none');
        } else {
            e.paramsHost.classList.add('d-none');
        }

        renderContextBar();
    }

    function renderList() {
        var e = els();
        if (!e.list) return;
        var q = e.search ? String(e.search.value || '').trim().toLowerCase() : '';

        var filtered = state.templates.filter(function (tpl) {
            if (q !== '') {
                var hay = [
                    humanLabel(tpl),
                    tpl.name || '',
                    tpl.category || '',
                    tpl.group || '',
                    tpl.body_text || '',
                    tpl.preview || ''
                ].join(' ').toLowerCase();
                return hay.indexOf(q) !== -1;
            }
            if (state.filter === 'recommended') return tpl.group === 'recommended';
            if (state.filter === 'customer') return tpl.group === 'recommended' || tpl.group === 'customer';
            if (state.filter === 'provider') return tpl.group === 'provider';
            return true;
        });

        e.list.innerHTML = '';
        if (!filtered.length) {
            var empty = document.createElement('div');
            empty.className = 'wa-tp-empty';
            empty.textContent = q
                ? ('No approved templates match "' + q + '".')
                : 'No templates in this tab — try Customer, Provider, or All.';
            e.list.appendChild(empty);
            return;
        }

        var selectedKey = state.selected ? tplKey(state.selected) : '';
        syncFullMsgUi();
        filtered.forEach(function (tpl) {
            var key = tplKey(tpl);
            var rawBody = String(tpl.body_text || tpl.preview || '').trim();
            var cardState = state.expandedKeys[key];
            var isExpanded = typeof cardState === 'boolean' ? cardState : !!state.fullMessageMode;

            var card = document.createElement('div');
            card.className = 'wa-tp-card'
                + (key === selectedKey ? ' is-selected' : '')
                + (isExpanded ? ' is-expanded' : '');
            card.setAttribute('role', 'option');
            card.setAttribute('tabindex', '0');
            card.setAttribute('aria-selected', key === selectedKey ? 'true' : 'false');
            card.setAttribute('data-wa-tp-key', key);

            var catUpper = String(tpl.category || 'UTILITY').toUpperCase();
            var badges = '';
            if (tpl.group === 'recommended') {
                badges += '<span class="wa-tp-badge is-rec">Recommended</span>';
            } else if (tpl.group === 'provider') {
                badges += '<span class="wa-tp-badge is-prov">Provider</span>';
            }
            badges += '<span class="wa-tp-badge' + (catUpper === 'MARKETING' ? ' is-mkt' : '') + '">' + escapeHtml(catUpper) + '</span>';

            var bodyContent = '';
            if (rawBody) {
                if (isExpanded) {
                    bodyContent = '<div class="wa-tp-card-body">' + highlightPlaceholders(rawBody) + '</div>';
                } else {
                    var snippet = rawBody.replace(/\s+/g, ' ').trim();
                    bodyContent = '<div class="wa-tp-card-body">' + escapeHtml(snippet) + '</div>';
                }
            }

            var footHtml = '';
            if (rawBody) {
                footHtml = '<div class="wa-tp-card-foot">'
                    + '<span class="wa-tp-card-hint">Click card to use template</span>'
                    + '<button type="button" class="wa-tp-card-more' + (isExpanded ? ' is-open' : '') + '" data-wa-tp-expand-key="' + escapeHtml(key) + '" aria-expanded="' + (isExpanded ? 'true' : 'false') + '">'
                    + '<span class="material-icons" aria-hidden="true">' + (isExpanded ? 'visibility_off' : 'subject') + '</span>'
                    + '<span>' + (isExpanded ? 'Hide full message' : 'Full message') + '</span>'
                    + '</button>'
                    + '</div>';
            }

            card.innerHTML = '<div class="wa-tp-card-top">'
                + '<span class="wa-tp-card-title">' + escapeHtml(humanLabel(tpl)) + '</span>'
                + '<span class="wa-tp-badges">' + badges + '</span>'
                + '</div>'
                + '<div class="wa-tp-card-slug">' + escapeHtml(tpl.name || '') + ' · ' + escapeHtml(tpl.language || 'en') + '</div>'
                + bodyContent
                + footHtml;

            var expandBtn = card.querySelector('.wa-tp-card-more');
            if (expandBtn) {
                expandBtn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    ev.preventDefault();
                    state.expandedKeys[key] = !isExpanded;
                    renderList();
                });
            }

            card.addEventListener('click', function () {
                selectTemplate(tpl, true);
            });
            card.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter' || ev.key === ' ') {
                    if (ev.target && ev.target.closest && ev.target.closest('.wa-tp-card-more')) return;
                    ev.preventDefault();
                    selectTemplate(tpl, true);
                }
            });
            e.list.appendChild(card);
        });
    }

    function selectTemplate(tpl, collapsePicker) {
        state.selected = tpl || null;
        var e = els();
        syncHiddenSelect(state.selected);

        if (state.selected) {
            if (e.selectedTitle) e.selectedTitle.textContent = humanLabel(state.selected);
            if (e.selectedMeta) {
                var meta = [state.selected.name || '', state.selected.language || 'en'];
                if (state.selected.category) meta.push(String(state.selected.category).toUpperCase());
                e.selectedMeta.textContent = meta.join(' · ');
            }
            if (e.selectedBox) e.selectedBox.classList.remove('d-none');
            if (e.picker && collapsePicker !== false) e.picker.classList.add('d-none');
        } else {
            if (e.selectedBox) e.selectedBox.classList.add('d-none');
            if (e.picker) e.picker.classList.remove('d-none');
        }

        renderParams(state.selected);
        renderPreview();
        renderList();
        syncCollapseUi();
        syncPreviewExpandUi();
        evaluateSendReady();
    }

    function bindEvents() {
        var e = els();
        if (!e.shell || e.shell.dataset.waTpBound === '1') return;
        e.shell.dataset.waTpBound = '1';

        e.shell.querySelectorAll('[data-wa-tp-filter]').forEach(function (pill) {
            pill.addEventListener('click', function () {
                state.filter = pill.getAttribute('data-wa-tp-filter') || 'recommended';
                state.filterManuallyPicked = true;
                syncFilterPills();
                if (e.search) e.search.value = '';
                renderList();
            });
        });

        if (e.fullMsgBtn) {
            e.fullMsgBtn.addEventListener('click', function () {
                state.fullMessageMode = !state.fullMessageMode;
                state.expandedKeys = {};
                syncFullMsgUi();
                renderList();
            });
        }

        if (e.collapseBtn) {
            e.collapseBtn.addEventListener('click', function () {
                state.panelCollapsed = !state.panelCollapsed;
                syncCollapseUi();
            });
        }

        if (e.previewExpandBtn) {
            e.previewExpandBtn.addEventListener('click', function () {
                state.previewExpanded = !state.previewExpanded;
                syncPreviewExpandUi();
            });
        }

        if (e.search) {
            e.search.addEventListener('input', renderList);
        }

        if (e.changeBtn && e.picker) {
            e.changeBtn.addEventListener('click', function () {
                e.picker.classList.toggle('d-none');
                if (!e.picker.classList.contains('d-none')) {
                    renderList();
                    if (e.search) e.search.focus();
                }
            });
        }

        if (e.backBtn) {
            e.backBtn.addEventListener('click', function () {
                state.manualOpen = false;
                state.panelCollapsed = false;
                syncCollapseUi();
                if (typeof state.onBackToText === 'function') {
                    state.onBackToText();
                }
            });
        }

        if (e.paramsHost) {
            e.paramsHost.addEventListener('input', function (ev) {
                var target = ev.target;
                if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA')) {
                    target.dataset.waManual = '1';
                    var badgeId = target.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    if (varsHelper()) {
                        varsHelper().updateSourceBadge(badgeEl, '');
                    }
                }
                renderPreview();
                evaluateSendReady();
            });

            e.paramsHost.addEventListener('click', function (ev) {
                var btn = ev.target && ev.target.closest ? ev.target.closest('[data-wa-insert-for]') : null;
                if (!btn) return;
                ev.preventDefault();
                ev.stopPropagation();

                var helper = varsHelper();
                if (!helper) return;
                var inputId = btn.getAttribute('data-wa-insert-for');
                var inputEl = inputId ? document.getElementById(inputId) : null;
                if (!inputEl) return;

                var groups = helper.buildInsertGroups(state.varContext, helperOpts());
                helper.openInsertMenu(btn, groups, function (item) {
                    inputEl.value = item.value;
                    inputEl.dataset.waManual = '1';
                    var badgeId = inputEl.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    helper.updateSourceBadge(badgeEl, item.source || '');
                    renderPreview();
                    evaluateSendReady();
                    inputEl.focus();
                });
            });
        }
    }

    window.WaInboxTemplatePicker = {
        init: function (opts) {
            opts = opts || {};
            if (typeof opts.onBackToText === 'function') {
                state.onBackToText = opts.onBackToText;
            }
            bindEvents();
        },
        setTemplates: function (list) {
            bindEvents();
            state.templates = Array.isArray(list) ? list : [];
            var e = els();
            if (e.select) {
                e.select.innerHTML = '<option value="">Choose a template</option>';
                state.templates.forEach(function (t) {
                    var opt = document.createElement('option');
                    opt.value = tplKey(t);
                    opt.textContent = (t.name || '') + ' (' + (t.language || 'en') + ')';
                    opt.setAttribute('data-wa-tpl-name', t.name || '');
                    opt.setAttribute('data-wa-tpl-language', t.language || 'en');
                    opt.setAttribute('data-wa-tpl-category', t.category || '');
                    e.select.appendChild(opt);
                });
            }
            if (!state.filterManuallyPicked) {
                var hasRec = state.templates.some(function (t) { return t.group === 'recommended'; });
                if (state.isProvider) {
                    state.filter = 'provider';
                } else if (!hasRec) {
                    state.filter = 'customer';
                }
                syncFilterPills();
            }
            if (state.selected) {
                var currentKey = tplKey(state.selected);
                var stillThere = state.templates.find(function (t) { return tplKey(t) === currentKey; });
                if (stillThere) {
                    state.selected = stillThere;
                    syncHiddenSelect(stillThere);
                    renderList();
                    renderPreview();
                    evaluateSendReady();
                    return;
                }
            }
            renderList();
            evaluateSendReady();
        },
        setLoading: function (msg) {
            bindEvents();
            var e = els();
            if (e.list) {
                e.list.innerHTML = '<div class="wa-tp-empty">' + escapeHtml(msg || 'Loading approved Meta templates…') + '</div>';
            }
        },
        setError: function (msg) {
            bindEvents();
            var e = els();
            if (e.list) {
                e.list.innerHTML = '<div class="wa-tp-empty text-danger">' + escapeHtml(msg || 'Could not load approved Meta templates.') + '</div>';
            }
        },
        setContext: function (ctx) {
            bindEvents();
            ctx = ctx || {};
            var phoneChanged = typeof ctx.phone === 'string' && ctx.phone !== '' && ctx.phone !== state.phone;
            if (typeof ctx.sessionOpen === 'boolean') state.sessionOpen = ctx.sessionOpen;
            if (typeof ctx.phone === 'string') state.phone = ctx.phone;
            if (typeof ctx.contactName === 'string') state.contactName = ctx.contactName;
            if (typeof ctx.isProvider === 'boolean') state.isProvider = ctx.isProvider;
            if (typeof ctx.manualOpen === 'boolean') state.manualOpen = ctx.manualOpen;

            if (phoneChanged) {
                state.filterManuallyPicked = false;
                state.filter = state.isProvider ? 'provider' : 'recommended';
                state.varContext = null;
                state.selection = { bookingId: '', leadId: '' };
                syncFilterPills();
                if (state.templates.length) {
                    renderList();
                }
                if (state.selected) {
                    renderParams(state.selected);
                    renderPreview();
                }
                fetchVarContextForPhone(state.phone);
            } else if (state.phone && !state.varContext && !state.varContextPendingPhone) {
                fetchVarContextForPhone(state.phone);
            }

            var e = els();
            if (e.shell) {
                e.shell.classList.toggle('is-window-open', state.sessionOpen);
            }
            if (e.windowChip) {
                e.windowChip.className = 'wa-tp-chip ' + (state.sessionOpen ? 'is-open' : 'is-closed');
                e.windowChip.textContent = state.sessionOpen
                    ? '24h window open'
                    : '24h closed · Template only';
            }
            if (e.backBtn) {
                e.backBtn.classList.toggle('d-none', !state.sessionOpen);
            }
            if (e.previewPhone) {
                e.previewPhone.textContent = state.phone ? ('· will send to ' + state.phone) : '';
            }
            evaluateSendReady();
        },
        isManualOpen: function () {
            return !!state.manualOpen;
        },
        setManualOpen: function (flag) {
            state.manualOpen = !!flag;
            if (state.manualOpen) {
                state.panelCollapsed = false;
                syncCollapseUi();
            }
        },
        setCollapsed: function (flag) {
            state.panelCollapsed = !!flag;
            syncCollapseUi();
        },
        getSelected: function () {
            return state.selected;
        },
        clear: function () {
            bindEvents();
            var e = els();
            if (e.search) e.search.value = '';
            state.expandedKeys = {};
            state.previewExpanded = false;
            selectTemplate(null, false);
        }
    };
})();
