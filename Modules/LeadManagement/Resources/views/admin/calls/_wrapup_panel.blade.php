@php
    $lead = $call->lead;
    $requirements = $requirements ?? [];
    $missing = $requirements['missing'] ?? [];
    $suggestedLeads = collect($suggestedLeads ?? []);
    $suggestedBookings = collect($suggestedBookings ?? []);
    $notRelevantReasons = $notRelevantReasons ?? \Modules\LeadManagement\Services\CallWrapupService::NOT_RELEVANT_REASONS;
    $hasSuggestions = !$lead && !$call->booking && ($suggestedLeads->isNotEmpty() || $suggestedBookings->isNotEmpty());
    $linkParty = 'none';
    $linkPartyName = '';
    if ($call->provider) {
        $linkParty = 'provider';
        $linkPartyName = trim((string) ($call->provider->company_name ?: $call->provider->contact_person_name)) ?: translate('Provider');
    } elseif ($call->customer) {
        $linkParty = 'customer';
        $linkPartyName = trim((string) (($call->customer->first_name ?? '').' '.($call->customer->last_name ?? ''))) ?: translate('Customer');
    } elseif ($lead) {
        $linkParty = 'lead';
        $linkPartyName = trim((string) ($lead->name ?: $lead->phone_number)) ?: translate('Lead');
    }
    $outcomeClass = match ($call->outcome) {
        'answered' => 'is-answered',
        'missed', 'unanswered' => 'is-missed',
        default => 'is-other',
    };
    $leadTypes = \Modules\LeadManagement\Entities\Lead::leadTypes();
    $canCreateLead = auth()->user()?->can('lead_add') && strlen((string) ($call->customer_phone_digits ?: '')) >= 8;
    $formMissing = array_values(array_diff($missing, ['link', 'classification']));
    $needsRemarks = !empty($requirements['needs_remarks']);
    $leadIsOpen = (bool) ($leadIsOpen ?? ($lead && $lead->lead_type !== 'invalid'));
    $previousCalls = $previousCalls ?? [];
    $previousCallsTotal = (int) ($previousCallsTotal ?? count($previousCalls));
    $latestPrevCall = $previousCalls[0] ?? null;
    $isLinked = (bool) ($lead || $call->booking);
    $linkedQuickTitle = !empty($linkedLeadDetails)
        ? '#'.$linkedLeadDetails['id'].' '.$linkedLeadDetails['name']
        : (!empty($linkedBookingDetails) ? '#'.$linkedBookingDetails['readable_id'] : null);
@endphp

<div class="call-wrapup" data-call-id="{{ $call->id }}">
    <div class="call-wrapup__hero">
        <div>
            <div class="call-wrapup__phone">{{ $call->customer_phone ?: '—' }}</div>
            <div class="call-wrapup__pills">
                <span class="call-wrapup__pill">{{ $call->directionLabel() }}</span>
                <span class="call-wrapup__pill {{ $outcomeClass }}">{{ $call->outcomeLabel() }}</span>
            </div>
        </div>
        <div class="call-wrapup__facts">
            <div>
                <span>{{ translate('Duration') }}</span>
                <strong>{{ $call->durationLabel() }}</strong>
            </div>
            <div>
                <span>{{ translate('Time') }}</span>
                <strong>{{ $call->formatIst('started_at') }}</strong>
            </div>
            <div>
                <span>{{ translate('Employee') }}</span>
                <strong>{{ $call->staff_name ?: ($call->employee?->first_name ?? '—') }}</strong>
            </div>
        </div>
    </div>
    @if($call->hasRecording())
        <audio class="call-wrapup__audio" controls src="{{ route('admin.calls.recording', $call) }}"></audio>
    @endif

    {{-- 1. LAST CALLS --}}
    @if(!$latestPrevCall)
        <div class="call-wrapup__acc call-wrapup__acc--history is-new">
            <div class="call-wrapup__acc-head is-static">
                <div class="call-wrapup__acc-title">
                    <span class="call-wrapup__section-icon is-info" aria-hidden="true">
                        <span class="material-icons">history</span>
                    </span>
                    <strong>{{ translate('Last_calls') }}</strong>
                    <span class="call-wrapup__pill is-new-call">{{ translate('New_call') }}</span>
                </div>
                <span class="call-wrapup__acc-meta">{{ translate('First_call_from_this_number') }}</span>
            </div>
        </div>
    @else
        <details class="call-wrapup__acc call-wrapup__acc--history has-history">
            <summary class="call-wrapup__acc-head">
                <div class="call-wrapup__acc-title">
                    <span class="call-wrapup__section-icon is-info" aria-hidden="true">
                        <span class="material-icons">history</span>
                    </span>
                    <strong>{{ translate('Last_calls') }}</strong>
                    <span class="call-wrapup__history-count">{{ $previousCallsTotal }} {{ $previousCallsTotal === 1 ? 'earlier call' : 'earlier calls' }}</span>
                </div>
                <div class="call-wrapup__acc-right">
                    <span class="call-wrapup__acc-meta">
                        {{ $latestPrevCall['when'] }}
                        @if(!empty($latestPrevCall['linked']['title']))
                            · {{ $latestPrevCall['linked']['title'] }}
                        @endif
                    </span>
                    <span class="material-icons call-wrapup__acc-chevron" aria-hidden="true">expand_more</span>
                </div>
            </summary>
            <div class="call-wrapup__acc-body">
                @foreach($previousCalls as $idx => $prevCall)
                    @if($idx === 1)
                        <details class="call-wrapup__history-more">
                            <summary>
                                <span class="material-icons" aria-hidden="true">expand_more</span>
                                Show {{ count($previousCalls) - 1 }} more earlier {{ count($previousCalls) - 1 === 1 ? 'call' : 'calls' }}
                            </summary>
                            <div class="call-wrapup__history-list">
                    @endif
                    <div class="call-wrapup__history-item {{ $idx > 0 ? 'is-older' : '' }}">
                        <div class="call-wrapup__history-top">
                            <div class="call-wrapup__history-pills">
                                <span class="call-wrapup__pill">{{ $prevCall['direction'] }}</span>
                                <span class="call-wrapup__pill {{ $prevCall['outcome_class'] }}">{{ $prevCall['outcome'] }}</span>
                            </div>
                            <div class="call-wrapup__history-fact-cell">
                                <span>{{ translate('Duration') }}</span>
                                <strong>{{ $prevCall['duration'] }}</strong>
                            </div>
                            <div class="call-wrapup__history-fact-cell">
                                <span>{{ $prevCall['when_label'] }}</span>
                                <strong>{{ $prevCall['when'] }}</strong>
                            </div>
                            <div class="call-wrapup__history-fact-cell">
                                <span>{{ translate('Handled_by') }}</span>
                                <strong>{{ $prevCall['staff'] }}</strong>
                            </div>
                        </div>

                        @php
                            $histLink = $prevCall['linked'] ?? null;
                            $histLinkKind = $histLink['kind'] ?? 'none';
                        @endphp
                        <div class="call-wrapup__history-linkbox is-{{ $histLinkKind }}">
                            <div class="call-wrapup__history-linkhead">
                                <span class="call-wrapup__history-sublabel">{{ translate('Last_link') }}</span>
                                @if($histLink)
                                    <span class="call-wrapup__kind {{ $histLink['kind'] === 'booking' ? 'is-booking' : 'is-lead' }}">{{ $histLink['kind_label'] }}</span>
                                    <a class="call-wrapup__history-link" href="{{ $histLink['url'] }}" target="_blank" rel="noopener">
                                        {{ $histLink['title'] }}
                                        <span class="material-icons" aria-hidden="true">open_in_new</span>
                                    </a>
                                    @if(!empty($histLink['type_label']))
                                        <span class="call-wrapup__type-pill is-{{ $histLink['type'] ?? 'unknown' }}">{{ $histLink['type_label'] }}</span>
                                    @endif
                                    @if(!empty($histLink['temperature']))
                                        <span class="call-wrapup__temp-pill is-{{ $histLink['temperature_key'] }}">{{ $histLink['temperature'] }}</span>
                                    @endif
                                    @if(!empty($histLink['status']))
                                        <span class="call-wrapup__status-pill">{{ $histLink['status'] }}</span>
                                    @endif
                                @else
                                    <span class="call-wrapup__history-unlinked">{{ translate('Not_linked') }}</span>
                                @endif
                            </div>
                            @if(!empty($histLink['fields']))
                                <div class="call-wrapup__history-linkgrid">
                                    @foreach($histLink['fields'] as $lf)
                                        <div class="call-wrapup__history-lf {{ (!empty($lf['wide']) || mb_strlen($lf['value']) > 34) ? 'is-wide' : '' }}">
                                            <span>{{ $lf['label'] }}</span>
                                            <strong>{{ $lf['value'] }}</strong>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            @if(!empty($histLink['next_followup_message']))
                                <div class="call-wrapup__detail-remarks">
                                    <span>{{ translate('Next_followup') }}:</span> {{ $histLink['next_followup_message'] }}
                                </div>
                            @endif
                            @if(!empty($histLink['remarks']))
                                <div class="call-wrapup__detail-remarks">
                                    <span>{{ translate('Remarks') }}:</span> {{ $histLink['remarks'] }}
                                </div>
                            @endif
                        </div>

                        @if(!empty($prevCall['remarks']))
                            <div class="call-wrapup__history-remarks">
                                <span>{{ translate('Remarks') }}</span>
                                <p>{{ $prevCall['remarks'] }}</p>
                            </div>
                        @endif
                    </div>
                    @if($idx > 0 && $loop->last)
                            </div>
                        </details>
                    @endif
                @endforeach
            </div>
        </details>
    @endif

    {{-- 2. LINK CALL / LINKED RECORD --}}
    <details class="call-wrapup__acc call-wrapup__acc--link {{ $isLinked ? 'is-linked' : 'is-unlinked' }}" open>
        <summary class="call-wrapup__acc-head">
            <div class="call-wrapup__acc-title">
                <span class="call-wrapup__section-icon {{ $isLinked ? 'is-ok' : 'is-need' }}" aria-hidden="true">
                    <span class="material-icons">{{ $isLinked ? 'check_circle' : 'link' }}</span>
                </span>
                <strong>{{ $isLinked ? translate('Linked_record') : translate('Link_call') }}</strong>
                @if($isLinked)
                    <span class="call-wrapup__chip is-ok">{{ translate('Linked') }}</span>
                @else
                    <span class="call-wrapup__chip is-need">{{ translate('Link_required') }}</span>
                @endif
            </div>
            <div class="call-wrapup__acc-right">
                @if($linkedQuickTitle)
                    <span class="call-wrapup__acc-meta">{{ $linkedQuickTitle }}</span>
                @elseif($hasSuggestions)
                    <span class="call-wrapup__acc-meta">{{ $suggestedLeads->count() + $suggestedBookings->count() }} suggested</span>
                @endif
                <span class="material-icons call-wrapup__acc-chevron" aria-hidden="true">expand_more</span>
            </div>
        </summary>
        <div class="call-wrapup__acc-body">
            @if(!$isLinked)
                <div class="call-wrapup__suggest-bar">
                    <div class="call-wrapup__suggest-label">
                        {{ $hasSuggestions ? translate('Suggested_match_for_this_number') : translate('Link_call') }}
                    </div>
                    <div class="call-wrapup__actions">
                        <button type="button"
                                class="btn {{ $hasSuggestions ? 'call-wrapup__btn-ghost' : 'btn--primary' }} calls-link-lead-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#call-link-lead-modal"
                                data-call-id="{{ $call->id }}"
                                data-phone="{{ $call->customer_phone }}"
                                data-party="{{ $linkParty }}"
                                data-party-name="{{ $linkPartyName }}"
                                data-options-url="{{ route('admin.calls.link-options', $call) }}"
                                data-lead-action="{{ route('admin.calls.link', $call) }}"
                                data-booking-action="{{ route('admin.calls.booking', $call) }}"
                                @if($canCreateLead)
                                    data-create-lead-action="{{ route('admin.calls.create-lead', $call) }}"
                                    data-create-lead-phone="{{ $call->customer_phone }}"
                                @endif>
                            <span class="material-icons" aria-hidden="true">{{ $hasSuggestions ? 'search' : 'link' }}</span>
                            {{ $hasSuggestions ? translate('Search_all') : translate('Link_call') }}
                        </button>
                        @if($canCreateLead)
                            <form method="post" action="{{ route('admin.calls.create-lead', $call) }}" data-wrapup-async-link="1">
                                @csrf
                                <button type="submit" class="btn call-wrapup__btn-ghost">
                                    <span class="material-icons" aria-hidden="true">person_add</span>
                                    {{ translate('New_lead') }}
                                </button>
                            </form>
                        @endif
                        @if($reopenLead)
                            @can('lead_update')
                                <form method="post" action="{{ route('admin.calls.reopen-link', $call) }}" data-wrapup-async-link="1" data-wrapup-confirm="{{ translate('Reopen_non_responsive_lead_and_link_call') }}">
                                    @csrf
                                    <input type="hidden" name="lead_id" value="{{ $reopenLead->id }}">
                                    <button type="submit" class="btn call-wrapup__btn-ghost">
                                        <span class="material-icons" aria-hidden="true">refresh</span>
                                        {{ translate('Reopen') }} #{{ $reopenLead->id }}
                                    </button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>
                @if($hasSuggestions)
                    <div class="call-wrapup__suggest">
                        @foreach($suggestedLeads as $matchLead)
                            @php
                                $mType = (string) ($matchLead->lead_type ?: 'unknown');
                                $mTypeLabel = translate(str_replace(' ', '_', $leadTypes[$mType] ?? ucfirst($mType)));
                                $mTemp = $matchLead->lead_temperature ? \Modules\LeadManagement\Entities\Lead::leadTemperatureShortLabel($matchLead->lead_temperature) : null;
                                $mMeta = array_filter([
                                    $mTemp,
                                    $matchLead->source?->name,
                                    $matchLead->next_followup_at ? translate('Next_followup').': '.$matchLead->next_followup_at->format('d M, h:i A') : null,
                                ]);
                            @endphp
                            <div class="call-wrapup__match">
                                <div class="call-wrapup__match-main">
                                    <div class="call-wrapup__match-top">
                                        <span class="call-wrapup__kind is-lead">{{ translate('Lead') }}</span>
                                        <span class="call-wrapup__match-id">#{{ $matchLead->id }}</span>
                                        <strong class="call-wrapup__match-name">{{ $matchLead->name ?: translate('Unknown') }}</strong>
                                        <span class="call-wrapup__type-pill is-{{ $mType }}">{{ $mTypeLabel }}</span>
                                    </div>
                                    @if($mMeta !== [])
                                        <div class="call-wrapup__match-meta">{{ implode(' · ', $mMeta) }}</div>
                                    @endif
                                </div>
                                <form method="post" action="{{ route('admin.calls.link', $call) }}" data-wrapup-async-link="1">
                                    @csrf
                                    <input type="hidden" name="lead_id" value="{{ $matchLead->id }}">
                                    <button type="submit" class="btn btn--primary call-wrapup__match-btn">
                                        <span class="material-icons" aria-hidden="true">link</span>
                                        {{ translate('Link') }}
                                    </button>
                                </form>
                            </div>
                        @endforeach
                        @foreach($suggestedBookings as $matchBooking)
                            @php
                                $bStatus = ucfirst(str_replace('_', ' ', (string) $matchBooking->booking_status));
                                $bService = trim(implode(' · ', array_filter([
                                    $matchBooking->category?->name,
                                    $matchBooking->subCategory?->name,
                                ])));
                                $bCustomer = trim((string) (($matchBooking->customer->first_name ?? '').' '.($matchBooking->customer->last_name ?? '')));
                                $bWhen = $matchBooking->service_schedule
                                    ? \Carbon\Carbon::parse($matchBooking->service_schedule)->format('d M, h:i A')
                                    : null;
                                $bMeta = array_filter([
                                    $bService !== '' ? $bService : null,
                                    $bCustomer !== '' ? $bCustomer : null,
                                    $bWhen,
                                    $matchBooking->total_booking_amount !== null && $matchBooking->total_booking_amount !== ''
                                        ? '₹'.number_format((float) $matchBooking->total_booking_amount, 0)
                                        : null,
                                ]);
                            @endphp
                            <div class="call-wrapup__match is-booking">
                                <div class="call-wrapup__match-main">
                                    <div class="call-wrapup__match-top">
                                        <span class="call-wrapup__kind is-booking">{{ translate('Booking') }}</span>
                                        <span class="call-wrapup__match-id">{{ $matchBooking->readable_id ?: $matchBooking->id }}</span>
                                        <strong class="call-wrapup__match-name">{{ $bStatus }}</strong>
                                    </div>
                                    @if($bMeta !== [])
                                        <div class="call-wrapup__match-meta">{{ implode(' · ', $bMeta) }}</div>
                                    @endif
                                </div>
                                <form method="post" action="{{ route('admin.calls.booking', $call) }}" data-wrapup-async-link="1">
                                    @csrf
                                    <input type="hidden" name="booking_id" value="{{ $matchBooking->id }}">
                                    <button type="submit" class="btn btn--primary call-wrapup__match-btn">
                                        <span class="material-icons" aria-hidden="true">link</span>
                                        {{ translate('Link') }}
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="call-wrapup__unlinked-note">
                        <span class="material-icons" aria-hidden="true">link_off</span>
                        <span>{{ translate('Not_linked_to_any_lead_or_booking_yet') }}</span>
                    </div>
                @endif
            @else
                <div class="call-wrapup__actions call-wrapup__actions--bar">
                    @if($lead)
                        <a class="btn call-wrapup__btn-ghost" href="{{ route('admin.lead.show', $lead->id) }}" target="_blank" rel="noopener">
                            <span class="material-icons" aria-hidden="true">open_in_new</span>
                            {{ translate('Open_lead') }}
                        </a>
                    @elseif($call->booking)
                        <a class="btn call-wrapup__btn-ghost" href="{{ route('admin.booking.details', [$call->booking_id, 'web_page' => 'details']) }}" target="_blank" rel="noopener">
                            <span class="material-icons" aria-hidden="true">open_in_new</span>
                            {{ translate('Open_booking') }}
                        </a>
                    @endif
                    <button type="button"
                            class="btn call-wrapup__btn-ghost calls-link-lead-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#call-link-lead-modal"
                            data-call-id="{{ $call->id }}"
                            data-phone="{{ $call->customer_phone }}"
                            data-party="{{ $linkParty }}"
                            data-party-name="{{ $linkPartyName }}"
                            data-options-url="{{ route('admin.calls.link-options', $call) }}"
                            data-lead-action="{{ route('admin.calls.link', $call) }}"
                            data-booking-action="{{ route('admin.calls.booking', $call) }}"
                            @if($canCreateLead)
                                data-create-lead-action="{{ route('admin.calls.create-lead', $call) }}"
                                data-create-lead-phone="{{ $call->customer_phone }}"
                            @endif>
                        <span class="material-icons" aria-hidden="true">swap_horiz</span>
                        {{ translate('Change_link') }}
                    </button>
                    <form method="post" action="{{ route('admin.calls.unmatch', $call) }}" data-wrapup-async-link="1">
                        @csrf
                        <button type="submit" class="btn call-wrapup__btn-danger">
                            <span class="material-icons" aria-hidden="true">link_off</span>
                            {{ translate('Unlink') }}
                        </button>
                    </form>
                </div>
                <div class="call-wrapup__details-stack">
                    @if(!empty($linkedLeadDetails))
                        <div class="call-wrapup__detail-card is-lead">
                            <div class="call-wrapup__detail-head">
                                <span class="call-wrapup__kind is-lead">{{ translate('Lead') }}</span>
                                <span class="call-wrapup__match-id">#{{ $linkedLeadDetails['id'] }}</span>
                                <a class="call-wrapup__detail-name" href="{{ $linkedLeadDetails['url'] }}" target="_blank" rel="noopener">{{ $linkedLeadDetails['name'] }}</a>
                                <span class="call-wrapup__type-pill is-{{ $linkedLeadDetails['type'] }}">{{ $linkedLeadDetails['type_label'] }}</span>
                                @if(!empty($linkedLeadDetails['temperature']))
                                    <span class="call-wrapup__temp-pill is-{{ $linkedLeadDetails['temperature_key'] }}">{{ $linkedLeadDetails['temperature'] }}</span>
                                @endif
                                @if(!empty($linkedLeadDetails['status']))
                                    <span class="call-wrapup__status-pill">{{ $linkedLeadDetails['status'] }}</span>
                                @endif
                                @if($call->called_party_type === \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_PROVIDER && !in_array($linkedLeadDetails['type'] ?? '', ['provider', 'future_provider'], true))
                                    <span class="call-wrapup__type-pill is-provider">{{ translate('Provider') }} {{ translate('Call') }}</span>
                                @endif
                            </div>
                            @if(!empty($linkedLeadDetails['fields']))
                                <div class="call-wrapup__detail-grid">
                                    @foreach($linkedLeadDetails['fields'] as $field)
                                        <div class="call-wrapup__detail-item {{ !empty($field['wide']) ? 'is-wide' : '' }}">
                                            <span>{{ $field['label'] }}</span>
                                            <strong>{{ $field['value'] }}</strong>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            @if(!empty($linkedLeadDetails['next_followup_message']))
                                <div class="call-wrapup__detail-remarks">
                                    <span>{{ translate('Next_followup') }}:</span> {{ $linkedLeadDetails['next_followup_message'] }}
                                </div>
                            @endif
                            @if(!empty($linkedLeadDetails['remarks']))
                                <div class="call-wrapup__detail-remarks">
                                    <span>{{ translate('Remarks') }}:</span> {{ $linkedLeadDetails['remarks'] }}
                                </div>
                            @endif
                        </div>
                    @endif

                    @if(!empty($linkedBookingDetails))
                        <div class="call-wrapup__detail-card is-booking">
                            <div class="call-wrapup__detail-head">
                                <span class="call-wrapup__kind is-booking">{{ translate('Booking') }}</span>
                                <span class="call-wrapup__match-id is-booking">{{ $linkedBookingDetails['readable_id'] }}</span>
                                <a class="call-wrapup__detail-name" href="{{ $linkedBookingDetails['url'] }}" target="_blank" rel="noopener">{{ $linkedBookingDetails['status'] }}</a>
                            </div>
                            @if(!empty($linkedBookingDetails['fields']))
                                <div class="call-wrapup__detail-grid">
                                    @foreach($linkedBookingDetails['fields'] as $field)
                                        <div class="call-wrapup__detail-item">
                                            <span>{{ $field['label'] }}</span>
                                            <strong>{{ $field['value'] }}</strong>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </details>

    {{-- 3. CURRENT CALL (always open) --}}
    <div class="call-wrapup__acc call-wrapup__acc--current is-static-open">
        <div class="call-wrapup__acc-head is-static">
            <div class="call-wrapup__acc-title">
                <span class="call-wrapup__section-icon {{ $formMissing === [] && $isLinked ? 'is-ok' : 'is-info' }}" aria-hidden="true">
                    <span class="material-icons">edit_note</span>
                </span>
                <strong>{{ translate('Current_call') }}</strong>
                @if($missing === [])
                    <span class="call-wrapup__chip is-ok">{{ translate('This_call_is_ready_to_close') }}</span>
                @elseif(in_array('remarks', $formMissing, true))
                    <span class="call-wrapup__chip is-need">{{ translate('Remarks_required') }}</span>
                @elseif(in_array('followup', $formMissing, true))
                    <span class="call-wrapup__chip is-need">{{ translate('Followup_required') }}</span>
                @endif
            </div>
            <div class="call-wrapup__acc-right">
                @if($needsRemarks)
                    <span id="wrapup-remarks-count" class="call-wrapup__counter">0 / {{ \Modules\LeadManagement\Services\CallWrapupService::MIN_REMARKS }} min</span>
                @endif
            </div>
        </div>
        <div class="call-wrapup__acc-body">
            <form id="wrapup-main-form"
                  method="post"
                  action="{{ route('admin.calls.wrap-up.store', $call) }}"
                  class="call-wrapup__form is-flat"
                  data-linked="{{ $isLinked ? '1' : '0' }}"
                  data-needs-remarks="{{ $needsRemarks ? '1' : '0' }}"
                  data-min-remarks="{{ \Modules\LeadManagement\Services\CallWrapupService::MIN_REMARKS }}"
                  data-has-lead="{{ $lead ? '1' : '0' }}"
                  data-lead-open="{{ $leadIsOpen ? '1' : '0' }}">
                @csrf

                <div class="call-wrapup__field">
                    <label for="wrapup-remarks">{{ translate('What_happened_on_this_call') }} @if($needsRemarks)<span class="call-wrapup__req">*</span>@endif</label>
                    <textarea id="wrapup-remarks" name="remarks" class="form-control" rows="3" maxlength="1000" placeholder="{{ translate('Write_what_happened_on_the_call') }}" @if($needsRemarks) required minlength="{{ \Modules\LeadManagement\Services\CallWrapupService::MIN_REMARKS }}" @endif>{{ old('remarks', $call->wrapup_remarks) }}</textarea>
                    <p class="call-wrapup__hint">{{ translate('Call_wrapup_remarks_hint') }}</p>
                </div>

                @if($lead && $leadIsOpen)
                    @php
                        $existingFutureFollowup = ($lead->next_followup_at && $lead->next_followup_at->isFuture())
                            ? $lead->next_followup_at->format('d M, h:i A')
                            : null;
                    @endphp
                    <div class="call-wrapup__followup-box">
                        <div class="call-wrapup__followup-head">
                            <span class="call-wrapup__followup-title">
                                {{ translate('Next_follow_up') }}
                                @if($existingFutureFollowup)
                                    <span class="call-wrapup__followup-current">Scheduled: {{ $existingFutureFollowup }}</span>
                                @endif
                            </span>
                            <label class="call-wrapup__toggle" for="wrapup-no-followup">
                                <input type="checkbox"
                                       id="wrapup-no-followup"
                                       name="no_new_followup"
                                       value="1"
                                       autocomplete="off">
                                <span>{{ translate('No_new_followup_needed') }}</span>
                            </label>
                        </div>

                        <div class="call-wrapup__followup-fields" id="wrapup-followup-row">
                            <div class="call-wrapup__field call-wrapup__field--datetime">
                                <label for="wrapup-followup-at">{{ translate('Date_&_Time') }} <span class="call-wrapup__req">*</span></label>
                                <input id="wrapup-followup-at" type="datetime-local" name="next_followup_at" class="form-control" value="{{ old('next_followup_at', '') }}" required>
                            </div>
                            <div class="call-wrapup__field">
                                <label for="wrapup-followup-reason">{{ translate('What_needs_to_be_done') }} <span class="call-wrapup__req">*</span></label>
                                <textarea id="wrapup-followup-reason" name="next_followup_reason" class="form-control" rows="2" maxlength="1000" placeholder="{{ translate('What_to_do_on_next_follow_up_placeholder') }}" required>{{ old('next_followup_reason', '') }}</textarea>
                            </div>
                        </div>

                        <p id="wrapup-no-followup-hint" class="call-wrapup__followup-skip-note" hidden>
                            @if($existingFutureFollowup)
                                Existing follow-up ({{ $existingFutureFollowup }}) will be kept unchanged.
                            @else
                                {{ translate('Finishing_without_new_followup') }}
                            @endif
                        </p>
                    </div>
                @endif

                <div class="call-wrapup__submit">
                    <span id="wrapup-submit-note" class="call-wrapup__submit-note"></span>
                    <button type="submit" id="wrapup-save-btn" class="btn btn--primary call-wrapup__save-btn" disabled>{{ translate('Save_and_finish_call') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- 4. NOT RELEVANT --}}
    <details class="call-wrapup__acc call-wrapup__acc--skip">
        <summary class="call-wrapup__acc-head">
            <div class="call-wrapup__acc-title">
                <span class="call-wrapup__section-icon is-muted" aria-hidden="true">
                    <span class="material-icons">do_not_disturb_on</span>
                </span>
                <strong>{{ translate('Not_relevant') }}</strong>
            </div>
            <div class="call-wrapup__acc-right">
                <span class="call-wrapup__acc-meta">{{ translate('Use_this_only_if_the_call_is_not_a_lead_booking_or_provider') }}</span>
                <span class="material-icons call-wrapup__acc-chevron" aria-hidden="true">expand_more</span>
            </div>
        </summary>
        <div class="call-wrapup__acc-body">
            <form id="wrapup-skip-form" method="post" action="{{ route('admin.calls.wrap-up.store', $call) }}" class="call-wrapup__skip is-flat">
                @csrf
                <input type="hidden" name="not_relevant" value="1">
                <div class="call-wrapup__field">
                    <label for="wrapup-skip-category">{{ translate('Reason') }} <span class="call-wrapup__req">*</span></label>
                    <select id="wrapup-skip-category"
                            name="skip_category"
                            class="form-select js-select js-select-manual"
                            data-placeholder="{{ translate('Select_reason') }}"
                            required>
                        <option value=""></option>
                        @foreach($notRelevantReasons as $presetReason)
                            <option value="{{ $presetReason }}" @selected(old('skip_category') === $presetReason)>{{ $presetReason }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="call-wrapup__skip-foot">
                    <div class="call-wrapup__field">
                        <label for="wrapup-skip-details">
                            {{ translate('More_info') }}
                            <span id="wrapup-skip-details-req" class="call-wrapup__req" hidden>*</span>
                        </label>
                        <textarea id="wrapup-skip-details"
                                  name="skip_details"
                                  class="form-control"
                                  rows="2"
                                  maxlength="500"
                                  data-placeholder-empty="{{ translate('Select_a_reason_then_add_details') }}"
                                  data-placeholder-required="{{ translate('Additional_details_required') }}"
                                  placeholder="{{ translate('Select_a_reason_then_add_details') }}">{{ old('skip_details', '') }}</textarea>
                    </div>
                    <div class="call-wrapup__skip-actions">
                        <span id="wrapup-skip-note" class="call-wrapup__submit-note" hidden></span>
                        <button type="submit" id="wrapup-skip-submit" class="btn call-wrapup__btn-ghost" disabled>{{ translate('Mark_not_relevant_and_finish') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </details>
</div>
