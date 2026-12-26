@php
    $isLocked = (bool) ($locked ?? false);
@endphp
<div class="modal fade" id="call-wrapup-modal" tabindex="-1" aria-labelledby="call-wrapup-modal-title" aria-hidden="true" @if($isLocked) data-bs-backdrop="static" data-bs-keyboard="false" @endif data-locked="{{ $isLocked ? '1' : '0' }}" data-call-id="{{ $call->id }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content call-wrapup-modal">
            <div class="modal-header call-wrapup-modal__head">
                <div class="call-wrapup-modal__brand">
                    <span class="call-wrapup-modal__icon" aria-hidden="true">
                        <span class="material-icons">{{ $isLocked ? 'phone_locked' : 'assignment_turned_in' }}</span>
                    </span>
                    <div>
                        <h5 class="modal-title" id="call-wrapup-modal-title">{{ $isLocked ? translate('Finish_this_call') : translate('Wrap_call') }}</h5>
                        <p class="call-wrapup-modal__sub">{{ translate('This_call_is_not_finished_until_it_is_linked_and_updated') }}</p>
                    </div>
                </div>
                @unless($isLocked)
                    <button type="button" class="call-wrapup-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                @endunless
            </div>
            <div class="modal-body">
                @include('leadmanagement::admin.calls._wrapup_panel')
            </div>
        </div>
    </div>
</div>

@include('leadmanagement::admin.calls._lead_cell', ['call' => $call, 'rowsOnly' => false, 'linkModalOnly' => true])
