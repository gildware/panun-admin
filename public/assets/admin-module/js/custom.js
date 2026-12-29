"use strict";

(function ($) {
    function initAdminNavMenuGroups() {
        var $nav = $(".aside .aside-body > ul.nav").first();
        if (!$nav.length || $nav.data("menu-groups-initialized")) {
            return;
        }

        var groups = [];
        $nav.children("li.nav-category").each(function () {
            var $category = $(this);
            var $items = $category.nextUntil("li.nav-category");
            if (!$items.length) {
                return;
            }
            groups.push({ category: $category, items: $items });
        });

        groups.forEach(function (group) {
            var $group = $('<li class="nav-menu-group"></li>');
            var $toggle = $(
                '<button type="button" class="nav-menu-group-toggle nav-category"></button>'
            );
            var $label = $('<span class="nav-menu-group-label"></span>');
            var $icon = $(
                '<span class="material-icons nav-menu-group-icon" aria-hidden="true">expand_more</span>'
            );

            $label.append(group.category.contents());
            $toggle.append($label).append($icon);

            if (group.category.attr("title")) {
                $toggle.attr("title", group.category.attr("title"));
            }

            var $itemsWrap = $('<ul class="nav nav-menu-group-items"></ul>');
            $itemsWrap.append(group.items);

            $group.append($toggle).append($itemsWrap);
            group.category.replaceWith($group);
        });

        $nav.data("menu-groups-initialized", true);

        $nav.on("click", ".nav-menu-group-toggle", function (event) {
            event.preventDefault();
            var body = $("body");
            if (
                body.hasClass("aside-folded") &&
                !body.hasClass("open-aside-folded")
            ) {
                return;
            }

            var $group = $(this).closest(".nav-menu-group");
            var $items = $group.children(".nav-menu-group-items");
            var willOpen = !$group.hasClass("is-open");

            $(".aside .aside-body .nav-menu-group")
                .not($group)
                .removeClass("is-open")
                .children(".nav-menu-group-items")
                .stop(true, true)
                .slideUp(200);

            $group.toggleClass("is-open", willOpen);
            if (willOpen) {
                $items.stop(true, true).slideDown(200);
            } else {
                $items.stop(true, true).slideUp(200);
            }
        });
    }

    function syncAdminNavMenuGroupActiveState() {
        $(".aside .aside-body .nav-menu-group").each(function () {
            var $group = $(this);
            $group.toggleClass(
                "is-active",
                $group.find(".active-menu").length > 0
            );
        });
    }

    function openAdminNavMenuGroupsWithActive() {
        $(".aside .aside-body .nav-menu-group").each(function () {
            var $group = $(this);
            var $items = $group.children(".nav-menu-group-items");
            if ($group.find(".active-menu").length) {
                $group.addClass("is-open");
                $items.show();
            } else {
                $group.removeClass("is-open");
                $items.hide();
            }
        });
        syncAdminNavMenuGroupActiveState();
    }

    window.initAdminNavMenuGroups = initAdminNavMenuGroups;
    window.openAdminNavMenuGroupsWithActive = openAdminNavMenuGroupsWithActive;

    var ADMIN_MULTI_SELECT_SELECTORS = [
        ".js-select-multi",
        ".category-select",
        ".subcategory-select",
        ".zone-select",
        ".assignee-select",
        ".zone__select",
        ".category__select",
        ".sub-category__select",
        ".service__select",
        ".provider__select",
        ".staff__select",
        ".booking-status__select",
        ".customer__select",
        ".select-zone",
        ".select-user",
        ".select-users",
        ".service-select",
        ".subscribed-services-category-filter",
    ].join(", ");

    function shouldSkipAdminSelect2Init(el) {
        var $el = $(el);

        if (
            $el.hasClass("zone-tree-select") ||
            $el.hasClass("js-select-manual") ||
            $el.hasClass("lead-area-select") ||
            $el.hasClass("lead-temperature-select") ||
            $el.hasClass("people-att-select") ||
            el.hasAttribute("data-date-month") ||
            el.hasAttribute("data-date-year") ||
            el.hasAttribute("data-admin-native-select")
        ) {
            return true;
        }

        return !!$el.closest(
            ".daterangepicker, .dataTables_length, .dataTables_filter, .swal2-container, template, .admin-ui-compact"
        ).length;
    }

    function adminSelect2OptionsFromElement($el) {
        var options = { width: "100%", minimumResultsForSearch: 0 };
        var placeholder = $el.data("placeholder");

        if (placeholder) {
            options.placeholder = placeholder;
        }

        var dropdownParent =
            $el.data("dropdownParent") || $el.data("dropdown-parent");
        if (dropdownParent) {
            options.dropdownParent = $(dropdownParent);
        } else {
            var $modal = $el.closest(".modal");
            var $offcanvas = $el.closest(".offcanvas");

            if ($modal.length) {
                options.dropdownParent = $modal;
            } else if ($offcanvas.length) {
                options.dropdownParent = $offcanvas;
            }
        }

        var $leadDrawer = $el.closest("#leadFilterDrawer");
        if ($leadDrawer.length) {
            if (!options.placeholder && $leadDrawer.data("selectPlaceholder")) {
                options.placeholder = $leadDrawer.data("selectPlaceholder");
            }
            if (!options.dropdownParent) {
                options.dropdownParent = $leadDrawer;
            }
        }

        if ($el.data("allowClear")) {
            options.allowClear = true;
        }

        if ($el.hasClass("subscribed-services-category-filter")) {
            options.allowClear = true;
            options.closeOnSelect = false;
        }

        return options;
    }

    function repairAdminSelect2Container($el) {
        var inst = $el.data("select2");
        if (!inst) {
            return;
        }

        var expected = adminSelect2OptionsFromElement($el).dropdownParent;
        if (!expected || !expected.length) {
            return;
        }

        var current = inst.$dropdownParent;
        if (current && current.length && current[0] === expected[0]) {
            return;
        }

        var previous = (inst.options && inst.options.options) || {};
        var next = $.extend({}, previous, {
            dropdownParent: expected,
            minimumResultsForSearch: 0,
            width: previous.width || "100%",
        });

        $el.select2("destroy");
        $el.select2(next);
    }

    function bootAdminSelect2($el, options) {
        options = options || {};
        var force = !!options.force;

        if (!force && $el.hasClass("select2-hidden-accessible") && $el.data("select2")) {
            repairAdminSelect2Container($el);
            return;
        }

        if ($el.data("select2")) {
            $el.select2("destroy");
        } else if ($el.hasClass("select2-hidden-accessible")) {
            $el.next(".select2-container").remove();
            $el.removeClass("select2-hidden-accessible").removeAttr("data-select2-id aria-hidden tabindex");
        }

        if ($el.prop("multiple")) {
            $el.addClass("js-select-multi");
        }
        $el.addClass("js-select");
        if ($el.attr("size") && parseInt($el.attr("size"), 10) > 1) {
            $el.removeAttr("size");
        }

        $el.select2(adminSelect2OptionsFromElement($el));
    }

    function applyAdminSelect2Defaults() {
        if ($.fn.select2 && $.fn.select2.defaults) {
            $.fn.select2.defaults.set("minimumResultsForSearch", 0);
            $.fn.select2.defaults.set("width", "100%");
        }
    }

    window.initAdminPageSelect2 = function (root, options) {
        options = options || {};

        if (!$.fn.select2) {
            return;
        }

        applyAdminSelect2Defaults();

        var $root = root ? $(root) : $(document);
        var includeSingle = options.includeSingle !== false;
        var includeRemaining = !!options.includeRemaining;
        var $scope = $root.is("select") ? $root : $root.find("select");

        if (includeSingle) {
            $scope.filter(".js-select").each(function () {
                if (shouldSkipAdminSelect2Init(this)) {
                    return;
                }

                bootAdminSelect2($(this), options);
            });
        }

        $root
            .find(ADMIN_MULTI_SELECT_SELECTORS)
            .filter("select[multiple]")
            .each(function () {
                if (shouldSkipAdminSelect2Init(this)) {
                    return;
                }

                bootAdminSelect2($(this), options);
            });

        $scope.filter(".js-select[multiple]").each(function () {
            if (shouldSkipAdminSelect2Init(this)) {
                return;
            }

            bootAdminSelect2($(this), options);
        });

        if (includeRemaining) {
            $scope.each(function () {
                if (shouldSkipAdminSelect2Init(this)) {
                    return;
                }

                if ($(this).hasClass("select2-hidden-accessible")) {
                    repairAdminSelect2Container($(this));
                    return;
                }

                bootAdminSelect2($(this), options);
            });
        }

        if (typeof window.initAdminCompactPickers === "function") {
            window.initAdminCompactPickers(root || document);
        }
    };

    $(document).ready(function () {
        initAdminNavMenuGroups();
        applyAdminSelect2Defaults();
    });

    $(window).on("load", function () {
        openAdminNavMenuGroupsWithActive();
        initAdminPageSelect2(document, { includeRemaining: true });
    });

    document.addEventListener("admin:page-loaded", function (event) {
        var root = event.detail && event.detail.root ? event.detail.root : document;
        window.setTimeout(function () {
            if (typeof window.initAdminPageSelect2 === "function") {
                window.initAdminPageSelect2(root, { includeRemaining: true });
            }
        }, 40);
    });
})(jQuery);
