@php
    $showingDeleted = $showingDeleted ?? false;
@endphp
@foreach($calls as $call)
    @php
        $contactMark = $contactMarks[$call->id] ?? null;
        $needsCallback = ! $showingDeleted && isset($awaitingCallbackIds[$call->id]) && $contactMark === null;
        $deleteLabel = $call->customer_phone ?: ($call->cdr_uuid ?: ('#'.$call->id));
        $wrapupStatus = $call->wrapupStatus();
        $wrapupCallStatusMeta = $wrapupStatus === 'wrapped' ? $call->wrapupCallStatusMeta() : null;
        $wrapupCallStatusIsNonConnected = $wrapupCallStatusMeta !== null && empty($wrapupCallStatusMeta['requires_remarks']);
        $currentUserId = auth()->id() ? (string) auth()->id() : '';
        $canWrapCall = ! $showingDeleted
            && $wrapupStatus === 'pending'
            && (is_super_admin() || $call->employee_user_id === null || (string) $call->employee_user_id === $currentUserId);
        $canEditWrapup = ! $showingDeleted
            && $wrapupStatus === 'wrapped'
            && (is_super_admin()
                || $call->employee_user_id === null
                || (string) $call->employee_user_id === $currentUserId
                || auth()->user()?->can('lead_update'));
        $canRevertNotRelevant = ! $showingDeleted && $wrapupStatus === 'not_relevant';
        $wrapupTooltip = match ($wrapupStatus) {
            'not_relevant' => trim((string) ($call->wrapup_skip_reason ?: translate('Not_relevant'))),
            'wrapped' => trim(implode(' · ', array_filter([
                $wrapupCallStatusMeta['label'] ?? null,
                trim((string) ($call->wrapup_remarks ?: '')),
            ]))) ?: translate('Wrapped'),
            'pending' => translate('This_call_is_not_finished_until_it_is_linked_and_updated'),
            default => translate('Wrap_up_not_required_for_this_call'),
        };
    @endphp
    <tr @class([
        'calls-row--needs-callback' => $needsCallback,
        'calls-row--contacted' => $contactMark && $contactMark->channel !== 'not_picked',
        'calls-row--not-picked' => $contactMark && $contactMark->channel === 'not_picked',
    ]) @if($needsCallback) title="{{ translate('Needs_callback') }}" @elseif($contactMark) title="{{ $contactMark->channelLabel() }}" @endif>
        @if(is_super_admin() && ! $showingDeleted)
            <td class="calls-select-cell" data-col="select" onclick="event.stopPropagation()">
                <input type="checkbox"
                       class="form-check-input calls-row-select"
                       value="{{ $call->id }}"
                       data-delete-label="{{ $deleteLabel }} · {{ $call->formatIst('started_at') }}"
                       aria-label="{{ translate('Select_call') }}">
            </td>
        @endif
        <td data-col="time" data-label="{{ translate('Time') }}">
            <span class="calls-card-only material-icons calls-card-meta-icon" aria-hidden="true">calendar_today</span>
            <a href="{{ route('admin.calls.show', $call) }}">
                {{ $call->formatIst('started_at') }}
            </a>
        </td>
        <td class="calls-mobile-break" aria-hidden="true"></td>
        <td data-col="phone" data-label="{{ translate('Phone') }}">
            <span class="calls-card-only calls-card-avatar" aria-hidden="true"><span class="material-icons">person</span></span>
            <span class="calls-phone-text">{{ $call->customer_phone ?: '—' }}</span>
            @if($call->customer_phone)
                <button type="button" class="calls-card-only calls-copy-phone" data-copy="{{ $call->customer_phone }}" aria-label="{{ translate('Copy') }}">
                    <span class="material-icons" aria-hidden="true">content_copy</span>
                </button>
            @endif
        </td>
        <td data-col="direction" data-label="{{ translate('Direction') }}">
            @php $normalizedDirection = strtoupper(trim((string) $call->direction)); @endphp
            @if($normalizedDirection === 'INBOUND')
                <span class="call-pill call-pill--in">
                    <span class="material-icons">call_received</span>
                    {{ translate('Inbound') }}<span class="calls-card-only"> {{ translate('Call') }}</span>
                </span>
            @elseif($normalizedDirection === 'OUTBOUND')
                <span class="call-pill call-pill--out">
                    <span class="material-icons">call_made</span>
                    {{ translate('Outbound') }}<span class="calls-card-only"> {{ translate('Call') }}</span>
                </span>
            @else
                {{ $call->directionLabel() }}
            @endif
        </td>
        <td data-col="employee" data-label="{{ translate('Employee') }}" title="{{ $call->staff_name }}" @class(['calls-mobile-empty' => blank($call->staff_name)])>
            <div class="calls-employee-cell">
                <span class="calls-employee-cell__name">{{ $call->staff_name ?: '—' }}</span>
                @if($call->relationLoaded('panelAudit') && $call->panelAudit)
                    @php
                        $auditMeta = \Modules\AdminModule\Entities\SuperfoneCallPanelAudit::statusMeta($call->panelAudit->audit_status);
                        $auditTone = in_array($auditMeta['tone'] ?? '', ['ok', 'bad', 'info'], true) ? $auditMeta['tone'] : 'warn';
                    @endphp
                    <span class="calls-audit-pill calls-audit-pill--{{ $auditTone }}"
                          title="Panel presence: {{ $call->panelAudit->presence_during_call }}{{ $call->panelAudit->matched_surface ? ' · '.$call->panelAudit->matched_surface : '' }}">
                        {{ $auditMeta['short'] }}
                    </span>
                @endif
            </div>
        </td>
        <td class="calls-result-cell" data-col="result" data-label="{{ translate('Result') }}">
            @php
                $outcome = $call->outcome ?: 'unknown';
                if ($outcome === 'missed' && $call->direction === 'OUTBOUND') {
                    $outcome = 'unanswered';
                }
                $outcomeIcon = match ($outcome) {
                    'answered' => 'call',
                    'missed' => 'phone_missed',
                    'unanswered' => 'call_end',
                    'other' => 'phone_disabled',
                    default => 'help_outline',
                };
                $outcomeClass = match ($outcome) {
                    'answered' => 'call-pill--answered',
                    'missed' => 'call-pill--missed',
                    'unanswered' => 'call-pill--unanswered',
                    'other' => 'call-pill--other',
                    default => 'call-pill--unknown',
                };
            @endphp
            <span class="calls-result-pills">
                <span class="call-pill {{ $outcomeClass }}">
                    <span class="material-icons">{{ $outcomeIcon }}</span>
                    {{ $call->outcomeLabel() }}
                </span>
                @if($needsCallback)
                    <span class="call-pill call-pill--needs-callback">
                        <span class="material-icons">phone_callback</span>
                        {{ translate('Needs_callback') }}
                    </span>
                @elseif($contactMark)
                    @php
                        $contactActor = $contactMark->actorName();
                        $contactWhen = $contactMark->formattedContactedAt();
                        $contactTooltip = implode(' · ', array_filter([
                            $contactMark->channelLabel(),
                            $contactActor !== '' ? translate('By').': '.$contactActor : null,
                            $contactWhen !== '' ? $contactWhen : null,
                            filled($contactMark->remarks) ? trim((string) $contactMark->remarks) : null,
                        ]));
                    @endphp
                    <span class="call-pill call-pill--contact-{{ $contactMark->channel }}" title="{{ $contactTooltip }}">
                        <span class="material-icons">{{ $contactMark->channelIcon() }}</span>
                        {{ $contactMark->channelLabel() }}@if($contactActor !== '') · {{ $contactActor }}@endif
                    </span>
                @endif
            </span>
            <a href="{{ route('admin.calls.show', $call) }}" class="calls-card-only calls-card-more" data-turbo="false" aria-label="{{ translate('view') }}">
                <span class="material-icons" aria-hidden="true">more_horiz</span>
            </a>
        </td>
        <td data-col="duration" data-label="{{ translate('Duration') }}">{{ $call->durationLabel() }}</td>
        <td class="calls-card-line">
            <span><span class="material-icons" aria-hidden="true">schedule</span>{{ translate('Duration') }}: {{ $call->durationLabel() }}</span>
            @if(filled($call->staff_name))
                <span><span class="material-icons" aria-hidden="true">person</span>{{ $call->staff_name }}</span>
            @endif
        </td>
        <td data-col="recording" data-label="{{ translate('Recording') }}">
            @if($call->hasRecording())
                <button type="button"
                        class="call-pill call-pill--rec calls-play-recording"
                        title="{{ translate('Play_recording') }}"
                        data-recording-url="{{ route('admin.calls.recording', $call) }}"
                        data-recording-title="{{ $call->customer_phone ?: translate('Recording') }}">
                    <span class="material-icons calls-desktop-only">mic</span>
                    <span class="material-icons calls-card-only">play_arrow</span>
                    <span class="calls-card-only">0:00 / {{ $call->durationLabel() }}</span>
                </button>
            @elseif($call->summary_text)
                <span class="call-pill call-pill--note" title="{{ $call->summary_text }}">
                    <span class="material-icons">sticky_note_2</span>
                    <span class="calls-card-only">{{ \Illuminate\Support\Str::limit($call->summary_text, 72) }}</span>
                </span>
            @else
                <span class="calls-card-only calls-card-notes"><span class="material-icons" aria-hidden="true">sticky_note_2</span>{{ translate('No_notes_yet') }}</span>
                <span class="calls-desktop-only text-muted">—</span>
            @endif
        </td>
        <td data-col="party" data-label="{{ translate('Customer_or_Provider') }}" @class(['calls-mobile-empty' => ! $call->provider && ! $call->customer])>
            @php
                $partyProvider = trim((string) ($call->provider->company_name ?? $call->provider->contact_person_name ?? ''));
                $partyCustomer = trim((string) (($call->customer->first_name ?? '').' '.($call->customer->last_name ?? '')));
            @endphp
            @if($call->provider)
                <span class="party-pill party-pill--provider" title="{{ $partyProvider }}">{{ translate('Provider') }}{{ $partyProvider !== '' ? ' · '.$partyProvider : '' }}</span>
            @elseif($call->customer)
                <span class="party-pill party-pill--customer" title="{{ $partyCustomer }}">{{ translate('Customer') }}{{ $partyCustomer !== '' ? ' · '.$partyCustomer : '' }}</span>
            @else
                <span class="text-muted">—</span>
            @endif
        </td>
        <td @class(['calls-lead-cell', 'calls-mobile-empty' => ! $call->lead]) data-col="lead" data-label="{{ translate('Lead') }}">
            @include('leadmanagement::admin.calls._lead_cell', [
                'call' => $call,
                'openBookings' => $bookingChoices[$call->id] ?? collect(),
                'rowsOnly' => $rowsOnly ?? false,
            ])
        </td>
        <td @class(['calls-booking-cell', 'calls-mobile-empty' => ! $call->booking]) data-col="booking" data-label="{{ translate('Booking') }}">
            @if($call->booking)
                @php $bookingStatus = (string) ($call->booking->booking_status ?: 'pending'); @endphp
                <a class="booking-chip booking-chip--{{ $bookingStatus }}" href="{{ route('admin.booking.details', [$call->booking_id, 'web_page' => 'details']) }}">
                    <span class="booking-chip__id">{{ $call->booking->readable_id ?: translate('Booking') }}</span>
                    <span class="booking-chip__status">{{ translate(ucfirst(str_replace('_', ' ', $bookingStatus))) }}</span>
                </a>
            @else
                <span class="text-muted">—</span>
            @endif
        </td>
        <td @class(['calls-mobile-empty' => $wrapupStatus === 'not_required']) data-col="wrapup" data-label="{{ translate('Wrap_up') }}">
            @if($wrapupStatus === 'wrapped')
                <span class="calls-wrapup-pills">
                    <span class="call-pill call-pill--wrapup-wrapped" title="{{ $wrapupTooltip }}">
                        <span class="material-icons" aria-hidden="true">check_circle</span>
                        {{ translate('Wrapped') }}
                    </span>
                    @if($wrapupCallStatusIsNonConnected)
                        <span class="call-pill call-pill--wrapup-status-warn" title="{{ $wrapupTooltip }}">
                            <span class="material-icons" aria-hidden="true">{{ $wrapupCallStatusMeta['icon'] }}</span>
                            {{ $wrapupCallStatusMeta['short_label'] }}
                        </span>
                    @endif
                </span>
            @elseif($wrapupStatus === 'not_relevant')
                <span class="call-pill call-pill--wrapup-not-relevant" title="{{ $wrapupTooltip }}">
                    <span class="material-icons" aria-hidden="true">do_not_disturb_on</span>
                    {{ translate('Not_relevant') }}
                </span>
            @elseif($wrapupStatus === 'pending')
                <span class="call-pill call-pill--wrapup-pending" title="{{ $wrapupTooltip }}">
                    <span class="material-icons" aria-hidden="true">schedule</span>
                    {{ translate('Pending') }}
                </span>
            @else
                <span class="text-muted" title="{{ $wrapupTooltip }}">—</span>
            @endif
        </td>
        <td class="calls-actions-cell" data-col="actions" data-label="{{ translate('Actions') }}">
            <div class="calls-actions-stack">
            @if($showingDeleted)
                <div class="calls-actions-primary">
                    <div class="calls-actions-primary-row">
                        <button type="button"
                                class="btn btn-success calls-link-lead-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#restoreCallModal"
                                data-action="{{ route('admin.calls.deleted.restore', $call->id) }}"
                                data-name="{{ $deleteLabel }}">
                            {{ translate('Restore') }}
                        </button>
                        <button type="button"
                                class="btn btn-outline-danger calls-link-lead-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#forceDeleteCallModal"
                                data-action="{{ route('admin.calls.deleted.force', $call->id) }}"
                                data-name="{{ $deleteLabel }}">
                            {{ translate('Delete_permanently') }}
                        </button>
                    </div>
                </div>
                <div class="calls-actions-icons">
                    <a href="{{ route('admin.calls.show', $call) }}"
                       class="btn btn-outline-secondary calls-view-btn"
                       data-turbo="false"
                       title="{{ translate('View') }}"
                       aria-label="{{ translate('View') }}">
                        <span class="material-icons" aria-hidden="true">visibility</span>
                        <span class="calls-card-only">{{ translate('View') }}</span>
                    </a>
                </div>
            @else
            @php
                $hasLeadActions = $canWrapCall || $canEditWrapup || $canRevertNotRelevant || $call->lead || $call->booking;
            @endphp
            @if($hasLeadActions)
            <div class="calls-actions-primary">
            <div class="calls-actions-primary-row">
            @if($canWrapCall)
                <button type="button"
                        class="btn btn--primary calls-link-lead-btn calls-wrap-call-btn"
                        data-call-wrapup-modal="{{ route('admin.calls.wrap-up.modal', $call) }}"
                        data-call-wrapup-id="{{ $call->id }}">
                    <span class="calls-card-only material-icons" aria-hidden="true">assignment_turned_in</span>
                    {{ translate('Wrap_call') }}
                </button>
            @endif
            @if($canEditWrapup)
                <button type="button"
                        class="btn btn-outline-secondary calls-edit-wrapup-btn"
                        data-call-wrapup-modal="{{ route('admin.calls.wrap-up.modal', $call) }}"
                        data-call-wrapup-id="{{ $call->id }}">
                    <span class="calls-card-only material-icons" aria-hidden="true">edit</span>
                    {{ translate('Edit_wrap_up') }}
                </button>
            @endif
            @if($canRevertNotRelevant)
                <button type="button"
                        class="btn btn-outline-secondary calls-revert-wrapup-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#call-revert-wrapup-modal"
                        data-revert-url="{{ route('admin.calls.wrap-up.revert', $call) }}"
                        data-revert-label="{{ $deleteLabel }} · {{ $call->formatIst('started_at') }}"
                        data-revert-skip-reason="{{ trim((string) ($call->wrapup_skip_reason ?: '')) }}">
                    <span class="calls-card-only material-icons" aria-hidden="true">undo</span>
                    {{ translate('Revert') }}
                </button>
            @endif
            @if($call->lead || $call->booking)
                <form method="post" action="{{ route('admin.calls.unmatch', $call) }}" data-confirm-message="{{ translate('Unmatch_this_call') }}">
                    @csrf
                    <button type="submit" class="btn btn--danger calls-unmatch-btn"><span class="calls-card-only material-icons" aria-hidden="true">close</span>{{ translate('Unmatch') }}</button>
                </form>
            @endif
            </div>
            </div>
            @endif
            <div class="calls-actions-icons">
            @if($needsCallback)
                <button type="button"
                        class="btn btn-outline-danger calls-contact-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#call-contact-modal"
                        data-contact-action="{{ route('admin.calls.contact', $call) }}"
                        data-contact-phone="{{ $call->customer_phone }}"
                        title="{{ translate('Mark_contacted') }}"
                        aria-label="{{ translate('Mark_contacted') }}">
                    <span class="material-icons" aria-hidden="true">phone_callback</span>
                    <span class="calls-card-only">{{ translate('Mark_contacted') }}</span>
                </button>
            @endif
            <a href="{{ route('admin.calls.show', $call) }}"
               class="btn btn-outline-secondary calls-view-btn"
               data-turbo="false"
               title="{{ translate('View') }}"
               aria-label="{{ translate('View') }}">
                <span class="material-icons" aria-hidden="true">visibility</span>
                <span class="calls-card-only">{{ translate('View') }}</span>
            </a>
            @if(is_super_admin())
                <button type="button"
                        class="btn btn-outline-danger calls-delete-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#call-delete-modal"
                        data-delete-url="{{ route('admin.calls.destroy', $call) }}"
                        data-delete-label="{{ $deleteLabel }} · {{ $call->formatIst('started_at') }}"
                        title="{{ translate('Delete') }}"
                        aria-label="{{ translate('Delete') }}">
                    <span class="material-icons" aria-hidden="true">delete</span>
                    <span class="calls-card-only">{{ translate('Delete') }}</span>
                </button>
            @endif
            </div>
            @endif
            </div>
        </td>
    </tr>
@endforeach
