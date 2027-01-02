(function () {
    function groupFor(targetId) {
        return document.querySelector('[data-cannot-take-now][data-target="' + targetId + '"]');
    }

    function targetField(group) {
        if (!group) {
            return null;
        }
        var id = group.getAttribute('data-target') || '';
        return id ? document.getElementById(id) : null;
    }

    function selectFor(group) {
        return group ? group.querySelector('[data-cannot-take-select]') : null;
    }

    function selectedOption(select) {
        if (!select || !select.value) {
            return null;
        }
        return select.options[select.selectedIndex] || null;
    }

    function setDropdownRoom(group, on) {
        var scroller = group && (group.closest('.modal-body') || group.closest('.modal'));
        if (!scroller) {
            return;
        }
        scroller.classList.toggle('cannot-take-now-room', !!on);
    }

    function liftForm(group) {
        if (!group || group.hidden) {
            return;
        }
        setDropdownRoom(group, true);
        var field = targetField(group);
        var scroller = group.closest('.modal-body') || group.closest('.modal');
        var dropdownRoom = 260;
        if (scroller && scroller.scrollHeight > scroller.clientHeight + 4) {
            var groupRect = group.getBoundingClientRect();
            var fieldRect = field ? field.getBoundingClientRect() : groupRect;
            var scrollerRect = scroller.getBoundingClientRect();
            var visibleBottom = scrollerRect.bottom - 12;
            var neededBottom = Math.max(groupRect.bottom + dropdownRoom, fieldRect.bottom + 8);
            var overflow = neededBottom - visibleBottom;
            if (overflow > 8) {
                scroller.scrollTop += overflow;
            }
            groupRect = group.getBoundingClientRect();
            var topGap = groupRect.top - scrollerRect.top;
            if (topGap > 72) {
                scroller.scrollTop += topGap - 16;
            }
            return;
        }
        var pageRect = group.getBoundingClientRect();
        var pageNeeded = Math.max(pageRect.bottom + dropdownRoom, (field ? field.getBoundingClientRect().bottom : pageRect.bottom) + 8);
        if (pageNeeded > window.innerHeight - 12 || pageRect.top > 96) {
            group.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
    }

    function initSelect(group) {
        var select = selectFor(group);
        if (!select || !window.jQuery || !jQuery.fn.select2) {
            return;
        }
        var $select = jQuery(select);
        if ($select.hasClass('select2-hidden-accessible')) {
            return;
        }
        var options = {
            width: '100%',
            minimumResultsForSearch: 0,
            placeholder: select.getAttribute('data-placeholder') || '',
            allowClear: false,
        };
        var parent = select.getAttribute('data-dropdown-parent');
        if (parent) {
            options.dropdownParent = jQuery(parent);
        } else {
            var modal = select.closest('.modal');
            if (modal) {
                options.dropdownParent = jQuery(modal);
            }
        }
        $select.select2(options);
        $select.on('select2:open', function () {
            liftForm(group);
        });
        $select.on('change', function () {
            select.dispatchEvent(new Event('change', { bubbles: true }));
            var field = targetField(group);
            if (field) {
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    }

    function setVisible(targetId, visible) {
        var group = groupFor(targetId);
        if (!group) {
            return;
        }
        group.hidden = !visible;
        var select = selectFor(group);
        if (select) {
            select.disabled = !visible;
        }
        if (visible) {
            initSelect(group);
            setDropdownRoom(group, true);
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(function () {
                    liftForm(group);
                });
            });
            window.setTimeout(function () {
                liftForm(group);
            }, 60);
        } else {
            setDropdownRoom(group, false);
        }
        if (!visible && select && window.jQuery && jQuery(select).hasClass('select2-hidden-accessible')) {
            jQuery(select).val(null).trigger('change.select2');
            select.value = '';
        } else if (!visible && select) {
            select.value = '';
        }
    }

    function isReady(targetId) {
        var group = groupFor(targetId);
        var select = selectFor(group);
        var field = targetField(group);
        if (!select || !select.value) {
            return false;
        }
        if (select.value === 'other') {
            return Boolean(field && field.value.trim().length >= 12);
        }
        return true;
    }

    function composedReason(targetId) {
        var group = groupFor(targetId);
        var select = selectFor(group);
        var field = targetField(group);
        var option = selectedOption(select);
        var note = field ? field.value.trim() : '';
        if (!option) {
            return '';
        }
        if (select.value === 'other') {
            return note;
        }
        var label = (option.getAttribute('data-cannot-take-text') || option.textContent || '').trim();
        return note !== '' ? (label + ' — ' + note) : label;
    }

    function applyToField(targetId) {
        var field = document.getElementById(targetId);
        var composed = composedReason(targetId);
        if (field && composed !== '') {
            field.value = composed;
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }
        return composed;
    }

    function clearIfPreset(targetId) {
        setVisible(targetId, false);
    }

    document.addEventListener('mousedown', function (event) {
        var opener = event.target.closest('.cannot-take-now .select2-selection, .cannot-take-now select');
        if (!opener) {
            return;
        }
        liftForm(opener.closest('[data-cannot-take-now]'));
    });

    document.addEventListener('change', function (event) {
        if (event.target && event.target.matches('[data-cannot-take-select]')) {
            var group = event.target.closest('[data-cannot-take-now]');
            var field = targetField(group);
            if (field) {
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }
    });

    document.querySelectorAll('[data-cannot-take-now]').forEach(function (group) {
        if (!group.hidden) {
            initSelect(group);
        }
    });

    window.CannotTakeNowReasons = {
        setVisible: setVisible,
        isReady: isReady,
        composedReason: composedReason,
        applyToField: applyToField,
        clearIfPreset: clearIfPreset,
        liftForm: liftForm,
    };
})();
