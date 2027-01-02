@php
    $entityType = $entityType ?? 'lead';
    $customerLabel = $customerLabel ?? translate('Customer');
    $customerName = trim((string) ($customerName ?? ''));
    $customerPhone = trim((string) ($customerPhone ?? ''));
    $canScheduleFollowup = (bool) ($canScheduleFollowup ?? false);
    $followupRequiredByDefault = (bool) ($followupRequiredByDefault ?? false);
    $existingFutureFollowup = $existingFutureFollowup ?? null;
    $inModal = ! empty($inModal);

    $sourceCatalog = \Modules\LeadManagement\Services\ManualCallLogWrapupService::callSourceCatalog();
    $directionCatalog = \Modules\LeadManagement\Services\ManualCallLogWrapupService::callDirectionCatalog();
    $formatCatalog = \Modules\LeadManagement\Services\ManualCallLogWrapupService::callFormatCatalog();
    $callStatusCatalog = \Modules\LeadManagement\Services\CallWrapupService::callStatusCatalog();
    $calledFromPresets = \Modules\LeadManagement\Services\ManualCallLogWrapupService::calledFromNumberPresets(auth()->user());
    $staffOptions = \Modules\LeadManagement\Services\ManualCallLogWrapupService::activeStaffOptions();

    $defaultSource = \Modules\LeadManagement\Services\ManualCallLogWrapupService::normalizeCallSource(
        (string) old('call_medium', \Modules\LeadManagement\Services\ManualCallLogWrapupService::SOURCE_WHATSAPP)
    );
    $defaultDirection = (string) old('call_direction', \Modules\LeadManagement\Services\ManualCallLogWrapupService::DIRECTION_OUTBOUND);
    $defaultFormat = \Modules\LeadManagement\Services\ManualCallLogWrapupService::normalizeCallFormat(
        (string) old('call_format', \Modules\LeadManagement\Services\ManualCallLogWrapupService::FORMAT_SINGLE)
    );
    $defaultCallStatus = (string) old('call_status', \Modules\LeadManagement\Services\CallWrapupService::CALL_STATUS_CONNECTED);
    $defaultCalledPartyType = (string) old('called_party_type', 'customer');
    $defaultCalledFrom = (string) old('called_from_number', $calledFromPresets[0]['number'] ?? '');
    $oldConfJson = (string) old('conference_participants_json', '');
    $minRemarks = \Modules\LeadManagement\Services\CallWrapupService::MIN_REMARKS;

    $waCtx = is_array($whatsappContext ?? null) ? $whatsappContext : [];
    $waApplicable = ! empty($waCtx['applicable']);
    $waSessionOpen = ! empty($waCtx['session_open']);
    $waAlreadySent = ! empty($waCtx['already_sent']);
    $waCloudConfigured = ! empty($waCtx['cloud_configured']);
    $waDefaultMode = (string) old(
        'whatsapp_mode',
        $waAlreadySent ? 'already_sent' : ($waCloudConfigured ? 'send' : 'skip')
    );
    $waDefaultSendType = (string) old('whatsapp_send_type', $waSessionOpen ? 'text' : 'template');
    $waSkipReasons = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::SKIP_REASONS;
    $waMinMsg = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::MIN_MESSAGE_LENGTH;
    $waMinOther = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::MIN_OTHER_SKIP_DETAILS;

    $oldNoNewFollowup = old('call_log_form') ? (bool) old('no_new_followup') : (! $followupRequiredByDefault && ! empty($existingFutureFollowup));
@endphp

<div class="modal fade manual-call-log-modal"
     id="addCallLogModal"
     tabindex="-1"
     aria-labelledby="addCallLogModalLabel"
     aria-hidden="true"
     data-provider-search-url="{{ $providerSearchUrl ?? route('admin.lead.search-providers') }}"
     data-has-errors="{{ ($errors->any() && old('call_log_form')) ? '1' : '0' }}"
     data-old-mode="{{ old('call_log_mode', 'add') }}"
     data-old-followup-id="{{ old('call_log_followup_id') }}"
     data-entity-type="{{ $entityType }}"
     data-default-called-from="{{ $calledFromPresets[0]['number'] ?? '' }}"
     data-customer-name="{{ $customerName ?: $customerLabel }}"
     data-customer-phone="{{ $customerPhone }}"
     data-staff-options="{{ json_encode($staffOptions) }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="call-wrapup__section-icon is-info" aria-hidden="true">
                        <span class="material-icons">add_call</span>
                    </span>
                    <div>
                        <h5 class="modal-title mb-0" id="addCallLogModalLabel">{{ translate('Add_Call_Log') }}</h5>
                        <div class="small text-muted" id="mcl-modal-subtitle">Log WhatsApp or Direct call wrap-up details</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
            </div>

            <form method="POST"
                  action="{{ $storeUrl }}"
                  enctype="multipart/form-data"
                  id="add-call-log-form"
                  class="manual-call-log-form"
                  data-store-url="{{ $storeUrl }}"
                  data-update-url-template="{{ $updateUrlTemplate }}"
                  data-min-remarks="{{ $minRemarks }}"
                  data-can-schedule-followup="{{ $canScheduleFollowup ? '1' : '0' }}"
                  data-followup-required="{{ $followupRequiredByDefault ? '1' : '0' }}"
                  data-has-future-followup="{{ ! empty($existingFutureFollowup) ? '1' : '0' }}"
                  data-entity-type="{{ $entityType }}"
                  data-default-no-followup="{{ (! $followupRequiredByDefault && ! empty($existingFutureFollowup)) ? '1' : '0' }}"
                  data-label-add-title="{{ translate('Add_Call_Log') }}"
                  data-label-edit-title="{{ translate('Edit_Call_Log') }}"
                  data-label-add-submit="{{ translate('Add_Call_Log') }}"
                  data-label-edit-submit="{{ translate('Update') }}"
                  data-label-current-recording="{{ translate('Current_recording') }}"
                  data-label-replace-recording="{{ translate('Upload_new_recording_to_replace') }}">
                @csrf
                <input type="hidden" name="call_log_form" value="1">
                <input type="hidden" name="call_log_mode" id="call-log-mode-input" value="{{ old('call_log_mode', 'add') }}">
                <input type="hidden" name="call_log_followup_id" id="call-log-followup-id-input" value="{{ old('call_log_followup_id') }}">
                <input type="hidden" name="_method" id="call-log-method-input" value="PUT" disabled>
                @if($inModal)
                    <input type="hidden" name="in_modal" value="1">
                @endif

                <div class="modal-body mcl-body">
                    @if($errors->has('whatsapp'))
                        <div class="alert alert-danger py-2 px-3 small mb-0">
                            {{ $errors->first('whatsapp') }}
                        </div>
                    @endif

                    {{-- 1. CALL SOURCE & DIRECTION (separate boxes) --}}
                    <div class="mcl-box-grid">
                        <div class="mcl-box">
                            <label class="mcl-label">Call source <span class="call-wrapup__req">*</span></label>
                            <input type="hidden" name="call_medium" id="mcl-call-medium" value="{{ $defaultSource }}">
                            <div class="mcl-pill-group" role="group" aria-label="Call source">
                                @foreach($sourceCatalog as $sOpt)
                                    @php $sActive = $sOpt['key'] === $defaultSource; @endphp
                                    <button type="button"
                                            class="mcl-pill-btn{{ $sActive ? ' is-active' : '' }}"
                                            data-mcl-medium="{{ $sOpt['key'] }}"
                                            aria-pressed="{{ $sActive ? 'true' : 'false' }}">
                                        <span class="material-icons" aria-hidden="true">{{ $sOpt['icon'] }}</span>
                                        <span>{{ $sOpt['short_label'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                            @error('call_medium')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mcl-box">
                            <label class="mcl-label">Direction <span class="call-wrapup__req">*</span></label>
                            <input type="hidden" name="call_direction" id="mcl-call-direction" value="{{ $defaultDirection }}">
                            <div class="mcl-pill-group" role="group" aria-label="Call direction">
                                @foreach($directionCatalog as $dOpt)
                                    @php $dActive = $dOpt['key'] === $defaultDirection; @endphp
                                    <button type="button"
                                            class="mcl-pill-btn{{ $dActive ? ' is-active' : '' }}"
                                            data-mcl-direction="{{ $dOpt['key'] }}"
                                            aria-pressed="{{ $dActive ? 'true' : 'false' }}">
                                        <span class="material-icons" aria-hidden="true">{{ $dOpt['icon'] }}</span>
                                        <span>{{ $dOpt['label'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                            @error('call_direction')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    {{-- 2. NUMBER CALLED FROM (separate box) --}}
                    <div class="mcl-box">
                        <div class="mcl-from-head">
                            <label class="mcl-label mb-0" for="mcl-called-from-number">
                                Number called from <span class="call-wrapup__req">*</span>
                            </label>
                            @if(!empty($calledFromPresets))
                                <div class="mcl-from-presets" role="group" aria-label="Quick-pick phone numbers">
                                    @foreach($calledFromPresets as $preset)
                                        <button type="button"
                                                class="mcl-preset-chip{{ $defaultCalledFrom === $preset['number'] ? ' is-active' : '' }}"
                                                data-mcl-from-preset="{{ $preset['number'] }}">
                                            <span>{{ $preset['label'] }}</span>
                                            <span class="mcl-preset-chip__num">{{ $preset['number'] }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        <input type="text"
                               name="called_from_number"
                               id="mcl-called-from-number"
                               class="form-control mt-2"
                               value="{{ $defaultCalledFrom }}"
                               maxlength="32"
                               required
                               placeholder="Enter phone number used to make or receive this call (e.g. +918899881555)">
                        @error('called_from_number')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- 3. CALL FORMAT: SINGLE PERSON VS CONFERENCE (separate box) --}}
                    <div class="mcl-box">
                        <label class="mcl-label">Call format <span class="call-wrapup__req">*</span></label>
                        <input type="hidden" name="call_format" id="mcl-call-format" value="{{ $defaultFormat }}">
                        <div class="mcl-pill-group" role="group" aria-label="Call format">
                            @foreach($formatCatalog as $fOpt)
                                @php $fActive = $fOpt['key'] === $defaultFormat; @endphp
                                <button type="button"
                                        class="mcl-pill-btn{{ $fActive ? ' is-active' : '' }}"
                                        data-mcl-format="{{ $fOpt['key'] }}"
                                        aria-pressed="{{ $fActive ? 'true' : 'false' }}">
                                    <span class="material-icons" aria-hidden="true">{{ $fOpt['icon'] }}</span>
                                    <span>{{ $fOpt['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                        @error('call_format')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- 4A. SINGLE PERSON PARTICIPANT BOX --}}
                    <div id="mcl-single-panel" class="mcl-box" @if($defaultFormat === 'conference') hidden @endif>
                        <label class="mcl-label">{{ translate('Who_You_Called') }} <span class="call-wrapup__req">*</span></label>
                        <div class="mcl-pill-group mb-2" role="radiogroup" aria-label="{{ translate('Who_You_Called') }}">
                            @foreach([
                                'customer' => ['label' => $customerLabel, 'icon' => 'person'],
                                'provider' => ['label' => translate('Provider'), 'icon' => 'engineering'],
                                'other' => ['label' => translate('Other'), 'icon' => 'dialpad'],
                            ] as $partyType => $partyMeta)
                                @php $pActive = $defaultCalledPartyType === $partyType; @endphp
                                <label class="mcl-party-pill{{ $pActive ? ' is-active' : '' }}" for="call-log-party-{{ $partyType }}">
                                    <input class="mcl-sr-radio js-call-log-party-type"
                                           type="radio"
                                           name="called_party_type"
                                           id="call-log-party-{{ $partyType }}"
                                           value="{{ $partyType }}"
                                           {{ $pActive ? 'checked' : '' }}>
                                    <span class="material-icons" aria-hidden="true">{{ $partyMeta['icon'] }}</span>
                                    <span>{{ $partyMeta['label'] }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('called_party_type')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror

                        <div class="call-log-party-panel call-log-party-panel--customer {{ $defaultCalledPartyType === 'customer' ? '' : 'd-none' }}">
                            <div class="mcl-customer-summary">
                                <div>
                                    <span class="mcl-customer-summary__k">{{ $customerLabel }}</span>
                                    <strong>{{ $customerName ?: '—' }}</strong>
                                </div>
                                <div>
                                    <span class="mcl-customer-summary__k">{{ translate('Phone') }}</span>
                                    <strong>{{ $customerPhone ?: '—' }}</strong>
                                </div>
                            </div>
                        </div>

                        <div class="call-log-party-panel call-log-party-panel--provider {{ $defaultCalledPartyType === 'provider' ? '' : 'd-none' }}">
                            <label class="form-label small text-muted mb-1" for="call-log-provider-select">{{ translate('Select_Provider') }}</label>
                            <select name="called_provider_id"
                                    id="call-log-provider-select"
                                    class="form-control js-select"
                                    data-placeholder="{{ translate('Search_provider_by_name_or_phone') }}"
                                    data-dropdown-parent="#addCallLogModal"
                                    data-selected="{{ old('called_provider_id') }}">
                                <option value="">{{ translate('Select_Provider') }}</option>
                            </select>
                            @error('called_provider_id')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                            <div id="call-log-provider-preview" class="small text-muted mt-2 d-none"></div>
                        </div>

                        <div class="call-log-party-panel call-log-party-panel--other {{ $defaultCalledPartyType === 'other' ? '' : 'd-none' }}">
                            <div class="mcl-row-2">
                                <div>
                                    <label class="form-label small text-muted mb-1" for="call-log-other-name">{{ translate('Name') }}</label>
                                    <input type="text"
                                           name="called_name"
                                           id="call-log-other-name"
                                           class="form-control"
                                           value="{{ old('called_name') }}"
                                           maxlength="255">
                                    @error('called_name')
                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div>
                                    <label class="form-label small text-muted mb-1" for="call-log-other-number">{{ translate('Phone') }}</label>
                                    <input type="text"
                                           name="called_number"
                                           id="call-log-other-number"
                                           class="form-control"
                                           value="{{ old('called_number') }}"
                                           maxlength="32">
                                    @error('called_number')
                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 4B. CONFERENCE PARTICIPANTS BOX --}}
                    <div id="mcl-conf-panel" class="mcl-box mcl-conf-panel" @if($defaultFormat !== 'conference') hidden @endif>
                        <input type="hidden"
                               name="conference_participants_json"
                               id="mcl-conf-participants-json"
                               value="{{ $oldConfJson }}">

                        <div class="mcl-conf-head">
                            <span class="mcl-conf-title">
                                <span class="material-icons" aria-hidden="true">groups</span>
                                <span>Conference between who <span class="call-wrapup__req">*</span></span>
                            </span>
                            <span id="mcl-conf-count-badge" class="mcl-conf-count">2 participants</span>
                        </div>

                        <label class="mcl-conf-customer-toggle" for="mcl-conf-include-customer">
                            <input type="checkbox" id="mcl-conf-include-customer" checked>
                            <span class="material-icons" aria-hidden="true">person</span>
                            <span class="mcl-conf-customer-info">
                                <strong>{{ $customerLabel }}: {{ $customerName ?: '—' }}</strong>
                                @if($customerPhone !== '')
                                    <span class="text-muted">{{ $customerPhone }}</span>
                                @endif
                            </span>
                            <span class="mcl-conf-customer-tag">Included</span>
                        </label>

                        <div id="mcl-conf-rows" class="mcl-conf-rows"></div>

                        <div class="mcl-conf-add-bar">
                            <span class="mcl-conf-add-label">Add participant:</span>
                            <button type="button" class="mcl-conf-add-btn" data-mcl-conf-add="provider">
                                <span class="material-icons" aria-hidden="true">engineering</span>
                                <span>+ Provider</span>
                            </button>
                            <button type="button" class="mcl-conf-add-btn" data-mcl-conf-add="staff">
                                <span class="material-icons" aria-hidden="true">badge</span>
                                <span>+ Staff</span>
                            </button>
                            <button type="button" class="mcl-conf-add-btn" data-mcl-conf-add="other">
                                <span class="material-icons" aria-hidden="true">person_add</span>
                                <span>+ Other</span>
                            </button>
                        </div>
                        @error('conference_participants')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                        @error('conference_participants_json')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- 5. WHEN YOU CALLED & DURATION (separate boxes) --}}
                    <div class="mcl-box-grid">
                        <div class="mcl-box">
                            <label class="mcl-label" for="call-log-called-at-input">{{ translate('When_You_Called') }} <span class="call-wrapup__req">*</span></label>
                            <input type="datetime-local"
                                   name="called_at"
                                   id="call-log-called-at-input"
                                   class="form-control"
                                   value="{{ old('called_at', now()->format('Y-m-d\TH:i')) }}"
                                   required>
                            @error('called_at')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mcl-box">
                            <label class="mcl-label">{{ translate('Duration') }} <span class="text-muted fw-normal">(optional)</span></label>
                            <div class="mcl-duration-pair">
                                <div class="input-group input-group-sm">
                                    <input type="number"
                                           name="call_duration_minutes"
                                           id="mcl-duration-min"
                                           class="form-control"
                                           min="0"
                                           max="600"
                                           placeholder="0"
                                           value="{{ old('call_duration_minutes') }}">
                                    <span class="input-group-text">min</span>
                                </div>
                                <div class="input-group input-group-sm">
                                    <input type="number"
                                           name="call_duration_seconds"
                                           id="mcl-duration-sec"
                                           class="form-control"
                                           min="0"
                                           max="59"
                                           placeholder="0"
                                           value="{{ old('call_duration_seconds') }}">
                                    <span class="input-group-text">sec</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 6. CALL STATUS (separate box) --}}
                    <div class="mcl-box call-wrapup__status-box" id="mcl-call-status-box">
                        <input type="hidden" id="mcl-call-status" name="call_status" value="{{ $defaultCallStatus }}">
                        <div class="call-wrapup__status-head">
                            <span class="call-wrapup__status-label">Call status <span class="call-wrapup__req">*</span></span>
                            <span id="mcl-remarks-count" class="call-wrapup__counter">0 / {{ $minRemarks }} min</span>
                        </div>
                        <div class="call-wrapup__status-pills" role="group" aria-label="Call status">
                            @foreach($callStatusCatalog as $stOpt)
                                @php $stActive = $stOpt['key'] === $defaultCallStatus; @endphp
                                <button type="button"
                                        class="call-wrapup__status-btn is-{{ $stOpt['tone'] }}{{ $stActive ? ' is-active' : '' }}"
                                        data-mcl-call-status="{{ $stOpt['key'] }}"
                                        data-requires-remarks="{{ ! empty($stOpt['requires_remarks']) ? '1' : '0' }}"
                                        data-default-remark="{{ $stOpt['default_remark'] }}"
                                        data-default-followup="{{ $stOpt['default_followup_reason'] }}"
                                        aria-pressed="{{ $stActive ? 'true' : 'false' }}">
                                    <span class="material-icons" aria-hidden="true">{{ $stOpt['icon'] }}</span>
                                    <span>{{ $stOpt['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- 7. REMARKS (separate box) --}}
                    <div class="mcl-box call-wrapup__field">
                        <label for="mcl-remarks">
                            <span>{{ translate('What_happened_on_this_call') }}</span>
                            <span class="call-wrapup__req">*</span>
                        </label>
                        <textarea name="remarks"
                                  id="mcl-remarks"
                                  class="form-control"
                                  rows="3"
                                  maxlength="1000"
                                  minlength="{{ $minRemarks }}"
                                  required
                                  data-autofilled="0"
                                  placeholder="{{ translate('Write_what_happened_on_the_call') }}">{{ old('remarks') }}</textarea>
                        <p id="mcl-remarks-hint"
                           class="call-wrapup__hint"
                           data-hint-connected="{{ translate('Call_wrapup_remarks_hint') }}"
                           data-hint-autofill="Autofilled from selected call status — edit or add details if needed.">{{ translate('Call_wrapup_remarks_hint') }}</p>
                        @error('remarks')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- 8. VOICE RECORDING (separate box — Optional for WhatsApp; Required for connected Direct calls) --}}
                    <div class="mcl-box call-wrapup__field" id="mcl-recording-field">
                        <div class="mcl-rec-head">
                            <label for="call-log-recording-input" class="mb-0">
                                {{ translate('Voice_Recording') }}
                                <span id="mcl-rec-req-star" class="call-wrapup__req" hidden>*</span>
                            </label>
                            <span id="mcl-rec-badge" class="mcl-rec-badge is-optional">Optional for WhatsApp calls</span>
                        </div>
                        <div id="call-log-current-recording" class="small text-muted mb-1 d-none"></div>
                        <input type="file"
                               name="recording"
                               id="call-log-recording-input"
                               class="form-control form-control-sm"
                               accept="audio/*,video/mp4,.mp3,.wav,.webm,.ogg,.m4a,.aac,.mp4">
                        <p class="call-wrapup__hint" id="mcl-rec-hint">{{ translate('Upload_call_recording_optional_max_10MB') }}</p>
                        @error('recording')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- 5. NEXT FOLLOW-UP (shown on Add mode for open leads/bookings) --}}
                    @if($canScheduleFollowup)
                        <div class="call-wrapup__followup-box" id="mcl-followup-box">
                            <div class="call-wrapup__followup-head">
                                <span class="call-wrapup__followup-title">
                                    {{ translate('Next_follow_up') }}
                                    @if($existingFutureFollowup)
                                        <span class="call-wrapup__followup-current">Scheduled: {{ $existingFutureFollowup }}</span>
                                    @endif
                                </span>
                                <label class="call-wrapup__toggle" for="mcl-no-followup">
                                    <input type="checkbox"
                                           id="mcl-no-followup"
                                           name="no_new_followup"
                                           value="1"
                                           autocomplete="off"
                                           {{ $oldNoNewFollowup ? 'checked' : '' }}>
                                    <span>{{ translate('No_new_followup_needed') }}</span>
                                </label>
                            </div>

                            <div class="call-wrapup__followup-fields" id="mcl-followup-row" @if($oldNoNewFollowup) hidden @endif>
                                <div class="call-wrapup__followup-presets" role="group" aria-label="Quick follow-up schedule">
                                    <span class="call-wrapup__followup-presets-label">Quick retry:</span>
                                    <button type="button" class="call-wrapup__preset-btn" data-mcl-followup-preset="30m">+30 min</button>
                                    <button type="button" class="call-wrapup__preset-btn" data-mcl-followup-preset="1h">+1 hr</button>
                                    <button type="button" class="call-wrapup__preset-btn" data-mcl-followup-preset="3h">+3 hrs</button>
                                    <button type="button" class="call-wrapup__preset-btn" data-mcl-followup-preset="tomorrow_11">Tomorrow 11 AM</button>
                                </div>
                                <div class="mcl-followup-grid">
                                    <div class="call-wrapup__field call-wrapup__field--datetime">
                                        <label for="mcl-followup-at">{{ translate('Date_&_Time') }} <span class="call-wrapup__req">*</span></label>
                                        <input id="mcl-followup-at"
                                               type="datetime-local"
                                               name="next_followup_at"
                                               class="form-control"
                                               value="{{ old('next_followup_at', '') }}">
                                        @error('next_followup_at')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="call-wrapup__field">
                                        <label for="mcl-followup-reason">{{ translate('What_needs_to_be_done') }} <span class="call-wrapup__req">*</span></label>
                                        @if($entityType === 'lead' && !empty($leadProgress))
                                            @include('leadmanagement::admin.leads.progress._action-picker', ['target' => 'mcl-followup-reason'])
                                        @endif
                                        <textarea id="mcl-followup-reason"
                                                  name="next_followup_reason"
                                                  class="form-control"
                                                  rows="2"
                                                  maxlength="1000"
                                                  placeholder="{{ translate('What_to_do_on_next_follow_up_placeholder') }}">{{ old('next_followup_reason', '') }}</textarea>
                                        @error('next_followup_reason')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <p id="mcl-no-followup-hint" class="call-wrapup__followup-skip-note" @if(!$oldNoNewFollowup) hidden @endif>
                                @if($existingFutureFollowup)
                                    Existing follow-up ({{ $existingFutureFollowup }}) will be kept unchanged.
                                @else
                                    {{ translate('Close_record_before_skipping_followup') }}
                                @endif
                            </p>
                            <div id="mcl-close-required" class="call-wrapup__followup-close" hidden>
                                <p>{{ $entityType === 'booking' ? translate('Open_booking_close_before_skipping_followup') : translate('Open_lead_close_before_skipping_followup') }}</p>
                            </div>
                        </div>
                    @endif

                    {{-- 6. WHATSAPP UPDATE TO CUSTOMER / LEAD USER (shown in Add mode when customer is included) --}}
                    <div id="mcl-wa-readonly-note" class="mcl-wa-readonly d-none"></div>

                    @if($waApplicable)
                        <div id="mcl-wa-box"
                             class="call-wrapup__wa-box {{ $waAlreadySent ? 'is-sent' : ($waSessionOpen ? 'is-open' : 'is-template') }}"
                             data-wa-eligible="1"
                             data-wa-session-open="{{ $waSessionOpen ? '1' : '0' }}"
                             data-wa-already-sent="{{ $waAlreadySent ? '1' : '0' }}"
                             data-wa-cloud-configured="{{ $waCloudConfigured ? '1' : '0' }}"
                             data-wa-default-mode="{{ $waAlreadySent ? 'already_sent' : ($waCloudConfigured ? 'send' : 'skip') }}"
                             data-wa-default-send-type="{{ $waSessionOpen ? 'text' : 'template' }}"
                             data-wa-templates-url="{{ $whatsappTemplatesUrl }}"
                             data-wa-draft-url="{{ $whatsappDraftUrl }}"
                             data-wa-customer-name="{{ $waCtx['friendly_name'] ?? '' }}"
                             data-wa-phone="{{ $waCtx['phone'] ?? '' }}"
                             data-wa-service-name="{{ $waCtx['service_name'] ?? '' }}"
                             data-wa-callback-time="{{ $waCtx['callback_time'] ?? '' }}"
                             data-wa-preferred-template="{{ $waCtx['preferred_template'] ?? 'customer_call_followup_summary' }}"
                             data-wa-min-msg="{{ $waMinMsg }}"
                             data-wa-min-other="{{ $waMinOther }}"
                             @if($defaultFormat === 'single' && $defaultCalledPartyType !== 'customer') hidden @endif>
                            <input type="hidden" id="mcl-wa-mode" name="whatsapp_mode" value="{{ $waDefaultMode }}">
                            <input type="hidden" id="mcl-wa-send-type" name="whatsapp_send_type" value="{{ $waDefaultSendType }}">

                            <div class="call-wrapup__wa-head">
                                <div class="call-wrapup__wa-title">
                                    <span class="material-icons" aria-hidden="true">chat</span>
                                    <strong>WhatsApp update to {{ $entityType === 'lead' ? 'lead user / customer' : 'customer' }}</strong>
                                    @if(!empty($waCtx['phone']))
                                        <span class="call-wrapup__wa-recipient" title="Message will be sent to this number">
                                            <span class="material-icons" aria-hidden="true">{{ !empty($waCtx['recipient_name']) ? 'person' : 'phone_iphone' }}</span>
                                            @if(!empty($waCtx['recipient_name']))
                                                <span class="call-wrapup__wa-recipient-name" title="{{ $waCtx['recipient_name'] }}">{{ $waCtx['recipient_name'] }}</span>
                                                <span aria-hidden="true">·</span>
                                            @endif
                                            <span class="call-wrapup__wa-recipient-phone">{{ $waCtx['phone'] }}</span>
                                        </span>
                                    @endif
                                    @if($waAlreadySent)
                                        <span class="call-wrapup__chip is-ok">Already sent · {{ $waCtx['already_sent_at'] }}</span>
                                    @elseif(!$waCloudConfigured)
                                        <span class="call-wrapup__chip is-need">API not configured</span>
                                    @elseif($waSessionOpen)
                                        <span class="call-wrapup__chip is-ok">24h window open</span>
                                    @else
                                        <span class="call-wrapup__chip is-need">24h closed · Template only</span>
                                    @endif
                                </div>

                                @if($waCloudConfigured)
                                    <div class="call-wrapup__wa-tabs" role="group" aria-label="WhatsApp action">
                                        @if($waAlreadySent)
                                            <button type="button" class="call-wrapup__wa-tab{{ $waDefaultMode === 'already_sent' ? ' is-active' : '' }}" data-mcl-wa-switch="already_sent">Keep sent</button>
                                            <button type="button" class="call-wrapup__wa-tab{{ $waDefaultMode === 'send' ? ' is-active' : '' }}" data-mcl-wa-switch="send">Send another</button>
                                        @else
                                            <button type="button" class="call-wrapup__wa-tab{{ $waDefaultMode === 'send' ? ' is-active' : '' }}" data-mcl-wa-switch="send">Send WhatsApp</button>
                                            <button type="button" class="call-wrapup__wa-tab{{ $waDefaultMode === 'skip' ? ' is-active' : '' }}" data-mcl-wa-switch="skip">Skip</button>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            @if($waAlreadySent)
                                <div id="mcl-wa-already-pane" class="call-wrapup__wa-already" @if($waDefaultMode !== 'already_sent') hidden @endif>
                                    <span>Outbound WhatsApp already sent at <strong>{{ $waCtx['already_sent_at'] }}</strong>.</span>
                                    @if(!empty($waCtx['already_sent_snippet']))
                                        <div class="call-wrapup__wa-snippet">"{{ $waCtx['already_sent_snippet'] }}"</div>
                                    @endif
                                </div>
                            @endif

                            @if($waCloudConfigured)
                                <div id="mcl-wa-send-pane" class="call-wrapup__wa-pane" @if($waDefaultMode !== 'send') hidden @endif>
                                    @if($waSessionOpen)
                                        <div class="call-wrapup__wa-sendtype-bar">
                                            <span class="call-wrapup__wa-sendtype-label">Message type</span>
                                            <div class="call-wrapup__wa-tabs" role="group" aria-label="WhatsApp message type">
                                                <button type="button" class="call-wrapup__wa-tab{{ $waDefaultSendType === 'text' ? ' is-active' : '' }}" data-mcl-wa-sendtype="text">Free text</button>
                                                <button type="button" class="call-wrapup__wa-tab{{ $waDefaultSendType === 'template' ? ' is-active' : '' }}" data-mcl-wa-sendtype="template">Meta template</button>
                                            </div>
                                        </div>

                                        <div id="mcl-wa-text-subpane" class="call-wrapup__wa-subpane" @if($waDefaultSendType !== 'text') hidden @endif>
                                            <div class="call-wrapup__wa-toolbar">
                                                <label for="mcl-wa-message">Message to {{ $waCtx['phone'] ?: 'customer' }} <span class="call-wrapup__req">*</span></label>
                                                <div class="call-wrapup__wa-tools">
                                                    <span id="mcl-wa-msg-count" class="call-wrapup__counter">0 / {{ $waMinMsg }} min</span>
                                                    <button type="button" id="mcl-wa-draft-btn" class="btn call-wrapup__btn-ghost call-wrapup__wa-draft-btn">
                                                        <span class="material-icons" aria-hidden="true">auto_awesome</span>
                                                        Draft from remarks
                                                    </button>
                                                </div>
                                            </div>
                                            <textarea id="mcl-wa-message"
                                                      name="whatsapp_message"
                                                      class="form-control"
                                                      rows="3"
                                                      maxlength="1500"
                                                      placeholder="Write a polite customer summary of what was discussed on this call…">{{ old('whatsapp_message', $waCtx['default_draft'] ?? '') }}</textarea>
                                        </div>
                                    @endif

                                    <div id="mcl-wa-template-subpane" class="call-wrapup__wa-subpane" @if($waSessionOpen && $waDefaultSendType === 'text') hidden @endif>
                                        <input type="hidden" id="mcl-wa-template" name="whatsapp_template_name" value="{{ old('whatsapp_template_name', '') }}">
                                        <input type="hidden" id="mcl-wa-template-lang" name="whatsapp_template_language" value="{{ old('whatsapp_template_language', 'en') }}">

                                        <div id="mcl-wa-tpl-selected" class="call-wrapup__wa-tpl-selected" hidden>
                                            <div class="call-wrapup__wa-tpl-selected-info">
                                                <span class="material-icons" aria-hidden="true">description</span>
                                                <div class="call-wrapup__wa-tpl-selected-text">
                                                    <strong id="mcl-wa-tpl-selected-title"></strong>
                                                    <span id="mcl-wa-tpl-selected-meta"></span>
                                                </div>
                                            </div>
                                            <button type="button" id="mcl-wa-tpl-change-btn" class="btn call-wrapup__btn-ghost call-wrapup__wa-tpl-change-btn">
                                                <span class="material-icons" aria-hidden="true">swap_horiz</span>
                                                Choose another
                                            </button>
                                        </div>

                                        <div id="mcl-wa-tpl-picker" class="call-wrapup__wa-tpl-picker">
                                            <div class="call-wrapup__wa-tpl-picker-head">
                                                <div class="call-wrapup__wa-tpl-search-wrap">
                                                    <span class="material-icons" aria-hidden="true">search</span>
                                                    <input type="search"
                                                           id="mcl-wa-tpl-search"
                                                           class="form-control call-wrapup__wa-tpl-search"
                                                           placeholder="Search approved Meta templates by name or message text…"
                                                           autocomplete="off">
                                                </div>
                                                <div class="call-wrapup__wa-tpl-filters-row">
                                                    <div class="call-wrapup__wa-tpl-filters" role="group" aria-label="Template group">
                                                        <button type="button" class="call-wrapup__wa-filter-pill is-active" data-mcl-wa-tpl-filter="recommended">Recommended</button>
                                                        <button type="button" class="call-wrapup__wa-filter-pill" data-mcl-wa-tpl-filter="customer">Customer</button>
                                                        <button type="button" class="call-wrapup__wa-filter-pill" data-mcl-wa-tpl-filter="all">All / Other</button>
                                                    </div>
                                                    <button type="button" id="mcl-wa-tpl-full-btn" class="call-wrapup__wa-view-toggle" aria-pressed="false" title="Expand or collapse all template messages at once">
                                                        <span class="material-icons" aria-hidden="true">subject</span>
                                                        <span>Full all</span>
                                                    </button>
                                                </div>
                                            </div>
                                            <div id="mcl-wa-tpl-list" class="call-wrapup__wa-tpl-list" role="listbox" aria-label="Approved WhatsApp templates">
                                                <div class="call-wrapup__wa-tpl-empty">Loading approved Meta templates…</div>
                                            </div>
                                        </div>

                                        <div id="mcl-wa-template-context" data-json="{{ json_encode($waCtx['template_context'] ?? null) }}" hidden></div>
                                        <div id="mcl-wa-template-status" class="call-wrapup__hint" hidden></div>
                                        <div id="mcl-wa-ctx-bar" hidden></div>
                                        <div id="mcl-wa-template-vars" class="call-wrapup__wa-vars" hidden></div>
                                        <div id="mcl-wa-template-preview-wrap" class="call-wrapup__wa-preview-wrap" hidden>
                                            <div class="call-wrapup__wa-preview-head">
                                                <span class="material-icons" aria-hidden="true">visibility</span>
                                                <span>WhatsApp preview · will send to <strong>{{ $waCtx['phone'] ?: 'customer' }}</strong></span>
                                            </div>
                                            <div id="mcl-wa-template-preview" class="call-wrapup__wa-preview"></div>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <div id="mcl-wa-skip-pane" class="call-wrapup__wa-pane" @if($waDefaultMode !== 'skip') hidden @endif>
                                <div class="call-wrapup__wa-skip-grid">
                                    <div class="call-wrapup__field">
                                        <label for="mcl-wa-skip-category">Why skip WhatsApp? <span class="call-wrapup__req">*</span></label>
                                        <select id="mcl-wa-skip-category" name="whatsapp_skip_category" class="form-select js-select js-select-manual" data-placeholder="Select reason">
                                            <option value="">Select reason</option>
                                            @foreach($waSkipReasons as $waSkipOpt)
                                                <option value="{{ $waSkipOpt }}" {{ old('whatsapp_skip_category') === $waSkipOpt ? 'selected' : '' }}>{{ $waSkipOpt }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="call-wrapup__field">
                                        <label for="mcl-wa-skip-details">Details <span id="mcl-wa-skip-details-req" class="call-wrapup__req" hidden>*</span></label>
                                        <input type="text"
                                               id="mcl-wa-skip-details"
                                               name="whatsapp_skip_details"
                                               class="form-control"
                                               maxlength="300"
                                               value="{{ old('whatsapp_skip_details', '') }}"
                                               placeholder="Short note (required for Other)">
                                    </div>
                                </div>
                                <p class="call-wrapup__hint">WhatsApp skips on customer calls are tracked in the manager digest.</p>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="modal-footer border-top">
                    <span id="mcl-missing-hint" class="mcl-missing-hint"></span>
                    <div class="mcl-footer-actions">
                        <button type="button"
                                class="btn call-wrapup__btn-ghost"
                                data-bs-dismiss="modal">
                            {{ translate('Cancel') }}
                        </button>
                        <button type="submit" class="btn btn--primary mcl-submit-btn" id="call-log-submit-btn">
                            {{ translate('Add_Call_Log') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
