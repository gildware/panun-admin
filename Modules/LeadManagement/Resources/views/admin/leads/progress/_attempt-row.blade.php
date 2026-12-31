@php
    $canEditAttempt = ! empty($canEdit);
    $showRemove = ! empty($showRemove);
    $chipClass = $a->response === 'available' ? 'chip--success' : (in_array($a->response, $C::providerOpenResponses(), true) ? 'chip--warning' : ($a->response ? 'chip--danger' : 'chip--info'));
    $nextAvailableValue = $a->next_available_at ? $a->next_available_at->format('Y-m-d\TH:i') : '';
    $callChipClass = $a->call_status === 'connected' ? 'chip--success' : ($a->call_status ? 'chip--warning' : 'chip--info');
    $systemNotes = ['Logged from provider call', 'Response updated by staff', 'Joined conference call', 'Assigned as temporary provider'];
    $staffNote = in_array((string) $a->note, $systemNotes, true) ? '' : (string) ($a->note ?? '');
    $method = $a->contact_method ?: ($a->call_status || $a->followup_id || $a->superfone_call_id ? 'call' : ($a->proof_id ? 'other' : ''));
    $methodLabel = $method ? $C::label($C::CONTACT_METHODS, $method) : ($a->call_status ? 'Call' : '');
    $callStatusLabel = $a->call_status ? $C::callResponseLabel($a->call_status) : '';
    $callLogs = collect($callLogs ?? []);
    $proofs = collect($leadProgress['proofs'] ?? []);
    $selectedCallRef = $a->followup_id ? 'followup:'.$a->followup_id : ($a->superfone_call_id ? 'superfone:'.$a->superfone_call_id : '');
    $howSources = collect($C::PROOF_CHANNELS)->except(['sim_call']);
@endphp
<div class="lp-attempt-wrap" data-lp-attempt="{{ $a->id }}" data-lp-provider-id="{{ $a->provider_id }}" data-lp-provider-label="{{ $a->provider_name }}">
    <div class="lp-attempt lp-attempt--read">
        <div class="lp-attempt__who">
            <strong>{{ $a->provider_name }}</strong>
            @if($a->created_at)
                <span class="lp-sub">{{ $a->created_at->format('d M, h:i A') }}</span>
            @endif
        </div>
        @if($methodLabel !== '')
            <span class="chip chip--info">{{ $methodLabel }}</span>
        @endif
        @if($method === 'call' && $callStatusLabel !== '')
            <span class="chip {{ $callChipClass }}">{{ $callStatusLabel }}</span>
        @endif
        <span class="chip {{ $chipClass }}">{{ $a->response ? $C::providerResponseLabel($a->response) : 'Response needed' }}</span>
        @if($a->next_available_at)
            <span class="lp-sub">{{ $a->response === 'available' ? 'Can provide service' : 'Next available' }} {{ $a->next_available_at->format('d M, h:i A') }}</span>
        @endif
        @if($staffNote !== '')
            <span class="lp-sub">{{ $staffNote }}</span>
        @endif
        @if($canEditAttempt)
            <div class="lp-attempt__actions">
                <button type="button" class="ld-btn ld-btn-ghost" data-lp-attempt-change><span class="material-icons" aria-hidden="true">sync</span>Change</button>
                <button type="button" class="ld-btn ld-btn-ghost" data-lp-attempt-edit><span class="material-icons" aria-hidden="true">edit</span>Edit</button>
                @if($showRemove)
                    <button type="button" class="ld-btn ld-btn-danger-outline" data-lp-post="{{ route('admin.lead.progress.attempts.destroy', [$lead->id, $a->id]) }}" data-method="DELETE"><span class="material-icons" aria-hidden="true">delete</span>Remove</button>
                @endif
            </div>
        @endif
    </div>

    @if($canEditAttempt)
        <form class="lp-form lp-attempt-change d-none" action="{{ route('admin.lead.progress.attempts.update', [$lead->id, $a->id]) }}">
            <input type="hidden" name="note" value="{{ $staffNote }}">
            <div class="lp-field">
                <label class="form-label">Response</label>
                <select name="response" class="form-select js-select" required data-lp-attempt-response data-dropdown-parent="#lead-progress" aria-label="Response from {{ $a->provider_name }}">
                    <option value="">Select</option>
                    @foreach($C::providerResponseChoices($a->response) as $k => $v)
                        <option value="{{ $k }}" @selected($a->response === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            @include('leadmanagement::admin.leads.progress._attempt-next-available', [
                'C' => $C,
                'currentResponse' => $a->response,
                'nextAvailableAt' => $nextAvailableValue,
            ])
            <div class="lp-actions">
                <button class="ld-btn ld-btn-primary"><span class="material-icons" aria-hidden="true">save</span>Save</button>
                <button type="button" class="ld-btn ld-btn-ghost" data-lp-attempt-cancel><span class="material-icons" aria-hidden="true">close</span>Cancel</button>
            </div>
        </form>

        <form class="lp-form lp-attempt-edit d-none" action="{{ route('admin.lead.progress.attempts.update', [$lead->id, $a->id]) }}" enctype="multipart/form-data">
            <input type="hidden" name="contacted_who" data-lp-other-who value="{{ $a->provider_name }}">
            <div class="lp-grid lp-grid--2">
                <div>
                    <label class="form-label">How was the provider contacted?</label>
                    <select name="contact_method" class="form-select js-select" required data-lp-contact-method data-dropdown-parent="#lead-progress">
                        <option value="">Select</option>
                        @foreach($C::huntContactMethods() as $k => $v)<option value="{{ $k }}" @selected($method === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Response</label>
                    <select name="response" class="form-select js-select" required data-lp-attempt-response data-dropdown-parent="#lead-progress">
                        <option value="">Select</option>
                        @foreach($C::providerResponseChoices($a->response) as $k => $v)<option value="{{ $k }}" @selected($a->response === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="lp-field {{ $method === 'call' ? '' : 'd-none' }}" data-lp-contact-call>
                <label class="form-label">Call log</label>
                <div class="lp-call-log-row">
                    <select name="call_ref" class="form-select js-select" data-lp-call-ref data-dropdown-parent="#lead-progress">
                        @include('leadmanagement::admin.leads.progress._call-log-options', [
                            'callLogs' => $callLogs,
                            'C' => $C,
                            'selectedCallRef' => $selectedCallRef,
                            'providerId' => $a->provider_id,
                            'providerName' => $a->provider_name,
                        ])
                    </select>
                    <button type="button" class="ld-btn ld-btn-info" data-lp-add-call-log><span class="material-icons" aria-hidden="true">add_call</span>Add call log</button>
                </div>
            </div>
            <div class="lp-field {{ $method === 'other' ? '' : 'd-none' }}" data-lp-contact-other>
                <select name="proof_id" class="form-select js-select mb-2" data-lp-proof-id data-dropdown-parent="#lead-progress">
                    <option value="">Add a new other contact</option>
                    @foreach($proofs as $proof)
                        <option value="{{ $proof->id }}" @selected((int) $a->proof_id === (int) $proof->id)>{{ $C::label($C::PROOF_CHANNELS, $proof->channel) }}{{ $proof->note ? ' · '.$proof->note : '' }}</option>
                    @endforeach
                </select>
                <div data-lp-other-new class="{{ $a->proof_id ? 'd-none' : '' }}">
                    <div class="lp-grid lp-grid--2">
                        <div>
                            <label class="form-label">How</label>
                            <select name="channel" class="form-select js-select" data-lp-other-channel data-dropdown-parent="#lead-progress">
                                <option value="">Select source</option>
                                @foreach($howSources as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Proof</label>
                            <input type="file" name="file" class="form-control" data-lp-other-file accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.mp3,.m4a,.wav,.ogg,.aac,.webm,.mp4">
                        </div>
                    </div>
                </div>
            </div>
            @include('leadmanagement::admin.leads.progress._attempt-next-available', [
                'C' => $C,
                'currentResponse' => $a->response,
                'nextAvailableAt' => $nextAvailableValue,
            ])
            <div class="lp-field">
                <label class="form-label">What they said</label>
                <textarea name="note" class="form-control" rows="3" maxlength="500" placeholder="Optional">{{ $staffNote }}</textarea>
            </div>
            <div class="lp-actions">
                <button class="ld-btn ld-btn-primary"><span class="material-icons" aria-hidden="true">save</span>Save</button>
                <button type="button" class="ld-btn ld-btn-ghost" data-lp-attempt-cancel><span class="material-icons" aria-hidden="true">close</span>Cancel</button>
            </div>
        </form>
    @endif
</div>
