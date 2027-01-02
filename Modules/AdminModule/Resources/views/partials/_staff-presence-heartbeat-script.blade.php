<script>
(function () {
    'use strict';

    var HEARTBEAT_MS = {{ app(\Modules\AdminModule\Services\StaffPresenceService::class)->isLocalIdleTestMode() ? 10000 : 45000 }};
    var DEFAULT_IDLE_CUTOFF_SEC = {{ app(\Modules\AdminModule\Services\StaffPresenceService::class)->isLocalIdleTestMode() ? 30 : max(60, ((int) app(\Modules\AdminModule\Services\EmployeeShiftService::class)->settings()->idle_cutoff_minutes) * 60) }};
    var INTERACTION_KEY = 'pk_staff_last_interaction_at';
    var HEARTBEAT_LOCK_KEY = 'pk_staff_last_heartbeat_at';
    var TIMER_SYNC_KEY = 'pk_staff_presence_timer_sync';
    var URL_TRACK_KEY = 'pk_staff_same_url_track';
    var DEVICE_ID_KEY = 'pk_staff_device_id';
    var TAB_INSTANCE_KEY = 'pk_staff_presence_tab_id';
    var TABS_REGISTRY_KEY = 'pk_staff_presence_tabs';
    var TAB_STALE_MS = 90000;
    var HEARTBEAT_URL = @json(route('admin.staff-presence.heartbeat'));
    var STATUS_URL = @json(route('admin.staff-presence.status'));

    function getOrCreateDeviceKey() {
        try {
            var existing = localStorage.getItem(DEVICE_ID_KEY);
            if (existing && existing.length >= 8) {
                return existing;
            }
            var generated = (window.crypto && typeof window.crypto.randomUUID === 'function')
                ? window.crypto.randomUUID()
                : ('dev-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12));
            localStorage.setItem(DEVICE_ID_KEY, generated);
            return generated;
        } catch (e) {
            return '';
        }
    }
    var STAFF_DEVICE_KEY = getOrCreateDeviceKey();
    var STAFF_TAB_ID = getOrCreateTabId();

    function getOrCreateTabId() {
        try {
            var existing = sessionStorage.getItem(TAB_INSTANCE_KEY);
            if (existing && existing.length >= 8) {
                return existing;
            }
            var generated = (window.crypto && typeof window.crypto.randomUUID === 'function')
                ? window.crypto.randomUUID()
                : ('tab-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12));
            sessionStorage.setItem(TAB_INSTANCE_KEY, generated);
            return generated;
        } catch (e) {
            return 'tab-' + Date.now().toString(36);
        }
    }

    function readTabRegistry() {
        try {
            var parsed = JSON.parse(localStorage.getItem(TABS_REGISTRY_KEY) || '{}');
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (e) {
            return {};
        }
    }

    function writeTabRegistry(tabs) {
        try {
            localStorage.setItem(TABS_REGISTRY_KEY, JSON.stringify(tabs || {}));
        } catch (e) {}
    }

    function pruneTabRegistry(tabs, now) {
        Object.keys(tabs).forEach(function (id) {
            if (!tabs[id] || (now - (parseInt(tabs[id].ts, 10) || 0)) > TAB_STALE_MS) {
                delete tabs[id];
            }
        });
        return tabs;
    }

    function publishTabState() {
        var now = Date.now();
        var tabs = pruneTabRegistry(readTabRegistry(), now);
        tabs[STAFF_TAB_ID] = {
            visible: !document.hidden,
            ts: now
        };
        writeTabRegistry(tabs);
        return tabs;
    }

    function removeTabState() {
        var tabs = pruneTabRegistry(readTabRegistry(), Date.now());
        delete tabs[STAFF_TAB_ID];
        writeTabRegistry(tabs);
    }

    function siblingTabVisible() {
        var tabs = pruneTabRegistry(readTabRegistry(), Date.now());
        return Object.keys(tabs).some(function (id) {
            return id !== STAFF_TAB_ID && tabs[id] && tabs[id].visible;
        });
    }

    function effectiveVisibility() {
        if (!document.hidden || siblingTabVisible()) {
            return 'visible';
        }
        return 'hidden';
    }

    var STATUS_LABELS = {
        online: @json(translate('Online')),
        idle: 'Idle',
        background: 'Background',
        away: @json(translate('Busy')),
        on_break: @json(translate('On_Break')),
        offline: @json(translate('Offline'))
    };

    var hadStoredInteraction = false;
    var lastInteractionAt = Date.now();
    try {
        var initialStoredInteraction = parseInt(localStorage.getItem(INTERACTION_KEY) || '0', 10);
        if (initialStoredInteraction && (Date.now() - initialStoredInteraction) < (12 * 3600 * 1000)) {
            lastInteractionAt = initialStoredInteraction;
            hadStoredInteraction = true;
        }
    } catch (e) {}
    var lastSentAt = 0;
    var lastIdleTriggerAt = 0;
    var lastKnownPresenceStatus = null;
    var lastTouchAt = 0;
    var isUnloading = false;
    var hiddenDebounceTimer = null;

    // Per-interval engagement counters (counts only — never captures typed content)
    var engagementCounters = {
        mouseMoves: 0,
        mouseDistancePx: 0,
        meaningfulClicks: 0,
        deadClicks: 0,
        keystrokes: 0,
        scrolls: 0,
        touchEvents: 0,
        tabSwitches: 0,
        routeChanges: 0,
        nearCutoffResets: 0
    };
    var lastMouseSampleAt = 0;
    var lastMouseX = null;
    var lastMouseY = null;
    var idleWakeMouseDistance = 0;
    var lastTrackedPath = window.location.pathname || '/';
    var urlEnteredAt = Date.now();

    try {
        var savedUrlTrack = JSON.parse(sessionStorage.getItem(URL_TRACK_KEY) || 'null');
        if (savedUrlTrack && savedUrlTrack.path === lastTrackedPath && typeof savedUrlTrack.enteredAt === 'number') {
            urlEnteredAt = savedUrlTrack.enteredAt;
        } else {
            if (savedUrlTrack && savedUrlTrack.path && savedUrlTrack.path !== lastTrackedPath) {
                engagementCounters.routeChanges++;
            }
            sessionStorage.setItem(URL_TRACK_KEY, JSON.stringify({ path: lastTrackedPath, enteredAt: urlEnteredAt }));
        }
    } catch (e) {}

    var timerState = {
        status: 'online',
        label: STATUS_LABELS.online,
        isOffShift: false,
        baseElapsed: 0,
        expectedMinutes: null,
        reasonLabel: null,
        idleCutoffSeconds: DEFAULT_IDLE_CUTOFF_SEC,
        baseTotals: {
            online: 0,
            idle: 0,
            on_break: 0,
            away: 0,
            background: 0,
            offline: 0
        },
        anchorAt: Date.now()
    };

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatTimer(totalSeconds) {
        var sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
        var hours = Math.floor(sec / 3600);
        var mins = Math.floor((sec % 3600) / 60);
        var rem = sec % 60;
        return hours + 'h ' + mins + 'm ' + rem + 's';
    }

    function formatTimerHtml(totalSeconds) {
        var sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
        var hours = Math.floor(sec / 3600);
        var mins = Math.floor((sec % 3600) / 60);
        var rem = sec % 60;
        return '<span class="staff-timer-part staff-timer-part--h">' + hours + 'h</span> '
            + '<span class="staff-timer-part staff-timer-part--m">' + mins + 'm</span> '
            + '<span class="staff-timer-part staff-timer-part--s">' + rem + 's</span>';
    }

    function formatShortDuration(totalSeconds) {
        var sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
        if (sec < 60) return sec + 's';
        var hours = Math.floor(sec / 3600);
        var mins = Math.floor((sec % 3600) / 60);
        return hours > 0 ? (hours + 'h ' + mins + 'm') : (mins + 'm');
    }

    function currentDeltaSeconds() {
        return Math.max(0, Math.floor((Date.now() - timerState.anchorAt) / 1000));
    }

    function computeLiveTotals() {
        var delta = currentDeltaSeconds();
        var live = {
            online: Number(timerState.baseTotals.online || 0),
            idle: Number(timerState.baseTotals.idle || 0),
            on_break: Number(timerState.baseTotals.on_break || 0),
            away: Number(timerState.baseTotals.away || 0),
            background: Number(timerState.baseTotals.background || 0),
            offline: Number(timerState.baseTotals.offline || 0)
        };
        if (Object.prototype.hasOwnProperty.call(live, timerState.status)) {
            live[timerState.status] += delta;
        }
        return live;
    }

    function renderPresenceTimer() {
        var delta = currentDeltaSeconds();
        var elapsed = Math.max(0, timerState.baseElapsed + delta);
        var formatted = formatTimer(elapsed);
        var formattedHtml = formatTimerHtml(elapsed);
        var expectedLabel = timerState.expectedMinutes
            ? (timerState.expectedMinutes >= 60
                ? (Math.floor(timerState.expectedMinutes / 60) + 'h' + ((timerState.expectedMinutes % 60) > 0 ? (' ' + (timerState.expectedMinutes % 60) + 'm') : ''))
                : (timerState.expectedMinutes + 'm'))
            : '';
        var displayText = expectedLabel
            ? (formatted + ' / ' + expectedLabel)
            : formatted;
        var displayHtml = expectedLabel
            ? (formattedHtml + ' <span class="staff-timer-part--sep">/</span> ' + escapeHtml(expectedLabel))
            : formattedHtml;
        var pillTimerHtml = (timerState.expectedMinutes && window.innerWidth <= 479)
            ? formattedHtml
            : displayHtml;
        var isOverdue = !!(timerState.expectedMinutes && elapsed > (timerState.expectedMinutes * 60));

        var timerEl = document.getElementById('staff-header-presence-timer');
        if (timerEl && timerEl._lastTimerHtml !== pillTimerHtml) {
            timerEl.innerHTML = pillTimerHtml;
            timerEl._lastTimerHtml = pillTimerHtml;
        }

        var pillEl = document.getElementById('staff-header-status-pill');
        var liveTotals = computeLiveTotals();
        if (pillEl) {
            pillEl.classList.toggle('staff-header-status-pill--overdue', isOverdue);
            var tipParts = [timerState.label + ' · ' + displayText];
            if (timerState.reasonLabel) {
                tipParts.push('(' + timerState.reasonLabel + ')');
            }
            var summaryBits = [
                'Online ' + formatShortDuration(liveTotals.online),
                'Idle ' + formatShortDuration(liveTotals.idle),
                'Break ' + formatShortDuration(liveTotals.on_break),
                'Offline ' + formatShortDuration(liveTotals.offline)
            ];
            var nextTitle = tipParts.join(' ') + ' — Today: ' + summaryBits.join(' · ');
            if (pillEl.getAttribute('title') !== nextTitle) {
                pillEl.setAttribute('title', nextTitle);
            }
        }

        var summaryHtml = escapeHtml(timerState.label) + ' · ' + displayHtml;
        document.querySelectorAll('.js-presence-live-summary').forEach(function (el) {
            if (el._lastTimerHtml !== summaryHtml) {
                el.innerHTML = summaryHtml;
                el._lastTimerHtml = summaryHtml;
            }
        });

        document.querySelectorAll('[data-presence-total]').forEach(function (el) {
            var key = el.getAttribute('data-presence-total');
            if (!key || !Object.prototype.hasOwnProperty.call(liveTotals, key)) return;
            var valHtml = formatTimerHtml(liveTotals[key]);
            if (el._lastTimerHtml !== valHtml) {
                el.innerHTML = valHtml;
                el._lastTimerHtml = valHtml;
            }
        });

        document.querySelectorAll('[data-presence-row]').forEach(function (row) {
            var key = row.getAttribute('data-presence-row');
            row.classList.toggle('is-active', key === timerState.status);
        });
    }

    function applyPresenceTimerSnapshot(data, fromStorage) {
        if (!data || typeof data !== 'object') return;

        var status = data.presence_status || timerState.status || 'online';
        var label = data.presence_label || STATUS_LABELS[status] || status;
        var totals = data.today_totals || {};

        timerState.status = status;
        timerState.label = label;
        timerState.isOffShift = !!(data.is_off_shift);
        timerState.baseElapsed = Math.max(0, parseInt(data.period_elapsed_seconds, 10) || 0);
        timerState.expectedMinutes = data.expected_minutes ? parseInt(data.expected_minutes, 10) : null;
        timerState.reasonLabel = data.reason_label || null;
        if (data.idle_cutoff_seconds) {
            timerState.idleCutoffSeconds = Math.max(10, parseInt(data.idle_cutoff_seconds, 10) || DEFAULT_IDLE_CUTOFF_SEC);
        }
        timerState.baseTotals = {
            online: Math.max(0, parseInt(totals.online, 10) || 0),
            idle: Math.max(0, parseInt(totals.idle, 10) || 0),
            on_break: Math.max(0, parseInt(totals.on_break, 10) || 0),
            away: Math.max(0, parseInt(totals.away, 10) || 0),
            background: Math.max(0, parseInt(totals.background, 10) || 0),
            offline: Math.max(0, parseInt(totals.offline, 10) || 0)
        };
        timerState.anchorAt = Date.now();
        lastKnownPresenceStatus = status;

        renderPresenceTimer();

        if (!fromStorage) {
            try {
                localStorage.setItem(TIMER_SYNC_KEY, JSON.stringify({
                    ts: Date.now(),
                    data: data
                }));
            } catch (e) {}
        }
    }

    function enterClientOfflineState() {
        if (timerState.status === 'offline') {
            return;
        }
        var snapshotTotals = computeLiveTotals();
        var offlineLabel = timerState.isOffShift ? 'Off Shift' : STATUS_LABELS.offline;
        var offlineData = {
            presence_status: 'offline',
            presence_label: offlineLabel,
            is_off_shift: !!timerState.isOffShift,
            period_elapsed_seconds: 0,
            expected_minutes: null,
            reason_label: 'Connection lost',
            idle_cutoff_seconds: timerState.idleCutoffSeconds,
            today_totals: snapshotTotals
        };
        if (typeof window.pkUpdateStaffPresenceUI === 'function') {
            window.pkUpdateStaffPresenceUI({
                presence_status: 'offline',
                presence_label: offlineLabel,
                is_off_shift: !!timerState.isOffShift,
                presence_timer: offlineData
            });
        } else {
            applyPresenceTimerSnapshot(offlineData, true);
        }
    }

    function hydrateTimerFromDom() {
        var pillEl = document.getElementById('staff-header-status-pill');
        if (!pillEl) return;
        var raw = pillEl.getAttribute('data-presence-timer');
        if (!raw) return;
        try {
            var parsed = JSON.parse(raw);
            if (parsed && parsed.presence_status) {
                applyPresenceTimerSnapshot(parsed, true);
            }
        } catch (e) {}
    }

    window.pkSyncPresenceTimer = function (data) {
        applyPresenceTimerSnapshot(data, false);
    };

    function isInteractiveTarget(target) {
        if (!target || !target.closest) return false;
        return !!target.closest('a, button, input, textarea, select, label, [role="button"], [role="menuitem"], [data-bs-toggle], [data-toggle], .btn, .nav-link, [contenteditable="true"]');
    }

    function maybeCountNearCutoffReset(now, sourceType) {
        if (sourceType !== 'mousemove' && sourceType !== 'dead_click') {
            return;
        }
        var cutoff = timerState.idleCutoffSeconds || DEFAULT_IDLE_CUTOFF_SEC;
        var gapSec = (now - lastInteractionAt) / 1000;
        if (cutoff >= 30 && gapSec >= (cutoff * 0.65) && gapSec < cutoff) {
            engagementCounters.nearCutoffResets++;
        }
    }

    function recordInteraction(sourceType) {
        var now = Date.now();
        var wasIdle = lastKnownPresenceStatus === 'idle';

        // Tiny desk mouse jitter should not wake an already-Idle session
        if (wasIdle && sourceType === 'mousemove' && idleWakeMouseDistance < 120) {
            return;
        }

        if (!wasIdle && now - lastInteractionAt < 1500) {
            return;
        }

        maybeCountNearCutoffReset(now, sourceType);

        lastInteractionAt = now;
        idleWakeMouseDistance = 0;
        try {
            localStorage.setItem(INTERACTION_KEY, String(now));
        } catch (e) {}
        if (wasIdle) {
            lastKnownPresenceStatus = 'online';
            sendStaffHeartbeat(true);
        }
    }

    window.addEventListener('mousemove', function (e) {
        var now = Date.now();
        if (now - lastMouseSampleAt < 250) {
            return;
        }
        lastMouseSampleAt = now;
        engagementCounters.mouseMoves++;

        if (lastMouseX !== null && lastMouseY !== null && typeof e.clientX === 'number' && typeof e.clientY === 'number') {
            var dx = e.clientX - lastMouseX;
            var dy = e.clientY - lastMouseY;
            var dist = Math.round(Math.sqrt(dx * dx + dy * dy));
            if (dist > 0 && dist < 5000) {
                engagementCounters.mouseDistancePx += dist;
                if (lastKnownPresenceStatus === 'idle') {
                    idleWakeMouseDistance += dist;
                }
            }
        }
        if (typeof e.clientX === 'number' && typeof e.clientY === 'number') {
            lastMouseX = e.clientX;
            lastMouseY = e.clientY;
        }
        recordInteraction('mousemove');
    }, { passive: true });

    window.addEventListener('click', function (e) {
        // Avoid double-counting a single phone tap that already fired touchstart
        if (Date.now() - lastTouchAt < 500) {
            return;
        }
        if (isInteractiveTarget(e.target)) {
            engagementCounters.meaningfulClicks++;
            recordInteraction('meaningful_click');
        } else {
            engagementCounters.deadClicks++;
            recordInteraction('dead_click');
        }
    }, { passive: true });

    function isEditableTypingTarget(target) {
        if (!target || !target.tagName) return false;
        var tag = target.tagName.toUpperCase();
        if (tag === 'TEXTAREA') return !target.disabled && !target.readOnly;
        if (tag === 'INPUT') {
            if (target.disabled || target.readOnly) return false;
            var type = (target.type || 'text').toLowerCase();
            return ['text', 'search', 'email', 'url', 'tel', 'number', 'password'].indexOf(type) !== -1;
        }
        return !!(target.isContentEditable || (target.closest && target.closest('[contenteditable="true"]')));
    }

    function isRealTypingKey(e) {
        if (!e || e.repeat || e.ctrlKey || e.metaKey || e.altKey) return false;
        var k = e.key || '';
        if (!k) return false;
        if (k.length === 1) return true;
        return k === 'Backspace' || k === 'Delete' || k === 'Enter';
    }

    window.addEventListener('keydown', function (e) {
        // Issue #6: Ignore held-down key repeats and pure modifier keys; only count real typing inside editable inputs
        if (e && e.repeat) {
            return;
        }
        var k = e ? (e.key || '') : '';
        var isModifierOnly = ['Shift', 'Control', 'Alt', 'Meta', 'CapsLock', 'NumLock', 'ScrollLock'].indexOf(k) !== -1;
        if (isModifierOnly) {
            return;
        }
        if (isEditableTypingTarget(e ? e.target : null) && isRealTypingKey(e)) {
            engagementCounters.keystrokes++;
        }
        recordInteraction('keydown');
    }, { passive: true });

    window.addEventListener('scroll', function () {
        engagementCounters.scrolls++;
        recordInteraction('scroll');
    }, { passive: true });

    window.addEventListener('touchstart', function (e) {
        lastTouchAt = Date.now();
        engagementCounters.touchEvents++;
        if (isInteractiveTarget(e.target)) {
            engagementCounters.meaningfulClicks++;
            recordInteraction('meaningful_click');
        } else {
            engagementCounters.deadClicks++;
            recordInteraction('dead_click');
        }
    }, { passive: true });

    window.addEventListener('storage', function (e) {
        if (e.key === INTERACTION_KEY && e.newValue) {
            var val = parseInt(e.newValue, 10);
            if (val > lastInteractionAt) lastInteractionAt = val;
        }
        if (e.key === TIMER_SYNC_KEY && e.newValue) {
            try {
                var msg = JSON.parse(e.newValue);
                if (msg && msg.data && msg.data.presence_status) {
                    var elapsedDrift = Math.max(0, Math.floor((Date.now() - (msg.ts || Date.now())) / 1000));
                    var cloned = Object.assign({}, msg.data);
                    cloned.period_elapsed_seconds = (parseInt(cloned.period_elapsed_seconds, 10) || 0) + elapsedDrift;
                    if (typeof window.pkUpdateStaffPresenceUI === 'function') {
                        window.pkUpdateStaffPresenceUI({
                            presence_status: cloned.presence_status,
                            presence_label: cloned.presence_label || STATUS_LABELS[cloned.presence_status] || cloned.presence_status
                        });
                    }
                    applyPresenceTimerSnapshot(cloned, true);
                }
            } catch (err) {}
        }
    });

    function getSharedLastInteraction() {
        try {
            var stored = parseInt(localStorage.getItem(INTERACTION_KEY) || '0', 10);
            if (stored > lastInteractionAt) lastInteractionAt = stored;
        } catch (e) {}
        return lastInteractionAt;
    }

    function pkCurrentAdminPageLabel() {
        var title = (document.title || '').replace(/\s*[|\-–].*$/, '').trim();
        return title || window.location.pathname || '';
    }

    function collectDeviceSignals() {
        var isCoarse = false;
        var hasHover = true;
        try {
            if (window.matchMedia) {
                isCoarse = window.matchMedia('(pointer: coarse)').matches;
                hasHover = window.matchMedia('(hover: hover)').matches;
            }
        } catch (e) {}

        var maxTouch = (typeof navigator !== 'undefined' && typeof navigator.maxTouchPoints === 'number')
            ? navigator.maxTouchPoints
            : 0;
        var screenW = (typeof screen !== 'undefined' && screen.width) ? Number(screen.width) : 0;
        var screenH = (typeof screen !== 'undefined' && screen.height) ? Number(screen.height) : 0;
        var screenMin = (screenW > 0 && screenH > 0) ? Math.min(screenW, screenH) : 0;
        var viewportW = window.innerWidth || 0;
        var uaMobile = (typeof navigator !== 'undefined' && navigator.userAgentData && typeof navigator.userAgentData.mobile === 'boolean')
            ? (navigator.userAgentData.mobile ? 1 : 0)
            : '';

        var looksMobile = (uaMobile === 1)
            || (screenMin > 0 && screenMin <= 500 && maxTouch > 0)
            || (isCoarse && !hasHover && maxTouch > 0)
            || (viewportW <= 768 && (maxTouch > 0 || isCoarse));

        return {
            device_key: STAFF_DEVICE_KEY,
            device_type: looksMobile ? 'mobile' : 'desktop',
            is_coarse_pointer: isCoarse ? 1 : 0,
            has_hover: hasHover ? 1 : 0,
            max_touch_points: maxTouch,
            screen_min_px: screenMin,
            viewport_width: viewportW,
            ua_mobile: uaMobile
        };
    }

    function checkSameUrlTracker(now) {
        var curPath = window.location.pathname || '/';
        if (curPath !== lastTrackedPath) {
            lastTrackedPath = curPath;
            urlEnteredAt = now;
            engagementCounters.routeChanges++;
            try {
                sessionStorage.setItem(URL_TRACK_KEY, JSON.stringify({ path: curPath, enteredAt: urlEnteredAt }));
            } catch (e) {}
        }
        return Math.max(0, Math.floor((now - urlEnteredAt) / 1000));
    }

    function drainEngagementCounters() {
        var snapshot = {
            mouse_moves: engagementCounters.mouseMoves,
            mouse_distance_px: engagementCounters.mouseDistancePx,
            meaningful_clicks: engagementCounters.meaningfulClicks,
            dead_clicks: engagementCounters.deadClicks,
            keystrokes: engagementCounters.keystrokes,
            scrolls: engagementCounters.scrolls,
            touch_events: engagementCounters.touchEvents,
            tab_switches: engagementCounters.tabSwitches,
            route_changes: engagementCounters.routeChanges,
            near_cutoff_resets: engagementCounters.nearCutoffResets
        };
        engagementCounters.mouseMoves = 0;
        engagementCounters.mouseDistancePx = 0;
        engagementCounters.meaningfulClicks = 0;
        engagementCounters.deadClicks = 0;
        engagementCounters.keystrokes = 0;
        engagementCounters.scrolls = 0;
        engagementCounters.touchEvents = 0;
        engagementCounters.tabSwitches = 0;
        engagementCounters.routeChanges = 0;
        engagementCounters.nearCutoffResets = 0;
        return snapshot;
    }

    function sendStaffHeartbeat(force) {
        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            enterClientOfflineState();
            return;
        }

        publishTabState();

        // A hidden tab must not overwrite the visible tab the employee is using.
        if (document.hidden && siblingTabVisible()) {
            return;
        }

        var now = Date.now();
        if (!force) {
            try {
                var sharedHb = parseInt(localStorage.getItem(HEARTBEAT_LOCK_KEY) || '0', 10);
                if (sharedHb && (now - sharedHb) < (HEARTBEAT_MS - 5000)) {
                    return;
                }
            } catch (e) {}
        }

        try {
            localStorage.setItem(HEARTBEAT_LOCK_KEY, String(now));
        } catch (e) {}

        var idleSec = Math.max(0, Math.floor((now - getSharedLastInteraction()) / 1000));
        var intervalSec = lastSentAt ? Math.min(120, Math.max(1, Math.round((now - lastSentAt) / 1000))) : 45;
        lastSentAt = now;

        var sameUrlSec = checkSameUrlTracker(now);
        var metrics = drainEngagementCounters();
        var deviceSignals = collectDeviceSignals();

        $.ajax({
            url: HEARTBEAT_URL,
            type: 'POST',
            dataType: 'json',
            data: Object.assign({
                page: pkCurrentAdminPageLabel(),
                url_path: window.location.pathname || '',
                visibility: effectiveVisibility(),
                idle_seconds: idleSec,
                interval_seconds: intervalSec,
                same_url_seconds: sameUrlSec
            }, deviceSignals, metrics),
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            success: function (response) {
                if (response && response.data) {
                    var prevStatus = lastKnownPresenceStatus;
                    var nextStatus = response.data.presence_status || null;
                    lastKnownPresenceStatus = nextStatus;

                    if (nextStatus === 'idle' && prevStatus !== 'idle' && typeof toastr !== 'undefined') {
                        toastr.warning('No activity detected — you are now marked Idle. Click or type to resume.', 'Marked Idle', {
                            timeOut: 8000,
                            closeButton: true,
                            progressBar: true
                        });
                    }

                    if (window.pkUpdateStaffPresenceUI) {
                        window.pkUpdateStaffPresenceUI(response.data);
                    } else if (response.data.presence_timer) {
                        applyPresenceTimerSnapshot(response.data.presence_timer, false);
                    }
                    if (window.pkHandlePendingAwayGaps && response.data.pending_away_gaps) {
                        window.pkHandlePendingAwayGaps(
                            response.data.pending_away_gaps,
                            response.data.allow_snooze,
                            response.data.away_snooze || null
                        );
                    }
                }
            },
            error: function (xhr) {
                if (xhr && xhr.status === 0) {
                    enterClientOfflineState();
                }
            }
        });
    }

    hydrateTimerFromDom();

    // If a fresh tab opens while the server already marks this user Idle (and storage had no timestamp),
    // seed lastInteractionAt in the past so the next heartbeat doesn't prematurely reset Idle -> Online 00:00.
    if (!hadStoredInteraction && timerState.status === 'idle') {
        lastInteractionAt = Date.now() - ((timerState.idleCutoffSeconds + timerState.baseElapsed + 5) * 1000);
    }

    // A newly opened visible tab must claim Online immediately. The previous tab
    // may have just reported itself hidden, and waiting for the shared lock would
    // leave the employee in Background/Offline while they keep working.
    publishTabState();
    var needsBootHeartbeat = timerState.status === 'offline' || !document.hidden;
    if (!needsBootHeartbeat) {
        try {
            var lastSharedHb = parseInt(localStorage.getItem(HEARTBEAT_LOCK_KEY) || '0', 10);
            if (!lastSharedHb || (Date.now() - lastSharedHb) > 15000) {
                needsBootHeartbeat = true;
            }
        } catch (e) {
            needsBootHeartbeat = true;
        }
    }
    if (needsBootHeartbeat) {
        sendStaffHeartbeat(true);
    }

    if (window.__pkPresenceHeartbeatInterval) {
        clearInterval(window.__pkPresenceHeartbeatInterval);
    }
    window.__pkPresenceHeartbeatInterval = setInterval(function () { sendStaffHeartbeat(false); }, HEARTBEAT_MS);

    if (window.__pkPresenceTimerInterval) {
        clearInterval(window.__pkPresenceTimerInterval);
    }
    window.__pkPresenceTimerInterval = setInterval(function () {
        renderPresenceTimer();
        publishTabState();

        if (
            timerState.status === 'online'
            && !document.hidden
            && !isUnloading
            && (typeof navigator === 'undefined' || navigator.onLine !== false)
            && timerState.idleCutoffSeconds > 0
        ) {
            var now = Date.now();
            var idleSec = Math.max(0, Math.floor((now - getSharedLastInteraction()) / 1000));
            if (idleSec >= timerState.idleCutoffSeconds && (now - lastIdleTriggerAt) > 5000) {
                lastIdleTriggerAt = now;
                sendStaffHeartbeat(true);
            }
        }
    }, 1000);

    function markUnloading() {
        isUnloading = true;
        removeTabState();
        if (hiddenDebounceTimer) {
            clearTimeout(hiddenDebounceTimer);
            hiddenDebounceTimer = null;
        }
    }
    window.addEventListener('beforeunload', markUnloading);
    window.addEventListener('pagehide', markUnloading);

    window.addEventListener('offline', function () {
        enterClientOfflineState();
    });

    window.addEventListener('online', function () {
        recordInteraction('reconnect');
        sendStaffHeartbeat(true);
    });

    document.addEventListener('visibilitychange', function () {
        if (isUnloading) {
            return;
        }
        // Switching tabs alone does NOT count as active work interaction
        engagementCounters.tabSwitches++;
        publishTabState();
        if (document.hidden) {
            if (hiddenDebounceTimer) {
                clearTimeout(hiddenDebounceTimer);
            }
            // Debounce hidden state so page refresh / navigation / quick tab switch does not reset the live timer
            hiddenDebounceTimer = setTimeout(function () {
                hiddenDebounceTimer = null;
                if (document.hidden && !isUnloading && !siblingTabVisible()) {
                    sendStaffHeartbeat(true);
                }
            }, 2500);
        } else {
            if (hiddenDebounceTimer) {
                clearTimeout(hiddenDebounceTimer);
                hiddenDebounceTimer = null;
            }
            sendStaffHeartbeat(true);
        }
    });

    document.addEventListener('admin:chrome-updated', function () {
        if (typeof window.pkUpdateStaffPresenceUI === 'function') {
            window.pkUpdateStaffPresenceUI({
                presence_status: timerState.status,
                presence_label: timerState.label
            });
        }
        renderPresenceTimer();
    });

    function closePresenceDropdown($btn) {
        var $dropdown = $btn.closest('.dropdown');
        if ($dropdown.length) {
            var toggle = $dropdown.find('[data-bs-toggle="dropdown"]')[0];
            if (toggle && window.bootstrap && bootstrap.Dropdown) {
                bootstrap.Dropdown.getOrCreateInstance(toggle).hide();
            }
        }
    }

    $(document).on('click', '.staff-presence-btn', function (e) {
        e.preventDefault();
        var status = $(this).data('status');
        var $btn = $(this);

        if (status === 'on_break' && typeof window.pkOpenBreakReasonModal === 'function') {
            closePresenceDropdown($btn);
            window.pkOpenBreakReasonModal(status, function () {});
            return;
        }

        $.ajax({
            url: STATUS_URL,
            type: 'POST',
            dataType: 'json',
            data: { status: status },
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            success: function (response) {
                if (response.data && window.pkUpdateStaffPresenceUI) {
                    window.pkUpdateStaffPresenceUI(response.data);
                }
                closePresenceDropdown($btn);
            }
        });
    });
})();
</script>
