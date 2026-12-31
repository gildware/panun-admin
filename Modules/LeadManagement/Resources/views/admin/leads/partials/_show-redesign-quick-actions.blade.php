@php
    $showAiChatAction = !empty($whatsappChatUrl) && empty($linkedWhatsAppBooking);
    $showCreateBookingAction = $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER
        && !empty($isPendingCustomerStatus)
        && empty($linkedWhatsAppBooking);
    $showOutboundEnquiryAction = $lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_FUTURE_CUSTOMER
        && auth()->user()?->can('lead_outbound_enquiry_add');
    $leadAllowsPendingFollowup = $leadAllowsPendingFollowup ?? !empty($leadOpenStatus);
    $showTakeFollowupAction = !empty($leadAllowsPendingFollowup) && !empty($hasScheduledFollowup);
    $showAddFollowupAction = !empty($leadAllowsPendingFollowup) && empty($hasScheduledFollowup) && empty($hasPendingFollowup);
    $hasQuickActions = $showAiChatAction || $showCreateBookingAction || $showOutboundEnquiryAction || $showTakeFollowupAction || $showAddFollowupAction;
@endphp
@if($hasQuickActions)
    <section class="lead-quick-actions" aria-label="{{ translate('Quick_Actions') }}">
        <div class="lead-quick-actions__head">
            <span class="material-icons">bolt</span>
            <strong>{{ translate('Quick_Actions') }}</strong>
        </div>
        <div class="lead-quick-actions__list">
            @if($showCreateBookingAction)
                <a href="{{ route('admin.booking.create-from-lead', ['lead' => $lead->id, 'context' => !empty($inModal) ? 'lead_modal' : 'lead']) }}"
                   class="ld-btn ld-btn-primary workflow-gated-link js-lead-create-booking"
                   data-workflow-action="{{ \Modules\AdminModule\Support\WorkflowStepDefinitions::ACTION_LEAD_CREATE_BOOKING }}"
                   data-ai-focus="create_booking"
                   @if(!empty($inModal)) target="_top" rel="noopener" @endif>
                    <span class="material-icons">add_circle</span>
                    {{ translate('Create_Booking_for_this_Lead') }}
                </a>
            @endif
            @if($showTakeFollowupAction)
                <button type="button"
                        class="ld-btn ld-btn-outline"
                        data-bs-toggle="modal"
                        data-bs-target="#addFollowupModal"
                        data-followup-mode="take">
                    <span class="material-icons">event_available</span>
                    {{ translate('Take_Follow_up') }}
                </button>
            @elseif($showAddFollowupAction)
                <button type="button"
                        class="ld-btn ld-btn-outline"
                        data-bs-toggle="modal"
                        data-bs-target="#addFollowupModal"
                        data-followup-mode="add"
                        data-ai-focus="add_followup">
                    <span class="material-icons">event</span>
                    {{ translate('Add_Follow_up') }}
                </button>
            @endif
            @if($showAiChatAction)
                <a href="{{ $whatsappChatUrl }}" class="ld-btn ld-btn-outline" target="_blank" rel="noopener noreferrer">
                    <span class="material-icons">chat</span>
                    {{ translate('View_AI_chat') }}
                </a>
            @endif
            @if($showOutboundEnquiryAction)
                <button type="button"
                        class="ld-btn ld-btn-outline"
                        data-bs-toggle="modal"
                        data-bs-target="#addOutboundEnquiryModal">
                    <span class="material-icons">add</span>
                    {{ translate('Add_Outbound_Enquiry') }}
                </button>
            @endif
        </div>
    </section>
@endif
