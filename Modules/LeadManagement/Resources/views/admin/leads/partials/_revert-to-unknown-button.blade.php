@can('lead_update')
    <button type="button"
            class="ld-btn ld-btn-outline text-warning border-warning btn-lead-type-revert-unknown"
            data-bs-toggle="modal"
            data-bs-target="#leadRevertUnknownModal">
        <span class="material-icons" aria-hidden="true">undo</span>
        {{ translate('Revert_to_Unknown') }}
    </button>
@endcan
