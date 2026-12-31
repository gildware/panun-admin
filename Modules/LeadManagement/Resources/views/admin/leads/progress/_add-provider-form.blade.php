@php
    $kicker = $kicker ?? 'Add a provider you tried';
    $callLogs = collect($callLogs ?? []);
    $proofs = collect($leadProgress['proofs'] ?? []);
    $howSources = collect($C::PROOF_CHANNELS)->except(['sim_call']);
@endphp
<form class="lp-form lp-form--step" action="{{ route('admin.lead.progress.attempts.store', $lead->id) }}" enctype="multipart/form-data" id="lp-add-provider">
    <div class="lp-step-intro">
        <div>
            <div class="lp-kicker">{{ $kicker }}</div>
            <div class="lp-sub mb-0">If they can do the job, save when they can provide the service.</div>
        </div>
    </div>
    <div class="lp-grid lp-grid--2">
        <div>
            <label class="form-label">Provider</label>
            <input type="hidden" name="provider_name" data-lp-provider-name>
            <select name="provider_id" class="form-select js-select-manual" required data-lp-provider-select data-placeholder="Search or type a provider" data-dropdown-parent="#lead-progress">
                <option value=""></option>
            </select>
        </div>
        <div class="lp-add-after-provider d-none" data-lp-after-provider>
            <label class="form-label">How was the provider contacted?</label>
            <select name="contact_method" class="form-select js-select" data-lp-contact-method data-dropdown-parent="#lead-progress">
                <option value="">Select</option>
                @foreach($C::huntContactMethods() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
            </select>
        </div>
    </div>

    <div class="lp-add-after-provider d-none" data-lp-after-provider>
        <div class="lp-field d-none" data-lp-contact-call>
            <label class="form-label">Call log</label>
            <div class="lp-call-log-row">
                <select name="call_ref" class="form-select js-select" data-lp-call-ref data-dropdown-parent="#lead-progress">
                    @include('leadmanagement::admin.leads.progress._call-log-options', ['callLogs' => $callLogs, 'C' => $C])
                </select>
                <button type="button" class="ld-btn ld-btn-info" data-lp-add-call-log><span class="material-icons" aria-hidden="true">add_call</span>Add call log</button>
            </div>
            <div class="lp-sub mt-1" data-lp-call-empty>No call logs to this provider on this lead yet. Add a call log, then pick it here.</div>
        </div>

        <div class="lp-field d-none" data-lp-contact-other>
            <input type="hidden" name="contacted_who" data-lp-other-who>
            @if($proofs->isNotEmpty())
                <label class="form-label">Saved other contact</label>
                <select name="proof_id" class="form-select js-select mb-2" data-lp-proof-id data-dropdown-parent="#lead-progress">
                    <option value="">Add a new other contact</option>
                    @foreach($proofs as $proof)
                        <option value="{{ $proof->id }}">{{ $C::label($C::PROOF_CHANNELS, $proof->channel) }}{{ $proof->note ? ' · '.$proof->note : '' }}</option>
                    @endforeach
                </select>
            @endif
            <div data-lp-other-new>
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

        <div class="lp-field mt-2">
            <label class="form-label">Response</label>
            <select name="response" class="form-select js-select" data-lp-attempt-response data-dropdown-parent="#lead-progress">
                <option value="">Select</option>
                @foreach($C::providerResponseChoices() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
            </select>
        </div>
        @include('leadmanagement::admin.leads.progress._attempt-next-available', ['C' => $C])
        <div class="lp-field">
            <label class="form-label">What they said</label>
            <textarea name="note" class="form-control" rows="3" maxlength="500" placeholder="Optional"></textarea>
        </div>
        <div class="lp-actions lp-actions--bar">
            <div class="lp-actions__main">
                <button class="ld-btn ld-btn-primary"><span class="material-icons" aria-hidden="true">person_add</span>Save provider</button>
            </div>
        </div>
    </div>
</form>
