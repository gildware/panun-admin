@php
    $statusLeadName = trim((string) ($lead->name ?? ''));
    $statusLeadPhone = trim((string) ($lead->phone_number ?? ''));
    $statusCurrentName = $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER
        ? (string) (($customerLeadStatuses ?? collect())->firstWhere('id', $currentCustomerStatusId ?? '')?->name ?? translate('Pending'))
        : (string) (($providerLeadStatuses ?? collect())->firstWhere('id', $currentProviderStatusId ?? '')?->name ?? translate('Pending'));
    $bookingCreateUrl = route('admin.booking.create-from-lead', [
        'lead' => $lead->id,
        'context' => ! empty($inModal) ? 'lead_modal' : 'lead',
    ]);
    $bookingQuestions = is_array($leadBookingQuestions ?? $leadBookedRequirements ?? null)
        ? ($leadBookingQuestions ?? $leadBookedRequirements)
        : ['items' => [], 'missing' => [], 'values' => []];
    $bookedValues = $bookingQuestions['values'] ?? [];
    $progressCatalog = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
    $cancelProgress = $leadProgress['progress'] ?? null;
    $cancelProgressService = app(\Modules\LeadManagement\Services\LeadProgressService::class);
    $cancelQuoteWaiting = $cancelProgress && $cancelProgressService->progressQuoteWaiting($cancelProgress);
    $cancelQuoteNotNeeded = $cancelProgress && $cancelProgressService->progressQuoteNotNeeded($cancelProgress);
    $cancelSkipQuote = $cancelQuoteWaiting || $cancelQuoteNotNeeded;
    $cancelPriceNote = $cancelProgress && ! $cancelSkipQuote
        ? $cancelProgressService->progressCustomerPriceNote($cancelProgress)
        : '';
    $priceDisagreeCancel = $cancelProgress
        && ! $cancelSkipQuote
        && ! empty($cancelProgress->quoted_price)
        && ! $cancelProgress->price_agreed
        && $cancelPriceNote !== '';
    $priceCancelReasonId = optional(($cancellationReasons ?? collect())->firstWhere('code', 'price'))->id;
    $priceCancelQuotedBy = $cancelSkipQuote
        ? ''
        : ($cancelProgress?->quoted_by
            ?: ($cancelProgress
                ? $cancelProgressService->inferredQuotedBy($cancelProgress->discussion_mode, false)
                : ''));
@endphp

@if(in_array($lead->lead_type, [\Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER, \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER], true))
    <div class="modal fade lead-status-modal" id="leadStatusConfirmModal" tabindex="-1" aria-labelledby="leadStatusConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" id="lead-status-confirm-dialog">
            <div class="modal-content lead-status-modal__card">
                <div class="modal-header lead-status-modal__head">
                    <div class="lead-status-modal__brand">
                        <span class="lead-status-modal__icon" aria-hidden="true">
                            <span class="material-icons" id="lead-status-confirm-icon">task_alt</span>
                        </span>
                        <div>
                            <h5 class="modal-title" id="leadStatusConfirmModalLabel">{{ translate('are_you_sure') }}?</h5>
                            <p class="lead-status-modal__sub" id="lead-status-confirm-sub">Review this status change before saving</p>
                        </div>
                    </div>
                    <button type="button" class="lead-status-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="lead-status-modal__target">
                        <div class="lead-status-modal__target-title">
                            #{{ $lead->id }}@if($statusLeadName !== '') — {{ $statusLeadName }}@endif
                        </div>
                        <div class="lead-status-modal__target-meta">
                            @if($statusLeadPhone !== ''){{ $statusLeadPhone }} · @endif
                            {{ $statusCurrentName }}
                            <span id="lead-status-confirm-to"></span>
                        </div>
                    </div>
                    <div class="lead-status-modal__warning" id="lead-status-confirm-warning"></div>
                    <p class="lead-status-modal__copy mb-0" id="lead-status-confirm-text">{{ translate('want_to_update_status') }}</p>
                </div>
                <div class="modal-footer lead-status-modal__actions">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                        {{ translate('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-sm btn--primary" id="lead-status-confirm-btn">
                        {{ translate('Yes') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

@if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER)
    <div class="modal fade lead-status-modal" id="leadCreateBookingModal" tabindex="-1" aria-labelledby="leadCreateBookingModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content lead-status-modal__card">
                <div class="modal-header lead-status-modal__head lead-status-modal__head--success">
                    <div class="lead-status-modal__brand">
                        <span class="lead-status-modal__icon" aria-hidden="true">
                            <span class="material-icons">event_available</span>
                        </span>
                        <div>
                            <h5 class="modal-title" id="leadCreateBookingModalLabel">Create booking</h5>
                        </div>
                    </div>
                    <button type="button" class="lead-status-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="lead-status-modal__target">
                        <div class="lead-status-modal__target-title">
                            #{{ $lead->id }}@if($statusLeadName !== '') — {{ $statusLeadName }}@endif
                        </div>
                        <div class="lead-status-modal__target-meta">
                            @if($statusLeadPhone !== ''){{ $statusLeadPhone }} · @endif
                            {{ $statusCurrentName }}
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="lead-booked-indian-wrap">
                        <label class="form-label" for="lead-booked-indian-phone">Indian mobile number <span class="text-danger">*</span></label>
                        <input type="text" id="lead-booked-indian-phone" class="form-control" inputmode="numeric" maxlength="15" autocomplete="tel" placeholder="10-digit Indian mobile" value="{{ $bookedValues['indian_booking_phone'] ?? '' }}">
                        <div class="lead-status-modal__help">This lead uses a foreign number. Enter an Indian mobile so the booking can be created. The foreign number stays on the lead.</div>
                    </div>
                    <div class="lead-booking-gate" id="lead-booking-gate">
                        <div class="lead-booking-gate__hero">
                            <div>
                                <div class="lead-booking-gate__kicker">Before booking</div>
                                <p class="lead-status-modal__copy mb-0" id="lead-booking-gate-copy">Finish the current lead step, then create the booking.</p>
                            </div>
                            <span class="lead-booking-gate__count" id="lead-booking-gate-count"></span>
                        </div>
                        <div class="lead-booking-gate__saved d-none" id="lead-booking-gate-saved"></div>
                        <div class="lead-booking-gate__list" id="lead-booking-gate-list"></div>
                    </div>
                    <div class="lead-status-modal__fields d-none" id="lead-booked-fields">
                        <div class="row g-2">
                            <div class="col-md-6 d-none" data-booked-field="zone">
                                <label class="form-label" for="lead-booked-zone">{{ translate('Zone') }} <span class="text-danger">*</span></label>
                                <select id="lead-booked-zone" class="form-control zone-tree-select" data-dropdown-parent="#leadCreateBookingModal">
                                    <option value="">{{ translate('Select_Zone') }}</option>
                                    @include('zonemanagement::admin.partials._zone-select-options', [
                                        'zoneTreeOptions' => $zoneTreeOptions ?? [],
                                        'selected' => $bookedValues['zone_id'] ?? '',
                                    ])
                                </select>
                            </div>
                            <div class="col-md-6 d-none" data-booked-field="area">
                                @include('leadmanagement::admin.leads.partials._area-select', [
                                    'areaSelectId' => 'lead-booked-area',
                                    'areaSelected' => $bookedValues['area_id'] ?? '',
                                    'areaZoneId' => $bookedValues['zone_id'] ?? '',
                                    'areaZoneScoped' => true,
                                    'areaDropdownParent' => '#leadCreateBookingModal',
                                ])
                            </div>
                            <div class="col-md-6 d-none" data-booked-field="category">
                                <label class="form-label" for="lead-booked-category">{{ translate('Category') }} <span class="text-danger">*</span></label>
                                <select id="lead-booked-category" class="form-control js-select js-select-manual" data-dropdown-parent="#leadCreateBookingModal">
                                    <option value="">{{ translate('Select_Category') }}</option>
                                </select>
                            </div>
                            <div class="col-md-6 d-none" data-booked-field="subcategory">
                                <label class="form-label" for="lead-booked-subcategory">{{ translate('Sub_Category') }} <span class="text-danger">*</span></label>
                                <select id="lead-booked-subcategory" class="form-control js-select js-select-manual" data-dropdown-parent="#leadCreateBookingModal">
                                    <option value="">{{ translate('Select_Sub_Category') }}</option>
                                </select>
                            </div>
                            <div class="col-md-6 d-none" data-booked-field="datetime">
                                <label class="form-label" for="lead-booked-datetime">{{ translate('Estimated_Date_Time_of_Service') }} <span class="text-danger">*</span></label>
                                <input type="datetime-local" id="lead-booked-datetime" class="form-control" value="{{ $bookedValues['estimated_service_at'] ?? '' }}">
                            </div>
                            <div class="col-md-6 d-none" data-booked-field="urgency">
                                <label class="form-label" for="lead-booked-urgency">{{ translate('Urgency') }} <span class="text-danger">*</span></label>
                                <select id="lead-booked-urgency" class="form-control js-select" data-dropdown-parent="#leadCreateBookingModal">
                                    <option value="">{{ translate('Select_Urgency') }}</option>
                                    @foreach($progressCatalog::URGENCY as $value => $label)
                                        <option value="{{ $value }}" @selected(($bookedValues['urgency'] ?? '') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 d-none" data-booked-field="job_text">
                                <label class="form-label" for="lead-booked-job">Job details <span class="text-danger">*</span></label>
                                <textarea id="lead-booked-job" class="form-control" rows="3" maxlength="1000" placeholder="What does the customer need?">{{ $bookedValues['service_description'] ?? '' }}</textarea>
                            </div>
                            <div class="col-12 d-none" data-booked-field="discussion_mode">
                                <label class="form-label" for="lead-booked-discussion">Did the customer and provider talk about the job? <span class="text-danger">*</span></label>
                                <select id="lead-booked-discussion" class="form-control js-select" data-dropdown-parent="#leadCreateBookingModal">
                                    <option value="">Choose an answer</option>
                                    @foreach($progressCatalog::DISCUSSION_MODES as $value => $label)
                                        <option value="{{ $value }}" @selected(($bookedValues['discussion_mode'] ?? '') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 d-none" data-booked-field="price_quoted">
                                <label class="form-label">Has the price been quoted? <span class="text-danger">*</span></label>
                                <div class="lead-status-modal__choice">
                                    <label class="lead-status-modal__reason">
                                        <input type="radio" name="lead_booked_price_quoted" id="lead-booked-price-quoted-yes" value="1" @checked(($bookedValues['price_quoted'] ?? '1') !== '0')>
                                        <span>Yes</span>
                                    </label>
                                    <label class="lead-status-modal__reason">
                                        <input type="radio" name="lead_booked_price_quoted" id="lead-booked-price-quoted-no" value="0" @checked(($bookedValues['price_quoted'] ?? '1') === '0')>
                                        <span>Not yet</span>
                                    </label>
                                </div>
                            </div>
                            <div class="col-12 d-none" data-booked-field="quoted_price">
                                <label class="form-label" for="lead-booked-quote">Quoted price (₹) <span class="text-danger">*</span></label>
                                <input type="number" min="0" step="0.01" id="lead-booked-quote" class="form-control" value="{{ $bookedValues['quoted_price'] ?? '' }}" placeholder="Enter the quoted price">
                            </div>
                            <div class="col-12 d-none" data-booked-field="price_agreed">
                                <label class="form-label">Did the customer agree to this price? <span class="text-danger">*</span></label>
                                <div class="lead-status-modal__choice">
                                    <label class="lead-status-modal__reason">
                                        <input type="radio" name="lead_booked_price_agreed" id="lead-booked-price-agreed-yes" value="1" @checked(!empty($bookedValues['price_agreed']))>
                                        <span>Yes</span>
                                    </label>
                                    <label class="lead-status-modal__reason">
                                        <input type="radio" name="lead_booked_price_agreed" id="lead-booked-price-agreed-no" value="0" @checked(empty($bookedValues['price_agreed']) && !empty($bookedValues['customer_price_note']))>
                                        <span>No</span>
                                    </label>
                                </div>
                            </div>
                            <div class="col-12 d-none" data-booked-field="customer_price_note">
                                <label class="form-label" for="lead-booked-customer-said">What did the customer say? <span class="text-danger">*</span></label>
                                <textarea id="lead-booked-customer-said" class="form-control" rows="3" maxlength="500" placeholder="Write what the customer said about the price">{{ $bookedValues['customer_price_note'] ?? '' }}</textarea>
                                <div class="lead-status-modal__help">A booking needs the customer to agree. If they did not agree, keep negotiating or cancel the lead.</div>
                            </div>
                            <div class="col-12 d-none" data-booked-field="available_provider">
                                <label class="form-label" for="lead-booked-provider">Available provider <span class="text-danger">*</span></label>
                                <div class="lead-status-modal__need" id="lead-booked-provider-form">
                                    <input type="hidden" id="lead-booked-provider-name">
                                    <select id="lead-booked-provider" class="form-control js-select js-select-manual" data-dropdown-parent="#leadCreateBookingModal" data-placeholder="Search or type a provider">
                                        <option value=""></option>
                                    </select>
                                    <div class="lead-booked-provider-extra d-none" id="lead-booked-provider-extra">
                                        <div class="mt-2">
                                            <label class="form-label" for="lead-booked-contact-method">How was the provider contacted? <span class="text-danger">*</span></label>
                                            <select id="lead-booked-contact-method" class="form-control js-select" data-dropdown-parent="#leadCreateBookingModal">
                                                <option value="">Select</option>
                                                @foreach($progressCatalog::CONTACT_METHODS as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <div class="lead-status-modal__help">Choose Did not contact if you booked this service without calling or messaging the provider.</div>
                                        </div>
                                        <div class="mt-2 d-none" id="lead-booked-contact-call">
                                            <label class="form-label" for="lead-booked-call-ref">Call log <span class="text-danger">*</span></label>
                                            <select id="lead-booked-call-ref" class="form-control js-select" data-dropdown-parent="#leadCreateBookingModal">
                                                @include('leadmanagement::admin.leads.progress._call-log-options', [
                                                    'callLogs' => $callLogs ?? collect(),
                                                    'C' => $progressCatalog,
                                                ])
                                            </select>
                                            <div class="lead-status-modal__help" id="lead-booked-call-empty">No call logs to this provider on this lead yet. Choose Did not contact if you booked without calling, or add a call log first.</div>
                                        </div>
                                        <div class="mt-2 d-none" id="lead-booked-contact-other">
                                            @php $bookingProofs = collect($leadProgress['proofs'] ?? []); @endphp
                                            @if($bookingProofs->isNotEmpty())
                                                <label class="form-label" for="lead-booked-proof-id">Saved other contact</label>
                                                <select id="lead-booked-proof-id" class="form-control js-select" data-dropdown-parent="#leadCreateBookingModal">
                                                    <option value="">Add a new other contact</option>
                                                    @foreach($bookingProofs as $proof)
                                                        <option value="{{ $proof->id }}">{{ $progressCatalog::label($progressCatalog::PROOF_CHANNELS, $proof->channel) }}{{ $proof->note ? ' · '.$proof->note : '' }}</option>
                                                    @endforeach
                                                </select>
                                            @endif
                                            <div id="lead-booked-other-new">
                                                <div class="row g-2 mt-1">
                                                    <div class="col-md-6">
                                                        <label class="form-label" for="lead-booked-other-channel">How <span class="text-danger">*</span></label>
                                                        <select id="lead-booked-other-channel" class="form-control js-select" data-dropdown-parent="#leadCreateBookingModal">
                                                            <option value="">Select source</option>
                                                            @foreach(collect($progressCatalog::PROOF_CHANNELS)->except(['sim_call']) as $value => $label)
                                                                <option value="{{ $value }}">{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label" for="lead-booked-other-file">Proof <span class="text-danger">*</span></label>
                                                        <input type="file" id="lead-booked-other-file" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.mp3,.m4a,.wav,.ogg,.aac,.webm,.mp4">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="mt-2">
                                            <label class="form-label" for="lead-booked-next-available">When can they provide the service? <span class="text-danger">*</span></label>
                                            <input type="datetime-local" id="lead-booked-next-available" class="form-control">
                                        </div>
                                        <div class="mt-2">
                                            <button type="button" class="btn btn-sm btn--primary" id="lead-booked-record-provider">Save available provider</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer lead-status-modal__actions">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                        {{ translate('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-sm btn--primary" id="lead-create-booking-continue-btn">
                        Go to the current step
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade lead-status-modal" id="customerHoldModal" tabindex="-1" aria-labelledby="customerHoldModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content lead-status-modal__card">
                <div class="modal-header lead-status-modal__head lead-status-modal__head--hold">
                    <div class="lead-status-modal__brand">
                        <span class="lead-status-modal__icon" aria-hidden="true">
                            <span class="material-icons">pause_circle</span>
                        </span>
                        <div>
                            <h5 class="modal-title" id="customerHoldModalLabel">Put on hold</h5>
                            <p class="lead-status-modal__sub">First choose why this lead is being put on hold</p>
                        </div>
                    </div>
                    <button type="button" class="lead-status-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="lead-status-modal__target">
                        <div class="lead-status-modal__target-title">
                            #{{ $lead->id }}@if($statusLeadName !== '') — {{ $statusLeadName }}@endif
                        </div>
                        <div class="lead-status-modal__target-meta">
                            @if($statusLeadPhone !== ''){{ $statusLeadPhone }} · @endif
                            {{ $statusCurrentName }} → Hold
                        </div>
                    </div>
                    <div class="lead-status-modal__warning">
                        This pauses the lead. Start with the reason, then add only the details that apply.
                    </div>
                    @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                        'selectId' => 'customer-hold-reason-id',
                        'reasons' => $holdReasons ?? collect(),
                        'reasonField' => 'hold_reason_id',
                        'optionField' => 'hold_reason_option_id',
                        'reasonLabel' => 'Why is this lead being put on hold?',
                        'selectClass' => 'form-control js-select',
                        'dropdownParent' => '#customerHoldModal',
                    ])
                    @include('leadmanagement::admin.leads.progress._hold-rules', ['holdKind' => 'customer'])
                </div>
                <div class="modal-footer lead-status-modal__actions">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                        {{ translate('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-sm btn--primary" id="customer-hold-save-btn" disabled>
                        Put on hold
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade lead-status-modal" id="customerCancelModal" tabindex="-1" aria-labelledby="customerCancelModalLabel" aria-hidden="true"
         data-price-disagree="{{ $priceDisagreeCancel ? '1' : '0' }}"
         data-price-reason-id="{{ $priceCancelReasonId ?: '' }}"
         data-quoted-price="{{ ! $cancelSkipQuote && $cancelProgress && $cancelProgress->quoted_price ? (float) $cancelProgress->quoted_price : '' }}"
         data-customer-note="{{ $cancelPriceNote }}"
         data-quoted-by="{{ $cancelSkipQuote ? '' : ($cancelProgress?->quoted_by ?: $priceCancelQuotedBy) }}"
         data-quote-not-needed="{{ $cancelQuoteNotNeeded ? '1' : '0' }}"
         data-discussion-mode="{{ $cancelProgress->discussion_mode ?? '' }}"
         data-providers-tried="{{ (int) (($leadProgress['facts']['providers_tried'] ?? 0)) }}"
         data-second-provider="{{ $cancelProgress?->second_provider_checked === true ? '1' : ($cancelProgress?->second_provider_checked === false ? '0' : '') }}"
         data-budget-unknown="{{ ! empty($cancelProgress?->budget_unknown) || empty($cancelProgress?->customer_budget) ? '1' : '0' }}">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content lead-status-modal__card">
                <div class="modal-header lead-status-modal__head lead-status-modal__head--danger">
                    <div class="lead-status-modal__brand">
                        <span class="lead-status-modal__icon" aria-hidden="true">
                            <span class="material-icons">cancel</span>
                        </span>
                        <div>
                            <h5 class="modal-title" id="customerCancelModalLabel">Cancel Lead</h5>
                            <p class="lead-status-modal__sub" id="customerCancelModalSub">First choose why this lead is being cancelled</p>
                        </div>
                    </div>
                    <button type="button" class="lead-status-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="lead-status-modal__target">
                        <div class="lead-status-modal__target-title">
                            #{{ $lead->id }}@if($statusLeadName !== '') — {{ $statusLeadName }}@endif
                        </div>
                        <div class="lead-status-modal__target-meta">
                            @if($statusLeadPhone !== ''){{ $statusLeadPhone }} · @endif
                            {{ $statusCurrentName }} → Cancelled
                        </div>
                    </div>
                    <div class="lead-status-modal__warning" id="customerCancelModalWarning">
                        This closes the lead. Start with the reason, then add only the details that apply.
                    </div>
                    @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                        'selectId' => 'customer-cancel-reason-id',
                        'reasons' => $cancellationReasons,
                        'reasonField' => 'cancellation_reason_id',
                        'optionField' => 'cancellation_reason_option_id',
                        'reasonLabel' => 'Why was this lead cancelled?',
                        'selectClass' => 'form-control js-select',
                        'dropdownParent' => '#customerCancelModal',
                    ])
                    @if(!empty($leadProgress) && config('leadmanagement.progress.strict_close', true))
                        @include('leadmanagement::admin.leads.progress._cancel-rules')
                        <div class="mb-0 d-none" id="lp-cancel-remarks-wrap">
                            <label class="form-label" for="customer-cancel-remarks">Write what happened</label>
                            <textarea id="customer-cancel-remarks" class="form-control" rows="3" maxlength="1000" placeholder="Explain in a sentence or two (at least 20 characters)"></textarea>
                        </div>
                        <div class="lead-status-modal__panel mt-3 d-none" id="lp-cancel-close-panel">
                            <div class="small mb-1">This lead will be recorded as cancelled at step <strong>{{ \Modules\LeadManagement\Support\LeadProgressCatalog::stepLabel(($leadProgress['progress']->step ?? '') === 'closed' ? ($leadProgress['progress']->closed_from_step ?? null) : ($leadProgress['progress']->step ?? null)) }}</strong>.</div>
                            <div id="lp-cancel-desc" class="small text-muted mb-2 d-none"></div>
                            <div id="lp-cancel-delay" class="small text-muted mb-2 d-none"></div>
                            <div class="small fw-semibold mb-1" id="lp-cancel-still">Still needed</div>
                            <ul id="lp-cancel-checks" class="list-unstyled small mb-0"></ul>
                            <div id="lp-cancel-actions" class="lead-status-modal__pills d-none"></div>
                        </div>
                    @else
                    <div class="mb-0">
                        <label class="form-label">{{ translate('Remarks') }} ({{ translate('Optional') }})</label>
                        <textarea id="customer-cancel-remarks" class="form-control" rows="3" placeholder="{{ translate('Enter_cancellation_remarks') }}"></textarea>
                    </div>
                    @endif
                </div>
                <div class="modal-footer lead-status-modal__actions">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                        {{ translate('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-sm lead-status-modal__submit--danger" id="customer-cancel-save-btn" disabled>
                        Cancel Lead
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

@if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_PROVIDER)
    <div class="modal fade lead-status-modal" id="providerHoldModal" tabindex="-1" aria-labelledby="providerHoldModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content lead-status-modal__card">
                <div class="modal-header lead-status-modal__head lead-status-modal__head--hold">
                    <div class="lead-status-modal__brand">
                        <span class="lead-status-modal__icon" aria-hidden="true">
                            <span class="material-icons">pause_circle</span>
                        </span>
                        <div>
                            <h5 class="modal-title" id="providerHoldModalLabel">Put on hold</h5>
                            <p class="lead-status-modal__sub">First choose why this lead is being put on hold</p>
                        </div>
                    </div>
                    <button type="button" class="lead-status-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="lead-status-modal__target">
                        <div class="lead-status-modal__target-title">
                            #{{ $lead->id }}@if($statusLeadName !== '') — {{ $statusLeadName }}@endif
                        </div>
                        <div class="lead-status-modal__target-meta">
                            @if($statusLeadPhone !== ''){{ $statusLeadPhone }} · @endif
                            {{ $statusCurrentName }} → Hold
                        </div>
                    </div>
                    <div class="lead-status-modal__warning">
                        This pauses the lead. Start with the reason, then add only the details that apply.
                    </div>
                    @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                        'selectId' => 'provider-hold-reason-id',
                        'reasons' => $providerHoldReasons ?? collect(),
                        'reasonField' => 'provider_hold_reason_id',
                        'optionField' => 'provider_hold_reason_option_id',
                        'reasonLabel' => 'Why is this lead being put on hold?',
                        'selectClass' => 'form-control js-select',
                        'dropdownParent' => '#providerHoldModal',
                    ])
                    @include('leadmanagement::admin.leads.progress._hold-rules', ['holdKind' => 'provider'])
                </div>
                <div class="modal-footer lead-status-modal__actions">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                        {{ translate('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-sm btn--primary" id="provider-hold-save-btn" disabled>
                        Put on hold
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade lead-status-modal" id="providerCancelModal" tabindex="-1" aria-labelledby="providerCancelModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content lead-status-modal__card">
                <div class="modal-header lead-status-modal__head lead-status-modal__head--danger">
                    <div class="lead-status-modal__brand">
                        <span class="lead-status-modal__icon" aria-hidden="true">
                            <span class="material-icons">cancel</span>
                        </span>
                        <div>
                            <h5 class="modal-title" id="providerCancelModalLabel">Cancel Lead</h5>
                            <p class="lead-status-modal__sub">Choose a reason before cancelling this provider lead</p>
                        </div>
                    </div>
                    <button type="button" class="lead-status-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span class="material-icons" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="lead-status-modal__target">
                        <div class="lead-status-modal__target-title">
                            #{{ $lead->id }}@if($statusLeadName !== '') — {{ $statusLeadName }}@endif
                        </div>
                        <div class="lead-status-modal__target-meta">
                            @if($statusLeadPhone !== ''){{ $statusLeadPhone }} · @endif
                            {{ $statusCurrentName }} → Cancelled
                        </div>
                    </div>
                    <div class="lead-status-modal__warning">
                        This closes the lead. A cancellation reason is required.
                    </div>
                    @include('leadmanagement::admin.leads.partials._future-customer-reason-fields', [
                        'selectId' => 'provider-cancel-reason-id',
                        'reasons' => $providerCancellationReasons,
                        'reasonField' => 'provider_cancellation_reason_id',
                        'optionField' => 'provider_cancellation_reason_option_id',
                        'reasonLabel' => translate('Provider_cancellation_reasons'),
                        'selectClass' => 'form-control js-select',
                        'dropdownParent' => '#providerCancelModal',
                    ])
                    <div class="mb-3 d-none" id="provider-cancel-service-wrap">
                        <label class="form-label" for="provider-cancel-service">Which service do they provide?</label>
                        <input id="provider-cancel-service" class="form-control" maxlength="255" placeholder="Name the service">
                    </div>
                    <div class="mb-0">
                        <label class="form-label">{{ translate('Remarks') }} ({{ translate('Optional') }})</label>
                        <textarea id="provider-cancel-remarks" class="form-control" rows="3" placeholder="{{ translate('Enter_cancellation_remarks') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer lead-status-modal__actions">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                        {{ translate('Cancel') }}
                    </button>
                    <button type="button" class="btn btn-sm lead-status-modal__submit--danger" id="provider-cancel-save-btn" disabled>
                        Cancel Lead
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

@once
@push('script')
<script>
(function () {
    function eventElement(event) {
        var path = typeof event.composedPath === 'function' ? event.composedPath() : null;
        if (path && path.length) {
            for (var i = 0; i < path.length; i++) {
                if (path[i] && path[i].nodeType === 1) return path[i];
            }
        }
        var target = event.target;
        if (target && target.nodeType === 3) target = target.parentElement;
        return target && target.nodeType === 1 ? target : null;
    }
    function nestedScroller(target) {
        if (!target || !target.closest) return null;
        return target.closest('.select2-results__options, .select2-dropdown, textarea');
    }
    function wheelPixels(event, pageSize) {
        var dy = event.deltaY;
        if (!dy && event.wheelDeltaY) dy = -event.wheelDeltaY;
        if (!dy && event.wheelDelta) dy = -event.wheelDelta;
        if (!dy && event.detail) dy = event.detail;
        if (!dy) return 0;
        if (event.deltaMode === 1) dy *= 16;
        else if (event.deltaMode === 2) dy *= Math.max(pageSize || 0, 1);
        return dy;
    }
    function canScroll(el, deltaY) {
        if (!el || el.scrollHeight <= el.clientHeight + 1) return false;
        if (deltaY < 0) return el.scrollTop > 0;
        return el.scrollTop + el.clientHeight < el.scrollHeight - 1;
    }
    function openLeadModal() {
        return document.querySelector('.lead-status-modal.show');
    }
    function releaseSelect2ScrollLock(modal) {
        if (!modal || !window.jQuery) return;
        if (modal.querySelector('.select2-container--open')) return;
        var $modal = window.jQuery(modal);
        $modal.off('scroll.select2');
        $modal.find('.modal-body').off('scroll.select2');
    }
    var lockedScrollY = 0;
    function syncPageLock() {
        var root = document.documentElement;
        var open = !!openLeadModal();
        if (open && !root.classList.contains('lead-status-modal-open')) {
            lockedScrollY = window.scrollY || root.scrollTop || 0;
            root.classList.add('lead-status-modal-open');
            document.body.classList.add('lead-status-modal-scroll-lock');
            document.body.style.top = '-' + lockedScrollY + 'px';
        } else if (!open && root.classList.contains('lead-status-modal-open')) {
            root.classList.remove('lead-status-modal-open');
            document.body.classList.remove('lead-status-modal-scroll-lock');
            document.body.style.top = '';
            window.scrollTo(0, lockedScrollY);
        }
    }
    function scrollModalBody(body, deltaY) {
        var max = Math.max(0, body.scrollHeight - body.clientHeight);
        var next = Math.max(0, Math.min(max, body.scrollTop + deltaY));
        if (next === body.scrollTop) return false;
        body.scrollTop = next;
        return true;
    }
    if (window.__leadStatusModalScrollBoundV3) return;
    window.__leadStatusModalScrollBoundV3 = true;
    document.addEventListener('shown.bs.modal', function (event) {
        syncPageLock();
        var modal = event.target && event.target.classList && event.target.classList.contains('lead-status-modal')
            ? event.target
            : openLeadModal();
        window.setTimeout(function () { releaseSelect2ScrollLock(modal); }, 0);
    });
    document.addEventListener('hidden.bs.modal', syncPageLock);
    if (window.jQuery) {
        window.jQuery(document).on('select2:close.leadStatusModal', '.lead-status-modal select', function () {
            var modal = this.closest('.lead-status-modal');
            window.setTimeout(function () { releaseSelect2ScrollLock(modal); }, 0);
        });
    }
    document.addEventListener('wheel', function (event) {
        var target = eventElement(event);
        var modal = target && target.closest ? target.closest('.lead-status-modal.show') : null;
        if (!modal) modal = openLeadModal();
        if (!modal || !modal.classList.contains('show')) return;
        if (target && !modal.contains(target) && target !== modal) {
            var rect = modal.getBoundingClientRect();
            var x = event.clientX;
            var y = event.clientY;
            if (x < rect.left || x > rect.right || y < rect.top || y > rect.bottom) return;
        }
        var body = modal.querySelector('.modal-body');
        if (!body || body.scrollHeight <= body.clientHeight + 1) return;
        var deltaY = wheelPixels(event, body.clientHeight);
        if (!deltaY) return;
        var nested = nestedScroller(target);
        if (nested && canScroll(nested, deltaY)) return;
        var before = body.scrollTop;
        scrollModalBody(body, deltaY);
        event.preventDefault();
        window.requestAnimationFrame(function () {
            if (Math.abs(body.scrollTop - before) < 1) scrollModalBody(body, deltaY);
        });
    }, { passive: false, capture: true });
})();
</script>
@endpush
@endonce
