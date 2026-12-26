{{-- Inline critical top-chrome styles/scripts so Hide/Show still works when CDN top-nav.css/js is stale. --}}
<style>
    /* Hide/Show header — solid navy so it stays visible on the bar AND on white when hidden. */
    #top-chrome-visibility-toggle.top-chrome-visibility-toggle {
        position: fixed !important;
        z-index: 1040 !important;
        top: 0.4rem !important;
        left: 0.5rem !important;
        width: 2.15rem !important;
        height: 2.15rem !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 0 !important;
        border: 1px solid #1a1c38 !important;
        border-radius: 0.4rem !important;
        background: #25274d !important;
        color: #ffffff !important;
        cursor: pointer !important;
        box-shadow: 0 0.25rem 0.7rem rgba(37, 39, 77, 0.45) !important;
    }
    #top-chrome-visibility-toggle.top-chrome-visibility-toggle:hover,
    #top-chrome-visibility-toggle.top-chrome-visibility-toggle:focus-visible {
        background: #32355f !important;
        color: #ffffff !important;
        outline: 2px solid #ffffff !important;
        outline-offset: 1px !important;
    }
    #top-chrome-visibility-toggle .material-icons {
        font-size: 1.3rem !important;
        line-height: 1 !important;
        color: #ffffff !important;
        opacity: 1 !important;
    }
    #top-chrome-visibility-toggle .top-chrome-visibility-icon--show {
        display: none !important;
    }
    body.nav-top.top-chrome-hidden #top-chrome-visibility-toggle.top-chrome-visibility-toggle {
        background: #25274d !important;
        border-color: #1a1c38 !important;
        box-shadow: 0 0.35rem 0.95rem rgba(37, 39, 77, 0.55) !important;
    }
    body.nav-top.top-chrome-hidden #top-chrome-visibility-toggle .top-chrome-visibility-icon--hide {
        display: none !important;
    }
    body.nav-top.top-chrome-hidden #top-chrome-visibility-toggle .top-chrome-visibility-icon--show {
        display: inline-flex !important;
        color: #ffffff !important;
    }
    body.nav-top .top-utility-bar {
        padding-left: 3.15rem !important;
    }

    /* Hide behavior (also often missing from stale CDN top-nav.css). */
    body.nav-top.top-chrome-hidden .top-chrome {
        transform: translateY(-100%) !important;
        pointer-events: none !important;
        box-shadow: none !important;
    }
    body.nav-top.top-chrome-hidden .main-area {
        padding-block-start: 2.75rem !important;
    }

    /* Pin/unpin must show one label only (avoids stale CDN CSS cache on live). */
    #top-chrome-mode-toggle .top-chrome-mode-option--unpin { display: none !important; }
    body:not(.top-chrome-auto-hide) #top-chrome-mode-toggle .top-chrome-mode-option--pin { display: none !important; }
    body:not(.top-chrome-auto-hide) #top-chrome-mode-toggle .top-chrome-mode-option--unpin { display: inline-flex !important; }
    body.top-chrome-auto-hide #top-chrome-mode-toggle .top-chrome-mode-option--pin { display: inline-flex !important; }
    body.top-chrome-auto-hide #top-chrome-mode-toggle .top-chrome-mode-option--unpin { display: none !important; }

    /* Mobile hamburger menu (also often missing from stale CDN top-nav.css). */
    #top-nav-mobile-toggle.top-nav-mobile-toggle {
        display: none !important;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        width: 2rem;
        height: 2rem;
        padding: 0;
        border: 0 !important;
        border-radius: 0.375rem;
        background: rgba(255, 255, 255, 0.16) !important;
        color: #ffffff !important;
        cursor: pointer;
        box-shadow: none !important;
    }
    #top-nav-mobile-toggle.top-nav-mobile-toggle:hover,
    #top-nav-mobile-toggle.top-nav-mobile-toggle:focus-visible {
        background: rgba(255, 255, 255, 0.28) !important;
        outline: none;
    }
    #top-nav-mobile-toggle .material-icons {
        font-size: 1.35rem;
        line-height: 1;
        color: #ffffff;
    }
    #top-nav-mobile-toggle .top-nav-mobile-toggle-icon--close { display: none !important; }
    body.top-nav-mobile-open #top-nav-mobile-toggle .top-nav-mobile-toggle-icon--open { display: none !important; }
    body.top-nav-mobile-open #top-nav-mobile-toggle .top-nav-mobile-toggle-icon--close { display: inline-flex !important; }

    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .d-lg-inline,
    body.nav-top .top-chrome.top-utility-compact .top-utility-search-label,
    body.nav-top .top-chrome.top-utility-compact .top-utility-search-kbd,
    body.nav-top .top-chrome.top-utility-compact .top-utility-profile-name { display: none !important; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn,
    body.nav-top .top-chrome.top-utility-compact .top-utility-search-btn { width: 2rem; min-width: 2rem; padding: 0; justify-content: center; overflow: visible; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn.dropdown-toggle { width: auto; min-width: 2.65rem; padding: 0 0.35rem; gap: 0.12rem; overflow: hidden; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn.dropdown-toggle::after { flex-shrink: 0; margin-left: 0.05rem; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .count,
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn.count-btn .count {
        position: absolute !important;
        top: 0.05rem !important;
        right: 0.05rem !important;
        margin-left: 0 !important;
        z-index: 3;
    }
    body.nav-top .workspace-switch-btn { overflow: hidden; max-width: 100%; }
    body.nav-top .top-utility-user-wrap { margin-left: auto; flex-shrink: 0; }
    @media only screen and (max-width: 1023px) {
        body.nav-top .top-utility-more { display: block !important; }
        body.nav-top .top-utility-scroll { overflow: visible !important; }
        body.nav-top .top-utility-more-panel { position: fixed !important; top: 3.15rem !important; right: 0.5rem !important; left: auto !important; }
    }
    @media only screen and (min-width: 768px) and (max-width: 1023px) {
        body.nav-top #top-chrome-mode-toggle,
        body.nav-top .top-utility-presence { display: none !important; }
        body.nav-top { --top-chrome-nav-height: 4.85rem; }
        body.nav-top .top-nav-scroll { overflow: visible !important; width: auto !important; flex: 1 1 auto; }
        body.nav-top .top-nav-inner { display: flex !important; flex-wrap: wrap !important; width: 100% !important; max-width: 100% !important; }
    }
    @media only screen and (max-width: 1519px) {
        body.nav-top .top-nav-bar { padding-left: 0.45rem !important; padding-right: 0.45rem !important; }
        body.nav-top .top-nav-inner { gap: 0.1rem !important; }
        body.nav-top .top-nav-trigger { padding: 0.32rem 0.36rem !important; font-size: 0.75rem !important; gap: 0.1rem !important; }
        body.nav-top .top-nav-trigger .top-nav-icon-wrap,
        body.nav-top .top-nav-trigger .material-symbols-outlined { display: none !important; }
        body.nav-top .top-nav-trigger .material-icons,
        body.nav-top .top-nav-trigger .expand-more-icon { display: inline-flex !important; font-size: 1rem; line-height: 1; }
    }
    @media only screen and (min-width: 1024px) and (max-width: 1519px) {
        body.nav-top .top-nav-scroll { overflow-x: auto !important; }
    }
    @media only screen and (max-width: 767px) {
        body.nav-top.top-nav-mobile-open .top-nav-trigger { font-size: 0.95rem !important; padding: 0.55rem 0.7rem !important; }
        body.nav-top.top-nav-mobile-open .top-nav-trigger .material-icons,
        body.nav-top.top-nav-mobile-open .top-nav-trigger .material-symbols-outlined,
        body.nav-top.top-nav-mobile-open .top-nav-trigger .expand-more-icon { display: inline-flex !important; }
    }
    @media only screen and (min-width: 768px) and (max-width: 1023px) {
        body.nav-top .top-nav-scroll { overflow: visible !important; }
    }

    @media only screen and (max-width: 767px) {
        body.nav-top { --top-chrome-nav-height: 0rem; }
        body.nav-top.top-nav-mobile-open { overflow: hidden; }
        body.nav-top #top-nav-mobile-toggle.top-nav-mobile-toggle { display: inline-flex !important; }
        body.nav-top #top-chrome-mode-toggle { display: none !important; }
        body.nav-top:not(.top-chrome-hidden) #top-chrome-visibility-toggle.top-chrome-visibility-toggle { display: none !important; }
        body.nav-top .top-utility-bar { display: flex !important; padding: 0.4rem 0.5rem !important; gap: 0.35rem; }
        body.nav-top .top-utility-phone-overflow,
        body.nav-top .top-utility-presence,
        body.nav-top .top-utility-brand-text { display: none !important; }
        body.nav-top .top-utility-more { display: block !important; }
        body.nav-top .top-utility-scroll { overflow: visible !important; flex: 0 0 auto; }
        body.nav-top .top-utility-brand-wrap { flex: 1 1 auto; min-width: 0; }
        body.nav-top .workspace-switch-btn > span:not(.workspace-switch-dot) { display: none !important; }
        body.nav-top .top-utility-search-label,
        body.nav-top .top-utility-action-btn .d-lg-inline,
        body.nav-top .top-utility-profile-name { display: none !important; }
        body.nav-top .top-utility-action-btn,
        body.nav-top .top-utility-search-btn { width: 2rem; min-width: 2rem; padding: 0; justify-content: center; }
        body.nav-top .top-utility-more-panel { position: fixed !important; top: 3.15rem !important; right: 0.5rem !important; left: auto !important; }

        body.nav-top .top-nav-bar { display: none !important; }
        body.nav-top.top-nav-mobile-open .top-nav-bar {
            display: block !important;
            position: fixed;
            inset: 0;
            z-index: 5;
            width: 100%;
            max-width: 100%;
            padding: calc(var(--top-chrome-utility-height, 2.75rem) + var(--top-chrome-impersonation-height, 0rem) + 0.35rem) 0.65rem 1.25rem;
            overflow-x: hidden;
            overflow-y: auto;
            background: #ffffff;
            border-bottom: 0;
            -webkit-overflow-scrolling: touch;
        }
        body.nav-top.top-nav-mobile-open .top-nav-shell,
        body.nav-top.top-nav-mobile-open .top-nav-scroll,
        body.nav-top.top-nav-mobile-open .top-nav-inner {
            display: flex !important;
            flex-direction: column;
            align-items: stretch;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            height: auto;
            overflow: visible;
            gap: 0.2rem;
        }
        body.nav-top.top-nav-mobile-open .top-nav-item,
        body.nav-top.top-nav-mobile-open .top-nav-module-links,
        body.nav-top.top-nav-mobile-open .top-nav-item--settings {
            width: 100%;
            margin: 0;
            padding: 0;
            border: 0;
        }
        body.nav-top.top-nav-mobile-open .top-nav-admin-divider {
            width: 100%;
            height: 1px;
            margin: 0.35rem 0;
        }
        body.nav-top.top-nav-mobile-open .top-nav-trigger {
            width: 100%;
            min-height: 2.75rem;
            justify-content: flex-start;
            font-size: 0.95rem;
            padding: 0.55rem 0.7rem;
        }
        body.nav-top.top-nav-mobile-open .top-nav-trigger .expand-more-icon { margin-left: auto; }
        body.nav-top.top-nav-mobile-open .top-nav-dropdown,
        body.nav-top.top-nav-mobile-open .top-nav-dropdown.is-positioned {
            position: static !important;
            top: auto !important;
            left: auto !important;
            right: auto !important;
            min-width: 0 !important;
            max-width: none;
            max-height: none;
            width: 100%;
            margin: 0.15rem 0 0.35rem;
            box-shadow: none;
            border: 0;
            border-radius: 0.5rem;
            background: #f4f6fb;
        }
        body.nav-top.top-nav-mobile-open .top-nav-module-links {
            display: flex;
            flex-direction: column;
            margin-left: 0;
            background: transparent;
            border: 0;
            overflow: visible;
        }
    }
</style>
<script>
(function () {
    var KEY = 'admin_top_chrome_hidden';

    function bind() {
        var toggle = document.getElementById('top-chrome-visibility-toggle');
        if (!toggle || toggle.dataset.visibilityBound === '1') {
            return;
        }

        function isHidden() {
            try { return localStorage.getItem(KEY) === '1'; } catch (e) { return false; }
        }

        function apply(hidden) {
            document.body.classList.toggle('top-chrome-hidden', !!hidden);
            try { localStorage.setItem(KEY, hidden ? '1' : '0'); } catch (e) {}
            toggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
            var label = hidden
                ? (toggle.getAttribute('data-label-show') || 'Show header')
                : (toggle.getAttribute('data-label-hide') || 'Hide header');
            toggle.title = label;
            toggle.setAttribute('aria-label', label);
            var chrome = document.querySelector('.top-chrome');
            if (chrome) {
                if (hidden) {
                    chrome.setAttribute('aria-hidden', 'true');
                    chrome.setAttribute('inert', '');
                } else {
                    chrome.removeAttribute('aria-hidden');
                    chrome.removeAttribute('inert');
                }
            }
        }

        toggle.dataset.visibilityBound = '1';
        apply(isHidden());
        toggle.addEventListener('click', function () {
            apply(!isHidden());
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }
})();

(function () {
    var mobileQuery = window.matchMedia('(max-width: 767px)');
    var docBound = false;

    function setOpen(open) {
        document.body.classList.toggle('top-nav-mobile-open', !!open);
        var toggle = document.getElementById('top-nav-mobile-toggle');
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    function bindFallback() {
        var toggle = document.getElementById('top-nav-mobile-toggle');
        if (!toggle || toggle.dataset.mobileNavBound === '1') {
            return;
        }
        toggle.dataset.mobileNavBound = '1';
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setOpen(!document.body.classList.contains('top-nav-mobile-open'));
        });

        if (docBound) {
            return;
        }
        docBound = true;
        document.addEventListener('click', function (event) {
            if (!document.body.classList.contains('top-nav-mobile-open')) {
                return;
            }
            if (!event.target.closest('.top-chrome')
                || event.target.closest('.top-nav-dropdown a, .top-group-subnav a, a.top-nav-trigger')) {
                setOpen(false);
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        });
        if (typeof mobileQuery.addEventListener === 'function') {
            mobileQuery.addEventListener('change', function () {
                if (!mobileQuery.matches) {
                    setOpen(false);
                }
            });
        }
    }

    // Deferred past top-nav.js's own DOMContentLoaded bind so the full handler wins when it is current.
    document.addEventListener('DOMContentLoaded', function () {
        setTimeout(bindFallback, 0);
    });
    window.addEventListener('load', bindFallback);
    document.addEventListener('admin:chrome-updated', function () {
        setTimeout(bindFallback, 0);
    });
})();

(function () {
    function setMoreOpen(open) {
        var toggle = document.getElementById('top-utility-more-toggle');
        var panel = document.getElementById('top-utility-more-panel');
        if (!toggle || !panel) return;
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.classList.toggle('top-utility-more-open', !!open);
    }

    function bindMoreFallback() {
        var toggle = document.getElementById('top-utility-more-toggle');
        var panel = document.getElementById('top-utility-more-panel');
        if (!toggle || !panel || toggle.dataset.moreBound === '1') return;
        toggle.dataset.moreBound = '1';
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setMoreOpen(panel.hidden);
        });
        panel.addEventListener('click', function (event) {
            var expand = event.target.closest('[data-more-expand]');
            if (expand) {
                event.preventDefault();
                var pane = document.getElementById(expand.getAttribute('data-more-expand'));
                if (pane) pane.hidden = !pane.hidden;
                return;
            }
            var action = event.target.closest('[data-more-click]');
            if (action) {
                event.preventDefault();
                var target = document.querySelector(action.getAttribute('data-more-click'));
                setMoreOpen(false);
                if (target) target.click();
                return;
            }
            if (event.target.closest('a.top-utility-more-item, .staff-presence-btn')) {
                setMoreOpen(false);
            }
        });
        document.addEventListener('click', function (event) {
            if (!event.target.closest('.top-utility-more')) setMoreOpen(false);
        });
    }

    document.addEventListener('DOMContentLoaded', function () { setTimeout(bindMoreFallback, 0); });
    window.addEventListener('load', bindMoreFallback);
    document.addEventListener('admin:chrome-updated', function () { setTimeout(bindMoreFallback, 0); });
})();

(function () {
    var scheduled = false;

    function syncUtilityLabelFit() {
        var chrome = document.querySelector('.top-chrome');
        var scroll = chrome ? chrome.querySelector('.top-utility-scroll') : null;
        if (!chrome || !scroll) {
            return;
        }
        if (window.innerWidth < 992) {
            chrome.classList.add('top-utility-compact');
            return;
        }
        chrome.classList.remove('top-utility-compact');
        var compact = (scroll.scrollWidth - scroll.clientWidth) > 1;
        chrome.classList.toggle('top-utility-compact', compact);
    }

    function scheduleUtilityLabelFit() {
        if (scheduled) {
            return;
        }
        scheduled = true;
        window.requestAnimationFrame(function () {
            scheduled = false;
            syncUtilityLabelFit();
        });
    }

    function bindUtilityLabelFit() {
        syncUtilityLabelFit();
        if (window.__pkUtilityLabelFitBound) {
            return;
        }
        window.__pkUtilityLabelFitBound = true;
        window.addEventListener('resize', scheduleUtilityLabelFit);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', scheduleUtilityLabelFit);
        }
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(scheduleUtilityLabelFit).catch(function () {});
        }
        var chrome = document.querySelector('.top-chrome');
        var bar = chrome ? chrome.querySelector('.top-utility-bar') : null;
        var scroll = chrome ? chrome.querySelector('.top-utility-scroll') : null;
        if (bar && typeof ResizeObserver === 'function') {
            new ResizeObserver(scheduleUtilityLabelFit).observe(bar);
        }
        if (scroll && typeof MutationObserver === 'function') {
            new MutationObserver(scheduleUtilityLabelFit).observe(scroll, {
                subtree: true,
                childList: true,
                characterData: true,
                attributes: true,
                attributeFilter: ['style', 'class']
            });
        }
        window.setTimeout(scheduleUtilityLabelFit, 250);
        window.setTimeout(scheduleUtilityLabelFit, 1000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindUtilityLabelFit);
    } else {
        bindUtilityLabelFit();
    }
    window.addEventListener('load', bindUtilityLabelFit);
    document.addEventListener('admin:chrome-updated', function () { setTimeout(bindUtilityLabelFit, 0); });
})();
</script>
