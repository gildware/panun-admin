(function () {
    if (window.top !== window.self) {
        return;
    }

    var pendingUrl = document.body.getAttribute('data-callback-lock-pending');
    if (!pendingUrl) {
        return;
    }

    var openKey = null;
    var loading = false;

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function wrapupBlocking() {
        return Boolean(document.getElementById('call-wrapup-modal'))
            || document.body.classList.contains('call-wrapup-open');
    }

    function root() {
        return document.getElementById('callback-lock-modal-root');
    }

    function hideModal() {
        var modalEl = document.getElementById('callback-lock-modal');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            var instance = bootstrap.Modal.getInstance(modalEl);
            if (instance) {
                instance.hide();
            }
        }
        document.body.classList.remove('callback-lock-open', 'call-wrapup-lock');
        var host = root();
        if (host) {
            host.innerHTML = '';
        }
        openKey = null;
    }

    function ensureVisible() {
        var modalEl = document.getElementById('callback-lock-modal');
        if (!openKey || !modalEl || wrapupBlocking()) {
            return;
        }
        document.body.classList.add('callback-lock-open', 'call-wrapup-lock');
        if (window.bootstrap && bootstrap.Modal && !modalEl.classList.contains('show')) {
            bootstrap.Modal.getOrCreateInstance(modalEl, { backdrop: 'static', keyboard: false }).show();
        }
    }

    function bindModal() {
        var modalEl = document.getElementById('callback-lock-modal');
        if (!modalEl) {
            return;
        }

        document.body.classList.add('callback-lock-open', 'call-wrapup-lock');
        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl, { backdrop: 'static', keyboard: false }).show();
        }
        if (modalEl.dataset.lockKeepOpen !== '1') {
            modalEl.dataset.lockKeepOpen = '1';
            modalEl.addEventListener('hidden.bs.modal', function () {
                window.setTimeout(ensureVisible, 0);
            });
        }

        var form = modalEl.querySelector('form');
        if (form) {
            var sync = function () {
                var channel = (form.querySelector('[name="channel"]:checked') || {}).value || 'phone';
                var phoneResult = form.querySelector('[data-callback-phone-result]');
                if (phoneResult) {
                    phoneResult.hidden = channel !== 'phone';
                }
                var picked = (form.querySelector('[name="phone_result"]:checked') || {}).value || 'picked';
                var needsRecording = channel === 'phone' && picked !== 'not_picked';
                form.querySelectorAll('[data-callback-file]').forEach(function (block) {
                    var active = block.getAttribute('data-callback-file') === channel;
                    block.hidden = !active;
                    block.querySelectorAll('input').forEach(function (input) {
                        input.disabled = !active;
                        if (input.name === 'recording') {
                            input.required = active && needsRecording;
                        }
                        if (input.name === 'screenshot') {
                            input.required = active;
                        }
                    });
                });
            };
            form.querySelectorAll('[name="phone_result"]').forEach(function (input) {
                input.addEventListener('change', sync);
            });
            form.querySelectorAll('[name="channel"]').forEach(function (input) {
                input.addEventListener('change', sync);
            });
            sync();
        }

        var snoozeBtn = modalEl.querySelector('[data-callback-lock-snooze]');
        if (snoozeBtn) {
            snoozeBtn.addEventListener('click', function () {
                fetch(snoozeBtn.getAttribute('data-callback-lock-snooze'), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken()
                    },
                    credentials: 'same-origin'
                }).then(function (response) {
                    return response.json();
                }).then(function (data) {
                    if (data && data.ok) {
                        hideModal();
                    }
                }).catch(function () {});
            });
        }
    }

    function loadModal(url, key) {
        if (loading) {
            return;
        }
        if (openKey && openKey === key && document.getElementById('callback-lock-modal')) {
            ensureVisible();
            return;
        }
        loading = true;
        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.ok ? response.text() : '';
        }).then(function (html) {
            loading = false;
            if (!html) {
                return;
            }
            var host = root();
            if (!host) {
                return;
            }
            host.innerHTML = html;
            openKey = key;
            bindModal();
        }).catch(function () {
            loading = false;
        });
    }

    function check() {
        if (wrapupBlocking()) {
            return;
        }
        fetch(pendingUrl, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.ok ? response.json() : null;
        }).then(function (data) {
            if (!data) {
                return;
            }
            if (data.pending && data.modal_url) {
                if (openKey && openKey === data.key && document.getElementById('callback-lock-modal')) {
                    ensureVisible();
                    return;
                }
                loadModal(data.modal_url, data.key);
                return;
            }
            if (openKey) {
                hideModal();
            }
        }).catch(function () {});
    }

    document.addEventListener('show.bs.modal', function (event) {
        if (!openKey || !event.target || event.target.id === 'callback-lock-modal' || wrapupBlocking()) {
            return;
        }
        event.preventDefault();
        ensureVisible();
    });

    check();
    window.setInterval(check, 8000);
    document.addEventListener('turbo:load', check);
    window.addEventListener('call-wrapup:updated', check);
})();
