@php
    $isLocked = (bool) ($locked ?? false);
    $editingWrapup = (bool) ($editingWrapup ?? false);
    $snoozeRemaining = max(0, (int) ($lockSnoozeRemaining ?? 0));
    $snoozeCount = max(0, (int) ($lockSnoozeCount ?? 0));
    $snoozeMinutes = max(1, (int) ($lockSnoozeMinutes ?? \Modules\LeadManagement\Services\CallWrapupService::LOCK_SNOOZE_MINUTES));
    $snoozeMaxConcurrent = max(1, (int) ($lockSnoozeMaxConcurrent ?? \Modules\LeadManagement\Services\CallWrapupService::LOCK_SNOOZE_CONCURRENT_DEFAULT));
    $canSnooze = (bool) ($canSnoozeLock ?? ($snoozeCount < \Modules\LeadManagement\Services\CallWrapupService::LOCK_SNOOZE_LIMIT));
@endphp
<div class="modal fade" id="call-wrapup-modal" tabindex="-1" aria-labelledby="call-wrapup-modal-title" aria-hidden="true" data-bs-focus="false" @if($isLocked) data-bs-backdrop="static" data-bs-keyboard="false" @endif data-locked="{{ $isLocked ? '1' : '0' }}" data-call-id="{{ $call->id }}" data-snooze-remaining="{{ $snoozeRemaining }}" data-label-split-open="{{ translate('View_side_by_side') }}" data-label-split-hide="{{ translate('Hide_side_by_side') }}" data-label-lead="{{ translate('Lead') }}" data-label-booking="{{ translate('Booking') }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content call-wrapup-modal">
            <div class="modal-header call-wrapup-modal__head">
                <div class="call-wrapup-modal__brand">
                    <span class="call-wrapup-modal__icon" aria-hidden="true">
                        <span class="material-icons">{{ $isLocked ? 'phone_locked' : 'assignment_turned_in' }}</span>
                    </span>
                    <div>
                        <h5 class="modal-title" id="call-wrapup-modal-title">{{ $editingWrapup ? translate('Edit_wrap_up') : ($isLocked ? translate('Finish_this_call') : translate('Wrap_call')) }}</h5>
                        <p class="call-wrapup-modal__sub">{{ $editingWrapup ? translate('Edit_this_finished_call') : translate('This_call_is_not_finished_until_it_is_linked_and_updated') }}</p>
                    </div>
                </div>
                <div class="call-wrapup-modal__head-actions">
                    <button type="button"
                            class="call-wrapup-modal__split"
                            data-wrapup-split-toggle
                            @if(!($call->lead || $call->booking)) hidden @endif>
                        <span class="material-icons" aria-hidden="true">vertical_split</span>
                        <span data-wrapup-split-label>{{ translate('View_side_by_side') }}</span>
                    </button>
                    @if($isLocked && $canSnooze)
                        <button type="button" class="call-wrapup-modal__snooze" data-call-wrapup-snooze="{{ route('admin.calls.wrap-up.snooze', $call) }}" title="Hide this so you can check details. Each snooze lasts {{ $snoozeMinutes }} minutes. Each call can be snoozed twice. At most {{ $snoozeMaxConcurrent }} {{ $snoozeMaxConcurrent === 1 ? 'call' : 'calls' }} can be snoozed at a time.">
                            <span class="material-icons" aria-hidden="true">snooze</span>
                            <span>
                                @if($snoozeRemaining > 0)
                                    <span class="call-wrapup-modal__snooze-time">{{ intdiv($snoozeRemaining, 60) }}:{{ str_pad((string) ($snoozeRemaining % 60), 2, '0', STR_PAD_LEFT) }}</span> left
                                @else
                                    Snooze {{ $snoozeMinutes }} min
                                @endif
                            </span>
                        </button>
                    @elseif(!$isLocked)
                        <button type="button" class="call-wrapup-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                            <span class="material-icons" aria-hidden="true">close</span>
                        </button>
                    @endif
                </div>
            </div>
            <div class="call-wrapup-side">
                <div class="call-wrapup-side__finish">
                    <div class="modal-body">
                        @include('leadmanagement::admin.calls._wrapup_panel')
                    </div>
                </div>
                <aside class="call-wrapup-side__record" id="wrapup-split-record" hidden>
                    <div class="call-wrapup-side__record-head">
                        <div class="call-wrapup-side__record-title">
                            <span class="call-wrapup-side__record-kicker" id="wrapup-split-kind">{{ translate('Linked_record') }}</span>
                            <strong id="wrapup-split-title">{{ translate('Linked_record') }}</strong>
                        </div>
                        <div class="call-wrapup-side__record-actions">
                            <div class="call-wrapup-side__switch" id="wrapup-split-switch" hidden>
                                <button type="button" class="call-wrapup-side__switch-btn" data-wrapup-split-kind="lead">{{ translate('Lead') }}</button>
                                <button type="button" class="call-wrapup-side__switch-btn" data-wrapup-split-kind="booking">{{ translate('Booking') }}</button>
                            </div>
                            <a href="#"
                               id="wrapup-split-new-tab"
                               class="call-wrapup-side__icon-btn"
                               target="_blank"
                               rel="noopener noreferrer"
                               title="{{ translate('View_in_new_tab') }}">
                                <span class="material-icons" aria-hidden="true">open_in_new</span>
                            </a>
                            <button type="button"
                                    class="call-wrapup-side__icon-btn"
                                    data-wrapup-split-toggle
                                    title="{{ translate('Hide_side_by_side') }}"
                                    aria-label="{{ translate('Hide_side_by_side') }}">
                                <span class="material-icons" aria-hidden="true">close</span>
                            </button>
                        </div>
                    </div>
                    <div class="call-wrapup-side__record-body">
                        <div class="call-wrapup-side__loading" id="wrapup-split-loading" hidden>
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">{{ translate('Loading') }}</span>
                            </div>
                        </div>
                        <iframe id="wrapup-split-frame" title="{{ translate('Linked_record') }}" src="about:blank"></iframe>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</div>

@include('leadmanagement::admin.calls._lead_cell', ['call' => $call, 'rowsOnly' => false, 'linkModalOnly' => true])

<div class="modal fade" id="call-wrapup-link-confirm-modal" tabindex="-1" aria-labelledby="call-wrapup-link-confirm-title" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content call-wrapup-link-confirm">
            <div class="modal-header call-wrapup-link-confirm__head">
                <div class="call-wrapup-link-confirm__brand">
                    <span class="call-wrapup-link-confirm__icon" aria-hidden="true">
                        <span class="material-icons">link</span>
                    </span>
                    <div>
                        <h5 class="modal-title" id="call-wrapup-link-confirm-title">{{ translate('Confirm_link') }}</h5>
                        <p class="call-wrapup-link-confirm__sub" id="call-wrapup-link-confirm-sub">{{ translate('Review_this_record_before_linking_the_call') }}</p>
                    </div>
                </div>
                <button type="button" class="call-wrapup-link-confirm__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                    <span class="material-icons" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="call-wrapup-link-confirm__target">
                    <div class="call-wrapup-link-confirm__target-title" id="call-wrapup-link-confirm-target"></div>
                    <div class="call-wrapup-link-confirm__target-meta" id="call-wrapup-link-confirm-meta"></div>
                </div>
                <div class="call-wrapup-link-confirm__warning" id="call-wrapup-link-confirm-warning"></div>
                <label class="call-wrapup-link-confirm__reason" id="call-wrapup-link-confirm-reason-wrap">
                    <input type="checkbox" id="call-wrapup-link-confirm-reason">
                    <span id="call-wrapup-link-confirm-reason-label">{{ translate('Yes_link_this_call_to_this_closed_record') }}</span>
                </label>
            </div>
            <div class="modal-footer call-wrapup-link-confirm__actions">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                <button type="button" class="btn btn-sm btn--primary" id="call-wrapup-link-confirm-submit" data-no-loading disabled>{{ translate('Confirm_and_link') }}</button>
            </div>
        </div>
    </div>
</div>
