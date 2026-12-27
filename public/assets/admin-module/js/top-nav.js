(function () {
    'use strict';

    var bound = false;

    function getChrome() {
        return document.querySelector('.top-chrome');
    }

    function disposeChromeBootstrapDropdowns(chrome) {
        chrome = chrome || getChrome();
        if (!chrome || !window.bootstrap || typeof window.bootstrap.Dropdown !== 'function') {
            return;
        }

        chrome.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(function (toggle) {
            var instance = window.bootstrap.Dropdown.getInstance(toggle);
            if (!instance) {
                return;
            }

            try {
                instance.hide();
            } catch (error) {}

            instance.dispose();
            toggle.setAttribute('aria-expanded', 'false');
        });

        chrome.querySelectorAll('.dropdown.show, .dropdown-menu.show').forEach(function (el) {
            el.classList.remove('show');
        });
    }

    function cleanupStaleAdminOverlays() {
        if (!document.querySelector('.modal.show')) {
            document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop').forEach(function (el) {
                el.remove();
            });

            if (!document.querySelector('.swal2-container.swal2-shown')) {
                document.body.classList.remove('modal-open', 'offcanvas-backdrop');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            }
        }
    }

    window.pkAdminDisposeChromeDropdowns = disposeChromeBootstrapDropdowns;
    window.pkAdminCleanupStaleOverlays = cleanupStaleAdminOverlays;

    function resetDropdownPosition(dropdown) {
        if (!dropdown) {
            return;
        }
        dropdown.classList.remove('is-positioned');
        dropdown.style.position = '';
        dropdown.style.top = '';
        dropdown.style.left = '';
        dropdown.style.right = '';
        dropdown.style.minWidth = '';
        dropdown.style.zIndex = '';
    }

    function positionDropdown(item) {
        var dropdown = item.querySelector('.top-nav-dropdown');
        var trigger = item.querySelector('.top-nav-trigger, .top-utility-action-btn, .top-utility-icon-btn');
        if (!dropdown || !trigger) {
            return;
        }

        var rect = trigger.getBoundingClientRect();
        dropdown.classList.add('is-positioned');
        dropdown.style.position = 'fixed';
        dropdown.style.top = (rect.bottom + 6) + 'px';
        dropdown.style.minWidth = '240px';
        dropdown.style.zIndex = '1080';

        if (dropdown.classList.contains('top-nav-dropdown--align-end')) {
            dropdown.style.left = 'auto';
            dropdown.style.right = Math.max(8, window.innerWidth - rect.right) + 'px';
        } else {
            dropdown.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - 260)) + 'px';
            dropdown.style.right = 'auto';
        }
    }

    function setMoreMenuOpen(open) {
        var toggle = document.getElementById('top-utility-more-toggle');
        var panel = document.getElementById('top-utility-more-panel');
        if (!toggle || !panel) {
            return;
        }
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.classList.toggle('top-utility-more-open', !!open);
        if (open) {
            syncMoreMenu();
        }
        syncChromeExpandedState();
    }

    function readHeaderCount(id) {
        var el = document.getElementById(id);
        if (!el) {
            return 0;
        }
        var visible = el.style.display && el.style.display !== 'none';
        var text = (el.textContent || '').trim();
        if (visible && text) {
            return text === '99+' ? 100 : (parseInt(text, 10) || 1);
        }
        var dot = document.getElementById(id + '_dot');
        if (dot && dot.style.display && dot.style.display !== 'none') {
            return 9;
        }
        return 0;
    }

    function formatHeaderCount(count) {
        if (!count) {
            return '';
        }
        return count > 99 ? '99+' : String(count);
    }

    function syncMoreMenu() {
        var total = 0;
        document.querySelectorAll('.js-more-badge').forEach(function (badge) {
            var count = readHeaderCount(badge.getAttribute('data-source'));
            total += count;
            badge.textContent = formatHeaderCount(count);
            badge.style.display = count > 0 ? 'inline-flex' : 'none';
        });
        var moreCount = document.getElementById('top-utility-more-count');
        if (moreCount) {
            moreCount.textContent = formatHeaderCount(total);
            moreCount.style.display = total > 0 ? 'flex' : 'none';
        }
        var pinLabel = document.getElementById('top-utility-more-pin-label');
        var pinToggle = document.getElementById('top-chrome-mode-toggle');
        if (pinLabel && pinToggle) {
            pinLabel.textContent = pinToggle.getAttribute('title') || pinLabel.textContent;
        }
        var status = document.querySelector('.top-utility-profile-status');
        var pill = document.getElementById('staff-header-status-pill');
        if (status && pill) {
            status.setAttribute('data-presence-status', pill.getAttribute('data-presence-status') || 'online');
        }
    }

    function bindMoreMenu() {
        var toggle = document.getElementById('top-utility-more-toggle');
        var panel = document.getElementById('top-utility-more-panel');
        if (!toggle || !panel || toggle.dataset.moreBound === '1') {
            syncMoreMenu();
            return;
        }

        toggle.dataset.moreBound = '1';
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setMoreMenuOpen(panel.hidden);
        });

        document.getElementById('modalOpener')?.addEventListener('click', function () {
            setMoreMenuOpen(false);
        });

        panel.addEventListener('click', function (event) {
            var action = event.target.closest('[data-more-click]');
            if (action) {
                event.preventDefault();
                var target = document.querySelector(action.getAttribute('data-more-click'));
                setMoreMenuOpen(false);
                if (target) {
                    target.click();
                }
                return;
            }
            var expand = event.target.closest('[data-more-expand]');
            if (expand) {
                event.preventDefault();
                var pane = document.getElementById(expand.getAttribute('data-more-expand'));
                if (pane) {
                    var willOpen = pane.hidden;
                    pane.hidden = !willOpen;
                    expand.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                }
                return;
            }
            if (event.target.closest('a.top-utility-more-item, .staff-presence-btn')) {
                setMoreMenuOpen(false);
            }
        });

        if (typeof MutationObserver === 'function') {
            var observer = new MutationObserver(syncMoreMenu);
            ['whatsapp_unread_count', 'staff_message_count', 'support_message_count', 'notification_external_count'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) {
                    observer.observe(el, { attributes: true, childList: true, characterData: true, subtree: true });
                }
            });
            var presencePill = document.getElementById('staff-header-status-pill');
            if (presencePill) {
                observer.observe(presencePill, { attributes: true, attributeFilter: ['data-presence-status'] });
            }
        }

        syncMoreMenu();
    }

    function closeDropdowns() {
        var chrome = getChrome();
        if (!chrome) {
            return;
        }
        chrome.querySelectorAll('.top-nav-item.is-open, .top-utility-item.is-open').forEach(function (el) {
            el.classList.remove('is-open');
            resetDropdownPosition(el.querySelector('.top-nav-dropdown'));
        });
        setMoreMenuOpen(false);
        syncChromeExpandedState();
    }

    var mobileNavQuery = window.matchMedia('(max-width: 767px)');

    function isMobileNav() {
        return mobileNavQuery.matches;
    }

    function setMobileNavOpen(open) {
        document.body.classList.toggle('top-nav-mobile-open', !!open);

        var toggle = document.getElementById('top-nav-mobile-toggle');
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            var label = toggle.getAttribute('title') || 'Menu';
            toggle.setAttribute('aria-label', open ? 'Close ' + label : label);
        }

        if (!open) {
            closeDropdowns();
            return;
        }

        var active = document.querySelector('.top-nav-bar .top-nav-trigger.is-active, .top-nav-bar .top-nav-trigger.active-menu');
        var item = active ? active.closest('.top-nav-item') : null;
        if (item && item.querySelector('.top-nav-dropdown')) {
            closeDropdowns();
            item.classList.add('is-open');
            resetDropdownPosition(item.querySelector('.top-nav-dropdown'));
        }
    }

    function bindMobileNav() {
        var toggle = document.getElementById('top-nav-mobile-toggle');
        if (!toggle || toggle.dataset.mobileNavBound === '1') {
            return;
        }

        toggle.dataset.mobileNavBound = '1';
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setMobileNavOpen(!document.body.classList.contains('top-nav-mobile-open'));
        });

        if (typeof mobileNavQuery.addEventListener === 'function') {
            mobileNavQuery.addEventListener('change', function () {
                if (!isMobileNav()) {
                    setMobileNavOpen(false);
                }
            });
        }
    }

    function onDocumentScroll(event) {
        var target = event.target;
        if (target && target.nodeType === 1 && target.closest('.top-nav-dropdown')) {
            return;
        }
        closeDropdowns();
    }

    function bindNavImageFallbacks(root) {
        (root || document).querySelectorAll('img.js-nav-img-fallback[data-fallback]').forEach(function (img) {
            var fallback = img.getAttribute('data-fallback');
            if (!fallback) {
                return;
            }

            img.onerror = function () {
                if (img.src !== fallback) {
                    img.src = fallback;
                }
            };

            if (img.complete && img.naturalWidth === 0 && img.src !== fallback) {
                img.src = fallback;
            }
        });
    }

    var CHROME_MODE_KEY = 'admin_top_chrome_mode';
    var CHROME_HIDDEN_KEY = 'admin_top_chrome_hidden';

    function isChromeHidden() {
        return document.body.classList.contains('top-chrome-hidden');
    }

    function applyChromeVisibility(hidden) {
        document.body.classList.toggle('top-chrome-hidden', hidden);

        var chrome = getChrome();
        if (chrome) {
            if (hidden) {
                chrome.setAttribute('aria-hidden', 'true');
                chrome.setAttribute('inert', '');
            } else {
                chrome.removeAttribute('aria-hidden');
                chrome.removeAttribute('inert');
            }
        }

        try {
            localStorage.setItem(CHROME_HIDDEN_KEY, hidden ? '1' : '0');
        } catch (error) {}

        var toggle = document.getElementById('top-chrome-visibility-toggle');
        if (toggle) {
            toggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
            var label = hidden
                ? (toggle.getAttribute('data-label-show') || 'Show header')
                : (toggle.getAttribute('data-label-hide') || 'Hide header');
            toggle.title = label;
            toggle.setAttribute('aria-label', label);
        }

        if (hidden) {
            setMobileNavOpen(false);
            closeDropdowns();
            disposeChromeBootstrapDropdowns();
            document.body.classList.remove('top-chrome-expanded');
        }
    }

    function bindChromeVisibilityToggle() {
        var toggle = document.getElementById('top-chrome-visibility-toggle');
        if (!toggle || toggle.dataset.visibilityBound === '1') {
            return;
        }

        toggle.dataset.visibilityBound = '1';
        applyChromeVisibility(isChromeHidden());

        toggle.addEventListener('click', function () {
            applyChromeVisibility(!isChromeHidden());
        });
    }

    function isChromeAutoHideEnabled() {
        return document.body.classList.contains('top-chrome-auto-hide');
    }

    function applyChromeMode(mode) {
        var isAutoHide = mode !== 'fixed';
        document.body.classList.toggle('top-chrome-auto-hide', isAutoHide);

        try {
            localStorage.setItem(CHROME_MODE_KEY, isAutoHide ? 'auto-hide' : 'fixed');
        } catch (error) {}

        var toggle = document.getElementById('top-chrome-mode-toggle');
        if (toggle) {
            toggle.setAttribute('aria-pressed', isAutoHide ? 'false' : 'true');
            var nextAction = isAutoHide
                ? (toggle.getAttribute('data-label-pin') || 'Pin header')
                : (toggle.getAttribute('data-label-unpin') || 'Unpin header');
            toggle.title = nextAction;
            toggle.setAttribute('aria-label', nextAction);

            var pinOption = toggle.querySelector('.top-chrome-mode-option--pin');
            var unpinOption = toggle.querySelector('.top-chrome-mode-option--unpin');
            if (pinOption && unpinOption) {
                pinOption.hidden = !isAutoHide;
                unpinOption.hidden = isAutoHide;
                pinOption.style.setProperty('display', isAutoHide ? 'inline-flex' : 'none', 'important');
                unpinOption.style.setProperty('display', isAutoHide ? 'none' : 'inline-flex', 'important');
            } else {
                var label = toggle.querySelector('.top-chrome-mode-label');
                if (label) {
                    label.textContent = isAutoHide
                        ? (toggle.getAttribute('data-text-pin') || 'Pin')
                        : (toggle.getAttribute('data-text-unpin') || 'Unpin');
                }

                var icon = toggle.querySelector('.top-chrome-mode-icon')
                    || toggle.querySelector('.material-icons');
                if (icon) {
                    icon.style.transform = isAutoHide ? '' : 'rotate(45deg)';
                    icon.style.opacity = isAutoHide ? '' : '0.85';
                }
            }
        }

        if (!isAutoHide) {
            document.body.classList.remove('top-chrome-expanded');
        } else {
            syncChromeExpandedState();
        }
    }

    function bindChromeModeToggle() {
        var toggle = document.getElementById('top-chrome-mode-toggle');
        if (!toggle || toggle.dataset.modeBound === '1') {
            return;
        }

        toggle.dataset.modeBound = '1';
        applyChromeMode(isChromeAutoHideEnabled() ? 'auto-hide' : 'fixed');

        toggle.addEventListener('click', function () {
            applyChromeMode(isChromeAutoHideEnabled() ? 'fixed' : 'auto-hide');
        });
    }

    function syncChromeExpandedState() {
        if (!document.body.classList.contains('nav-top') || !isChromeAutoHideEnabled()) {
            document.body.classList.remove('top-chrome-expanded');
            return;
        }

        var chrome = getChrome();
        if (!chrome) {
            return;
        }

        var keepOpen = document.body.classList.contains('admin-pins-editing')
            || chrome.querySelector('.dropdown.show, .dropdown-menu.show')
            || chrome.querySelector('.top-nav-item.is-open, .top-utility-item.is-open')
            || document.body.classList.contains('top-utility-more-open');

        document.body.classList.toggle('top-chrome-expanded', !!keepOpen);
    }

    function bindChromeAutoHide() {
        if (!document.body.classList.contains('nav-top')) {
            return;
        }

        var chrome = getChrome();
        if (!chrome || chrome.dataset.autoHideBound === '1') {
            return;
        }

        chrome.dataset.autoHideBound = '1';

        chrome.addEventListener('show.bs.dropdown', syncChromeExpandedState);
        chrome.addEventListener('hidden.bs.dropdown', syncChromeExpandedState);

        if (typeof MutationObserver === 'function') {
            var observer = new MutationObserver(syncChromeExpandedState);
            observer.observe(chrome, {
                subtree: true,
                attributes: true,
                attributeFilter: ['class']
            });
        }
    }

    function bindTopNav() {
        if (bound || !document.body.classList.contains('nav-top')) {
            return;
        }
        bound = true;
        bindChromeAutoHide();
        bindChromeModeToggle();
        bindChromeVisibilityToggle();
        bindMobileNav();
        bindMoreMenu();

        document.addEventListener('click', function (e) {
            if (!document.body.classList.contains('nav-top')) {
                return;
            }

            var chrome = getChrome();
            if (!chrome) {
                return;
            }

            var trigger = e.target.closest('.top-nav-trigger, .top-utility-icon-btn, .top-utility-action-btn');
            if (trigger && chrome.contains(trigger)) {
                if (trigger.classList.contains('js-open-search') || trigger.hasAttribute('data-bs-toggle')) {
                    return;
                }

                var item = trigger.closest('.top-nav-item, .top-utility-item');
                if (item && item.querySelector('.top-nav-dropdown')) {
                    e.preventDefault();
                    e.stopPropagation();

                    var willOpen = !item.classList.contains('is-open');
                    closeDropdowns();
                    if (willOpen) {
                        item.classList.add('is-open');
                        if (isMobileNav()) {
                            resetDropdownPosition(item.querySelector('.top-nav-dropdown'));
                        } else {
                            positionDropdown(item);
                        }
                    }
                    syncChromeExpandedState();
                    return;
                }

                if (isMobileNav() && trigger.tagName === 'A') {
                    setMobileNavOpen(false);
                }
            }

            if (isMobileNav() && e.target.closest('.top-nav-dropdown a, .top-group-subnav a')) {
                setMobileNavOpen(false);
            }

            if (!e.target.closest('.top-chrome')) {
                closeDropdowns();
                if (document.body.classList.contains('top-nav-mobile-open')) {
                    setMobileNavOpen(false);
                }
            } else if (!e.target.closest('.top-utility-more')) {
                setMoreMenuOpen(false);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeDropdowns();
                setMoreMenuOpen(false);
                if (document.body.classList.contains('top-nav-mobile-open')) {
                    setMobileNavOpen(false);
                }
            }
        });

        document.addEventListener('hidden.bs.modal', cleanupStaleAdminOverlays);

        window.addEventListener('resize', closeDropdowns);
        window.addEventListener('scroll', onDocumentScroll, true);
        bindUtilityLabelFit();
    }

    var utilityFitBound = false;
    var utilityFitScheduled = false;
    var UTILITY_FIT_CLASSES = ['top-utility-short', 'top-utility-tight', 'top-utility-compact'];
    var UTILITY_FIT_TIERS = [
        [],
        ['top-utility-short'],
        ['top-utility-short', 'top-utility-tight'],
        ['top-utility-compact']
    ];

    function setUtilityFitTier(chrome, classes) {
        UTILITY_FIT_CLASSES.forEach(function (cls) {
            chrome.classList.toggle(cls, classes.indexOf(cls) !== -1);
        });
    }

    function utilityItemsOverflow(scroll) {
        var scrollRect = scroll.getBoundingClientRect();
        if (scrollRect.width <= 0) {
            return false;
        }
        var children = scroll.children;
        for (var i = 0; i < children.length; i++) {
            var child = children[i];
            if (child.offsetParent === null) {
                continue;
            }
            var rect = child.getBoundingClientRect();
            if (rect.width <= 0) {
                continue;
            }
            if (rect.right > scrollRect.right + 1.5 || rect.left < scrollRect.left - 1.5) {
                return true;
            }
        }
        return (scroll.scrollWidth - scroll.clientWidth) > 2;
    }

    function syncUtilityLabelFit() {
        var chrome = getChrome();
        var scroll = chrome ? chrome.querySelector('.top-utility-scroll') : null;
        if (!chrome || !scroll) {
            return;
        }

        if (window.innerWidth < 992) {
            setUtilityFitTier(chrome, ['top-utility-compact']);
            return;
        }

        for (var i = 0; i < UTILITY_FIT_TIERS.length; i++) {
            var tier = UTILITY_FIT_TIERS[i];
            setUtilityFitTier(chrome, tier);
            if (i === UTILITY_FIT_TIERS.length - 1 || !utilityItemsOverflow(scroll)) {
                return;
            }
        }
    }

    window.pkSyncUtilityLabelFit = syncUtilityLabelFit;

    function scheduleUtilityLabelFit() {
        if (utilityFitScheduled) {
            return;
        }
        utilityFitScheduled = true;
        window.requestAnimationFrame(function () {
            utilityFitScheduled = false;
            syncUtilityLabelFit();
        });
    }

    function observeUtilityChrome() {
        var chrome = getChrome();
        var bar = chrome ? chrome.querySelector('.top-utility-bar') : null;
        var scroll = chrome ? chrome.querySelector('.top-utility-scroll') : null;
        if (bar && bar.dataset.utilityFitObserved !== '1' && typeof ResizeObserver === 'function') {
            bar.dataset.utilityFitObserved = '1';
            new ResizeObserver(scheduleUtilityLabelFit).observe(bar);
        }
        if (scroll && scroll.dataset.utilityFitObserved !== '1' && typeof MutationObserver === 'function') {
            scroll.dataset.utilityFitObserved = '1';
            new MutationObserver(scheduleUtilityLabelFit).observe(scroll, {
                subtree: true,
                childList: true,
                characterData: true,
                attributes: true,
                attributeFilter: ['style', 'class']
            });
        }
    }

    function bindUtilityLabelFit() {
        syncUtilityLabelFit();
        observeUtilityChrome();
        if (utilityFitBound) {
            return;
        }
        utilityFitBound = true;
        window.addEventListener('resize', scheduleUtilityLabelFit);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', scheduleUtilityLabelFit);
        }
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(scheduleUtilityLabelFit).catch(function () {});
        }
        window.setTimeout(scheduleUtilityLabelFit, 250);
        window.setTimeout(scheduleUtilityLabelFit, 1000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            bindTopNav();
            bindNavImageFallbacks(document.querySelector('.top-chrome'));
        });
    } else {
        bindTopNav();
        bindNavImageFallbacks(document.querySelector('.top-chrome'));
    }

    document.addEventListener('admin:chrome-updated', function () {
        closeDropdowns();
        setMobileNavOpen(false);
        disposeChromeBootstrapDropdowns();
        cleanupStaleAdminOverlays();
        bindNavImageFallbacks(document.querySelector('.top-chrome'));
        bindChromeAutoHide();
        bindChromeModeToggle();
        bindChromeVisibilityToggle();
        bindMobileNav();
        bindMoreMenu();
        applyChromeVisibility(isChromeHidden());
        syncChromeExpandedState();
        bindUtilityLabelFit();
    });
})();
