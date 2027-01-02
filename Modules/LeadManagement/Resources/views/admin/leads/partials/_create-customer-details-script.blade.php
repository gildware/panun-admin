<script>
    (function ($) {
        "use strict";
        $(function () {
            var $block = $('#lead-create-customer-details');
            if (!$block.length) return;

            var $form = $block.closest('form');
            var $type = $form.find('[name="lead_type"]');
            var $remarks = $form.find('[name="remarks"]');
            var $zone = $('#lead-create-zone');
            var $area = $('#lead-create-area');
            var $when = $('#lead-create-estimated-at');
            var $urgency = $('#lead-create-urgency');
            var $description = $('#lead-create-service-description');
            var $submit = $form.find('[type="submit"]');
            var loadingLabel = @json(translate('Loading...'));
            var pending = {
                category: String($block.attr('data-category') || ''),
                subcategory: String($block.attr('data-subcategory') || ''),
                service: String($block.attr('data-service') || ''),
                variant: String($block.attr('data-variant') || '')
            };
            var subcategories = @json($leadCreateSubcategories ?? []);
            var copiedRemarks = '';
            var auto = { zone: false, area: false, category: false, subcategory: false, when: false, urgency: false, description: false };
            var fillTimer = null;

            var levels = [
                {
                    key: 'category',
                    $el: $('#lead-create-category'),
                    url: @json(route('admin.booking.service.ajax-get-categories')),
                    placeholder: @json(translate('Select_Category')),
                    params: function () { return $zone.val() ? { zone_id: $zone.val() } : null; }
                },
                {
                    key: 'subcategory',
                    $el: $('#lead-create-subcategory'),
                    url: @json(route('admin.booking.service.ajax-get-subcategories')),
                    placeholder: @json(translate('Select_Sub_Category')),
                    params: function () { return levels[0].$el.val() ? { category_id: levels[0].$el.val() } : null; }
                },
                {
                    key: 'service',
                    $el: $('#lead-create-service'),
                    url: @json(route('admin.booking.service.ajax-get-services')),
                    placeholder: @json(translate('Select_Service_or_leave_for_custom')),
                    params: function () {
                        return levels[1].$el.val() && $zone.val() ? { sub_category_id: levels[1].$el.val(), zone_id: $zone.val() } : null;
                    }
                },
                {
                    key: 'variant',
                    $el: $('#lead-create-variant'),
                    url: @json(route('admin.booking.service.ajax-get-variant')),
                    placeholder: @json(translate('Select_Service_Variant')),
                    params: function () {
                        return levels[2].$el.val() && $zone.val() ? { service_id: levels[2].$el.val(), zone_id: $zone.val() } : null;
                    }
                }
            ];
            var generation = 0;
            var $dropdownParent = $block.closest('.modal');

            function select2Options(extra) {
                var options = $.extend({ width: '100%', minimumResultsForSearch: 0 }, extra || {});
                var parentSelector = $block.find('select').first().attr('data-dropdown-parent');
                if (parentSelector && $(parentSelector).length) {
                    options.dropdownParent = $(parentSelector);
                } else if ($dropdownParent.length) {
                    options.dropdownParent = $dropdownParent;
                }
                return options;
            }

            function refresh($el) {
                if (!$.fn.select2) return;
                if ($el.hasClass('select2-hidden-accessible')) $el.select2('destroy');
                $el.select2(select2Options());
            }

            function reset(level, label) {
                level.$el.prop('disabled', true).empty().append(new Option(label || level.placeholder, '', true, true));
                refresh(level.$el);
            }

            function mentions(text, name) {
                name = String(name || '').trim();
                if (name.length < 4) return false;
                var hay = text.toLowerCase();
                var needle = name.toLowerCase();
                if (hay.indexOf(needle) !== -1) return true;
                if (needle.slice(-1) === 's' && needle.length > 4) {
                    var singular = needle.slice(0, -1);
                    return new RegExp('\\b' + singular.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b', 'i').test(text);
                }
                return false;
            }

            function bestOption($select, text, labelFn) {
                var best = null;
                var bestLen = 0;
                $select.find('option').each(function () {
                    var value = String(this.value || '');
                    if (!value) return;
                    var label = labelFn ? labelFn(this) : String(this.text || '');
                    if (!mentions(text, label) && !mentions(text, label.split(',')[0])) return;
                    if (label.length > bestLen) {
                        bestLen = label.length;
                        best = value;
                    } else if (label.length === bestLen) {
                        best = null;
                    }
                });
                return best;
            }

            function pad(n) { return n < 10 ? '0' + n : String(n); }

            function localValue(date) {
                return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
            }

            function inferWhen(text) {
                var lower = text.toLowerCase();
                var hour = 10;
                if (/evening|shaam/.test(lower)) hour = 17;
                else if (/afternoon|dopahar/.test(lower)) hour = 14;
                var date = null;
                if (/tomorrow|next day/.test(lower)) {
                    date = new Date();
                    date.setDate(date.getDate() + 1);
                } else if (/today|same day|right now|asap/.test(lower)) {
                    date = new Date();
                }
                if (!date) return '';
                date.setHours(hour, 0, 0, 0);
                if (date.getTime() <= Date.now()) {
                    date = new Date(Date.now() + 60 * 60 * 1000);
                    date.setMinutes(0, 0, 0);
                }
                return localValue(date);
            }

            function inferUrgency(text, when) {
                var lower = text.toLowerCase();
                if (/today|same day|right now|asap|immediately/.test(lower)) return 'same_day';
                if (/tomorrow|next day/.test(lower)) return 'next_day';
                if (/this week/.test(lower)) return 'this_week';
                if (/flexible|anytime|any time/.test(lower)) return 'flexible';
                if (!when) return '';
                var at = new Date(when);
                if (isNaN(at.getTime())) return '';
                var today = new Date();
                var tomorrow = new Date();
                tomorrow.setDate(today.getDate() + 1);
                if (at.toDateString() === today.toDateString()) return 'same_day';
                if (at.toDateString() === tomorrow.toDateString()) return 'next_day';
                return 'this_week';
            }

            function fillFromRemarks() {
                if ($type.val() !== @json(\Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER)) return;
                var text = String($remarks.val() || '').trim();
                if (!text) return;

                if (!$description.val() || auto.description || $description.val() === copiedRemarks) {
                    $description.val(text);
                    auto.description = true;
                    copiedRemarks = text;
                }

                if ((!$zone.val() || auto.zone)) {
                    var zoneId = null;
                    var zoneLen = 0;
                    $zone.find('option').each(function () {
                        var name = String($(this).data('zone-name') || '');
                        if (!this.value || !mentions(text, name)) return;
                        if (name.length > zoneLen) {
                            zoneLen = name.length;
                            zoneId = String(this.value);
                        } else if (name.length === zoneLen) {
                            zoneId = null;
                        }
                    });
                    if (zoneId && $zone.val() !== zoneId) {
                        auto.zone = true;
                        $zone.val(zoneId).trigger('change');
                    }
                }

                if ((!$when.val() || auto.when)) {
                    var when = inferWhen(text);
                    if (when) {
                        $when.val(when);
                        auto.when = true;
                    }
                }

                if ((!$urgency.val() || auto.urgency)) {
                    var urgency = inferUrgency(text, $when.val());
                    if (urgency) {
                        $urgency.val(urgency);
                        auto.urgency = true;
                    }
                }

                matchArea(text);
                matchCatalog(text);
                if ($zone.val() && levels[0].$el.find('option').length <= 1) load(0);
            }

            function matchArea(text) {
                if ($area.val() && !auto.area) return;
                var areaId = bestOption($area, text);
                if (!areaId) {
                    var values = $area.find('option').map(function () { return this.value; }).get().filter(Boolean);
                    if (values.length === 1) areaId = values[0];
                }
                if (areaId) {
                    $area.val(areaId).trigger('change');
                    auto.area = true;
                }
            }

            function matchSubcategory(text) {
                var best = null;
                var bestLen = 0;
                (subcategories || []).forEach(function (item) {
                    var name = String(item.name || '');
                    if (!mentions(text, name)) return;
                    if (name.length > bestLen) {
                        bestLen = name.length;
                        best = item;
                    } else if (name.length === bestLen) {
                        best = null;
                    }
                });
                return best;
            }

            function matchCatalog(text) {
                var $category = levels[0].$el;
                var $sub = levels[1].$el;
                var matchedSub = (!$sub.val() || auto.subcategory) ? matchSubcategory(text) : null;
                if (matchedSub) {
                    pending.category = String(matchedSub.parent_id || '');
                    pending.subcategory = String(matchedSub.id || '');
                    auto.category = true;
                    auto.subcategory = true;
                }
                if ((!$category.val() || auto.category) && $category.find('option').length > 1) {
                    var categoryId = pending.category || bestOption($category, text);
                    if (categoryId && $category.val() !== categoryId) {
                        pending.category = categoryId;
                        auto.category = true;
                        $category.val(categoryId).trigger('change');
                        return;
                    }
                }
                if ((!$sub.val() || auto.subcategory) && $sub.find('option').length > 1) {
                    var subId = pending.subcategory || bestOption($sub, text);
                    if (subId) {
                        pending.subcategory = '';
                        $sub.val(subId).trigger('change');
                        auto.subcategory = true;
                    }
                }
            }

            function load(index) {
                var run = ++generation;
                for (var i = index; i < levels.length; i++) reset(levels[i]);
                $submit.prop('disabled', false);
                if (index >= levels.length) {
                    matchCatalog(String($remarks.val() || ''));
                    return;
                }

                var level = levels[index];
                var params = level.params();
                if (!params) return;

                reset(level, loadingLabel);
                $submit.prop('disabled', true);
                $.get(level.url, params).done(function (res) {
                    if (run !== generation) return;
                    level.$el.prop('disabled', false).empty().append(new Option(level.placeholder, '', true, true));
                    (Array.isArray(res.content) ? res.content : []).forEach(function (item) {
                        if (level.key === 'variant') {
                            level.$el.append(new Option(item.variant + ' — ' + item.price, item.variant_key));
                        } else {
                            level.$el.append(new Option(item.name, item.id));
                        }
                    });
                    var wanted = pending[level.key];
                    pending[level.key] = '';
                    if (wanted) level.$el.val(wanted);
                    if (!level.$el.val()) {
                        level.$el.val('');
                        if (wanted) clearPending();
                    }
                    refresh(level.$el);
                    load(index + 1);
                }).fail(function () {
                    if (run !== generation) return;
                    reset(level);
                    $submit.prop('disabled', false);
                });
            }

            function initArea() {
                if ($area.hasClass('select2-hidden-accessible')) $area.select2('destroy');
                $area.select2(select2Options({
                    tags: true,
                    allowClear: true,
                    placeholder: $area.data('placeholder') || ''
                }));
            }

            function loadAreas() {
                var current = $area.val() || '';
                var currentLabel = $area.find('option:selected').text();
                var zoneId = $zone.val();
                $.get(@json(route('admin.zone.areas')), { zone_ids: zoneId ? [zoneId] : [] }, function (res) {
                    if (zoneId !== $zone.val()) return;
                    $area.find('option').not('[value=""]').remove();
                    var found = false;
                    ((res && res.areas) || []).forEach(function (area) {
                        var selected = String(area.id) === current;
                        found = found || selected;
                        $area.append(new Option(area.name, area.id, selected, selected));
                    });
                    if (current && !found) {
                        $area.append(new Option(currentLabel, currentLabel, true, true));
                    }
                    initArea();
                    matchArea(String($remarks.val() || ''));
                });
            }

            function clearPending() {
                Object.keys(pending).forEach(function (k) { pending[k] = ''; });
            }

            if (typeof window.initZoneTreeSelect2 === 'function') {
                window.initZoneTreeSelect2($zone, select2Options());
            }
            initArea();
            refresh($urgency);

            var hadZone = !!$zone.val();
            $zone.on('change', function () {
                if (hadZone) clearPending();
                hadZone = hadZone || !!$zone.val();
                auto.area = auto.area && false;
                loadAreas();
                load(0);
            });
            levels.forEach(function (level, index) {
                if (index === levels.length - 1) return;
                level.$el.on('change', function () {
                    if (!auto[level.key]) clearPending();
                    load(index + 1);
                });
            });

            $zone.on('select2:select change', function () { if (!auto.zone) auto.zone = false; });
            $area.on('change', function () { auto.area = false; });
            $when.on('input', function () { auto.when = false; });
            $urgency.on('change', function () { auto.urgency = false; });
            $description.on('input', function () { auto.description = false; });

            function syncType() {
                var isCustomer = $type.val() === @json(\Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER);
                $block.toggleClass('d-none', !isCustomer).prop('disabled', !isCustomer);
                if (isCustomer) fillFromRemarks();
            }
            $type.on('change select2:select', syncType);
            $remarks.on('input', function () {
                clearTimeout(fillTimer);
                fillTimer = setTimeout(fillFromRemarks, 250);
            });
            syncType();

            $form.find('.js-lead-create-phone').trigger('input');
            load(0);
        });
    })(jQuery);
</script>
