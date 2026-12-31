@php
    $wfEntityType = $workflowContext['entity_type'] ?? ($wfEntityType ?? 'lead');
    $wfEntityId = $workflowContext['entity_id'] ?? ($wfEntityId ?? null);
    $wfEntityReady = $wfEntityType === 'booking'
        ? filled($wfEntityId)
        : ((int) $wfEntityId) > 0;
    $wfHasScenario = !empty($workflowContext['scenario']);
@endphp
@if($wfEntityReady)
<script>
(function () {
    let workflowFabDocBound = false;

    function initWorkflowFab() {
        const root = document.getElementById('workflow-fab-root');
        const trigger = document.getElementById('workflow-fab-trigger');
        const closeBtn = document.getElementById('workflow-fab-close');
        const panel = document.getElementById('workflow-next-step-card');
        if (!root || !trigger || !panel || root.dataset.initialized === '1') return;

        root.dataset.initialized = '1';

        function setOpen(open) {
            root.classList.toggle('is-open', open);
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            panel.setAttribute('aria-hidden', open ? 'false' : 'true');
        }

        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            setOpen(!root.classList.contains('is-open'));
        });

        closeBtn?.addEventListener('click', function (e) {
            e.stopPropagation();
            setOpen(false);
        });

        if (!workflowFabDocBound) {
            workflowFabDocBound = true;
            document.addEventListener('click', function (e) {
                const fab = document.getElementById('workflow-fab-root');
                if (!fab || !fab.classList.contains('is-open')) return;
                if (fab.contains(e.target)) return;
                fab.classList.remove('is-open');
                document.getElementById('workflow-fab-trigger')?.setAttribute('aria-expanded', 'false');
                document.getElementById('workflow-next-step-card')?.setAttribute('aria-hidden', 'true');
            });
            document.addEventListener('keydown', function (e) {
                const fab = document.getElementById('workflow-fab-root');
                if (e.key === 'Escape' && fab?.classList.contains('is-open')) {
                    fab.classList.remove('is-open');
                    document.getElementById('workflow-fab-trigger')?.setAttribute('aria-expanded', 'false');
                    document.getElementById('workflow-next-step-card')?.setAttribute('aria-hidden', 'true');
                }
            });
        }
    }

    @if($wfHasScenario)
    initWorkflowFab();
    @endif

    const entityType = @json($wfEntityType);
    const entityId = @json($wfEntityId);
    const toggleUrl = @json(route('admin.workflow.steps.toggle'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());

    function refreshWorkflowFab(html) {
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');
        const next = doc.getElementById('workflow-fab-root');
        const current = document.getElementById('workflow-fab-root');
        if (!next || !current) return;
        const wasOpen = current.classList.contains('is-open');
        current.replaceWith(next);
        if (wasOpen) {
            document.getElementById('workflow-fab-root')?.classList.add('is-open');
            document.getElementById('workflow-fab-trigger')?.setAttribute('aria-expanded', 'true');
            document.getElementById('workflow-next-step-card')?.setAttribute('aria-hidden', 'false');
        }
        initWorkflowFab();
    }

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.workflow-step-toggle');
        if (!btn) return;
        const cardEl = btn.closest('#workflow-next-step-card');
        if (!cardEl) return;
        const stepKey = btn.dataset.stepKey;
        const li = btn.closest('.workflow-step-item');
        const isDone = li?.dataset.isDone === '1';

        fetch(toggleUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                entity_type: entityType,
                entity_id: entityId,
                step_key: stepKey,
                is_done: !isDone,
            }),
        }).then(function (r) { return r.json(); }).then(function () {
            fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.text(); })
                .then(refreshWorkflowFab);
        }).catch(function () {
            window.toastr && toastr.error(@json(translate('Failed_to_update')));
        });
    });
})();
</script>
@endif
