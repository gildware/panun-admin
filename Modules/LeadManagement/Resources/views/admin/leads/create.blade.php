@php
    $leadCreateInModal = request()->boolean('in_modal');
@endphp
@extends($leadCreateInModal ? 'leadmanagement::admin.leads.layout-create-modal' : 'adminmodule::layouts.new-master')

@if($leadCreateInModal)
    @include('leadmanagement::admin.leads.partials._create-compact-styles')
@endif

@section('title', translate('Add_New_Lead'))

@section('content')
    <div class="{{ $leadCreateInModal ? 'lead-create-embed' : 'main-content' }}">
        <div class="{{ $leadCreateInModal ? '' : 'container-fluid' }}">
            <div class="row">
                <div class="col-12">
                    <div class="{{ $leadCreateInModal ? 'lcc-hint' : 'page-title-wrap mb-3' }}">
                        @unless($leadCreateInModal)
                            <h2 class="page-title">{{ translate('Add_New_Lead') }}</h2>
                        @endunless
                        @if(!empty($whatsAppBooking))
                            <p class="text-muted mb-0 mt-1">{{ translate('WhatsApp_booking_lead_form_hint') }} <strong>{{ $whatsAppBooking->booking_id }}</strong></p>
                        @elseif(!empty($whatsAppProviderLead))
                            <p class="text-muted mb-0 mt-1">{{ translate('WhatsApp_provider_lead_form_hint') }} <strong>{{ $whatsAppProviderLead->lead_id }}</strong></p>
                        @endif
                    </div>

                    <div class="{{ $leadCreateInModal ? '' : 'card' }}">
                        <div class="{{ $leadCreateInModal ? '' : 'card-body p-30' }}">
                            <form action="{{ route('admin.lead.store') }}" method="post" id="lead-add-form" enctype="multipart/form-data" @if($leadCreateInModal) class="lead-create-compact" @endif>
                                @csrf
                                @if($leadCreateInModal)
                                    <input type="hidden" name="in_modal" value="1">
                                @endif
                                @if(!empty($whatsAppBooking))
                                    <input type="hidden" name="whatsapp_booking_id" value="{{ $whatsAppBooking->booking_id }}">
                                    <input type="hidden" name="whatsapp_booking_channel" value="{{ $whatsAppBookingChannel }}">
                                @elseif(!empty($whatsAppProviderLead))
                                    <input type="hidden" name="whatsapp_provider_lead_id" value="{{ $whatsAppProviderLead->lead_id }}">
                                    <input type="hidden" name="whatsapp_provider_lead_channel" value="{{ $whatsAppProviderLeadChannel }}">
                                @endif
                                <div class="{{ $leadCreateInModal ? 'lcc-grid' : 'row' }}">
                                    <div class="col-lg-6">
                                        <div class="mb-30">
                                            <label class="form-label">{{ translate('Name') }}</label>
                                            <input type="text" class="form-control" name="name"
                                                   placeholder="{{ translate('Name') }}"
                                                   value="{{ old('name') }}">
                                            @error('name')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-30">
                                            <label class="form-label">{{ translate('Phone_Number') }} *</label>
                                            <input type="text" class="form-control js-lead-create-phone" name="phone_number"
                                                   placeholder="{{ translate('Phone_Number') }} *"
                                                   required value="{{ old('phone_number', request('phone')) }}">
                                            @error('phone_number')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-30">
                                            <label class="form-label">{{ translate('Source') }}</label>
                                            <select class="form-select js-select" name="source_id">
                                                <option value="">{{ translate('Select_Source') }}</option>
                                                @foreach($sources as $source)
                                                    <option value="{{ $source->id }}" {{ old('source_id') == $source->id ? 'selected' : '' }}>
                                                        {{ $source->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('source_id')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-30">
                                            <label class="form-label">{{ translate('Lead_Type') }} *</label>
                                            <select class="form-select js-select" name="lead_type" id="lead-create-type-select" required>
                                                @foreach(\Modules\LeadManagement\Entities\Lead::leadTypes() as $value => $label)
                                                    <option value="{{ $value }}" {{ old('lead_type', 'unknown') == $value ? 'selected' : '' }}>
                                                        {{ translate($label) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('lead_type')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        @php
                                            $createShowsTemperature = in_array(old('lead_type', 'unknown'), [\Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER, \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER], true);
                                        @endphp
                                        @include('leadmanagement::admin.leads.partials._lead-temperature-select', [
                                            'id' => 'lead-create-temperature',
                                            'wrapId' => 'lead-create-temperature-wrap',
                                            'wrapClass' => 'mb-30' . ($createShowsTemperature ? '' : ' d-none'),
                                            'required' => $createShowsTemperature,
                                            'disabled' => ! $createShowsTemperature,
                                        ])
                                        @error('lead_temperature')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-lg-6">
                                        <div class="mb-30">
                                            <label class="form-label">{{ translate('Date_Time_Of_Lead_Received') }}</label>
                                            <input type="datetime-local" class="form-control" name="date_time_of_lead_received"
                                                   value="{{ old('date_time_of_lead_received', now()->format('Y-m-d\TH:i')) }}">
                                            @error('date_time_of_lead_received')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-30">
                                            <label class="form-label">{{ translate('Leads_Ad_Source') }}</label>
                                            <select class="form-select js-select" name="ad_source_id" id="lead-ad-source-select">
                                                <option value="">{{ translate('Select_Ad_Source') }}</option>
                                                @foreach($adSources as $adSource)
                                                    <option value="{{ $adSource->id }}"
                                                            data-image="{{ $adSource->image ? asset('storage/ad-source/' . $adSource->image) : asset('assets/placeholder.png') }}"
                                                            {{ old('ad_source_id') == $adSource->id ? 'selected' : '' }}>
                                                        {{ $adSource->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('ad_source_id')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-30">
                                            <label class="form-label">{{ translate('Handled_By') }}@unless($leadCreateInModal) ({{ translate('name_of_employee') }})@endunless</label>
                                            <select class="form-select js-select" name="handled_by" id="lead-handled-by-select">
                                                <option value="">{{ translate('Select_employee') }}</option>
                                                @foreach($employees as $employee)
                                                    @php
                                                        $fullName = trim($employee->first_name . ' ' . $employee->last_name);
                                                        $label = $fullName ?: $employee->email;
                                                    @endphp
                                                    <option value="{{ $employee->id }}"
                                                            {{ old('handled_by', $currentEmployeeId) == $employee->id ? 'selected' : '' }}>
                                                        {{ $label }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('handled_by')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="mb-30" id="lead-create-followup-wrap">
                                            <label class="form-label">{{ translate('Next_Follow_up_Date') }}</label>
                                            <input type="datetime-local" class="form-control" name="next_followup_at"
                                                   id="lead-create-next-followup-input"
                                                   value="{{ old('next_followup_at', \Carbon\Carbon::tomorrow()->setTime(10, 0)->format('Y-m-d\TH:i')) }}"
                                                   readonly
                                                   tabindex="-1">
                                            <div class="text-muted small mt-1">{{ translate('Auto_scheduled_next_day_at_10_am') }}</div>
                                            @error('next_followup_at')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-12 mb-30" id="lead-create-general-remarks-wrap">
                                        <label class="form-label">{{ translate('Remarks') }}</label>
                                        <textarea class="form-control" name="remarks" id="lead-create-remarks" rows="{{ $leadCreateInModal ? 2 : 3 }}" placeholder="{{ translate('Remarks') }}">{{ old('remarks') }}</textarea>
                                        @error('remarks')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-12 mb-30">
                                        <label class="form-label">Other contact</label>
                                        <p class="text-muted small mb-2">Needed when there is no Superfone call, official inbox chat, or AI voice call for this number. Official call-line leads need the Superfone call or a recording.</p>
                                        <input type="file" name="initial_call_recording" class="form-control mb-2" accept="audio/*,.webm,.mp3,.m4a,.wav,.ogg">
                                        @error('initial_call_recording')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                        <div class="row g-2">
                                            <div class="col-md-4">
                                                <select name="contact_proof_channel" class="form-select js-select">
                                                    @foreach(collect(\Modules\LeadManagement\Support\LeadProgressCatalog::PROOF_CHANNELS)->except(['sim_call']) as $k => $v)
                                                        <option value="{{ $k }}" @selected(old('contact_proof_channel') === $k)>{{ $v }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <input name="contact_proof_account" class="form-control" maxlength="100" placeholder="Number or account used" value="{{ old('contact_proof_account') }}">
                                            </div>
                                            <div class="col-md-4">
                                                <input type="file" name="contact_proof" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.mp3,.m4a,.wav,.ogg,.aac,.webm,.mp4">
                                            </div>
                                        </div>
                                        @error('phone_number')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                    </div>

                                    @if(empty($whatsAppProviderLead))
                                        <div class="col-12">
                                            @include('leadmanagement::admin.leads.partials._create-customer-details')
                                        </div>
                                    @endif
                                    @if(!empty($whatsAppProviderLead))
                                        <div class="col-12">
                                            @include('leadmanagement::admin.leads.partials._create-provider-details')
                                        </div>
                                    @endif

                                    <div class="col-12 {{ $leadCreateInModal ? 'lcc-stack' : '' }}">
                                        <div class="mb-30 d-none {{ $leadCreateInModal ? 'lcc-reasons' : '' }}" id="lead-create-invalid-fields">
                                            @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                'selectId' => 'lead-create-invalid-reason',
                                                'selectClass' => 'form-select js-select',
                                                'marginClass' => 'mb-30',
                                                'reasons' => $invalidReasons,
                                                'reasonField' => 'invalid_reason_id',
                                                'optionField' => 'invalid_reason_option_id',
                                            ])
                                            <div class="mb-0">
                                                <label class="form-label">{{ translate('Remarks') }}</label>
                                                <textarea name="invalid_remarks" class="form-control" rows="{{ $leadCreateInModal ? 2 : 3 }}" minlength="20" placeholder="Explain why this lead is invalid (at least 20 characters)">{{ old('invalid_remarks') }}</textarea>
                                                @error('invalid_remarks')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div class="mb-30 d-none {{ $leadCreateInModal ? 'lcc-reasons' : '' }}" id="lead-create-future-provider-fields">
                                            @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                'selectId' => 'lead-create-future-provider-reason',
                                                'selectClass' => 'form-select js-select',
                                                'marginClass' => 'mb-30',
                                                'reasons' => $futureProviderReasons,
                                                'reasonField' => 'future_provider_reason_id',
                                                'optionField' => 'future_provider_reason_option_id',
                                            ])
                                            <div class="mb-0">
                                                <label class="form-label">{{ translate('Remarks') }}</label>
                                                <textarea name="future_provider_remarks" class="form-control" rows="{{ $leadCreateInModal ? 2 : 3 }}" placeholder="{{ translate('Remarks') }}">{{ old('future_provider_remarks') }}</textarea>
                                                @error('future_provider_remarks')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div class="mb-30 d-none {{ $leadCreateInModal ? 'lcc-reasons' : '' }}" id="lead-create-future-fields">
                                            @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                                                'selectId' => 'lead-create-future-reason',
                                                'selectClass' => 'form-select js-select',
                                                'marginClass' => 'mb-30',
                                                'allowCustomOption' => true,
                                            ])
                                            <div class="mb-0">
                                                <label class="form-label">{{ translate('Remarks') }}</label>
                                                <textarea name="future_customer_remarks" class="form-control" rows="{{ $leadCreateInModal ? 2 : 3 }}" minlength="20" placeholder="Explain why this is a future customer (at least 20 characters)">{{ old('future_customer_remarks') }}</textarea>
                                                <label class="form-label mt-2">Follow-up date</label>
                                                <input type="datetime-local" name="next_followup_at" id="lead-create-future-followup" class="form-control" value="{{ old('next_followup_at') }}" disabled>
                                                @error('future_customer_remarks')
                                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div class="mb-30 d-none" data-lead-open-duplicates-alert></div>

                                        <div class="{{ $leadCreateInModal ? 'lcc-actions' : 'd-flex justify-content-end gap-20 mt-30' }}">
                                            @php
                                                $leadCreateCancelUrl = route('admin.lead.index');
                                                if (!empty($whatsAppBooking)) {
                                                    $leadCreateCancelUrl = route('admin.whatsapp.conversations.index', ['channel' => $whatsAppBookingChannel, 'tab' => 'bookings']);
                                                } elseif (!empty($whatsAppProviderLead)) {
                                                    $leadCreateCancelUrl = route('admin.whatsapp.conversations.index', ['channel' => $whatsAppProviderLeadChannel, 'tab' => 'leads']);
                                                }
                                            @endphp
                                            @if($leadCreateInModal)
                                                <button type="button" class="btn btn--secondary" data-lead-create-close>
                                                    {{ translate('Cancel') }}
                                                </button>
                                            @else
                                                <a href="{{ $leadCreateCancelUrl }}" class="btn btn--secondary">
                                                    {{ translate('Cancel') }}
                                                </a>
                                            @endif
                                            <button class="btn btn--primary" type="submit">
                                                {{ translate('Submit') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@include('zonemanagement::admin.partials._zone-select2-assets')

@push('script')
    <script>
        "use strict";
        $(document).ready(function () {
            function formatAdSource(option) {
                if (!option.id) {
                    return option.text;
                }
                const $element = $(option.element);
                const image = $element.data('image');
                if (!image) {
                    return option.text;
                }
                return $(
                    '<span class="d-flex align-items-center gap-2">' +
                        '<img src="' + image + '" alt="" style="width:24px;height:24px;object-fit:cover;border-radius:4px;" onerror="this.src=\'{{ asset('assets/placeholder.png') }}\'">' +
                        '<span>' + option.text + '</span>' +
                    '</span>'
                );
            }

            const $adSourceSelect = $('#lead-ad-source-select');
            if ($adSourceSelect.length) {
                if ($adSourceSelect.hasClass('select2-hidden-accessible')) {
                    $adSourceSelect.select2('destroy');
                }
                $adSourceSelect.select2({
                    templateResult: formatAdSource,
                    templateSelection: formatAdSource,
                    width: '100%',
                    escapeMarkup: function (m) { return m; }
                });
            }

            const TYPE_INVALID = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_INVALID }}';
            const TYPE_CUSTOMER = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER }}';
            const TYPE_PROVIDER = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER }}';
            const TYPE_FUTURE = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER }}';
            const TYPE_FUTURE_PROVIDER = '{{ \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_PROVIDER }}';
            const $typeSelect = $('#lead-create-type-select');
            const $followWrap = $('#lead-create-followup-wrap');
            const $followInput = $('#lead-create-next-followup-input');
            const $invalidBlock = $('#lead-create-invalid-fields');
            const $futureBlock = $('#lead-create-future-fields');
            const $generalRemarksWrap = $('#lead-create-general-remarks-wrap');
            const $generalRemarks = $('#lead-create-remarks');
            const $invalidReason = $('#lead-create-invalid-reason');
            const $futureReason = $('#lead-create-future-reason');
            const $futureProviderBlock = $('#lead-create-future-provider-fields');
            const $futureProviderReason = $('#lead-create-future-provider-reason');

            function syncCreateReasonFollowup($select, active) {
                if (!$select.length) return;
                $select.prop('required', active);
                const optionSelect = document.getElementById($select.attr('data-option-select'));
                if (!active) {
                    if (optionSelect) {
                        optionSelect.required = false;
                        optionSelect.disabled = true;
                    }
                    return;
                }
                if (window.applyFutureCustomerReasonFollowup) {
                    window.applyFutureCustomerReasonFollowup($select.get(0));
                }
            }

            function leadCreateApplyTypeUi() {
                const t = $typeSelect.val();
                const isInvalid = t === TYPE_INVALID;
                const isFuture = t === TYPE_FUTURE;
                const isFutureProvider = t === TYPE_FUTURE_PROVIDER;
                const needsTemperature = t === TYPE_CUSTOMER || t === TYPE_PROVIDER;
                const hidesFollowup = isInvalid || isFuture || isFutureProvider;

                $('#lead-create-temperature-wrap').toggleClass('d-none', !needsTemperature);
                $('#lead-create-temperature').prop('disabled', !needsTemperature).prop('required', needsTemperature);

                $followWrap.toggleClass('d-none', hidesFollowup);
                $invalidBlock.toggleClass('d-none', !isInvalid);
                $futureBlock.toggleClass('d-none', !isFuture);
                $futureProviderBlock.toggleClass('d-none', !isFutureProvider);
                $generalRemarksWrap.toggleClass('d-none', hidesFollowup);

                $followInput.prop('disabled', hidesFollowup);
                $generalRemarks.prop('disabled', hidesFollowup);
                $('#lead-create-future-followup').prop('disabled', !isFuture).prop('required', isFuture);

                syncCreateReasonFollowup($invalidReason, isInvalid);
                syncCreateReasonFollowup($futureReason, isFuture);
                syncCreateReasonFollowup($futureProviderReason, isFutureProvider);

            }

            $typeSelect.on('change select2:select', leadCreateApplyTypeUi);
            leadCreateApplyTypeUi();
        });
    </script>
    @include('leadmanagement::admin.leads.partials._lead_open_phone_check_script')
    @if(empty($whatsAppProviderLead))
        @include('leadmanagement::admin.leads.partials._create-customer-details-script')
    @else
        @include('leadmanagement::admin.leads.partials._create-provider-details-script')
    @endif
@endpush
