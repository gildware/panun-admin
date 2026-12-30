<script src="{{ asset('assets/admin-module/plugins/apex/apexcharts.min.js') }}"></script>
<script src="{{ asset('assets/admin-module/js/employee-dashboard-charts.js') }}?v=20260829dash1"></script>
<script>
    'use strict';

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('.progress-tab, .tab-btn, .tab-btn-light');
        if (! btn) {
            return;
        }

        var group = btn.closest('[data-tabs]');
        if (! group) {
            return;
        }

        var container = group.closest('.card, .progress-card, .progress-shell');
        if (! container) {
            return;
        }

        var tab = btn.getAttribute('data-tab');
        group.querySelectorAll('.progress-tab, .tab-btn, .tab-btn-light').forEach(function (b) {
            b.classList.toggle('active', b === btn);
        });
        container.querySelectorAll('[data-panel]').forEach(function (panel) {
            panel.classList.toggle('active', panel.getAttribute('data-panel') === tab);
        });
        if (tab === 'ranking-monthly' && window.PanunDashboardCharts && window.PanunDashboardCharts.refreshVisible) {
            window.PanunDashboardCharts.refreshVisible(container);
        }
    });

    var activeDashboardScope = null;
    var progressScopeRequests = {};

    function progressScopePanel(scopeValue) {
        var targetId = (scopeValue === '__all__' || scopeValue === '') ? '__all__' : scopeValue;
        return document.querySelector('.js-progress-scope-panel[data-scope-id="' + targetId + '"]');
    }

    function setProgressScopeLoading(isLoading) {
        var loading = document.querySelector('.js-progress-scope-loading');
        if (loading) {
            loading.classList.toggle('d-none', ! isLoading);
        }
    }

    function ensureProgressScope(scopeValue) {
        var existing = progressScopePanel(scopeValue);
        if (existing) {
            return Promise.resolve(existing);
        }

        var wrapper = document.querySelector('.js-progress-scope-wrapper');
        var url = wrapper ? wrapper.getAttribute('data-scope-url') : '';
        if (! wrapper || ! url) {
            return Promise.resolve(null);
        }

        var targetId = (scopeValue === '__all__' || scopeValue === '') ? '__all__' : scopeValue;
        if (progressScopeRequests[targetId]) {
            return progressScopeRequests[targetId];
        }

        setProgressScopeLoading(true);
        progressScopeRequests[targetId] = fetch(url + '?employee_id=' + encodeURIComponent(targetId), {
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        })
            .then(function (response) {
                if (! response.ok) {
                    throw new Error('Failed to load progress');
                }
                return response.text();
            })
            .then(function (html) {
                var already = progressScopePanel(targetId);
                if (already) {
                    return already;
                }
                wrapper.insertAdjacentHTML('beforeend', html);
                var inserted = progressScopePanel(targetId);
                if (inserted && typeof window.initAdminPageSelect2 === 'function') {
                    window.initAdminPageSelect2(inserted);
                }
                return inserted;
            })
            .catch(function (error) {
                console.warn('Progress scope load failed:', error);
                return null;
            })
            .finally(function () {
                delete progressScopeRequests[targetId];
                setProgressScopeLoading(Object.keys(progressScopeRequests).length > 0);
            });

        return progressScopeRequests[targetId];
    }

    function showProgressScope(scopeValue) {
        var isAll = scopeValue === '__all__' || scopeValue === '';
        document.querySelectorAll('.js-progress-scope-panel').forEach(function (panel) {
            var panelScope = panel.getAttribute('data-scope-id') || '';
            var showPanel = isAll ? panelScope === '__all__' : panelScope === scopeValue;
            panel.classList.toggle('d-none', ! showPanel);
        });
    }

    function reloadProgressChart(scopeValue, previousScope) {
        var scopeChanged = previousScope !== null && previousScope !== scopeValue;
        var needsInitialChart = previousScope === null;

        if (window.PanunDashboardCharts && window.PanunDashboardCharts.reloadVisibleScopeChart) {
            if (scopeChanged || needsInitialChart) {
                window.PanunDashboardCharts.reloadVisibleScopeChart(scopeValue, true);
            }
        } else if ((scopeChanged || needsInitialChart) && window.PanunDashboardCharts && window.PanunDashboardCharts.refreshVisible) {
            window.PanunDashboardCharts.refreshVisible(document);
        }
    }

    function setDashboardScope(scopeValue) {
        var previousScope = activeDashboardScope;
        activeDashboardScope = scopeValue;
        var select = document.getElementById('dashboard-employee-select');

        if (select) {
            select.value = scopeValue;
            if (window.jQuery && window.jQuery(select).hasClass('select2-hidden-accessible')) {
                window.jQuery(select).val(scopeValue).trigger('change.select2');
            }
        }

        ensureProgressScope(scopeValue).then(function () {
            if (activeDashboardScope !== scopeValue) {
                return;
            }

            showProgressScope(scopeValue);
            reloadProgressChart(scopeValue, previousScope);
        });

        try {
            localStorage.setItem('admin_dashboard_scope', scopeValue);
        } catch (error) {}
    }

    document.querySelectorAll('.js-dashboard-employee-select').forEach(function (select) {
        var onScopeChange = function () {
            setDashboardScope(select.value);
        };
        select.addEventListener('change', onScopeChange);
        if (window.jQuery) {
            window.jQuery(select).on('select2:select', onScopeChange);
        }
        select.addEventListener('click', function (event) {
            event.stopPropagation();
        });
    });

    (function restoreDashboardScope() {
        var select = document.getElementById('dashboard-employee-select');
        var storedScope = null;
        try {
            storedScope = localStorage.getItem('admin_dashboard_scope')
                || localStorage.getItem('admin_dashboard_employee_id');
        } catch (error) {}

        var scopeValue = storedScope || (select ? (select.getAttribute('data-default-scope') || '__all__') : '__all__');

        if (window.PanunDashboardCharts && window.PanunDashboardCharts.init) {
            window.PanunDashboardCharts.init();
        }

        if (select) {
            setDashboardScope(scopeValue);
            return;
        }

        ensureProgressScope('__all__').then(function () {
            showProgressScope('__all__');
            reloadProgressChart('__all__', null);
        });
    })();
</script>
