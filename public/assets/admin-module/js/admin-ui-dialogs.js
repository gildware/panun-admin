"use strict";

(function () {
    var pending = null;

    function modalEl() {
        return document.getElementById("adminUiDialogModal");
    }

    function setOpen(open) {
        var el = modalEl();
        if (!el) {
            return;
        }
        if (window.bootstrap && bootstrap.Modal) {
            var instance = bootstrap.Modal.getOrCreateInstance(el, { backdrop: "static", keyboard: true });
            if (open) {
                instance.show();
            } else {
                instance.hide();
            }
            return;
        }
        el.classList.toggle("show", open);
        el.style.display = open ? "block" : "none";
    }

    function finish(result) {
        var current = pending;
        pending = null;
        setOpen(false);
        if (current && typeof current.resolve === "function") {
            current.resolve(result);
        }
    }

    function openDialog(options) {
        options = options || {};
        var el = modalEl();
        if (!el) {
            if (options.mode === "alert") {
                return Promise.resolve(true);
            }
            return Promise.resolve(options.mode === "prompt" ? null : false);
        }

        if (pending) {
            finish(pending.mode === "prompt" ? null : false);
        }

        var title = document.getElementById("adminUiDialogTitle");
        var message = document.getElementById("adminUiDialogMessage");
        var promptWrap = document.getElementById("adminUiDialogPromptWrap");
        var promptInput = document.getElementById("adminUiDialogPromptInput");
        var cancelButtons = el.querySelectorAll("[data-admin-ui-dialog-cancel]");
        var okButton = el.querySelector("[data-admin-ui-dialog-ok]");

        if (title) {
            title.textContent = options.title || (options.mode === "alert" ? "Notice" : "Please confirm");
        }
        if (message) {
            message.textContent = options.message || "";
        }
        if (promptWrap && promptInput) {
            var isPrompt = options.mode === "prompt";
            promptWrap.classList.toggle("d-none", !isPrompt);
            promptInput.value = options.defaultValue || "";
        }
        cancelButtons.forEach(function (btn) {
            btn.classList.toggle("d-none", options.mode === "alert");
        });
        if (okButton) {
            okButton.textContent = options.okText || (options.mode === "alert" ? "OK" : "Yes");
            okButton.classList.toggle("btn--danger", !!options.danger);
            okButton.classList.toggle("btn--primary", !options.danger);
        }

        return new Promise(function (resolve) {
            pending = { resolve: resolve, mode: options.mode || "confirm" };
            setOpen(true);
            window.setTimeout(function () {
                if (options.mode === "prompt" && promptInput) {
                    promptInput.focus();
                    promptInput.select();
                } else if (okButton) {
                    okButton.focus();
                }
            }, 150);
        });
    }

    function bind() {
        var el = modalEl();
        if (!el || el.dataset.bound === "1") {
            return;
        }
        el.dataset.bound = "1";
        el.addEventListener("click", function (event) {
            if (event.target.closest("[data-admin-ui-dialog-cancel]")) {
                finish(pending && pending.mode === "prompt" ? null : false);
            }
            if (event.target.closest("[data-admin-ui-dialog-ok]")) {
                if (pending && pending.mode === "prompt") {
                    var input = document.getElementById("adminUiDialogPromptInput");
                    finish(input ? input.value : "");
                    return;
                }
                finish(true);
            }
        });
        el.addEventListener("keydown", function (event) {
            if (event.key === "Enter" && pending && pending.mode === "prompt") {
                event.preventDefault();
                var input = document.getElementById("adminUiDialogPromptInput");
                finish(input ? input.value : "");
            }
        });
        el.addEventListener("hidden.bs.modal", function () {
            if (pending) {
                finish(pending.mode === "prompt" ? null : false);
            }
        });
    }

    window.adminAlert = function (message, title) {
        return openDialog({ mode: "alert", message: String(message || ""), title: title || "Notice" });
    };
    window.adminConfirm = function (message, options) {
        options = options || {};
        return openDialog({
            mode: "confirm",
            message: String(message || ""),
            title: options.title || "Please confirm",
            okText: options.okText || "Yes",
            danger: !!options.danger,
        });
    };
    window.adminPrompt = function (message, defaultValue, title) {
        return openDialog({
            mode: "prompt",
            message: String(message || ""),
            defaultValue: defaultValue == null ? "" : String(defaultValue),
            title: title || "Enter a value",
            okText: "Save",
        });
    };

    document.addEventListener("submit", function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.adminUiConfirmed === "1") {
            return;
        }
        var message = form.getAttribute("data-confirm-message");
        if (!message && form.classList.contains("js-admin-confirm")) {
            message = form.getAttribute("data-confirm") || "Are you sure?";
        }
        if (!message) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        window.adminConfirm(message, { danger: true }).then(function (ok) {
            if (!ok) {
                return;
            }
            form.dataset.adminUiConfirmed = "1";
            if (typeof form.requestSubmit === "function") {
                form.requestSubmit();
            } else {
                form.submit();
            }
            window.setTimeout(function () {
                delete form.dataset.adminUiConfirmed;
            }, 0);
        });
    }, true);

    document.addEventListener("click", function (event) {
        var trigger = event.target.closest("[data-confirm-message][data-confirm-click], .js-admin-confirm-click");
        if (!trigger) {
            return;
        }
        if (trigger.dataset.adminUiConfirmed === "1") {
            delete trigger.dataset.adminUiConfirmed;
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        var message = trigger.getAttribute("data-confirm-message") || "Are you sure?";
        window.adminConfirm(message, { danger: true }).then(function (ok) {
            if (!ok) {
                return;
            }
            trigger.dataset.adminUiConfirmed = "1";
            trigger.click();
        });
    }, true);

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", bind);
    } else {
        bind();
    }

    document.addEventListener("admin:page-loaded", function () {
        if (pending) {
            finish(pending.mode === "prompt" ? null : false);
        } else {
            setOpen(false);
        }
    });
})();
