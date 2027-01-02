@if(empty($inModal))
    @php
        $leadIndexBackUrl = $leadIndexBackUrl ?? route('admin.lead.index');
    @endphp
    <div class="lead-detail-topbar">
        <nav class="breadcrumb-bar" aria-label="breadcrumb">
            <a href="{{ $leadIndexBackUrl }}">{{ translate('Leads') }}</a>
            <span class="material-icons">chevron_right</span>
            <span class="breadcrumb-bar__current">#{{ $lead->id }}@if($leadNameForDisplay !== '') — {{ $leadNameForDisplay }}@endif</span>
        </nav>
        <a href="{{ $leadIndexBackUrl }}" class="lead-detail-topbar__back">
            <span class="material-icons">arrow_back</span>
            {{ translate('Back_to_Leads') }}
        </a>
    </div>
@endif

<section class="lead-hero">
    <div class="lead-hero__top">
        <div class="lead-avatar" aria-hidden="true">{{ $leadInitials }}</div>
        <div class="lead-identity">
            @php $leadNameEditOpen = $errors->has('name'); @endphp
            <div class="lead-name-row" id="lead-name-row">
                <div id="lead-name-view" class="lead-name-view{{ $leadNameEditOpen ? ' d-none' : '' }}">
                    <h1 class="lead-name">
                        <span class="lead-name__id" title="{{ translate('Lead_ID') }}">#{{ $lead->id }}</span>
                        <span class="lead-name__text">{{ $leadNameForDisplay !== '' ? $leadNameForDisplay : translate('Lead_Details') }}</span>
                        @can('lead_update')
                            <button type="button"
                                    id="lead-name-edit-btn"
                                    class="lead-status-edit-btn"
                                    title="{{ translate('Edit') }} {{ translate('Name') }}">
                                <span class="material-icons" aria-hidden="true">edit</span>
                            </button>
                        @endcan
                        @if(in_array($lead->lead_type, [\Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER, \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER], true))
                            @include('leadmanagement::admin.leads.partials._lead-temperature-control', ['lead' => $lead])
                        @endif
                    </h1>
                </div>
                @can('lead_update')
                    <div id="lead-name-edit" class="lead-name-edit{{ $leadNameEditOpen ? '' : ' d-none' }}">
                        <form method="POST" action="{{ route('admin.lead.update', $lead->id) }}" class="lead-name-form">
                            @csrf
                            @method('PUT')
                            @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                            <label class="visually-hidden" for="lead-name-input">{{ translate('Name') }}</label>
                            <input type="text"
                                   name="name"
                                   id="lead-name-input"
                                   class="form-control form-control-sm"
                                   maxlength="255"
                                   value="{{ old('name', $lead->name) }}"
                                   placeholder="{{ translate('Name') }}">
                            <button type="submit" class="ld-btn ld-btn-primary ld-btn-sm">{{ translate('Update') }}</button>
                            <button type="button" id="lead-name-cancel-btn" class="ld-btn ld-btn-outline ld-btn-sm">{{ translate('Cancel') }}</button>
                        </form>
                        @error('name')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                @endcan
            </div>
            <div class="lead-contact">
                <a href="tel:{{ \Modules\WhatsAppModule\Support\LeadPhoneDisplay::telHref($lead->phone_number) }}" class="phone">
                    <span class="material-icons">phone</span>
                    @include('leadmanagement::admin.leads.partials._phone-display', ['phone' => $lead->phone_number])
                </a>
                @include('adminmodule::partials._copy-phone-btn', ['phone' => \Modules\WhatsAppModule\Support\LeadPhoneDisplay::copyValue($lead->phone_number)])
            </div>
            <div class="lead-meta">
                @if(!empty($isBookedCustomerStatus) && !empty($leadBooking) && !empty($leadBooking['id']))
                    <span>{{ translate('Booking_ID') }}: <a href="{{ route('admin.booking.details', $leadBooking['id']) }}" @if(!empty($inModal)) target="_top" @endif>{{ $leadBooking['readable_id'] ?? $leadBooking['id'] }}</a></span>
                @endif
                @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER)
                    <span>
                        {{ translate('Is_Added_in_Panel') }}:
                        @if(!empty($panelProviderMatch))
                            <a href="{{ $panelProviderMatch['url'] }}" @if(!empty($inModal)) target="_top" @endif>{{ $panelProviderMatch['name'] }}</a>
                        @else
                            {{ translate('No_match_found') }}
                        @endif
                    </span>
                @endif
            </div>
        </div>
        <div class="lead-badges">
            <span class="chip chip--{{ $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER ? 'success' : ($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER ? 'primary' : ($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_INVALID ? 'danger' : 'info')) }}">
                {{ \Modules\LeadManagement\Entities\Lead::leadTypes()[$lead->lead_type] ?? $lead->lead_type }}
            </span>
            <span class="chip chip--{{ !empty($leadOpenStatus) ? 'danger' : 'success' }}">
                {{ !empty($leadOpenStatus) ? translate('Open') : translate('Closed') }}
            </span>
            @if($lead->isNonResponsive())
                <span class="chip chip--warning">{{ translate('Non_Responsive') }}</span>
            @endif
            @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER && !empty($typeHistoryDisplay['header_status']))
                <div id="provider-header-status-view" class="lead-badges__status-control">
                    <span class="chip chip--status"
                          id="provider-header-status-text"
                          style="background-color: {{ $typeHistoryDisplay['header_status_color'] ?? '#0d6efd' }};">
                        {{ $typeHistoryDisplay['header_status'] }}
                    </span>
                </div>
            @elseif($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && !empty($typeHistoryDisplay['header_status']))
                <div id="customer-header-status-view" class="lead-badges__status-control">
                    <span class="chip chip--status"
                          id="customer-header-status-text"
                          style="background-color: {{ $typeHistoryDisplay['header_status_color'] ?? '#0d6efd' }};">
                        {{ $typeHistoryDisplay['header_status'] }}
                    </span>
                </div>
            @endif
            @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER)
                <span class="chip chip--primary">{{ $lead->outbound_enquiries_count }} {{ translate('Outbound_Enquiries') }}</span>
            @endif
            @if(!empty($followupNeedsAttention))
                <span class="chip chip--{{ !empty($pendingFollowupIsOverdue) ? 'danger' : 'warning' }}">
                    {{ !empty($pendingFollowupIsOverdue) ? translate('Missed_Follow_up') : translate('Follow_up_due') }}
                </span>
            @endif
        </div>
        @if(!empty($inModal))
            <div class="lead-hero__assignee" id="lead-hero-assignee">
                <span class="lead-hero__assignee-kicker">{{ translate('Assigned_To') }}</span>
                <strong>{{ $handledByName ?: '—' }}</strong>
            </div>
        @endif
    </div>

    @if(!empty($inModal))
        @php
            $modalDetailRows = [];
            $historyValue = function (string $label) use ($typeHistoryDisplay): string {
                $historyRows = array_merge(
                    is_array($typeHistoryDisplay['rows'] ?? null) ? $typeHistoryDisplay['rows'] : [],
                    is_array($typeHistoryDisplay['basic'] ?? null) ? $typeHistoryDisplay['basic'] : [],
                    is_array($typeHistoryDisplay['service'] ?? null) ? $typeHistoryDisplay['service'] : []
                );
                foreach ($historyRows as $row) {
                    if (!is_array($row) || ($row['label'] ?? '') !== $label) {
                        continue;
                    }
                    $value = $row['value'] ?? '';
                    if (!empty($row['raw'])) {
                        $value = html_entity_decode(strip_tags((string) $value));
                    }
                    $value = trim((string) $value);
                    return ($value !== '' && $value !== '—') ? $value : '';
                }
                return '';
            };
            $pushDetail = function (string $label, string $value) use (&$modalDetailRows): void {
                $value = trim($value);
                if ($value === '' || $value === '—') {
                    return;
                }
                $modalDetailRows[] = ['label' => $label, 'value' => $value];
            };
            $serviceParts = array_values(array_filter([
                $historyValue(translate('Category')),
                $historyValue(translate('Sub_Category')),
                $historyValue(translate('Service')),
                $historyValue(translate('Service_Category')),
            ]));
            $locationParts = array_values(array_filter([
                $historyValue(translate('Zone')),
                $historyValue(translate('Area')),
                $historyValue(translate('District')),
            ]));
            $modalDetailRows[] = ['label' => translate('Source'), 'value' => trim((string) ($lead->source?->name ?? '')) ?: '—'];
            $modalDetailRows[] = ['label' => translate('Service'), 'value' => $serviceParts !== [] ? implode(' · ', $serviceParts) : '—'];
            $modalDetailRows[] = ['label' => translate('Location'), 'value' => $locationParts !== [] ? implode(' · ', $locationParts) : '—'];
            $createdByDetail = trim((string) ($createdByName ?? '')) ?: '—';
            if (!empty($createdByOriginLabel)) {
                $createdByDetail .= ' · '.$createdByOriginLabel;
            }
            $modalDetailRows[] = ['label' => translate('Created_By'), 'value' => $createdByDetail];
            $modalDetailRows[] = ['label' => translate('Recieved_On'), 'value' => $lead->date_time_of_lead_received?->format('d M Y, h:i A') ?? '—'];
            $pushDetail(translate('Details'), $historyValue(translate('Service_Additional_Details_(Optional)')) ?: $historyValue(translate('Service_Details')) ?: $historyValue(translate('Remarks')));
            $pushDetail(translate('Estimated_Date_Time_of_Service'), $historyValue(translate('Estimated_Date_Time_of_Service')));
        @endphp
        <dl class="lead-hero__details" id="lead-hero-details">
            @foreach($modalDetailRows as $row)
                <div>
                    <dt>{{ $row['label'] }}</dt>
                    <dd>{{ $row['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_UNKNOWN && $lead->isNonResponsive())
        <div class="alert alert-secondary py-2 px-3 mt-2 mb-0">
            <strong>{{ translate('Non_Responsive') }}</strong>
            — {{ translate('Unknown_lead_closed_as_non_responsive') }}
            @if($lead->non_responsive_at)
                <span class="d-block small mt-1">{{ translate('Closed_on') }} {{ $lead->non_responsive_at->format('d M Y, h:i A') }}</span>
            @endif
            @if(trim((string) $lead->non_responsive_remarks) !== '')
                <span class="d-block small">{{ $lead->non_responsive_remarks }}</span>
            @endif
        </div>
    @elseif($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && $lead->isNonResponsive())
        <div class="alert alert-secondary py-2 px-3 mt-2 mb-0">
            <strong>{{ translate('Non_Responsive') }}</strong>
            — {{ translate('Customer_lead_closed_as_non_responsive') }}
            @if($lead->non_responsive_at)
                <span class="d-block small mt-1">{{ translate('Closed_on') }} {{ $lead->non_responsive_at->format('d M Y, h:i A') }}</span>
            @endif
            @if(trim((string) $lead->non_responsive_remarks) !== '')
                <span class="d-block small">{{ $lead->non_responsive_remarks }}</span>
            @endif
        </div>
    @elseif($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER && $lead->isNonResponsive())
        <div class="alert alert-secondary py-2 px-3 mt-2 mb-0">
            <strong>{{ translate('Non_Responsive') }}</strong>
            — {{ translate('Provider_lead_closed_as_non_responsive') }}
            @if($lead->non_responsive_at)
                <span class="d-block small mt-1">{{ translate('Closed_on') }} {{ $lead->non_responsive_at->format('d M Y, h:i A') }}</span>
            @endif
            @if(trim((string) $lead->non_responsive_remarks) !== '')
                <span class="d-block small">{{ $lead->non_responsive_remarks }}</span>
            @endif
        </div>
    @endif

    <div class="lead-hero__actions">
    @can('lead_update')
        @include('leadmanagement::admin.leads.partials._lead-header-status-pills')
    @endcan

    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_UNKNOWN)
        <div class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top lead-hero__type-actions">
            @can('lead_update')
                @if($lead->isNonResponsive())
                    <form method="POST" action="{{ route('admin.lead.non-responsive.reopen', $lead->id) }}" class="m-0">
                        @csrf
                        @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                        <button type="submit" class="ld-btn ld-btn-outline text-success border-success"><span class="material-icons" aria-hidden="true">replay</span>{{ translate('Reopen_Lead') }}</button>
                    </form>
                @else
                    <button type="button" class="ld-btn ld-btn-outline text-secondary border-secondary btn-lead-type-non-responsive" data-bs-toggle="modal" data-bs-target="#leadNonResponsiveModal"><span class="material-icons" aria-hidden="true">phone_disabled</span>{{ translate('Mark_as_Non_Responsive') }}</button>
                @endif
            @endcan
            @can('lead_add')
                <a class="ld-btn ld-btn-outline text-primary border-primary" href="{{ route('admin.lead.create-for-phone', $lead->id) }}"><span class="material-icons" aria-hidden="true">person_add</span>{{ translate('New_lead_for_this_phone') }}</a>
            @endcan
            <button type="button" class="ld-btn ld-btn-outline text-danger border-danger btn-lead-type-invalid" data-bs-toggle="modal" data-bs-target="#leadInvalidModal"><span class="material-icons" aria-hidden="true">block</span>{{ translate('Mark_as_Invalid_Lead') }}</button>
            <button type="button" class="ld-btn ld-btn-outline text-info border-info btn-lead-type-future" data-bs-toggle="modal" data-bs-target="#leadFutureCustomerModal"><span class="material-icons" aria-hidden="true">schedule</span>{{ translate('Mark_as_Future_Customer_Lead') }}</button>
            <button type="button" class="ld-btn ld-btn-outline text-secondary border-secondary btn-lead-type-future-provider" data-bs-toggle="modal" data-bs-target="#leadFutureProviderModal"><span class="material-icons" aria-hidden="true">engineering</span>{{ translate('Mark_as_Future_Provider_Lead') }}</button>
            <button type="button" class="ld-btn ld-btn-outline text-success border-success btn-lead-type-customer" data-bs-toggle="modal" data-bs-target="#leadCustomerModal"><span class="material-icons" aria-hidden="true">person</span>{{ translate('Mark_as_Customer_Lead') }}</button>
            <button type="button" class="ld-btn ld-btn-outline text-primary border-primary btn-lead-type-provider" data-bs-toggle="modal" data-bs-target="#leadProviderModal"><span class="material-icons" aria-hidden="true">handyman</span>{{ translate('Mark_as_Provider_Lead') }}</button>
        </div>
    @elseif($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && ($lead->isNonResponsive() || !empty($leadOpenStatus)))
        <div class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top lead-hero__type-actions">
            @can('lead_update')
                @if($lead->isNonResponsive())
                    <form method="POST" action="{{ route('admin.lead.non-responsive.reopen', $lead->id) }}" class="m-0">
                        @csrf
                        @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                        <button type="submit" class="ld-btn ld-btn-outline text-success border-success"><span class="material-icons" aria-hidden="true">replay</span>{{ translate('Reopen_Lead') }}</button>
                    </form>
                @else
                    <button type="button" class="ld-btn ld-btn-outline text-secondary border-secondary btn-lead-type-non-responsive" data-bs-toggle="modal" data-bs-target="#leadNonResponsiveModal"><span class="material-icons" aria-hidden="true">phone_disabled</span>{{ translate('Mark_as_Non_Responsive') }}</button>
                @endif
            @endcan
            @can('lead_add')
                <a class="ld-btn ld-btn-outline text-primary border-primary" href="{{ route('admin.lead.create-for-phone', $lead->id) }}"><span class="material-icons" aria-hidden="true">person_add</span>{{ translate('New_lead_for_this_phone') }}</a>
            @endcan
            @include('leadmanagement::admin.leads.partials._revert-to-unknown-button', ['lead' => $lead, 'inModal' => $inModal ?? false])
        </div>
    @elseif($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER && ($lead->isNonResponsive() || !empty($leadOpenStatus)))
        <div class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top lead-hero__type-actions">
            @can('lead_update')
                @if($lead->isNonResponsive())
                    <form method="POST" action="{{ route('admin.lead.non-responsive.reopen', $lead->id) }}" class="m-0">
                        @csrf
                        @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                        <button type="submit" class="ld-btn ld-btn-outline text-success border-success"><span class="material-icons" aria-hidden="true">replay</span>{{ translate('Reopen_Lead') }}</button>
                    </form>
                @else
                    <button type="button" class="ld-btn ld-btn-outline text-secondary border-secondary btn-lead-type-non-responsive" data-bs-toggle="modal" data-bs-target="#leadNonResponsiveModal"><span class="material-icons" aria-hidden="true">phone_disabled</span>{{ translate('Mark_as_Non_Responsive') }}</button>
                @endif
            @endcan
            @can('lead_add')
                <a class="ld-btn ld-btn-outline text-primary border-primary" href="{{ route('admin.lead.create-for-phone', $lead->id) }}"><span class="material-icons" aria-hidden="true">person_add</span>{{ translate('New_lead_for_this_phone') }}</a>
            @endcan
            @include('leadmanagement::admin.leads.partials._revert-to-unknown-button', ['lead' => $lead, 'inModal' => $inModal ?? false])
        </div>
    @elseif($lead->lead_type !== \Modules\LeadManagement\Entities\Lead::TYPE_UNKNOWN)
        <div class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top lead-hero__type-actions">
            @can('lead_add')
                <a class="ld-btn ld-btn-outline text-primary border-primary" href="{{ route('admin.lead.create-for-phone', $lead->id) }}"><span class="material-icons" aria-hidden="true">person_add</span>{{ translate('New_lead_for_this_phone') }}</a>
            @endcan
            @include('leadmanagement::admin.leads.partials._revert-to-unknown-button', ['lead' => $lead, 'inModal' => $inModal ?? false])
        </div>
    @endif
    </div>
</section>

@if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && ! $lead->isNonResponsive())
    @php
        $huntingChecklist = $huntingChecklist ?? ['subcategory' => false, 'zone' => false, 'area' => false, 'datetime' => false, 'job_text' => false];
        $huntingIsReady = $huntingIsReady ?? false;
        $huntingMatchingProviderCount = $huntingMatchingProviderCount ?? 0;
        $isHuntingLive = $lead->isHuntingPublished();
    @endphp
    <div class="lead-hunting-alert lead-hunting-alert--{{ $isHuntingLive ? 'live' : ($huntingIsReady ? 'ready' : 'blocked') }}">
        <div class="lead-followup-alert__content">
            <span class="material-icons lead-followup-alert__icon">travel_explore</span>
            <div>
                @if($isHuntingLive)
                    <strong>{{ translate('On_hunting_board') }}</strong>
                    — {{ translate('On_hunting_board_help') }}
                    @if($lead->hunting_started_at)
                        <span class="d-block small mt-1">{{ translate('Posted') }} {{ $lead->hunting_started_at->format('d M Y, h:i A') }}</span>
                    @endif
                @elseif($huntingIsReady)
                    <strong>{{ translate('Hunt_ready') }}</strong>
                    — {{ translate('Hunt_ready_help') }}
                    <span class="d-block small mt-1">{{ $huntingMatchingProviderCount }} {{ translate('subscribed_providers_would_see_this_job') }}</span>
                @else
                    <strong>{{ translate('Not_hunt_ready') }}</strong>
                    — {{ translate('Not_hunt_ready_help') }}
                    <ul class="hunting-check mt-2 mb-0">
                        <li class="{{ !empty($huntingChecklist['subcategory']) ? 'is-ok' : 'is-missing' }}"><span class="dot"></span>{{ translate('Sub_Category') }}</li>
                        <li class="{{ !empty($huntingChecklist['zone']) ? 'is-ok' : 'is-missing' }}"><span class="dot"></span>{{ translate('Zone') }}</li>
                        <li class="{{ !empty($huntingChecklist['area']) ? 'is-ok' : 'is-missing' }}"><span class="dot"></span>{{ translate('Area') }}</li>
                        <li class="{{ !empty($huntingChecklist['datetime']) ? 'is-ok' : 'is-missing' }}"><span class="dot"></span>{{ translate('Estimated_Date_Time_of_Service') }}</li>
                        <li class="{{ !empty($huntingChecklist['job_text']) ? 'is-ok' : 'is-missing' }}"><span class="dot"></span>{{ translate('Job_details') }}</li>
                    </ul>
                @endif
            </div>
        </div>
        @can('lead_update')
            @if($isHuntingLive)
                <div class="d-flex flex-wrap gap-1">
                    <a href="{{ route('admin.lead.hunting-board.index') }}" class="ld-btn ld-btn-outline">{{ translate('Hunting_Board') }}</a>
                    <button type="button" class="ld-btn ld-btn-outline text-danger border-danger" data-bs-toggle="modal" data-bs-target="#leadHuntingUnpublishModal">
                        <span class="material-icons">unpublished</span>
                        {{ translate('Unpublish_from_board') }}
                    </button>
                </div>
            @elseif($huntingIsReady)
                <form method="POST" action="{{ route('admin.lead.hunting.start', $lead->id) }}" class="m-0" id="lead-hunting-start-form">
                    @csrf
                    @if(!empty($inModal))<input type="hidden" name="in_modal" value="1">@endif
                    <button type="submit" class="ld-btn ld-btn-hunt" data-ai-focus="start_hunting">
                        <span class="material-icons">travel_explore</span>
                        {{ translate('Start_provider_hunting') }}
                    </button>
                </form>
            @else
                <button type="button" class="ld-btn ld-btn-hunt" data-bs-toggle="modal" data-bs-target="#leadCustomerModal">
                    <span class="material-icons">edit</span>
                    {{ translate('Fill_missing_details') }}
                </button>
            @endif
        @endcan
    </div>
@endif

@if(!empty($followupNeedsAttention))
    <div class="lead-followup-alert lead-followup-alert--{{ !empty($pendingFollowupIsOverdue) ? 'missed' : 'pending' }}" role="alert">
        <div class="lead-followup-alert__content">
            <span class="material-icons lead-followup-alert__icon">{{ !empty($pendingFollowupIsOverdue) ? 'error' : 'schedule' }}</span>
            <div>
                @if(!empty($pendingFollowupIsOverdue))
                    <strong>{{ translate('Missed_Follow_up') }}</strong>
                    — {{ translate('was_due_on') }}
                    {{ $lead->next_followup_at->format('d M Y, h:i A') }}.
                    {{ translate('Please_take_action') }}
                @else
                    <strong>{{ translate('Follow_up_due') }}</strong>
                    — {{ translate('due') }} {{ $lead->next_followup_at->format('d M Y, h:i A') }}.
                    {{ translate('Please_take_action') }}
                @endif
                @if(!empty($lead->next_followup_reason))
                    <div class="mt-1 small">{{ translate('What_needs_to_be_done') }}: {{ $lead->next_followup_reason }}</div>
                @endif
            </div>
        </div>
        <button type="button"
                class="ld-btn {{ !empty($pendingFollowupIsOverdue) ? 'ld-btn-danger' : 'ld-btn-warning' }}"
                data-bs-toggle="modal"
                data-bs-target="#addFollowupModal"
                data-followup-mode="take">
            <span class="material-icons">event_available</span>
            {{ translate('Take_Follow_up') }}
        </button>
    </div>
@endif

@if(!empty($linkedWhatsAppBooking) && in_array($lead->lead_type, [\Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER, \Modules\LeadManagement\Entities\Lead::TYPE_UNKNOWN], true))
    <section class="lead-ai-booking-banner" aria-label="{{ translate('Continue_with_AI_booking') }}">
        <div class="lead-ai-booking-banner__icon" aria-hidden="true">
            <span class="material-icons">smart_toy</span>
        </div>
        <div class="lead-ai-booking-banner__content">
            <p class="lead-ai-booking-banner__text mb-0">
                {{ translate('Lead_whatsapp_ai_booking_header_text') }}
                <strong>{{ $linkedWhatsAppBooking['booking_id'] }}</strong>
            </p>
            <div class="lead-ai-booking-banner__status">
                <span class="lead-ai-booking-banner__status-label">{{ translate('Status') }}</span>
                <span class="chip chip--primary">{{ $linkedWhatsAppBooking['status_label'] ?? ($linkedWhatsAppBooking['status'] ?? '—') }}</span>
            </div>
        </div>
        <div class="lead-ai-booking-banner__actions">
            <a href="{{ $linkedWhatsAppBooking['continue_url'] }}"
               class="ld-btn ld-btn-primary"
               @if(!empty($inModal)) target="_top" rel="noopener" @endif>
                <span class="material-icons">smart_toy</span>
                {{ translate('Continue_with_AI_booking') }}
            </a>
            @if(!empty($whatsappChatUrl))
                <a href="{{ $whatsappChatUrl }}" class="ld-btn ld-btn-outline" target="_blank" rel="noopener noreferrer">
                    <span class="material-icons">chat</span>
                    {{ translate('View_AI_chat') }}
                </a>
            @endif
        </div>
    </section>
@endif
