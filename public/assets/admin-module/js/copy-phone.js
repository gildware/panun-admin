(function () {
    if (window.__pkCopyPhoneBound) {
        return;
    }
    window.__pkCopyPhoneBound = true;

    var style = document.createElement('style');
    style.textContent =
        '.pk-copy-phone-btn{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;' +
        'padding:0;margin-inline-start:4px;border:0;border-radius:4px;background:transparent;color:#6c757d;' +
        'cursor:pointer;vertical-align:middle;line-height:1;flex-shrink:0}' +
        '.pk-copy-phone-btn:hover,.pk-copy-phone-btn:focus-visible{background:rgba(13,110,253,.1);color:#0d6efd}' +
        '.pk-copy-phone-btn .material-icons{font-size:15px;line-height:1}' +
        '.pk-copy-phone-btn.is-copied{color:#198754}';
    document.head.appendChild(style);

    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        document.body.removeChild(ta);
        return ok;
    }

    function markCopied(btn) {
        var icon = btn.querySelector('.material-icons');
        btn.classList.add('is-copied');
        if (icon) {
            icon.textContent = 'check';
        }
        clearTimeout(btn.__pkCopyTimer);
        btn.__pkCopyTimer = setTimeout(function () {
            btn.classList.remove('is-copied');
            if (icon) {
                icon.textContent = 'content_copy';
            }
        }, 1500);
        if (window.toastr) {
            toastr.success(btn.getAttribute('data-copied-label') || 'Copied');
        }
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('.pk-copy-phone-btn[data-copy-phone]');
        if (!btn) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();

        var text = (btn.getAttribute('data-copy-phone') || '').trim();
        if (!text) {
            return;
        }

        if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                markCopied(btn);
            }).catch(function () {
                if (fallbackCopy(text)) {
                    markCopied(btn);
                }
            });
        } else if (fallbackCopy(text)) {
            markCopied(btn);
        }
    }, true);
})();
