"use strict";

(function () {
    function optionLabel(option) {
        return (option && (option.label || option.textContent) || "").trim();
    }

    function closeAll(except) {
        document.querySelectorAll(".admin-ui-compact.is-open").forEach(function (wrap) {
            if (wrap !== except) {
                wrap.classList.remove("is-open");
                var menu = wrap.querySelector(".admin-ui-compact-menu");
                if (menu) {
                    menu.hidden = true;
                }
            }
        });
    }

    function syncButton(select, button) {
        var selected = select.options[select.selectedIndex];
        button.textContent = optionLabel(selected) || select.getAttribute("aria-label") || "Select";
        button.disabled = !!select.disabled;
    }

    function syncExisting(select) {
        var wrap = select && select.closest(".admin-ui-compact");
        var button = wrap && wrap.querySelector(".admin-ui-compact-btn");
        if (button) {
            syncButton(select, button);
        }
    }

    function upgrade(select) {
        if (select && (select.dataset.compactReady === "1" || select.closest(".admin-ui-compact"))) {
            syncExisting(select);
            return;
        }
        if (!select) {
            return;
        }
        select.dataset.compactReady = "1";

        var wrap = document.createElement("div");
        wrap.className = "admin-ui-compact";
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);

        var button = document.createElement("button");
        button.type = "button";
        button.className = "admin-ui-compact-btn";
        button.setAttribute("aria-haspopup", "listbox");
        wrap.appendChild(button);

        var menu = document.createElement("div");
        menu.className = "admin-ui-compact-menu";
        menu.hidden = true;
        wrap.appendChild(menu);

        var search = document.createElement("input");
        search.type = "search";
        search.className = "admin-ui-compact-search";
        search.placeholder = "Search";
        menu.appendChild(search);

        function render(filter) {
            menu.querySelectorAll(".admin-ui-compact-option").forEach(function (node) {
                node.remove();
            });
            var needle = (filter || "").trim().toLowerCase();
            Array.prototype.forEach.call(select.options, function (option, index) {
                var label = optionLabel(option);
                if (needle && label.toLowerCase().indexOf(needle) === -1) {
                    return;
                }
                var item = document.createElement("button");
                item.type = "button";
                item.className = "admin-ui-compact-option" + (option.selected ? " is-active" : "");
                item.textContent = label || " ";
                item.dataset.index = String(index);
                menu.appendChild(item);
            });
        }

        function open() {
            if (select.disabled) {
                return;
            }
            closeAll(wrap);
            wrap.classList.add("is-open");
            menu.hidden = false;
            render(search ? search.value : "");
            if (search) {
                search.focus();
            }
        }

        button.addEventListener("click", function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (wrap.classList.contains("is-open")) {
                closeAll();
            } else {
                open();
            }
        });

        menu.addEventListener("click", function (event) {
            var item = event.target.closest(".admin-ui-compact-option");
            if (!item) {
                return;
            }
            event.preventDefault();
            select.selectedIndex = Number(item.dataset.index);
            select.dispatchEvent(new Event("change", { bubbles: true }));
            syncButton(select, button);
            closeAll();
        });

        if (search) {
            search.addEventListener("input", function () {
                render(search.value);
            });
            search.addEventListener("click", function (event) {
                event.stopPropagation();
            });
        }

        select.addEventListener("change", function () {
            syncButton(select, button);
        });

        syncButton(select, button);
    }

    function scan(root) {
        (root || document).querySelectorAll(
            "select.lead-temperature-select, select.people-att-select, select[data-date-month], select[data-date-year]"
        ).forEach(upgrade);
    }

    document.addEventListener("click", function () {
        closeAll();
    });
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeAll();
        }
    });

    window.initAdminCompactPickers = scan;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", function () {
            scan(document);
        });
    } else {
        scan(document);
    }

    var observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            mutation.addedNodes.forEach(function (node) {
                if (!(node instanceof HTMLElement)) {
                    return;
                }
                if (node.matches && node.matches("option") && node.parentNode) {
                    var parentSelect = node.parentNode;
                    if (parentSelect.matches && parentSelect.matches("select")) {
                        scan(parentSelect.parentNode || document);
                        var wrap = parentSelect.closest(".admin-ui-compact");
                        var button = wrap && wrap.querySelector(".admin-ui-compact-btn");
                        if (button) {
                            var selected = parentSelect.options[parentSelect.selectedIndex];
                            button.textContent = optionLabel(selected) || parentSelect.getAttribute("aria-label") || "Select";
                        }
                    }
                    return;
                }
                if (node.matches && node.matches("select")) {
                    scan(node.parentNode || document);
                } else {
                    scan(node);
                }
            });
        });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
})();
