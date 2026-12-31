<div id="section-progress"
     class="js-progress-scope-wrapper"
     data-scope-url="{{ route('admin.dashboard.progress-scope') }}"
     data-error-text="Could not load team progress. Refresh the page and try again.">
    <div class="js-progress-scope-loading text-center py-4" role="status">
        <div class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></div>
        <span class="ms-2 js-progress-scope-loading-text">{{ translate('Loading') }}</span>
    </div>
</div>
<script>
    (function () {
        var wrapper = document.querySelector('.js-progress-scope-wrapper');
        if (! wrapper || wrapper.getAttribute('data-progress-prefetch') === '1') {
            return;
        }
        wrapper.setAttribute('data-progress-prefetch', '1');
        var url = wrapper.getAttribute('data-scope-url') || '';
        if (! url) {
            return;
        }
        var storedScope = '__all__';
        try {
            storedScope = localStorage.getItem('admin_dashboard_scope')
                || localStorage.getItem('admin_dashboard_employee_id')
                || '__all__';
        } catch (error) {}
        var targetId = (storedScope === '' ? '__all__' : storedScope);
        window.__panunProgressScopePrefetch = {
            id: targetId,
            promise: fetch(url + '?employee_id=' + encodeURIComponent(targetId), {
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            }),
        };
    })();
</script>
