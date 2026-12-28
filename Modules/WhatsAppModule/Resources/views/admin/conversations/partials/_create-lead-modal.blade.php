@once
@push('css_or_js')
<style>
    #waCreateLeadModal .modal-dialog {
        max-width: 880px;
        margin-block: 1rem;
        min-height: calc(100% - 2rem);
    }
    #waCreateLeadModal .modal-content {
        display: flex;
        flex-direction: column;
        max-height: calc(100vh - 2rem);
    }
    #waCreateLeadModal .modal-header {
        flex-shrink: 0;
        padding: 10px 16px;
    }
    #waCreateLeadModal .modal-title {
        font-size: 15px;
        font-weight: 600;
    }
    #waCreateLeadModal .modal-header .btn-close {
        box-sizing: border-box;
        width: 26px;
        height: 26px;
        min-width: 26px;
        padding: 0;
        margin: 0;
        margin-inline-start: auto;
        background-size: 10px;
    }
    #waCreateLeadModal .modal-body {
        position: relative;
        display: flex;
        flex-direction: column;
        min-height: 0;
        padding: 0;
        overflow: hidden;
        border-bottom-left-radius: inherit;
        border-bottom-right-radius: inherit;
    }
    #waCreateLeadModal iframe {
        display: block;
        width: 100%;
        height: 640px;
        min-height: 0;
        flex: 0 1 auto;
        border: 0;
    }
    #waCreateLeadModal .wa-create-lead-loading {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--bs-white, #fff);
    }
</style>
@endpush

<div class="modal fade" id="waCreateLeadModal" tabindex="-1" aria-labelledby="waCreateLeadModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="waCreateLeadModalLabel">{{ translate('Add_New_Lead') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body">
                <iframe id="waCreateLeadFrame" title="{{ translate('Add_New_Lead') }}" src="about:blank"></iframe>
                <div class="wa-create-lead-loading" id="waCreateLeadLoading">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">{{ translate('Loading') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('script')
<script>
(function () {
    var modalEl = document.getElementById('waCreateLeadModal');
    var frame = document.getElementById('waCreateLeadFrame');
    var loading = document.getElementById('waCreateLeadLoading');
    if (!modalEl || !frame || typeof bootstrap === 'undefined') return;

    var observer = null;
    function stopObserving() {
        if (observer) observer.disconnect();
        observer = null;
    }
    function modal() {
        return bootstrap.Modal.getOrCreateInstance(modalEl);
    }

    if (window.__waCreateLeadClick) {
        document.removeEventListener('click', window.__waCreateLeadClick);
    }
    window.__waCreateLeadClick = function (event) {
        var link = event.target.closest('[data-wa-create-lead]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
        event.preventDefault();
        var url = new URL(link.href, window.location.origin);
        url.searchParams.set('in_modal', '1');
        stopObserving();
        frame.style.height = '';
        loading.classList.remove('d-none');
        frame.src = url.href;
        modal().show();
    };
    document.addEventListener('click', window.__waCreateLeadClick);

    frame.addEventListener('load', function () {
        stopObserving();
        if (frame.getAttribute('src') === 'about:blank') return;
        var doc;
        try {
            doc = frame.contentDocument;
        } catch (e) {
            loading.classList.add('d-none');
            return;
        }
        if (!doc || !doc.body || doc.location.href === 'about:blank') return;
        if (doc.body.hasAttribute('data-lead-create-redirect')) return;
        if (!doc.body.hasAttribute('data-lead-create-embed')) {
            var path = doc.location.pathname || '';
            if (path.indexOf('/admin/lead/store') === -1 && path.indexOf('/admin/lead/create') !== 0) {
                window.location.href = doc.location.href;
                return;
            }
            loading.classList.add('d-none');
            return;
        }

        var content = doc.querySelector('.lead-create-embed');
        var fit = function () {
            var height = Math.ceil(content.getBoundingClientRect().height);
            if (height > 0) frame.style.height = Math.max(height + 2, 360) + 'px';
        };
        fit();
        if (window.ResizeObserver) {
            observer = new ResizeObserver(fit);
            observer.observe(content);
        }
        loading.classList.add('d-none');
        frame.focus();
    });

    if (window.__waCreateLeadMessage) {
        window.removeEventListener('message', window.__waCreateLeadMessage);
    }
    window.__waCreateLeadMessage = function (event) {
        if (event.origin !== window.location.origin || event.source !== frame.contentWindow) return;
        if (event.data && event.data.type === 'lead-create-close') modal().hide();
    };
    window.addEventListener('message', window.__waCreateLeadMessage);

    modalEl.addEventListener('hidden.bs.modal', function () {
        stopObserving();
        frame.src = 'about:blank';
    });
})();
</script>
@endpush
@endonce
