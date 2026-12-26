@if(auth()->check() && \Modules\AdminModule\Services\Assistant\AdminAssistantAccess::canUse())
    @php
        $assistName = trim((string) (auth()->user()->first_name ?? ''));
    @endphp
    <link rel="stylesheet" href="{{ asset('assets/admin-module/css/admin-ai-assistant.css') }}?v={{ @filemtime(public_path('assets/admin-module/css/admin-ai-assistant.css')) ?: time() }}">
    <div id="ai-assist"
         data-user-name="{{ $assistName }}"
         data-messages="{{ route('admin.assistant.messages') }}"
         data-chat="{{ route('admin.assistant.chat') }}"
         data-reset="{{ route('admin.assistant.reset') }}"
         data-findings="{{ route('admin.assistant.findings') }}"
         data-find="{{ route('admin.assistant.find') }}"
         data-context="{{ route('admin.assistant.context') }}"
         data-snooze="{{ route('admin.ai-manager.findings.snooze', ['finding' => '__ID__']) }}"
         data-dismiss="{{ route('admin.ai-manager.findings.dismiss', ['finding' => '__ID__']) }}">
        <div class="ai-assist-hello" id="ai-assist-hello" hidden>
            <button type="button" class="ai-assist-hello-close" id="ai-assist-hello-close" aria-label="Dismiss greeting">×</button>
            <strong>Hi{{ $assistName !== '' ? ' '.$assistName : '' }}!</strong>
            <span>Ask where to go. I'll take you there.</span>
        </div>
        <button type="button" class="ai-assist-fab" id="ai-assist-fab" title="Panun Bot (Ctrl+J)" aria-label="Open Panun Bot">
            <span class="ai-bot ai-bot-full" aria-hidden="true">
                <span class="ai-bot-antenna"><span class="ai-bot-orb"></span></span>
                <span class="ai-bot-head">
                    <span class="ai-bot-ear is-left"></span>
                    <span class="ai-bot-ear is-right"></span>
                    <span class="ai-bot-face">
                        <span class="ai-bot-eye is-left"></span>
                        <span class="ai-bot-eye is-right"></span>
                        <span class="ai-bot-mouth"></span>
                    </span>
                </span>
                <span class="ai-bot-neck"></span>
                <span class="ai-bot-torso"><span class="ai-bot-chest"></span></span>
                <span class="ai-bot-arm is-left"></span>
                <span class="ai-bot-arm is-right"></span>
                <span class="ai-bot-leg is-left"></span>
                <span class="ai-bot-leg is-right"></span>
            </span>
            <span class="ai-assist-badge" id="ai-assist-badge">0</span>
        </button>
        <section class="ai-assist-panel is-chat" id="ai-assist-panel" aria-label="Panun Bot">
            <div class="ai-assist-head">
                <div class="ai-assist-title">
                    <span class="ai-bot ai-bot-full ai-bot-sm" id="ai-assist-head-bot" aria-hidden="true">
                        <span class="ai-bot-antenna"><span class="ai-bot-orb"></span></span>
                        <span class="ai-bot-head">
                            <span class="ai-bot-ear is-left"></span>
                            <span class="ai-bot-ear is-right"></span>
                            <span class="ai-bot-face">
                                <span class="ai-bot-eye is-left"></span>
                                <span class="ai-bot-eye is-right"></span>
                                <span class="ai-bot-mouth"></span>
                            </span>
                        </span>
                        <span class="ai-bot-neck"></span>
                        <span class="ai-bot-torso"><span class="ai-bot-chest"></span></span>
                        <span class="ai-bot-arm is-left"></span>
                        <span class="ai-bot-arm is-right"></span>
                        <span class="ai-bot-leg is-left"></span>
                        <span class="ai-bot-leg is-right"></span>
                    </span>
                    <div>
                        <b>Panun Bot</b>
                        <small id="ai-assist-mood">Ready to help</small>
                    </div>
                    <button type="button" id="ai-assist-close" aria-label="Close assistant">
                        <span class="material-icons">close</span>
                    </button>
                </div>
                <div class="ai-assist-context" id="ai-assist-context">Admin page</div>
                <div class="ai-assist-tabs">
                    <button type="button" class="is-on" data-assist-tab="chat">Chat</button>
                    <button type="button" data-assist-tab="issues">My Issues</button>
                    <button type="button" data-assist-tab="steps">Next Steps</button>
                    <button type="button" data-assist-tab="find">Find</button>
                </div>
            </div>
            <div class="ai-assist-body">
                <div class="ai-assist-pane is-on" data-assist-pane="chat">
                    <div class="ai-assist-toolbar">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="ai-assist-reset">New chat</button>
                    </div>
                    <div id="ai-assist-thread"></div>
                </div>
                <div class="ai-assist-pane" data-assist-pane="issues" id="ai-assist-issues"></div>
                <div class="ai-assist-pane" data-assist-pane="steps" id="ai-assist-steps"></div>
                <div class="ai-assist-pane ai-assist-find" data-assist-pane="find">
                    <input type="search" id="ai-assist-find" placeholder="Find a page in any workspace you can open" autocomplete="off">
                    <div id="ai-assist-hits"></div>
                </div>
            </div>
            <div class="ai-assist-foot">
                <textarea id="ai-assist-input" rows="1" placeholder="Ask where to go, like leads or bookings"></textarea>
                <button type="button" class="btn btn-primary" id="ai-assist-send">Send</button>
            </div>
        </section>
        <div class="ai-assist-guide" id="ai-assist-guide" hidden>
            <div class="ai-assist-guide-cursor" id="ai-assist-guide-cursor" aria-hidden="true">
                <span class="ai-assist-guide-arrow"></span>
            </div>
            <div class="ai-assist-guide-label" id="ai-assist-guide-label">This way</div>
        </div>
    </div>
    <script src="{{ asset('assets/admin-module/js/admin-ai-assistant.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/admin-ai-assistant.js')) ?: time() }}"></script>
@endif
