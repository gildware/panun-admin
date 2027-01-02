    @php
    $isProviderTab = isset($tab) && $tab === 'provider';
    $isCustomerTab = isset($tab) && $tab === 'customer';
    $isInvalidTab = isset($tab) && $tab === 'invalid';
    $isFutureCustomerTab = isset($tab) && $tab === 'future_customer';
    $isFutureProviderTab = isset($tab) && $tab === 'future_provider';
    $isReasonTab = $isInvalidTab || $isFutureCustomerTab || $isFutureProviderTab;
    $providerLeadData = $providerLeadData ?? [];
    $customerLeadData = $customerLeadData ?? [];
    $reasonLeadData = $reasonLeadData ?? [];
    $followupListMeta = $followupListMeta ?? [];
    $leadStatusMeta = $leadStatusMeta ?? [];
    $showsTemperature = in_array($tab ?? 'all', ['all', 'customer', 'provider'], true);
    $emptyColspan = match (true) {
        $isProviderTab => 16,
        $isCustomerTab => 18,
        $isFutureCustomerTab => 11,
        ($tab ?? 'all') === 'all' => 11,
        $isFutureProviderTab => 10,
        $isInvalidTab => 10,
        default => 10,
    };
    $showsProgress = $isCustomerTab && \Modules\LeadManagement\Services\LeadProgressService::ready();
    $leadProgressRows = collect();
    if ($showsProgress) {
        $emptyColspan++;
        $leadProgressRows = \Modules\LeadManagement\Entities\LeadProgress::query()
            ->whereIn('lead_id', collect($leads instanceof \Illuminate\Contracts\Pagination\Paginator ? $leads->items() : $leads)->pluck('id'))
            ->get(['lead_id', 'step', 'step_started_at', 'next_action', 'closed_from_step', 'waiting_on'])
            ->keyBy('lead_id');
    }
@endphp
<div class="card table-leads-card">
    <div class="card-body">
        <div class="table-responsive overflow-auto">
            <table class="table table-hover align-middle table-leads-fixed-layout mb-0">
                <thead class="table-light">
                <tr>
                <th class="lead-sticky-col lead-sticky-col--id">{{ translate('ID') }}</th>
                <th class="lead-sticky-col lead-sticky-col--name">{{ translate('Name') }}</th>
                <th class="lead-sticky-col lead-sticky-col--phone">{{ translate('Phone') }}</th>
                    @if($showsProgress)
                        <th>Current / next step</th>
                    @endif
                @if($showsTemperature)
                    <th>{{ translate('Lead_Temperature') }}</th>
                @endif
                @if($isProviderTab)
                    <th>{{ translate('Status') }}</th>
                    <th>{{ translate('Is_Added_in_Panel') }}</th>
                    <th>{{ translate('Provider_cancellation_reasons') }}</th>
                    <th>{{ translate('District') }}</th>
                    <th>{{ translate('Zone') }}</th>
                    <th>{{ translate('Service_Category') }}</th>
                    <th>{{ translate('Checklist_Done_Items') }}</th>
                @elseif($isCustomerTab)
                        <th>{{ translate('Status') }}</th>
                        <th>{{ translate('Booking_ID') }}</th>
                        <th>{{ translate('Customer_cancellation_reasons') }}</th>
                        <th>{{ translate('Zone') }}</th>
                        <th>{{ translate('Category') }}</th>
                        <th>{{ translate('Sub_Category') }}</th>
                        <th>{{ translate('Estimated_Date_Time_of_Service') }}</th>
                    @elseif($isReasonTab)
                        <th>{{ translate('Reason') }}</th>
                        @if($isFutureCustomerTab)
                            <th>{{ translate('Outbound_Enquiries') }}</th>
                        @endif
                    @else
                        <th>{{ translate('Lead_Type') }}</th>
                    @endif
                    <th>{{ translate('Lead_Source') }}</th>
                    <th>{{ translate('Recieved_On') }}</th>
                    <th class="lead-followup-col">{{ translate('Followup_On') }}</th>
                    <th>{{ translate('Handled_By') }}</th>
                <th>{{ translate('Lead_Status') }}</th>
                    @if($isCustomerTab)
                        <th>{{ translate('Tags') }}</th>
                    @endif
                    <th class="text-center lead-sticky-col lead-sticky-col--action">{{ translate('Action') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($leads as $key => $lead)
                    @php
                        $leadDetailUrl = route('admin.lead.show', $lead->id);
                    @endphp
                    <tr class="lead-table-row" data-lead-url="{{ $leadDetailUrl }}">
                        <td class="link-primary lead-sticky-col lead-sticky-col--id">{{ $lead->id }}</td>
                        <td class="lead-sticky-col lead-sticky-col--name" title="{{ $lead->name }}">{{ $lead->name ?? '—' }}</td>
                        <td class="lead-sticky-col lead-sticky-col--phone">
                            <div class="lead-phone-line">
                                <span class="lead-phone-line__number">@include('leadmanagement::admin.leads.partials._phone-display', ['phone' => $lead->phone_number])</span>
                                @include('adminmodule::partials._copy-phone-btn', ['phone' => \Modules\WhatsAppModule\Support\LeadPhoneDisplay::copyValue($lead->phone_number)])
                            </div>
                            @php $extraPhones = $leadOtherPhones[$lead->id] ?? []; @endphp
                            @foreach($extraPhones as $extraPhone)
                                <div class="lead-phone-line small text-muted">
                                    <span class="lead-phone-line__number">+ @include('leadmanagement::admin.leads.partials._phone-display', ['phone' => $extraPhone])</span>
                                    @include('adminmodule::partials._copy-phone-btn', ['phone' => \Modules\WhatsAppModule\Support\LeadPhoneDisplay::copyValue($extraPhone)])
                                </div>
                            @endforeach
                        </td>
                        @if($showsProgress)
                            @php
                                $lpr = $lead->lead_type === 'customer' ? $leadProgressRows->get($lead->id) : null;
                                $LPC = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
                            @endphp
                            <td style="min-width: 170px;">
                                @if(! $lpr)
                                    —
                                @elseif($lpr->step === $LPC::CLOSED)
                                    <span class="text-muted small">Closed at {{ $LPC::stepLabel($lpr->closed_from_step) }}</span>
                                @else
                                    <div class="fw-semibold">{{ $LPC::stepLabel($lpr->step) }} <span class="text-muted fw-normal small">· {{ $LPC::duration($lpr->step_started_at ? max(0, now()->getTimestamp() - $lpr->step_started_at->getTimestamp()) : null) }}</span></div>
                                    @php
                                        $lpNext = trim((string) $lead->next_followup_reason) ?: $LPC::label($LPC::NEXT_ACTIONS, $lpr->next_action ?: ($LPC::DEFAULT_ACTION[$lpr->step] ?? null));
                                        $lpLate = $lead->next_followup_at && $lead->next_followup_at->isPast();
                                    @endphp
                                    <div class="small text-truncate {{ $lpLate ? 'text-danger' : 'text-muted' }}" style="max-width: 220px;" title="{{ $lpNext }}">Next: {{ $lpNext }}{{ $lpLate ? ' · overdue' : '' }}</div>
                                @endif
                            </td>
                        @endif
                        @if($showsTemperature)
                            <td>
                                @include('leadmanagement::admin.leads.partials._lead-temperature-badge', ['temperature' => $lead->lead_temperature])
                            </td>
                        @endif
                        @if($isProviderTab)
                            @php $pd = $providerLeadData[$lead->id] ?? []; @endphp
                            <td>
                                <span class="badge" style="background-color: {{ $pd['status_color'] ?? '#0d6efd' }}; color: #fff;">{{ $pd['status_name'] ?? '—' }}</span>
                            </td>
                            <td>
                                @if(!empty($pd['panel_provider']))
                                    <a href="{{ $pd['panel_provider']['url'] }}" class="link-primary fw-medium" target="_top" title="{{ translate('View_provider_in_panel') }}">
                                        {{ $pd['panel_provider']['name'] }}
                                    </a>
                                @else
                                    <span class="text-muted">{{ translate('No_match_found') }}</span>
                                @endif
                            </td>
                            <td>{{ $pd['cancellation_reason'] ?? '—' }}</td>
                            <td>{{ $pd['district_name'] ?? '—' }}</td>
                            <td>{{ $pd['zone_name'] ?? '—' }}</td>
                            <td>{{ $pd['category_name'] ?? '—' }}</td>
                            <td>{{ ($pd['checklist_done'] ?? 0) . '/' . ($pd['checklist_total'] ?? 0) }}</td>
                        @elseif($isCustomerTab)
                            @php $cd = $customerLeadData[$lead->id] ?? []; @endphp
                            <td>
                                <span class="badge" style="background-color: {{ $cd['status_color'] ?? '#0d6efd' }}; color: #fff;">{{ $cd['status_name'] ?? '—' }}</span>
                            </td>
                            <td>
                                @php
                                    $bookingId = $cd['booking_id'] ?? null;
                                    $bookingReadableId = $cd['booking_readable_id'] ?? null;
                                @endphp
                                @if($bookingId)
                                    <a href="{{ route('admin.booking.details', $bookingId) }}" class="link-primary" target="_top">
                                        {{ $bookingReadableId ?: $bookingId }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $cd['cancellation_reason'] ?? '—' }}</td>
                            <td>{{ $cd['zone_name'] ?? '—' }}</td>
                            <td>{{ $cd['category_name'] ?? '—' }}</td>
                            <td>{{ $cd['sub_category_name'] ?? '—' }}</td>
                            <td>{{ $cd['estimated_service_at'] ?? '—' }}</td>
                        @elseif($isReasonTab)
                            <td>{{ $reasonLeadData[$lead->id] ?? '—' }}</td>
                            @if($isFutureCustomerTab)
                                <td>{{ $lead->outbound_enquiries_count ?? 0 }}</td>
                            @endif
                        @else
                            <td>
                                @php
                                    $type = $lead->lead_type;
                                    $label = \Modules\LeadManagement\Entities\Lead::leadTypes()[$type] ?? $type;
                                    $badgeClass = match ($type) {
                                        \Modules\LeadManagement\Entities\Lead::TYPE_INVALID => 'bg-danger',
                                        \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER => 'bg-success',
                                        \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER => 'bg-primary',
                                        \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER => 'bg-info',
                                        \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_PROVIDER => 'bg-secondary',
                                        default => 'bg-warning',
                                    };
                                @endphp
                                <span class="badge rounded-pill {{ $badgeClass }} text-capitalize">{{ $label }}</span>
                            </td>
                        @endif
                        <td>{{ $lead->source?->name ?? '—' }}</td>
                        <td>{{ $lead->date_time_of_lead_received?->format('d M Y, h:i a') ?? '—' }}</td>
                        <td class="lead-followup-col">
                            @php
                                $leadIsOpen = array_key_exists($lead->id, $leadStatusMeta)
                                    ? (bool) ($leadStatusMeta[$lead->id]['is_open'] ?? false)
                                    : true;
                                $showLeadFollowupDate = $lead->next_followup_at && ($leadIsOpen || $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER);
                            @endphp
                            @if($showLeadFollowupDate)
                                <div class="lead-followup-cell">
                                    <span class="lead-followup-cell__date">{{ $lead->next_followup_at->format('d M Y, h:i a') }}</span>
                                    @php $followupBadge = $followupListMeta[$lead->id] ?? null; @endphp
                                    @if($followupBadge)
                                        <span class="badge rounded-pill {{ $followupBadge['badge_class'] }} lead-followup-badge" title="{{ translate($followupBadge['label']) }}">
                                            {{ translate($followupBadge['label']) }}
                                        </span>
                                    @endif
                                </div>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @php
                                $handledBy = $lead->handled_by;
                                $isHumanAssignee = \Modules\LeadManagement\Entities\Lead::assigneeIsHuman($handledBy);
                            @endphp
                            @if(!$isHumanAssignee)
                                {{ translate('Unassigned') }}
                            @elseif(isset($handledByNames[$handledBy]))
                                {{ $handledByNames[$handledBy] }}
                            @else
                                {{ $handledBy }}
                            @endif
                        </td>
                        <td>
                            @php
                                $statusMeta = $leadStatusMeta[$lead->id] ?? null;
                                $leadStatusLabel = $statusMeta['label'] ?? 'Closed';
                                $leadStatusBadgeClass = $statusMeta['badge_class'] ?? 'bg-success';
                            @endphp
                            <span class="badge rounded-pill {{ $leadStatusBadgeClass }}">{{ $leadStatusLabel }}</span>
                        </td>
                        @if($isCustomerTab)
                            <td>
                                @forelse($lead->customerLeadTags as $tag)
                                    <span class="badge me-1" style="background-color: {{ $tag->color ?? '#0d6efd' }}; color: #fff;">
                                        {{ $tag->name }}
                                    </span>
                                @empty
                                    —
                                @endforelse
                            </td>
                        @endif
                        <td class="text-center lead-sticky-col lead-sticky-col--action">
                            <a href="{{ $leadDetailUrl }}"
                               class="btn btn-sm btn--primary btn-lead-view"
                               data-lead-url="{{ $leadDetailUrl }}"
                               data-turbo="false">
                                {{ translate('view') }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $emptyColspan }}" class="text-center py-4">{{ translate('No_leads_found') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($leads->hasPages())
            <div class="d-flex justify-content-end table-leads-card__pagination">
                {{ $leads->links() }}
            </div>
        @endif
    </div>
</div>

