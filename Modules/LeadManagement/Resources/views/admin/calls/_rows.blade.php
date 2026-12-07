@php
    $showingDeleted = $showingDeleted ?? false;
@endphp
@foreach($calls as $call)
    @php
        $contactMark = $contactMarks[$call->id] ?? null;
        $needsCallback = ! $showingDeleted && isset($awaitingCallbackIds[$call->id]) && $contactMark === null;
        $deleteLabel = $call->customer_phone ?: ($call->cdr_uuid ?: ('#'.$call->id));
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
        <td data-col="direction" data-label="{{ translate('Direction') }}">
            @if($call->direction === 'INBOUND')
                <span class="call-pill call-pill--in">
                    <span class="material-icons">call_received</span>
                    {{ translate('Inbound') }}<span class="calls-card-only"> {{ translate('Call') }}</span>
                </span>
            @elseif($call->direction === 'OUTBOUND')
                <span class="call-pill call-pill--out">
                    <span class="material-icons">call_made</span>
                    {{ translate('Outbound') }}<span class="calls-card-only"> {{ translate('Call') }}</span>
                </span>
            @else
                {{ $call->directionLabel() }}
            @endif
        </td>
        <td data-col="phone" data-label="{{ translate('Phone') }}">
            <span class="calls-card-only calls-card-avatar" aria-hidden="true"><span class="material-icons">person</span></span>
            <span class="calls-phone-text">{{ $call->customer_phone ?: '—' }}</span>
            @if($call->customer_phone)
                <button type="button" class="calls-card-only calls-copy-phone" data-copy="{{ $call->customer_phone }}" aria-label="{{ translate('Copy') }}">
                    <span class="material-icons" aria-hidden="true">content_copy</span>
                </button>
            @endif
        </td>
        <td data-col="employee" data-label="{{ translate('Employee') }}" title="{{ $call->staff_name }}" @class(['calls-mobile-empty' => blank($call->staff_name)])>{{ $call->staff_name ?: '—' }}</td>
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
                    <span class="call-pill call-pill--contact-{{ $contactMark->channel }}">
                        <span class="material-icons">{{ $contactMark->channelIcon() }}</span>
                        {{ $contactMark->channelLabel() }}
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
        <td class="calls-actions-cell" data-col="actions" data-label="{{ translate('Actions') }}">
            <div class="calls-actions-stack">
            @if($showingDeleted)
                <div class="calls-actions-primary">
                    <a href="{{ route('admin.calls.show', $call) }}" class="btn btn--primary calls-link-lead-btn" data-turbo="false">{{ translate('view') }}</a>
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
            @else
            @if($needsCallback)
                <button type="button"
                        class="btn btn-outline-danger calls-contact-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#call-contact-modal"
                        data-contact-action="{{ route('admin.calls.contact', $call) }}"
                        data-contact-phone="{{ $call->customer_phone }}">
                    <span class="calls-card-only material-icons" aria-hidden="true">check</span>
                    {{ translate('Mark_contacted') }}
                </button>
            @endif
            <div class="calls-actions-primary">
            @can('lead_add')
                @if(strlen((string) ($call->customer_phone_digits ?: '')) >= 8)
                    <button type="button"
                            class="btn btn-outline-secondary calls-link-lead-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#call-create-lead-modal"
                            data-create-lead-action="{{ route('admin.calls.create-lead', $call) }}"
                            data-create-lead-phone="{{ $call->customer_phone }}">
                        <span class="calls-card-only material-icons" aria-hidden="true">person_add</span>
                        {{ translate('New_lead') }}
                    </button>
                @endif
            @endcan
            @if(!$call->lead && !$call->booking)
                @php
                    $linkProvider = trim((string) ($call->provider->company_name ?? $call->provider->contact_person_name ?? ''));
                    $linkCustomer = trim((string) (($call->customer->first_name ?? '').' '.($call->customer->last_name ?? '')));
                    if ($call->provider) {
                        $linkParty = 'provider';
                        $linkPartyName = $linkProvider !== '' ? $linkProvider : translate('Provider');
                    } elseif ($call->customer) {
                        $linkParty = 'customer';
                        $linkPartyName = $linkCustomer !== '' ? $linkCustomer : translate('Customer');
                    } else {
                        $linkParty = 'none';
                        $linkPartyName = '';
                    }
                    $reopenLead = (($reopenLeadByCall ?? [])[$call->id] ?? null);
                @endphp
                <button type="button"
                        class="btn btn--primary calls-link-lead-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#call-link-lead-modal"
                        data-phone="{{ $call->customer_phone }}"
                        data-party="{{ $linkParty }}"
                        data-party-name="{{ $linkPartyName }}"
                        data-options-url="{{ route('admin.calls.link-options', $call) }}"
                        data-lead-action="{{ route('admin.calls.link', $call) }}"
                        data-booking-action="{{ route('admin.calls.booking', $call) }}"
                        @can('lead_add')
                            @if(strlen((string) ($call->customer_phone_digits ?: '')) >= 8)
                                data-create-lead-action="{{ route('admin.calls.create-lead', $call) }}"
                                data-create-lead-phone="{{ $call->customer_phone }}"
                            @endif
                        @endcan>
                    <span class="calls-card-only material-icons" aria-hidden="true">link</span>
                    {{ translate('Link_call') }}
                </button>
                @if($reopenLead)
                    @can('lead_update')
                        <form method="post" action="{{ route('admin.calls.reopen-link', $call) }}" onsubmit="return confirm(@json(translate('Reopen_non_responsive_lead_and_link_call')));">
                            @csrf
                            <input type="hidden" name="lead_id" value="{{ $reopenLead->id }}">
                            <button type="submit" class="btn btn-outline-secondary calls-link-lead-btn">{{ translate('Reopen') }} #{{ $reopenLead->id }}</button>
                        </form>
                    @endcan
                @endif
            @else
                <form method="post" action="{{ route('admin.calls.unmatch', $call) }}" onsubmit="return confirm(@json(translate('Unmatch_this_call')));">
                    @csrf
                    <button type="submit" class="btn btn--danger calls-unmatch-btn"><span class="calls-card-only material-icons" aria-hidden="true">close</span>{{ translate('Unmatch') }}</button>
                </form>
            @endif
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
