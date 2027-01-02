<div class="modal fade" id="callback-lock-modal" tabindex="-1" aria-labelledby="callback-lock-modal-title" aria-hidden="true" data-bs-focus="false" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content call-wrapup-modal">
            <div class="modal-header call-wrapup-modal__head">
                <div class="call-wrapup-modal__brand">
                    <span class="call-wrapup-modal__icon" aria-hidden="true">
                        <span class="material-icons">phone_missed</span>
                    </span>
                    <div>
                        <h5 class="modal-title" id="callback-lock-modal-title">{{ translate('Callback_pending') }}</h5>
                        <p class="call-wrapup-modal__sub">{{ translate('Finish_this_callback_before_continuing') }}</p>
                    </div>
                </div>
                @if($canSnooze)
                    <button type="button" class="call-wrapup-modal__snooze" data-callback-lock-snooze="{{ route('admin.callback-lock.snooze') }}" title="Hide this so you can check details. This snooze lasts {{ $snoozeMinutes }} minutes. Each callback can be snoozed once.">
                        <span class="material-icons" aria-hidden="true">snooze</span>
                        <span>Snooze {{ $snoozeMinutes }} min</span>
                    </button>
                @endif
            </div>
            <div class="modal-body">
                <p class="fw-bold mb-1">{{ $phone !== '' ? $phone : translate('Unknown') }}</p>
                <p class="text-muted small mb-3">{{ $call->started_at ? $call->started_at->format('d M Y, h:i A') : '' }} · {{ $call->outcomeLabel() }}</p>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @if($telHref !== '')
                        <a class="btn btn--primary" href="{{ $telHref }}">{{ translate('Call_now') }}</a>
                    @endif
                    @if($whatsappHref !== '')
                        <a class="btn btn-outline-success" href="{{ $whatsappHref }}" target="_blank" rel="noopener noreferrer">{{ translate('WhatsApp_now') }}</a>
                    @endif
                    <a class="btn btn-outline-secondary" href="{{ route('admin.calls.show', $call) }}">{{ translate('View_call') }}</a>
                </div>
                <form method="post" action="{{ route('admin.calls.contact', $call) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <div class="form-label">{{ translate('Contacted_through') }}</div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="channel" id="callback-lock-channel-phone" value="phone" checked>
                            <label class="form-check-label" for="callback-lock-channel-phone">{{ translate('Phone') }}</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="channel" id="callback-lock-channel-chat" value="chat">
                            <label class="form-check-label" for="callback-lock-channel-chat">{{ translate('Chat') }}</label>
                        </div>
                    </div>
                    <div class="mb-3" data-callback-phone-result>
                        <div class="form-label">{{ translate('Phone_result') }}</div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="phone_result" id="callback-lock-picked" value="picked" checked>
                            <label class="form-check-label" for="callback-lock-picked">{{ translate('Customer_picked_up') }}</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="phone_result" id="callback-lock-not-picked" value="not_picked">
                            <label class="form-check-label" for="callback-lock-not-picked">{{ translate('Customer_did_not_pick_up') }}</label>
                        </div>
                    </div>
                    <div class="mb-3" data-callback-file="phone">
                        <label class="form-label" for="callback-lock-recording">{{ translate('Recording') }}</label>
                        <input id="callback-lock-recording" type="file" name="recording" class="form-control" accept="audio/*,.mp3,.wav,.m4a,.aac,.ogg,.webm,.mp4">
                    </div>
                    <div class="mb-3" data-callback-file="chat" hidden>
                        <label class="form-label" for="callback-lock-screenshot">{{ translate('Screenshot') }}</label>
                        <input id="callback-lock-screenshot" type="file" name="screenshot" class="form-control" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="callback-lock-remarks">{{ translate('Remarks') }}</label>
                        <textarea id="callback-lock-remarks" name="remarks" class="form-control" rows="3" required maxlength="2000"></textarea>
                    </div>
                    <button type="submit" class="btn btn--primary">{{ translate('Mark_contacted') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
