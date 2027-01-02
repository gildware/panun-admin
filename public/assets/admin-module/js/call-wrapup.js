(function () {
    if (window.top !== window.self) {
        return;
    }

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
    var redirecting = false;
    var flashKey = 'call-wrapup-flash';
    var draftPrefix = 'call-wrapup-draft:';
    var draftFields = ['wrapup-call-status', 'wrapup-remarks', 'wrapup-followup-at', 'wrapup-followup-reason', 'wrapup-wa-message', 'wrapup-skip-details'];
    var draftBaseline = {};
    var draftRestored = false;
    var checkEpoch = 0;
    var snoozeEndsAt = 0;
    var snoozeTimer = null;
    var splitOpen = false;
    var splitKind = 'lead';
    var splitPreview = null;
    var splitStoragePrefix = 'call-wrapup-split:';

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

    function showPendingFlash() {
        try {
            var raw = window.sessionStorage.getItem(flashKey);
            if (!raw) {
                return;
            }
            window.sessionStorage.removeItem(flashKey);
            var flash = JSON.parse(raw);
            if (flash && Date.now() - (flash.at || 0) < 60000) {
                notify(flash.type, flash.message);
            }
        } catch (e) {}
    }

    function openLinkedRecord(payload) {
        var target = new URL(payload.redirect_url, window.location.href);
        var linked = Array.isArray(payload.linked_urls) ? payload.linked_urls : [payload.redirect_url];
        var alreadyOpen = linked.some(function (url) {
            return new URL(url, window.location.href).pathname === window.location.pathname;
        });

        var message = payload.whatsapp_warning || payload.message;
        if (message) {
            try {
                window.sessionStorage.setItem(flashKey, JSON.stringify({
                    type: payload.whatsapp_warning ? 'warning' : 'success',
                    message: message,
                    at: Date.now()
                }));
            } catch (e) {}
        }

        redirecting = true;
        hideModal();
        if (alreadyOpen) {
            window.location.reload();
        } else {
            window.location.assign(target.href);
        }
    }

    function runScripts(container) {
        container.querySelectorAll('script').forEach(function (oldScript) {
            var script = document.createElement('script');
            Array.from(oldScript.attributes).forEach(function (attr) {
                script.setAttribute(attr.name, attr.value);
            });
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

    function blockedFinishNote(missing) {
        var parts = (missing || []).map(function (item) {
            var text = String(item || '').trim();
            if (!text) {
                return '';
            }
            return text.charAt(0).toUpperCase() + text.slice(1);
        }).filter(Boolean);
        return 'Cannot finish yet: ' + parts.join('. ') + '.';
    }

    var followupPickerState = {
        datePop: null,
        timePop: null,
        dateView: null,
        dateActive: false,
        timeDraft: { hour: '', minute: '', meridiem: '' },
        timeTyping: false,
        bound: false
    };

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function isoDate(year, month, day) {
        return year + '-' + pad2(month + 1) + '-' + pad2(day);
    }

    function todayIso() {
        var now = new Date();
        return isoDate(now.getFullYear(), now.getMonth(), now.getDate());
    }

    function parseFollowupLocal(value) {
        var raw = String(value || '').trim();
        var match = raw.match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})/);
        if (!match) {
            return { date: '', time: '' };
        }
        return { date: match[1], time: match[2] + ':' + match[3] };
    }

    function formatFollowupDateLabel(iso) {
        if (!iso) {
            return '';
        }
        var parts = iso.split('-');
        if (parts.length !== 3) {
            return iso;
        }
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var month = months[Number(parts[1]) - 1] || parts[1];
        return Number(parts[2]) + ' ' + month + ' ' + parts[0];
    }

    function clockMinutes(value) {
        var parts = String(value || '').split(':');
        if (parts.length < 2 || parts[0] === '' || parts[1] === '') {
            return null;
        }
        var hours = Number(parts[0]);
        var minutes = Number(parts[1]);
        if (!isFinite(hours) || !isFinite(minutes) || hours > 23 || minutes > 59) {
            return null;
        }
        return (hours * 60) + minutes;
    }

    function formatClock(value) {
        var total = clockMinutes(value);
        if (total === null) {
            return '';
        }
        var hour24 = Math.floor(total / 60);
        var minute = total % 60;
        var hour12 = hour24 % 12 || 12;
        return pad2(hour12) + ':' + pad2(minute) + ' ' + (hour24 >= 12 ? 'PM' : 'AM');
    }

    function parseClock(text, requireMeridiem) {
        var raw = String(text || '').trim().toUpperCase().replace(/\s+/g, ' ');
        if (!raw || raw === '--:--') {
            return null;
        }
        var mer = null;
        var merMatch = raw.match(/\s*(A\.?M\.?|P\.?M\.?)$/);
        if (merMatch) {
            mer = merMatch[1].charAt(0) === 'A' ? 'AM' : 'PM';
            raw = raw.slice(0, merMatch.index).trim();
        }
        raw = raw.replace(/\./g, ':');
        var hour = null;
        var minute = null;
        var clock = raw.match(/^(\d{1,2}):(\d{2})$/);
        if (clock) {
            hour = Number(clock[1]);
            minute = Number(clock[2]);
        } else if (/^\d{3,4}$/.test(raw)) {
            hour = Number(raw.length === 3 ? raw.slice(0, 1) : raw.slice(0, 2));
            minute = Number(raw.length === 3 ? raw.slice(1) : raw.slice(2));
        } else if (/^\d{1,2}$/.test(raw) && mer) {
            hour = Number(raw);
            minute = 0;
        } else {
            return null;
        }
        if (!isFinite(hour) || !isFinite(minute) || minute > 59 || hour < 0 || hour > 23) {
            return null;
        }
        if (mer) {
            if (hour < 1 || hour > 12) {
                return null;
            }
            hour = hour % 12;
            if (mer === 'PM') {
                hour += 12;
            }
        } else if (requireMeridiem && hour < 13) {
            return null;
        }
        return pad2(hour) + ':' + pad2(minute);
    }

    var followupPickerActive = null;

    function followupPickerCatalog() {
        return [
            {
                hidden: 'wrapup-followup-at',
                date: 'wrapup-followup-date',
                time: 'wrapup-followup-time',
                timeEntry: 'wrapup-followup-time-entry',
                timeBtn: 'wrapup-followup-time-btn',
                host: 'call-wrapup-modal'
            },
            {
                hidden: 'wrapup-booking-followup-at',
                date: 'wrapup-booking-followup-date',
                time: 'wrapup-booking-followup-time',
                timeEntry: 'wrapup-booking-followup-time-entry',
                timeBtn: 'wrapup-booking-followup-time-btn',
                host: 'call-wrapup-modal'
            },
            {
                hidden: 'followup-lock-next-at',
                date: 'followup-lock-next-date',
                time: 'followup-lock-next-time',
                timeEntry: 'followup-lock-next-time-entry',
                timeBtn: 'followup-lock-next-time-btn',
                host: 'followup-lock-modal'
            },
            {
                hidden: 'followup-lock-call-next-at',
                date: 'followup-lock-call-next-date',
                time: 'followup-lock-call-next-time',
                timeEntry: 'followup-lock-call-next-time-entry',
                timeBtn: 'followup-lock-call-next-time-btn',
                host: 'followup-lock-modal'
            }
        ];
    }

    function followupPickerVisible(ids) {
        var dateEl = document.getElementById(ids.date);
        return Boolean(dateEl && !dateEl.closest('[hidden]'));
    }

    function followupPickerIds() {
        if (followupPickerActive && followupPickerVisible(followupPickerActive)) {
            return followupPickerActive;
        }
        var catalog = followupPickerCatalog();
        for (var i = 0; i < catalog.length; i++) {
            if (followupPickerVisible(catalog[i])) {
                return catalog[i];
            }
        }
        for (var j = 0; j < catalog.length; j++) {
            if (document.getElementById(catalog[j].date)) {
                return catalog[j];
            }
        }
        return catalog[0];
    }

    function matchFollowupPickerFromEvent(event) {
        if (!event || !event.target) {
            return followupPickerIds();
        }
        var catalog = followupPickerCatalog();
        for (var i = 0; i < catalog.length; i++) {
            var ids = catalog[i];
            if (event.target.closest('#' + ids.date)
                || event.target.closest('#' + ids.timeBtn)
                || event.target.id === ids.timeEntry) {
                followupPickerActive = ids;
                return ids;
            }
        }
        return followupPickerIds();
    }

    function followupPickerHost() {
        var ids = followupPickerIds();
        return document.getElementById(ids.host) || document.body;
    }

    function followupDateField() {
        return document.getElementById(followupPickerIds().date);
    }

    function followupTimeField() {
        return document.getElementById(followupPickerIds().time);
    }

    function followupTimeEntry() {
        return document.getElementById(followupPickerIds().timeEntry);
    }

    function followupTimeBtn() {
        return document.getElementById(followupPickerIds().timeBtn);
    }

    function closeFollowupDatePop() {
        if (followupPickerState.datePop) {
            followupPickerState.datePop.hidden = true;
        }
        followupPickerState.dateActive = false;
    }

    function closeFollowupTimePop() {
        if (followupPickerState.timePop) {
            followupPickerState.timePop.hidden = true;
        }
        followupPickerState.timeTyping = false;
    }

    function closeFollowupPickers() {
        closeFollowupDatePop();
        closeFollowupTimePop();
    }

    function ensureFollowupPops() {
        var host = followupPickerHost();
        var datePop = document.getElementById('wrapup-date-pop');
        if (!datePop) {
            datePop = document.createElement('div');
            datePop.className = 'call-wrapup-date-pop';
            datePop.id = 'wrapup-date-pop';
            datePop.hidden = true;
            datePop.innerHTML = ''
                + '<div class="call-wrapup-date-pop-bar">'
                + '<button type="button" data-date-nav="-1" aria-label="Previous month">‹</button>'
                + '<select data-date-month aria-label="Month"></select>'
                + '<select data-date-year aria-label="Year"></select>'
                + '<button type="button" data-date-nav="1" aria-label="Next month">›</button>'
                + '</div>'
                + '<div class="call-wrapup-date-week" aria-hidden="true"><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span></div>'
                + '<div class="call-wrapup-date-grid" data-date-grid></div>';
            var months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            var monthSelect = datePop.querySelector('[data-date-month]');
            var yearSelect = datePop.querySelector('[data-date-year]');
            months.forEach(function (name, index) {
                var option = document.createElement('option');
                option.value = String(index);
                option.textContent = name;
                monthSelect.appendChild(option);
            });
            var thisYear = new Date().getFullYear();
            for (var year = thisYear + 5; year >= thisYear; year--) {
                var yearOption = document.createElement('option');
                yearOption.value = String(year);
                yearOption.textContent = String(year);
                yearSelect.appendChild(yearOption);
            }
        }
        if (datePop.parentNode !== host) {
            host.appendChild(datePop);
        }
        followupPickerState.datePop = datePop;

        var timePop = document.getElementById('wrapup-time-pop');
        if (!timePop) {
            var hours = '';
            var minutes = '';
            for (var h = 1; h <= 12; h++) {
                hours += '<button type="button" data-value="' + h + '">' + pad2(h) + '</button>';
            }
            for (var m = 0; m < 60; m += 5) {
                minutes += '<button type="button" data-value="' + m + '">' + pad2(m) + '</button>';
            }
            timePop = document.createElement('div');
            timePop.className = 'call-wrapup-time-pop';
            timePop.id = 'wrapup-time-pop';
            timePop.hidden = true;
            timePop.innerHTML = ''
                + '<input id="wrapup-time-typed" type="text" inputmode="text" autocomplete="off" spellcheck="false" placeholder="10:30 AM" aria-label="Type a time">'
                + '<p class="call-wrapup-time-hint">Type a time, or pick hour, minute, and AM/PM. The list stays open until you press Done.</p>'
                + '<div class="call-wrapup-time-block"><span>Hour</span><div class="call-wrapup-time-grid" data-time-list="hour">' + hours + '</div></div>'
                + '<div class="call-wrapup-time-block"><span>Minute</span><div class="call-wrapup-time-grid" data-time-list="minute">' + minutes + '</div></div>'
                + '<div class="call-wrapup-time-block"><span>AM / PM</span><div class="call-wrapup-time-meridiem"><button type="button" data-meridiem="AM">AM</button><button type="button" data-meridiem="PM">PM</button></div></div>'
                + '<div class="call-wrapup-time-actions"><button type="button" data-time-cancel>Cancel</button><button type="button" data-time-done>Done</button></div>';
        }
        if (timePop.parentNode !== host) {
            host.appendChild(timePop);
        }
        followupPickerState.timePop = timePop;
    }

    function placeFollowupPop(pop, anchor) {
        if (!pop || !anchor) {
            return;
        }
        pop.hidden = false;
        var rect = anchor.getBoundingClientRect();
        var top = rect.bottom + 6;
        if (top + pop.offsetHeight > window.innerHeight - 8) {
            top = Math.max(8, rect.top - pop.offsetHeight - 6);
        }
        pop.style.top = top + 'px';
        pop.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - pop.offsetWidth - 8)) + 'px';
    }

    function renderFollowupDatePop() {
        var pop = followupPickerState.datePop;
        var dateField = followupDateField();
        if (!pop || !dateField) {
            return;
        }
        var view = followupPickerState.dateView || new Date();
        var year = view.getFullYear();
        var month = view.getMonth();
        var monthSelect = pop.querySelector('[data-date-month]');
        var yearSelect = pop.querySelector('[data-date-year]');
        var grid = pop.querySelector('[data-date-grid]');
        if (![...yearSelect.options].some(function (option) { return option.value === String(year); })) {
            var extra = document.createElement('option');
            extra.value = String(year);
            extra.textContent = String(year);
            yearSelect.appendChild(extra);
        }
        monthSelect.value = String(month);
        yearSelect.value = String(year);
        if (typeof window.initAdminCompactPickers === "function") {
            window.initAdminCompactPickers(pop);
        }
        grid.replaceChildren();
        var start = (new Date(year, month, 1).getDay() + 6) % 7;
        var days = new Date(year, month + 1, 0).getDate();
        var selected = dateField.getAttribute('data-value') || '';
        var today = todayIso();
        for (var i = 0; i < start; i++) {
            grid.appendChild(document.createElement('span'));
        }
        for (var day = 1; day <= days; day++) {
            var button = document.createElement('button');
            var value = isoDate(year, month, day);
            button.type = 'button';
            button.textContent = String(day);
            button.dataset.value = value;
            if (value === selected) {
                button.className = 'is-selected';
            }
            if (value === today) {
                button.classList.add('is-today');
            }
            if (value < today) {
                button.disabled = true;
                button.classList.add('is-disabled');
            }
            grid.appendChild(button);
        }
    }

    function openFollowupDatePop() {
        var dateField = followupDateField();
        if (!dateField || dateField.disabled) {
            return;
        }
        ensureFollowupPops();
        closeFollowupTimePop();
        var selected = dateField.getAttribute('data-value') || todayIso();
        var parsed = new Date(selected + 'T00:00:00');
        if (isNaN(parsed.getTime())) {
            parsed = new Date();
        }
        followupPickerState.dateView = new Date(parsed.getFullYear(), parsed.getMonth(), 1);
        followupPickerState.dateActive = true;
        renderFollowupDatePop();
        placeFollowupPop(followupPickerState.datePop, dateField);
    }

    function timeDraftValue() {
        var draft = followupPickerState.timeDraft;
        if (draft.hour === '' || draft.minute === '' || !draft.meridiem) {
            return null;
        }
        var hour12 = Number(draft.hour);
        var minute = Number(draft.minute);
        if (!isFinite(hour12) || hour12 < 1 || hour12 > 12 || minute < 0 || minute > 59) {
            return null;
        }
        var hour24 = hour12 % 12;
        if (draft.meridiem === 'PM') {
            hour24 += 12;
        }
        return pad2(hour24) + ':' + pad2(minute);
    }

    function timeDraftLabel() {
        var draft = followupPickerState.timeDraft;
        if (draft.hour === '' && draft.minute === '' && !draft.meridiem) {
            return '';
        }
        var hour = draft.hour === '' ? '--' : pad2(Number(draft.hour));
        var minute = draft.minute === '' ? '--' : pad2(Number(draft.minute));
        return hour + ':' + minute + (draft.meridiem ? ' ' + draft.meridiem : '');
    }

    function draftFromTimeValue(value) {
        var total = clockMinutes(value);
        if (total === null) {
            return { hour: '', minute: '', meridiem: '' };
        }
        var hour24 = Math.floor(total / 60);
        return {
            hour: String(hour24 % 12 || 12),
            minute: String(total % 60),
            meridiem: hour24 >= 12 ? 'PM' : 'AM'
        };
    }

    function markFollowupTimeDraft() {
        var pop = followupPickerState.timePop;
        if (!pop) {
            return;
        }
        var draft = followupPickerState.timeDraft;
        pop.querySelectorAll('[data-time-list="hour"] button').forEach(function (button) {
            button.classList.toggle('is-selected', draft.hour !== '' && Number(button.getAttribute('data-value')) === Number(draft.hour));
        });
        pop.querySelectorAll('[data-time-list="minute"] button').forEach(function (button) {
            button.classList.toggle('is-selected', draft.minute !== '' && Number(button.getAttribute('data-value')) === Number(draft.minute));
        });
        pop.querySelectorAll('[data-meridiem]').forEach(function (button) {
            button.classList.toggle('is-selected', button.getAttribute('data-meridiem') === draft.meridiem);
        });
        var done = pop.querySelector('[data-time-done]');
        if (done) {
            done.disabled = !timeDraftValue();
        }
    }

    function showFollowupTimeDraft() {
        markFollowupTimeDraft();
        var typed = document.getElementById('wrapup-time-typed');
        if (typed && !followupPickerState.timeTyping) {
            typed.value = timeDraftLabel();
        }
    }

    function applyFollowupTypedDraft() {
        var typed = document.getElementById('wrapup-time-typed');
        var parsed = parseClock(typed ? typed.value : '', false);
        if (!parsed) {
            return;
        }
        followupPickerState.timeDraft = draftFromTimeValue(parsed);
    }

    function openFollowupTimePop() {
        var timeBtn = followupTimeBtn();
        var timeField = followupTimeField();
        if (!timeBtn || !timeField || timeField.disabled || timeBtn.disabled) {
            return;
        }
        ensureFollowupPops();
        closeFollowupDatePop();
        followupPickerState.timeDraft = draftFromTimeValue(timeField.value);
        followupPickerState.timeTyping = false;
        followupPickerState.timePop.hidden = false;
        showFollowupTimeDraft();
        placeFollowupPop(followupPickerState.timePop, timeBtn.closest('.call-wrapup__time-control') || timeBtn);
        var typed = document.getElementById('wrapup-time-typed');
        if (typed) {
            typed.focus();
        }
    }

    function defaultFollowupTime() {
        var now = new Date();
        now.setMinutes(now.getMinutes() + 30);
        return pad2(now.getHours()) + ':' + pad2(now.getMinutes());
    }

    function writeFollowupFromPicker() {
        var hidden = document.getElementById(followupPickerIds().hidden);
        var dateField = followupDateField();
        var timeField = followupTimeField();
        if (!hidden || !dateField || !timeField) {
            return;
        }
        var dateVal = dateField.getAttribute('data-value') || '';
        var timeVal = timeField.value || '';
        hidden.value = (dateVal && timeVal) ? (dateVal + 'T' + timeVal) : '';
        hidden.dispatchEvent(new Event('input', { bubbles: true }));
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function syncFollowupPickerUi() {
        var previous = followupPickerActive;
        followupPickerCatalog().forEach(function (ids) {
            if (!document.getElementById(ids.date)) {
                return;
            }
            followupPickerActive = ids;
            var hidden = document.getElementById(ids.hidden);
            var dateField = followupDateField();
            var timeField = followupTimeField();
            var timeEntry = followupTimeEntry();
            var timeBtn = followupTimeBtn();
            if (!hidden || !dateField || !timeField || !timeEntry) {
                return;
            }
            var parsed = parseFollowupLocal(hidden.value);
            dateField.setAttribute('data-value', parsed.date);
            dateField.value = formatFollowupDateLabel(parsed.date);
            timeField.value = parsed.time;
            if (document.activeElement !== timeEntry) {
                timeEntry.value = formatClock(parsed.time);
            }
            var disabled = !!hidden.disabled;
            dateField.disabled = disabled;
            timeField.disabled = disabled;
            timeEntry.disabled = disabled;
            if (timeBtn) {
                timeBtn.disabled = disabled;
            }
            if (disabled) {
                closeFollowupPickers();
            }
        });
        followupPickerActive = previous;
    }

    function setFollowupPickerDate(iso) {
        var dateField = followupDateField();
        var timeField = followupTimeField();
        if (!dateField) {
            return;
        }
        dateField.setAttribute('data-value', iso || '');
        dateField.value = formatFollowupDateLabel(iso || '');
        if (timeField && !timeField.value) {
            timeField.value = defaultFollowupTime();
            var timeEntry = followupTimeEntry();
            if (timeEntry) {
                timeEntry.value = formatClock(timeField.value);
            }
        }
        writeFollowupFromPicker();
    }

    function setFollowupPickerTime(hm) {
        var dateField = followupDateField();
        var timeField = followupTimeField();
        var timeEntry = followupTimeEntry();
        if (!timeField) {
            return;
        }
        timeField.value = hm || '';
        if (timeEntry) {
            timeEntry.value = formatClock(hm || '');
        }
        if (dateField && !(dateField.getAttribute('data-value') || '') && hm) {
            var today = todayIso();
            var candidate = today + 'T' + hm;
            var parsed = new Date(candidate);
            var dateIso = (!isNaN(parsed.getTime()) && parsed.getTime() > Date.now()) ? today : isoDate(
                new Date(Date.now() + 86400000).getFullYear(),
                new Date(Date.now() + 86400000).getMonth(),
                new Date(Date.now() + 86400000).getDate()
            );
            dateField.setAttribute('data-value', dateIso);
            dateField.value = formatFollowupDateLabel(dateIso);
        }
        writeFollowupFromPicker();
    }

    function commitFollowupTimePop() {
        var value = timeDraftValue();
        if (!value) {
            return;
        }
        setFollowupPickerTime(value);
        closeFollowupTimePop();
    }

    function bindFollowupPickerEvents() {
        if (followupPickerState.bound) {
            return;
        }
        followupPickerState.bound = true;

        document.addEventListener('click', function (event) {
            matchFollowupPickerFromEvent(event);
            var ids = followupPickerIds();
            var dateField = event.target.closest('#' + ids.date);
            if (dateField) {
                event.preventDefault();
                if (followupPickerState.dateActive && followupPickerState.datePop && !followupPickerState.datePop.hidden) {
                    closeFollowupDatePop();
                    return;
                }
                openFollowupDatePop();
                return;
            }
            var timeBtn = event.target.closest('#' + ids.timeBtn);
            if (timeBtn) {
                event.preventDefault();
                if (followupPickerState.timePop && !followupPickerState.timePop.hidden) {
                    if (timeDraftValue()) {
                        commitFollowupTimePop();
                    } else {
                        closeFollowupTimePop();
                    }
                    return;
                }
                openFollowupTimePop();
                return;
            }
            if (followupPickerState.datePop && !followupPickerState.datePop.hidden) {
                if (!followupPickerState.datePop.contains(event.target)) {
                    closeFollowupDatePop();
                }
            }
            if (followupPickerState.timePop && !followupPickerState.timePop.hidden) {
                if (!followupPickerState.timePop.contains(event.target) && event.target.id !== ids.timeEntry) {
                    if (timeDraftValue()) {
                        commitFollowupTimePop();
                    } else {
                        closeFollowupTimePop();
                    }
                }
            }
        });

        document.addEventListener('click', function (event) {
            var pop = followupPickerState.datePop;
            if (!pop || pop.hidden || !pop.contains(event.target)) {
                return;
            }
            event.stopPropagation();
            var nav = event.target.closest('[data-date-nav]');
            if (nav) {
                var view = followupPickerState.dateView || new Date();
                followupPickerState.dateView = new Date(view.getFullYear(), view.getMonth() + Number(nav.getAttribute('data-date-nav')), 1);
                renderFollowupDatePop();
                placeFollowupPop(pop, followupDateField());
                return;
            }
            var day = event.target.closest('[data-value]');
            if (!day || day.disabled) {
                return;
            }
            setFollowupPickerDate(day.dataset.value);
            closeFollowupDatePop();
        });

        document.addEventListener('change', function (event) {
            var pop = followupPickerState.datePop;
            if (!pop || !pop.contains(event.target)) {
                return;
            }
            if (event.target.matches('[data-date-month], [data-date-year]')) {
                followupPickerState.dateView = new Date(Number(pop.querySelector('[data-date-year]').value), Number(pop.querySelector('[data-date-month]').value), 1);
                renderFollowupDatePop();
                placeFollowupPop(pop, followupDateField());
            }
        });

        document.addEventListener('click', function (event) {
            var pop = followupPickerState.timePop;
            if (!pop || pop.hidden || !pop.contains(event.target)) {
                return;
            }
            event.stopPropagation();
            var hourBtn = event.target.closest('[data-time-list="hour"] [data-value]');
            if (hourBtn) {
                followupPickerState.timeDraft.hour = hourBtn.getAttribute('data-value');
                followupPickerState.timeTyping = false;
                showFollowupTimeDraft();
                return;
            }
            var minuteBtn = event.target.closest('[data-time-list="minute"] [data-value]');
            if (minuteBtn) {
                followupPickerState.timeDraft.minute = minuteBtn.getAttribute('data-value');
                followupPickerState.timeTyping = false;
                showFollowupTimeDraft();
                return;
            }
            var merBtn = event.target.closest('[data-meridiem]');
            if (merBtn) {
                followupPickerState.timeDraft.meridiem = merBtn.getAttribute('data-meridiem');
                followupPickerState.timeTyping = false;
                showFollowupTimeDraft();
                return;
            }
            if (event.target.closest('[data-time-cancel]')) {
                closeFollowupTimePop();
                return;
            }
            if (event.target.closest('[data-time-done]')) {
                commitFollowupTimePop();
            }
        });

        document.addEventListener('input', function (event) {
            if (event.target && event.target.id === 'wrapup-time-typed') {
                followupPickerState.timeTyping = true;
                applyFollowupTypedDraft();
                markFollowupTimeDraft();
                return;
            }
            matchFollowupPickerFromEvent(event);
            if (event.target && event.target.id === followupPickerIds().timeEntry) {
                var parsed = parseClock(event.target.value, false);
                if (parsed) {
                    setFollowupPickerTime(parsed);
                }
            }
        });

        document.addEventListener('focusout', function (event) {
            matchFollowupPickerFromEvent(event);
            if (!event.target || event.target.id !== followupPickerIds().timeEntry) {
                return;
            }
            var parsed = parseClock(event.target.value, false);
            if (parsed) {
                setFollowupPickerTime(parsed);
            } else {
                syncFollowupPickerUi();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                if (followupPickerState.timePop && !followupPickerState.timePop.hidden) {
                    closeFollowupTimePop();
                    event.preventDefault();
                    return;
                }
                if (followupPickerState.datePop && !followupPickerState.datePop.hidden) {
                    closeFollowupDatePop();
                    event.preventDefault();
                }
                return;
            }
            if (event.key === 'Enter' && event.target && event.target.id === 'wrapup-time-typed') {
                event.preventDefault();
                followupPickerState.timeTyping = false;
                applyFollowupTypedDraft();
                if (timeDraftValue()) {
                    commitFollowupTimePop();
                }
            }
            if (event.key === 'Enter' && event.target && event.target.id === followupPickerIds().timeEntry) {
                event.preventDefault();
                var parsed = parseClock(event.target.value, false);
                if (parsed) {
                    setFollowupPickerTime(parsed);
                }
            }
        });

        document.addEventListener('mousedown', function (event) {
            if (followupPickerState.datePop && followupPickerState.datePop.contains(event.target)) {
                event.stopPropagation();
            }
            if (followupPickerState.timePop && followupPickerState.timePop.contains(event.target)) {
                event.stopPropagation();
            }
        });

        window.addEventListener('resize', function () {
            if (followupPickerState.datePop && !followupPickerState.datePop.hidden) {
                placeFollowupPop(followupPickerState.datePop, followupDateField());
            }
            if (followupPickerState.timePop && !followupPickerState.timePop.hidden) {
                placeFollowupPop(followupPickerState.timePop, followupTimeBtn());
            }
        });

        document.addEventListener('scroll', function () {
            if (followupPickerState.datePop && !followupPickerState.datePop.hidden) {
                placeFollowupPop(followupPickerState.datePop, followupDateField());
            }
            if (followupPickerState.timePop && !followupPickerState.timePop.hidden) {
                placeFollowupPop(followupPickerState.timePop, followupTimeBtn());
            }
        }, true);
    }

    function initFollowupDateTimePicker() {
        var hasPicker = followupPickerCatalog().some(function (ids) {
            return document.getElementById(ids.hidden) && document.getElementById(ids.date);
        });
        if (!hasPicker) {
            return;
        }
        ensureFollowupPops();
        bindFollowupPickerEvents();
        syncFollowupPickerUi();
    }

    document.addEventListener('followup-lock:shown', initFollowupDateTimePicker);
    document.addEventListener('followup-lock:action', syncFollowupPickerUi);

    function bindWrapupValidation() {
        var mainForm = document.getElementById('wrapup-main-form');
        var saveBtn = document.getElementById('wrapup-save-btn');
        var submitNote = document.getElementById('wrapup-submit-note');
        var callStatusBox = document.getElementById('wrapup-call-status-box');
        var callStatusInput = document.getElementById('wrapup-call-status');
        var remarksEl = document.getElementById('wrapup-remarks');
        var remarksLabelTextEl = document.getElementById('wrapup-remarks-label-text');
        var remarksReqEl = document.getElementById('wrapup-remarks-req');
        var remarksHintEl = document.getElementById('wrapup-remarks-hint');
        var remarksCount = document.getElementById('wrapup-remarks-count');
        var currentStatusChip = document.getElementById('wrapup-current-status-chip');
        var followupAtEl = document.getElementById('wrapup-followup-at');
        var followupReasonEl = document.getElementById('wrapup-followup-reason');
        var noFollowupEl = document.getElementById('wrapup-no-followup');
        var followupRowEl = document.getElementById('wrapup-followup-row');
        var noFollowupHintEl = document.getElementById('wrapup-no-followup-hint');
        var closeRequiredEl = document.getElementById('wrapup-close-required');
        var bookingNoFollowupEl = document.getElementById('wrapup-booking-no-followup');
        var bookingFollowupRowEl = document.getElementById('wrapup-booking-followup-row');
        var bookingFollowupAtEl = document.getElementById('wrapup-booking-followup-at');
        var bookingFollowupReasonEl = document.getElementById('wrapup-booking-followup-reason');
        var bookingNoFollowupHintEl = document.getElementById('wrapup-booking-no-followup-hint');
        var bookingCloseRequiredEl = document.getElementById('wrapup-booking-close-required');

        function activeCallStatusBtn() {
            if (!callStatusBox || !callStatusInput) return null;
            var current = (callStatusInput.value || 'connected').trim();
            return callStatusBox.querySelector('[data-call-status="' + current + '"]')
                || callStatusBox.querySelector('[data-call-status].is-active')
                || null;
        }

        function allStatusDefaultRemarks() {
            if (!callStatusBox) return [];
            var list = [];
            callStatusBox.querySelectorAll('[data-call-status]').forEach(function (btn) {
                var txt = (btn.getAttribute('data-default-remark') || '').trim();
                if (txt && list.indexOf(txt) === -1) {
                    list.push(txt);
                }
            });
            return list;
        }

        function formatDateTimeLocal(dateObj) {
            var pad = function (n) { return n < 10 ? '0' + n : String(n); };
            return dateObj.getFullYear()
                + '-' + pad(dateObj.getMonth() + 1)
                + '-' + pad(dateObj.getDate())
                + 'T' + pad(dateObj.getHours())
                + ':' + pad(dateObj.getMinutes());
        }

        function applyCallStatusUi(statusKey, userTriggered) {
            if (!callStatusBox || !callStatusInput) return;
            var targetBtn = callStatusBox.querySelector('[data-call-status="' + statusKey + '"]');
            if (!targetBtn || targetBtn.disabled) return;

            callStatusInput.value = statusKey;
            callStatusBox.querySelectorAll('[data-call-status]').forEach(function (btn) {
                var active = btn === targetBtn;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            var defaultRemark = (targetBtn.getAttribute('data-default-remark') || '').trim();
            var defaultFollowup = (targetBtn.getAttribute('data-default-followup') || '').trim();
            var needsRemarksForm = mainForm && mainForm.getAttribute('data-needs-remarks') === '1';
            var minRemarks = parseInt((mainForm && mainForm.getAttribute('data-min-remarks')) || '12', 10) || 12;
            var presets = allStatusDefaultRemarks();

            if (remarksReqEl) {
                remarksReqEl.hidden = !needsRemarksForm;
            }
            if (remarksEl) {
                if (needsRemarksForm) {
                    remarksEl.required = true;
                    remarksEl.setAttribute('minlength', String(minRemarks));
                }

                var currentVal = (remarksEl.value || '').trim();
                var matchesPreset = presets.indexOf(currentVal) !== -1;
                var matchedPrefix = '';
                presets.forEach(function (p) {
                    if (!matchedPrefix && currentVal.indexOf(p) === 0) {
                        matchedPrefix = p;
                    }
                });

                if (defaultRemark) {
                    if (!userTriggered) {
                        if (currentVal === '') {
                            remarksEl.value = defaultRemark;
                            remarksEl.dataset.autofilled = '1';
                        }
                    } else if (currentVal === '' || matchesPreset || remarksEl.dataset.autofilled === '1' || currentVal.length < minRemarks) {
                        remarksEl.value = defaultRemark;
                        remarksEl.dataset.autofilled = '1';
                    } else if (matchedPrefix) {
                        var suffix = currentVal.slice(matchedPrefix.length).trim();
                        remarksEl.value = suffix ? (defaultRemark + ' ' + suffix) : defaultRemark;
                        remarksEl.dataset.autofilled = suffix ? '0' : '1';
                    } else {
                        remarksEl.value = defaultRemark + ' — ' + currentVal;
                        remarksEl.dataset.autofilled = '0';
                    }
                } else if (userTriggered && (matchesPreset || remarksEl.dataset.autofilled === '1')) {
                    remarksEl.value = '';
                    remarksEl.dataset.autofilled = '0';
                }
            }
            if (remarksHintEl) {
                if (defaultRemark) {
                    remarksHintEl.textContent = remarksHintEl.getAttribute('data-hint-autofill')
                        || 'Autofilled from selected call status — edit or add details if needed.';
                } else {
                    remarksHintEl.textContent = remarksHintEl.getAttribute('data-hint-connected') || '';
                }
            }

            if (userTriggered && followupReasonEl && followupReasonEl.dataset.manualEdit !== '1') {
                if (defaultFollowup && followupReasonEl.dataset.autofilled === '1') {
                    followupReasonEl.value = defaultFollowup;
                } else if (!defaultFollowup && followupReasonEl.dataset.autofilled === '1') {
                    followupReasonEl.value = '';
                    followupReasonEl.dataset.autofilled = '0';
                }
            }
        }

        var waBox = document.getElementById('wrapup-wa-box');
        var waModeInput = document.getElementById('wrapup-wa-mode');
        var waSendTypeInput = document.getElementById('wrapup-wa-send-type');
        var waAlreadyPane = document.getElementById('wrapup-wa-already-pane');
        var waSendPane = document.getElementById('wrapup-wa-send-pane');
        var waSkipPane = document.getElementById('wrapup-wa-skip-pane');
        var waTextSubpane = document.getElementById('wrapup-wa-text-subpane');
        var waTemplateSubpane = document.getElementById('wrapup-wa-template-subpane');
        var waMessageEl = document.getElementById('wrapup-wa-message');
        var waMsgCountEl = document.getElementById('wrapup-wa-msg-count');
        var waDraftBtn = document.getElementById('wrapup-wa-draft-btn');
        var waTemplateInput = document.getElementById('wrapup-wa-template');
        var waTemplateLang = document.getElementById('wrapup-wa-template-lang');
        var waTplSelected = document.getElementById('wrapup-wa-tpl-selected');
        var waTplSelectedTitle = document.getElementById('wrapup-wa-tpl-selected-title');
        var waTplSelectedMeta = document.getElementById('wrapup-wa-tpl-selected-meta');
        var waTplChangeBtn = document.getElementById('wrapup-wa-tpl-change-btn');
        var waTplPicker = document.getElementById('wrapup-wa-tpl-picker');
        var waTplSearch = document.getElementById('wrapup-wa-tpl-search');
        var waTplFullBtn = document.getElementById('wrapup-wa-tpl-full-btn');
        var waTplListEl = document.getElementById('wrapup-wa-tpl-list');
        var waTplFullMode = false;
        var waTplExpandedKeys = {};
        var waTemplateStatus = document.getElementById('wrapup-wa-template-status');
        var waCtxBarEl = document.getElementById('wrapup-wa-ctx-bar');
        var waTemplateVars = document.getElementById('wrapup-wa-template-vars');
        var waTemplatePreviewWrap = document.getElementById('wrapup-wa-template-preview-wrap');
        var waTemplatePreview = document.getElementById('wrapup-wa-template-preview');
        var waSkipCategory = document.getElementById('wrapup-wa-skip-category');
        var waSkipDetails = document.getElementById('wrapup-wa-skip-details');
        var waSkipDetailsReq = document.getElementById('wrapup-wa-skip-details-req');
        var waTemplatesList = [];
        var waActiveTpl = null;
        var waActiveFilter = 'recommended';

        var waVarContext = null;
        var waCtxJsonEl = document.getElementById('wrapup-wa-template-context');
        var waCtxRaw = waCtxJsonEl ? (waCtxJsonEl.getAttribute('data-json') || waCtxJsonEl.textContent || '') : '';
        if (waCtxRaw) {
            try {
                waVarContext = JSON.parse(waCtxRaw);
            } catch (_e) {
                waVarContext = null;
            }
        }
        var waVarSelection = {
            bookingId: (waVarContext && waVarContext.active_booking_id) ? String(waVarContext.active_booking_id) : '',
            leadId: (waVarContext && waVarContext.active_lead_id) ? String(waVarContext.active_lead_id) : ''
        };

        function waHelper() {
            return window.WaTemplateVarsHelper || null;
        }

        function waHelperOpts() {
            var liveCallback = followupAtEl ? formatFollowupForTemplate(followupAtEl.value) : '';
            var liveOverrides = {};
            if (liveCallback) {
                liveOverrides.callback_time = { value: liveCallback, source: 'Follow-up input' };
            }
            return {
                selection: waVarSelection,
                liveOverrides: liveOverrides,
                fallback: {
                    contactName: waBox ? (waBox.getAttribute('data-wa-customer-name') || '') : '',
                    serviceName: waBox ? (waBox.getAttribute('data-wa-service-name') || '') : '',
                    callbackTime: waBox ? (waBox.getAttribute('data-wa-callback-time') || '') : '',
                    phone: waBox ? (waBox.getAttribute('data-wa-phone') || '') : ''
                }
            };
        }

        function setWaMode(nextMode) {
            if (!waBox || !waModeInput) return;
            waModeInput.value = nextMode;
            waBox.querySelectorAll('[data-wa-switch]').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-wa-switch') === nextMode);
            });
            if (waAlreadyPane) waAlreadyPane.hidden = nextMode !== 'already_sent';
            if (waSendPane) waSendPane.hidden = nextMode !== 'send';
            if (waSkipPane) waSkipPane.hidden = nextMode !== 'skip';
            if (nextMode === 'send' && waSendTypeInput && waSendTypeInput.value === 'template') {
                loadWaTemplatesIfNeeded();
            }
            evaluateMain();
        }

        function setWaSendType(nextType) {
            if (!waBox || !waSendTypeInput) return;
            var sessionOpen = waBox.getAttribute('data-wa-session-open') === '1';
            var resolved = (sessionOpen && nextType === 'text') ? 'text' : 'template';
            waSendTypeInput.value = resolved;
            waBox.querySelectorAll('[data-wa-sendtype]').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-wa-sendtype') === resolved);
            });
            if (waTextSubpane) waTextSubpane.hidden = resolved !== 'text';
            if (waTemplateSubpane) waTemplateSubpane.hidden = resolved !== 'template';
            if (resolved === 'template') {
                loadWaTemplatesIfNeeded();
            }
            evaluateMain();
        }

        var waSendToInput = document.getElementById('wrapup-wa-send-to');
        var waRecipientPhoneInput = document.getElementById('wrapup-wa-recipient-phone');
        var waNewPhoneWrap = document.getElementById('wrapup-wa-new-phone-wrap');
        var waNewPhoneInput = document.getElementById('wrapup-wa-new-phone');
        var waRecipientError = document.getElementById('wrapup-wa-recipient-error');
        var waRecipientPhoneLabel = document.getElementById('wrapup-wa-recipient-phone-label');
        var waRecipientDefaultLabel = document.getElementById('wrapup-wa-recipient-default-label');
        var waSendOtherBtn = document.getElementById('wrapup-wa-send-other-btn');
        var waRecipientOptionsWrap = document.getElementById('wrapup-wa-recipient-options-wrap');
        var waMessagePhoneLabel = document.getElementById('wrapup-wa-message-phone');
        var waPreviewPhoneLabel = document.getElementById('wrapup-wa-preview-phone');
        var waWindowChip = document.getElementById('wrapup-wa-window-chip');
        var waSendTypeBar = document.getElementById('wrapup-wa-sendtype-bar');
        var waRecipientLookupTimer = null;
        var waRecipientLookupSeq = 0;
        var waRecipientReady = true;
        var waRecipientMessage = '';

        function lastTenDigits(value) {
            var digits = String(value || '').replace(/\D+/g, '');
            return digits.length >= 10 ? digits.slice(-10) : digits;
        }

        function displayPhone(value) {
            var digits = lastTenDigits(value);
            if (digits.length === 10) return '+91' + digits;
            return String(value || '').trim();
        }

        function setRecipientError(message) {
            waRecipientMessage = message || '';
            waRecipientReady = !waRecipientMessage;
            if (waRecipientError) {
                waRecipientError.textContent = waRecipientMessage;
                waRecipientError.hidden = !waRecipientMessage;
            }
        }

        function applyRecipientPhone(phone, sendTo) {
            var display = displayPhone(phone) || (waBox ? (waBox.getAttribute('data-wa-default-phone') || 'customer') : 'customer');
            if (waRecipientPhoneInput) waRecipientPhoneInput.value = display === 'customer' ? '' : display;
            if (waSendToInput) waSendToInput.value = sendTo;
            if (waBox) waBox.setAttribute('data-wa-phone', display === 'customer' ? '' : display);
            if (waRecipientPhoneLabel) waRecipientPhoneLabel.textContent = display;
            if (waRecipientDefaultLabel) waRecipientDefaultLabel.textContent = display;
            if (waMessagePhoneLabel) waMessagePhoneLabel.textContent = display;
            if (waPreviewPhoneLabel) waPreviewPhoneLabel.textContent = display;
        }

        function setRecipientOptionsOpen(open) {
            if (waRecipientOptionsWrap) waRecipientOptionsWrap.hidden = !open;
            if (waSendOtherBtn) {
                waSendOtherBtn.classList.toggle('is-open', !!open);
                waSendOtherBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
                waSendOtherBtn.textContent = open ? 'Use original' : 'Send to other';
            }
        }

        function defaultRecipientRadio() {
            if (!waBox) return null;
            var defaultPhone = lastTenDigits(waBox.getAttribute('data-wa-default-phone') || '');
            var radios = waBox.querySelectorAll('input[name="wrapup_wa_recipient_choice"]');
            var fallback = null;
            for (var i = 0; i < radios.length; i++) {
                var radio = radios[i];
                var kind = radio.getAttribute('data-wa-recipient-kind') || '';
                if (kind === 'called' || (defaultPhone && lastTenDigits(radio.value) === defaultPhone)) {
                    return radio;
                }
                if (!fallback && kind !== 'new') fallback = radio;
            }
            return fallback;
        }

        function restoreOriginalRecipient() {
            var original = defaultRecipientRadio();
            if (original) original.checked = true;
            if (waNewPhoneInput) waNewPhoneInput.value = '';
            setRecipientOptionsOpen(false);
            syncRecipientChoice();
        }

        function applyRecipientSession(sessionOpen) {
            if (!waBox) return;
            var originalOpen = waBox.getAttribute('data-wa-original-session-open') === '1';
            var open = originalOpen && sessionOpen;
            waBox.setAttribute('data-wa-session-open', open ? '1' : '0');
            waBox.classList.toggle('is-open', open);
            waBox.classList.toggle('is-template', !open);
            if (waSendTypeBar) waSendTypeBar.hidden = !open;
            if (waWindowChip) {
                waWindowChip.textContent = open ? '24h window open' : '24h closed · Template only';
                waWindowChip.classList.toggle('is-ok', open);
                waWindowChip.classList.toggle('is-need', !open);
            }
            setWaSendType(open ? (waSendTypeInput ? waSendTypeInput.value : 'text') : 'template');
        }

        function lookupRecipientStatus(phone) {
            if (!waBox) return;
            var url = waBox.getAttribute('data-wa-recipient-url');
            var defaultPhone = waBox.getAttribute('data-wa-default-phone') || '';
            if (!url || lastTenDigits(phone) === lastTenDigits(defaultPhone)) {
                setRecipientError('');
                applyRecipientSession(waBox.getAttribute('data-wa-original-session-open') === '1');
                evaluateMain();
                return;
            }
            var seq = ++waRecipientLookupSeq;
            waRecipientReady = false;
            evaluateMain();
            fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'phone=' + encodeURIComponent(phone), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            }).then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data || {} };
                });
            }).then(function (result) {
                if (seq !== waRecipientLookupSeq) return;
                if (!result.ok || !result.data.ok) {
                    setRecipientError(result.data.message || 'This number cannot receive the WhatsApp update.');
                    evaluateMain();
                    return;
                }
                setRecipientError('');
                applyRecipientPhone(result.data.phone || phone, 'other');
                applyRecipientSession(!!result.data.session_open);
                if (result.data.already_sent && waModeInput && waModeInput.value === 'already_sent') {
                    setWaMode('already_sent');
                } else if (!result.data.already_sent && waModeInput && waModeInput.value === 'already_sent') {
                    setWaMode('send');
                }
                evaluateMain();
            }).catch(function () {
                if (seq !== waRecipientLookupSeq) return;
                setRecipientError('Could not check this number right now.');
                evaluateMain();
            });
        }

        function syncRecipientChoice() {
            if (!waBox || waBox.getAttribute('data-wa-can-send-other') !== '1') {
                applyRecipientPhone(waBox ? (waBox.getAttribute('data-wa-default-phone') || '') : '', 'called');
                setRecipientError('');
                return;
            }
            var selected = waBox.querySelector('input[name="wrapup_wa_recipient_choice"]:checked');
            var kind = selected ? (selected.getAttribute('data-wa-recipient-kind') || 'called') : 'called';
            waBox.querySelectorAll('[data-wa-saved-other]').forEach(function (btn) {
                var selectedDigits = selected ? lastTenDigits(selected.value) : '';
                btn.classList.toggle('is-active', lastTenDigits(btn.getAttribute('data-wa-saved-other')) === selectedDigits && kind !== 'new');
            });
            if (kind === 'new') {
                setRecipientOptionsOpen(true);
                if (waNewPhoneWrap) waNewPhoneWrap.hidden = false;
                var typed = waNewPhoneInput ? String(waNewPhoneInput.value || '').trim() : '';
                applyRecipientPhone(typed, 'other');
                if (lastTenDigits(typed).length < 8) {
                    setRecipientError('Enter the other customer number.');
                    evaluateMain();
                    return;
                }
                if (waRecipientLookupTimer) clearTimeout(waRecipientLookupTimer);
                waRecipientLookupTimer = setTimeout(function () {
                    lookupRecipientStatus(typed);
                }, 280);
                return;
            }
            if (waNewPhoneWrap) waNewPhoneWrap.hidden = !(waRecipientOptionsWrap && !waRecipientOptionsWrap.hidden);
            var digits = selected ? String(selected.value || '') : '';
            var sendTo = kind === 'called' ? 'called' : 'other';
            if (sendTo === 'other') {
                setRecipientOptionsOpen(true);
            }
            applyRecipientPhone(digits, sendTo);
            lookupRecipientStatus(digits);
        }

        function renderWaTemplatePreview(tpl) {
            if (!waTemplatePreview || !waTemplateVars) return;
            if (!tpl || !tpl.body_text) {
                if (waTemplatePreviewWrap) waTemplatePreviewWrap.hidden = true;
                waTemplatePreview.innerHTML = '';
                return;
            }
            var bodyHtml = escapeHtml(String(tpl.body_text));
            var inputs = waTemplateVars.querySelectorAll('input[name="whatsapp_body_params[]"], textarea[name="whatsapp_body_params[]"]');
            var named = Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
            inputs.forEach(function (inp, idx) {
                var val = (inp.value || '').trim();
                var tokenLabel = named[idx] || String(idx + 1);
                var replacement = val !== ''
                    ? escapeHtml(val)
                    : ('<span class="call-wrapup__wa-ph">{{' + escapeHtml(tokenLabel) + '}}</span>');
                if (named[idx]) {
                    bodyHtml = bodyHtml.split('{{' + escapeHtml(named[idx]) + '}}').join(replacement);
                }
                bodyHtml = bodyHtml.split('{{' + (idx + 1) + '}}').join(replacement);
            });
            waTemplatePreview.innerHTML = bodyHtml;
            if (waTemplatePreviewWrap) waTemplatePreviewWrap.hidden = false;
        }

        function formatFollowupForTemplate(rawVal) {
            var v = String(rawVal || '').trim();
            if (!v) return '';
            var d = new Date(v);
            if (isNaN(d.getTime())) return '';
            var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            var hrs = d.getHours();
            var mins = d.getMinutes();
            var ampm = hrs >= 12 ? 'PM' : 'AM';
            var h12 = hrs % 12;
            if (h12 === 0) h12 = 12;
            return d.getDate() + ' ' + months[d.getMonth()] + ', ' + h12 + ':' + (mins < 10 ? '0' + mins : mins) + ' ' + ampm;
        }

        function resolveWrapupTemplateVar(pName, index) {
            var helper = waHelper();
            if (helper) {
                return helper.resolveAutoValue(waVarContext, pName, index, waHelperOpts());
            }
            var lower = String(pName || '').toLowerCase();
            var customerName = waBox ? (waBox.getAttribute('data-wa-customer-name') || '') : '';
            var serviceName = waBox ? (waBox.getAttribute('data-wa-service-name') || '') : '';
            var callbackFallback = waBox ? (waBox.getAttribute('data-wa-callback-time') || '') : '';
            var liveCallback = followupAtEl ? formatFollowupForTemplate(followupAtEl.value) : '';

            if (lower === 'customer_name' || lower === 'user_name' || lower === 'name' || (!lower && index === 0)) {
                return { value: customerName, source: customerName ? 'Profile' : '', key: 'customer_name' };
            }
            if (lower === 'service_name' || lower === 'service') {
                return { value: serviceName, source: serviceName ? 'Lead' : '', key: 'service_name' };
            }
            if (lower === 'callback_time' || lower === 'booking_datetime' || lower === 'followup_time') {
                var val = liveCallback || callbackFallback;
                return { value: val, source: liveCallback ? 'Follow-up input' : (val ? 'Lead' : ''), key: 'callback_time' };
            }
            return { value: '', source: '', key: '' };
        }

        function isDraftableTemplateVar(pName, index) {
            var lower = String(pName || '').toLowerCase();
            if (lower === 'call_summary' || lower === 'details_requested' || lower === 'quote_details' || lower === 'next_step') {
                return true;
            }
            return !lower && index === 1;
        }

        function syncCallbackTemplateInputs() {
            if (!waTemplateVars || !followupAtEl) return;
            var formatted = formatFollowupForTemplate(followupAtEl.value);
            if (!formatted) return;
            var changed = false;
            var helper = waHelper();
            waTemplateVars.querySelectorAll('input[data-wa-sync-callback="1"]').forEach(function (inp) {
                if (inp.dataset.waManual !== '1') {
                    inp.value = formatted;
                    inp.dataset.waAutofilled = '1';
                    var badgeId = inp.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    if (helper) helper.updateSourceBadge(badgeEl, 'Follow-up input');
                    changed = true;
                }
            });
            if (changed && waActiveTpl) {
                renderWaTemplatePreview(waActiveTpl);
                evaluateMain();
            }
        }

        function renderWrapupCtxBar(tpl) {
            if (!waCtxBarEl) return;
            var helper = waHelper();
            var headerNamed = tpl && Array.isArray(tpl.header_named_param_names) ? tpl.header_named_param_names : [];
            var headerCount = tpl ? (parseInt(tpl.header_text_placeholder_count || '0', 10) || headerNamed.length) : 0;
            var bodyNamed = tpl && Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
            var bodyCount = tpl ? (parseInt(tpl.body_placeholder_count || '0', 10) || bodyNamed.length) : 0;

            if (!helper || !tpl || (headerCount + bodyCount) === 0 || !waVarContext) {
                waCtxBarEl.innerHTML = '';
                waCtxBarEl.hidden = true;
                return;
            }

            helper.renderContextBar(waCtxBarEl, waVarContext, waVarSelection, function () {
                if (waTemplateVars) {
                    helper.applyAutoFillToContainer(waTemplateVars, waVarContext, waHelperOpts());
                    if (waActiveTpl) renderWaTemplatePreview(waActiveTpl);
                    evaluateMain();
                }
            });
        }

        function bindWrapupVarsDelegatedEvents() {
            if (!waTemplateVars || waTemplateVars.dataset.waVarsBound === '1') return;
            waTemplateVars.dataset.waVarsBound = '1';

            waTemplateVars.addEventListener('input', function (ev) {
                var target = ev.target;
                if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA')) {
                    target.dataset.waManual = '1';
                    var badgeId = target.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    if (waHelper()) {
                        waHelper().updateSourceBadge(badgeEl, '');
                    }
                }
                if (waActiveTpl) renderWaTemplatePreview(waActiveTpl);
                evaluateMain();
            });

            waTemplateVars.addEventListener('click', function (ev) {
                var btn = ev.target && ev.target.closest ? ev.target.closest('[data-wa-wrapup-insert]') : null;
                if (!btn) return;
                ev.preventDefault();
                ev.stopPropagation();

                var helper = waHelper();
                if (!helper) return;
                var inputId = btn.getAttribute('data-wa-wrapup-insert');
                var inputEl = inputId ? document.getElementById(inputId) : null;
                if (!inputEl) return;

                var groups = helper.buildInsertGroups(waVarContext, waHelperOpts());
                helper.openInsertMenu(btn, groups, function (item) {
                    inputEl.value = item.value;
                    inputEl.dataset.waManual = '1';
                    var badgeId = inputEl.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    helper.updateSourceBadge(badgeEl, item.source || '');
                    if (waActiveTpl) renderWaTemplatePreview(waActiveTpl);
                    evaluateMain();
                    inputEl.focus();
                });
            });
        }

        function renderWaTemplateVars(tpl) {
            if (!waTemplateVars) return;
            bindWrapupVarsDelegatedEvents();
            waTemplateVars.innerHTML = '';
            if (waHelper()) waHelper().closeMenu();
            if (!tpl) {
                waTemplateVars.hidden = true;
                if (waTemplatePreviewWrap) waTemplatePreviewWrap.hidden = true;
                renderWrapupCtxBar(null);
                return;
            }

            var headerNamed = Array.isArray(tpl.header_named_param_names) ? tpl.header_named_param_names : [];
            var headerCount = parseInt(tpl.header_text_placeholder_count || '0', 10) || headerNamed.length;
            var bodyNamed = Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
            var bodyCount = parseInt(tpl.body_placeholder_count || '0', 10) || bodyNamed.length;
            var mediaFmt = tpl.header_media_format || null;
            var showInsert = waHelper() ? waHelper().hasAnyInsertData(waVarContext, waHelperOpts()) : false;

            for (var h = 0; h < headerCount; h++) {
                var hName = headerNamed[h] || '';
                var hLabel = hName ? ('Header: ' + hName) : ('Header variable {{' + (h + 1) + '}}');
                var hRes = resolveWrapupTemplateVar(hName, h);
                var hInputId = 'wrapup-wa-hdr-param-' + h;
                var hBadgeId = hInputId + '-src';
                var hHasSrc = hRes.value !== '' && hRes.source !== '';
                var hDiv = document.createElement('div');
                hDiv.className = 'call-wrapup__field';
                hDiv.innerHTML = '<div class="wa-tv-var-head">'
                    + '<div class="wa-tv-var-head-left">'
                    + '<label for="' + escapeHtml(hInputId) + '">' + escapeHtml(hLabel) + ' <span class="call-wrapup__req">*</span></label>'
                    + '<span id="' + escapeHtml(hBadgeId) + '" class="wa-tv-source-badge"' + (hHasSrc ? '' : ' hidden') + '>' + escapeHtml(hHasSrc ? hRes.source : '') + '</span>'
                    + '</div>'
                    + '<div class="wa-tv-var-head-actions">'
                    + (showInsert ? '<button type="button" class="wa-tv-insert-btn" data-wa-wrapup-insert="' + escapeHtml(hInputId) + '" aria-haspopup="menu" aria-expanded="false" title="Insert value from Profile, Lead, or Booking"><span class="material-icons" aria-hidden="true">bolt</span><span>Insert ▾</span></button>' : '')
                    + '</div>'
                    + '</div>'
                    + '<input type="text" id="' + escapeHtml(hInputId) + '" name="whatsapp_header_params[]" class="form-control" maxlength="200"'
                    + ' data-wa-var-name="' + escapeHtml(hName) + '"'
                    + ' data-wa-var-index="' + h + '"'
                    + ' data-wa-badge-id="' + escapeHtml(hBadgeId) + '"'
                    + (hRes.value ? ' data-wa-autofilled="1"' : '')
                    + ' value="' + escapeHtml(hRes.value) + '" placeholder="' + escapeHtml(hLabel) + '">';
                waTemplateVars.appendChild(hDiv);
            }

            if (mediaFmt && headerCount === 0) {
                var mDiv = document.createElement('div');
                mDiv.className = 'call-wrapup__field';
                mDiv.innerHTML = '<label>Header ' + escapeHtml(String(mediaFmt).toLowerCase()) + ' URL <span class="call-wrapup__req">*</span></label>'
                    + '<input type="url" name="whatsapp_header_media_url" class="form-control" maxlength="2000" placeholder="https://...">';
                waTemplateVars.appendChild(mDiv);
            }

            for (var i = 0; i < bodyCount; i++) {
                var pName = bodyNamed[i] || '';
                var lowerName = String(pName).toLowerCase();
                var bLabel = pName ? ('Variable: ' + pName) : ('Variable {{' + (i + 1) + '}}');
                var bRes = resolveWrapupTemplateVar(pName, i);
                var bInputId = 'wrapup-wa-body-param-' + i;
                var bBadgeId = bInputId + '-src';
                var bHasSrc = bRes.value !== '' && bRes.source !== '';
                var bDiv = document.createElement('div');
                bDiv.className = 'call-wrapup__field';
                var extraBtn = isDraftableTemplateVar(pName, i)
                    ? '<button type="button" class="btn call-wrapup__btn-ghost call-wrapup__wa-fill-remarks" data-wa-draft-var="' + i + '"><span class="material-icons" aria-hidden="true">auto_awesome</span> Draft from remarks</button>'
                    : '';
                var insertBtn = showInsert
                    ? '<button type="button" class="wa-tv-insert-btn" data-wa-wrapup-insert="' + escapeHtml(bInputId) + '" aria-haspopup="menu" aria-expanded="false" title="Insert value from Profile, Lead, or Booking"><span class="material-icons" aria-hidden="true">bolt</span><span>Insert ▾</span></button>'
                    : '';
                var isCallbackField = (lowerName === 'callback_time' || lowerName === 'booking_datetime' || lowerName === 'followup_time' || lowerName === 'follow_up_time' || lowerName === 'next_followup' || lowerName === 'next_followup_at');
                bDiv.innerHTML = '<div class="wa-tv-var-head">'
                    + '<div class="wa-tv-var-head-left">'
                    + '<label for="' + escapeHtml(bInputId) + '">' + escapeHtml(bLabel) + ' <span class="call-wrapup__req">*</span></label>'
                    + '<span id="' + escapeHtml(bBadgeId) + '" class="wa-tv-source-badge"' + (bHasSrc ? '' : ' hidden') + '>' + escapeHtml(bHasSrc ? bRes.source : '') + '</span>'
                    + '</div>'
                    + '<div class="wa-tv-var-head-actions">' + extraBtn + insertBtn + '</div>'
                    + '</div>'
                    + '<input type="text" id="' + escapeHtml(bInputId) + '" name="whatsapp_body_params[]" class="form-control" maxlength="600"'
                    + ' data-wa-var-name="' + escapeHtml(pName) + '"'
                    + ' data-wa-var-index="' + i + '"'
                    + ' data-wa-badge-id="' + escapeHtml(bBadgeId) + '"'
                    + (bRes.value ? ' data-wa-autofilled="1"' : '')
                    + (isCallbackField ? ' data-wa-sync-callback="1"' : '')
                    + ' value="' + escapeHtml(bRes.value) + '" placeholder="' + escapeHtml(bLabel) + '">';
                waTemplateVars.appendChild(bDiv);
            }

            waTemplateVars.hidden = waTemplateVars.children.length === 0;
            renderWrapupCtxBar(tpl);

            waTemplateVars.querySelectorAll('[data-wa-draft-var]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var idx = parseInt(btn.getAttribute('data-wa-draft-var') || '-1', 10);
                    var inputs = waTemplateVars.querySelectorAll('input[name="whatsapp_body_params[]"]');
                    var target = inputs[idx];
                    if (!target || btn.disabled) return;
                    var draftUrl = waBox ? waBox.getAttribute('data-wa-draft-url') : '';
                    var rawRemarks = remarksEl ? remarksEl.value.trim() : '';
                    if (!rawRemarks) {
                        notify('error', 'Write call remarks first so we can draft the summary.');
                        return;
                    }
                    if (!draftUrl) {
                        target.value = rawRemarks.replace(/[\r\n\t]+/g, ' ').replace(/ {2,}/g, ' ').trim();
                        target.dataset.waManual = '1';
                        renderWaTemplatePreview(tpl);
                        evaluateMain();
                        return;
                    }
                    btn.disabled = true;
                    var originalHtml = btn.innerHTML;
                    btn.textContent = 'Drafting…';
                    fetch(draftUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken()
                        },
                        body: JSON.stringify({
                            remarks: rawRemarks,
                            next_followup_at: followupAtEl ? followupAtEl.value : '',
                            next_followup_reason: followupReasonEl ? followupReasonEl.value : '',
                            for_template_summary: true
                        }),
                        credentials: 'same-origin'
                    }).then(function (r) {
                        return r.json().catch(function () { return null; });
                    }).then(function (res) {
                        var drafted = (res && res.ok && res.draft) ? String(res.draft) : rawRemarks;
                        target.value = drafted.replace(/[\r\n\t]+/g, ' ').replace(/ {2,}/g, ' ').trim();
                        target.dataset.waManual = '1';
                        var badgeId = target.getAttribute('data-wa-badge-id');
                        var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                        if (waHelper()) waHelper().updateSourceBadge(badgeEl, 'AI draft');
                        renderWaTemplatePreview(tpl);
                        evaluateMain();
                    }).catch(function () {
                        target.value = rawRemarks.replace(/[\r\n\t]+/g, ' ').replace(/ {2,}/g, ' ').trim();
                        target.dataset.waManual = '1';
                        renderWaTemplatePreview(tpl);
                        evaluateMain();
                    }).finally(function () {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    });
                });
            });

            renderWaTemplatePreview(tpl);
        }

        function selectWaTemplate(tpl, collapsePicker) {
            waActiveTpl = tpl || null;
            if (waTemplateInput) waTemplateInput.value = tpl ? (tpl.name || '') : '';
            if (waTemplateLang) waTemplateLang.value = tpl ? (tpl.language || 'en') : 'en';

            if (tpl && waTplSelected) {
                if (waTplSelectedTitle) waTplSelectedTitle.textContent = tpl.label || tpl.name;
                if (waTplSelectedMeta) {
                    var metaBits = [tpl.name, tpl.language || 'en'];
                    if (tpl.category) metaBits.push(String(tpl.category).toUpperCase());
                    waTplSelectedMeta.textContent = metaBits.join(' · ');
                }
                waTplSelected.hidden = false;
                if (waTplPicker && collapsePicker !== false) {
                    waTplPicker.hidden = true;
                }
            } else {
                if (waTplSelected) waTplSelected.hidden = true;
                if (waTplPicker) waTplPicker.hidden = false;
            }

            renderWaTemplateVars(tpl || null);
            renderWaTemplateList();
            evaluateMain();
        }

        function renderWaTemplateList() {
            if (!waTplListEl) return;
            var query = waTplSearch ? waTplSearch.value.trim().toLowerCase() : '';
            var filtered = waTemplatesList.filter(function (tpl) {
                if (query !== '') {
                    var hay = [
                        tpl.label || '',
                        tpl.name || '',
                        tpl.category || '',
                        tpl.group || '',
                        tpl.body_text || ''
                    ].join(' ').toLowerCase();
                    return hay.indexOf(query) !== -1;
                }
                if (waActiveFilter === 'recommended') {
                    return tpl.group === 'recommended';
                }
                if (waActiveFilter === 'customer') {
                    return tpl.group === 'recommended' || tpl.group === 'customer';
                }
                return true;
            });

            waTplListEl.innerHTML = '';
            if (!filtered.length) {
                var empty = document.createElement('div');
                empty.className = 'call-wrapup__wa-tpl-empty';
                empty.textContent = query
                    ? 'No approved templates match "' + query + '".'
                    : 'No templates in this tab yet — try "Customer" or "All / Other".';
                waTplListEl.appendChild(empty);
                return;
            }

            var selectedKey = waActiveTpl ? (waActiveTpl.name + '|' + (waActiveTpl.language || 'en')) : '';
            if (waTplFullBtn) {
                waTplFullBtn.classList.toggle('is-active', !!waTplFullMode);
                waTplFullBtn.setAttribute('aria-pressed', waTplFullMode ? 'true' : 'false');
            }
            waTplListEl.classList.toggle('is-full-msg', !!waTplFullMode);

            filtered.forEach(function (tpl) {
                var key = tpl.name + '|' + (tpl.language || 'en');
                var rawBody = String(tpl.body_text || tpl.preview || '').trim();
                var cardState = waTplExpandedKeys[key];
                var isExpanded = typeof cardState === 'boolean' ? cardState : !!waTplFullMode;

                var card = document.createElement('div');
                card.className = 'call-wrapup__wa-tpl-card'
                    + (key === selectedKey ? ' is-selected' : '')
                    + (isExpanded ? ' is-expanded' : '');
                card.setAttribute('role', 'option');
                card.setAttribute('tabindex', '0');
                card.setAttribute('aria-selected', key === selectedKey ? 'true' : 'false');
                card.setAttribute('data-wa-tpl-key', key);

                var catUpper = String(tpl.category || 'UTILITY').toUpperCase();
                var badges = '';
                if (tpl.group === 'recommended') {
                    badges += '<span class="call-wrapup__wa-tpl-badge is-rec">Recommended</span>';
                } else if (tpl.group === 'other') {
                    badges += '<span class="call-wrapup__wa-tpl-badge">Other</span>';
                }
                badges += '<span class="call-wrapup__wa-tpl-badge' + (catUpper === 'MARKETING' ? ' is-mkt' : '') + '">' + escapeHtml(catUpper) + '</span>';

                var bodyHtml = '';
                if (rawBody) {
                    if (isExpanded) {
                        var fullEsc = escapeHtml(rawBody).replace(/\{\{([^{}]+)\}\}/g, function (_m, tok) {
                            return '<span class="call-wrapup__wa-ph">{{' + tok + '}}</span>';
                        });
                        bodyHtml = '<div class="call-wrapup__wa-tpl-card-body">' + fullEsc + '</div>';
                    } else {
                        var bodyPreview = rawBody.replace(/\s+/g, ' ').trim();
                        bodyHtml = '<div class="call-wrapup__wa-tpl-card-body">' + escapeHtml(bodyPreview) + '</div>';
                    }
                }

                var footHtml = '';
                if (rawBody) {
                    footHtml = '<div class="call-wrapup__wa-tpl-card-foot">'
                        + '<span class="call-wrapup__wa-tpl-card-hint">Click card to use template</span>'
                        + '<button type="button" class="call-wrapup__wa-tpl-card-more' + (isExpanded ? ' is-open' : '') + '" aria-expanded="' + (isExpanded ? 'true' : 'false') + '">'
                        + '<span class="material-icons" aria-hidden="true">' + (isExpanded ? 'visibility_off' : 'subject') + '</span>'
                        + '<span>' + (isExpanded ? 'Hide full message' : 'Full message') + '</span>'
                        + '</button>'
                        + '</div>';
                }

                card.innerHTML = '<div class="call-wrapup__wa-tpl-card-top">'
                    + '<span class="call-wrapup__wa-tpl-card-title">' + escapeHtml(tpl.label || tpl.name) + '</span>'
                    + '<span class="call-wrapup__wa-tpl-badges">' + badges + '</span>'
                    + '</div>'
                    + '<div class="call-wrapup__wa-tpl-card-slug">' + escapeHtml(tpl.name) + ' · ' + escapeHtml(tpl.language || 'en') + '</div>'
                    + bodyHtml
                    + footHtml;

                var moreBtn = card.querySelector('.call-wrapup__wa-tpl-card-more');
                if (moreBtn) {
                    moreBtn.addEventListener('click', function (ev) {
                        ev.stopPropagation();
                        ev.preventDefault();
                        waTplExpandedKeys[key] = !isExpanded;
                        renderWaTemplateList();
                    });
                }

                card.addEventListener('click', function () {
                    selectWaTemplate(tpl, true);
                });
                card.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter' || ev.key === ' ') {
                        if (ev.target && ev.target.closest && ev.target.closest('.call-wrapup__wa-tpl-card-more')) return;
                        ev.preventDefault();
                        selectWaTemplate(tpl, true);
                    }
                });
                waTplListEl.appendChild(card);
            });
        }

        function loadWaTemplatesIfNeeded() {
            if (!waBox || !waTemplateInput || waBox.dataset.waTemplatesLoaded === '1') {
                return;
            }
            var url = waBox.getAttribute('data-wa-templates-url');
            if (!url) return;
            waBox.dataset.waTemplatesLoaded = '1';

            fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            }).then(function (resp) {
                return resp.json().catch(function () { return { ok: false, templates: [] }; });
            }).then(function (data) {
                var list = (data && Array.isArray(data.templates)) ? data.templates : [];
                waTemplatesList = list;
                if (!list.length) {
                    if (waTplListEl) {
                        waTplListEl.innerHTML = '<div class="call-wrapup__wa-tpl-empty">No approved Meta templates available.</div>';
                    }
                    if (waTemplateStatus) {
                        waTemplateStatus.textContent = (data && data.error)
                            ? ('Could not load templates (' + data.error + '). Switch to Skip if needed.')
                            : 'No approved Meta templates found. Switch to Skip if needed.';
                        waTemplateStatus.hidden = false;
                    }
                    evaluateMain();
                    return;
                }
                if (waTemplateStatus) {
                    waTemplateStatus.hidden = true;
                }
                var hasRec = list.some(function (t) { return t.group === 'recommended'; });
                if (!hasRec) {
                    waActiveFilter = 'customer';
                    waBox.querySelectorAll('[data-wa-tpl-filter]').forEach(function (pill) {
                        pill.classList.toggle('is-active', pill.getAttribute('data-wa-tpl-filter') === waActiveFilter);
                    });
                }
                var preferredName = (waBox.getAttribute('data-wa-preferred-template') || '').toLowerCase();
                var preferredTpl = null;
                if (preferredName) {
                    for (var i = 0; i < list.length; i++) {
                        if (String(list[i].name || '').toLowerCase() === preferredName) {
                            preferredTpl = list[i];
                            break;
                        }
                    }
                }
                if (preferredTpl) {
                    selectWaTemplate(preferredTpl, true);
                } else {
                    renderWaTemplateList();
                    evaluateMain();
                }
            }).catch(function () {
                if (waTplListEl) {
                    waTplListEl.innerHTML = '<div class="call-wrapup__wa-tpl-empty">Could not load Meta templates right now.</div>';
                }
                if (waTemplateStatus) {
                    waTemplateStatus.textContent = 'Could not load Meta templates right now. Switch to Skip if needed.';
                    waTemplateStatus.hidden = false;
                }
                evaluateMain();
            });
        }

        if (waBox && waBox.dataset.waBound !== '1') {
            waBox.dataset.waBound = '1';
            waBox.querySelectorAll('[data-wa-switch]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    setWaMode(btn.getAttribute('data-wa-switch') || 'send');
                });
            });
            waBox.querySelectorAll('[data-wa-sendtype]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    setWaSendType(btn.getAttribute('data-wa-sendtype') || 'text');
                });
            });
            waBox.querySelectorAll('[data-wa-tpl-filter]').forEach(function (pill) {
                pill.addEventListener('click', function () {
                    waActiveFilter = pill.getAttribute('data-wa-tpl-filter') || 'recommended';
                    waBox.querySelectorAll('[data-wa-tpl-filter]').forEach(function (p) {
                        p.classList.toggle('is-active', p === pill);
                    });
                    if (waTplSearch) waTplSearch.value = '';
                    renderWaTemplateList();
                });
            });
            if (waTplSearch) {
                waTplSearch.addEventListener('input', renderWaTemplateList);
            }
            if (waTplFullBtn) {
                waTplFullBtn.addEventListener('click', function () {
                    waTplFullMode = !waTplFullMode;
                    waTplExpandedKeys = {};
                    renderWaTemplateList();
                });
            }
            if (waTplChangeBtn && waTplPicker) {
                waTplChangeBtn.addEventListener('click', function () {
                    waTplPicker.hidden = !waTplPicker.hidden;
                    if (!waTplPicker.hidden) {
                        renderWaTemplateList();
                        if (waTplSearch) waTplSearch.focus();
                    }
                });
            }
            if (waTemplateInput && waSendTypeInput && waSendTypeInput.value === 'template') {
                loadWaTemplatesIfNeeded();
            }
            waBox.querySelectorAll('input[name="wrapup_wa_recipient_choice"]').forEach(function (radio) {
                radio.addEventListener('change', syncRecipientChoice);
            });
            if (waNewPhoneInput) {
                waNewPhoneInput.addEventListener('input', function () {
                    var addNew = waBox.querySelector('input[name="wrapup_wa_recipient_choice"][data-wa-recipient-kind="new"]');
                    if (addNew) addNew.checked = true;
                    syncRecipientChoice();
                });
            }
            waBox.querySelectorAll('[data-wa-saved-other]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var digits = lastTenDigits(btn.getAttribute('data-wa-saved-other') || '');
                    var radio = null;
                    waBox.querySelectorAll('input[name="wrapup_wa_recipient_choice"]').forEach(function (item) {
                        if (lastTenDigits(item.value) === digits) radio = item;
                    });
                    if (radio) radio.checked = true;
                    if (waNewPhoneInput) waNewPhoneInput.value = '';
                    syncRecipientChoice();
                });
            });
            if (waSendOtherBtn) {
                waSendOtherBtn.addEventListener('click', function () {
                    var open = waRecipientOptionsWrap ? waRecipientOptionsWrap.hidden : true;
                    if (!open) {
                        restoreOriginalRecipient();
                        return;
                    }
                    setRecipientOptionsOpen(true);
                    var addNew = waBox.querySelector('input[name="wrapup_wa_recipient_choice"][data-wa-recipient-kind="new"]');
                    if (addNew) addNew.checked = true;
                    syncRecipientChoice();
                    if (waNewPhoneInput) waNewPhoneInput.focus();
                });
            }
            setRecipientOptionsOpen(false);
            syncRecipientChoice();
            if (waDraftBtn && waMessageEl) {
                waDraftBtn.addEventListener('click', function () {
                    var draftUrl = waBox.getAttribute('data-wa-draft-url');
                    if (!draftUrl || waDraftBtn.disabled) return;
                    waDraftBtn.disabled = true;
                    var originalText = waDraftBtn.innerHTML;
                    waDraftBtn.textContent = 'Drafting…';
                    fetch(draftUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken()
                        },
                        body: JSON.stringify({
                            remarks: remarksEl ? remarksEl.value : '',
                            next_followup_at: followupAtEl ? followupAtEl.value : '',
                            next_followup_reason: followupReasonEl ? followupReasonEl.value : ''
                        }),
                        credentials: 'same-origin'
                    }).then(function (r) {
                        return r.json().catch(function () { return null; });
                    }).then(function (res) {
                        if (res && res.ok && res.draft) {
                            waMessageEl.value = res.draft;
                            evaluateMain();
                        } else {
                            notify('error', 'Could not draft WhatsApp message.');
                        }
                    }).catch(function () {
                        notify('error', 'Could not draft WhatsApp message.');
                    }).finally(function () {
                        waDraftBtn.disabled = false;
                        waDraftBtn.innerHTML = originalText;
                    });
                });
            }
        }

        function evaluateMain() {
            if (!mainForm || !saveBtn) {
                return false;
            }
            var linked = mainForm.getAttribute('data-linked') === '1';
            var needsRemarks = mainForm.getAttribute('data-needs-remarks') === '1';
            var minRemarks = parseInt(mainForm.getAttribute('data-min-remarks') || '12', 10) || 12;
            var hasLead = mainForm.getAttribute('data-has-lead') === '1';
            var leadOpen = mainForm.getAttribute('data-lead-open') === '1';
            var leadHasFuture = mainForm.getAttribute('data-lead-future-followup') === '1';
            var hasBooking = mainForm.getAttribute('data-has-booking') === '1';
            var bookingOpen = mainForm.getAttribute('data-booking-open') === '1';
            var bookingHasFuture = mainForm.getAttribute('data-booking-future-followup') === '1';
            var skipFollowup = Boolean(noFollowupEl && noFollowupEl.checked);
            var skipBookingFollowup = Boolean(bookingNoFollowupEl && bookingNoFollowupEl.checked);
            var editingWrapup = mainForm.getAttribute('data-editing') === '1';
            var missing = [];

            if (followupRowEl) {
                followupRowEl.hidden = skipFollowup;
            }
            if (noFollowupHintEl) {
                noFollowupHintEl.hidden = !skipFollowup;
            }
            if (closeRequiredEl) {
                closeRequiredEl.hidden = !(skipFollowup && leadOpen && !leadHasFuture);
            }
            if (bookingFollowupRowEl) {
                bookingFollowupRowEl.hidden = skipBookingFollowup;
            }
            if (bookingFollowupAtEl) {
                bookingFollowupAtEl.disabled = skipBookingFollowup;
                bookingFollowupAtEl.required = !skipBookingFollowup && bookingOpen && !bookingHasFuture;
                syncFollowupPickerUi();
            }
            if (bookingFollowupReasonEl) {
                bookingFollowupReasonEl.disabled = skipBookingFollowup;
                bookingFollowupReasonEl.required = !skipBookingFollowup && bookingOpen && !bookingHasFuture;
            }
            if (bookingNoFollowupHintEl) {
                bookingNoFollowupHintEl.hidden = !skipBookingFollowup;
            }
            if (bookingCloseRequiredEl) {
                bookingCloseRequiredEl.hidden = !(skipBookingFollowup && bookingOpen && !bookingHasFuture);
            }
            if (followupAtEl) {
                followupAtEl.disabled = skipFollowup;
                followupAtEl.required = !skipFollowup;
                syncFollowupPickerUi();
            }
            if (followupReasonEl) {
                followupReasonEl.disabled = skipFollowup;
                followupReasonEl.required = !skipFollowup;
            }

            if (!linked) {
                missing.push('Link this call to a lead or booking');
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
            if (remarksEl) {
                remarksEl.classList.toggle('is-need', needsRemarks && humanLen < minRemarks);
            }
            if (needsRemarks && humanLen < minRemarks) {
                missing.push('Write at least ' + minRemarks + ' characters in What Happened On This Call (' + humanLen + ' / ' + minRemarks + ' now)');
            }

            var conferenceBox = document.getElementById('wrapup-conference-box');
            var conferenceFormat = document.getElementById('wrapup-call-format');
            var conferenceStatus = (callStatusInput && callStatusInput.value) || 'connected';
            if (conferenceBox) {
                var showConference = conferenceStatus === 'connected';
                conferenceBox.hidden = !showConference;
                if (!showConference && conferenceFormat) conferenceFormat.value = 'single';
            }
            syncWrapupConferenceJson();
            if (conferenceBox) {
                if (showConference && conferenceFormat && conferenceFormat.value === 'conference') {
                    var hasProvider = false;
                    conferenceBox.querySelectorAll('.js-wrapup-conference-provider').forEach(function (sel) {
                        if ((window.jQuery ? window.jQuery(sel).val() : sel.value)) hasProvider = true;
                    });
                    if (!hasProvider) {
                        missing.push('Select the provider who joined this conference call');
                    }
                }
            }

            if (hasLead && leadOpen && skipFollowup && !leadHasFuture) {
                missing.push('This lead is still open. Close the lead, or set the next follow-up.');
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
                    missing.push('Set a future follow-up date and time');
                }
                if (!reasonVal) {
                    missing.push('Write the follow-up task');
                }
            }
            if (hasBooking && bookingOpen && skipBookingFollowup && !bookingHasFuture) {
                missing.push('This booking is still open. Close the booking, or set the next follow-up.');
            }
            if (hasBooking && bookingOpen && !skipBookingFollowup && !bookingHasFuture) {
                var bookingAtVal = bookingFollowupAtEl ? (bookingFollowupAtEl.value || '').trim() : '';
                var bookingReasonVal = bookingFollowupReasonEl ? (bookingFollowupReasonEl.value || '').trim() : '';
                var bookingAtValid = false;
                if (bookingAtVal) {
                    var bookingParsed = new Date(bookingAtVal);
                    bookingAtValid = !isNaN(bookingParsed.getTime()) && bookingParsed.getTime() > Date.now();
                }
                if (!bookingAtVal || !bookingAtValid) {
                    missing.push('Set a future booking follow-up date and time');
                }
                if (!bookingReasonVal) {
                    missing.push('Write the booking follow-up task');
                }
            }

            var waActionKind = 'none';
            var waPhoneLabel = waBox ? (waBox.getAttribute('data-wa-phone') || 'customer') : 'customer';

            if (waBox && waBox.getAttribute('data-wa-applicable') === '1' && waModeInput) {
                var waMode = (waModeInput.value || '').trim();
                var waSessionOpen = waBox.getAttribute('data-wa-session-open') === '1';
                var waSendType = waSendTypeInput ? (waSendTypeInput.value || (waSessionOpen ? 'text' : 'template')) : (waSessionOpen ? 'text' : 'template');
                if (!waSessionOpen) waSendType = 'template';
                var waMinMsg = parseInt(waBox.getAttribute('data-wa-min-msg') || '12', 10) || 12;
                var waMinOther = parseInt(waBox.getAttribute('data-wa-min-other') || '8', 10) || 8;

                if (waMode === 'send') {
                    if (waBox.getAttribute('data-wa-can-send-other') === '1' && waSendToInput && waSendToInput.value === 'other') {
                        if (!waRecipientReady) {
                            missing.push(waRecipientMessage || 'Check the other WhatsApp number');
                        }
                    }
                    if (waSendType === 'text' && waSessionOpen) {
                        waActionKind = 'send_text';
                        var waLen = waMessageEl ? waMessageEl.value.trim().length : 0;
                        if (waMsgCountEl) {
                            if (waLen >= waMinMsg) {
                                waMsgCountEl.textContent = waLen + ' / ' + waMinMsg + ' ✓';
                                waMsgCountEl.classList.add('is-ready');
                            } else {
                                waMsgCountEl.textContent = waLen + ' / ' + waMinMsg + ' min';
                                waMsgCountEl.classList.remove('is-ready');
                            }
                        }
                        if (waLen < waMinMsg) {
                            missing.push('Write at least ' + waMinMsg + ' characters in the WhatsApp update (' + waLen + ' / ' + waMinMsg + ' now)');
                        }
                    } else {
                        waActionKind = 'send_template';
                        var tplName = waTemplateInput ? (waTemplateInput.value || '').trim() : '';
                        if (!tplName) {
                            missing.push('Select a WhatsApp template');
                        } else if (waTemplateVars) {
                            var emptyVar = false;
                            waTemplateVars.querySelectorAll('input, textarea').forEach(function (field) {
                                if ((field.value || '').trim() === '') {
                                    emptyVar = true;
                                }
                            });
                            if (emptyVar) {
                                missing.push('Fill WhatsApp template fields');
                            }
                        }
                    }
                } else if (waMode === 'skip') {
                    waActionKind = 'skip';
                    var skipCat = waSkipCategory ? (waSkipCategory.value || '').trim() : '';
                    var skipDet = waSkipDetails ? (waSkipDetails.value || '').trim() : '';
                    var needDet = skipCat === 'Other' || skipCat === 'WhatsApp cannot be sent';
                    if (waSkipDetailsReq) waSkipDetailsReq.hidden = !needDet;
                    if (!skipCat) {
                        missing.push('Select why WhatsApp is skipped');
                    } else if (needDet && skipDet.length < waMinOther) {
                        missing.push('Add at least ' + waMinOther + ' characters in Details (' + skipDet.length + ' / ' + waMinOther + ' now)');
                    }
                } else if (waMode === 'already_sent') {
                    waActionKind = 'already_sent';
                } else {
                    missing.push('Send or skip the WhatsApp update');
                }
            }

            if (editingWrapup) {
                if (waActionKind === 'send_text') {
                    saveBtn.innerHTML = '<span class="material-icons" aria-hidden="true">send</span> Save changes and send WhatsApp';
                } else if (waActionKind === 'send_template') {
                    saveBtn.innerHTML = '<span class="material-icons" aria-hidden="true">send</span> Save changes and send WhatsApp template';
                } else {
                    saveBtn.innerHTML = '<span class="material-icons" aria-hidden="true">check_circle</span> Save changes';
                }
            } else if (waActionKind === 'send_text') {
                saveBtn.innerHTML = '<span class="material-icons" aria-hidden="true">send</span> Save, send WhatsApp &amp; finish';
            } else if (waActionKind === 'send_template') {
                saveBtn.innerHTML = '<span class="material-icons" aria-hidden="true">send</span> Save, send WhatsApp template &amp; finish';
            } else if (waActionKind === 'skip') {
                saveBtn.innerHTML = '<span class="material-icons" aria-hidden="true">check_circle</span> Save &amp; finish (no WhatsApp)';
            } else {
                saveBtn.innerHTML = '<span class="material-icons" aria-hidden="true">check_circle</span> Save and finish call';
            }

            var ready = missing.length === 0;
            if (currentStatusChip) {
                var remarksMissing = needsRemarks && humanLen < minRemarks;
                var followupMissing = missing.some(function (m) {
                    return m.indexOf('follow-up') !== -1 || m.indexOf('still open') !== -1;
                });
                currentStatusChip.classList.remove('is-ok', 'is-need');
                if (ready) {
                    currentStatusChip.textContent = currentStatusChip.getAttribute('data-label-ready') || 'Ready to close';
                    currentStatusChip.classList.add('is-ok');
                    currentStatusChip.hidden = false;
                } else if (remarksMissing) {
                    currentStatusChip.textContent = currentStatusChip.getAttribute('data-label-remarks') || 'Write what happened';
                    currentStatusChip.classList.add('is-need');
                    currentStatusChip.hidden = false;
                } else if (followupMissing) {
                    currentStatusChip.textContent = currentStatusChip.getAttribute('data-label-followup') || 'Follow-up required';
                    currentStatusChip.classList.add('is-need');
                    currentStatusChip.hidden = false;
                } else {
                    currentStatusChip.hidden = true;
                }
            }
            saveBtn.disabled = !ready;
            if (submitNote) {
                submitNote.classList.remove('is-ready-send', 'is-ready-skip', 'is-blocked');
                if (!ready) {
                    submitNote.textContent = blockedFinishNote(missing);
                    submitNote.classList.add('is-blocked');
                    submitNote.setAttribute('role', 'alert');
                    submitNote.hidden = false;
                } else if (waActionKind === 'send_text') {
                    submitNote.textContent = 'Will save wrap-up & send WhatsApp message to ' + waPhoneLabel + '.';
                    submitNote.classList.add('is-ready-send');
                    submitNote.hidden = false;
                } else if (waActionKind === 'send_template') {
                    submitNote.textContent = 'Will save wrap-up & send WhatsApp template to ' + waPhoneLabel + '.';
                    submitNote.classList.add('is-ready-send');
                    submitNote.hidden = false;
                } else if (waActionKind === 'skip') {
                    submitNote.textContent = 'Will save wrap-up without sending WhatsApp (skip reason recorded).';
                    submitNote.classList.add('is-ready-skip');
                    submitNote.hidden = false;
                } else if (waActionKind === 'already_sent') {
                    submitNote.textContent = 'WhatsApp already sent — will save wrap-up without resending.';
                    submitNote.classList.add('is-ready-skip');
                    submitNote.hidden = false;
                } else {
                    submitNote.textContent = '';
                    submitNote.hidden = true;
                }
            }
            return ready;
        }

        if (callStatusBox && callStatusBox.dataset.statusBound !== '1') {
            callStatusBox.dataset.statusBound = '1';
            callStatusBox.querySelectorAll('[data-call-status]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (btn.disabled) return;
                    applyCallStatusUi(btn.getAttribute('data-call-status') || 'connected', true);
                    evaluateMain();
                });
            });
            if (callStatusInput) {
                applyCallStatusUi(callStatusInput.value || 'connected', false);
            }
        }

        initFollowupDateTimePicker();
        bindWrapupConference(evaluateMain);
        if (mainForm && mainForm.dataset.validationBound !== '1') {
            mainForm.dataset.validationBound = '1';
            if (remarksEl) {
                remarksEl.addEventListener('input', function () {
                    remarksEl.dataset.autofilled = '0';
                });
            }
            if (followupReasonEl) {
                followupReasonEl.addEventListener('input', function () {
                    followupReasonEl.dataset.manualEdit = followupReasonEl.value.trim() !== '' ? '1' : '0';
                    followupReasonEl.dataset.autofilled = '0';
                });
            }
            mainForm.querySelectorAll('[data-followup-preset]').forEach(function (presetBtn) {
                presetBtn.addEventListener('click', function () {
                    var key = presetBtn.getAttribute('data-followup-preset') || '';
                    var target = new Date();
                    if (key === '30m') {
                        target = new Date(target.getTime() + 30 * 60 * 1000);
                    } else if (key === '1h') {
                        target = new Date(target.getTime() + 60 * 60 * 1000);
                    } else if (key === '3h') {
                        target = new Date(target.getTime() + 3 * 60 * 60 * 1000);
                    } else if (key === 'tomorrow_11') {
                        target.setDate(target.getDate() + 1);
                        target.setHours(11, 0, 0, 0);
                    }
                    if (noFollowupEl && noFollowupEl.checked) {
                        noFollowupEl.checked = false;
                    }
                    if (followupAtEl) {
                        followupAtEl.value = formatDateTimeLocal(target);
                        syncFollowupPickerUi();
                        syncCallbackTemplateInputs();
                    }
                    if (followupReasonEl && (!followupReasonEl.value.trim() || followupReasonEl.dataset.autofilled === '1')) {
                        var activeBtn = activeCallStatusBtn();
                        var fallbackTask = (activeBtn && activeBtn.getAttribute('data-default-followup')) || 'Follow up with customer';
                        followupReasonEl.value = fallbackTask;
                        followupReasonEl.dataset.autofilled = '1';
                        followupReasonEl.dataset.manualEdit = '0';
                    }
                    mainForm.querySelectorAll('[data-followup-preset]').forEach(function (b) {
                        b.classList.toggle('is-active', b === presetBtn);
                    });
                    evaluateMain();
                });
            });
            if (followupAtEl) {
                followupAtEl.addEventListener('input', syncCallbackTemplateInputs);
                followupAtEl.addEventListener('change', syncCallbackTemplateInputs);
            }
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
        if (waSkipCategory && window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
            var $waSkipSelect = window.jQuery(waSkipCategory);
            if (!$waSkipSelect.hasClass('select2-hidden-accessible')) {
                var $waModalParent = window.jQuery('#call-wrapup-modal');
                $waSkipSelect.select2({
                    width: '100%',
                    placeholder: waSkipCategory.getAttribute('data-placeholder') || 'Select reason',
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    dropdownParent: $waModalParent.length ? $waModalParent : window.jQuery(document.body)
                });
                $waSkipSelect.on('change.wrapupSkip select2:select.wrapupSkip select2:clear.wrapupSkip', evaluateMain);
                $waSkipSelect.on('select2:open.wrapupSkip', function () {
                    var search = document.querySelector('.select2-container--open .select2-search__field');
                    if (search) {
                        search.placeholder = 'Search reason';
                        search.focus();
                    }
                });
            }
        }
        evaluateMain();

        var skipForm = document.getElementById('wrapup-skip-form');
        var skipCategory = document.getElementById('wrapup-skip-category');
        var skipDetails = document.getElementById('wrapup-skip-details');
        var skipDetailsReq = document.getElementById('wrapup-skip-details-req');
        var skipConfirm = document.getElementById('wrapup-skip-confirm');
        var skipNote = document.getElementById('wrapup-skip-note');
        var skipBtn = document.getElementById('wrapup-skip-submit');

        function evaluateSkip() {
            if (!skipForm || !skipCategory || !skipDetails || !skipBtn) {
                return false;
            }
            var cat = (skipCategory.value || '').trim();
            var details = (skipDetails.value || '').trim();
            var hasCategory = cat !== '';
            var minDetails = parseInt(skipForm.getAttribute('data-min-details') || '8', 10) || 8;
            var requiresConfirm = skipForm.getAttribute('data-requires-confirm') === '1';
            var isConfirmed = !requiresConfirm || Boolean(skipConfirm && skipConfirm.checked);

            skipDetails.required = hasCategory;
            if (hasCategory) {
                skipDetails.setAttribute('minlength', String(minDetails));
            } else {
                skipDetails.removeAttribute('minlength');
            }
            if (skipDetailsReq) {
                skipDetailsReq.hidden = !hasCategory;
            }
            skipDetails.placeholder = hasCategory
                ? (skipDetails.getAttribute('data-placeholder-required') || ('Explain why this call is not relevant (at least ' + minDetails + ' characters)'))
                : (skipDetails.getAttribute('data-placeholder-empty') || 'Select a reason first, then add details');

            var valid = hasCategory && details.length >= minDetails && isConfirmed;
            skipBtn.disabled = !valid;
            if (skipNote) {
                skipNote.classList.remove('is-blocked');
                if (hasCategory && details.length < minDetails) {
                    skipNote.textContent = 'Cannot finish yet: Write at least ' + minDetails + ' characters explaining why this call is not relevant (' + details.length + ' / ' + minDetails + ' now).';
                    skipNote.classList.add('is-blocked');
                    skipNote.setAttribute('role', 'alert');
                    skipNote.hidden = false;
                } else if (hasCategory && !isConfirmed) {
                    skipNote.textContent = 'Cannot finish yet: Confirm the checkbox above.';
                    skipNote.classList.add('is-blocked');
                    skipNote.setAttribute('role', 'alert');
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
            clearDraft(openCallId);
            draftRestored = false;
            var openLinkedToggle = form.querySelector('#wrapup-open-linked');
            var openLinkedAfterClose = !openLinkedToggle || openLinkedToggle.checked;
            if (result.payload && result.payload.redirect_url && openLinkedAfterClose) {
                openLinkedRecord(result.payload);
                return;
            }
            if (result.payload && result.payload.whatsapp_warning) {
                notify('warning', result.payload.whatsapp_warning);
            } else if (result.payload && result.payload.message) {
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
        closeLinkConfirmModal();
    }

    var pendingConfirmForm = null;
    var pendingConfirmBtn = null;

    function getLinkConfirmModal() {
        return document.getElementById('call-wrapup-link-confirm-modal');
    }

    function closeLinkConfirmModal() {
        var modal = getLinkConfirmModal();
        pendingConfirmForm = null;
        pendingConfirmBtn = null;
        if (modal && modal.classList.contains('show') && window.bootstrap && bootstrap.Modal) {
            var instance = bootstrap.Modal.getInstance(modal);
            if (instance) {
                instance.hide();
            }
        }
    }

    function raiseConfirmBackdrop() {
        var backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 0) {
            var last = backdrops[backdrops.length - 1];
            last.classList.add('call-wrapup-confirm-backdrop');
            last.style.zIndex = '2195';
        }
    }

    function bindLinkConfirmModal() {
        var modal = getLinkConfirmModal();
        if (!modal) {
            return;
        }
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
        var duplicates = document.querySelectorAll('#call-wrapup-link-confirm-modal');
        if (duplicates.length > 1) {
            Array.prototype.slice.call(duplicates, 1).forEach(function (duplicate) {
                duplicate.remove();
            });
            modal = getLinkConfirmModal();
        }
        if (!modal || modal.dataset.bound === '1') {
            return;
        }
        modal.dataset.bound = '1';
        var reason = document.getElementById('call-wrapup-link-confirm-reason');
        var submitBtn = document.getElementById('call-wrapup-link-confirm-submit');
        if (reason && submitBtn) {
            reason.addEventListener('change', function () {
                submitBtn.disabled = !reason.checked;
            });
        }
        if (submitBtn) {
            submitBtn.addEventListener('click', function () {
                if (!pendingConfirmForm || (reason && !reason.checked)) {
                    return;
                }
                var form = pendingConfirmForm;
                var btn = pendingConfirmBtn;
                form.dataset.wrapupConfirmed = '1';
                pendingConfirmForm = null;
                pendingConfirmBtn = null;
                var instance = window.bootstrap && bootstrap.Modal ? bootstrap.Modal.getInstance(modal) : null;
                if (instance) {
                    modal.addEventListener('hidden.bs.modal', function () {
                        submitAsyncLinkForm(form, btn);
                    }, { once: true });
                    instance.hide();
                    return;
                }
                submitAsyncLinkForm(form, btn);
            });
        }
        modal.addEventListener('shown.bs.modal', raiseConfirmBackdrop);
        modal.addEventListener('hidden.bs.modal', function () {
            restoreActionButton(pendingConfirmBtn);
            pendingConfirmForm = null;
            pendingConfirmBtn = null;
            if (reason) {
                reason.checked = false;
            }
            if (submitBtn) {
                submitBtn.disabled = true;
            }
            if (!document.body.classList.contains('call-wrapup-open')) {
                return;
            }
            document.body.classList.add('modal-open');
        });
    }

    function openLinkConfirmModal(form, triggerBtn) {
        bindLinkConfirmModal();
        var modal = getLinkConfirmModal();
        if (!modal || !window.bootstrap || !bootstrap.Modal) {
            notify('error', 'Could not open the link confirmation.');
            return;
        }
        pendingConfirmForm = form;
        pendingConfirmBtn = triggerBtn || null;
        var title = document.getElementById('call-wrapup-link-confirm-target');
        var meta = document.getElementById('call-wrapup-link-confirm-meta');
        var warning = document.getElementById('call-wrapup-link-confirm-warning');
        var reason = document.getElementById('call-wrapup-link-confirm-reason');
        var reasonLabel = document.getElementById('call-wrapup-link-confirm-reason-label');
        var submitBtn = document.getElementById('call-wrapup-link-confirm-submit');
        if (title) {
            title.textContent = form.getAttribute('data-wrapup-confirm-title') || '';
        }
        if (meta) {
            meta.textContent = form.getAttribute('data-wrapup-confirm-meta') || '';
        }
        if (warning) {
            warning.textContent = form.getAttribute('data-wrapup-confirm-warning') || '';
        }
        if (reasonLabel) {
            reasonLabel.textContent = form.getAttribute('data-wrapup-confirm-reason') || '';
        }
        if (reason) {
            reason.checked = false;
        }
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = form.getAttribute('data-wrapup-confirm-submit') || submitBtn.textContent;
        }
        bootstrap.Modal.getOrCreateInstance(modal, {
            backdrop: 'static',
            keyboard: true
        }).show();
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

        var draftCallStatus = '';
        var draftRemarks = '';
        var draftFollowupReason = '';
        var draftWaMessage = '';
        if (preserveDraft) {
            var csEl = document.getElementById('wrapup-call-status');
            var rEl = document.getElementById('wrapup-remarks');
            var frEl = document.getElementById('wrapup-followup-reason');
            var waEl = document.getElementById('wrapup-wa-message');
            draftCallStatus = csEl ? csEl.value : '';
            draftRemarks = rEl ? rEl.value : '';
            draftFollowupReason = frEl ? frEl.value : '';
            draftWaMessage = waEl ? waEl.value : '';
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
            destroyWrapupSelects();
            bodyEl.innerHTML = freshBody.innerHTML;
            captureDraftBaseline();
            if (preserveDraft) {
                if (draftCallStatus) {
                    var nextCs = document.getElementById('wrapup-call-status');
                    var nextCsBtn = document.querySelector('#wrapup-call-status-box [data-call-status="' + draftCallStatus + '"]');
                    if (nextCs && nextCsBtn && !nextCsBtn.disabled) {
                        nextCs.value = draftCallStatus;
                    }
                }
                var nextRemarks = document.getElementById('wrapup-remarks');
                if (nextRemarks && !nextRemarks.value && draftRemarks) {
                    nextRemarks.value = draftRemarks;
                }
                var nextReason = document.getElementById('wrapup-followup-reason');
                if (nextReason && !nextReason.value && draftFollowupReason) {
                    nextReason.value = draftFollowupReason;
                }
                var nextWa = document.getElementById('wrapup-wa-message');
                if (nextWa && !nextWa.value && draftWaMessage) {
                    nextWa.value = draftWaMessage;
                }
            }
            bindWrapupValidation();
            bindLinkConfirmModal();
            bindWrapupSplit();
            if (typeof window.bootCallLinkModal === 'function') {
                window.bootCallLinkModal();
            }
            document.body.classList.add('call-wrapup-open', 'modal-open');
            document.body.classList.toggle('call-wrapup-lock', openIsLocked);
        }).catch(function () {});
    }

    function restoreActionButton(btn) {
        if (!btn) {
            return;
        }
        btn.disabled = false;
        btn.classList.remove('is-loading');
        btn.removeAttribute('aria-busy');
        if (btn.dataset.originalHtml != null) {
            btn.innerHTML = btn.dataset.originalHtml;
            delete btn.dataset.originalHtml;
        }
        delete btn.dataset.loading;
    }

    function submitAsyncLinkForm(form, triggerBtn) {
        if (!form || form.dataset.submitting === '1') {
            return;
        }
        var needsConfirm = form.getAttribute('data-wrapup-confirm') === '1';
        if (needsConfirm && form.dataset.wrapupConfirmed !== '1') {
            openLinkConfirmModal(form, triggerBtn);
            return;
        }
        form.dataset.wrapupConfirmed = '0';

        form.dataset.submitting = '1';
        var btn = triggerBtn || form.querySelector('button[type="submit"], button[data-wrapup-async-link-btn], button:not([type])');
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
                restoreActionButton(btn);
                return;
            }
            manualMutated = true;
            closeLinkModalOnly();
            if (result.payload && result.payload.message) {
                notify('success', result.payload.message);
            }
            if (result.payload && result.payload.wrapup_pending
                && !document.body.classList.contains('call-wrapup-lock')
                && !document.body.classList.contains('call-wrapup-open')
                && typeof window.refreshCallWrapupLock === 'function') {
                window.refreshCallWrapupLock();
            }
            return reloadModalBody(true);
        }).catch(function () {
            notify('error', 'Could not link this call.');
            restoreActionButton(btn);
        }).finally(function () {
            form.dataset.submitting = '0';
        });
    }

    window.submitWrapupAsyncLinkForm = submitAsyncLinkForm;

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-wrapup-async-link-btn]');
        if (!btn) {
            return;
        }
        var form = btn.form || btn.closest('form');
        if (!form || form.getAttribute('data-wrapup-async-link') !== '1') {
            return;
        }
        event.preventDefault();
        submitAsyncLinkForm(form, btn);
    });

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
    }, true);

    function syncWrapupConferenceJson() {
        var box = document.getElementById('wrapup-conference-box');
        var formatInput = document.getElementById('wrapup-call-format');
        var jsonInput = document.getElementById('wrapup-conference-json');
        if (!box || !formatInput || !jsonInput) return;
        if (formatInput.value !== 'conference') {
            jsonInput.value = '';
            return;
        }
        var participants = [{
            type: 'customer',
            id: box.getAttribute('data-customer-id') || null,
            name: box.getAttribute('data-customer-name') || 'Customer',
            phone: box.getAttribute('data-customer-phone') || null
        }];
        box.querySelectorAll('.js-wrapup-conference-provider').forEach(function (sel) {
            var id = window.jQuery ? window.jQuery(sel).val() : sel.value;
            if (id) participants.push({ type: 'provider', id: id });
        });
        jsonInput.value = JSON.stringify(participants);
    }

    function bindWrapupConference(evaluate) {
        var box = document.getElementById('wrapup-conference-box');
        if (!box || box.dataset.bound === '1') return;
        box.dataset.bound = '1';
        var formatInput = document.getElementById('wrapup-call-format');
        var panel = document.getElementById('wrapup-conference-panel');
        var list = document.getElementById('wrapup-conference-providers');
        var addBtn = document.getElementById('wrapup-conference-add');
        var searchUrl = box.getAttribute('data-provider-search-url') || '';
        var existing = [];
        var existingEl = document.getElementById('wrapup-conference-existing');
        var existingRaw = existingEl ? (existingEl.textContent || '[]') : (box.getAttribute('data-existing-providers') || '[]');
        try { existing = JSON.parse(existingRaw); } catch (e) { existing = []; }
        if (!Array.isArray(existing)) existing = [];

        function setFormat(value) {
            if (formatInput) formatInput.value = value;
            if (panel) panel.hidden = value !== 'conference';
            box.querySelectorAll('[data-wrapup-format]').forEach(function (btn) {
                var active = btn.getAttribute('data-wrapup-format') === value;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            syncWrapupConferenceJson();
            if (typeof evaluate === 'function') evaluate();
        }

        function initProviderSelect(select, initial) {
            if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) return;
            var $select = window.jQuery(select);
            $select.select2({
                width: '100%',
                dropdownParent: window.jQuery('#call-wrapup-modal'),
                placeholder: 'Search provider by name or phone',
                allowClear: true,
                minimumInputLength: 0,
                minimumResultsForSearch: 0,
                ajax: {
                    url: searchUrl,
                    dataType: 'json',
                    delay: 200,
                    data: function (params) { return { q: params.term || '' }; },
                    processResults: function (data) { return { results: data.results || [] }; }
                }
            });
            if (initial && initial.id) {
                var option = new Option(initial.name || 'Provider', initial.id, true, true);
                $select.append(option).trigger('change');
            }
            $select.on('change.wrapupConference select2:select.wrapupConference select2:clear.wrapupConference', function () {
                syncWrapupConferenceJson();
                if (typeof evaluate === 'function') evaluate();
            });
            $select.on('select2:open.wrapupConference', function () {
                var search = document.querySelector('.select2-container--open .select2-search__field');
                if (search) {
                    search.placeholder = 'Search provider';
                    search.focus();
                }
            });
        }

        function addProviderRow(initial) {
            if (!list) return;
            var row = document.createElement('div');
            row.className = 'call-wrapup__conference-row';
            row.innerHTML = '<select class="form-control js-select js-select-manual js-wrapup-conference-provider" data-dropdown-parent="#call-wrapup-modal"><option value=""></option></select>'
                + '<button type="button" class="call-wrapup__conference-remove" aria-label="Remove provider"><span class="material-icons" aria-hidden="true">close</span></button>';
            list.appendChild(row);
            var select = row.querySelector('select');
            initProviderSelect(select, initial || null);
            row.querySelector('.call-wrapup__conference-remove').addEventListener('click', function () {
                if (window.jQuery && window.jQuery(select).data('select2')) {
                    window.jQuery(select).select2('destroy');
                }
                row.remove();
                syncWrapupConferenceJson();
                if (typeof evaluate === 'function') evaluate();
            });
        }

        box.querySelectorAll('[data-wrapup-format]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setFormat(btn.getAttribute('data-wrapup-format') || 'single');
            });
        });
        if (addBtn) {
            addBtn.addEventListener('click', function () { addProviderRow(null); });
        }
        if (existing.length) {
            existing.forEach(function (provider) { addProviderRow(provider); });
        } else {
            addProviderRow(null);
        }
        setFormat(formatInput ? formatInput.value : 'single');
    }

    function destroyWrapupSelects() {
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) {
            return;
        }
        document.querySelectorAll('.js-wrapup-conference-provider').forEach(function (el) {
            var $el = window.jQuery(el);
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.off('.wrapupConference').select2('destroy');
            }
        });
        ['wrapup-skip-category', 'wrapup-wa-skip-category'].forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) return;
            var $el = window.jQuery(el);
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.off('.wrapupSkip').select2('destroy');
            }
        });
    }

    function cleanupModalDom() {
        var root = getRoot();
        closeFollowupPickers();
        destroyWrapupSelects();
        document.body.classList.remove('call-wrapup-open', 'call-wrapup-lock');
        if (root) {
            root.innerHTML = '';
        }
        var confirmModal = getLinkConfirmModal();
        if (confirmModal) {
            closeLinkConfirmModal();
            if (window.bootstrap && bootstrap.Modal) {
                var confirmInstance = bootstrap.Modal.getInstance(confirmModal);
                if (confirmInstance) {
                    confirmInstance.dispose();
                }
            }
            confirmModal.remove();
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

    function readDraftFields() {
        var values = {};
        draftFields.forEach(function (id) {
            var el = document.getElementById(id);
            if (el) values[id] = el.value || '';
        });
        var noFollowup = document.getElementById('wrapup-no-followup');
        if (noFollowup) values['wrapup-no-followup'] = noFollowup.checked ? '1' : '0';
        return values;
    }

    function captureDraftBaseline() {
        draftBaseline = readDraftFields();
    }

    function clearDraft(callId) {
        if (!callId) return;
        try { window.sessionStorage.removeItem(draftPrefix + callId); } catch (e) {}
    }

    function saveDraft(callId) {
        if (!callId) return;
        var current = readDraftFields();
        var changed = {};
        Object.keys(current).forEach(function (id) {
            if (current[id] !== (draftBaseline[id] || '')) {
                changed[id] = current[id];
            }
        });
        if (!Object.keys(changed).length) {
            clearDraft(callId);
            return;
        }
        try {
            window.sessionStorage.setItem(draftPrefix + callId, JSON.stringify({ at: Date.now(), fields: changed }));
        } catch (e) {}
    }

    function restoreDraft(callId) {
        draftRestored = false;
        var draft = null;
        try {
            draft = JSON.parse(window.sessionStorage.getItem(draftPrefix + callId) || 'null');
        } catch (e) {}
        clearDraft(callId);
        if (!draft || !draft.fields || Date.now() - (draft.at || 0) > 60 * 60 * 1000) {
            return;
        }
        draftRestored = true;
        Object.keys(draft.fields).forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) return;
            var value = String(draft.fields[id] || '');
            if (id === 'wrapup-no-followup') {
                el.checked = value === '1';
                return;
            }
            if (id === 'wrapup-call-status') {
                var btn = document.querySelector('#wrapup-call-status-box [data-call-status="' + value + '"]');
                if (!btn || btn.disabled) return;
            }
            el.value = value;
            if (id === 'wrapup-remarks') el.dataset.autofilled = '0';
            if (id === 'wrapup-followup-reason') el.dataset.manualEdit = value.trim() !== '' ? '1' : '0';
        });
        syncFollowupPickerUi();
    }

    function keepRestoredDraft() {
        if (draftRestored && openCallId && document.getElementById('call-wrapup-modal')) {
            saveDraft(openCallId);
        }
        draftRestored = false;
    }

    function hideModal() {
        var modalEl = document.getElementById('call-wrapup-modal');
        keepRestoredDraft();
        openIsLocked = false;
        openedManually = false;
        manualMutated = false;
        splitOpen = false;
        splitKind = 'lead';
        splitPreview = null;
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

    function splitStateKey() {
        return splitStoragePrefix + (openCallId || '');
    }

    function readSplitPref() {
        if (!openCallId) {
            return null;
        }
        try {
            return JSON.parse(window.sessionStorage.getItem(splitStateKey()) || 'null');
        } catch (e) {
            return null;
        }
    }

    function writeSplitPref() {
        if (!openCallId) {
            return;
        }
        try {
            window.sessionStorage.setItem(splitStateKey(), JSON.stringify({
                open: splitOpen,
                kind: splitKind
            }));
        } catch (e) {}
    }

    function splitRecord(kind) {
        var root = document.querySelector('#call-wrapup-modal .call-wrapup');
        if (!root) {
            return null;
        }
        var url = root.getAttribute('data-split-' + kind + '-url') || '';
        if (!url) {
            return null;
        }
        return {
            kind: kind,
            url: url,
            tab: root.getAttribute('data-split-' + kind + '-tab-url') || url,
            title: root.getAttribute('data-split-' + kind + '-title') || kind
        };
    }

    function activeSplitRecord() {
        if (splitPreview && splitPreview.url) {
            return splitPreview;
        }
        return splitRecord(splitKind) || splitRecord('lead') || splitRecord('booking');
    }

    function paintSplitChrome() {
        var modal = document.getElementById('call-wrapup-modal');
        var openLabel = (modal && modal.getAttribute('data-label-split-open')) || 'View side by side';
        var hideLabel = (modal && modal.getAttribute('data-label-split-hide')) || 'Hide side by side';
        document.querySelectorAll('[data-wrapup-split-label]').forEach(function (el) {
            el.textContent = splitOpen ? hideLabel : openLabel;
        });
        var current = activeSplitRecord();
        var title = document.getElementById('wrapup-split-title');
        var kindEl = document.getElementById('wrapup-split-kind');
        var tab = document.getElementById('wrapup-split-new-tab');
        if (title && current) {
            title.textContent = current.title;
        }
        if (kindEl && modal && current) {
            kindEl.textContent = current.kind === 'booking'
                ? (modal.getAttribute('data-label-booking') || 'Booking')
                : (modal.getAttribute('data-label-lead') || 'Lead');
        }
        if (tab && current) {
            tab.href = current.tab;
        }
        document.querySelectorAll('[data-wrapup-split-kind]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-wrapup-split-kind') === splitKind);
        });
        var headerToggle = document.querySelector('.call-wrapup-modal__split');
        if (headerToggle) {
            headerToggle.hidden = !splitOpen && !splitRecord('lead') && !splitRecord('booking');
        }
        var switcher = document.getElementById('wrapup-split-switch');
        if (switcher) {
            switcher.hidden = !(splitRecord('lead') && splitRecord('booking'));
        }
    }

    function refreshWrapupFollowupState() {
        var form = document.getElementById('wrapup-main-form');
        if (!form) {
            return;
        }
        var url = form.getAttribute('data-followup-state-url');
        if (!url) {
            return;
        }
        fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.ok ? response.json() : null;
        }).then(function (state) {
            if (!state) {
                return;
            }
            form.setAttribute('data-lead-open', state.lead_open ? '1' : '0');
            form.setAttribute('data-booking-open', state.booking_open ? '1' : '0');
            form.setAttribute('data-lead-future-followup', state.lead_has_future_followup ? '1' : '0');
            form.setAttribute('data-booking-future-followup', state.booking_has_future_followup ? '1' : '0');
            var leadBox = document.querySelector('#wrapup-main-form .call-wrapup__followup-box:not(#wrapup-booking-followup-box)');
            var bookingBox = document.getElementById('wrapup-booking-followup-box');
            if (leadBox) {
                leadBox.hidden = !state.lead_open;
            }
            if (bookingBox) {
                bookingBox.hidden = !state.booking_open;
            }
            if (!state.lead_open) {
                var noLead = document.getElementById('wrapup-no-followup');
                if (noLead) {
                    noLead.checked = true;
                }
            }
            if (!state.booking_open) {
                var noBooking = document.getElementById('wrapup-booking-no-followup');
                if (noBooking) {
                    noBooking.checked = true;
                }
            }
            form.dispatchEvent(new Event('change', { bubbles: true }));
        }).catch(function () {});
    }

    function loadSplitFrame() {
        var frame = document.getElementById('wrapup-split-frame');
        var loadingEl = document.getElementById('wrapup-split-loading');
        var current = activeSplitRecord();
        if (!frame || !current) {
            return;
        }
        if (frame.dataset.splitBound !== '1') {
            frame.dataset.splitBound = '1';
            frame.addEventListener('load', function () {
                var src = frame.getAttribute('src') || '';
                if (!src || src === 'about:blank') {
                    return;
                }
                if (frame._splitLoadTimer) {
                    clearTimeout(frame._splitLoadTimer);
                    frame._splitLoadTimer = null;
                }
                if (loadingEl) {
                    loadingEl.hidden = true;
                }
                try {
                    var loc = frame.contentWindow.location;
                    if (!loc || !loc.href || loc.href === 'about:blank') {
                        return;
                    }
                    var next = new URL(loc.href);
                    if (next.origin === window.location.origin && next.pathname.indexOf('/admin') === 0 && !next.searchParams.has('in_modal')) {
                        next.searchParams.set('in_modal', '1');
                        frame.src = next.href;
                        return;
                    }
                    var tabLink = document.getElementById('wrapup-split-new-tab');
                    if (tabLink) {
                        next.searchParams.delete('in_modal');
                        next.searchParams.delete('inModal');
                        tabLink.href = next.href;
                    }
                    refreshWrapupFollowupState();
                } catch (e) {}
            });
        }
        if (frame.getAttribute('src') !== current.url) {
            if (loadingEl) {
                loadingEl.hidden = false;
            }
            if (frame._splitLoadTimer) {
                clearTimeout(frame._splitLoadTimer);
            }
            frame._splitLoadTimer = setTimeout(function () {
                if (loadingEl) {
                    loadingEl.hidden = true;
                }
            }, 12000);
            frame.src = current.url;
        } else if (loadingEl) {
            loadingEl.hidden = true;
        }
    }

    function setSplitOpen(open) {
        var modal = document.getElementById('call-wrapup-modal');
        var record = document.getElementById('wrapup-split-record');
        var canSplit = Boolean(activeSplitRecord());
        splitOpen = Boolean(open) && canSplit && Boolean(modal);
        if (!splitOpen) {
            splitPreview = null;
            if (modal) {
                modal.classList.remove('is-side-by-side');
            }
            if (record) {
                record.hidden = true;
            }
            var frame = document.getElementById('wrapup-split-frame');
            if (frame) {
                frame.src = 'about:blank';
            }
            paintSplitChrome();
            writeSplitPref();
            return;
        }
        if (!splitPreview && !splitRecord(splitKind)) {
            splitKind = splitRecord('lead') ? 'lead' : 'booking';
        }
        modal.classList.add('is-side-by-side');
        if (record) {
            record.hidden = false;
        }
        paintSplitChrome();
        writeSplitPref();
        loadSplitFrame();
    }

    function bindWrapupSplit() {
        var lead = splitRecord('lead');
        var booking = splitRecord('booking');
        if (lead || booking) {
            splitPreview = null;
        }
        if (!lead && !booking && !splitPreview && !document.querySelector('#call-wrapup-modal [data-wrapup-split-preview]')) {
            splitOpen = false;
            var modal = document.getElementById('call-wrapup-modal');
            var record = document.getElementById('wrapup-split-record');
            if (modal) {
                modal.classList.remove('is-side-by-side');
            }
            if (record) {
                record.hidden = true;
            }
            paintSplitChrome();
            return;
        }
        var pref = readSplitPref();
        if (!splitPreview) {
            if (pref && pref.kind && splitRecord(pref.kind)) {
                splitKind = pref.kind;
            } else if (!splitRecord(splitKind)) {
                splitKind = lead ? 'lead' : 'booking';
            }
        }
        if ((lead || booking) && (splitOpen || (pref && pref.open))) {
            setSplitOpen(true);
        } else if (splitPreview && splitOpen) {
            setSplitOpen(true);
        } else {
            paintSplitChrome();
        }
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
                if (!modalEl.isConnected) {
                    if (document.querySelector('#call-wrapup-modal.show')) {
                        document.body.classList.add('modal-open');
                    }
                    return;
                }
                if (openIsLocked) {
                    return;
                }
                keepRestoredDraft();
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
        bindLinkConfirmModal();
        bindWrapupSplit();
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
            if (!liveRoot || redirecting) {
                return;
            }
            liveRoot.innerHTML = html;
            var linkModals = document.querySelectorAll('#call-link-lead-modal');
            if (linkModals.length > 1) {
                Array.prototype.slice.call(linkModals, 1).forEach(function (duplicate) {
                    duplicate.remove();
                });
            }
            var confirmModals = document.querySelectorAll('#call-wrapup-link-confirm-modal');
            if (confirmModals.length > 1) {
                Array.prototype.slice.call(confirmModals, 1).forEach(function (duplicate) {
                    duplicate.remove();
                });
            }
            runScripts(liveRoot);
            bindLinkConfirmModal();
            var loadedModal = document.getElementById('call-wrapup-modal');
            captureDraftBaseline();
            restoreDraft((loadedModal && loadedModal.getAttribute('data-call-id')) || callId);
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
        var kindBtn = event.target.closest('[data-wrapup-split-kind]');
        if (kindBtn && document.getElementById('call-wrapup-modal')) {
            event.preventDefault();
            splitKind = kindBtn.getAttribute('data-wrapup-split-kind') || 'lead';
            setSplitOpen(true);
            return;
        }
        var previewBtn = event.target.closest('[data-wrapup-split-preview]');
        if (previewBtn && document.getElementById('call-wrapup-modal')) {
            event.preventDefault();
            var previewUrl = previewBtn.getAttribute('data-split-url') || '';
            if (splitOpen && splitPreview && splitPreview.url === previewUrl) {
                setSplitOpen(false);
                return;
            }
            splitPreview = {
                kind: previewBtn.getAttribute('data-split-kind') || 'lead',
                url: previewUrl,
                tab: previewBtn.getAttribute('data-split-tab-url') || previewUrl,
                title: previewBtn.getAttribute('data-split-title') || ''
            };
            splitKind = splitPreview.kind;
            setSplitOpen(true);
            return;
        }
        var splitToggle = event.target.closest('[data-wrapup-split-toggle]');
        if (splitToggle && document.getElementById('call-wrapup-modal')) {
            event.preventDefault();
            setSplitOpen(!splitOpen);
            return;
        }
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

    function postJson(url) {
        return fetch(url, {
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
        });
    }

    function hideSnoozePill() {
        hideSnoozePills();
    }

    function hideSnoozePills() {
        snoozeEndsAt = 0;
        if (snoozeTimer) {
            window.clearInterval(snoozeTimer);
            snoozeTimer = null;
        }
        var stack = document.getElementById('call-wrapup-snooze-stack');
        if (stack) {
            stack.remove();
        }
        var pill = document.getElementById('call-wrapup-snooze');
        if (pill) {
            pill.remove();
        }
    }

    function snoozeStack() {
        var stack = document.getElementById('call-wrapup-snooze-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'call-wrapup-snooze-stack';
            stack.className = 'call-wrapup-snooze-stack';
            document.body.appendChild(stack);
        }
        return stack;
    }

    function formatSnoozeClock(left) {
        var secs = left % 60;
        return Math.floor(left / 60) + ':' + (secs < 10 ? '0' : '') + secs;
    }

    function tickSnoozePills() {
        var pills = document.querySelectorAll('#call-wrapup-snooze-stack .call-wrapup-snooze');
        if (!pills.length) {
            return;
        }
        var expired = false;
        Array.prototype.forEach.call(pills, function (pill) {
            var endsAt = parseInt(pill.getAttribute('data-ends-at') || '0', 10) || 0;
            var left = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));
            var timeEl = pill.querySelector('.call-wrapup-snooze__time');
            if (timeEl) {
                timeEl.textContent = formatSnoozeClock(left);
            }
            if (left <= 0) {
                expired = true;
            }
        });
        if (expired) {
            if (snoozeTimer) {
                window.clearInterval(snoozeTimer);
                snoozeTimer = null;
            }
            window.setTimeout(check, 1000);
        }
    }

    function bindSnoozeResume(pill) {
        var resumeBtn = pill.querySelector('.call-wrapup-snooze__resume');
        if (!resumeBtn || resumeBtn.dataset.bound === '1') {
            return;
        }
        resumeBtn.dataset.bound = '1';
        resumeBtn.addEventListener('click', function () {
            resumeBtn.disabled = true;
            postJson(pill.getAttribute('data-resume-url')).then(function (result) {
                if (!result.ok) {
                    throw new Error('resume failed');
                }
                checkEpoch++;
                pill.remove();
                check();
            }).catch(function () {
                resumeBtn.disabled = false;
                notify('error', 'Could not reopen this call.');
            });
        });
    }

    function showSnoozePills(states) {
        states = Array.isArray(states) ? states.filter(function (state) {
            return state && state.call_id;
        }) : [];
        if (!states.length) {
            hideSnoozePills();
            return;
        }
        var stack = snoozeStack();
        var keep = {};
        states.forEach(function (state) {
            keep[String(state.call_id)] = true;
            var pill = stack.querySelector('.call-wrapup-snooze[data-call-id="' + String(state.call_id) + '"]');
            if (!pill) {
                pill = document.createElement('div');
                pill.className = 'call-wrapup-snooze';
                pill.setAttribute('role', 'region');
                pill.setAttribute('aria-label', 'Snoozed call wrap-up');
                pill.setAttribute('data-call-id', String(state.call_id));
                pill.innerHTML = ''
                    + '<span class="material-icons" aria-hidden="true">snooze</span>'
                    + '<span class="call-wrapup-snooze__text">Call <strong class="call-wrapup-snooze__phone"></strong> snoozed · <span class="call-wrapup-snooze__time"></span></span>'
                    + '<button type="button" class="call-wrapup-snooze__resume">Finish now</button>';
                stack.appendChild(pill);
                bindSnoozeResume(pill);
            }
            pill.setAttribute('data-resume-url', state.resume_url || '');
            pill.setAttribute('data-ends-at', String(Date.now() + (parseInt(state.remaining_seconds || 0, 10) || 0) * 1000));
            pill.querySelector('.call-wrapup-snooze__phone').textContent = state.phone || '';
        });
        Array.prototype.slice.call(stack.querySelectorAll('.call-wrapup-snooze')).forEach(function (pill) {
            if (!keep[pill.getAttribute('data-call-id')]) {
                pill.remove();
            }
        });
        if (!snoozeTimer) {
            snoozeTimer = window.setInterval(tickSnoozePills, 1000);
        }
        tickSnoozePills();
    }

    function showSnoozePill(state) {
        showSnoozePills(state && state.call_id ? [state] : []);
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-call-wrapup-snooze]');
        if (!btn || btn.disabled) {
            return;
        }
        event.preventDefault();
        btn.disabled = true;
        var callId = openCallId;
        postJson(btn.getAttribute('data-call-wrapup-snooze')).then(function (result) {
            checkEpoch++;
            if (!result.ok) {
                btn.disabled = false;
                notify('info', (result.payload && result.payload.message) || 'Could not snooze this call.');
                check();
                return;
            }
            saveDraft(callId);
            draftRestored = false;
            hideModal();
            showSnoozePills((result.payload && result.payload.snoozes) || (result.payload && result.payload.snooze ? [result.payload.snooze] : []));
            check();
        }).catch(function () {
            btn.disabled = false;
            notify('error', 'Could not snooze this call.');
        });
    });

    function check() {
        if (redirecting) {
            return;
        }
        var epoch = checkEpoch;
        fetch(pendingUrl, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            if (!response.ok) {
                return null;
            }
            return response.json();
        }).then(function (data) {
            if (!data || redirecting || epoch !== checkEpoch) {
                return;
            }
            showSnoozePills(Array.isArray(data.snoozes) ? data.snoozes : (data.snooze ? [data.snooze] : []));
            if (data.pending && (data.modal_url || data.url)) {
                hideAlert();
                if (openCallId && !openIsLocked && document.getElementById('call-wrapup-modal')) {
                    saveDraft(openCallId);
                    draftRestored = false;
                    hideModal();
                }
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

    showPendingFlash();
    window.addEventListener('pageshow', function (event) {
        if (event.persisted && redirecting) {
            redirecting = false;
            check();
        }
    });
    window.refreshCallWrapupLock = check;
    check();
    window.setInterval(check, 8000);
    document.addEventListener('turbo:load', check);
    document.addEventListener('turbo:frame-load', check);
})();
