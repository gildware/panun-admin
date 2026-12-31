@php
    $leadStatusIsCustomer = $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER;
    $leadStatusIsProvider = $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER;
    $leadStatusOptions = $leadStatusIsCustomer
        ? ($customerLeadStatuses ?? collect())
        : ($leadStatusIsProvider ? ($providerLeadStatuses ?? collect()) : collect());
    $leadStatusCurrentId = $leadStatusIsCustomer
        ? ($currentCustomerStatusId ?? '')
        : ($currentProviderStatusId ?? '');
    $leadStatusCurrent = $leadStatusOptions->first(fn ($status) => (string) $status->id === (string) $leadStatusCurrentId);
    $leadStatusCurrentBase = $leadStatusCurrent->base_type ?? 'pending';

    $leadStatusRank = function ($status) {
        $name = strtolower((string) ($status->name ?? ''));
        $base = $status->base_type ?? 'pending';
        if ($base === 'cancel') {
            return 40;
        }
        if (str_contains($name, 'hold')) {
            return 20;
        }
        if (in_array($base, ['booked', 'completed'], true)) {
            return 30;
        }
        return 10;
    };

    $leadStatusButtons = $leadStatusOptions
        ->filter(fn ($status) => (string) $status->id !== (string) $leadStatusCurrentId)
        ->reject(fn ($status) => $leadStatusIsCustomer && \Modules\LeadManagement\Entities\CustomerLeadStatus::isBookedBaseType($status->base_type ?? null))
        ->sortBy($leadStatusRank)
        ->values();
@endphp

@if(($leadStatusIsCustomer || $leadStatusIsProvider) && $leadStatusButtons->isNotEmpty())
    <div class="d-flex flex-wrap gap-1 mt-2 pt-2 border-top lead-hero__status-actions"
         id="lead-status-actions"
         data-kind="{{ $leadStatusIsCustomer ? 'customer' : 'provider' }}"
         data-current-id="{{ $leadStatusCurrentId }}"
         data-current-base="{{ $leadStatusCurrentBase }}">
        @foreach($leadStatusButtons as $status)
            @php
                $statusName = (string) $status->name;
                $statusBase = $status->base_type ?? 'pending';
                $isHold = str_contains(strtolower($statusName), 'hold');
                if ($statusBase === 'cancel') {
                    $pillClass = 'status-pill--danger';
                    $pillLabel = 'Cancel Lead';
                    $pillIcon = 'cancel';
                } elseif ($isHold) {
                    $pillClass = 'status-pill--warning';
                    $pillLabel = translate('Put_on_hold');
                    $pillIcon = 'pause_circle';
                } elseif (in_array($statusBase, ['booked', 'completed'], true)) {
                    $pillClass = 'status-pill--success';
                    $pillLabel = 'Mark as '.$statusName;
                    $pillIcon = 'event_available';
                } elseif ($leadStatusCurrentBase === 'cancel') {
                    $pillClass = 'status-pill--primary';
                    $pillLabel = translate('Restore_to_pending');
                    $pillIcon = 'undo';
                } elseif (strcasecmp($statusName, 'Pending') === 0) {
                    $pillClass = 'status-pill--primary';
                    $pillLabel = translate('Mark_as_Pending');
                    $pillIcon = 'pending_actions';
                } else {
                    $pillClass = 'status-pill--primary';
                    $pillLabel = 'Mark as '.$statusName;
                    $pillIcon = 'flag';
                }
            @endphp
            <button type="button"
                    class="status-pill {{ $pillClass }} lead-status-pill"
                    data-status-id="{{ $status->id }}"
                    data-status-name="{{ $statusName }}"
                    data-base-type="{{ $statusBase }}">
                <span class="material-icons" aria-hidden="true">{{ $pillIcon }}</span>
                {{ $pillLabel }}
            </button>
        @endforeach
    </div>
@endif
