@php
    $dueLabel = $item['due_at'] instanceof \Carbon\Carbon
        ? $item['due_at']->format('d M, h:i A')
        : \Carbon\Carbon::parse($item['due_at'])->format('d M, h:i A');
    $defaultNextAt = now()->addDay()->setTime(11, 0)->format('Y-m-d\TH:i');
    $requiresNext = (bool) ($item['requires_next'] ?? true);
    $partyLabel = (string) ($item['party_label'] ?? translate('Customer'));
    $contactName = trim((string) ($item['contact_name'] ?? $item['title'] ?? ''));
    $contactPhone = trim((string) ($item['contact_phone'] ?? ''));
    $hasCall = (bool) ($item['has_call_since_due'] ?? false);
    $isBooking = ($item['kind'] ?? '') === 'booking';
    $recordKindLabel = $isBooking ? translate('Booking') : translate('Lead');
    $splitOpenLabel = $isBooking ? translate('Open_booking_side_by_side') : translate('Open_lead_side_by_side');
    $splitHideLabel = $isBooking ? translate('Hide_booking') : translate('Hide_lead');
    $lastReason = trim((string) ($item['reason'] ?? ''));
    $assignedToName = trim((string) ($item['assigned_to_name'] ?? '')) ?: translate('Unassigned');
    $detailRows = is_array($item['detail_rows'] ?? null) ? $item['detail_rows'] : [];
    $callStatusCatalog = \Modules\LeadManagement\Services\CallWrapupService::callStatusCatalog();
@endphp
<div class="modal fade" id="followup-lock-modal" tabindex="-1" aria-labelledby="followup-lock-modal-title" aria-hidden="true" data-bs-focus="false" data-bs-backdrop="static" data-bs-keyboard="false" data-locked="1" data-key="{{ $item['key'] }}" data-kind="{{ $item['kind'] }}" data-requires-next="{{ $requiresNext ? '1' : '0' }}" data-has-call="{{ $hasCall ? '1' : '0' }}" data-tel-href="{{ $item['tel_href'] ?? '' }}" data-whatsapp-href="{{ $item['whatsapp_href'] ?? '' }}" data-party-label="{{ $partyLabel }}" data-label-split-open="{{ $splitOpenLabel }}" data-label-split-hide="{{ $splitHideLabel }}" data-label-next="{{ translate('Next_follow_up') }}" data-label-reschedule-to="{{ translate('New_follow_up_time') }}" data-label-save="{{ translate('Save') }}" data-label-take="{{ translate('Take_Follow_up') }}" data-label-reschedule="{{ translate('Save_new_follow_up_time') }}" data-placeholder-call="{{ translate('Write_what_happened_on_the_call') }}" data-placeholder-whatsapp="{{ translate('Write_what_happened_on_whatsapp') }}" data-call-needed="{{ translate('Call_follow_up_needs_call_log') }}" data-proof-needed="{{ translate('WhatsApp_follow_up_needs_proof') }}" data-call-logged="{{ translate('A_call_is_already_logged') }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content call-wrapup-modal">
            <div class="modal-header call-wrapup-modal__head">
                <div class="call-wrapup-modal__brand">
                    <span class="call-wrapup-modal__icon" aria-hidden="true">
                        <span class="material-icons">event_busy</span>
                    </span>
                    <div>
                        <h5 class="modal-title" id="followup-lock-modal-title">{{ translate('Follow_up_pending') }}</h5>
                        <p class="call-wrapup-modal__sub">{{ translate('Contact_them_then_update_status') }}</p>
                    </div>
                </div>
                <div class="call-wrapup-modal__head-actions">
                    <div class="followup-lock__assignee" title="{{ translate('Assigned_To') }}">
                        <span class="followup-lock__assignee-kicker">{{ translate('Assigned_To') }}</span>
                        <strong>{{ $assignedToName }}</strong>
                    </div>
                    <button type="button" class="call-wrapup-modal__split" data-followup-lock-split-toggle title="{{ $splitOpenLabel }}">
                        <span class="material-icons" aria-hidden="true">{{ $isBooking ? 'event_note' : 'person' }}</span>
                        <span data-followup-lock-split-label>{{ $splitOpenLabel }}</span>
                    </button>
                    @if($canSnooze)
                        <button type="button" class="call-wrapup-modal__snooze" data-followup-lock-snooze="{{ route('admin.followup-lock.snooze') }}" title="Hide this so you can check details. This snooze lasts {{ $snoozeMinutes }} minutes. Each follow-up can be snoozed once.">
                            <span class="material-icons" aria-hidden="true">snooze</span>
                            <span>Snooze {{ $snoozeMinutes }} min</span>
                        </button>
                    @endif
                </div>
            </div>
            <div class="call-wrapup-side">
                <div class="call-wrapup-side__finish">
                    <div class="modal-body">
                        <div class="call-wrapup" id="followup-lock-main">
                            <div class="call-wrapup__hero">
                                <div>
                                    <div class="call-wrapup__phone">{{ $item['title'] }}</div>
                                    <div class="call-wrapup__pills">
                                        <span class="call-wrapup__pill">{{ $item['ref'] }}</span>
                                        <span class="call-wrapup__pill is-missed">{{ translate('Follow_up_overdue') }} · {{ $dueLabel }}</span>
                                        <span class="call-wrapup__pill">{{ $partyLabel }}</span>
                                        @if(!empty($item['record_type']) && $item['record_type'] !== $partyLabel)
                                            <span class="call-wrapup__pill">{{ $item['record_type'] }}</span>
                                        @endif
                                        @if(!empty($item['record_status']) && $item['record_status'] !== '—')
                                            <span class="call-wrapup__pill">{{ $item['record_status'] }}</span>
                                        @endif
                                        @if(!empty($item['temperature']))
                                            <span class="call-wrapup__pill">{{ $item['temperature'] }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            @if($detailRows !== [])
                                <div class="followup-lock__details">
                                    <div class="followup-lock__contact-kicker">{{ $isBooking ? translate('Booking') : translate('Lead') }} {{ translate('Details') }}</div>
                                    <dl>
                                        @foreach($detailRows as $row)
                                            <div>
                                                <dt>{{ $row['label'] }}</dt>
                                                <dd>{{ $row['value'] !== '' ? $row['value'] : '—' }}</dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                </div>
                            @endif

                            <div class="followup-lock__reason">
                                <div class="followup-lock__contact-kicker">{{ translate('Last_follow_up_reason') }}</div>
                                <p>{{ $lastReason !== '' ? $lastReason : translate('No_follow_up_reason_saved') }}</p>
                            </div>

                            <div class="followup-lock__contact">
                                <div>
                                    <div class="followup-lock__contact-kicker">{{ translate('Contact_this_party') }}</div>
                                    <strong>{{ $contactName !== '' ? $contactName : $item['title'] }}</strong>
                                    <span>{{ $partyLabel }}@if($contactPhone !== '') · {{ $contactPhone }}@endif</span>
                                </div>
                                <div class="followup-lock__contact-actions">
                                    @if(!empty($item['tel_href']))
                                        <a class="followup-lock__contact-btn" href="{{ $item['tel_href'] }}" data-followup-lock-call>
                                            <span class="material-icons" aria-hidden="true">call</span>
                                            {{ translate('Call_now') }}
                                        </a>
                                    @endif
                                    @if(!empty($item['whatsapp_href']))
                                        <a class="followup-lock__contact-btn is-whatsapp" href="{{ $item['whatsapp_href'] }}" target="_blank" rel="noopener noreferrer" data-followup-lock-whatsapp>
                                            <span class="material-icons" aria-hidden="true">chat</span>
                                            {{ translate('WhatsApp_now') }}
                                        </a>
                                    @endif
                                </div>
                            </div>

                            <form id="followup-lock-form"
                                  method="post"
                                  action="{{ $item['take_url'] }}"
                                  class="call-wrapup__form is-flat"
                                  enctype="multipart/form-data"
                                  data-kind="{{ $item['kind'] }}">
                                @csrf
                                <input type="hidden" name="followup_mode" value="take">
                                <input type="hidden" name="followup_lock" value="1">
                                <input type="hidden" name="contact_attempted" id="followup-lock-contact-attempted" value="0">
                                @if($item['kind'] === 'booking')
                                    <input type="hidden" name="for" value="{{ $item['party'] }}">
                                    <input type="hidden" name="scheduled_followup_id" value="{{ $item['followup_id'] }}">
                                @endif

                                <div class="call-wrapup__status-box">
                                    <div class="call-wrapup__status-head">
                                        <span class="call-wrapup__status-label">{{ translate('Status') }} <span class="call-wrapup__req">*</span></span>
                                    </div>
                                    <div class="followup-lock__choice-grid" role="group" aria-label="{{ translate('Status') }}">
                                        <button type="button" class="followup-lock__choice is-taken" data-followup-lock-action="taken">
                                            <span class="material-icons" aria-hidden="true">check_circle</span>
                                            <span class="followup-lock__choice-copy">
                                                <strong>{{ translate('Taken') }}</strong>
                                                <small>{{ translate('Follow_up_taken_help') }}</small>
                                            </span>
                                        </button>
                                        <button type="button" class="followup-lock__choice is-reschedule" data-followup-lock-action="reschedule">
                                            <span class="material-icons" aria-hidden="true">event_repeat</span>
                                            <span class="followup-lock__choice-copy">
                                                <strong>{{ translate('Cannot_take_now') }}</strong>
                                                <small>{{ translate('Follow_up_reschedule_help') }}</small>
                                            </span>
                                        </button>
                                    </div>
                                    <input type="hidden" name="followup_action" id="followup-lock-action" value="">
                                </div>

                                <div id="followup-lock-taken-fields" class="followup-lock__channel" hidden>
                                    <div class="call-wrapup__field">
                                        <label>{{ translate('Follow_up_Taken_on') }} <span class="call-wrapup__req">*</span></label>
                                        <div class="followup-lock__choice-grid" role="group">
                                            <button type="button" class="followup-lock__choice is-call" data-followup-lock-channel="call">
                                                <span class="material-icons" aria-hidden="true">call</span>
                                                <span class="followup-lock__choice-copy">
                                                    <strong>{{ translate('I_called') }}</strong>
                                                    <small>{{ translate('Follow_up_call_help') }}</small>
                                                </span>
                                            </button>
                                            <button type="button" class="followup-lock__choice is-whatsapp" data-followup-lock-channel="whatsapp">
                                                <span class="material-icons" aria-hidden="true">chat</span>
                                                <span class="followup-lock__choice-copy">
                                                    <strong>{{ translate('I_messaged') }}</strong>
                                                    <small>{{ translate('Follow_up_whatsapp_help') }}</small>
                                                </span>
                                            </button>
                                        </div>
                                        <input type="hidden" name="contact_channel" id="followup-lock-channel" value="" disabled>
                                    </div>
                                    <p class="call-wrapup__hint" id="followup-lock-channel-hint">{{ translate('Choose_call_or_whatsapp') }}</p>
                                    <div class="followup-lock__proof" id="followup-lock-proof-group" hidden>
                                        <label>{{ translate('WhatsApp_proof') }} <span class="call-wrapup__req">*</span></label>
                                        <label class="followup-lock__upload" for="followup-lock-proof">
                                            <input type="file" id="followup-lock-proof" name="proof" accept="image/*,.pdf" disabled>
                                            <span class="material-icons" aria-hidden="true">upload_file</span>
                                            <span class="followup-lock__upload-copy">
                                                <strong>{{ translate('Upload_screenshot') }}</strong>
                                                <small data-followup-lock-file-name>{{ translate('Upload_whatsapp_screenshot_proof') }}</small>
                                            </span>
                                        </label>
                                    </div>
                                </div>

                                <div class="call-wrapup__field" id="followup-lock-taken-remarks" hidden>
                                    <label for="followup-lock-remarks">{{ translate('What_happened') }} <span class="call-wrapup__req">*</span></label>
                                    <textarea id="followup-lock-remarks" name="remarks" class="form-control" rows="2" maxlength="1000" minlength="12" placeholder="{{ translate('Write_what_happened_on_the_call') }}" disabled></textarea>
                                </div>

                                <div class="call-wrapup__followup-box" id="followup-lock-next-box" hidden>
                                    <div class="call-wrapup__followup-head">
                                        <span class="call-wrapup__followup-title" id="followup-lock-next-title">{{ translate('Next_follow_up') }}</span>
                                    </div>
                                    <div class="followup-lock__stack">
                                        <div class="call-wrapup__field call-wrapup__field--datetime">
                                            <label for="followup-lock-next-date">{{ translate('Date_&_Time') }} <span class="call-wrapup__req">*</span></label>
                                            <input type="hidden" id="followup-lock-next-at" name="next_followup_at" value="{{ $defaultNextAt }}" disabled>
                                            <div class="call-wrapup__datetime" id="followup-lock-next-datetime">
                                                <input id="followup-lock-next-date"
                                                       class="form-control call-wrapup__date-field"
                                                       type="text"
                                                       inputmode="none"
                                                       autocomplete="off"
                                                       placeholder="Select a date"
                                                       readonly>
                                                <div class="call-wrapup__time-control">
                                                    <input id="followup-lock-next-time-entry"
                                                           class="call-wrapup__time-entry"
                                                           type="text"
                                                           inputmode="text"
                                                           autocomplete="off"
                                                           spellcheck="false"
                                                           placeholder="11:00 AM"
                                                           aria-label="{{ translate('Date_&_Time') }}">
                                                    <button type="button"
                                                            class="call-wrapup__time-btn"
                                                            id="followup-lock-next-time-btn"
                                                            data-time-for="followup-lock-next-time"
                                                            aria-label="Choose time">
                                                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 8v4.5l3 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                                    </button>
                                                </div>
                                                <input type="hidden" id="followup-lock-next-time" value="">
                                            </div>
                                        </div>
                                        <div class="call-wrapup__field" id="followup-lock-next-reason-group" hidden>
                                            <label for="followup-lock-next-reason">{{ translate('What_needs_to_be_done') }} <span class="call-wrapup__req">*</span></label>
                                            <textarea id="followup-lock-next-reason"
                                                      name="next_followup_reason"
                                                      class="form-control"
                                                      rows="2"
                                                      maxlength="1000"
                                                      placeholder="{{ translate('What_to_do_on_next_follow_up_placeholder') }}"
                                                      disabled>{{ $lastReason !== '' ? $lastReason : 'Continue this follow-up' }}</textarea>
                                        </div>
                                        <div class="call-wrapup__field" id="followup-lock-reschedule-reason-group" hidden>
                                            <label for="followup-lock-reschedule-reason">{{ translate('Why_I_cannot_take_this_now') }} <span class="call-wrapup__req">*</span></label>
                                            @include('adminmodule::admin.followup._cannot-take-now-reasons', ['target' => 'followup-lock-reschedule-reason', 'dropdownParent' => '#followup-lock-modal'])
                                            <textarea id="followup-lock-reschedule-reason"
                                                      class="form-control"
                                                      rows="2"
                                                      maxlength="1000"
                                                      placeholder="{{ translate('Add_a_note_about_why_you_cannot_take_this_follow_up_now') }}"
                                                      disabled></textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="call-wrapup__submit" id="followup-lock-submit" hidden>
                                    <span id="followup-lock-submit-note" class="call-wrapup__submit-note" role="status"></span>
                                    <button type="submit" id="followup-lock-save-btn" class="btn btn--primary call-wrapup__save-btn">{{ translate('Save') }}</button>
                                </div>
                            </form>
                        </div>

                        <form id="followup-lock-call-log-form"
                              method="post"
                              action="{{ $item['call_log_url'] ?? route('admin.followup-lock.call-log') }}"
                              class="call-wrapup followup-lock__short-log"
                              enctype="multipart/form-data"
                              hidden>
                            @csrf
                            <div class="followup-lock__short-log-head">
                                <button type="button" class="followup-lock__back" data-followup-lock-call-log-back>
                                    <span class="material-icons" aria-hidden="true">arrow_back</span>
                                    {{ translate('Back_to_follow_up') }}
                                </button>
                                <div>
                                    <strong>{{ $item['title'] }}</strong>
                                    <span>{{ $item['ref'] }} · {{ $partyLabel }}</span>
                                </div>
                            </div>
                            <p class="followup-lock__short-log-note">{{ translate('Save_this_call_log_follow_up_will_close') }}</p>

                            <div class="call-wrapup__field">
                                <label>{{ translate('Call_result') }} <span class="call-wrapup__req">*</span></label>
                                <input type="hidden" name="call_status" id="followup-lock-call-status" value="connected">
                                <div class="followup-lock__status-grid" role="group" aria-label="{{ translate('Call_result') }}">
                                    @foreach($callStatusCatalog as $status)
                                        <button type="button"
                                                class="followup-lock__status-btn{{ $status['key'] === 'connected' ? ' is-active' : '' }}"
                                                data-followup-lock-call-status="{{ $status['key'] }}"
                                                data-default-remark="{{ $status['default_remark'] }}"
                                                data-default-reason="{{ $status['default_followup_reason'] }}"
                                                data-needs-recording="{{ $status['key'] === 'connected' ? '1' : '0' }}">
                                            <span class="material-icons" aria-hidden="true">{{ $status['icon'] }}</span>
                                            {{ $status['short_label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="call-wrapup__field">
                                <label for="followup-lock-call-remarks">{{ translate('What_happened') }} <span class="call-wrapup__req">*</span></label>
                                <textarea id="followup-lock-call-remarks" name="remarks" class="form-control" rows="2" maxlength="1000" placeholder="{{ translate('Write_what_happened_on_the_call') }}"></textarea>
                            </div>

                            <div class="call-wrapup__field" id="followup-lock-call-recording-group">
                                <label>{{ translate('Voice_Recording') }} <span class="call-wrapup__req" id="followup-lock-call-recording-req">*</span></label>
                                <label class="followup-lock__upload" for="followup-lock-call-recording">
                                    <input type="file" id="followup-lock-call-recording" name="recording" accept="audio/*,.webm,.mp3,.wav,.m4a,.ogg">
                                    <span class="material-icons" aria-hidden="true">mic</span>
                                    <span class="followup-lock__upload-copy">
                                        <strong>{{ translate('Upload_voice_recording') }}</strong>
                                        <small data-followup-lock-file-name>Required if you spoke on the call.</small>
                                    </span>
                                </label>
                            </div>

                            @if($requiresNext)
                                <div class="call-wrapup__followup-box">
                                    <div class="call-wrapup__followup-head">
                                        <span class="call-wrapup__followup-title">{{ translate('Next_follow_up') }}</span>
                                    </div>
                                    <div class="followup-lock__stack">
                                        <div class="call-wrapup__field call-wrapup__field--datetime">
                                            <label for="followup-lock-call-next-date">{{ translate('Date_&_Time') }} <span class="call-wrapup__req">*</span></label>
                                            <input type="hidden" id="followup-lock-call-next-at" name="next_followup_at" value="{{ $defaultNextAt }}">
                                            <div class="call-wrapup__datetime" id="followup-lock-call-next-datetime">
                                                <input id="followup-lock-call-next-date"
                                                       class="form-control call-wrapup__date-field"
                                                       type="text"
                                                       inputmode="none"
                                                       autocomplete="off"
                                                       placeholder="Select a date"
                                                       readonly>
                                                <div class="call-wrapup__time-control">
                                                    <input id="followup-lock-call-next-time-entry"
                                                           class="call-wrapup__time-entry"
                                                           type="text"
                                                           inputmode="text"
                                                           autocomplete="off"
                                                           spellcheck="false"
                                                           placeholder="11:00 AM"
                                                           aria-label="{{ translate('Date_&_Time') }}">
                                                    <button type="button"
                                                            class="call-wrapup__time-btn"
                                                            id="followup-lock-call-next-time-btn"
                                                            data-time-for="followup-lock-call-next-time"
                                                            aria-label="Choose time">
                                                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 8v4.5l3 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                                    </button>
                                                </div>
                                                <input type="hidden" id="followup-lock-call-next-time" value="">
                                            </div>
                                        </div>
                                        <div class="call-wrapup__field">
                                            <label for="followup-lock-call-next-reason">{{ translate('What_needs_to_be_done') }} <span class="call-wrapup__req">*</span></label>
                                            <textarea id="followup-lock-call-next-reason"
                                                      name="next_followup_reason"
                                                      class="form-control"
                                                      rows="2"
                                                      maxlength="1000"
                                                      placeholder="{{ translate('What_to_do_on_next_follow_up_placeholder') }}">{{ $item['reason'] }}</textarea>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <div class="call-wrapup__submit">
                                <button type="submit" id="followup-lock-call-log-save" class="btn btn--primary call-wrapup__save-btn">{{ translate('Save_call_log_and_finish') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
                <aside class="call-wrapup-side__record" id="followup-lock-split-record" hidden>
                    <div class="call-wrapup-side__record-head">
                        <div class="call-wrapup-side__record-title">
                            <span class="call-wrapup-side__record-kicker">{{ $recordKindLabel }}</span>
                            <strong>{{ $item['title'] }}</strong>
                        </div>
                        <div class="call-wrapup-side__record-actions">
                            <a href="{{ $item['record_tab_url'] }}"
                               class="call-wrapup-side__icon-btn"
                               target="_blank"
                               rel="noopener noreferrer"
                               title="{{ translate('View_in_new_tab') }}">
                                <span class="material-icons" aria-hidden="true">open_in_new</span>
                            </a>
                            <button type="button"
                                    class="call-wrapup-side__icon-btn"
                                    data-followup-lock-split-toggle
                                    title="{{ translate('Hide_side_by_side') }}"
                                    aria-label="{{ translate('Hide_side_by_side') }}">
                                <span class="material-icons" aria-hidden="true">close</span>
                            </button>
                        </div>
                    </div>
                    <div class="call-wrapup-side__record-body">
                        <iframe id="followup-lock-split-frame" title="{{ translate('Linked_record') }}" src="{{ $item['record_url'] }}"></iframe>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</div>
