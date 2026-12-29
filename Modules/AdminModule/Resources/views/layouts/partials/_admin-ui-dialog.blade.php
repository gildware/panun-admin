<div class="modal fade" id="adminUiDialogModal" tabindex="-1" aria-labelledby="adminUiDialogTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content admin-ui-dialog">
            <div class="modal-header">
                <h5 class="modal-title" id="adminUiDialogTitle">{{ translate('Please_confirm') }}</h5>
                <button type="button" class="btn-close" data-admin-ui-dialog-cancel aria-label="{{ translate('Close') }}"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0" id="adminUiDialogMessage"></p>
                <div class="mt-3 d-none" id="adminUiDialogPromptWrap">
                    <label class="form-label" for="adminUiDialogPromptInput">{{ translate('Enter_a_value') }}</label>
                    <input type="text" class="form-control" id="adminUiDialogPromptInput" autocomplete="off">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary" data-admin-ui-dialog-cancel>{{ translate('Cancel') }}</button>
                <button type="button" class="btn btn--primary" data-admin-ui-dialog-ok>{{ translate('Yes') }}</button>
            </div>
        </div>
    </div>
</div>
