{{-- Inline critical top-chrome styles/scripts so Hide/Show still works when CDN top-nav.css/js is stale. --}}
<style>
    /* Hide/Show header — solid navy so it stays visible on the bar AND on white when hidden. */
    #top-chrome-visibility-toggle.top-chrome-visibility-toggle {
        position: fixed !important;
        z-index: 1040 !important;
        top: 0.425rem !important;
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

    body.nav-top { --top-chrome-utility-height: 3rem; }
    body.nav-top .top-utility-bar { min-height: 3rem; padding: 0.42rem 0.9375rem 0.42rem 3.2rem !important; gap: 0.65rem; }
    body.nav-top .top-utility-scroll { overflow: visible !important; gap: 0.45rem; padding-block: 0; }
    body.nav-top .top-utility-action-btn { height: 2.15rem; padding: 0 0.75rem; gap: 0.4rem; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 0.45rem; }
    body.nav-top .top-utility-action-btn .material-icons,
    body.nav-top .top-utility-action-btn .material-symbols-outlined { font-size: 1.2rem; }
    body.nav-top .top-utility-action-btn .top-utility-label-short { display: none; }
    body.nav-top .top-utility-action-btn .top-utility-label-full { display: inline; }
    body.nav-top .top-chrome-mode-toggle,
    body.nav-top .workspace-switch-btn,
    body.nav-top .staff-header-status-pill--utility,
    body.nav-top .top-utility-profile-btn { height: 2.15rem; }
    body.nav-top .workspace-switch-btn { padding: 0 0.7rem 0 0.8rem; font-size: 0.875rem; overflow: hidden; max-width: 100%; }
    body.nav-top .staff-header-status-pill--utility { font-size: 0.75rem; padding: 0 0.65rem; border-radius: 0.45rem !important; }
    body.nav-top .staff-header-status-pill--utility .staff-presence-timer-sep { opacity: 0.45; font-weight: 600; }
    body.nav-top .staff-header-status-pill--utility .staff-presence-timer { font-variant-numeric: tabular-nums; font-weight: 700; letter-spacing: 0.01em; }
    .staff-timer-part--h { color: #7e22ce; }
    .staff-timer-part--m { color: #0369a1; }
    .staff-timer-part--s { color: #c2410c; }
    .staff-timer-part--sep { opacity: 0.6; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--idle,
    body.nav-top .staff-header-status-pill--utility[data-presence-status="idle"] { background: #fffbeb; border-color: #f59e0b !important; color: #b45309; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--idle .staff-status-dot,
    body.nav-top .staff-header-status-pill--utility[data-presence-status="idle"] .staff-status-dot { background-color: #f59e0b; animation: pkPresencePulse 1.8s ease-in-out infinite; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--background,
    body.nav-top .staff-header-status-pill--utility[data-presence-status="background"] { background: #eef2ff; border-color: #a5b4fc !important; color: #4338ca; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--background .staff-status-dot,
    body.nav-top .staff-header-status-pill--utility[data-presence-status="background"] .staff-status-dot { background-color: #6366f1; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--offline,
    body.nav-top .staff-header-status-pill--utility[data-presence-status="offline"] { background: #fef2f2; border-color: #fca5a5 !important; color: #b91c1c; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--offline .staff-status-dot,
    body.nav-top .staff-header-status-pill--utility[data-presence-status="offline"] .staff-status-dot { background-color: #dc2626; animation: pkPresencePulse 1.4s ease-in-out infinite; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--offshift,
    body.nav-top .staff-header-status-pill--utility[data-off-shift="1"][data-presence-status="online"],
    body.nav-top .staff-header-status-pill--utility[data-off-shift="1"][data-presence-status="idle"],
    body.nav-top .staff-header-status-pill--utility[data-off-shift="1"][data-presence-status="background"] { background: #f5f3ff; border-color: #c4b5fd !important; color: #6d28d9; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--offshift .staff-status-dot,
    body.nav-top .staff-header-status-pill--utility[data-off-shift="1"][data-presence-status="online"] .staff-status-dot { background-color: #7c3aed; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--offshift-away,
    body.nav-top .staff-header-status-pill--utility[data-off-shift="1"][data-presence-status="offline"] { background: #f8fafc; border-color: #cbd5e1 !important; color: #475569; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--offshift-away .staff-status-dot,
    body.nav-top .staff-header-status-pill--utility[data-off-shift="1"][data-presence-status="offline"] .staff-status-dot { background-color: #64748b; animation: none; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--break .staff-status-dot,
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--busy .staff-status-dot { animation: pkPresencePulse 1.8s ease-in-out infinite; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--overdue { background: #fef2f2 !important; border-color: #f87171 !important; color: #b91c1c !important; }
    body.nav-top .staff-header-status-pill--utility.staff-header-status-pill--overdue .staff-status-dot { background-color: #dc2626 !important; }
    @keyframes pkPresencePulse { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.45; transform: scale(0.85); } }
    .staff-presence-menu-live { font-size: 0.72rem; font-weight: 700; font-variant-numeric: tabular-nums; color: #334155; }
    .staff-presence-breakdown { display: flex; flex-direction: column; gap: 0.2rem; }
    .staff-presence-breakdown__title { font-size: 0.65rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; margin-bottom: 0.1rem; }
    .staff-presence-breakdown__row { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; font-size: 0.75rem; color: #475569; padding: 0.12rem 0.35rem; border-radius: 0.3rem; }
    .staff-presence-breakdown__row.is-active { background: #f1f5f9; color: #0f172a; font-weight: 700; }
    .staff-presence-breakdown__label { display: inline-flex; align-items: center; gap: 0.35rem; }
    .staff-presence-breakdown__dot { width: 7px; height: 7px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
    .staff-presence-breakdown__val { font-variant-numeric: tabular-nums; font-weight: 600; }
    body.nav-top .top-utility-profile-avatar { width: 1.65rem; height: 1.65rem; }
    body.nav-top .top-utility-user-wrap { margin-left: 0; flex-shrink: 0; }

    @media only screen and (min-width: 992px) {
        body.nav-top .top-chrome:not(.top-utility-compact) .top-utility-search-btn {
            flex: 1 1 8rem;
            min-width: 7rem;
            max-width: 22rem;
            justify-content: flex-start;
            margin-right: auto;
        }
        body.nav-top .top-chrome:not(.top-utility-compact) .top-utility-action-btn--inline-count .count,
        body.nav-top .top-chrome:not(.top-utility-compact) .top-utility-action-btn--inline-count.count-btn .count {
            position: static !important;
            top: auto !important;
            right: auto !important;
            inset-block-start: auto !important;
            inset-inline-end: auto !important;
            inline-size: auto !important;
            block-size: 1.15rem !important;
            min-width: 1.15rem;
            height: 1.15rem;
            padding: 0 0.32rem;
            margin-left: 0.15rem !important;
            font-size: 0.65rem;
            line-height: 1;
        }
    }

    body.nav-top .top-chrome.top-utility-short .top-utility-action-btn .top-utility-label-full { display: none !important; }
    body.nav-top .top-chrome.top-utility-short .top-utility-action-btn .top-utility-label-short { display: inline !important; }
    body.nav-top .top-chrome.top-utility-short .top-utility-action-btn { padding: 0 0.65rem; gap: 0.36rem; }
    body.nav-top .top-chrome.top-utility-short .top-utility-profile-btn { max-width: 9.5rem; }

    body.nav-top .top-chrome.top-utility-tight .top-utility-search-kbd,
    body.nav-top .top-chrome.top-utility-tight .top-utility-profile-name,
    body.nav-top .top-chrome.top-utility-tight .top-chrome-mode-label { display: none !important; }
    body.nav-top .top-chrome.top-utility-tight .top-utility-scroll { gap: 0.3rem; }
    body.nav-top .top-chrome.top-utility-tight .top-utility-action-btn { padding: 0 0.5rem; gap: 0.28rem; font-size: 0.78rem; }
    body.nav-top .top-chrome.top-utility-tight .top-utility-search-btn { flex: 1 1 6rem; min-width: 5.5rem; }
    body.nav-top .top-chrome.top-utility-tight .top-utility-brand-text { max-width: 6.5rem; }
    body.nav-top .top-chrome.top-utility-tight .top-chrome-mode-toggle { width: 2.15rem; padding: 0; }
    body.nav-top .top-chrome.top-utility-tight .top-utility-profile-btn { max-width: none; width: auto; padding: 0.2rem 0.45rem 0.2rem 0.22rem; gap: 0.25rem; }

    body.nav-top .top-chrome.top-utility-compact .top-utility-scroll { gap: 0.35rem; justify-content: flex-start; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-presence { margin-right: auto; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .top-utility-btn-label,
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .top-utility-label-full,
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .top-utility-label-short,
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .d-lg-inline,
    body.nav-top .top-chrome.top-utility-compact .top-utility-search-label,
    body.nav-top .top-chrome.top-utility-compact .top-utility-search-kbd,
    body.nav-top .top-chrome.top-utility-compact .top-utility-profile-name { display: none !important; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn,
    body.nav-top .top-chrome.top-utility-compact .top-utility-search-btn { flex: 0 0 auto; width: 2.15rem; min-width: 2.15rem; max-width: 2.15rem; margin-right: 0; padding: 0; justify-content: center; overflow: visible; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .material-icons,
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .material-symbols-outlined { font-size: 1.25rem; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn.dropdown-toggle { width: auto; min-width: 2.85rem; max-width: none; padding: 0 0.42rem; gap: 0.16rem; overflow: visible; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn.dropdown-toggle::after { flex-shrink: 0; margin-left: 0.05rem; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-profile-btn { max-width: none; width: auto; padding: 0.2rem 0.45rem 0.2rem 0.22rem; gap: 0.25rem; }
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn .count,
    body.nav-top .top-chrome.top-utility-compact .top-utility-action-btn.count-btn .count {
        position: absolute !important;
        top: -0.22rem !important;
        right: -0.22rem !important;
        inset-block-start: -0.22rem !important;
        inset-inline-end: -0.22rem !important;
        inline-size: auto !important;
        block-size: 1.05rem !important;
        min-width: 1.05rem;
        height: 1.05rem;
        padding: 0 0.24rem;
        line-height: 1;
        margin-left: 0 !important;
        border: 1.5px solid var(--bs-primary, #25274d);
        z-index: 3;
    }
    @media only screen and (max-width: 1023px) {
        body.nav-top .top-utility-more { display: block !important; }
        body.nav-top .top-utility-scroll { overflow: visible !important; }
        body.nav-top .top-utility-more-panel { position: fixed !important; top: 3.35rem !important; right: 0.5rem !important; left: auto !important; }
    }
    @media only screen and (min-width: 768px) and (max-width: 1023px) {
        body.nav-top #top-chrome-mode-toggle,
        body.nav-top .top-utility-phone-overflow { display: none !important; }
        body.nav-top .top-utility-scroll { justify-content: flex-start !important; }
        body.nav-top .top-utility-presence { display: inline-flex !important; margin-right: auto; flex-shrink: 0; }
        body.nav-top .staff-header-status-pill--utility { font-size: 0.72rem; padding: 0 0.55rem; }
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
        body.nav-top .top-utility-bar { display: flex !important; align-items: center; padding: 0.38rem 0.45rem !important; gap: 0.25rem; }
        body.nav-top .top-utility-phone-overflow,
        body.nav-top .top-utility-brand-text { display: none !important; }
        body.nav-top .top-utility-more { display: block !important; }
        body.nav-top .top-utility-brand-wrap { flex: 0 0 auto; min-width: 0; gap: 0.25rem; }
        body.nav-top .top-utility-brand-logo { max-width: 2.1rem; height: 1.2rem; object-fit: contain; }
        body.nav-top .top-utility-scroll { overflow: visible !important; flex: 1 1 auto; justify-content: flex-start !important; gap: 0.25rem; min-width: 0; }
        body.nav-top .top-utility-presence { display: inline-flex !important; margin-right: auto; flex-shrink: 0; min-width: 0; }
        body.nav-top .staff-header-status-pill--utility { height: 2rem; font-size: 0.7rem; padding: 0 0.45rem; gap: 0.25rem !important; max-width: 100%; }
        body.nav-top .staff-header-status-pill--utility #staff-header-presence-label { display: inline !important; }
        body.nav-top .staff-presence-menu { max-width: calc(100vw - 1rem); }
        body.nav-top .workspace-switch-btn { padding: 0 0.4rem; height: 2rem; font-size: 0.75rem; gap: 0.22rem; }
        body.nav-top .workspace-switch-btn > span:not(.workspace-switch-dot) { display: none !important; }
        body.nav-top .top-utility-search-label,
        body.nav-top .top-utility-action-btn .d-lg-inline,
        body.nav-top .top-utility-profile-name { display: none !important; }
        body.nav-top .top-utility-action-btn,
        body.nav-top .top-utility-search-btn { width: 2rem; min-width: 2rem; max-width: 2rem; height: 2rem; padding: 0; justify-content: center; }
        body.nav-top .top-utility-profile-btn { width: 2rem; max-width: 2rem; height: 2rem; padding: 0; justify-content: center; }
        body.nav-top .top-utility-more-panel { position: fixed !important; top: 3.35rem !important; right: 0.5rem !important; left: auto !important; }
    }
    @media only screen and (max-width: 479px) {
        body.nav-top .top-utility-bar { padding: 0.35rem 0.35rem !important; gap: 0.2rem; }
        body.nav-top .top-utility-brand-wrap { gap: 0.2rem; }
        body.nav-top #top-nav-mobile-toggle.top-nav-mobile-toggle { width: 1.85rem; height: 1.85rem; }
        body.nav-top .top-utility-brand-logo { max-width: 1.55rem; height: 1.1rem; }
        body.nav-top .workspace-switch-btn { height: 1.85rem; padding: 0 0.32rem; gap: 0.16rem; }
        body.nav-top .top-utility-scroll { gap: 0.2rem; }
        body.nav-top .staff-header-status-pill--utility { height: 1.85rem; font-size: 0.66rem; padding: 0 0.35rem; gap: 0.18rem !important; }
        body.nav-top .staff-header-status-pill--utility .staff-presence-timer-sep { display: none !important; }
        body.nav-top .staff-header-status-pill--utility::after { margin-inline-start: 0.1rem; }
        body.nav-top .top-utility-action-btn,
        body.nav-top .top-utility-search-btn,
        body.nav-top .top-utility-profile-btn { width: 1.85rem; min-width: 1.85rem; max-width: 1.85rem; height: 1.85rem; }
        body.nav-top .top-utility-profile-avatar { width: 1.45rem; height: 1.45rem; }
    }
    @media only screen and (max-width: 359px) {
        body.nav-top .staff-header-status-pill--utility #staff-header-presence-label { display: none !important; }
    }
    @media only screen and (max-width: 767px) {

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
    var FIT_CLASSES = ['top-utility-short', 'top-utility-tight', 'top-utility-compact'];
    var FIT_TIERS = [
        [],
        ['top-utility-short'],
        ['top-utility-short', 'top-utility-tight'],
        ['top-utility-compact']
    ];

    function setTier(chrome, classes) {
        FIT_CLASSES.forEach(function (cls) {
            chrome.classList.toggle(cls, classes.indexOf(cls) !== -1);
        });
    }

    function itemsOverflow(scroll) {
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
        var chrome = document.querySelector('.top-chrome');
        var scroll = chrome ? chrome.querySelector('.top-utility-scroll') : null;
        if (!chrome || !scroll) {
            return;
        }
        if (window.innerWidth < 992) {
            setTier(chrome, ['top-utility-compact']);
            return;
        }
        for (var i = 0; i < FIT_TIERS.length; i++) {
            var tier = FIT_TIERS[i];
            setTier(chrome, tier);
            if (i === FIT_TIERS.length - 1 || !itemsOverflow(scroll)) {
                return;
            }
        }
    }

    window.pkSyncUtilityLabelFit = syncUtilityLabelFit;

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

    function observeChrome() {
        var chrome = document.querySelector('.top-chrome');
        var bar = chrome ? chrome.querySelector('.top-utility-bar') : null;
        var scroll = chrome ? chrome.querySelector('.top-utility-scroll') : null;
        if (bar && bar.dataset.utilityFitObserved !== '1' && typeof ResizeObserver === 'function') {
            bar.dataset.utilityFitObserved = '1';
            new ResizeObserver(scheduleUtilityLabelFit).observe(bar);
        }
        if (scroll && scroll.dataset.utilityFitObserved !== '1' && typeof MutationObserver === 'function') {
            scroll.dataset.utilityFitObserved = '1';
            new MutationObserver(function (mutations) {
                var needsSync = false;
                for (var i = 0; i < mutations.length; i++) {
                    var target = mutations[i].target;
                    var el = target && target.nodeType === 1 ? target : (target ? target.parentElement : null);
                    if (el && el.closest && el.closest('.js-presence-live-timer, .js-presence-live-summary, [data-presence-breakdown]')) {
                        continue;
                    }
                    needsSync = true;
                    break;
                }
                if (needsSync) {
                    scheduleUtilityLabelFit();
                }
            }).observe(scroll, {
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
        observeChrome();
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
