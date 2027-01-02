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
    $canCreateLead = auth()->user()?->can('lead_add')
        && strlen((string) ($call->customer_phone_digits ?: '')) >= 8
        && ! $call->provider_id;
    $formMissing = array_values(array_diff($missing, ['link', 'classification']));
    $needsRemarks = !empty($requirements['needs_remarks']);
    $leadIsOpen = (bool) ($leadIsOpen ?? ($lead && $lead->lead_type !== 'invalid'));
    $bookingIsOpen = (bool) ($bookingIsOpen ?? ($call->booking && $call->booking->requiresMandatoryNextFollowup()));
    $wrapupFollowupState = is_array($wrapupFollowupState ?? null) ? $wrapupFollowupState : [];
    $leadHasFutureFollowup = (bool) ($wrapupFollowupState['lead_has_future_followup'] ?? ($lead && $lead->next_followup_at && $lead->next_followup_at->isFuture()));
    $bookingHasFutureFollowup = (bool) ($wrapupFollowupState['booking_has_future_followup'] ?? false);
    $bookingFollowupParty = $call->booking ? app(\Modules\LeadManagement\Services\CallWrapupService::class)->bookingFollowupParty($call) : 'customer';
    $previousCalls = $previousCalls ?? [];
    $previousCallsTotal = (int) ($previousCallsTotal ?? count($previousCalls));
    $latestPrevCall = $previousCalls[0] ?? null;
    $isLinked = (bool) ($lead || $call->booking);
    $editingWrapup = (bool) ($editingWrapup ?? ($call->wrapupStatus() === 'wrapped'));
    $linkedQuickTitle = !empty($linkedLeadDetails)
        ? '#'.$linkedLeadDetails['id'].' '.$linkedLeadDetails['name']
        : (!empty($linkedBookingDetails) ? '#'.$linkedBookingDetails['readable_id'] : null);
    $splitLeadUrl = $lead ? route('admin.lead.show', ['id' => $lead->id, 'in_modal' => 1]) : '';
    $splitLeadTabUrl = $lead ? route('admin.lead.show', $lead->id) : '';
    $splitLeadTitle = $lead
        ? ('#'.$lead->id.($lead->name ? ' · '.$lead->name : ''))
        : '';
    $splitBookingUrl = $call->booking
        ? route('admin.booking.details', [$call->booking_id, 'web_page' => 'details', 'in_modal' => 1])
        : '';
    $splitBookingTabUrl = $call->booking
        ? route('admin.booking.details', [$call->booking_id, 'web_page' => 'details'])
        : '';
    $splitBookingTitle = $call->booking
        ? (string) ($call->booking->readable_id ?: $call->booking_id)
        : '';
@endphp

<div class="call-wrapup"
     data-call-id="{{ $call->id }}"
     data-split-lead-url="{{ $splitLeadUrl }}"
     data-split-lead-tab-url="{{ $splitLeadTabUrl }}"
     data-split-lead-title="{{ $splitLeadTitle }}"
     data-split-booking-url="{{ $splitBookingUrl }}"
     data-split-booking-tab-url="{{ $splitBookingTabUrl }}"
     data-split-booking-title="{{ $splitBookingTitle }}">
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
                                @if(!empty($prevCall['wrapup_call_status_label']))
                                    <span class="call-wrapup__pill is-status-{{ $prevCall['wrapup_call_status_tone'] ?? 'muted' }}">{{ $prevCall['wrapup_call_status_label'] }}</span>
                                @endif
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
                        {{ $call->provider_id
                            ? 'Link a booking or customer lead, or mark not relevant for a general enquiry'
                            : ($hasSuggestions ? translate('Suggested_match_for_this_number') : translate('Link_call')) }}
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
                            <form method="post" action="{{ route('admin.calls.create-lead', $call) }}" data-wrapup-async-link="1" data-allow-duplicate-submit>
                                @csrf
                                <button type="submit" class="btn call-wrapup__btn-ghost" data-no-loading>
                                    <span class="material-icons" aria-hidden="true">person_add</span>
                                    {{ translate('New_lead') }}
                                </button>
                            </form>
                        @endif
                        @if($reopenLead)
                            @can('lead_update')
                                <form method="post" action="{{ route('admin.calls.reopen-link', $call) }}" data-wrapup-async-link="1" data-allow-duplicate-submit
                                      data-wrapup-confirm="1"
                                      data-wrapup-confirm-title="{{ translate('Lead') }} #{{ $reopenLead->id }}{{ $reopenLead->name ? ' · '.$reopenLead->name : '' }}"
                                      data-wrapup-confirm-meta="{{ translate('Non_responsive') }}"
                                      data-wrapup-confirm-warning="{{ translate('Reopen_non_responsive_lead_and_link_call') }}"
                                      data-wrapup-confirm-reason="{{ translate('Yes_reopen_this_lead_and_link_the_call') }}"
                                      data-wrapup-confirm-submit="{{ translate('Reopen_and_link') }}">
                                    @csrf
                                    <input type="hidden" name="lead_id" value="{{ $reopenLead->id }}">
                                    <button type="button" class="btn call-wrapup__btn-ghost" data-no-loading data-wrapup-async-link-btn>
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
                                $mClosed = ! app(\Modules\LeadManagement\Services\LeadOpenStatusService::class)->isLeadOpen($matchLead);
                                $mNr = $matchLead->isNonResponsive();
                                $mGuard = app(\Modules\LeadManagement\Services\CallLinkGuardService::class)->evaluateLead($call, $matchLead);
                                $mNeedsConfirm = ($mGuard['status'] ?? '') === \Modules\LeadManagement\Services\CallLinkGuardService::STATUS_CONFIRM;
                                $mLinkReason = (string) ($mGuard['default_reason'] ?? \Modules\LeadManagement\Services\CallLinkGuardService::REASON_CLOSED_RECORD);
                                $mMeta = array_filter([
                                    $mTemp,
                                    $matchLead->source?->name,
                                    $matchLead->next_followup_at ? translate('Next_followup').': '.$matchLead->next_followup_at->format('d M, h:i A') : null,
                                ]);
                                $mConfirmWarning = $mNr
                                    ? translate('This_lead_is_closed_as_non_responsive_linking_will_reopen_it')
                                    : ($mClosed
                                        ? translate('This_lead_is_closed_confirm_you_want_to_attach_this_call')
                                        : (string) (($mGuard['warnings'][0] ?? null) ?: 'Confirm this provider call belongs to this customer lead.'));
                                $mConfirmMeta = implode(' · ', array_filter([
                                    $mTypeLabel,
                                    $mClosed ? ($mNr ? translate('Non_responsive') : translate('Closed')) : null,
                                    $mTemp,
                                    $matchLead->source?->name,
                                ]));
                            @endphp
                            <div class="call-wrapup__match {{ $mClosed ? 'is-closed' : '' }}">
                                <div class="call-wrapup__match-main">
                                    <div class="call-wrapup__match-top">
                                        <span class="call-wrapup__kind is-lead">{{ translate('Lead') }}</span>
                                        <span class="call-wrapup__match-id">#{{ $matchLead->id }}</span>
                                        <strong class="call-wrapup__match-name">{{ $matchLead->name ?: translate('Unknown') }}</strong>
                                        <span class="call-wrapup__type-pill is-{{ $mType }}">{{ $mTypeLabel }}</span>
                                        @if($mClosed)
                                            <span class="call-wrapup__status-pill is-closed">{{ $mNr ? 'Non Responsive' : 'Closed' }}</span>
                                        @endif
                                    </div>
                                    @if($mMeta !== [])
                                        <div class="call-wrapup__match-meta">{{ implode(' · ', $mMeta) }}</div>
                                    @endif
                                </div>
                                <form method="post" action="{{ route('admin.calls.link', $call) }}" data-wrapup-async-link="1" data-allow-duplicate-submit
                                      @if($mNeedsConfirm)
                                          data-wrapup-confirm="1"
                                          data-wrapup-confirm-title="{{ translate('Lead') }} #{{ $matchLead->id }} · {{ $matchLead->name ?: translate('Unknown') }}"
                                          data-wrapup-confirm-meta="{{ $mConfirmMeta }}"
                                          data-wrapup-confirm-warning="{{ $mConfirmWarning }}"
                                          data-wrapup-confirm-reason="{{ $mClosed ? translate('Yes_link_this_call_to_this_closed_record') : 'Called a provider / technician for this lead or booking' }}"
                                          data-wrapup-confirm-submit="{{ $mNr ? translate('Reopen_and_link') : translate('Confirm_and_link') }}"
                                      @endif>
                                    @csrf
                                    <input type="hidden" name="lead_id" value="{{ $matchLead->id }}">
                                    @if($mNeedsConfirm)
                                        <input type="hidden" name="confirmed" value="1">
                                        <input type="hidden" name="link_reason" value="{{ $mLinkReason }}">
                                    @endif
                                    <div class="call-wrapup__match-actions">
                                        <button type="button"
                                                class="btn call-wrapup__btn-ghost call-wrapup__match-preview"
                                                data-wrapup-split-preview
                                                data-split-kind="lead"
                                                data-split-url="{{ route('admin.lead.show', ['id' => $matchLead->id, 'in_modal' => 1]) }}"
                                                data-split-tab-url="{{ route('admin.lead.show', $matchLead->id) }}"
                                                data-split-title="#{{ $matchLead->id }}{{ $matchLead->name ? ' · '.$matchLead->name : '' }}">
                                            <span class="material-icons" aria-hidden="true">vertical_split</span>
                                            <span data-wrapup-split-label>{{ translate('View_side_by_side') }}</span>
                                        </button>
                                        <button type="{{ $mNeedsConfirm ? 'button' : 'submit' }}" class="btn btn--primary call-wrapup__match-btn" data-no-loading @if($mNeedsConfirm) data-wrapup-async-link-btn @endif>
                                            <span class="material-icons" aria-hidden="true">link</span>
                                            {{ translate('Link') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                        @foreach($suggestedBookings as $matchBooking)
                            @php
                                $bStatus = ucfirst(str_replace('_', ' ', (string) $matchBooking->booking_status));
                                $bClosed = in_array((string) $matchBooking->booking_status, \Modules\BookingModule\Entities\Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH, true);
                                $bGuard = app(\Modules\LeadManagement\Services\CallLinkGuardService::class)->evaluateBooking($call, $matchBooking);
                                $bNeedsConfirm = ($bGuard['status'] ?? '') === \Modules\LeadManagement\Services\CallLinkGuardService::STATUS_CONFIRM;
                                $bLinkReason = (string) ($bGuard['default_reason'] ?? \Modules\LeadManagement\Services\CallLinkGuardService::REASON_PROVIDER_FOR_CUSTOMER);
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
                            <div class="call-wrapup__match is-booking {{ $bClosed ? 'is-closed' : '' }}">
                                <div class="call-wrapup__match-main">
                                    <div class="call-wrapup__match-top">
                                        <span class="call-wrapup__kind is-booking">{{ translate('Booking') }}</span>
                                        <span class="call-wrapup__match-id">{{ $matchBooking->readable_id ?: $matchBooking->id }}</span>
                                        <strong class="call-wrapup__match-name">{{ $bStatus }}</strong>
                                        @if($bClosed)
                                            <span class="call-wrapup__status-pill is-closed">Closed</span>
                                        @endif
                                    </div>
                                    @if($bMeta !== [])
                                        <div class="call-wrapup__match-meta">{{ implode(' · ', $bMeta) }}</div>
                                    @endif
                                </div>
                                <form method="post" action="{{ route('admin.calls.booking', $call) }}" data-wrapup-async-link="1" data-allow-duplicate-submit
                                      @if($bNeedsConfirm)
                                          data-wrapup-confirm="1"
                                          data-wrapup-confirm-title="{{ $matchBooking->readable_id ?: $matchBooking->id }} · {{ $bStatus }}"
                                          data-wrapup-confirm-meta="{{ implode(' · ', $bMeta) }}"
                                          data-wrapup-confirm-warning="{{ $bClosed
                                              ? translate('This_booking_is_closed_confirm_you_want_to_link_this_call').($bStatus !== '' ? ' ('.$bStatus.')' : '').'.'
                                              : (string) (($bGuard['warnings'][0] ?? null) ?: 'Confirm this provider call belongs to this booking.') }}"
                                          data-wrapup-confirm-reason="{{ $bClosed ? translate('Yes_link_this_call_to_this_closed_record') : 'Called a provider / technician for this lead or booking' }}"
                                          data-wrapup-confirm-submit="{{ translate('Confirm_and_link') }}"
                                      @endif>
                                    @csrf
                                    <input type="hidden" name="booking_id" value="{{ $matchBooking->id }}">
                                    @if($bNeedsConfirm)
                                        <input type="hidden" name="confirmed" value="1">
                                        <input type="hidden" name="link_reason" value="{{ $bLinkReason }}">
                                    @endif
                                    <div class="call-wrapup__match-actions">
                                        <button type="button"
                                                class="btn call-wrapup__btn-ghost call-wrapup__match-preview"
                                                data-wrapup-split-preview
                                                data-split-kind="booking"
                                                data-split-url="{{ route('admin.booking.details', [$matchBooking->id, 'web_page' => 'details', 'in_modal' => 1]) }}"
                                                data-split-tab-url="{{ route('admin.booking.details', [$matchBooking->id, 'web_page' => 'details']) }}"
                                                data-split-title="{{ $matchBooking->readable_id ?: $matchBooking->id }}">
                                            <span class="material-icons" aria-hidden="true">vertical_split</span>
                                            <span data-wrapup-split-label>{{ translate('View_side_by_side') }}</span>
                                        </button>
                                        <button type="{{ $bNeedsConfirm ? 'button' : 'submit' }}" class="btn btn--primary call-wrapup__match-btn" data-no-loading @if($bNeedsConfirm) data-wrapup-async-link-btn @endif>
                                            <span class="material-icons" aria-hidden="true">link</span>
                                            {{ translate('Link') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="call-wrapup__unlinked-note">
                        <span class="material-icons" aria-hidden="true">link_off</span>
                        <span>{{ $call->provider_id
                            ? 'This registered provider call is not linked yet. Choose a booking or customer lead, or mark it not relevant.'
                            : translate('Not_linked_to_any_lead_or_booking_yet') }}</span>
                    </div>
                @endif
            @else
                <div class="call-wrapup__actions call-wrapup__actions--bar">
                    @if($isLinked)
                        <button type="button" class="btn call-wrapup__btn-ghost" data-wrapup-split-toggle>
                            <span class="material-icons" aria-hidden="true">vertical_split</span>
                            <span data-wrapup-split-label>{{ translate('View_side_by_side') }}</span>
                        </button>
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
                    <form method="post" action="{{ route('admin.calls.unmatch', $call) }}" data-wrapup-async-link="1" data-allow-duplicate-submit>
                        @csrf
                        <button type="submit" class="btn call-wrapup__btn-danger" data-no-loading>
                            <span class="material-icons" aria-hidden="true">link_off</span>
                            {{ translate('Unlink') }}
                        </button>
                    </form>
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
                <span id="wrapup-current-status-chip"
                      class="call-wrapup__chip {{ $missing === [] ? 'is-ok' : 'is-need' }}"
                      data-label-ready="{{ translate('This_call_is_ready_to_close') }}"
                      data-label-remarks="Write what happened"
                      data-label-followup="{{ translate('Followup_required') }}"
                      @if($missing !== [] && !in_array('remarks', $formMissing, true) && !in_array('followup', $formMissing, true)) hidden @endif>
                    @if($missing === [])
                        {{ translate('This_call_is_ready_to_close') }}
                    @elseif(in_array('remarks', $formMissing, true))
                        Write what happened
                    @elseif(in_array('followup', $formMissing, true))
                        {{ translate('Followup_required') }}
                    @endif
                </span>
            </div>
            <div class="call-wrapup__acc-right">
                @if($needsRemarks)
                    <span id="wrapup-remarks-count" class="call-wrapup__counter">0 / {{ \Modules\LeadManagement\Services\CallWrapupService::MIN_REMARKS }} min</span>
                @endif
            </div>
        </div>
        <div class="call-wrapup__acc-body">
            @php
                $callStatusUi = is_array($callStatusUi ?? null)
                    ? $callStatusUi
                    : app(\Modules\LeadManagement\Services\CallWrapupService::class)->callStatusOptionsFor($call);
                $callStatusOptions = is_array($callStatusUi['options'] ?? null) ? $callStatusUi['options'] : [];
                $defaultCallStatus = (string) old('wrapup_call_status', $callStatusUi['default'] ?? \Modules\LeadManagement\Services\CallWrapupService::CALL_STATUS_CONNECTED);
                $activeCallStatusMeta = \Modules\LeadManagement\Services\CallWrapupService::callStatusMeta($defaultCallStatus)
                    ?: \Modules\LeadManagement\Services\CallWrapupService::callStatusMeta(\Modules\LeadManagement\Services\CallWrapupService::CALL_STATUS_CONNECTED);
                $activeRequiresRemarks = (bool) ($activeCallStatusMeta['requires_remarks'] ?? true);
                $callStatusLocked = ! empty($callStatusUi['locked_to_connected']);
                $callStatusLockReason = $callStatusUi['lock_reason'] ?? null;
                $superfoneStatusBadge = (string) ($callStatusUi['superfone_badge'] ?? '');
            @endphp
            <form id="wrapup-main-form"
                  method="post"
                  action="{{ route('admin.calls.wrap-up.store', $call) }}"
                  class="call-wrapup__form is-flat"
                  data-linked="{{ $isLinked ? '1' : '0' }}"
                  data-needs-remarks="{{ $needsRemarks ? '1' : '0' }}"
                  data-min-remarks="{{ \Modules\LeadManagement\Services\CallWrapupService::MIN_REMARKS }}"
                  data-has-lead="{{ $lead ? '1' : '0' }}"
                  data-lead-open="{{ $leadIsOpen ? '1' : '0' }}"
                  data-lead-future-followup="{{ $leadHasFutureFollowup ? '1' : '0' }}"
                  data-has-booking="{{ $call->booking ? '1' : '0' }}"
                  data-booking-open="{{ $bookingIsOpen ? '1' : '0' }}"
                  data-booking-future-followup="{{ $bookingHasFutureFollowup ? '1' : '0' }}"
                  data-followup-state-url="{{ route('admin.calls.wrap-up.followup-state', $call) }}"
                  data-editing="{{ $editingWrapup ? '1' : '0' }}">
                @csrf

                <div class="call-wrapup__status-box" id="wrapup-call-status-box">
                    <input type="hidden" id="wrapup-call-status" name="wrapup_call_status" value="{{ $defaultCallStatus }}">
                    <div class="call-wrapup__status-head">
                        <span class="call-wrapup__status-label">Call status <span class="call-wrapup__req">*</span></span>
                        @if($superfoneStatusBadge !== '')
                            <span class="call-wrapup__status-lock-note" @if($callStatusLockReason) title="{{ $callStatusLockReason }}" @endif>
                                <span class="material-icons" aria-hidden="true">{{ $callStatusLocked ? 'lock' : 'sensors' }}</span>
                                {{ $superfoneStatusBadge }}
                            </span>
                        @endif
                    </div>
                    <div class="call-wrapup__status-pills" role="group" aria-label="Call status">
                        @foreach($callStatusOptions as $stOpt)
                            @php
                                $stActive = $stOpt['key'] === $defaultCallStatus;
                                $stDisabled = ! empty($stOpt['disabled']);
                            @endphp
                            <button type="button"
                                    class="call-wrapup__status-btn is-{{ $stOpt['tone'] }}{{ $stActive ? ' is-active' : '' }}{{ $stDisabled ? ' is-disabled' : '' }}"
                                    data-call-status="{{ $stOpt['key'] }}"
                                    data-requires-remarks="{{ ! empty($stOpt['requires_remarks']) ? '1' : '0' }}"
                                    data-default-remark="{{ $stOpt['default_remark'] }}"
                                    data-default-followup="{{ $stOpt['default_followup_reason'] }}"
                                    aria-pressed="{{ $stActive ? 'true' : 'false' }}"
                                    @if($stDisabled) disabled title="{{ $stOpt['disabled_reason'] }}" @endif>
                                <span class="material-icons" aria-hidden="true">{{ $stOpt['icon'] }}</span>
                                <span>{{ $stOpt['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                @php
                    $customerConferenceCall = $lead
                        && $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER
                        && ! $call->provider_id
                        && $call->called_party_type !== \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_PROVIDER;
                    $existingConference = $customerConferenceCall && $call->followup && $call->followup->isConferenceCall()
                        ? $call->followup->conferenceParticipantList()
                        : [];
                    $existingConferenceProviders = collect($existingConference)->where('type', 'provider')->values();
                    $defaultCallFormat = old('call_format', $existingConferenceProviders->isNotEmpty() ? 'conference' : 'single');
                    $conferenceCustomerName = $lead?->name ?: 'Customer';
                    $conferenceCustomerPhone = $lead?->phone_number ?: $call->customer_phone;
                @endphp
                @if($customerConferenceCall)
                    <div class="call-wrapup__conference"
                         id="wrapup-conference-box"
                         data-provider-search-url="{{ route('admin.lead.search-providers') }}"
                         data-customer-name="{{ $conferenceCustomerName }}"
                         data-customer-phone="{{ $conferenceCustomerPhone }}"
                         data-customer-id="{{ $lead?->id }}"
                         data-existing-providers='@json($existingConferenceProviders)'>
                        <input type="hidden" name="call_format" id="wrapup-call-format" value="{{ $defaultCallFormat }}">
                        <input type="hidden" name="conference_participants_json" id="wrapup-conference-json" value="">
                        <div class="call-wrapup__conference-head">
                            <span class="call-wrapup__conference-label">Was a provider on this call?</span>
                            <div class="call-wrapup__conference-pills" role="group" aria-label="Conference">
                                <button type="button" class="call-wrapup__conference-btn{{ $defaultCallFormat !== 'conference' ? ' is-active' : '' }}" data-wrapup-format="single" aria-pressed="{{ $defaultCallFormat !== 'conference' ? 'true' : 'false' }}">
                                    <span class="material-icons" aria-hidden="true">person</span>
                                    <span>Customer only</span>
                                </button>
                                <button type="button" class="call-wrapup__conference-btn{{ $defaultCallFormat === 'conference' ? ' is-active' : '' }}" data-wrapup-format="conference" aria-pressed="{{ $defaultCallFormat === 'conference' ? 'true' : 'false' }}">
                                    <span class="material-icons" aria-hidden="true">groups</span>
                                    <span>Conference call</span>
                                </button>
                            </div>
                        </div>
                        <div id="wrapup-conference-panel" @if($defaultCallFormat !== 'conference') hidden @endif>
                            <p class="call-wrapup__hint">Superfone records only the first number. Choose the provider who joined this same call, then pick this call when creating the booking.</p>
                            <div class="call-wrapup__conference-customer">
                                <span class="material-icons" aria-hidden="true">person</span>
                                <div>
                                    <strong>{{ $conferenceCustomerName }}</strong>
                                    @if($conferenceCustomerPhone)
                                        <span>{{ $conferenceCustomerPhone }}</span>
                                    @endif
                                </div>
                                <span>On the call</span>
                            </div>
                            <div id="wrapup-conference-providers"></div>
                            <button type="button" class="btn call-wrapup__btn-ghost" id="wrapup-conference-add">
                                <span class="material-icons" aria-hidden="true">add</span>
                                Add another provider
                            </button>
                            <script type="application/json" id="wrapup-conference-existing">@json($existingConferenceProviders)</script>
                        </div>
                    </div>
                @endif

                @php
                    $defaultStatusRemark = (string) ($activeCallStatusMeta['default_remark'] ?? '');
                    $initialRemarksValue = old('remarks', $call->wrapup_remarks ?: $defaultStatusRemark);
                    $initialRemarksAutofilled = old('remarks') === null && blank($call->wrapup_remarks) && $defaultStatusRemark !== '';
                @endphp
                <div class="call-wrapup__field">
                    <label for="wrapup-remarks">
                        <span id="wrapup-remarks-label-text">{{ translate('What_happened_on_this_call') }}</span>
                        @if($needsRemarks)<span id="wrapup-remarks-req" class="call-wrapup__req">*</span>@endif
                    </label>
                    <textarea id="wrapup-remarks"
                              name="remarks"
                              class="form-control"
                              rows="3"
                              maxlength="1000"
                              data-autofilled="{{ $initialRemarksAutofilled ? '1' : '0' }}"
                              placeholder="{{ translate('Write_what_happened_on_the_call') }}"
                              @if($needsRemarks) required minlength="{{ \Modules\LeadManagement\Services\CallWrapupService::MIN_REMARKS }}" @endif>{{ $initialRemarksValue }}</textarea>
                    <p id="wrapup-remarks-hint"
                       class="call-wrapup__hint"
                       data-hint-connected="{{ translate('Call_wrapup_remarks_hint') }}"
                       data-hint-autofill="Autofilled from selected call status — edit or add details if needed.">{{ $defaultStatusRemark !== '' ? 'Autofilled from selected call status — edit or add details if needed.' : translate('Call_wrapup_remarks_hint') }}</p>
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
                            <div class="call-wrapup__followup-presets" role="group" aria-label="Quick follow-up schedule">
                                <span class="call-wrapup__followup-presets-label">Quick retry:</span>
                                <button type="button" class="call-wrapup__preset-btn" data-followup-preset="30m">+30 min</button>
                                <button type="button" class="call-wrapup__preset-btn" data-followup-preset="1h">+1 hr</button>
                                <button type="button" class="call-wrapup__preset-btn" data-followup-preset="3h">+3 hrs</button>
                                <button type="button" class="call-wrapup__preset-btn" data-followup-preset="tomorrow_11">Tomorrow 11 AM</button>
                            </div>
                            <div class="call-wrapup__field call-wrapup__field--datetime">
                                <label for="wrapup-followup-date">{{ translate('Date_&_Time') }} <span class="call-wrapup__req">*</span></label>
                                <input type="hidden" id="wrapup-followup-at" name="next_followup_at" value="{{ old('next_followup_at', '') }}" required>
                                <div class="call-wrapup__datetime" id="wrapup-followup-datetime">
                                    <input id="wrapup-followup-date"
                                           class="form-control call-wrapup__date-field"
                                           type="text"
                                           inputmode="none"
                                           autocomplete="off"
                                           placeholder="Select a date"
                                           readonly>
                                    <div class="call-wrapup__time-control">
                                        <input id="wrapup-followup-time-entry"
                                               class="call-wrapup__time-entry"
                                               type="text"
                                               inputmode="text"
                                               autocomplete="off"
                                               spellcheck="false"
                                               placeholder="11:00 AM"
                                               aria-label="{{ translate('Date_&_Time') }}">
                                        <button type="button"
                                                class="call-wrapup__time-btn"
                                                id="wrapup-followup-time-btn"
                                                data-time-for="wrapup-followup-time"
                                                aria-label="Choose time">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 8v4.5l3 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                        </button>
                                    </div>
                                    <input type="hidden" id="wrapup-followup-time" value="">
                                </div>
                            </div>
                            <div class="call-wrapup__field">
                                <label for="wrapup-followup-reason">{{ translate('What_needs_to_be_done') }} <span class="call-wrapup__req">*</span></label>
                                @if($lead?->lead_type === 'customer')
                                    @include('leadmanagement::admin.leads.progress._action-picker', ['target' => 'wrapup-followup-reason'])
                                @endif
                                <textarea id="wrapup-followup-reason" name="next_followup_reason" class="form-control" rows="2" maxlength="1000" placeholder="{{ translate('What_to_do_on_next_follow_up_placeholder') }}" required>{{ old('next_followup_reason', '') }}</textarea>
                            </div>
                        </div>

                        <p id="wrapup-no-followup-hint" class="call-wrapup__followup-skip-note" hidden>
                            @if($existingFutureFollowup)
                                Existing follow-up ({{ $existingFutureFollowup }}) will be kept unchanged.
                            @else
                                {{ translate('Close_record_before_skipping_followup') }}
                            @endif
                        </p>
                        <div id="wrapup-close-required" class="call-wrapup__followup-close" hidden>
                            <p>{{ translate('Open_lead_close_before_skipping_followup') }}</p>
                            <button type="button" class="btn btn-sm btn--primary" data-wrapup-split-toggle>
                                {{ translate('View_side_by_side') }}
                            </button>
                        </div>
                    </div>
                @endif

                @if($call->booking && $bookingIsOpen)
                    @php
                        $existingBookingFutureFollowup = $bookingHasFutureFollowup
                            ? optional(\Modules\BookingModule\Entities\BookingFollowup::query()
                                ->where('booking_id', $call->booking_id)
                                ->where('for', $bookingFollowupParty)
                                ->where('status', 'scheduled')
                                ->where('date', '>', now())
                                ->orderBy('date')
                                ->first()?->date)?->format('d M, h:i A')
                            : null;
                    @endphp
                    <div class="call-wrapup__followup-box" id="wrapup-booking-followup-box">
                        <div class="call-wrapup__followup-head">
                            <span class="call-wrapup__followup-title">
                                {{ translate('Next_follow_up') }} · {{ translate(ucfirst($bookingFollowupParty)) }}
                                @if($existingBookingFutureFollowup)
                                    <span class="call-wrapup__followup-current">Scheduled: {{ $existingBookingFutureFollowup }}</span>
                                @endif
                            </span>
                            <label class="call-wrapup__toggle" for="wrapup-booking-no-followup">
                                <input type="checkbox"
                                       id="wrapup-booking-no-followup"
                                       name="booking_no_new_followup"
                                       value="1"
                                       autocomplete="off">
                                <span>{{ translate('No_new_followup_needed') }}</span>
                            </label>
                        </div>
                        <div class="call-wrapup__followup-fields" id="wrapup-booking-followup-row">
                            <div class="call-wrapup__field call-wrapup__field--datetime">
                                <label for="wrapup-booking-followup-date">{{ translate('Date_&_Time') }} <span class="call-wrapup__req">*</span></label>
                                <input type="hidden" id="wrapup-booking-followup-at" name="booking_next_followup_at" value="{{ old('booking_next_followup_at', '') }}">
                                <div class="call-wrapup__datetime" id="wrapup-booking-followup-datetime">
                                    <input id="wrapup-booking-followup-date"
                                           class="form-control call-wrapup__date-field"
                                           type="text"
                                           inputmode="none"
                                           autocomplete="off"
                                           placeholder="Select a date"
                                           readonly>
                                    <div class="call-wrapup__time-control">
                                        <input id="wrapup-booking-followup-time-entry"
                                               class="call-wrapup__time-entry"
                                               type="text"
                                               inputmode="text"
                                               autocomplete="off"
                                               spellcheck="false"
                                               placeholder="11:00 AM"
                                               aria-label="{{ translate('Date_&_Time') }}">
                                        <button type="button"
                                                class="call-wrapup__time-btn"
                                                id="wrapup-booking-followup-time-btn"
                                                data-time-for="wrapup-booking-followup-time"
                                                aria-label="Choose time">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 8v4.5l3 2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                        </button>
                                    </div>
                                    <input type="hidden" id="wrapup-booking-followup-time" value="">
                                </div>
                            </div>
                            <div class="call-wrapup__field">
                                <label for="wrapup-booking-followup-reason">{{ translate('What_needs_to_be_done') }} <span class="call-wrapup__req">*</span></label>
                                <textarea id="wrapup-booking-followup-reason"
                                          name="booking_next_followup_reason"
                                          class="form-control"
                                          rows="2"
                                          maxlength="1000"
                                          placeholder="{{ translate('What_to_do_on_next_follow_up_placeholder') }}">{{ old('booking_next_followup_reason', '') }}</textarea>
                            </div>
                        </div>
                        <p id="wrapup-booking-no-followup-hint" class="call-wrapup__followup-skip-note" hidden>
                            @if($existingBookingFutureFollowup)
                                Existing follow-up ({{ $existingBookingFutureFollowup }}) will be kept unchanged.
                            @else
                                {{ translate('Close_record_before_skipping_followup') }}
                            @endif
                        </p>
                        <div id="wrapup-booking-close-required" class="call-wrapup__followup-close" hidden>
                            <p>{{ translate('Open_booking_close_before_skipping_followup') }}</p>
                            <button type="button" class="btn btn-sm btn--primary" data-wrapup-split-toggle>
                                {{ translate('View_side_by_side') }}
                            </button>
                        </div>
                    </div>
                @endif

                @php
                    $waCtx = is_array($whatsappContext ?? null) ? $whatsappContext : [];
                    $waApplicable = ! empty($waCtx['applicable']);
                    $waSessionOpen = ! empty($waCtx['session_open']);
                    $waAlreadySent = ! empty($waCtx['already_sent']);
                    $waKeepPrevious = $editingWrapup && filled($call->wrapup_whatsapp_status);
                    $waCloudConfigured = ! empty($waCtx['cloud_configured']);
                    $waDefaultMode = ($waAlreadySent || $waKeepPrevious)
                        ? 'already_sent'
                        : ($waCloudConfigured ? 'send' : 'skip');
                    $waSkipReasons = $whatsappSkipReasons ?? \Modules\LeadManagement\Services\CallWrapupWhatsAppService::SKIP_REASONS;
                    $waMinMsg = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::MIN_MESSAGE_LENGTH;
                    $waMinOther = \Modules\LeadManagement\Services\CallWrapupWhatsAppService::MIN_OTHER_SKIP_DETAILS;
                    $waCanSendOther = ! empty($waCtx['can_send_other_phone']);
                    $waRecipientOptions = is_array($waCtx['recipient_options'] ?? null) ? $waCtx['recipient_options'] : [];
                    $waDefaultRecipientDigits = \Modules\LeadManagement\Services\PartyPhoneDirectory::normalizeDigits((string) ($waCtx['phone'] ?? ''));
                @endphp
                @if($waApplicable)
                    <div id="wrapup-wa-box"
                         class="call-wrapup__wa-box {{ $waAlreadySent ? 'is-sent' : ($waSessionOpen ? 'is-open' : 'is-template') }}"
                         data-wa-applicable="1"
                         data-wa-session-open="{{ $waSessionOpen ? '1' : '0' }}"
                         data-wa-already-sent="{{ ($waAlreadySent || $waKeepPrevious) ? '1' : '0' }}"
                         data-wa-cloud-configured="{{ $waCloudConfigured ? '1' : '0' }}"
                         data-wa-templates-url="{{ $whatsappTemplatesUrl ?? route('admin.calls.wrap-up.whatsapp-templates') }}"
                         data-wa-draft-url="{{ $whatsappDraftUrl ?? route('admin.calls.wrap-up.whatsapp-draft', $call) }}"
                         data-wa-customer-name="{{ $waCtx['friendly_name'] ?? '' }}"
                         data-wa-phone="{{ $waCtx['phone'] ?? '' }}"
                         data-wa-service-name="{{ $waCtx['service_name'] ?? '' }}"
                         data-wa-callback-time="{{ $waCtx['callback_time'] ?? '' }}"
                         data-wa-preferred-template="{{ $waCtx['preferred_template'] ?? '' }}"
                         data-wa-is-not-picked="{{ ! empty($waCtx['is_not_picked']) ? '1' : '0' }}"
                         data-wa-min-msg="{{ $waMinMsg }}"
                         data-wa-min-other="{{ $waMinOther }}"
                         data-wa-default-phone="{{ $waCtx['phone'] ?? '' }}"
                         data-wa-recipient-url="{{ route('admin.calls.wrap-up.whatsapp-recipient', $call) }}"
                         data-wa-can-send-other="{{ $waCanSendOther ? '1' : '0' }}"
                         data-wa-original-session-open="{{ $waSessionOpen ? '1' : '0' }}">
                        <input type="hidden" id="wrapup-wa-mode" name="whatsapp_mode" value="{{ $waDefaultMode }}">
                        <input type="hidden" id="wrapup-wa-send-type" name="whatsapp_send_type" value="{{ $waSessionOpen ? 'text' : 'template' }}">
                        <input type="hidden" id="wrapup-wa-send-to" name="whatsapp_send_to" value="called">
                        <input type="hidden" id="wrapup-wa-recipient-phone" name="whatsapp_recipient_phone" value="{{ $waCtx['phone'] ?? '' }}">

                        <div class="call-wrapup__wa-head">
                            <div class="call-wrapup__wa-title">
                                <span class="material-icons" aria-hidden="true">chat</span>
                                <strong>WhatsApp update to customer</strong>
                                @if(!empty($waCtx['phone']))
                                    <span class="call-wrapup__wa-recipient" title="Message will be sent to this number">
                                        <span class="material-icons" aria-hidden="true">{{ !empty($waCtx['recipient_name']) ? 'person' : 'phone_iphone' }}</span>
                                        @if(!empty($waCtx['recipient_name']))
                                            <span class="call-wrapup__wa-recipient-name" title="{{ $waCtx['recipient_name'] }}">{{ $waCtx['recipient_name'] }}</span>
                                            <span aria-hidden="true">·</span>
                                        @endif
                                        <span class="call-wrapup__wa-recipient-phone" id="wrapup-wa-recipient-phone-label">{{ $waCtx['phone'] }}</span>
                                    </span>
                                @endif
                                @if($waAlreadySent)
                                    <span class="call-wrapup__chip is-ok">Already sent · {{ $waCtx['already_sent_at'] }}</span>
                                @elseif($waKeepPrevious)
                                    <span class="call-wrapup__chip is-ok">Keep current WhatsApp</span>
                                @elseif(!$waCloudConfigured)
                                    <span class="call-wrapup__chip is-need">API not configured</span>
                                @elseif($waSessionOpen)
                                    <span class="call-wrapup__chip is-ok" id="wrapup-wa-window-chip">24h window open</span>
                                @else
                                    <span class="call-wrapup__chip is-need" id="wrapup-wa-window-chip">24h closed · Template only</span>
                                @endif
                            </div>

                            @if($waCloudConfigured)
                                <div class="call-wrapup__wa-tabs" role="group" aria-label="WhatsApp action">
                                    @if($waAlreadySent || $waKeepPrevious)
                                        <button type="button" class="call-wrapup__wa-tab is-active" data-wa-switch="already_sent">{{ $waAlreadySent ? 'Keep sent' : 'Keep current' }}</button>
                                        <button type="button" class="call-wrapup__wa-tab" data-wa-switch="send">{{ $waAlreadySent ? 'Send another' : 'Send WhatsApp' }}</button>
                                    @else
                                        <button type="button" class="call-wrapup__wa-tab is-active" data-wa-switch="send">Send WhatsApp</button>
                                        <button type="button" class="call-wrapup__wa-tab" data-wa-switch="skip">Skip</button>
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if($waAlreadySent)
                            <div id="wrapup-wa-already-pane" class="call-wrapup__wa-already">
                                <span>Outbound WhatsApp already sent at <strong>{{ $waCtx['already_sent_at'] }}</strong>.</span>
                                @if(!empty($waCtx['already_sent_snippet']))
                                    <div class="call-wrapup__wa-snippet">"{{ $waCtx['already_sent_snippet'] }}"</div>
                                @endif
                            </div>
                        @endif

                        @if($waCloudConfigured)
                            <div id="wrapup-wa-send-pane" class="call-wrapup__wa-pane" @if($waDefaultMode !== 'send') hidden @endif>
                                @if($waCanSendOther)
                                    <div class="call-wrapup__wa-recipient-picker" id="wrapup-wa-recipient-picker">
                                        <div class="call-wrapup__wa-recipient-picker-bar">
                                            <div class="call-wrapup__wa-recipient-picker-head">
                                                <span>Send WhatsApp to</span>
                                                <strong id="wrapup-wa-recipient-default-label">{{ $waCtx['phone'] ?? 'original number' }}</strong>
                                            </div>
                                            <button type="button"
                                                    id="wrapup-wa-send-other-btn"
                                                    class="call-wrapup__wa-send-other-btn"
                                                    aria-expanded="false"
                                                    aria-controls="wrapup-wa-recipient-options-wrap">
                                                Send to other
                                            </button>
                                        </div>
                                        <div id="wrapup-wa-recipient-options-wrap" class="call-wrapup__wa-recipient-options-wrap" hidden>
                                            <div class="call-wrapup__wa-recipient-options call-wrapup__wa-recipient-options--sr" aria-hidden="true">
                                                @forelse($waRecipientOptions as $option)
                                                    @php
                                                        $optDigits = (string) ($option['phone_digits'] ?? '');
                                                        $optKind = (string) ($option['kind'] ?? 'other');
                                                        $isDefault = $waDefaultRecipientDigits !== null && $optDigits === $waDefaultRecipientDigits;
                                                    @endphp
                                                    <input type="radio"
                                                           name="wrapup_wa_recipient_choice"
                                                           value="{{ $optDigits }}"
                                                           data-wa-recipient-kind="{{ $optKind }}"
                                                           @checked($isDefault)>
                                                @empty
                                                    <input type="radio" name="wrapup_wa_recipient_choice" value="{{ $waDefaultRecipientDigits }}" data-wa-recipient-kind="called" checked>
                                                @endforelse
                                                <input type="radio" name="wrapup_wa_recipient_choice" value="new" data-wa-recipient-kind="new">
                                            </div>
                                            @php
                                                $waSavedOtherOptions = collect($waRecipientOptions)->filter(function ($option) use ($waDefaultRecipientDigits) {
                                                    $digits = (string) ($option['phone_digits'] ?? '');
                                                    $kind = (string) ($option['kind'] ?? 'other');
                                                    return $digits !== '' && $digits !== (string) $waDefaultRecipientDigits && in_array($kind, ['other', 'main'], true);
                                                })->values();
                                            @endphp
                                            @if($waSavedOtherOptions->isNotEmpty())
                                                <div class="call-wrapup__wa-saved-others" role="group" aria-label="Saved other numbers">
                                                    @foreach($waSavedOtherOptions as $option)
                                                        <button type="button"
                                                                class="call-wrapup__wa-saved-other"
                                                                data-wa-saved-other="{{ $option['phone_digits'] }}">
                                                            {{ $option['display'] ?? $option['phone_digits'] }}
                                                        </button>
                                                    @endforeach
                                                </div>
                                            @endif
                                            <div id="wrapup-wa-new-phone-wrap" class="call-wrapup__wa-new-phone">
                                                <label for="wrapup-wa-new-phone">Other number <span class="call-wrapup__req">*</span></label>
                                                <input type="text"
                                                       id="wrapup-wa-new-phone"
                                                       name="whatsapp_other_phone"
                                                       class="form-control"
                                                       maxlength="32"
                                                       inputmode="tel"
                                                       autocomplete="off"
                                                       placeholder="Enter the other number">
                                            </div>
                                        </div>
                                        <p id="wrapup-wa-recipient-error" class="call-wrapup__hint text-danger mb-0" hidden></p>
                                    </div>
                                @endif
                                @if($waSessionOpen)
                                    <div class="call-wrapup__wa-sendtype-bar" id="wrapup-wa-sendtype-bar">
                                        <span class="call-wrapup__wa-sendtype-label">Message type</span>
                                        <div class="call-wrapup__wa-tabs" role="group" aria-label="WhatsApp message type">
                                            <button type="button" class="call-wrapup__wa-tab is-active" data-wa-sendtype="text">Free text</button>
                                            <button type="button" class="call-wrapup__wa-tab" data-wa-sendtype="template">Meta template</button>
                                        </div>
                                    </div>
                                @endif

                                @if($waSessionOpen)
                                    <div id="wrapup-wa-text-subpane" class="call-wrapup__wa-subpane">
                                        <div class="call-wrapup__wa-toolbar">
                                            <label for="wrapup-wa-message">Message to <span id="wrapup-wa-message-phone">{{ $waCtx['phone'] ?: 'customer' }}</span> <span class="call-wrapup__req">*</span></label>
                                            <div class="call-wrapup__wa-tools">
                                                <span id="wrapup-wa-msg-count" class="call-wrapup__counter">0 / {{ $waMinMsg }} min</span>
                                                <button type="button" id="wrapup-wa-draft-btn" class="btn call-wrapup__btn-ghost call-wrapup__wa-draft-btn">
                                                    <span class="material-icons" aria-hidden="true">auto_awesome</span>
                                                    Draft from remarks
                                                </button>
                                            </div>
                                        </div>
                                        <textarea id="wrapup-wa-message"
                                                  name="whatsapp_message"
                                                  class="form-control"
                                                  rows="3"
                                                  maxlength="1500"
                                                  placeholder="{{ !empty($waCtx['is_not_picked']) ? 'We tried reaching you from Panun Kaergar…' : 'Write a polite customer summary of what was discussed on this call…' }}">{{ old('whatsapp_message', $waCtx['default_draft'] ?? '') }}</textarea>
                                    </div>
                                @endif

                                <div id="wrapup-wa-template-subpane" class="call-wrapup__wa-subpane" @if($waSessionOpen) hidden @endif>
                                    <input type="hidden" id="wrapup-wa-template" name="whatsapp_template_name" value="">
                                    <input type="hidden" id="wrapup-wa-template-lang" name="whatsapp_template_language" value="en">

                                    <div id="wrapup-wa-tpl-selected" class="call-wrapup__wa-tpl-selected" hidden>
                                        <div class="call-wrapup__wa-tpl-selected-info">
                                            <span class="material-icons" aria-hidden="true">description</span>
                                            <div class="call-wrapup__wa-tpl-selected-text">
                                                <strong id="wrapup-wa-tpl-selected-title"></strong>
                                                <span id="wrapup-wa-tpl-selected-meta"></span>
                                            </div>
                                        </div>
                                        <button type="button" id="wrapup-wa-tpl-change-btn" class="btn call-wrapup__btn-ghost call-wrapup__wa-tpl-change-btn">
                                            <span class="material-icons" aria-hidden="true">swap_horiz</span>
                                            Choose another
                                        </button>
                                    </div>

                                    <div id="wrapup-wa-tpl-picker" class="call-wrapup__wa-tpl-picker">
                                        <div class="call-wrapup__wa-tpl-picker-head">
                                            <div class="call-wrapup__wa-tpl-search-wrap">
                                                <span class="material-icons" aria-hidden="true">search</span>
                                                <input type="search"
                                                       id="wrapup-wa-tpl-search"
                                                       class="form-control call-wrapup__wa-tpl-search"
                                                       placeholder="Search approved Meta templates by name or message text…"
                                                       autocomplete="off">
                                            </div>
                                            <div class="call-wrapup__wa-tpl-filters-row">
                                                <div class="call-wrapup__wa-tpl-filters" role="group" aria-label="Template group">
                                                    <button type="button" class="call-wrapup__wa-filter-pill is-active" data-wa-tpl-filter="recommended">Recommended</button>
                                                    <button type="button" class="call-wrapup__wa-filter-pill" data-wa-tpl-filter="customer">Customer</button>
                                                    <button type="button" class="call-wrapup__wa-filter-pill" data-wa-tpl-filter="all">All / Other</button>
                                                </div>
                                                <button type="button" id="wrapup-wa-tpl-full-btn" class="call-wrapup__wa-view-toggle" aria-pressed="false" title="Expand or collapse all template messages at once">
                                                    <span class="material-icons" aria-hidden="true">subject</span>
                                                    <span>Full all</span>
                                                </button>
                                            </div>
                                        </div>
                                        <div id="wrapup-wa-tpl-list" class="call-wrapup__wa-tpl-list" role="listbox" aria-label="Approved WhatsApp templates">
                                            <div class="call-wrapup__wa-tpl-empty">Loading approved Meta templates…</div>
                                        </div>
                                    </div>

                                    <div id="wrapup-wa-template-context" data-json="{{ json_encode($waCtx['template_context'] ?? null) }}" hidden></div>
                                    <div id="wrapup-wa-template-status" class="call-wrapup__hint" hidden></div>
                                    <div id="wrapup-wa-ctx-bar" hidden></div>
                                    <div id="wrapup-wa-template-vars" class="call-wrapup__wa-vars" hidden></div>
                                    <div id="wrapup-wa-template-preview-wrap" class="call-wrapup__wa-preview-wrap" hidden>
                                        <div class="call-wrapup__wa-preview-head">
                                            <span class="material-icons" aria-hidden="true">visibility</span>
                                            <span>WhatsApp preview · will send to <strong id="wrapup-wa-preview-phone">{{ $waCtx['phone'] ?: 'customer' }}</strong></span>
                                        </div>
                                        <div id="wrapup-wa-template-preview" class="call-wrapup__wa-preview"></div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div id="wrapup-wa-skip-pane" class="call-wrapup__wa-pane" @if($waDefaultMode !== 'skip') hidden @endif>
                            <div class="call-wrapup__wa-skip-grid">
                                <div class="call-wrapup__field">
                                    <label for="wrapup-wa-skip-category">Why skip WhatsApp? <span class="call-wrapup__req">*</span></label>
                                    <select id="wrapup-wa-skip-category" name="whatsapp_skip_category" class="form-select js-select js-select-manual" data-placeholder="Select reason">
                                        <option value="">Select reason</option>
                                        @foreach($waSkipReasons as $waSkipOpt)
                                            <option value="{{ $waSkipOpt }}">{{ $waSkipOpt }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="call-wrapup__field">
                                    <label for="wrapup-wa-skip-details">Details <span id="wrapup-wa-skip-details-req" class="call-wrapup__req" hidden>*</span></label>
                                    <input type="text"
                                           id="wrapup-wa-skip-details"
                                           name="whatsapp_skip_details"
                                           class="form-control"
                                           maxlength="300"
                                           placeholder="Optional details (required if Other)">
                                </div>
                            </div>
                            <p class="call-wrapup__hint">WhatsApp skips on customer calls are tracked in the manager digest.</p>
                        </div>
                    </div>
                @endif

                <div class="call-wrapup__submit">
                    <span id="wrapup-submit-note" class="call-wrapup__submit-note" role="status"></span>
                    <button type="submit" id="wrapup-save-btn" class="btn btn--primary call-wrapup__save-btn" disabled>{{ $editingWrapup ? translate('Save_wrap_up_changes') : translate('Save_and_finish_call') }}</button>
                    @if($isLinked)
                        <label class="call-wrapup__open-after" for="wrapup-open-linked">
                            <input type="checkbox" id="wrapup-open-linked" checked>
                            <span>Open linked lead or booking after close</span>
                        </label>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- 4. NOT RELEVANT --}}
    @php
        $notRelevantGuard = is_array($notRelevantGuard ?? null) ? $notRelevantGuard : [
            'status' => 'direct',
            'block_reason' => null,
            'warnings' => [],
            'min_details' => \Modules\LeadManagement\Services\CallWrapupService::SKIP_DETAILS_MIN,
            'disallowed_categories' => [],
            'requires_confirm' => false,
            'audit_flag' => false,
        ];
        $skipGuardStatus = (string) ($notRelevantGuard['status'] ?? 'direct');
        $skipGuardBlocked = $skipGuardStatus === \Modules\LeadManagement\Services\CallLinkGuardService::STATUS_BLOCKED;
        $skipGuardConfirm = ! $skipGuardBlocked && ! empty($notRelevantGuard['requires_confirm']);
        $skipMinDetails = max(\Modules\LeadManagement\Services\CallWrapupService::SKIP_DETAILS_MIN, (int) ($notRelevantGuard['min_details'] ?? \Modules\LeadManagement\Services\CallWrapupService::SKIP_DETAILS_MIN));
        $skipDisallowed = is_array($notRelevantGuard['disallowed_categories'] ?? null) ? $notRelevantGuard['disallowed_categories'] : [];
        $skipWarnings = is_array($notRelevantGuard['warnings'] ?? null) ? $notRelevantGuard['warnings'] : [];
        $availableSkipReasons = array_values(array_filter(
            $notRelevantReasons,
            static fn (string $reason): bool => ! in_array($reason, $skipDisallowed, true)
        ));
        $skipPlaceholderRequired = $skipMinDetails > \Modules\LeadManagement\Services\CallWrapupService::SKIP_DETAILS_MIN
            ? 'Explain why this call is not relevant (at least '.$skipMinDetails.' characters)'
            : translate('Additional_details_required');
    @endphp
    <details class="call-wrapup__acc call-wrapup__acc--skip {{ $skipGuardBlocked ? 'is-blocked' : ($skipGuardConfirm ? 'is-guarded' : '') }}">
        <summary class="call-wrapup__acc-head">
            <div class="call-wrapup__acc-title">
                <span class="call-wrapup__section-icon is-muted" aria-hidden="true">
                    <span class="material-icons">{{ $skipGuardBlocked ? 'block' : 'do_not_disturb_on' }}</span>
                </span>
                <strong>{{ translate('Not_relevant') }}</strong>
                @if($skipGuardBlocked)
                    <span class="call-wrapup__chip is-danger">Not allowed</span>
                @elseif($skipGuardConfirm)
                    <span class="call-wrapup__chip is-need">Review required</span>
                @endif
            </div>
            <div class="call-wrapup__acc-right">
                <span class="call-wrapup__acc-meta">
                    {{ $skipGuardBlocked ? 'Link this call to its open record instead' : translate('Use_this_only_if_the_call_is_not_a_lead_booking_or_provider') }}
                </span>
                <span class="material-icons call-wrapup__acc-chevron" aria-hidden="true">expand_more</span>
            </div>
        </summary>
        <div class="call-wrapup__acc-body">
            @if($skipGuardBlocked)
                <div class="call-wrapup__skip-guard is-danger" role="alert">
                    <span class="material-icons" aria-hidden="true">gpp_bad</span>
                    <div>
                        <strong>Cannot mark this call as Not relevant</strong>
                        <p>{{ $notRelevantGuard['block_reason'] }}</p>
                    </div>
                </div>
            @else
                @if($skipGuardConfirm && $skipWarnings !== [])
                    <div class="call-wrapup__skip-guard is-warn" role="status">
                        <span class="material-icons" aria-hidden="true">warning_amber</span>
                        <div>
                            <strong>Double-check before skipping this call</strong>
                            <ul>
                                @foreach($skipWarnings as $warningLine)
                                    <li>{{ $warningLine }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif
                <form id="wrapup-skip-form"
                      method="post"
                      action="{{ route('admin.calls.wrap-up.store', $call) }}"
                      class="call-wrapup__skip is-flat"
                      data-min-details="{{ $skipMinDetails }}"
                      data-requires-confirm="{{ $skipGuardConfirm ? '1' : '0' }}">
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
                            @foreach($availableSkipReasons as $presetReason)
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
                                      data-placeholder-required="{{ $skipPlaceholderRequired }}"
                                      placeholder="{{ translate('Select_a_reason_then_add_details') }}">{{ old('skip_details', '') }}</textarea>
                        </div>
                        @if($skipGuardConfirm)
                            <label class="call-wrapup__skip-confirm" for="wrapup-skip-confirm">
                                <input type="checkbox" id="wrapup-skip-confirm" name="confirm_not_relevant" value="1" autocomplete="off">
                                <span>I confirm this call is genuinely not a lead, booking, or provider enquiry. (Reviewed in the manager digest.)</span>
                            </label>
                        @endif
                        <div class="call-wrapup__skip-actions">
                            <span id="wrapup-skip-note" class="call-wrapup__submit-note" hidden></span>
                            <button type="submit" id="wrapup-skip-submit" class="btn call-wrapup__btn-ghost" disabled>{{ translate('Mark_not_relevant_and_finish') }}</button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </details>
</div>
