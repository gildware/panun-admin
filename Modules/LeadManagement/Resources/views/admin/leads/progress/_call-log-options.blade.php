@php
    $callLogs = collect($callLogs ?? []);
    $selectedCallRef = $selectedCallRef ?? '';
    $providerId = $providerId ?? null;
    $providerName = $providerName ?? '';
@endphp
<option value="">Select call log</option>
@foreach($callLogs as $callLog)
    @php
        $followup = $callLog['followup'] ?? null;
        $superfone = $callLog['superfone'] ?? null;
        $ref = $followup?->id
            ? 'followup:'.$followup->id
            : ($superfone?->id ? 'superfone:'.$superfone->id : '');
        $logProviderId = (string) ($callLog['provider_id'] ?? $followup?->called_provider_id ?? $superfone?->provider_id ?? '');
        $logProviderIds = collect($callLog['provider_ids'] ?? [])->map(fn ($id) => (string) $id)->filter()->values();
        if ($logProviderId !== '') {
            $logProviderIds->push($logProviderId);
        }
        $isProviderLog = ($callLog['called_party_type'] ?? '') === \Modules\LeadManagement\Entities\LeadFollowup::CALLED_PARTY_PROVIDER
            || $logProviderIds->isNotEmpty();
        $when = ! empty($callLog['called_at']) ? $callLog['called_at']->format('d M, h:i A') : '';
        $status = $followup?->call_status ?: ($superfone?->wrapup_call_status);
        $statusLabel = $status ? $C::callResponseLabel($status) : '';
        $source = $superfone ? 'Superfone' : ($followup?->callMediumLabel() ?: 'Call');
        $isConference = $followup?->isConferenceCall();
        $who = $isConference
            ? ($followup->conferenceSummaryLabel() ?: ($callLog['called_name'] ?: 'Conference'))
            : ($callLog['called_name'] ?: 'Provider');
        $label = trim($who.($when ? ' · '.$when : '').' · '.$source.($isConference ? ' · Conference' : '').($statusLabel ? ' · '.$statusLabel : ''));
        $matches = $isProviderLog && (
            ($providerId && $logProviderIds->contains((string) $providerId))
            || ($providerName !== '' && strcasecmp(trim((string) ($callLog['called_name'] ?? '')), $providerName) === 0)
            || (! $providerId && $providerName === '')
        );
    @endphp
    @if($ref !== '' && $isProviderLog)
        <option value="{{ $ref }}"
                data-provider-id="{{ $logProviderIds->unique()->implode(',') }}"
                data-provider-name="{{ $callLog['called_name'] ?? '' }}"
                @selected($selectedCallRef === $ref)
                @if(($providerId || $providerName !== '') && ! $matches) hidden @endif>{{ $label }}</option>
    @endif
@endforeach
