<script>
    (function ($) {
        "use strict";
        $(function () {
            var $block = $('#lead-create-customer-details');
            if (!$block.length) return;

            var $type = $('#lead-create-type-select');
            var $zone = $('#lead-create-zone');
            var $area = $('#lead-create-area');
            var $submit = $('#lead-add-form [type="submit"]');
            var loadingLabel = @json(translate('Loading...'));
            var pending = {
                category: String($block.attr('data-category') || ''),
                subcategory: String($block.attr('data-subcategory') || ''),
                service: String($block.attr('data-service') || ''),
                variant: String($block.attr('data-variant') || '')
            };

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

            function refresh($el) {
                if (!$.fn.select2) return;
                if ($el.hasClass('select2-hidden-accessible')) $el.select2('destroy');
                $el.select2({ width: '100%' });
            }

            function reset(level, label) {
                level.$el.prop('disabled', true).empty().append(new Option(label || level.placeholder, '', true, true));
                refresh(level.$el);
            }

            function load(index) {
                var run = ++generation;
                for (var i = index; i < levels.length; i++) reset(levels[i]);
                $submit.prop('disabled', false);
                if (index >= levels.length) return;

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
                        clearPending();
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
                $area.select2({ width: '100%', tags: true, allowClear: true, placeholder: $area.data('placeholder') || '' });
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
                        // Keep the chosen area name; it is matched or created under the new zone on save.
                        $area.append(new Option(currentLabel, currentLabel, true, true));
                    }
                    initArea();
                });
            }

            function clearPending() {
                Object.keys(pending).forEach(function (k) { pending[k] = ''; });
            }

            if (typeof window.initZoneTreeSelect2 === 'function') {
                window.initZoneTreeSelect2($zone);
            }
            initArea();

            var hadZone = !!$zone.val();
            $zone.on('change', function () {
                if (hadZone) clearPending();
                hadZone = hadZone || !!$zone.val();
                loadAreas();
                load(0);
            });
            levels.forEach(function (level, index) {
                if (index === levels.length - 1) return;
                level.$el.on('change', function () {
                    clearPending();
                    load(index + 1);
                });
            });

            function syncType() {
                var isCustomer = $type.val() === @json(\Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER);
                $block.toggleClass('d-none', !isCustomer).prop('disabled', !isCustomer);
            }
            $type.on('change select2:select', syncType);
            syncType();

            $('#lead-add-form .js-lead-create-phone').trigger('input');
            load(0);
        });
    })(jQuery);
</script>
