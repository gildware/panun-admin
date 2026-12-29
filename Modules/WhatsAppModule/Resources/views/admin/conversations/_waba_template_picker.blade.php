<div class="wa-tp-shell" id="wa-tp-shell" data-template-context-url="{{ route('admin.whatsapp.conversations.chat.template-context', ['channel' => request()->route('channel') ?? 'whatsapp']) }}">
    <select id="wa-waba-template-select" class="d-none js-select" aria-hidden="true" tabindex="-1">
        <option value="">{{ translate('whatsapp_session_window_select_template') }}</option>
    </select>

    <div class="wa-tp-head">
        <div class="wa-tp-title">
            <span class="material-icons" aria-hidden="true">chat</span>
            <strong>Meta WhatsApp template</strong>
            <span id="wa-tp-window-chip" class="wa-tp-chip is-closed">24h closed · Template only</span>
            <span id="wa-tp-collapsed-summary" class="wa-tp-collapsed-summary d-none"></span>
        </div>
        <div class="wa-tp-head-actions">
            <button type="button" id="wa-tp-collapse-btn" class="btn btn-sm btn-outline-secondary wa-tp-collapse-btn" aria-expanded="true" title="Hide template panel to view full chat messages">
                <span class="material-icons" aria-hidden="true">unfold_less</span>
                <span>Full chat</span>
            </button>
            <button type="button" id="wa-tp-back-to-text-btn" class="btn btn-sm btn-outline-secondary wa-tp-back-btn d-none">
                <span class="material-icons" aria-hidden="true">keyboard</span>
                <span>Back to free text</span>
            </button>
        </div>
    </div>

    <div id="wa-tp-body" class="wa-tp-body">
    <div id="wa-tp-selected" class="wa-tp-selected d-none">
        <div class="wa-tp-selected-info">
            <span class="material-icons" aria-hidden="true">description</span>
            <div class="wa-tp-selected-text">
                <strong id="wa-tp-selected-title"></strong>
                <span id="wa-tp-selected-meta"></span>
            </div>
        </div>
        <button type="button" id="wa-tp-change-btn" class="btn btn-sm btn-outline-secondary wa-tp-change-btn">
            <span class="material-icons" aria-hidden="true">swap_horiz</span>
            <span>Choose another</span>
        </button>
    </div>

    <div id="wa-tp-picker" class="wa-tp-picker">
        <div class="wa-tp-picker-head">
            <div class="wa-tp-search-wrap">
                <span class="material-icons" aria-hidden="true">search</span>
                <input type="search"
                       id="wa-tp-search"
                       class="form-control form-control-sm wa-tp-search"
                       placeholder="Search approved Meta templates by name or message text…"
                       autocomplete="off">
            </div>
            <div class="wa-tp-filters-row">
                <div class="wa-tp-filters" role="group" aria-label="Template group">
                    <button type="button" class="wa-tp-filter-pill is-active" data-wa-tp-filter="recommended">Recommended</button>
                    <button type="button" class="wa-tp-filter-pill" data-wa-tp-filter="customer">Customer</button>
                    <button type="button" class="wa-tp-filter-pill" data-wa-tp-filter="provider">Provider</button>
                    <button type="button" class="wa-tp-filter-pill" data-wa-tp-filter="all">All</button>
                </div>
                <button type="button" id="wa-tp-full-msg-btn" class="wa-tp-view-toggle" aria-pressed="false" title="Expand or collapse all template messages at once">
                    <span class="material-icons" aria-hidden="true">subject</span>
                    <span>Full all</span>
                </button>
            </div>
        </div>
        <div id="wa-tp-list" class="wa-tp-list" role="listbox" aria-label="Approved Meta WhatsApp templates">
            <div class="wa-tp-empty">Loading approved Meta templates…</div>
        </div>
    </div>

    <div id="wa-tp-ctx-bar" class="d-none"></div>
    <div id="wa-waba-template-params" class="wa-tp-vars row g-2 d-none"></div>

    <div id="wa-tp-preview-wrap" class="wa-tp-preview-wrap d-none">
        <div class="wa-tp-preview-head">
            <span class="wa-tp-preview-head-left">
                <span class="material-icons" aria-hidden="true">visibility</span>
                <span>Live WhatsApp preview <span id="wa-tp-preview-phone"></span></span>
            </span>
            <button type="button" id="wa-tp-preview-expand-btn" class="wa-tp-preview-expand-btn" aria-pressed="false">
                <span class="material-icons" aria-hidden="true">open_in_full</span>
                <span>Full preview</span>
            </button>
        </div>
        <div id="wa-tp-preview-bubble" class="wa-tp-preview-bubble"></div>
    </div>

    <div class="wa-tp-footer">
        <span id="wa-tp-status-note" class="wa-tp-status-note">Select a template to preview and send.</span>
        <button type="button" class="btn btn--primary wa-tp-send-btn" id="wa-waba-template-send-btn" disabled>
            <span class="material-icons" aria-hidden="true">send</span>
            <span>Send WhatsApp template</span>
        </button>
    </div>
    </div>
</div>
