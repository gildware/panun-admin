(function () {
    'use strict';

    if (!document.body.classList.contains('nav-top') || document.body.getAttribute('data-partial-nav') !== '1') {
        return;
    }

    var FRAME_ID = 'admin-main';
    var FULL_PAGE_PATHS = [
        '/admin/provider/create',
        '/admin/provider/live-view',
        '/admin/my-progress',
        '/admin/dashboard/operating-system',
        '/admin/dashboard/business-system',
    ];
    var FULL_PAGE_PATH_PREFIXES = [
        '/admin/booking/download',
        '/admin/booking/export',
        '/admin/calls/export',
        '/admin/booking/details',
        '/admin/booking/repeat-details',
        '/admin/booking/repeat-single-details',
        '/admin/booking/success',
        '/admin/booking/preview',
        '/admin/my-progress',
        '/admin/provider/edit',
        '/admin/social-inbox/whatsapp/conversations',
    ];
    var progressEl = null;
    var activeController = null;
    var progressShownAt = 0;
    var progressHideTimer = null;
    var progressWatchdogTimer = null;
    var MIN_PROGRESS_MS = 320;
    var MAX_PROGRESS_MS = 15000;
    var FETCH_TIMEOUT_MS = 45000;
    var SCRIPT_LOAD_TIMEOUT_MS = 8000;

    function getProgressEl() {
        if (!progressEl) {
            progressEl = document.getElementById('admin-partial-progress');
        }
        return progressEl;
    }

    function clearProgressWatchdog() {
        if (progressWatchdogTimer) {
            clearTimeout(progressWatchdogTimer);
            progressWatchdogTimer = null;
        }
    }

    function showProgress() {
        if (progressHideTimer) {
            clearTimeout(progressHideTimer);
            progressHideTimer = null;
        }

        progressShownAt = Date.now();
        var el = getProgressEl();
        if (el) {
            el.classList.add('is-active');
            el.setAttribute('aria-hidden', 'false');
            void el.offsetWidth;
        }
        if (window.jQuery) {
            window.jQuery('.preloader').hide();
        }

        clearProgressWatchdog();
        progressWatchdogTimer = setTimeout(function () {
            progressWatchdogTimer = null;
            hideProgress();
        }, MAX_PROGRESS_MS);
    }

    function hideProgress() {
        clearProgressWatchdog();
        var el = getProgressEl();
        if (el) {
            el.classList.remove('is-active');
            el.setAttribute('aria-hidden', 'true');
        }
    }

    function showFullPageLoader() {
        document.documentElement.classList.remove('admin-skip-preloader');
        if (window.jQuery) {
            window.jQuery('.preloader').show();
        }
    }

    function hideProgressSoon() {
        var wait = Math.max(0, MIN_PROGRESS_MS - (Date.now() - progressShownAt));
        if (progressHideTimer) {
            clearTimeout(progressHideTimer);
        }
        progressHideTimer = setTimeout(function () {
            progressHideTimer = null;
            hideProgress();
        }, wait);
    }

    function cleanupModalBackdrops() {
        if (typeof window.pkAdminDisposeChromeDropdowns === 'function') {
            window.pkAdminDisposeChromeDropdowns();
        }

        if (window.bootstrap && typeof window.bootstrap.Modal === 'function') {
            document.querySelectorAll('.modal.show').forEach(function (modalEl) {
                var instance = window.bootstrap.Modal.getInstance(modalEl);
                if (instance) {
                    instance.hide();
                    instance.dispose();
                }
            });
        }

        document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop')
            .forEach(function (el) {
                el.remove();
            });

        document.body.classList.remove('modal-open', 'offcanvas-backdrop');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');

        if (typeof window.pkAdminCleanupStaleOverlays === 'function') {
            window.pkAdminCleanupStaleOverlays();
        }
    }

    function extractToastrCalls(content) {
        var calls = [];
        var i = 0;

        while (i < content.length) {
            var idx = content.indexOf('toastr.', i);
            if (idx === -1) {
                break;
            }

            var prefix = content.slice(idx).match(/^toastr\.(success|error|info|warning)\(/);
            if (!prefix) {
                i = idx + 7;
                continue;
            }

            var start = idx;
            var pos = idx + prefix[0].length;
            var depth = 1;

            while (pos < content.length && depth > 0) {
                var ch = content.charAt(pos);
                if (ch === '(') {
                    depth++;
                } else if (ch === ')') {
                    depth--;
                }
                pos++;
            }

            while (pos < content.length && /[\s;]/.test(content.charAt(pos))) {
                pos++;
            }

            calls.push(content.slice(start, pos).trim());
            i = pos;
        }

        return calls;
    }

    function runToastrCall(call) {
        if (!call || typeof window.toastr === 'undefined') {
            return;
        }

        try {
            (new Function('toastr', call))(window.toastr);
        } catch (e) {}
    }

    function runFlashToastsFromHtml(html) {
        if (!html || typeof window.toastr === 'undefined') {
            return;
        }

        var doc = new DOMParser().parseFromString(html, 'text/html');

        doc.querySelectorAll('script[data-admin-flash-toasts="1"]').forEach(function (script) {
            var content = (script.textContent || '').trim();
            if (!content || content.indexOf('toastr.') === -1) {
                return;
            }

            extractToastrCalls(content).forEach(runToastrCall);
        });
    }

    function initPageWidgets(root) {
        root = root || document.getElementById(FRAME_ID);
        if (!root) {
            return;
        }

        if (window.jQuery) {
            if (typeof window.initAdminPageSelect2 === 'function') {
                window.initAdminPageSelect2(root);
            } else if (typeof window.jQuery.fn.select2 === 'function') {
                var $root = window.jQuery(root);
                $root.find('.js-select').each(function () {
                    var $el = window.jQuery(this);
                    if ($el.hasClass('select2-hidden-accessible')) {
                        return;
                    }
                    $el.select2();
                });
            }

            if (typeof window.jQuery.fn.tooltip === 'function') {
                var $root = window.jQuery(root);
                $root.find('[data-bs-toggle="tooltip"]').each(function () {
                    var instance = bootstrap.Tooltip.getInstance(this);
                    if (instance) {
                        instance.dispose();
                    }
                    new bootstrap.Tooltip(this);
                });
            }
        }

        document.dispatchEvent(new CustomEvent('admin:page-loaded', { detail: { root: root } }));
    }

    function syncWorkspaceClass(doc) {
        if (!doc || !doc.body) {
            return;
        }

        var match = (doc.body.className || '').match(/\bworkspace-[\w-]+\b/);
        if (!match) {
            return;
        }

        document.body.classList.remove(
            'workspace-operations',
            'workspace-hr',
            'workspace-training',
            'workspace-marketing',
            'workspace-settings',
            'workspace-accounts',
            'workspace-choosing'
        );
        document.body.classList.add(match[0]);
    }

    function syncChromeFromHtml(html) {
        if (!html) {
            return;
        }

        var doc = new DOMParser().parseFromString(html, 'text/html');
        syncWorkspaceClass(doc);
        var title = doc.querySelector('title');
        if (title && title.textContent) {
            document.title = title.textContent.trim();
        }

        var newCsrf = doc.querySelector('meta[name="csrf-token"]');
        if (newCsrf && newCsrf.getAttribute('content')) {
            var freshToken = newCsrf.getAttribute('content');
            var curCsrf = document.querySelector('meta[name="csrf-token"]');
            if (curCsrf) {
                curCsrf.setAttribute('content', freshToken);
            }
            if (window.jQuery && window.jQuery.ajaxSetup) {
                window.jQuery.ajaxSetup({ headers: { 'X-CSRF-TOKEN': freshToken } });
            }
        }

        var newChrome = doc.querySelector('.top-chrome');
        var chrome = document.querySelector('.top-chrome');
        if (!newChrome || !chrome) {
            return;
        }

        if (typeof window.pkAdminDisposeChromeDropdowns === 'function') {
            window.pkAdminDisposeChromeDropdowns(chrome);
        }

        chrome.innerHTML = newChrome.innerHTML;
        chrome.className = newChrome.className;

        document.dispatchEvent(new CustomEvent('admin:chrome-updated'));
    }

    function initChromeTooltips() {
        var chrome = document.querySelector('.top-chrome');
        if (!chrome || !window.bootstrap || typeof window.bootstrap.Tooltip !== 'function') {
            return;
        }

        chrome.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            var instance = bootstrap.Tooltip.getInstance(el);
            if (instance) {
                instance.dispose();
            }
            new bootstrap.Tooltip(el);
        });
    }

    function requiresFullPageNavigation(href) {
        if (!href) {
            return false;
        }

        try {
            var path = new URL(href, window.location.origin).pathname.replace(/\/+$/, '') || '/';

            if (FULL_PAGE_PATHS.indexOf(path) !== -1) {
                return true;
            }

            return FULL_PAGE_PATH_PREFIXES.some(function (prefix) {
                return path === prefix || path.indexOf(prefix + '/') === 0;
            });
        } catch (e) {
            return false;
        }
    }

    function markFullPageLinks() {
        document.querySelectorAll('a.admin-logout, a[data-turbo="false"]').forEach(function (link) {
            link.setAttribute('data-turbo', 'false');
        });

        document.querySelectorAll('a[href]').forEach(function (link) {
            if (!requiresFullPageNavigation(link.href)) {
                return;
            }

            link.setAttribute('data-turbo', 'false');
            link.removeAttribute('data-turbo-frame');
            link.removeAttribute('data-turbo-action');
        });

        document.querySelectorAll('form[enctype="multipart/form-data"]').forEach(function (form) {
            form.setAttribute('data-turbo', 'false');
        });
    }

    function scriptSrcIsLoaded(src, excludeEl) {
        var absoluteSrc = resolveStylesheetHref(src);
        if (!absoluteSrc) {
            return false;
        }

        var scripts = document.querySelectorAll('script[src]');
        for (var i = 0; i < scripts.length; i++) {
            if (excludeEl && scripts[i] === excludeEl) {
                continue;
            }

            if (resolveStylesheetHref(scripts[i].getAttribute('src') || scripts[i].src) === absoluteSrc) {
                return true;
            }
        }

        return false;
    }

    function externalScriptShouldExecute(src, oldScript) {
        if (oldScript && oldScript.getAttribute('data-always-activate') === '1') {
            return true;
        }

        var absoluteSrc = resolveStylesheetHref(src);
        if (absoluteSrc && absoluteSrc.indexOf('Sortable.min.js') !== -1) {
            return typeof window.Sortable === 'undefined';
        }

        if (absoluteSrc && absoluteSrc.indexOf('fullcalendar.js') !== -1) {
            return typeof window.FullCalendar === 'undefined';
        }

        // These plugins replace themselves on a second run and drop methods
        // registered by the page (provider create Submit/Proceed then does nothing).
        if (absoluteSrc && absoluteSrc.indexOf('jquery.validate.min.js') !== -1) {
            return !(window.jQuery && window.jQuery.fn && typeof window.jQuery.fn.validate === 'function');
        }

        if (absoluteSrc && absoluteSrc.indexOf('jquery.steps.min.js') !== -1) {
            return !(window.jQuery && window.jQuery.fn && typeof window.jQuery.fn.steps === 'function');
        }

        return !scriptSrcIsLoaded(src, oldScript);
    }

    function googleMapsApiIsReady() {
        return typeof window.google !== 'undefined'
            && window.google.maps
            && typeof window.google.maps.Map === 'function';
    }

    function isGoogleMapsApiScript(src) {
        return !!(src && src.indexOf('maps.googleapis.com/maps/api/js') !== -1);
    }

    function findGoogleMapsApiScript(excludeEl) {
        var scripts = document.querySelectorAll('script[src*="maps.googleapis.com/maps/api/js"]');
        for (var i = 0; i < scripts.length; i++) {
            if (excludeEl && scripts[i] === excludeEl) {
                continue;
            }
            return scripts[i];
        }
        return null;
    }

    function waitForExistingGoogleMapsScript(el) {
        return new Promise(function (resolve) {
            if (!el || googleMapsApiIsReady()) {
                resolve();
                return;
            }
            var settled = false;
            var done = function () {
                if (settled) {
                    return;
                }
                settled = true;
                resolve();
            };
            el.addEventListener('load', done, { once: true });
            el.addEventListener('error', done, { once: true });
            window.setTimeout(done, 8000);
        });
    }

    function scheduleEnsureZoneMap() {
        [0, 80, 250, 500].forEach(function (ms) {
            window.setTimeout(function () {
                if (typeof window.ensureZoneMap === 'function') {
                    window.ensureZoneMap();
                }
            }, ms);
        });
    }

    function activateOneScript(oldScript) {
        return new Promise(function (resolve) {
            var settled = false;
            var timeoutId = null;
            var done = function () {
                if (settled) {
                    return;
                }
                settled = true;
                if (timeoutId) {
                    clearTimeout(timeoutId);
                    timeoutId = null;
                }
                resolve();
            };

            var script = document.createElement('script');
            Array.prototype.forEach.call(oldScript.attributes, function (attr) {
                script.setAttribute(attr.name, attr.value);
            });

            var src = oldScript.getAttribute('src');
            if (src && isGoogleMapsApiScript(src)) {
                if (googleMapsApiIsReady()) {
                    window.__zoneGoogleMapsReady = true;
                    oldScript.remove();
                    done();
                    return;
                }

                var existingMaps = findGoogleMapsApiScript(oldScript);
                if (existingMaps) {
                    oldScript.remove();
                    waitForExistingGoogleMapsScript(existingMaps).then(function () {
                        window.__zoneGoogleMapsReady = googleMapsApiIsReady();
                        done();
                    });
                    return;
                }

                timeoutId = window.setTimeout(done, SCRIPT_LOAD_TIMEOUT_MS);
                script.addEventListener('load', function () {
                    script.setAttribute('data-admin-maps-loaded', '1');
                    window.__zoneGoogleMapsReady = true;
                    done();
                }, { once: true });
                script.addEventListener('error', done, { once: true });
                oldScript.remove();
                document.head.appendChild(script);
                return;
            }

            if (src) {
                if (!externalScriptShouldExecute(src, oldScript)) {
                    oldScript.remove();
                    done();
                    return;
                }

                timeoutId = window.setTimeout(done, SCRIPT_LOAD_TIMEOUT_MS);
                script.addEventListener('load', done, { once: true });
                script.addEventListener('error', done, { once: true });
                oldScript.replaceWith(script);
                return;
            }

            script.textContent = oldScript.textContent;
            oldScript.replaceWith(script);
            done();
        });
    }

    async function activateScripts(root) {
        if (!root) {
            return;
        }

        var scripts = Array.prototype.slice.call(root.querySelectorAll('script'));
        for (var i = 0; i < scripts.length; i++) {
            await activateOneScript(scripts[i]);
        }
    }

    function extractFrameDocument(html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var frame = doc.querySelector('turbo-frame#' + FRAME_ID + ', #' + FRAME_ID + '.admin-main-frame');

        if (frame) {
            return { doc: doc, frame: frame };
        }

        return { doc: doc, frame: null };
    }

    function clearPartialStyles() {
        document.querySelectorAll('head [data-admin-partial-style]').forEach(function (el) {
            el.remove();
        });
    }

    function resolveStylesheetHref(href) {
        try {
            return new URL(href, window.location.href).href;
        } catch (e) {
            return null;
        }
    }

    function findHeadStylesheet(href) {
        var absoluteHref = resolveStylesheetHref(href);
        if (!absoluteHref) {
            return null;
        }

        var links = document.querySelectorAll('link[rel="stylesheet"]');
        for (var i = 0; i < links.length; i++) {
            if (resolveStylesheetHref(links[i].getAttribute('href') || links[i].href) === absoluteHref) {
                return links[i];
            }
        }

        return null;
    }

    function stylesheetIsReady(link) {
        if (!link) {
            return false;
        }

        try {
            return !!link.sheet;
        } catch (e) {
            return true;
        }
    }

    function waitForStylesheetApplied(link) {
        return new Promise(function (resolve) {
            if (stylesheetIsReady(link)) {
                requestAnimationFrame(function () {
                    resolve();
                });
                return;
            }

            var attempts = 0;
            function poll() {
                if (stylesheetIsReady(link) || attempts++ > 60) {
                    requestAnimationFrame(function () {
                        resolve();
                    });
                    return;
                }

                requestAnimationFrame(poll);
            }

            poll();
        });
    }

    function loadStylesheetIntoHead(href) {
        return new Promise(function (resolve) {
            var absoluteHref = resolveStylesheetHref(href);
            if (!absoluteHref) {
                resolve();
                return;
            }

            var existing = findHeadStylesheet(absoluteHref);
            if (existing) {
                waitForStylesheetApplied(existing).then(resolve);
                return;
            }

            var link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = absoluteHref;
            link.setAttribute('data-admin-partial-style', '1');
            var settled = false;
            function finish() {
                if (settled) {
                    return;
                }
                settled = true;
                resolve();
            }
            window.setTimeout(finish, 1500);
            link.addEventListener('load', function () {
                waitForStylesheetApplied(link).then(finish);
            }, { once: true });
            link.addEventListener('error', finish, { once: true });
            document.head.appendChild(link);
        });
    }

    function getHeadStylesheetHrefs(doc) {
        var hrefs = [];
        var root = doc ? doc.head : document.head;

        root.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
            var abs = resolveStylesheetHref(link.getAttribute('href'));
            if (abs && hrefs.indexOf(abs) === -1) {
                hrefs.push(abs);
            }
        });

        return hrefs;
    }

    function copyNewInlineStyles(sourceDoc, frameEl) {
        document.querySelectorAll('head style[data-admin-partial-style]').forEach(function (style) {
            style.remove();
        });

        var existingStyleHashes = new Set();
        document.querySelectorAll('head style:not([data-admin-partial-style])').forEach(function (style) {
            var css = (style.textContent || '').trim();
            if (css) {
                existingStyleHashes.add(css);
            }
        });

        function appendStyle(css) {
            if (!css || existingStyleHashes.has(css)) {
                return;
            }

            var style = document.createElement('style');
            style.setAttribute('data-admin-partial-style', '1');
            style.textContent = css;
            document.head.appendChild(style);
            existingStyleHashes.add(css);
        }

        if (sourceDoc) {
            sourceDoc.querySelectorAll('head style').forEach(function (style) {
                appendStyle((style.textContent || '').trim());
            });
        }

        if (frameEl) {
            frameEl.querySelectorAll('style').forEach(function (style) {
                appendStyle((style.textContent || '').trim());
            });
        }
    }

    async function applyPartialStylesFromDocument(doc, frameEl) {
        var existing = new Set(getHeadStylesheetHrefs(document));
        var needed = new Set(getHeadStylesheetHrefs(doc));
        var toLoad = [];

        if (frameEl) {
            frameEl.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
                var abs = resolveStylesheetHref(link.getAttribute('href'));
                if (abs) {
                    needed.add(abs);
                }
            });
        }

        needed.forEach(function (abs) {
            if (!existing.has(abs)) {
                toLoad.push(abs);
            }
        });

        await Promise.all(toLoad.map(loadStylesheetIntoHead));
        copyNewInlineStyles(doc, frameEl);

        document.querySelectorAll('[data-admin-partial-style]').forEach(function (el) {
            if (el.tagName !== 'LINK') {
                return;
            }

            var href = resolveStylesheetHref(el.getAttribute('href'));
            if (href && !needed.has(href)) {
                el.remove();
            }
        });
    }

    function waitForDocumentStyles(maxMs) {
        maxMs = maxMs || 1200;

        return new Promise(function (resolve) {
            var settled = false;

            function finish() {
                if (settled) {
                    return;
                }

                settled = true;
                requestAnimationFrame(function () {
                    requestAnimationFrame(resolve);
                });
            }

            window.setTimeout(finish, maxMs);

            var links = document.querySelectorAll('link[rel="stylesheet"][href]');
            var pending = [];

            links.forEach(function (link) {
                if (stylesheetIsReady(link)) {
                    return;
                }

                pending.push(new Promise(function (res) {
                    var settledLink = false;

                    function done() {
                        if (settledLink) {
                            return;
                        }

                        settledLink = true;
                        waitForStylesheetApplied(link).then(res);
                    }

                    window.setTimeout(done, maxMs);
                    link.addEventListener('load', done, { once: true });
                    link.addEventListener('error', done, { once: true });
                }));
            });

            if (pending.length === 0) {
                finish();
                return;
            }

            Promise.all(pending).then(finish);
        });
    }

    function revealAdminShell() {
        document.documentElement.classList.add('admin-shell-ready');
    }

    function frameContentWithoutAssets(frameEl) {
        var clone = frameEl.cloneNode(true);
        clone.querySelectorAll('link[rel="stylesheet"], style').forEach(function (el) {
            el.remove();
        });
        // The live frame may already contain charts from the first script run.
        // Drop those mounts so the re-run below does not draw a second donut.
        clone.querySelectorAll('.apexcharts-canvas').forEach(function (el) {
            el.remove();
        });
        return clone.innerHTML;
    }

    function setFrameLoading(frame, loading) {
        if (!frame) {
            return;
        }

        frame.classList.toggle('admin-main-frame--loading', !!loading);
        frame.setAttribute('aria-busy', loading ? 'true' : 'false');
    }

    async function prepareFrameContent(doc, frameEl) {
        await applyPartialStylesFromDocument(doc, frameEl);
        return frameContentWithoutAssets(frameEl);
    }

    async function hoistInitialFrameStyles(frame) {
        if (!frame) {
            revealAdminShell();
            return false;
        }

        var replaced = false;
        try {
            if (frame.querySelector('link[rel="stylesheet"], style')) {
                frame.innerHTML = await prepareFrameContent(document, frame);
                replaced = true;
            }
            await waitForDocumentStyles(400);
        } catch (e) {
        } finally {
            setFrameLoading(frame, false);
            revealAdminShell();
        }

        return replaced;
    }

    function isPartialNavLink(link) {
        if (!link || !link.getAttribute('href') || link.getAttribute('href') === '#') {
            return false;
        }

        if (link.getAttribute('data-turbo') === 'false') {
            return false;
        }

        if (link.closest('#hb-calendar, .fc-event, .hb-cal-event, .hb-event-modal, .hb-day-modal')) {
            return false;
        }

        if (requiresFullPageNavigation(link.href)) {
            return false;
        }

        if (link.target === '_blank' || link.hasAttribute('download')) {
            return false;
        }

        return link.getAttribute('data-turbo-frame') === FRAME_ID;
    }

    async function loadPartialPage(url, options) {
        options = options || {};
        var frame = document.getElementById(FRAME_ID);
        if (!frame) {
            window.location.href = url;
            return;
        }

        if (activeController) {
            activeController.abort();
        }

        activeController = new AbortController();
        var fetchTimedOut = false;
        var fetchTimeoutId = window.setTimeout(function () {
            fetchTimedOut = true;
            if (activeController) {
                activeController.abort();
            }
        }, FETCH_TIMEOUT_MS);
        showProgress();
        cleanupModalBackdrops();
        if (typeof window.__waDestroyChatsInbox === 'function') {
            try {
                window.__waDestroyChatsInbox();
            } catch (e) {}
        }

        try {
            var response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'text/html',
                    'Turbo-Frame': FRAME_ID,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: activeController.signal,
            });

            if (!response.ok) {
                throw new Error('Request failed');
            }

            var html = await response.text();
            var parsed = extractFrameDocument(html);

            if (!parsed.frame) {
                hideProgress();
                showFullPageLoader();
                window.location.href = url;
                return;
            }

            syncChromeFromHtml(html);
            runFlashToastsFromHtml(html);

            var frameHtml = await prepareFrameContent(parsed.doc, parsed.frame);
            frame.innerHTML = frameHtml;
            await waitForDocumentStyles(400);
            setFrameLoading(frame, false);
            revealAdminShell();

            // Content is visible — clear the green bar before page scripts run.
            // Script activation can hang on a slow CDN asset; that must not leave
            // the progress bar stuck forever while the page already looks loaded.
            hideProgressSoon();

            // Update the address before page scripts run. Those scripts read
            // window.location on startup; if it still points at the previous
            // screen they switch the new page back, and a refresh follows.
            if (options.advance !== false) {
                window.history.pushState({ adminPartialNav: true }, '', url);
            }

            await activateScripts(frame);
            initPageWidgets(frame);
            markFullPageLinks();
            markPartialNavLinks(frame);
            scheduleEnsureZoneMap();

            window.scrollTo({ top: 0, behavior: 'smooth' });

            try {
                sessionStorage.setItem('admin_shell_ready', '1');
            } catch (e) {}
        } catch (error) {
            if (error && error.name === 'AbortError') {
                if (fetchTimedOut) {
                    hideProgress();
                    cleanupModalBackdrops();
                    showFullPageLoader();
                    window.location.href = url;
                    return;
                }

                hideProgressSoon();
                return;
            }

            hideProgress();
            cleanupModalBackdrops();
            showFullPageLoader();
            window.location.href = url;
        } finally {
            window.clearTimeout(fetchTimeoutId);
            activeController = null;
            hideProgressSoon();
        }
    }

    function markPartialNavLinks(root) {
        root = root || document.getElementById(FRAME_ID) || document;

        root.querySelectorAll('a[href]').forEach(function (link) {
            if (link.getAttribute('data-turbo-frame') === FRAME_ID) {
                return;
            }

            if (link.getAttribute('data-turbo') === 'false') {
                return;
            }

            if (link.closest('#hb-calendar, .fc, .fc-event')) {
                return;
            }

            if (link.target === '_blank' || link.hasAttribute('download')) {
                return;
            }

            if (link.classList.contains('admin-logout')) {
                return;
            }

            var href = link.getAttribute('href');
            if (!href || href === '#') {
                return;
            }

            try {
                var url = new URL(href, window.location.origin);
                if (url.origin !== window.location.origin) {
                    return;
                }

                if (!url.pathname.startsWith('/admin')) {
                    return;
                }

                if (requiresFullPageNavigation(url.href)) {
                    return;
                }
            } catch (e) {
                return;
            }

            link.setAttribute('data-turbo-frame', FRAME_ID);
            if (!link.hasAttribute('data-turbo-action')) {
                link.setAttribute('data-turbo-action', 'advance');
            }
        });
    }

    window.adminPartialNavLoad = loadPartialPage;
    window.__adminPartialNavFlashStrict = true;

    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[href]');
        if (!isPartialNavLink(link)) {
            return;
        }

        var url;
        try {
            url = new URL(link.href, window.location.origin);
        } catch (e) {
            return;
        }

        if (url.origin !== window.location.origin) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        loadPartialPage(url.href, {
            advance: link.getAttribute('data-turbo-action') === 'advance',
        });
    }, true);

    window.addEventListener('popstate', function () {
        if (!window.location.pathname.startsWith('/admin')) {
            return;
        }

        // Hash-only changes inside the Master OS explorer must not reload the page.
        if (document.getElementById('os-explorer')) {
            return;
        }

        if (requiresFullPageNavigation(window.location.href)) {
            window.location.reload();
            return;
        }

        loadPartialPage(window.location.href, { advance: false });
    });

    document.addEventListener('admin:chrome-updated', function () {
        markFullPageLinks();
        markPartialNavLinks();
        initChromeTooltips();
    });

    markFullPageLinks();
    markPartialNavLinks();

    var initialFrame = document.getElementById(FRAME_ID);
    if (initialFrame) {
        hoistInitialFrameStyles(initialFrame).then(function (replaced) {
            // Scripts inside the frame already ran during HTML parse.
            // Running them again mounts ApexCharts a second time (stacked
            // legends and donuts). Re-run only after innerHTML replacement,
            // because that clone does not execute its script tags.
            var pending = replaced ? activateScripts(initialFrame) : Promise.resolve();
            pending.finally(function () {
                markPartialNavLinks(initialFrame);
                initPageWidgets(initialFrame);
                scheduleEnsureZoneMap();
            });
        });
    } else {
        initPageWidgets(initialFrame);
    }

    try {
        sessionStorage.setItem('admin_shell_ready', '1');
    } catch (e) {}
})();
